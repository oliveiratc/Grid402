<?php
/**
 * Grid402 - Módulo de Telemetria Interna e Métricas em Tempo Real (Zero-DB)
 * 
 * Gravação atômica via flock(LOCK_EX) com buffer circular de eventos recentes
 * e anonimização de IPs em conformidade com a LGPD.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(403);
    exit('Acesso direto proibido.');
}

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/services/pass.php';
if (is_file(__DIR__ . '/services/geoip.php')) {
    require_once __DIR__ . '/services/geoip.php';
}

/**
 * Data do dia no fuso de Brasilia (America/Sao_Paulo) para os buckets
 * diarios ('daily') das metricas do Grid402. O dia brasileiro zera as
 * 00:00 BRT (= 03:00 UTC), entao os contadores "hoje" zeram nesse
 * instante, alinhados com o relogio local do mantenedor.
 */
function grid402_metrics_today(): string {
    static $today = null;
    if ($today === null) {
        $tz = new DateTimeZone('America/Sao_Paulo');
        $today = (new DateTime('now', $tz))->format('Y-m-d');
    }
    return $today;
}

/**
 * Data (BRT) de um timestamp arbitrario gravado em UTC
 * (created_at, first_seen_at, last_seen_at).
 */
function grid402_metrics_day_of(string $ts): string {
    $tz = new DateTimeZone('America/Sao_Paulo');
    $dt = DateTime::createFromFormat(DateTime::ATOM, $ts);
    if ($dt === false) {
        $ts = trim($ts) !== '' ? $ts : 'now';
        $dt = new DateTime($ts, $tz);
    }
    $dt->setTimezone($tz);
    return $dt->format('Y-m-d');
}

/**
 * Mascara o IP do cliente para conformidade com a LGPD
 * IPv4: 189.40.122.50 -> 189.40.xxx.xxx
 * IPv6: 2001:0db8:85a3:0000:0000:8a2e:0370:7334 -> 2001:0db8:xxxx:xxxx
 */
function grid402_mask_ip(?string $ip): string {
    if (!$ip || trim($ip) === '' || $ip === '::1' || $ip === '127.0.0.1') {
        return '127.0.xxx.xxx';
    }
    $ip = trim($ip);

    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $parts = explode('.', $ip);
        if (count($parts) === 4) {
            return $parts[0] . '.' . $parts[1] . '.xxx.xxx';
        }
    } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $parts = explode(':', $ip);
        if (count($parts) >= 2) {
            return $parts[0] . ':' . $parts[1] . ':xxxx:xxxx';
        }
    }

    return 'xxx.xxx.xxx.xxx';
}

/**
 * Retorna a estrutura inicial padrão de métricas
 */
function grid402_default_metrics(): array {
    return [
        'version' => '1.0.0',
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'total_requests' => 0,
        'total_crawler_requests' => 0,
        'total_paid_requests' => 0,
        'total_sandbox_requests' => 0,
        'total_page_views' => 0,
        'total_bot_views' => 0,
        'total_revenue_usdc' => 0.0,
        'status_counts' => [
            '200' => 0,
            '402' => 0,
            '403' => 0,
        ],
        'service_counts' => [
            'forex' => 0,
            'crypto' => 0,
            'dns' => 0,
            'ssl' => 0,
            'asn' => 0,
            'cep' => 0,
            'cnpj' => 0,
            'indicators' => 0,
            'holidays' => 0,
            'workdays' => 0,
            'sanctions' => 0,
            'simples' => 0,
            'compliance' => 0,
            'lei' => 0,
            'ofac' => 0,
            'notarize' => 0,
            'global-markets' => 0,
            'pass' => 0,
            'dossier' => 0,
            'kyb-audit' => 0,
            'domain-audit' => 0,
            'market-snapshot' => 0,
            'extract' => 0,
            'email-verify' => 0,
            'summary' => 0,
        ],
        'service_paid_counts' => [],
        'service_revenue_usdc' => [],
        'country_revenue' => [],
        'payment_sources' => [
            'tx_hash' => 0,
            'pass' => 0,
            'facilitator' => 0,
            'facilitator_verify_only' => 0,
            'mercadopago' => 0,
            'stripe' => 0,
            'web3_topup' => 0,
            'solana_spl' => 0,
            'rapidapi' => 0,
            'mcp' => 0,
            'mcp_sandbox' => 0,
            'promo_pass' => 0,
            'sandbox' => 0,
            'unknown' => 0,
        ],
        'failure_categories' => [
            'invalid_proof' => 0,
            'payment_rejected' => 0,
            'authorization_expired' => 0,
            'replay' => 0,
            'facilitator_unavailable' => 0,
            'facilitator_disabled' => 0,
            'mercadopago_gateway_error' => 0,
            'sandbox_rate_limited' => 0,
            'compliance_probe' => 0,
            'unknown' => 0,
        ],
        'daily' => [],
        'page_views_by_route' => [],
        'recent_events' => [],
        'latency_samples_ms' => [],
    ];
}

/**
 * Normaliza métricas legadas/parciais para o schema atual
 */
function grid402_normalize_metrics(array $metrics): array {
    $metrics['version'] = $metrics['version'] ?? '1.0.0';
    $metrics['updated_at'] = $metrics['updated_at'] ?? gmdate('Y-m-d\TH:i:s\Z');
    $metrics['total_requests'] = (int)($metrics['total_requests'] ?? 0);
    $metrics['total_crawler_requests'] = (int)($metrics['total_crawler_requests'] ?? 0);
    $metrics['total_paid_requests'] = (int)($metrics['total_paid_requests'] ?? 0);
    $metrics['total_sandbox_requests'] = (int)($metrics['total_sandbox_requests'] ?? 0);
    $metrics['total_page_views'] = (int)($metrics['total_page_views'] ?? 0);
    $metrics['total_bot_views'] = (int)($metrics['total_bot_views'] ?? 0);
    $metrics['total_revenue_usdc'] = (float)($metrics['total_revenue_usdc'] ?? 0.0);

    if (!isset($metrics['status_counts']) || !is_array($metrics['status_counts'])) {
        $metrics['status_counts'] = [];
    }
    if (!isset($metrics['service_counts']) || !is_array($metrics['service_counts'])) {
        $metrics['service_counts'] = [];
    }
    if (!isset($metrics['service_paid_counts']) || !is_array($metrics['service_paid_counts'])) {
        $metrics['service_paid_counts'] = [];
    }
    if (!isset($metrics['service_revenue_usdc']) || !is_array($metrics['service_revenue_usdc'])) {
        $metrics['service_revenue_usdc'] = [];
    }
    if (!isset($metrics['country_revenue']) || !is_array($metrics['country_revenue'])) {
        $metrics['country_revenue'] = [];
    } else {
        foreach ($metrics['country_revenue'] as $ccKey => $ccStats) {
            if (!is_array($ccStats)) {
                $ccStats = [];
            }
            $metrics['country_revenue'][(string) $ccKey] = [
                'paid' => (int) ($ccStats['paid'] ?? 0),
                'usdc' => round((float) ($ccStats['usdc'] ?? 0.0), 4),
                'last_seen' => (string) ($ccStats['last_seen'] ?? ''),
            ];
        }
    }
    if (!isset($metrics['payment_sources']) || !is_array($metrics['payment_sources'])) {
        $metrics['payment_sources'] = [];
    }
    if (!isset($metrics['failure_categories']) || !is_array($metrics['failure_categories'])) {
        $metrics['failure_categories'] = [];
    }
    if (!isset($metrics['recent_events']) || !is_array($metrics['recent_events'])) {
        $metrics['recent_events'] = [];
    }
    if (!isset($metrics['latency_samples_ms']) || !is_array($metrics['latency_samples_ms'])) {
        $metrics['latency_samples_ms'] = [];
    }
    if (!isset($metrics['daily']) || !is_array($metrics['daily'])) {
        $metrics['daily'] = [];
    }
    if (!isset($metrics['page_views_by_route']) || !is_array($metrics['page_views_by_route'])) {
        $metrics['page_views_by_route'] = [];
    } else {
        $cleanRoutes = [];
        foreach ($metrics['page_views_by_route'] as $rk => $rv) {
            $normKey = grid402_normalize_page_route((string) $rk);
            $cnt = max(0, (int) $rv);
            if ($cnt > 0) {
                $cleanRoutes[$normKey] = ($cleanRoutes[$normKey] ?? 0) + $cnt;
            }
        }
        $metrics['page_views_by_route'] = $cleanRoutes;
    }

    foreach ($metrics['daily'] as $day => $stats) {
        if (!is_array($stats)) {
            $stats = [];
        }
        $stats = array_merge([
            'requests' => 0,
            'crawler_requests' => 0,
            'page_views' => 0,
            'bot_views' => 0,
            'paid' => 0,
            'usdc' => 0.0,
        ], $stats);
        $stats['requests'] = (int)$stats['requests'];
        $stats['crawler_requests'] = (int)$stats['crawler_requests'];
        $stats['page_views'] = (int)$stats['page_views'];
        $stats['bot_views'] = (int)$stats['bot_views'];
        $stats['paid'] = (int)$stats['paid'];
        $stats['usdc'] = (float)$stats['usdc'];
        $metrics['daily'][$day] = $stats;
    }

    return $metrics;
}

/**
 * Carrega o snapshot atual de métricas
 */
function grid402_get_metrics(): array {
    return grid402_read_metrics_snapshot() ?? grid402_default_metrics();
}

/** Lê a fonte de telemetria preservando a indisponibilidade para o admin. */
function grid402_read_metrics_snapshot(): ?array {
    $content = @file_get_contents(GRID402_FILE_METRICS);
    $data = is_string($content) ? json_decode($content, true) : null;
    return is_array($data) ? grid402_normalize_metrics($data) : null;
}

/**
 * Registra a entrada no mesmo lock da telemetria. A primeira confirmação das
 * duas abre o recorte, e cada nova confirmação guarda os contadores até ali.
 */
function grid402_record_query_coverage(array &$daily, string $utc, string $entry, string $class, string $service, bool $isPass): void {
    $day = grid402_metrics_day_of($utc);
    $state = &$daily[$day]['query_coverage_v2'];
    $state ??= ['position' => 0, 'entries' => [], 'counts' => [
        'commercial' => 0, 'by_service' => [],
        'passes' => ['commercial' => 0, 'promotion' => 0, 'qa' => 0, 'unknown' => 0],
    ]];
    $position = ++$state['position'];
    $open = isset($state['start']);
    if ($open) {
        if ($class === 'commercial') {
            $state['counts']['commercial']++;
            $state['counts']['by_service'][$service] = ($state['counts']['by_service'][$service] ?? 0) + 1;
        }
        if ($isPass) {
            $state['counts']['passes'][$class]++;
        }
    }
    $state['entries'][$entry] = ['position' => $position, 'utc' => $utc, 'counts' => $state['counts']];
    if (!$open && isset($state['entries']['api'], $state['entries']['mcp'])) {
        $state['start'] = ['position' => $position, 'utc' => $utc];
    }
}

/** O ponto confirmado mais antigo das duas entradas delimita a contagem observada. */
function grid402_query_coverage_window(array $day): array {
    $state = $day['query_coverage_v2'] ?? [];
    $entries = is_array($state['entries'] ?? null) ? $state['entries'] : [];
    $missing = array_values(array_diff(['api', 'mcp'], array_keys($entries)));
    $api = $entries['api'] ?? [];
    $mcp = $entries['mcp'] ?? [];
    $start = $state['start'] ?? [];
    $earliest = ($api['position'] ?? 0) <= ($mcp['position'] ?? 0) ? $api : $mcp;
    $from = $start['utc'] ?? null;
    $through = $earliest['utc'] ?? null;
    $count = $earliest['counts']['commercial'] ?? null;
    $verified = $missing === [] && is_int($start['position'] ?? null)
        && is_int($api['position'] ?? null) && is_int($mcp['position'] ?? null)
        && $earliest['position'] > $start['position']
        && is_string($from) && is_string($through)
        && strtotime($from) !== false && strtotime($through) !== false
        && strcmp($through, $from) >= 0 && is_int($count) && $count >= 0;
    return [
        'status' => $verified ? 'verified_window' : ($entries === [] ? 'unavailable' : 'partial'),
        'missing' => $missing,
        'from_utc' => $verified ? $from : null,
        'through_utc' => $verified ? $through : null,
        'counts' => $verified ? $earliest['counts'] : null,
    ];
}

/** Grava atomicamente um evento de telemetria em metrics.json. */
function grid402_record_telemetry(
    string $service,
    int $statusCode,
    bool $isPaid = false,
    ?string $txHash = null,
    ?string $ip = null,
    ?float $priceUsdc = null,
    ?string $type = null,
    array $meta = []
): void {
    $file = GRID402_FILE_METRICS;
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    // Resolve IP bruto e país de origem ANTES de adquirir flock(LOCK_EX)
    $rawIpForGeo = ($ip !== null && trim($ip) !== '')
        ? trim($ip)
        : (function_exists('grid402_get_trusted_client_ip')
            ? grid402_get_trusted_client_ip()
            : (string) ($_SERVER['REMOTE_ADDR'] ?? ''));

    $cleanTxPre = strtolower(trim((string) $txHash));
    $metaSrcPre = (isset($meta['payment_source']) && is_string($meta['payment_source']))
        ? strtolower(trim($meta['payment_source']))
        : null;
    if ($metaSrcPre === '') {
        $metaSrcPre = null;
    }
    $isPromoPre = ($metaSrcPre === 'promo_pass')
        || ($metaSrcPre !== null && str_starts_with($metaSrcPre, 'promo_'))
        || !empty($meta['is_promo'])
        || str_starts_with($cleanTxPre, 'promo:')
        || (isset($meta['tier']) && is_string($meta['tier']) && str_starts_with(strtolower(trim($meta['tier'])), 'promo_'));
    $isBillablePre = $isPaid && !$isPromoPre && !in_array($metaSrcPre, ['sandbox', 'mcp_sandbox', 'facilitator_verify_only', 'promo_pass'], true);

    $explicitCountry = function_exists('grid402_normalize_country_code')
        ? grid402_normalize_country_code((string) ($meta['country_code'] ?? $meta['country'] ?? ''))
        : null;
    $eventCountryCode = $explicitCountry ?? (function_exists('grid402_resolve_client_country')
        ? grid402_resolve_client_country($rawIpForGeo, $isBillablePre, ($metaSrcPre === 'mercadopago' ? 'BR' : null))
        : null);

    $fp = fopen($file, 'c+');
    if (!$fp) {
        return;
    }

    if (flock($fp, LOCK_EX)) {
        $metrics = grid402_read_locked_json($fp, grid402_default_metrics());
        $metrics = grid402_normalize_metrics($metrics);

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $today = grid402_metrics_day_of($now);
        $statusStr = (string)$statusCode;
        $svc = strtolower(trim($service));
        if ($svc === '') {
            $svc = 'summary';
        }

        $cleanTx = strtolower(trim((string)$txHash));

        // Determinacao da tipagem do evento de telemetria
        $eventTrafficType = $type;
        if ($eventTrafficType === null || trim($eventTrafficType) === '') {
            $reqProof = isset($_SERVER['HTTP_X_PAYMENT']) ? strtolower(trim((string)$_SERVER['HTTP_X_PAYMENT'])) : '';
            if ($isPaid) {
                $eventTrafficType = 'paid';
            } elseif ($statusCode === 429) {
                $eventTrafficType = 'rate_limited_429';
            } elseif ($statusCode < 400 && ($cleanTx === 'demo' || $cleanTx === 'sandbox' || $reqProof === 'demo' || $reqProof === 'sandbox')) {
                $eventTrafficType = 'sandbox';
            } elseif ($statusCode === 402) {
                $eventTrafficType = 'challenge_402';
            } elseif ($statusCode === 403) {
                $eventTrafficType = 'blocked_403';
            } else {
                $eventTrafficType = 'free';
            }
        } elseif ($statusCode === 429 && strtolower(trim((string) $eventTrafficType)) === 'sandbox') {
            $eventTrafficType = 'rate_limited_429';
        }

        // 0. Metadados de origem do pagamento e categoria de falha
        // (opcionais; eventos legados sao inferidos a partir da prova/status)
        $paymentSource = null;
        if (isset($meta['payment_source']) && is_string($meta['payment_source'])) {
            $candidate = strtolower(trim($meta['payment_source']));
            if ($candidate !== '') {
                $paymentSource = $candidate;
            }
        }
        $failureCategory = null;
        if (isset($meta['failure_category']) && is_string($meta['failure_category'])) {
            $candidate = strtolower(trim($meta['failure_category']));
            if ($candidate !== '') {
                $failureCategory = $candidate;
            }
        }
        $settlementTx = null;
        if (isset($meta['settlement_tx']) && is_string($meta['settlement_tx'])) {
            $candidate = strtolower(trim($meta['settlement_tx']));
            if ($candidate !== '') {
                $settlementTx = $candidate;
            }
        } elseif ($isPaid && str_starts_with($cleanTx, '0x')) {
            $settlementTx = $cleanTx;
        }

        // Bloqueios HTTP 429 de cota sandbox/mcp_sandbox nunca incrementam payment_sources['sandbox'] nem total_sandbox_requests
        if ($statusCode === 429 && ($failureCategory === 'sandbox_rate_limited' || $eventTrafficType === 'rate_limited_429')) {
            $eventTrafficType = 'rate_limited_429';
            if ($paymentSource === 'sandbox' || $paymentSource === 'mcp_sandbox' || $paymentSource === null) {
                $paymentSource = null;
            }
        }

        // Inferencia para provas legadas que nao enviam metadados
        if ($paymentSource === null && $eventTrafficType !== 'rate_limited_429') {
            if ($statusCode < 400 && ($eventTrafficType === 'sandbox' || $cleanTx === 'demo' || $cleanTx === 'sandbox')) {
                $paymentSource = 'sandbox';
            } elseif ($isPaid) {
                if (str_starts_with($cleanTx, 'pass_g402_')) {
                    $paymentSource = 'pass';
                } elseif (str_starts_with($cleanTx, '0x')) {
                    $paymentSource = 'tx_hash';
                } else {
                    $paymentSource = 'unknown';
                }
            }
        }

        $sourceDefaults = [
            'tx_hash' => 0,
            'pass' => 0,
            'facilitator' => 0,
            'facilitator_verify_only' => 0,
            'mercadopago' => 0,
            'stripe' => 0,
            'web3_topup' => 0,
            'solana_spl' => 0,
            'rapidapi' => 0,
            'mcp' => 0,
            'mcp_sandbox' => 0,
            'promo_pass' => 0,
            'sandbox' => 0,
            'unknown' => 0,
        ];
        $failureDefaults = [
            'invalid_proof' => 0,
            'payment_rejected' => 0,
            'authorization_expired' => 0,
            'replay' => 0,
            'facilitator_unavailable' => 0,
            'facilitator_disabled' => 0,
            'mercadopago_gateway_error' => 0,
            'sandbox_rate_limited' => 0,
            'compliance_probe' => 0,
            'unknown' => 0,
        ];
        if (!isset($metrics['payment_sources']) || !is_array($metrics['payment_sources'])) {
            $metrics['payment_sources'] = $sourceDefaults;
        }
        foreach ($sourceDefaults as $sourceKey => $unused) {
            if (!isset($metrics['payment_sources'][$sourceKey])) {
                $metrics['payment_sources'][$sourceKey] = 0;
            }
        }
        if (!isset($metrics['failure_categories']) || !is_array($metrics['failure_categories'])) {
            $metrics['failure_categories'] = $failureDefaults;
        }
        foreach ($failureDefaults as $failureKey => $unused) {
            if (!isset($metrics['failure_categories'][$failureKey])) {
                $metrics['failure_categories'][$failureKey] = 0;
            }
        }

        // Somente pagamentos liquidados faturam: sandbox, mcp_sandbox, promo_* e verify_only nao contam como pagos
        $isPromoPayment = ($paymentSource === 'promo_pass')
            || ($paymentSource !== null && str_starts_with($paymentSource, 'promo_'))
            || !empty($meta['is_promo'])
            || str_starts_with($cleanTx, 'promo:')
            || (isset($meta['tier']) && is_string($meta['tier']) && str_starts_with(strtolower(trim($meta['tier'])), 'promo_'));
        $nonBillableSources = ['sandbox', 'mcp_sandbox', 'facilitator_verify_only', 'promo_pass'];
        $isBillablePaid = $isPaid && !$isPromoPayment && !in_array($paymentSource, $nonBillableSources, true);

        // 1. Contadores gerais (exclusivamente chamadas de API)
        $metrics['version'] = '1.0.0';
        $metrics['updated_at'] = $now;
        $metrics['total_requests'] = ((int)($metrics['total_requests'] ?? 0)) + 1;

        $reqUa = isset($meta['user_agent']) ? (string) $meta['user_agent'] : (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $isCrawlerApiReq = grid402_is_directory_crawler_request($reqUa, $svc, $statusCode, $txHash, array_merge($meta, ['is_paid' => $isBillablePaid]));
        if ($isCrawlerApiReq) {
            $metrics['total_crawler_requests'] = ((int)($metrics['total_crawler_requests'] ?? 0)) + 1;
        }

        if (!isset($metrics['status_counts'])) {
            $metrics['status_counts'] = [];
        }
        $metrics['status_counts'][$statusStr] = ((int)($metrics['status_counts'][$statusStr] ?? 0)) + 1;

        if (!isset($metrics['service_counts'])) {
            $metrics['service_counts'] = [];
        }
        $metrics['service_counts'][$svc] = ((int)($metrics['service_counts'][$svc] ?? 0)) + 1;

        if (!isset($metrics['service_paid_counts']) || !is_array($metrics['service_paid_counts'])) {
            $metrics['service_paid_counts'] = [];
        }
        if (!isset($metrics['service_revenue_usdc']) || !is_array($metrics['service_revenue_usdc'])) {
            $metrics['service_revenue_usdc'] = [];
        }

        // 1.1 Contador separado de consultas sandbox/demo efetivas (HTTP 200; nunca 429)
        if ($statusCode < 400 && ($eventTrafficType === 'sandbox' || $paymentSource === 'sandbox' || $paymentSource === 'mcp_sandbox')) {
            $metrics['total_sandbox_requests'] = ((int)($metrics['total_sandbox_requests'] ?? 0)) + 1;
        }

        // 2. Faturamento e consultas pagas reais por servico (exclui 402, sandbox, promo_* e verify_only)
        $effectivePrice = $priceUsdc !== null ? (float) $priceUsdc : (float) GRID402_PRICE_DISPLAY;
        if ($isBillablePaid) {
            $metrics['total_paid_requests'] = ((int)($metrics['total_paid_requests'] ?? 0)) + 1;
            $metrics['total_revenue_usdc'] = round(((float)($metrics['total_revenue_usdc'] ?? 0)) + $effectivePrice, 4);
            // Registra service_paid_counts apenas para faturamento positivo ou consumo de pass pago/rapidapi/mcp (nunca promo_*/sandbox)
            if ($effectivePrice > 0.0 || $paymentSource === 'pass' || $paymentSource === 'rapidapi' || $paymentSource === 'mcp') {
                $metrics['service_paid_counts'][$svc] = ((int)($metrics['service_paid_counts'][$svc] ?? 0)) + 1;
            }
            if ($effectivePrice > 0.0) {
                $metrics['service_revenue_usdc'][$svc] = round(((float)($metrics['service_revenue_usdc'][$svc] ?? 0.0)) + $effectivePrice, 4);
            }
            if (!isset($metrics['country_revenue']) || !is_array($metrics['country_revenue'])) {
                $metrics['country_revenue'] = [];
            }
            $ccKey = $eventCountryCode ?? 'UNKNOWN';
            if (!isset($metrics['country_revenue'][$ccKey]) || !is_array($metrics['country_revenue'][$ccKey])) {
                $metrics['country_revenue'][$ccKey] = ['paid' => 0, 'usdc' => 0.0, 'last_seen' => ''];
            }
            $metrics['country_revenue'][$ccKey]['paid'] = ((int) ($metrics['country_revenue'][$ccKey]['paid'] ?? 0)) + 1;
            $metrics['country_revenue'][$ccKey]['usdc'] = round(((float) ($metrics['country_revenue'][$ccKey]['usdc'] ?? 0.0)) + $effectivePrice, 4);
            $metrics['country_revenue'][$ccKey]['last_seen'] = $now;
        }

        // 2.1 Contadores de origem do pagamento e de falhas por categoria
        if ($paymentSource !== null) {
            $metrics['payment_sources'][$paymentSource] = ((int)($metrics['payment_sources'][$paymentSource] ?? 0)) + 1;
        }
        if ($failureCategory !== null) {
            $metrics['failure_categories'][$failureCategory] = ((int)($metrics['failure_categories'][$failureCategory] ?? 0)) + 1;
        }

        // 3. Agrupamento diário
        if (!isset($metrics['daily'])) {
            $metrics['daily'] = [];
        }
        if (!isset($metrics['daily'][$today])) {
            $metrics['daily'][$today] = ['requests' => 0, 'crawler_requests' => 0, 'page_views' => 0, 'paid' => 0, 'usdc' => 0.0];
        }
        $metrics['daily'][$today]['requests'] = ((int)$metrics['daily'][$today]['requests']) + 1;
        if ($isCrawlerApiReq) {
            $metrics['daily'][$today]['crawler_requests'] = ((int)($metrics['daily'][$today]['crawler_requests'] ?? 0)) + 1;
        }
        $activityClass = $meta['query_activity_class'] ?? null;
        $activityEntry = $meta['query_activity_entry'] ?? null;
        if ($statusCode === 200 && in_array($activityEntry, ['api', 'mcp'], true)
            && in_array($activityClass, ['commercial', 'qa', 'promotion', 'unknown'], true)) {
            grid402_record_query_coverage(
                $metrics['daily'], $now, $activityEntry, $activityClass, $svc,
                ($meta['pass_activity_class'] ?? null) === $activityClass
            );
        }
        if ($isBillablePaid) {
            $metrics['daily'][$today]['paid'] = ((int)$metrics['daily'][$today]['paid']) + 1;
            $metrics['daily'][$today]['usdc'] = round(((float)$metrics['daily'][$today]['usdc']) + $effectivePrice, 4);
        }

        // Rotação determinística: manter apenas os 14 dias mais recentes no histórico
        ksort($metrics['daily']);
        if (count($metrics['daily']) > 14) {
            $metrics['daily'] = array_slice($metrics['daily'], -14, 14, true);
        }

        // 4. Buffer circular de eventos recentes (limite expandido para 100)
        if (!isset($metrics['recent_events']) || !is_array($metrics['recent_events'])) {
            $metrics['recent_events'] = [];
        }

        $maskedIp = grid402_mask_ip($rawIpForGeo);

        $safeTxHash = null;
        if ($txHash) {
            $trimmedTx = trim($txHash);
            if (str_starts_with($trimmedTx, 'pass_g402_')) {
                $safeTxHash = 'pass_g402_redacted';
            } else {
                $safeTxHash = strtolower($trimmedTx);
            }
        }

        $event = [
            'timestamp' => $now,
            'service' => $svc,
            'status' => $statusCode,
            'is_paid' => $isBillablePaid,
            'type' => $eventTrafficType,
            'price_usdc' => $isBillablePaid ? (string)$effectivePrice : '0.0000',
            'tx_hash' => $safeTxHash,
            'settlement_tx' => $settlementTx,
            'payment_source' => $paymentSource,
            'failure_category' => $failureCategory,
            'is_crawler' => $isCrawlerApiReq,
            'country_code' => $eventCountryCode,
            'ip_masked' => $maskedIp,
        ];

        if ($statusCode === 200 && in_array($activityClass, ['commercial', 'qa', 'promotion', 'unknown'], true)) {
            $event['query_activity_class'] = $activityClass;
        }
        array_unshift($metrics['recent_events'], $event);
        if (count($metrics['recent_events']) > 100) {
            $metrics['recent_events'] = array_slice($metrics['recent_events'], 0, 100);
        }

        // 5. Buffer circular de latencias (ultimas 200 amostras em ms para calculo de p50/p95)
        if (empty($meta['defer_latency_sample'])) {
            $sampleMs = null;
            if (isset($meta['latency_ms']) && is_numeric($meta['latency_ms'])) {
                $sampleMs = round((float) $meta['latency_ms'], 2);
            } elseif (function_exists('grid402_request_elapsed_ms')) {
                $sampleMs = grid402_request_elapsed_ms();
            }
            if ($sampleMs !== null && $sampleMs >= 0.0) {
                $metrics['latency_samples_ms'][] = $sampleMs;
                if (count($metrics['latency_samples_ms']) > 200) {
                    $metrics['latency_samples_ms'] = array_slice($metrics['latency_samples_ms'], -200);
                }
            }
        }

        // Gravação segura
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) json_encode($metrics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        flock($fp, LOCK_UN);
    }

    fclose($fp);
}

/**
 * Registra atomicamente uma amostra de latencia (ms) no buffer circular de metrics.json.
 */
function grid402_record_latency_sample(float $latencyMs): void {
    if ($latencyMs < 0.0) {
        return;
    }
    $file = defined('GRID402_FILE_METRICS') ? GRID402_FILE_METRICS : (GRID402_PRIVATE_DIR . '/metrics.json');
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return;
    }
    if (flock($fp, LOCK_EX)) {
        $metrics = grid402_read_locked_json($fp, grid402_default_metrics());
        $metrics = grid402_normalize_metrics(is_array($metrics) ? $metrics : grid402_default_metrics());

        $metrics['latency_samples_ms'][] = round($latencyMs, 2);
        if (count($metrics['latency_samples_ms']) > 200) {
            $metrics['latency_samples_ms'] = array_slice($metrics['latency_samples_ms'], -200);
        }

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) json_encode($metrics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

/**
 * Calcula percentil (ex: p50 ou p95) sobre um array de latencias em ms.
 */
function grid402_calculate_percentile(array $samples, float $percentile = 95.0): float {
    $vals = [];
    foreach ($samples as $v) {
        if (is_numeric($v)) {
            $vals[] = (float) $v;
        }
    }
    if (empty($vals)) {
        return 0.0;
    }
    sort($vals, SORT_NUMERIC);
    $n = count($vals);
    if ($n === 1) {
        return round($vals[0], 2);
    }
    $idx = (int) ceil(($percentile / 100.0) * $n) - 1;
    $idx = max(0, min($n - 1, $idx));
    return round($vals[$idx], 2);
}

/**
 * Registra uma visita à página pública (contador de acessos)
 *
 * Usado pelo canal HTML (home, institucionais, /agents, /pass).
 * Não substitui a telemetria técnica das APIs /api/v1/*.
 *
 * O IP nunca é armazenado em texto puro fora do buffer anonimizado (LGPD).
 */
/**
 * Ajusta o total de USDC faturado sem incrementar contador de requests.
 * Uso: compras de Session Pass (web3 top-up) cujo valor real depositado
 * difere do preço-tabela contabilizado no ponto de telemetria.
 */
function grid402_metrics_adjust_revenue(float $deltaUsdc): void {
    if ($deltaUsdc <= 0.0) {
        return;
    }
    $file = defined('GRID402_FILE_METRICS') ? GRID402_FILE_METRICS : (GRID402_PRIVATE_DIR . '/metrics.json');
    if (!file_exists($file)) {
        return;
    }

    $fp = fopen($file, 'c+');
    if (!$fp) {
        return;
    }

    if (flock($fp, LOCK_EX)) {
        $metrics = grid402_read_locked_json($fp, []);
        if ($metrics === []) {
            $metrics = null;
        }
        if (is_array($metrics)) {
            $metrics = grid402_normalize_metrics($metrics);
            $metrics['total_revenue_usdc'] = round((float)($metrics['total_revenue_usdc'] ?? 0.0) + $deltaUsdc, 4);
            $today = grid402_metrics_today();
            if (!isset($metrics['daily'][$today]) || !is_array($metrics['daily'][$today])) {
                $metrics['daily'][$today] = ['requests' => 0, 'page_views' => 0, 'bot_views' => 0, 'paid' => 0, 'usdc' => 0.0];
            }
            $metrics['daily'][$today]['usdc'] = round((float)($metrics['daily'][$today]['usdc'] ?? 0.0) + $deltaUsdc, 4);
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($metrics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($fp);
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

/**
 * Identifica se o User-Agent corresponde a bots, crawlers ou probes automatizados.
 */
function grid402_is_bot_user_agent(?string $ua): bool {
    $clean = trim((string) $ua);
    if ($clean === '') {
        return PHP_SAPI !== 'cli';
    }
    return preg_match(
        '/bot|crawler|spider|slurp|curl|wget|python|lighthouse|uptimerobot|pingdom|headless|googlebot|bingbot|gptbot|claudebot|claude-web|chatgpt-user|oai-searchbot|perplexitybot|meta-externalagent|bytespider|ahrefs|semrush|mj12bot|yandex|go-http-client|undici|node-fetch|axios|httpx|aiohttp|scrapy|java\/|okhttp|guzzle|playwright|puppeteer/i',
        $clean
    ) === 1;
}

/**
 * Classifica se uma requisicao de API pertence a crawler/scanner de diretórios x402 (RF12).
 */
function grid402_is_directory_crawler_request(?string $ua, string $service, int $statusCode, ?string $txHash = null, array $meta = []): bool {
    if (!empty($meta['is_crawler'])) {
        return true;
    }
    if (!empty($meta['is_paid'])) {
        return false;
    }
    $src = strtolower(trim((string) ($meta['payment_source'] ?? '')));
    if (in_array($src, ['pass', 'rapidapi', 'mcp', 'facilitator', 'web3_topup', 'mercadopago', 'tx_hash', 'sandbox', 'mcp_sandbox'], true)) {
        return false;
    }
    $svcClean = strtolower(trim($service));
    $cleanProof = strtolower(trim((string) $txHash));
    $isChallengeOrStatus = ($statusCode === 402 && $cleanProof === '') || ($svcClean === 'summary' && $statusCode === 200);
    if (!$isChallengeOrStatus) {
        return false;
    }
    return grid402_is_bot_user_agent($ua);
}

/**
 * Detecta se a visita vem de sessao administrativa autenticada de /admin (cookie marcador ou sessao ativa).
 */
function grid402_is_admin_authenticated_visit(): bool {
    if (($_COOKIE['g402_admin_auth'] ?? '') === '1') {
        return true;
    }
    return session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['admin_logged_in']);
}

/**
 * Detecta negociacao de conteudo Markdown (Accept: text/markdown sem text/html prioritario).
 */
function grid402_is_markdown_negotiation(?string $accept = null): bool {
    $raw = strtolower(trim((string) ($accept ?? ($_SERVER['HTTP_ACCEPT'] ?? ''))));
    if ($raw === '' || !str_contains($raw, 'text/markdown')) {
        return false;
    }
    $htmlPos = strpos($raw, 'text/html');
    $mdPos = strpos($raw, 'text/markdown');
    if ($htmlPos !== false && $mdPos !== false && $htmlPos < $mdPos) {
        return false;
    }
    return true;
}

function grid402_normalize_page_route(?string $path): string {
    $raw = trim((string) ($path ?? '/'));
    if ($raw === '') {
        return '/';
    }
    $parsed = parse_url($raw, PHP_URL_PATH);
    $clean = is_string($parsed) ? trim($parsed) : $raw;
    $clean = preg_replace('/[\r\n\t]+/', '', $clean);
    if ($clean === '' || $clean === null) {
        return '/';
    }
    if ($clean[0] !== '/') {
        $clean = '/' . $clean;
    }
    if (strlen($clean) > 1) {
        $clean = rtrim($clean, '/');
    }
    return substr(strtolower($clean), 0, 120);
}

/**
 * Consolida ranking de pageviews humanos por rota (Hoje BRT vs Acumulado) para o /admin.
 * Quando `page_views_by_route` ainda estiver vazio (recém-deployado), usa fallback leve de `recent_visits`.
 */
function grid402_get_page_views_by_route_summary(array $metrics, string $today): array {
    $totalMap = is_array($metrics['page_views_by_route'] ?? null) ? $metrics['page_views_by_route'] : [];
    $todayMap = is_array($metrics['daily'][$today]['routes'] ?? null) ? $metrics['daily'][$today]['routes'] : [];

    if (empty($totalMap) && !empty($metrics['recent_visits']) && is_array($metrics['recent_visits'])) {
        foreach ($metrics['recent_visits'] as $rv) {
            if (!is_array($rv)) {
                continue;
            }
            $rk = grid402_normalize_page_route((string) ($rv['path'] ?? '/'));
            $totalMap[$rk] = ($totalMap[$rk] ?? 0) + 1;
            $ts = (string) ($rv['timestamp'] ?? '');
            if ($ts !== '' && grid402_metrics_day_of($ts) === $today) {
                $todayMap[$rk] = ($todayMap[$rk] ?? 0) + 1;
            }
        }
    }

    $roleLabels = [
        '/pass' => 'Checkout Pix / Stripe / Web3',
        '/dossie-kyb' => 'Gerador Dossiê KYB (PDF)',
        '/calculadora-dias-uteis-anbima' => 'Isca ANBIMA (5 grátis/dia → Pix)',
        '/lote-cnpj' => 'Consulta CNPJ em Lote',
        '/verificador-email-b2b' => 'Isca Email Verify Zero-PII',
        '/' => 'Landing Principal',
        '/catalog' => 'Catálogo 36 APIs',
        '/payment-dashboard' => 'Extrato Session Pass',
        '/agent-hub' => 'Agent Hub (MCP/x402)',
        '/api-cnpj' => 'SEO API CNPJ',
        '/api-sancoes-cgu' => 'SEO API Sanções CGU',
        '/api-dias-uteis-anbima' => 'SEO API Dias Úteis ANBIMA',
    ];

    $allRoutes = array_values(array_unique(array_merge(array_keys($totalMap), array_keys($todayMap))));
    $todaySum = 0;
    foreach ($todayMap as $c) {
        $todaySum += max(0, (int) $c);
    }

    $rows = [];
    foreach ($allRoutes as $route) {
        $norm = grid402_normalize_page_route((string) $route);
        $todayCnt = max(0, (int) ($todayMap[$norm] ?? $todayMap[$route] ?? 0));
        $totalCnt = max($todayCnt, (int) ($totalMap[$norm] ?? $totalMap[$route] ?? 0));
        if ($totalCnt <= 0) {
            continue;
        }
        $rows[] = [
            'route' => $norm,
            'role' => $roleLabels[$norm] ?? 'Página Pública / SEO',
            'today' => $todayCnt,
            'total' => $totalCnt,
            'share_today_pct' => $todaySum > 0 ? round(($todayCnt / $todaySum) * 100, 1) : 0.0,
        ];
    }

    usort($rows, static function (array $a, array $b): int {
        return ($b['today'] <=> $a['today'])
            ?: ($b['total'] <=> $a['total'])
            ?: strcmp($a['route'], $b['route']);
    });

    return array_slice($rows, 0, 20);
}

function grid402_record_page_visit(?string $path = null, ?string $ip = null, ?string $ua = null, ?string $accept = null): void {
    // Ignora requisicoes HEAD (healthchecks, crawlers e probes HTTP)
    $reqMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($reqMethod === 'HEAD') {
        return;
    }
    // RF12: Ignora visitas com sessao administrativa ativa ou negociacao Accept: text/markdown
    if (grid402_is_admin_authenticated_visit() || grid402_is_markdown_negotiation($accept)) {
        return;
    }

    $effectiveUa = $ua !== null ? trim($ua) : trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $isBot = grid402_is_bot_user_agent($effectiveUa);

    $file = GRID402_FILE_METRICS;
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return;
    }

    if (flock($fp, LOCK_EX)) {
        $metrics = grid402_read_locked_json($fp, grid402_default_metrics());
        if (!is_array($metrics)) {
            $metrics = grid402_default_metrics();
        }
        $metrics = grid402_normalize_metrics($metrics);

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $today = grid402_metrics_today();

        $metrics['updated_at'] = $now;
        if (!isset($metrics['daily'][$today])) {
            $metrics['daily'][$today] = ['requests' => 0, 'page_views' => 0, 'bot_views' => 0, 'paid' => 0, 'usdc' => 0.0];
        }

        // Page views HTML e bots NUNCA incrementam total_requests nem daily[$today]['requests'] (exclusivos de chamadas de API)
        if ($isBot) {
            $metrics['total_bot_views'] = (int)($metrics['total_bot_views'] ?? 0) + 1;
            $metrics['daily'][$today]['bot_views'] = (int)($metrics['daily'][$today]['bot_views'] ?? 0) + 1;
        } else {
            $metrics['total_page_views'] = (int)($metrics['total_page_views'] ?? 0) + 1;
            $metrics['daily'][$today]['page_views'] = (int)($metrics['daily'][$today]['page_views'] ?? 0) + 1;
            $routeKey = grid402_normalize_page_route($path);
            if (!isset($metrics['page_views_by_route']) || !is_array($metrics['page_views_by_route'])) {
                $metrics['page_views_by_route'] = [];
            }
            $metrics['page_views_by_route'][$routeKey] = (int) ($metrics['page_views_by_route'][$routeKey] ?? 0) + 1;
            if (count($metrics['page_views_by_route']) > 60) {
                arsort($metrics['page_views_by_route']);
                $metrics['page_views_by_route'] = array_slice($metrics['page_views_by_route'], 0, 60, true);
            }
            if (!isset($metrics['daily'][$today]['routes']) || !is_array($metrics['daily'][$today]['routes'])) {
                $metrics['daily'][$today]['routes'] = [];
            }
            $metrics['daily'][$today]['routes'][$routeKey] = (int) ($metrics['daily'][$today]['routes'][$routeKey] ?? 0) + 1;
            if (count($metrics['daily'][$today]['routes']) > 60) {
                arsort($metrics['daily'][$today]['routes']);
                $metrics['daily'][$today]['routes'] = array_slice($metrics['daily'][$today]['routes'], 0, 60, true);
            }

            // Visitantes únicos diários Zero-DB / Zero-PII (HMAC rotativo por dia, sem cookies, LGPD)
            $uvIp = $ip !== null
                ? trim($ip)
                : (function_exists('grid402_get_trusted_client_ip') ? grid402_get_trusted_client_ip() : (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            $uvSecret = function_exists('grid402_ip_hash_secret')
                ? grid402_ip_hash_secret('grid402_daily_uv')
                : (defined('GRID402_CRON_SECRET') ? (string) GRID402_CRON_SECRET : 'grid402_daily_uv');
            $uvHash = substr(hash_hmac('sha256', $today . '|' . $uvIp . '|' . $effectiveUa, $uvSecret), 0, 12);
            if (!isset($metrics['daily'][$today]['unique_human_hashes']) || !is_array($metrics['daily'][$today]['unique_human_hashes'])) {
                $metrics['daily'][$today]['unique_human_hashes'] = [];
            }
            if (!isset($metrics['daily'][$today]['unique_visitors'])) {
                $metrics['daily'][$today]['unique_visitors'] = count($metrics['daily'][$today]['unique_human_hashes']);
            }
            if (!isset($metrics['daily'][$today]['unique_human_hashes'][$uvHash]) && count($metrics['daily'][$today]['unique_human_hashes']) < 5000) {
                $metrics['daily'][$today]['unique_human_hashes'][$uvHash] = 1;
                $metrics['daily'][$today]['unique_visitors'] = (int) $metrics['daily'][$today]['unique_visitors'] + 1;
            }
        }

        // Remove hashes rotativos de dias anteriores imediatamente (preserva apenas o inteiro unique_visitors)
        foreach ($metrics['daily'] as $dKey => $dVal) {
            if ($dKey !== $today && is_array($dVal) && array_key_exists('unique_human_hashes', $dVal)) {
                unset($metrics['daily'][$dKey]['unique_human_hashes']);
            }
        }

        // Rotação determinística: manter apenas os 14 dias mais recentes
        ksort($metrics['daily']);
        if (count($metrics['daily']) > 14) {
            $metrics['daily'] = array_slice($metrics['daily'], -14, 14, true);
        }

        // Buffer leve de visitas humanas (anonimizado, sem UA bruto em claro)
        if (!$isBot) {
            if (!isset($metrics['recent_visits']) || !is_array($metrics['recent_visits'])) {
                $metrics['recent_visits'] = [];
            }
            $maxUa = $effectiveUa;
            if ($maxUa !== '') {
                $maxUa = substr(preg_replace('/[\r\n\t]+/', ' ', $maxUa), 0, 180);
            }

            array_unshift($metrics['recent_visits'], [
                'timestamp' => $now,
                'path' => $path !== null ? substr(trim($path), 0, 180) : '/',
                'ip_masked' => grid402_mask_ip($ip ?? (string)($_SERVER['REMOTE_ADDR'] ?? '')),
                'ua_masked' => $maxUa !== '' ? substr($maxUa, 0, 80) . '…' : '',
            ]);
            if (count($metrics['recent_visits']) > 50) {
                $metrics['recent_visits'] = array_slice($metrics['recent_visits'], 0, 50);
            }
        }

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) json_encode($metrics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        flock($fp, LOCK_UN);
    }

    fclose($fp);
}

/**
 * Obtém estatísticas de Passes de Sessão Web3 separando passes pagos de produção,
 * passes promocionais gratuitos (`promo_*`) e passes sandbox.
 */
function grid402_get_passes_stats(): array {
    $empty = [
        'total_issued' => 0,
        'active_passes' => 0,
        'total_credits' => 0,
        'remaining_credits' => 0,
        'active_remaining_credits' => 0,
        'paid_passes' => 0,
        'active_paid_passes' => 0,
        'paid_total_credits' => 0,
        'paid_remaining_credits' => 0,
        'paid_active_remaining_credits' => 0,
        'sandbox_passes' => 0,
        'active_sandbox_passes' => 0,
        'promo_passes' => 0,
        'active_promo_passes' => 0,
        'promo_remaining_credits' => 0,
        'classified_inventory' => null,
    ];
    $file = defined('GRID402_FILE_PASSES') ? GRID402_FILE_PASSES : (defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR . '/session_passes.json' : __DIR__ . '/private_data/session_passes.json');
    if (!file_exists($file)) {
        return $empty;
    }
    $fp = @fopen($file, 'r');
    if (!$fp) {
        return $empty;
    }
    try {
        if (!flock($fp, LOCK_SH)) {
            return $empty;
        }
        $passes = json_decode((string) stream_get_contents($fp), true);
    } finally {
        fclose($fp);
    }
    if (!is_array($passes)) {
        return $empty;
    }
    $total = count($passes);
    $inventory = array_fill_keys(['commercial', 'qa', 'promotion', 'unknown', 'sandbox'], [
        'issued' => 0, 'active' => 0, 'total_credits' => 0, 'remaining_credits' => 0, 'idle_active' => 0,
    ]);
    $active = 0;
    $totalCredits = 0;
    $remainingCredits = 0;
    $activeRemainingCredits = 0;

    $paidPasses = 0;
    $activePaidPasses = 0;
    $paidTotalCredits = 0;
    $paidRemainingCredits = 0;
    $paidActiveRemainingCredits = 0;

    $sandboxPasses = 0;
    $activeSandboxPasses = 0;

    $promoPasses = 0;
    $activePromoPasses = 0;
    $promoRemainingCredits = 0;

    $now = time();
    foreach ($passes as $passKey => $p) {
        if (!is_array($p)) {
            $inventory['unknown']['issued']++;
            continue;
        }
        if (function_exists('grid402_normalize_pass_entry')) {
            $p = grid402_normalize_pass_entry($p);
        } elseif (($p['credit_scale'] ?? '') !== 'v2_5000') {
            $rawTotal = (int) ($p['credits_total'] ?? $p['initial_credits'] ?? 0);
            $rawRem = (int) ($p['credits_remaining'] ?? 0);
            if ($rawTotal >= 4000) {
                $p['credits_total'] = max(1, intdiv($rawTotal, 100));
                $p['credits_remaining'] = max(0, intdiv($rawRem, 100));
            }
        }

        $exp = (int) ($p['expires_epoch'] ?? 0);
        if ($exp <= 0 && !empty($p['expires_at'])) {
            $parsedExp = is_numeric($p['expires_at'])
                ? (int) $p['expires_at']
                : @strtotime((string) $p['expires_at']);
            $exp = $parsedExp !== false ? (int) $parsedExp : 0;
        }

        $rem = max(0, (int) ($p['credits_remaining'] ?? 0));
        $init = max(0, (int) ($p['credits_total'] ?? $p['initial_credits'] ?? 0));
        $isActive = ($exp > $now && $rem > 0);
        $class = grid402_pass_activity_class($p);
        $inventory[$class]['issued']++;
        $inventory[$class]['active'] += (int) $isActive;
        if ($isActive && ($p['usage_count'] ?? null) === 0 && $rem === $init) {
            $inventory[$class]['idle_active']++;
        }
        $inventory[$class]['total_credits'] += $init;
        $inventory[$class]['remaining_credits'] += $rem;

        $tierLower = strtolower(trim((string) ($p['tier'] ?? '')));
        $modeLower = strtolower(trim((string) ($p['mode'] ?? '')));
        $txLower = strtolower(trim((string) ($p['tx_hash'] ?? '')));
        $usdcDepLower = strtolower(trim((string) ($p['usdc_deposited'] ?? '')));
        $passIdLower = strtolower(trim((string) ($p['pass_id'] ?? (is_string($passKey) ? $passKey : ''))));

        $isSandbox = ($modeLower === 'sandbox')
            || ($tierLower === 'sandbox')
            || str_starts_with($passIdLower, 'demo')
            || str_contains($usdcDepLower, 'sandbox');
        $isPromo = !$isSandbox && (
            !empty($p['promo_code'])
            || str_starts_with($tierLower, 'promo_')
            || str_starts_with($txLower, 'promo:')
            || str_contains($usdcDepLower, 'promo')
        );

        $totalCredits += $init;
        $remainingCredits += $rem;
        if ($isActive) {
            $active++;
            $activeRemainingCredits += $rem;
        }

        if ($isSandbox) {
            $sandboxPasses++;
            if ($isActive) {
                $activeSandboxPasses++;
            }
        } elseif ($isPromo) {
            $promoPasses++;
            $promoRemainingCredits += $rem;
            if ($isActive) {
                $activePromoPasses++;
            }
        } else {
            $paidPasses++;
            $paidTotalCredits += $init;
            $paidRemainingCredits += $rem;
            if ($isActive) {
                $activePaidPasses++;
                $paidActiveRemainingCredits += $rem;
            }
        }
    }
    return [
        'total_issued' => $total,
        'active_passes' => $active,
        'total_credits' => $totalCredits,
        'remaining_credits' => $remainingCredits,
        'active_remaining_credits' => $activeRemainingCredits,
        'paid_passes' => $paidPasses,
        'active_paid_passes' => $activePaidPasses,
        'paid_total_credits' => $paidTotalCredits,
        'paid_remaining_credits' => $paidRemainingCredits,
        'paid_active_remaining_credits' => $paidActiveRemainingCredits,
        'sandbox_passes' => $sandboxPasses,
        'active_sandbox_passes' => $activeSandboxPasses,
        'promo_passes' => $promoPasses,
        'active_promo_passes' => $activePromoPasses,
        'promo_remaining_credits' => $promoRemainingCredits,
        'classified_inventory' => $inventory,
    ];
}

/**
 * Computa indicadores analíticos avançados para o painel administrativo:
 * - ARPU (Ticket Médio em USDC e BRL)
 * - SLA Técnico (Disponibilidade HTTP sem erros 5xx %)
 * - Taxa de Adoção de Sandbox (%)
 * - Histórico Diário ordenado dos últimos 14 dias (com preenchimento contínuo)
 * - Top Agentes / IPs Consumidores (anonimizados conforme LGPD)
 * - Rentabilidade Estimada por Micro-Serviço com base nos preços de tabela USDC
 * - Estatísticas de Passes de Sessão Web3 Ativos
 */
function grid402_compute_admin_analytics(array $metrics, float $usdRate = 5.50, ?int $cutoff = null): array {
    $totalRequests = (int)($metrics['total_requests'] ?? 0);
    $totalPaid = (int)($metrics['total_paid_requests'] ?? 0);
    $totalSandbox = (int)($metrics['total_sandbox_requests'] ?? 0);
    $totalRevenueUsdc = (float)($metrics['total_revenue_usdc'] ?? 0.0);
    $statusCounts = is_array($metrics['status_counts'] ?? null) ? $metrics['status_counts'] : [];
    $serviceCounts = is_array($metrics['service_counts'] ?? null) ? $metrics['service_counts'] : [];
    $servicePaidCounts = is_array($metrics['service_paid_counts'] ?? null) ? $metrics['service_paid_counts'] : [];
    $serviceRevenueUsdc = is_array($metrics['service_revenue_usdc'] ?? null) ? $metrics['service_revenue_usdc'] : [];
    $recentEvents = is_array($metrics['recent_events'] ?? null) ? $metrics['recent_events'] : [];
    $rawDaily = is_array($metrics['daily'] ?? null) ? $metrics['daily'] : [];

    // 1. ARPU (Ticket Médio por consulta paga)
    $arpuUsdc = $totalPaid > 0 ? round($totalRevenueUsdc / $totalPaid, 6) : 0.0;
    $arpuBrl = round($arpuUsdc * $usdRate, 4);

    // 2. SLA Técnico sem erros 5xx (desafios 402 e page_views 200 HTML sao comportamento esperado)
    $ok200 = (int)($statusCounts['200'] ?? 0);
    $error5xx = (int)($statusCounts['500'] ?? 0)
        + (int)($statusCounts['502'] ?? 0)
        + (int)($statusCounts['503'] ?? 0)
        + (int)($statusCounts['504'] ?? 0);
    $technicalSuccessRate = $totalRequests > 0 ? round((max(0, $totalRequests - $error5xx) / $totalRequests) * 100, 1) : 100.0;
    $http200Rate = $totalRequests > 0 ? round(($ok200 / $totalRequests) * 100, 1) : 100.0;

    // 3. Taxa de Adoção Sandbox (%)
    $sandboxRate = $totalRequests > 0 ? round(($totalSandbox / $totalRequests) * 100, 1) : 0.0;

    // 4. Histórico dos últimos 14 dias contínuo (preenchendo eventuais dias sem tráfego)
    $dailyHistory14d = [];
    $todayTs = strtotime(grid402_metrics_day_of(gmdate('c', $cutoff ?? time())) . ' UTC');
    for ($i = 13; $i >= 0; $i--) {
        $dayStr = gmdate('Y-m-d', $todayTs - ($i * 86400));
        $dayData = $rawDaily[$dayStr] ?? ['requests' => 0, 'page_views' => 0, 'paid' => 0, 'usdc' => 0.0];
        $coverage = grid402_query_coverage_window($dayData);
        $coverageLabel = match ($coverage['status']) {
            'verified_window' => 'Após ' . (new DateTimeImmutable($coverage['from_utc']))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('H:i:s')
                . ' até ' . (new DateTimeImmutable($coverage['through_utc']))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('H:i:s')
                . ' (Brasília) · API e MCP · Total do dia: N/D',
            'partial' => 'Cobertura parcial',
            default => 'Sem cobertura',
        };
        $dailyHistory14d[] = [
            'date' => $dayStr,
            'label' => gmdate('d/m', strtotime($dayStr)),
            'requests' => (int)($dayData['requests'] ?? 0),
            'page_views' => (int)($dayData['page_views'] ?? 0),
            'paid' => (int)($dayData['paid'] ?? 0),
            'legacy_paid' => $rawDaily[$dayStr]['paid'] ?? null,
            'commercial_queries' => $coverage['counts']['commercial'] ?? null,
            'commercial_coverage_label' => $coverageLabel,
            'usdc' => (float)($dayData['usdc'] ?? 0.0),
        ];
    }

    // 5. Top Agentes / IPs Consumidores (LGPD) a partir de recent_events
    $ipAggregates = [];
    foreach ($recentEvents as $ev) {
        $maskedIp = (string)($ev['ip_masked'] ?? 'xxx.xxx.xxx.xxx');
        if (!isset($ipAggregates[$maskedIp])) {
            $ipAggregates[$maskedIp] = [
                'ip_masked' => $maskedIp,
                'country_code' => null,
                'total' => 0,
                'paid' => 0,
                'sandbox' => 0,
                'challenges' => 0,
                'blocked' => 0,
                'services' => [],
                'last_seen' => (string)($ev['timestamp'] ?? ''),
            ];
        }
        if ($ipAggregates[$maskedIp]['country_code'] === null && !empty($ev['country_code'])) {
            $evCc = function_exists('grid402_normalize_country_code')
                ? grid402_normalize_country_code((string) $ev['country_code'])
                : strtoupper(trim((string) $ev['country_code']));
            if ($evCc !== null && $evCc !== '') {
                $ipAggregates[$maskedIp]['country_code'] = $evCc;
            }
        }
        $ipAggregates[$maskedIp]['total']++;
        $evType = (string)($ev['type'] ?? '');
        $status = (int)($ev['status'] ?? 200);
        if ($evType === 'paid' || !empty($ev['is_paid'])) {
            $ipAggregates[$maskedIp]['paid']++;
        } elseif ($evType === 'sandbox') {
            $ipAggregates[$maskedIp]['sandbox']++;
        } elseif ($status === 402 || $evType === 'challenge_402') {
            $ipAggregates[$maskedIp]['challenges']++;
        } elseif ($status === 403 || $evType === 'blocked_403') {
            $ipAggregates[$maskedIp]['blocked']++;
        }

        $svc = (string)($ev['service'] ?? '');
        if ($svc !== '') {
            $ipAggregates[$maskedIp]['services'][$svc] = ($ipAggregates[$maskedIp]['services'][$svc] ?? 0) + 1;
        }
    }

    // Ordena os IPs por maior total de requisições
    uasort($ipAggregates, fn($a, $b) => $b['total'] <=> $a['total']);
    $topConsumers = [];
    $rank = 1;
    foreach ($ipAggregates as $ip => $data) {
        // Encontra o serviço favorito deste IP
        arsort($data['services']);
        $favService = key($data['services']) ?: 'forex';
        
        // Perfil heurístico do consumidor
        $profile = 'Agente IA';
        if ($data['paid'] > 0) {
            $profile = 'Agente Pagador (x402)';
        } elseif ($data['sandbox'] > 0) {
            $profile = 'Dev em Teste (Sandbox)';
        } elseif ($data['challenges'] > 5 && $data['paid'] === 0) {
            $profile = 'Agente sem Wallet';
        }

        $topConsumers[] = [
            'rank' => $rank++,
            'ip_masked' => $data['ip_masked'],
            'country_code' => $data['country_code'],
            'total' => $data['total'],
            'paid' => $data['paid'],
            'sandbox' => $data['sandbox'],
            'challenges' => $data['challenges'],
            'favorite_service' => $favService,
            'profile' => $profile,
            'last_seen' => $data['last_seen'],
        ];
        if ($rank > 10) {
            break;
        }
    }

    // 6. Receita Real por Micro-Serviço (apenas consultas pagas reais; NUNCA multiplica service_counts bruto com 402/sandbox/erros)
    $pricingTable = [
        'dossier' => 0.0500,
        'compliance' => 0.0300,
        'kyb-audit' => 0.0250,
        'ofac' => 0.0200,
        'lei' => 0.0100,
        'cnpj' => 0.0100,
        'domain-audit' => 0.0150,
        'market-snapshot' => 0.0150,
        'sanctions' => 0.0100,
        'simples' => 0.0100,
        'pass' => 2.0000,
        'pass-emitir' => 2.0000,
        'extract' => 0.0050,
        'email-verify' => 0.0050,
        'notarize' => 0.0050,
        'forex' => 0.0050,
        'crypto' => 0.0050,
        'indicators' => 0.0050,
        'holidays' => 0.0050,
        'workdays' => 0.0050,
        'global-markets' => 0.0050,
        'dns' => 0.0050,
        'ssl' => 0.0050,
        'asn' => 0.0050,
        'cep' => 0.0050,
        'summary' => 0.0000,
    ];

    $allSvcKeys = array_values(array_unique(array_merge(
        array_keys($serviceCounts),
        array_keys($servicePaidCounts),
        array_keys($serviceRevenueUsdc)
    )));

    $serviceRevenue = [];
    foreach ($allSvcKeys as $svcName) {
        $svcName = (string) $svcName;
        $rawCount = (int) ($serviceCounts[$svcName] ?? 0);
        $paidCount = (int) ($servicePaidCounts[$svcName] ?? 0);
        $realUsdc = round((float) ($serviceRevenueUsdc[$svcName] ?? 0.0), 4);
        $price = $pricingTable[$svcName] ?? 0.0050;
        // Prioriza receita real acumulada; fallback estritamente sobre service_paid_counts (nunca sobre 402/sandbox/erros)
        $computedUsdc = $realUsdc > 0.0
            ? $realUsdc
            : ($paidCount > 0 ? round($paidCount * $price, 4) : 0.0);
        $serviceRevenue[$svcName] = [
            'service' => $svcName,
            'count' => $rawCount,
            'paid_count' => $paidCount,
            'unit_price' => $price,
            'real_usdc' => $realUsdc,
            'estimated_usdc' => $computedUsdc,
        ];
    }
    // Ordena da maior receita real/paga para a menor
    uasort($serviceRevenue, static function (array $a, array $b): int {
        return ($b['real_usdc'] <=> $a['real_usdc'])
            ?: ($b['estimated_usdc'] <=> $a['estimated_usdc'])
            ?: ($b['paid_count'] <=> $a['paid_count'])
            ?: ($b['count'] <=> $a['count']);
    });

    $latencySamples = is_array($metrics['latency_samples_ms'] ?? null) ? $metrics['latency_samples_ms'] : [];
    $latencyP50 = grid402_calculate_percentile($latencySamples, 50.0);
    $latencyP95 = grid402_calculate_percentile($latencySamples, 95.0);

    // 7. Faturamento Acumulado por País (country_revenue)
    $rawCountryRev = is_array($metrics['country_revenue'] ?? null) ? $metrics['country_revenue'] : [];
    $countryTotalUsdc = 0.0;
    $countryTotalPaid = 0;
    foreach ($rawCountryRev as $cRow) {
        if (!is_array($cRow)) {
            continue;
        }
        $countryTotalUsdc += (float) ($cRow['usdc'] ?? 0.0);
        $countryTotalPaid += (int) ($cRow['paid'] ?? 0);
    }
    $countryRevenueList = [];
    foreach ($rawCountryRev as $ccKey => $cRow) {
        if (!is_array($cRow)) {
            continue;
        }
        $paidCnt = (int) ($cRow['paid'] ?? 0);
        $revUsdc = round((float) ($cRow['usdc'] ?? 0.0), 4);
        if ($paidCnt <= 0 && $revUsdc <= 0.0) {
            continue;
        }
        $rawKey = strtoupper(trim((string) $ccKey));
        $normCc = function_exists('grid402_normalize_country_code')
            ? grid402_normalize_country_code($rawKey === 'UNKNOWN' ? null : $rawKey)
            : (($rawKey !== 'UNKNOWN' && preg_match('/^[A-Z]{2}$/', $rawKey) === 1) ? $rawKey : null);
        $ccFinal = $normCc ?? 'UNKNOWN';
        $cFmt = function_exists('grid402_format_country')
            ? grid402_format_country($normCc)
            : [
                'code' => $normCc ?? '',
                'name' => $normCc ?? 'Não identificado',
                'flag' => $normCc !== null ? '' : '🌐',
                'label' => $normCc ?? '🌐 Não identificado',
            ];
        if ($countryTotalUsdc > 0.0) {
            $sharePct = round(($revUsdc / $countryTotalUsdc) * 100, 1);
        } elseif ($countryTotalPaid > 0) {
            $sharePct = round(($paidCnt / $countryTotalPaid) * 100, 1);
        } else {
            $sharePct = 0.0;
        }
        $countryRevenueList[] = [
            'code' => $ccFinal,
            'name' => $cFmt['name'],
            'flag' => $cFmt['flag'],
            'label' => $cFmt['label'],
            'paid_count' => $paidCnt,
            'revenue_usdc' => $revUsdc,
            'revenue_brl' => round($revUsdc * $usdRate, 2),
            'share_pct' => $sharePct,
            'last_seen' => (string) ($cRow['last_seen'] ?? ''),
        ];
    }
    usort($countryRevenueList, static function (array $a, array $b): int {
        $cmpRev = $b['revenue_usdc'] <=> $a['revenue_usdc'];
        if ($cmpRev !== 0) {
            return $cmpRev;
        }
        $cmpPaid = $b['paid_count'] <=> $a['paid_count'];
        if ($cmpPaid !== 0) {
            return $cmpPaid;
        }
        if ($a['code'] === 'UNKNOWN' && $b['code'] !== 'UNKNOWN') {
            return 1;
        }
        if ($b['code'] === 'UNKNOWN' && $a['code'] !== 'UNKNOWN') {
            return -1;
        }
        return strcmp($a['code'], $b['code']);
    });

    return [
        'arpu_usdc' => $arpuUsdc,
        'arpu_brl' => $arpuBrl,
        'technical_success_rate' => $technicalSuccessRate,
        'http_200_rate' => $http200Rate,
        'http_200_count' => $ok200,
        'error_5xx_count' => $error5xx,
        'challenge_402_count' => (int)($statusCounts['402'] ?? 0),
        'total_bot_views' => (int)($metrics['total_bot_views'] ?? 0),
        'total_crawler_requests' => (int)($metrics['total_crawler_requests'] ?? 0),
        'real_api_requests' => max(0, $totalRequests - (int)($metrics['total_crawler_requests'] ?? 0)),
        'sandbox_rate' => $sandboxRate,
        'latency_p50_ms' => $latencyP50,
        'latency_p95_ms' => $latencyP95,
        'latency_samples_count' => count($latencySamples),
        'daily_history_14d' => $dailyHistory14d,
        'top_consumers' => $topConsumers,
        'service_paid_counts' => $servicePaidCounts,
        'service_revenue_usdc' => $serviceRevenueUsdc,
        'service_revenue' => array_values($serviceRevenue),
        'country_revenue' => $countryRevenueList,
        'passes_stats' => grid402_get_passes_stats(),
    ];
}

