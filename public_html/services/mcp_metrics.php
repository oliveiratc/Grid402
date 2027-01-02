<?php
/**
 * Grid402 // Telemetria Zero-DB e Zero-PII do Funil /mcp
 *
 * Persiste contadores atômicos (`flock(LOCK_EX)`) em `mcp_metrics.json`,
 * resistente à rotação de 10 MB do `requests.jsonl`, com cardinalidade
 * limitada para tools (38 oficiais; desconhecidas -> `_unknown`) e
 * categorias de falha (8 chaves fixas).
 *
 * Nenhum IP, email, token, assinatura ou payload é armazenado aqui.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    exit('Acesso direto proibido.');
}

/**
 * Resolve o caminho do arquivo de métricas MCP.
 */
function grid402_mcp_metrics_file(?string $overrideFile = null): string {
    if ($overrideFile !== null && trim($overrideFile) !== '') {
        return trim($overrideFile);
    }
    if (defined('GRID402_FILE_MCP_METRICS')) {
        return (string) GRID402_FILE_MCP_METRICS;
    }
    if (defined('GRID402_PRIVATE_DIR')) {
        return rtrim((string) GRID402_PRIVATE_DIR, '/\\') . '/mcp_metrics.json';
    }
    return dirname(__DIR__) . '/private_data/mcp_metrics.json';
}

/**
 * Allowlist fechada de categorias de falha de pagamento (cardinalidade controlada).
 *
 * @return string[]
 */
function grid402_mcp_failure_category_keys(): array {
    return [
        'insufficient_funds',
        'invalid_proof',
        'sandbox_rate_limited',
        'expired_authorization',
        'replay_detected',
        'settlement_unavailable',
        'payment_rejected',
        'other',
    ];
}

/**
 * Rótulos amigáveis em PT-BR para categorias de falha no /admin.
 *
 * @return array<string, string>
 */
function grid402_mcp_failure_category_labels(): array {
    return [
        'insufficient_funds' => 'Saldo insuficiente (insufficient_funds)',
        'invalid_proof' => 'Prova inválida / HTTP 400',
        'sandbox_rate_limited' => 'Cota Sandbox atingida (429)',
        'expired_authorization' => 'Autorização expirada',
        'replay_detected' => 'Replay / bloqueio 403',
        'settlement_unavailable' => 'Facilitador / RPC indisponível (503)',
        'payment_rejected' => 'Pagamento rejeitado',
        'other' => 'Outros',
    ];
}

/**
 * Allowlist fechada das 45 ferramentas oficiais do Grid402 MCP.
 * Qualquer nome fora dela é agrupado em `_unknown`.
 *
 * @return string[]
 */
function grid402_mcp_known_tools(): array {
    return [
        'grid402_summary',
        'grid402_verify',
        'grid402_pass_balance',
        'grid402_forex',
        'grid402_crypto',
        'grid402_dns',
        'grid402_ssl',
        'grid402_asn',
        'grid402_domain_audit',
        'grid402_kyb_audit',
        'grid402_get_dossier_360',
        'grid402_market_snapshot',
        'grid402_cep',
        'grid402_cnpj',
        'grid402_indicators',
        'grid402_bcb_sgs',
        'grid402_inflation_br',
        'grid402_macro_br',
        'grid402_holidays',
        'grid402_workdays',
        'grid402_sanctions',
        'grid402_tcu_inidoneos',
        'grid402_cvm_participants',
        'grid402_bcb_proibidos',
        'grid402_simples',
        'grid402_compliance',
        'grid402_lei',
        'grid402_abn',
        'grid402_ofac',
        'grid402_notarize',
        'grid402_global_markets',
        'grid402_extract',
        'grid402_email_verify',
        'grid402_cnj_extract',
        'grid402_monetary_correction',
        'grid402_ddd_anatel',
        'grid402_token_safety',
        'grid402_prediction_markets',
        'grid402_sec_company',
        'grid402_vuln_audit',
        'grid402_chain_telemetry',
        'grid402_x402_guard',
        'grid402_decripto',
        'grid402_batch',
        'grid402_pass',
    ];
}

/**
 * Sanitiza o nome da ferramenta contra a allowlist oficial.
 */
function grid402_mcp_normalize_tool_name(string $tool): string {
    $clean = strtolower(trim($tool));
    static $knownMap = null;
    if ($knownMap === null) {
        $knownMap = array_fill_keys(grid402_mcp_known_tools(), true);
    }
    return isset($knownMap[$clean]) ? $clean : '_unknown';
}

/**
 * Normaliza categoria de falha para uma das 8 chaves fixas.
 */
function grid402_mcp_normalize_failure_category(string $category, string $reason = '', int $httpCode = 402): string {
    $cat = strtolower(trim($category));
    $rsn = strtolower(trim($reason));
    $combined = $cat . ' ' . $rsn;

    if ($httpCode === 429 || $cat === 'sandbox_rate_limited') {
        return 'sandbox_rate_limited';
    }
    if (
        $cat === 'insufficient_funds'
        || str_contains($combined, 'insufficient_funds')
        || str_contains($combined, 'insufficient funds')
        || str_contains($combined, 'insufficient balance')
        || str_contains($combined, 'insufficient usdc')
        || str_contains($combined, 'balance is too low')
    ) {
        return 'insufficient_funds';
    }
    if ($cat === 'expired_authorization' || str_contains($combined, 'expired')) {
        return 'expired_authorization';
    }
    if ($cat === 'replay_detected' || str_contains($combined, 'replay')) {
        return 'replay_detected';
    }
    if (
        $cat === 'invalid_proof'
        || $httpCode === 400
        || str_contains($combined, 'invalid_proof')
        || str_contains($combined, 'invalid proof')
        || str_contains($combined, 'invalid signature')
        || str_contains($combined, 'malformed')
    ) {
        return 'invalid_proof';
    }
    if ($cat === 'settlement_unavailable' || $httpCode === 503 || str_contains($combined, 'unavailable') || str_contains($combined, 'timeout')) {
        return 'settlement_unavailable';
    }
    if (
        $cat === 'payment_rejected'
        || $cat === 'sandbox_pass_forbidden'
        || $cat === 'pass_for_pass_forbidden'
        || $cat === 'daily_limit_exceeded'
        || $cat === 'endpoint_restricted'
        || $cat === 'endpoint_not_allowed'
        || str_contains($combined, 'reject')
        || str_contains($combined, 'not_confirmed')
        || str_contains($combined, 'unconfirmed')
    ) {
        return 'payment_rejected';
    }
    return 'other';
}

/**
 * Estrutura padrão de contadores zerados de uma janela.
 *
 * @return array<string, int>
 */
function grid402_mcp_empty_counters(): array {
    return [
        'initialize' => 0,
        'tools_list' => 0,
        'free_calls' => 0,
        'paid_calls_ok' => 0,
        'challenges_402' => 0,
        'sandbox_calls' => 0,
        'payment_failures' => 0,
    ];
}

/**
 * Estrutura padrão inicial do arquivo `mcp_metrics.json`.
 *
 * @return array<string, mixed>
 */
function grid402_mcp_default_metrics(): array {
    $failures = [];
    foreach (grid402_mcp_failure_category_keys() as $k) {
        $failures[$k] = 0;
    }
    return [
        'version' => 1,
        'updated_at' => null,
        'totals' => grid402_mcp_empty_counters(),
        'failure_categories' => $failures,
        'tools' => [],
        'daily' => [],
    ];
}

/**
 * Retorna a data atual (`YYYY-MM-DD`) no fuso `America/Sao_Paulo`.
 */
function grid402_mcp_metrics_day(?int $timestamp = null): string {
    $tz = new DateTimeZone('America/Sao_Paulo');
    $dt = new DateTimeImmutable('@' . ($timestamp ?? time()));
    return $dt->setTimezone($tz)->format('Y-m-d');
}

/**
 * Remove dias fora da janela de retenção (padrão: 60 dias).
 *
 * @param array<string, mixed> $daily
 * @return array<string, mixed>
 */
function grid402_mcp_prune_daily(array $daily, int $retentionDays = 60, ?int $nowTs = null): array {
    $tz = new DateTimeZone('America/Sao_Paulo');
    $nowDt = (new DateTimeImmutable('@' . ($nowTs ?? time())))->setTimezone($tz);
    $cutoffDay = $nowDt->modify('-' . max(1, $retentionDays - 1) . ' days')->format('Y-m-d');
    foreach (array_keys($daily) as $dayKey) {
        if (!is_string($dayKey) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $dayKey) !== 1 || $dayKey < $cutoffDay) {
            unset($daily[$dayKey]);
        }
    }
    ksort($daily);
    return $daily;
}

/**
 * Registra atomicamente um evento no funil `/mcp` (Zero-DB, Zero-PII).
 * Nunca lança exceção nem interrompe a resposta JSON-RPC caso o disco falhe.
 *
 * Eventos válidos:
 * - `initialize`
 * - `tools_list`
 * - `free_call`
 * - `challenge_402`
 * - `paid_ok`
 * - `sandbox_call`
 * - `payment_failure`
 *
 * @param array<string, mixed> $meta  Apenas `failure_category`, `reason`, `http_code`, `timestamp` (sem PII!)
 */
function grid402_record_mcp_event(string $eventType, ?string $tool = null, array $meta = [], ?string $overrideFile = null): bool {
    $allowedEvents = [
        'initialize',
        'tools_list',
        'free_call',
        'challenge_402',
        'paid_ok',
        'sandbox_call',
        'payment_failure',
    ];
    if (!in_array($eventType, $allowedEvents, true)) {
        return false;
    }

    $file = grid402_mcp_metrics_file($overrideFile);
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }

    $nowTs = isset($meta['timestamp']) ? (int) $meta['timestamp'] : time();
    $day = grid402_mcp_metrics_day($nowTs);
    $toolKey = $tool !== null && trim($tool) !== '' ? grid402_mcp_normalize_tool_name($tool) : null;
    $normFailureCat = null;
    if ($eventType === 'payment_failure') {
        $normFailureCat = grid402_mcp_normalize_failure_category(
            (string) ($meta['failure_category'] ?? ''),
            (string) ($meta['reason'] ?? ''),
            (int) ($meta['http_code'] ?? 402)
        );
    }

    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return false;
    }

    $ok = false;
    try {
        if (!flock($fp, LOCK_EX)) {
            return false;
        }
        $data = function_exists('grid402_read_locked_json')
            ? grid402_read_locked_json($fp, [])
            : (@json_decode((string) stream_get_contents($fp), true) ?: []);
        if (!is_array($data) || empty($data)) {
            $data = grid402_mcp_default_metrics();
        }
        if (!isset($data['totals']) || !is_array($data['totals'])) {
            $data['totals'] = grid402_mcp_empty_counters();
        }
        if (!isset($data['failure_categories']) || !is_array($data['failure_categories'])) {
            $data['failure_categories'] = [];
        }
        foreach (grid402_mcp_failure_category_keys() as $fk) {
            $data['failure_categories'][$fk] = (int) ($data['failure_categories'][$fk] ?? 0);
        }
        if (!isset($data['tools']) || !is_array($data['tools'])) {
            $data['tools'] = [];
        }
        if (!isset($data['daily']) || !is_array($data['daily'])) {
            $data['daily'] = [];
        }
        if (!isset($data['daily'][$day]) || !is_array($data['daily'][$day])) {
            $data['daily'][$day] = grid402_mcp_empty_counters() + ['failure_categories' => []];
        }
        if (!isset($data['daily'][$day]['failure_categories']) || !is_array($data['daily'][$day]['failure_categories'])) {
            $data['daily'][$day]['failure_categories'] = [];
        }

        $counterField = match ($eventType) {
            'initialize' => 'initialize',
            'tools_list' => 'tools_list',
            'free_call' => 'free_calls',
            'challenge_402' => 'challenges_402',
            'paid_ok' => 'paid_calls_ok',
            'sandbox_call' => 'sandbox_calls',
            'payment_failure' => 'payment_failures',
        };

        $data['totals'][$counterField] = (int) ($data['totals'][$counterField] ?? 0) + 1;
        $data['daily'][$day][$counterField] = (int) ($data['daily'][$day][$counterField] ?? 0) + 1;

        if ($normFailureCat !== null) {
            $data['failure_categories'][$normFailureCat] = (int) ($data['failure_categories'][$normFailureCat] ?? 0) + 1;
            $data['daily'][$day]['failure_categories'][$normFailureCat] = (int) ($data['daily'][$day]['failure_categories'][$normFailureCat] ?? 0) + 1;
        }

        if ($toolKey !== null && in_array($eventType, ['free_call', 'challenge_402', 'paid_ok', 'sandbox_call', 'payment_failure'], true)) {
            if (!isset($data['tools'][$toolKey]) || !is_array($data['tools'][$toolKey])) {
                $data['tools'][$toolKey] = [
                    'free' => 0,
                    'challenges_402' => 0,
                    'paid_ok' => 0,
                    'sandbox' => 0,
                    'failures' => 0,
                ];
            }
            $toolField = match ($eventType) {
                'free_call' => 'free',
                'challenge_402' => 'challenges_402',
                'paid_ok' => 'paid_ok',
                'sandbox_call' => 'sandbox',
                'payment_failure' => 'failures',
            };
            $data['tools'][$toolKey][$toolField] = (int) ($data['tools'][$toolKey][$toolField] ?? 0) + 1;
        }

        $data['daily'] = grid402_mcp_prune_daily($data['daily'], 60, $nowTs);
        $data['version'] = 1;
        $data['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $nowTs);

        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($encoded)) {
            ftruncate($fp, 0);
            rewind($fp);
            $written = fwrite($fp, $encoded);
            fflush($fp);
            $ok = ($written === strlen($encoded));
        }
        flock($fp, LOCK_UN);
    } catch (Throwable $e) {
        return false;
    } finally {
        fclose($fp);
    }

    return $ok;
}

/**
 * Calcula taxas derivadas para uma janela de contadores.
 *
 * @param array<string, int> $counts
 * @return array<string, int|float>
 */
function grid402_mcp_decorate_window(array $counts): array {
    $init = (int) ($counts['initialize'] ?? 0);
    $list = (int) ($counts['tools_list'] ?? 0);
    $free = (int) ($counts['free_calls'] ?? 0);
    $paid = (int) ($counts['paid_calls_ok'] ?? 0);
    $ch402 = (int) ($counts['challenges_402'] ?? 0);
    $sandbox = (int) ($counts['sandbox_calls'] ?? 0);
    $fails = (int) ($counts['payment_failures'] ?? 0);

    $payableDenom = $paid + $ch402 + $fails;
    $convRate = $payableDenom > 0 ? round(($paid / $payableDenom) * 100, 1) : 0.0;
    $totalCalls = $free + $paid + $ch402 + $sandbox + $fails;
    $discToCall = $init > 0 ? round(($totalCalls / $init) * 100, 1) : 0.0;

    return [
        'initialize' => $init,
        'tools_list' => $list,
        'free_calls' => $free,
        'paid_calls_ok' => $paid,
        'challenges_402' => $ch402,
        'sandbox_calls' => $sandbox,
        'payment_failures' => $fails,
        'conversion_rate_pct' => $convRate,
        'discovery_to_call_pct' => $discToCall,
    ];
}

/**
 * Lê e consolida o resumo do funil `/mcp` para o `/admin` (`today`, `last_7d`, `total`).
 * Retorna zeros honestos com `available: false` caso o arquivo ainda não exista.
 *
 * @return array<string, mixed>
 */
function grid402_get_mcp_funnel_summary(?string $overrideFile = null, ?int $nowTs = null): array {
    $file = grid402_mcp_metrics_file($overrideFile);
    $exists = is_file($file);
    $raw = $exists ? @file_get_contents($file) : false;
    $decoded = is_string($raw) ? @json_decode($raw, true) : null;
    $data = (is_array($decoded) && !empty($decoded)) ? $decoded : grid402_mcp_default_metrics();

    $tz = new DateTimeZone('America/Sao_Paulo');
    $nowDt = (new DateTimeImmutable('@' . ($nowTs ?? time())))->setTimezone($tz);
    $todayKey = $nowDt->format('Y-m-d');

    $daily = is_array($data['daily'] ?? null) ? $data['daily'] : [];
    $todayRaw = is_array($daily[$todayKey] ?? null) ? $daily[$todayKey] : grid402_mcp_empty_counters();

    $last7Raw = grid402_mcp_empty_counters();
    $failKeys = grid402_mcp_failure_category_keys();
    $failTotal = array_fill_keys($failKeys, 0);
    $fail7d = array_fill_keys($failKeys, 0);

    $rawFailTotal = is_array($data['failure_categories'] ?? null) ? $data['failure_categories'] : [];
    foreach ($failKeys as $fk) {
        $failTotal[$fk] = (int) ($rawFailTotal[$fk] ?? 0);
    }

    for ($i = 0; $i < 7; $i++) {
        $dKey = $nowDt->modify('-' . $i . ' days')->format('Y-m-d');
        $row = is_array($daily[$dKey] ?? null) ? $daily[$dKey] : null;
        if ($row === null) {
            continue;
        }
        foreach (array_keys($last7Raw) as $cf) {
            $last7Raw[$cf] += (int) ($row[$cf] ?? 0);
        }
        $rowFails = is_array($row['failure_categories'] ?? null) ? $row['failure_categories'] : [];
        foreach ($failKeys as $fk) {
            $fail7d[$fk] += (int) ($rowFails[$fk] ?? 0);
        }
    }

    $totalsRaw = is_array($data['totals'] ?? null) ? $data['totals'] : grid402_mcp_empty_counters();

    $toolsAgg = [];
    $rawTools = is_array($data['tools'] ?? null) ? $data['tools'] : [];
    foreach ($rawTools as $tName => $tRow) {
        if (!is_array($tRow)) {
            continue;
        }
        $free = (int) ($tRow['free'] ?? 0);
        $ch = (int) ($tRow['challenges_402'] ?? 0);
        $paid = (int) ($tRow['paid_ok'] ?? 0);
        $sb = (int) ($tRow['sandbox'] ?? 0);
        $fl = (int) ($tRow['failures'] ?? 0);
        $totalAct = $free + $ch + $paid + $sb + $fl;
        if ($totalAct <= 0) {
            continue;
        }
        $toolsAgg[] = [
            'tool' => (string) $tName,
            'free' => $free,
            'challenges_402' => $ch,
            'paid_ok' => $paid,
            'sandbox' => $sb,
            'failures' => $fl,
            'total' => $totalAct,
        ];
    }
    usort($toolsAgg, static function (array $a, array $b): int {
        if ($b['total'] !== $a['total']) {
            return $b['total'] <=> $a['total'];
        }
        return strcmp($a['tool'], $b['tool']);
    });

    return [
        'available' => $exists && is_array($decoded),
        'updated_at' => isset($data['updated_at']) ? (string) $data['updated_at'] : null,
        'auto_trial_daily_limit' => defined('MCP_AUTO_TRIAL_DAILY_LIMIT') ? (int) MCP_AUTO_TRIAL_DAILY_LIMIT : 0,
        'today' => grid402_mcp_decorate_window($todayRaw),
        'last_7d' => grid402_mcp_decorate_window($last7Raw),
        'total' => grid402_mcp_decorate_window($totalsRaw),
        'top_tools' => array_slice($toolsAgg, 0, 10),
        'failure_categories' => [
            'total' => $failTotal,
            'last_7d' => $fail7d,
        ],
        'failure_category_labels' => grid402_mcp_failure_category_labels(),
    ];
}
