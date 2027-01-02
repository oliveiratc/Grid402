<?php
/**
 * Grid402 - Checkout Mercado Pago (Pix Transparente + Checkout Pro)
 *
 * Permite compra de Session Passes (pass_g402_...) em BRL via API REST do Mercado Pago,
 * com persistencia atomica via flock(LOCK_EX), verificacao HMAC de webhook,
 * consulta ativa GET /v1/payments/{id} e emissao estritamente idempotente.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/metrics.php';
require_once dirname(__DIR__) . '/growth.php';
if (is_file(dirname(__DIR__) . '/logger.php')) {
    require_once dirname(__DIR__) . '/logger.php';
}
require_once __DIR__ . '/pass.php';
require_once __DIR__ . '/first_topup_promo.php';
if (is_file(__DIR__ . '/mailer.php')) {
    require_once __DIR__ . '/mailer.php';
}
if (is_file(__DIR__ . '/geoip.php')) {
    require_once __DIR__ . '/geoip.php';
}

/**
 * Tabela oficial de pacotes em BRL vinculados aos Session Passes.
 */
function grid402_mp_packages(): array {
    return [
        'micro' => [
            'tier' => 'micro',
            'label' => 'Micro Pass (5 Dossiês)',
            'amount_brl' => 4.90,
            'raw_usdc_units' => 250000, // 0.25 USDC equiv. -> 50 creditos (5 dossies KYB ou 50 req padrao)
            'credits' => 50,
            'ttl_days' => 90,
        ],
        'starter' => [
            'tier' => 'starter',
            'label' => 'Starter Pass',
            'amount_brl' => 12.00,
            'raw_usdc_units' => 2000000, // 2 USDC -> 400 creditos (1 credito = 0.0050 USDC)
            'credits' => 400,
            'ttl_days' => 180,
        ],
        'pro' => [
            'tier' => 'pro',
            'label' => 'Pro / Agent Pass',
            'amount_brl' => 29.00,
            'raw_usdc_units' => 5000000, // 5 USDC -> 1.000 base + 200 bonus (+20%) = 1.200 creditos
            'credits' => 1200,
            'ttl_days' => 180,
        ],
        'fleet' => [
            'tier' => 'fleet',
            'label' => 'Fleet / Enterprise Pass',
            'amount_brl' => 115.00,
            'raw_usdc_units' => 20000000, // 20 USDC -> 4.000 base + 2.000 bonus (+50%) = 6.000 creditos
            'credits' => 6000,
            'ttl_days' => 365,
        ],
        'finance_pack' => [
            'tier' => 'finance_pack',
            'label' => 'Passe Financeiro & Automação',
            'amount_brl' => 29.90,
            'raw_usdc_units' => 5000000, // 5 USDC equiv. -> 10.000 creditos dedicados
            'credits' => 10000,
            'ttl_days' => 365,
        ],
    ];
}

function grid402_mp_is_sandbox(): bool {
    if (isset($GLOBALS['grid402_mp_sandbox_override'])) {
        return (bool) $GLOBALS['grid402_mp_sandbox_override'];
    }
    return defined('GRID402_MP_SANDBOX') ? (bool) GRID402_MP_SANDBOX : false;
}

function grid402_mp_access_token(): string {
    if (isset($GLOBALS['grid402_mp_token_override'])) {
        return trim((string) $GLOBALS['grid402_mp_token_override']);
    }
    return defined('GRID402_MP_ACCESS_TOKEN') ? trim((string) GRID402_MP_ACCESS_TOKEN) : '';
}

function grid402_mp_webhook_secret(): string {
    if (isset($GLOBALS['grid402_mp_webhook_secret_override'])) {
        return trim((string) $GLOBALS['grid402_mp_webhook_secret_override']);
    }
    return defined('GRID402_MP_WEBHOOK_SECRET') ? trim((string) GRID402_MP_WEBHOOK_SECRET) : '';
}

function grid402_mp_expected_collector_id(): string {
    if (isset($GLOBALS['grid402_mp_collector_id_override'])) {
        return trim((string) $GLOBALS['grid402_mp_collector_id_override']);
    }
    return function_exists('grid402_env') ? trim((string) grid402_env('GRID402_MP_COLLECTOR_ID', '')) : '';
}

function grid402_mp_orders_file(): string {
    if (defined('GRID402_FILE_MP_ORDERS')) {
        return GRID402_FILE_MP_ORDERS;
    }
    $dir = defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : (dirname(__DIR__) . '/private_data');
    return $dir . '/mp_orders.json';
}

/**
 * Executa operacao atomica sobre mp_orders.json protegido por flock(LOCK_EX).
 * O callback recebe (&$store) e retorna [mixed $result, bool $dirty].
 */
function grid402_mp_with_orders(callable $callback): mixed {
    $file = grid402_mp_orders_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $fp = fopen($file, 'c+');
    if (!$fp) {
        return null;
    }

    $result = null;
    if (flock($fp, LOCK_EX)) {
        $store = grid402_read_locked_json($fp, []);
        if (!isset($store['orders']) || !is_array($store['orders'])) {
            $store['orders'] = [];
        }
        if (!isset($store['payment_map']) || !is_array($store['payment_map'])) {
            $store['payment_map'] = [];
        }

        [$result, $dirty] = $callback($store);

        if ($dirty) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($fp);
        }
        flock($fp, LOCK_UN);
    }

    fclose($fp);
    return $result;
}

/**
 * Cliente HTTP para a API REST do Mercado Pago com suporte a transporte de teste.
 * Retorna ['status' => int, 'data' => array, 'error' => string].
 */
function grid402_mp_http(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null): array {
    if (is_callable($GLOBALS['grid402_mp_http_transport'] ?? null)) {
        return ($GLOBALS['grid402_mp_http_transport'])($method, $path, $body, $idempotencyKey);
    }

    $token = grid402_mp_access_token();
    if ($token === '') {
        return ['status' => 0, 'data' => [], 'error' => 'MP_ACCESS_TOKEN ausente.'];
    }

    $base = defined('GRID402_MP_API_BASE') ? GRID402_MP_API_BASE : 'https://api.mercadopago.com';
    $url = rtrim($base, '/') . $path;

    $headers = [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    if ($idempotencyKey !== null && $idempotencyKey !== '') {
        $headers[] = 'X-Idempotency-Key: ' . $idempotencyKey;
    }

    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_USERAGENT => 'Grid402-MercadoPago-Client/1.0',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = (string) json_encode($body, JSON_UNESCAPED_SLASHES);
    }
    curl_setopt_array($ch, $opts);

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if (!is_string($raw) || $status === 0) {
        return ['status' => 0, 'data' => [], 'error' => $curlErr !== '' ? $curlErr : 'Falha de rede ao consultar Mercado Pago.'];
    }

    $decoded = @json_decode($raw, true);
    return [
        'status' => $status,
        'data' => is_array($decoded) ? $decoded : [],
        'error' => '',
    ];
}

/**
 * Extrai detalhe diagnóstico útil de erro do gateway Mercado Pago sem expor tokens ou credenciais.
 */
function grid402_mp_sanitize_error_detail(array $resp, string $fallback): string {
    $parts = [];
    $httpStatus = (int) ($resp['status'] ?? 0);
    if ($httpStatus > 0) {
        $parts[] = 'HTTP ' . $httpStatus;
    }

    $data = is_array($resp['data'] ?? null) ? $resp['data'] : [];
    $msg = trim((string) ($data['message'] ?? ''));
    $err = trim((string) ($data['error'] ?? ''));
    if ($msg !== '') {
        $parts[] = $msg;
    } elseif ($err !== '') {
        $parts[] = $err;
    }

    if (isset($data['cause']) && is_array($data['cause']) && isset($data['cause'][0]) && is_array($data['cause'][0])) {
        $c0 = $data['cause'][0];
        $cCode = trim((string) ($c0['code'] ?? ''));
        $cDesc = trim((string) ($c0['description'] ?? ''));
        if ($cCode !== '' || $cDesc !== '') {
            $parts[] = 'cause=' . trim($cCode . ($cDesc !== '' ? (': ' . $cDesc) : ''));
        }
    }

    $transportErr = trim((string) ($resp['error'] ?? ''));
    if ($transportErr !== '' && empty($parts)) {
        $parts[] = $transportErr;
    }

    $detail = !empty($parts) ? implode(' | ', $parts) : $fallback;
    // Redação estrita de tokens/segredos antes de retornar ou gravar em log
    $detail = preg_replace('/Bearer\s+[A-Za-z0-9._-]+/i', 'Bearer [REDACTED]', $detail) ?? $detail;
    $detail = preg_replace('/(?:APP_USR|TEST|whsec)_[A-Za-z0-9_-]+/i', '[MP_SECRET_REDACTED]', $detail) ?? $detail;
    $detail = preg_replace('/(?:APP_USR|TEST)-[A-Za-z0-9_-]+/i', '[MP_TOKEN_REDACTED]', $detail) ?? $detail;
    $detail = preg_replace('/[\r\n\t]+/', ' ', trim($detail)) ?? trim($detail);
    return substr($detail, 0, 220);
}

/**
 * Registra erro do gateway Mercado Pago no log estruturado JSONL sem vazar credenciais.
 */
function grid402_mp_log_gateway_error(string $operation, string $safeDetail, int $httpCode = 502): void {
    if (function_exists('grid402_log_request')) {
        grid402_log_request([
            'service' => 'pass-mp',
            'status' => $httpCode,
            'payment_source' => 'mercadopago',
            'error' => 'MercadoPagoGatewayError[' . $operation . ']: ' . $safeDetail,
            'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? 'POST'),
        ]);
    }
}

/**
 * Gera QR Code SVG simples em base64 para o modo sandbox sem dependencias externas.
 */
function grid402_mp_sandbox_qr_base64(string $orderId, float $amountBrl): string {
    $label = htmlspecialchars($orderId . ' | R$ ' . number_format($amountBrl, 2, ',', '.'), ENT_QUOTES, 'UTF-8');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="220" height="220" viewBox="0 0 220 220">'
        . '<rect width="220" height="220" fill="#ffffff"/>'
        . '<rect x="16" y="16" width="52" height="52" fill="#060B19"/><rect x="24" y="24" width="36" height="36" fill="#fff"/><rect x="32" y="32" width="20" height="20" fill="#060B19"/>'
        . '<rect x="152" y="16" width="52" height="52" fill="#060B19"/><rect x="160" y="24" width="36" height="36" fill="#fff"/><rect x="168" y="32" width="20" height="20" fill="#060B19"/>'
        . '<rect x="16" y="152" width="52" height="52" fill="#060B19"/><rect x="24" y="160" width="36" height="36" fill="#fff"/><rect x="32" y="168" width="20" height="20" fill="#060B19"/>'
        . '<rect x="88" y="88" width="44" height="44" fill="#0052FF"/>'
        . '<text x="110" y="196" font-family="monospace" font-size="9" text-anchor="middle" fill="#060B19">SANDBOX PIX</text>'
        . '<title>' . $label . '</title></svg>';
    return base64_encode($svg);
}

/**
 * Lista oficial de endpoints permitidos no pacote dedicado finance_pack.
 *
 * @return array<int, string>
 */
function grid402_mp_finance_pack_endpoints(): array {
    return ['forex', 'workdays', 'holidays', 'indicators'];
}

/**
 * Verifica se o Session Pass alvo é compatível com recarga (top-up) de finance_pack.
 * Apenas passes já restritos ao escopo finance_pack (allowed_endpoints não-vazio e subconjunto
 * exclusivo dos endpoints financeiros, com tier finance_pack) podem receber top-up finance_pack.
 */
function grid402_mp_is_finance_pack_compatible_pass(array $passStatus): bool {
    $targetTier = strtolower(trim((string) ($passStatus['tier'] ?? '')));
    if ($targetTier !== 'finance_pack') {
        return false;
    }
    $rawAllowed = is_array($passStatus['allowed_endpoints'] ?? null) ? $passStatus['allowed_endpoints'] : [];
    $allowed = array_values(array_unique(array_filter(array_map(
        static fn($ep): string => strtolower(trim((string) $ep)),
        $rawAllowed
    ))));
    if (empty($allowed)) {
        return false;
    }
    $financeEndpoints = grid402_mp_finance_pack_endpoints();
    return empty(array_diff($allowed, $financeEndpoints));
}

/**
 * Valida token opcional para recarga (top-up) antes de abrir cobranca no Mercado Pago.
 */
function grid402_mp_validate_topup_token(string $topupToken, string $tier = ''): array {
    $clean = strtolower(trim($topupToken));
    if ($clean === '') {
        return ['valid' => true, 'token' => ''];
    }
    if (grid402_pass_verify_token_format($clean) === null) {
        return [
            'valid' => false,
            'code' => 400,
            'error' => 'InvalidTopupToken',
            'message' => 'Token pass_g402_... informado para recarga e invalido.',
        ];
    }
    $status = grid402_get_session_pass_status($clean);
    if (empty($status['ok'])) {
        return [
            'valid' => false,
            'code' => 404,
            'error' => 'TopupPassNotFound',
            'message' => 'Session Pass informado para recarga nao foi encontrado.',
        ];
    }
    if (strtolower(trim($tier)) === 'finance_pack' && !grid402_mp_is_finance_pack_compatible_pass($status)) {
        return [
            'valid' => false,
            'code' => 400,
            'error' => 'IncompatibleTopupTier',
            'message' => 'Top-up do pacote finance_pack so e permitido em Session Passes restritos ao finance_pack (forex, workdays, holidays, indicators). Para passes irrestritos, crie um novo finance_pack ou recarregue com micro, starter, pro ou fleet.',
        ];
    }
    return [
        'valid' => true,
        'token' => (string) ($status['pass_token'] ?? $clean),
        'status' => $status,
    ];
}

/**
 * Normaliza a origem (source) informada no checkout Pix para uma whitelist curta.
 */
function grid402_mp_normalize_source(string $source): string {
    $norm = strtolower(trim($source));
    $allowed = ['pass', 'playground_429', 'dossie_kyb', 'lote_cnpj', 'api'];
    return in_array($norm, $allowed, true) ? $norm : 'direct';
}

/**
 * Calcula HMAC-SHA256 pseudonimizado do IP do cliente (Zero-PII / LGPD).
 */
function grid402_mp_client_ip_hmac(): string {
    $ip = function_exists('grid402_get_trusted_client_ip')
        ? (string) grid402_get_trusted_client_ip()
        : (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $secret = function_exists('grid402_ip_hash_secret') ? grid402_ip_hash_secret('grid402_ip_salt') : (defined('GRID402_CRON_SECRET') ? (string) GRID402_CRON_SECRET : 'grid402_ip_salt');
    return 'ip_' . substr(hash_hmac('sha256', trim($ip), $secret), 0, 24);
}

/**
 * Cria cobranca Pix transparente para o pacote escolhido (com suporte opcional a topup_token, source e controle de reuso).
 */
function grid402_mp_create_pix(string $tier, string $email = '', string $topupToken = '', string $source = '', bool $measurePass = false, bool $allowReuse = true, string $couponCode = ''): array {
    $packages = grid402_mp_packages();
    $tierKey = strtolower(trim($tier));
    if (!isset($packages[$tierKey])) {
        return ['ok' => false, 'code' => 400, 'error' => 'InvalidTier', 'message' => 'Pacote invalido. Escolha micro, starter, pro, fleet ou finance_pack.'];
    }
    $pkg = $packages[$tierKey];

    $topupCheck = grid402_mp_validate_topup_token($topupToken, $tierKey);
    if (empty($topupCheck['valid'])) {
        return [
            'ok' => false,
            'code' => (int) ($topupCheck['code'] ?? 400),
            'error' => (string) ($topupCheck['error'] ?? 'InvalidTopupToken'),
            'message' => (string) ($topupCheck['message'] ?? 'Token de recarga invalido.'),
        ];
    }
    $cleanTopupToken = (string) ($topupCheck['token'] ?? '');
    $cleanSource = grid402_mp_normalize_source($source);
    $ipHmac = grid402_mp_client_ip_hmac();

    $sandbox = grid402_mp_is_sandbox();
    $hasTransport = is_callable($GLOBALS['grid402_mp_http_transport'] ?? null);
    if (!$sandbox && !$hasTransport && grid402_mp_access_token() === '') {
        return [
            'ok' => false,
            'code' => 503,
            'error' => 'MercadoPagoNotConfigured',
            'message' => 'Checkout em BRL (Mercado Pago) ainda nao configurado neste servidor. Utilize pagamento Web3 USDC ou habilite o modo sandbox.',
        ];
    }

    $orderId = 'mp_ord_' . bin2hex(random_bytes(8));
    $cleanEmail = filter_var(trim($email), FILTER_VALIDATE_EMAIL);
    $customerEmail = null;
    // Nunca enviar e-mail no dominio proprio do vendedor (@grid402.online), prevenindo bloqueio antifraude no Mercado Pago BR.
    if ($cleanEmail !== false && !str_ends_with(strtolower($cleanEmail), '@grid402.online')) {
        $payerEmail = $cleanEmail;
        if (!str_ends_with(strtolower($cleanEmail), '@pagador.grid402.app')) {
            $customerEmail = $cleanEmail;
        }
    } else {
        $fallbackEnv = function_exists('grid402_env') ? trim((string) grid402_env('GRID402_MP_FALLBACK_PAYER_EMAIL', '')) : '';
        if ($fallbackEnv !== '' && filter_var($fallbackEnv, FILTER_VALIDATE_EMAIL) !== false && !str_ends_with(strtolower($fallbackEnv), '@grid402.online')) {
            $payerEmail = $fallbackEnv;
        } else {
            $payerEmail = 'pix.' . substr($orderId, -8) . '@pagador.grid402.app';
        }
    }
    $domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
    $now = time();

    // Deduplicacao de Pix pendente (20 min padrao) + Rate limit anti-abuso por IP (10 min padrao)
    $dedupeWindow = function_exists('grid402_env')
        ? (int) grid402_env('GRID402_MP_PIX_DEDUPE_SECONDS', '1200')
        : 1200;
    $maxPer10m = function_exists('grid402_env')
        ? (int) grid402_env('GRID402_MP_PIX_RATE_LIMIT_10M', '8')
        : 8;
    $normEmailKey = strtolower((string) ($customerEmail ?? ''));
    $normCouponKey = function_exists('grid402_first_topup_normalize_coupon') ? grid402_first_topup_normalize_coupon($couponCode) : '';

    $preGate = grid402_mp_with_orders(static function (array &$store) use (
        $now,
        $dedupeWindow,
        $maxPer10m,
        $sandbox,
        $pkg,
        $cleanTopupToken,
        $ipHmac,
        $normEmailKey,
        $normCouponKey,
        $cleanSource,
        $measurePass,
        $allowReuse
    ): array {
        $orders = is_array($store['orders'] ?? null) ? $store['orders'] : [];

        // 1. Reaproveita Pix pendente equivalente ainda valido (quando permitido pelo chamador)
        if ($allowReuse && $dedupeWindow > 0) {
            $bestMatch = null;
            $bestCreated = -1;
            foreach ($orders as $o) {
                if (!is_array($o)) {
                    continue;
                }
                if (strtolower((string) ($o['status'] ?? '')) !== 'pending') {
                    continue;
                }
                if (strtolower((string) ($o['method'] ?? '')) !== 'pix') {
                    continue;
                }
                if ((bool) ($o['sandbox'] ?? false) !== $sandbox) {
                    continue;
                }
                if ((string) ($o['tier'] ?? '') !== (string) $pkg['tier']) {
                    continue;
                }
                if ((string) ($o['topup_token'] ?? '') !== $cleanTopupToken) {
                    continue;
                }
                if ((string) ($o['ip_hmac'] ?? '') !== $ipHmac) {
                    continue;
                }
                if (strtolower((string) ($o['payer_email'] ?? '')) !== $normEmailKey) {
                    continue;
                }
                if ((string) ($o['coupon_code'] ?? '') !== $normCouponKey) {
                    continue;
                }
                if (empty($o['qr_code'])) {
                    continue;
                }
                $createdAt = (int) ($o['created_at'] ?? 0);
                if ($createdAt <= 0 || ($now - $createdAt) >= $dedupeWindow) {
                    continue;
                }
                $expIso = trim((string) ($o['expires_at'] ?? ''));
                if ($expIso !== '') {
                    $expTs = strtotime($expIso);
                    if ($expTs !== false && $expTs <= ($now + 120)) {
                        continue;
                    }
                }
                if ($createdAt > $bestCreated) {
                    $bestCreated = $createdAt;
                    $bestMatch = $o;
                }
            }
            if ($bestMatch !== null) {
                $existingTopup = (string) ($bestMatch['topup_token'] ?? '');
                return [[
                    'action' => 'reuse',
                    'response' => [
                        'ok' => true,
                        'code' => 200,
                        'order_id' => (string) ($bestMatch['order_id'] ?? ''),
                        'tier' => (string) ($bestMatch['tier'] ?? $pkg['tier']),
                        'label' => (string) ($bestMatch['label'] ?? $pkg['label']),
                        'amount_brl' => (float) ($bestMatch['amount_brl'] ?? $pkg['amount_brl']),
                        'credits' => (int) ($bestMatch['credits'] ?? $pkg['credits']),
                        'ttl_days' => (int) ($bestMatch['ttl_days'] ?? $pkg['ttl_days']),
                        'status' => 'pending',
                        'sandbox' => (bool) ($bestMatch['sandbox'] ?? $sandbox),
                        'mp_payment_id' => (string) ($bestMatch['mp_payment_id'] ?? ''),
                        'qr_code' => (string) ($bestMatch['qr_code'] ?? ''),
                        'qr_code_base64' => (string) ($bestMatch['qr_code_base64'] ?? ''),
                        'qr_mime' => (string) ($bestMatch['qr_mime'] ?? 'image/png'),
                        'ticket_url' => (string) ($bestMatch['ticket_url'] ?? ''),
                        'expires_at' => (string) ($bestMatch['expires_at'] ?? gmdate('Y-m-d\TH:i:s\Z', $bestCreated + 1800)),
                        'topup_token' => ($existingTopup !== '' ? $existingTopup : null),
                        'mode' => ($existingTopup !== '' ? 'topup' : 'new'),
                        'source' => (string) ($bestMatch['source'] ?? $cleanSource),
                        ...($measurePass && ($bestMatch['source'] ?? null) === 'pass' && isset($bestMatch['pix_measurement_ref'])
                            ? ['measurement_ref' => $bestMatch['pix_measurement_ref']] : []),
                        'reused' => true,
                    ],
                ], false];
            }
        }

        // 2. Rate limit por IP para criacao de novas cobrancas Pix (janela 10 min)
        if ($maxPer10m > 0) {
            $recentCount = 0;
            $oldestInWindow = $now;
            foreach ($orders as $o) {
                if (!is_array($o)) {
                    continue;
                }
                if (strtolower((string) ($o['method'] ?? '')) !== 'pix') {
                    continue;
                }
                if ((string) ($o['ip_hmac'] ?? '') !== $ipHmac) {
                    continue;
                }
                $createdAt = (int) ($o['created_at'] ?? 0);
                if ($createdAt > 0 && ($now - $createdAt) < 600) {
                    $recentCount++;
                    if ($createdAt < $oldestInWindow) {
                        $oldestInWindow = $createdAt;
                    }
                }
            }
            if ($recentCount >= $maxPer10m) {
                $retryAfter = max(1, 600 - ($now - $oldestInWindow));
                return [[
                    'action' => 'rate_limited',
                    'response' => [
                        'ok' => false,
                        'code' => 429,
                        'error' => 'PixRateLimitExceeded',
                        'message' => 'Muitas cobranças Pix geradas em poucos minutos. Utilize o QR Code anterior ou aguarde alguns instantes.',
                        'retry_after' => $retryAfter,
                    ],
                ], false];
            }
        }

        return [['action' => 'create'], false];
    });

    if (($preGate['action'] ?? '') === 'reuse' || ($preGate['action'] ?? '') === 'rate_limited') {
        return $preGate['response'];
    }

    if ($sandbox && !$hasTransport) {
        $qrCode = '00020126580014BR.GOV.BCB.PIX0136grid402-sandbox-' . $orderId . '5204000053039865405' . number_format($pkg['amount_brl'], 2, '.', '') . '5802BR5907GRID4026009SAO PAULO62070503***6304ABCD';
        $qrBase64 = grid402_mp_sandbox_qr_base64($orderId, (float) $pkg['amount_brl']);
        $qrMime = 'image/svg+xml';
        $expiresAt = gmdate('Y-m-d\TH:i:s\Z', $now + 1800);
        $mpPaymentId = 'sbx_' . bin2hex(random_bytes(4));
        $ticketUrl = '';
    } else {
        $payload = [
            'transaction_amount' => (float) $pkg['amount_brl'],
            'description' => 'Grid402 ' . $pkg['label'] . ' (' . number_format($pkg['credits'], 0, '', '.') . ' req)',
            'payment_method_id' => 'pix',
            'external_reference' => $orderId,
            'notification_url' => $domain . '/api/v1/pass/mp-webhook?source_news=webhooks',
            'date_of_expiration' => gmdate('Y-m-d\TH:i:s.000\Z', $now + 1800),
            'payer' => ['email' => $payerEmail],
        ];
        $resp = grid402_mp_http('POST', '/v1/payments', $payload, $orderId);
        if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['data']['id'])) {
            $detail = grid402_mp_sanitize_error_detail($resp, 'Erro ao gerar Pix no Mercado Pago.');
            grid402_mp_log_gateway_error('create_pix', $detail, 502);
            return ['ok' => false, 'code' => 502, 'error' => 'MercadoPagoGatewayError', 'message' => $detail, 'error_detail' => $detail];
        }

        $txData = $resp['data']['point_of_interaction']['transaction_data'] ?? [];
        $qrCode = (string) ($txData['qr_code'] ?? '');
        $qrBase64 = (string) ($txData['qr_code_base64'] ?? '');
        $qrMime = 'image/png';
        $ticketUrl = (string) ($txData['ticket_url'] ?? '');
        $expiresAt = (string) ($resp['data']['date_of_expiration'] ?? gmdate('Y-m-d\TH:i:s\Z', $now + 1800));
        $mpPaymentId = (string) $resp['data']['id'];
    }

    $payerCountry = function_exists('grid402_resolve_client_country')
        ? grid402_resolve_client_country(null, true, 'BR')
        : 'BR';

    $promoRes = ['applied' => false, 'reason' => 'no_coupon', 'coupon_code' => '', 'bonus_credits' => 0, 'total_credits' => (int) $pkg['credits']];
    if ($normCouponKey !== '' && function_exists('grid402_first_topup_reserve')) {
        $promoRes = grid402_first_topup_reserve($orderId, $tierKey, $normCouponKey, (string) ($customerEmail ?? ''), $cleanTopupToken);
    }
    $orderBaseCredits = (int) $pkg['credits'];
    $orderBonusCredits = !empty($promoRes['applied']) ? (int) ($promoRes['bonus_credits'] ?? 0) : 0;
    $orderTotalCredits = $orderBaseCredits + $orderBonusCredits;

    $orderRecord = [
        'order_id' => $orderId,
        'tier' => $pkg['tier'],
        'label' => $pkg['label'],
        'amount_brl' => (float) $pkg['amount_brl'],
        'raw_usdc_units' => (int) $pkg['raw_usdc_units'],
        'base_credits' => $orderBaseCredits,
        'bonus_credits' => $orderBonusCredits,
        'credits' => $orderTotalCredits,
        'coupon_code' => !empty($promoRes['applied']) ? (string) ($promoRes['coupon_code'] ?? '') : '',
        'promo_reason' => (string) ($promoRes['reason'] ?? ''),
        'ttl_days' => (int) $pkg['ttl_days'],
        'method' => 'pix',
        'source' => $cleanSource,
        'ip_hmac' => $ipHmac,
        'status' => 'pending',
        'sandbox' => $sandbox,
        'mp_payment_id' => ($mpPaymentId !== '' ? $mpPaymentId : null),
        'mp_preference_id' => null,
        'pass_token' => null,
        'topup_token' => ($cleanTopupToken !== '' ? $cleanTopupToken : null),
        'topup_applied' => false,
        'payer_country_code' => $payerCountry,
        'payer_email' => $customerEmail,
        'email_status' => null,
        'email_sent_at' => null,
        'expires_at' => $expiresAt,
        'qr_code' => $qrCode,
        'qr_code_base64' => $qrBase64,
        'qr_mime' => $qrMime,
        'ticket_url' => $ticketUrl,
        'created_at' => $now,
        'updated_at' => $now,
    ];

    $measurementRef = null;
    $classifyPass = $measurePass && $cleanSource === 'pass' && !$sandbox;
    $providerLiveMode = $resp['data']['live_mode'] ?? null;
    if ($classifyPass && $providerLiveMode === true) {
        $orderRecord['pix_measurement_class'] = 'confirmed';
        try {
            $measurementRef = bin2hex(random_bytes(16));
            $orderRecord['pix_measurement_ref'] = $measurementRef;
        } catch (Throwable $e) {
            // A indisponibilidade da medição não afeta a cobrança.
        }
    } elseif ($classifyPass && $providerLiveMode !== false) {
        $orderRecord['pix_measurement_class'] = 'unclassified';
    }
    $stored = grid402_mp_with_orders(static function (array &$store) use ($orderId, $orderRecord, $mpPaymentId, $measurementRef, $classifyPass): array {
        $store['orders'][$orderId] = $orderRecord;
        if ($classifyPass && !isset($store['pix_measurement_v2_started_at'])) {
            $store['pix_measurement_v2_started_at'] = $orderRecord['created_at'];
        }
        if ($measurementRef !== null) {
            $store['pix_measurement_refs'][$measurementRef] = $orderId;
            $first = (int) ($store['pix_measurement_started_at'] ?? $orderRecord['created_at']);
            $store['pix_measurement_started_at'] = min($first, $orderRecord['created_at']);
        }
        if ($mpPaymentId !== '') {
            $store['payment_map'][$mpPaymentId] = $orderId;
        }
        return [true, true];
    });

    // Notificação de intenção de compra no Telegram (Checkout Pix iniciado, fail-safe <= 4s, IPv4 forçado)
    if (!$sandbox && function_exists('grid402_resolve_telegram_credentials') && (string) grid402_env('GRID402_DISABLE_TELEGRAM', '') !== '1') {
        try {
            $tg = grid402_resolve_telegram_credentials();
            $tgToken = trim((string) ($tg['token'] ?? $tg['bot_token'] ?? ''));
            $tgChatId = trim((string) ($tg['chat_id'] ?? ''));
            if ($tgToken !== '' && $tgChatId !== '' && function_exists('curl_init')) {
                $alertMsg = "🛒 *[Grid402] Novo Checkout Pix Iniciado!*\n\n"
                    . "• *Plano:* " . ($orderRecord['label'] ?? $pkg['tier']) . "\n"
                    . "• *Valor:* R$ " . number_format((float) $pkg['amount_brl'], 2, ',', '.') . "\n"
                    . "• *Origem:* `" . $cleanSource . "`\n"
                    . "• *Ordem:* `" . $orderId . "`\n"
                    . "• *Status:* Aguardando pagamento no app do banco.";
                $ch = @curl_init('https://api.telegram.org/bot' . $tgToken . '/sendMessage');
                if ($ch !== false) {
                    @curl_setopt_array($ch, [
                        CURLOPT_POST => true,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                        CURLOPT_CONNECTTIMEOUT => 2,
                        CURLOPT_TIMEOUT => 4,
                        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                        CURLOPT_POSTFIELDS => (string) json_encode([
                            'chat_id' => $tgChatId,
                            'text' => $alertMsg,
                            'parse_mode' => 'Markdown',
                        ]),
                    ]);
                    @curl_exec($ch);
                    @curl_close($ch);
                }
            }
        } catch (\Throwable $e) {
            // Fail-safe: nunca bloqueia nem quebra o retorno do Pix
        }
    }

    return [
        'ok' => true,
        'code' => 200,
        'order_id' => $orderId,
        'tier' => $pkg['tier'],
        'label' => $pkg['label'],
        'amount_brl' => (float) $pkg['amount_brl'],
        'base_credits' => $orderBaseCredits,
        'bonus_credits' => $orderBonusCredits,
        'credits' => $orderTotalCredits,
        'coupon_code' => !empty($promoRes['applied']) ? (string) ($promoRes['coupon_code'] ?? '') : null,
        'promo_applied' => !empty($promoRes['applied']),
        'promo_reason' => (string) ($promoRes['reason'] ?? ''),
        'ttl_days' => (int) $pkg['ttl_days'],
        'status' => 'pending',
        'sandbox' => $sandbox,
        'mp_payment_id' => $mpPaymentId,
        'qr_code' => $qrCode,
        'qr_code_base64' => $qrBase64,
        'qr_mime' => $qrMime,
        'ticket_url' => $ticketUrl,
        'expires_at' => $expiresAt,
        'topup_token' => ($cleanTopupToken !== '' ? $cleanTopupToken : null),
        'mode' => ($cleanTopupToken !== '' ? 'topup' : 'new'),
        'source' => $cleanSource,
        ...($stored === true && $measurementRef !== null ? ['measurement_ref' => $measurementRef] : []),
        'reused' => false,
    ];
}

function grid402_mp_pix_visibility_file(string $ordersFile): string {
    return dirname($ordersFile) . '/mp_pix_visibility.json';
}

/** Snapshot do arquivo de pedidos sem criação e sem aguardar uma operação financeira. */
function grid402_mp_read_pix_measurement_orders(string $file): ?array {
    $fp = @fopen($file, 'rb');
    if ($fp === false) {
        return null;
    }
    try {
        if (!flock($fp, LOCK_SH | LOCK_NB)) {
            return null;
        }
        $raw = stream_get_contents($fp);
        $store = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($store['orders'] ?? null) ? $store : null;
    } finally {
        fclose($fp);
    }
}

/** O arquivo de observações é publicado por rename. Uma leitura vê apenas snapshots completos. */
function grid402_mp_read_pix_visibility(string $file): ?array {
    if (!file_exists($file)) {
        return is_readable(dirname($file)) ? [] : null;
    }
    $raw = @file_get_contents($file);
    $events = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($events) ? $events : null;
}

/** Registra a primeira observação sem escrever no arquivo de pedidos. */
function grid402_mp_record_pix_visibility(string $reference): int {
    if (!preg_match('/\A[0-9a-f]{32}\z/', $reference)) {
        return 400;
    }

    $ordersFile = grid402_mp_orders_file();
    if (!is_file($ordersFile)) {
        return 404;
    }
    $store = grid402_mp_read_pix_measurement_orders($ordersFile);
    if ($store === null) {
        return 503;
    }
    $orderId = $store['pix_measurement_refs'][$reference] ?? '';
    $order = $store['orders'][$orderId] ?? [];
    if (($order['pix_measurement_ref'] ?? null) !== $reference
        || ($order['source'] ?? null) !== 'pass' || ($order['method'] ?? null) !== 'pix'
        || !empty($order['sandbox'])) {
        return 404;
    }

    // O snapshot de pedidos já foi fechado. Este lock protege só a telemetria.
    $file = grid402_mp_pix_visibility_file($ordersFile);
    $lock = @fopen($file . '.lock', 'c');
    if ($lock === false) {
        return 503;
    }
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            return 503;
        }
        $events = grid402_mp_read_pix_visibility($file);
        if ($events === null) {
            return 503;
        }
        $key = hash('sha256', $reference);
        if (is_int($events[$key] ?? null) && $events[$key] > 0) {
            return 204;
        }

        $events[$key] = time();
        $json = json_encode($events);
        if ($json === false) {
            return 503;
        }
        $tmp = @tempnam(dirname($file), 'pix-');
        if ($tmp === false) {
            return 503;
        }
        try {
            if (realpath(dirname($tmp)) !== realpath(dirname($file))
                || @file_put_contents($tmp, $json) !== strlen($json) || !@rename($tmp, $file)) {
                return 503;
            }
            return 204;
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    } finally {
        fclose($lock);
    }
}

/**
 * Cria preferencia do Checkout Pro (Cartao / Saldo MP) para o pacote selecionado (com suporte opcional a topup_token).
 */
function grid402_mp_create_checkout_pro(string $tier, string $email = '', string $topupToken = '', string $couponCode = ''): array {
    $packages = grid402_mp_packages();
    $tierKey = strtolower(trim($tier));
    if (!isset($packages[$tierKey])) {
        return ['ok' => false, 'code' => 400, 'error' => 'InvalidTier', 'message' => 'Pacote invalido. Escolha micro, starter, pro, fleet ou finance_pack.'];
    }
    $pkg = $packages[$tierKey];

    $topupCheck = grid402_mp_validate_topup_token($topupToken, $tierKey);
    if (empty($topupCheck['valid'])) {
        return [
            'ok' => false,
            'code' => (int) ($topupCheck['code'] ?? 400),
            'error' => (string) ($topupCheck['error'] ?? 'InvalidTopupToken'),
            'message' => (string) ($topupCheck['message'] ?? 'Token de recarga invalido.'),
        ];
    }
    $cleanTopupToken = (string) ($topupCheck['token'] ?? '');

    $sandbox = grid402_mp_is_sandbox();
    $hasTransport = is_callable($GLOBALS['grid402_mp_http_transport'] ?? null);
    if (!$sandbox && !$hasTransport && grid402_mp_access_token() === '') {
        return [
            'ok' => false,
            'code' => 503,
            'error' => 'MercadoPagoNotConfigured',
            'message' => 'Checkout em BRL (Mercado Pago) ainda nao configurado neste servidor. Utilize pagamento Web3 USDC ou habilite o modo sandbox.',
        ];
    }

    $orderId = 'mp_ord_' . bin2hex(random_bytes(8));
    $domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
    $backUrl = $domain . '/pass?mp_order=' . urlencode($orderId);
    $now = time();

    if ($sandbox && !$hasTransport) {
        $prefId = 'sbx_pref_' . bin2hex(random_bytes(4));
        $checkoutUrl = $backUrl . '&sandbox_approve=1';
    } else {
        $prefPayload = [
            'items' => [[
                'id' => 'grid402_' . $pkg['tier'],
                'title' => 'Grid402 ' . $pkg['label'] . ' (' . $pkg['credits'] . ' req)',
                'quantity' => 1,
                'currency_id' => 'BRL',
                'unit_price' => (float) $pkg['amount_brl'],
            ]],
            'external_reference' => $orderId,
            'notification_url' => $domain . '/api/v1/pass/mp-webhook?source_news=webhooks',
            'back_urls' => [
                'success' => $backUrl,
                'pending' => $backUrl,
                'failure' => $backUrl,
            ],
            'auto_return' => 'approved',
        ];
        $payerEmail = filter_var(trim($email), FILTER_VALIDATE_EMAIL);
        if ($payerEmail) {
            $prefPayload['payer'] = ['email' => $payerEmail];
        }

        $resp = grid402_mp_http('POST', '/checkout/preferences', $prefPayload, $orderId);
        if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['data']['id'])) {
            $detail = grid402_mp_sanitize_error_detail($resp, 'Erro ao criar preferencia Checkout Pro.');
            grid402_mp_log_gateway_error('create_checkout_pro', $detail, 502);
            return ['ok' => false, 'code' => 502, 'error' => 'MercadoPagoGatewayError', 'message' => $detail, 'error_detail' => $detail];
        }
        $prefId = (string) $resp['data']['id'];
        $checkoutUrl = (string) ($sandbox ? ($resp['data']['sandbox_init_point'] ?? $resp['data']['init_point'] ?? '') : ($resp['data']['init_point'] ?? $resp['data']['sandbox_init_point'] ?? ''));
    }

    $payerCountry = function_exists('grid402_resolve_client_country')
        ? grid402_resolve_client_country(null, true, null)
        : null;
    $cleanProEmail = filter_var(trim($email), FILTER_VALIDATE_EMAIL);
    $customerEmail = ($cleanProEmail !== false
        && !str_ends_with(strtolower($cleanProEmail), '@grid402.online')
        && !str_ends_with(strtolower($cleanProEmail), '@pagador.grid402.app'))
        ? $cleanProEmail
        : null;

    $normCouponPro = function_exists('grid402_first_topup_normalize_coupon') ? grid402_first_topup_normalize_coupon($couponCode) : '';
    $promoPro = ['applied' => false, 'reason' => 'no_coupon', 'coupon_code' => '', 'bonus_credits' => 0, 'total_credits' => (int) $pkg['credits']];
    if ($normCouponPro !== '' && function_exists('grid402_first_topup_reserve')) {
        $promoPro = grid402_first_topup_reserve($orderId, $tierKey, $normCouponPro, (string) ($customerEmail ?? ''), $cleanTopupToken);
    }
    $proBaseCredits = (int) $pkg['credits'];
    $proBonusCredits = !empty($promoPro['applied']) ? (int) ($promoPro['bonus_credits'] ?? 0) : 0;
    $proTotalCredits = $proBaseCredits + $proBonusCredits;

    $orderRecord = [
        'order_id' => $orderId,
        'tier' => $pkg['tier'],
        'label' => $pkg['label'],
        'amount_brl' => (float) $pkg['amount_brl'],
        'raw_usdc_units' => (int) $pkg['raw_usdc_units'],
        'base_credits' => $proBaseCredits,
        'bonus_credits' => $proBonusCredits,
        'credits' => $proTotalCredits,
        'coupon_code' => !empty($promoPro['applied']) ? (string) ($promoPro['coupon_code'] ?? '') : '',
        'promo_reason' => (string) ($promoPro['reason'] ?? ''),
        'ttl_days' => (int) $pkg['ttl_days'],
        'method' => 'checkout_pro',
        'status' => 'pending',
        'sandbox' => $sandbox,
        'mp_payment_id' => null,
        'mp_preference_id' => $prefId,
        'pass_token' => null,
        'topup_token' => ($cleanTopupToken !== '' ? $cleanTopupToken : null),
        'topup_applied' => false,
        'payer_country_code' => $payerCountry,
        'payer_email' => $customerEmail,
        'email_status' => null,
        'email_sent_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ];

    grid402_mp_with_orders(static function (array &$store) use ($orderId, $orderRecord): array {
        $store['orders'][$orderId] = $orderRecord;
        return [true, true];
    });

    return [
        'ok' => true,
        'code' => 200,
        'order_id' => $orderId,
        'tier' => $pkg['tier'],
        'label' => $pkg['label'],
        'amount_brl' => (float) $pkg['amount_brl'],
        'base_credits' => $proBaseCredits,
        'bonus_credits' => $proBonusCredits,
        'credits' => $proTotalCredits,
        'coupon_code' => !empty($promoPro['applied']) ? (string) ($promoPro['coupon_code'] ?? '') : null,
        'promo_applied' => !empty($promoPro['applied']),
        'promo_reason' => (string) ($promoPro['reason'] ?? ''),
        'status' => 'pending',
        'sandbox' => $sandbox,
        'preference_id' => $prefId,
        'checkout_url' => $checkoutUrl,
        'topup_token' => ($cleanTopupToken !== '' ? $cleanTopupToken : null),
        'mode' => ($cleanTopupToken !== '' ? 'topup' : 'new'),
    ];
}

/**
 * Valida assinatura HMAC x-signature dos webhooks do Mercado Pago conforme spec oficial:
 * - Normaliza data.id alfanumérico com strtolower();
 * - Omite o campo request-id:...; do manifest quando x-request-id estiver ausente/vazio.
 */
function grid402_mp_verify_webhook_signature(string $xSignature, string $xRequestId, string $dataId, string $secret): bool {
    // Em produção, a ausência de secret é fail-closed
    if ($secret === '') {
        return grid402_mp_is_sandbox();
    }
    $normDataId = strtolower(trim($dataId));
    if ($xSignature === '' || $normDataId === '') {
        return false;
    }

    $ts = '';
    $v1 = '';
    foreach (explode(',', $xSignature) as $part) {
        $kv = explode('=', trim($part), 2);
        if (count($kv) !== 2) {
            continue;
        }
        $k = strtolower(trim($kv[0]));
        $v = trim($kv[1]);
        if ($k === 'ts') {
            $ts = $v;
        } elseif ($k === 'v1') {
            $v1 = strtolower($v);
        }
    }

    if ($ts === '' || $v1 === '') {
        return false;
    }

    // Validação temporal estrita: exige timestamp inteiro positivo dentro de +/- 300 segundos (5 minutos)
    if (!ctype_digit($ts) || (int) $ts <= 0 || abs(time() - (int) $ts) > 300) {
        return false;
    }

    $cleanReqId = trim($xRequestId);
    $manifest = "id:{$normDataId};";
    if ($cleanReqId !== '') {
        $manifest .= "request-id:{$cleanReqId};";
    }
    $manifest .= "ts:{$ts};";

    $expected = hash_hmac('sha256', $manifest, $secret);
    return hash_equals($expected, $v1);
}

/**
 * Extrai a data oficial de aprovação de um pagamento Pix consultado no Mercado Pago.
 */
function grid402_mp_pix_approved_at(array $payment, string $orderMethod, int $now): ?int {
    $method = $payment['payment_method_id'] ?? $orderMethod;
    $date = $payment['date_approved'] ?? null;
    if ($method !== 'pix' || ($payment['status'] ?? null) !== 'approved' || !is_string($date)
        || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?(?:Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])\z/', $date) !== 1) {
        return null;
    }

    $format = str_contains($date, '.') ? 'Y-m-d\TH:i:s.uP' : 'Y-m-d\TH:i:sP';
    $approved = DateTimeImmutable::createFromFormat($format, $date);
    $errors = DateTimeImmutable::getLastErrors();
    if ($approved === false || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))) {
        return null;
    }
    $timestamp = $approved->getTimestamp();
    return $timestamp > 0 && $timestamp <= $now ? $timestamp : null;
}

/**
 * Finaliza ordem aprovada e emite Session Pass de forma estritamente idempotente.
 */
function grid402_mp_finalize_approved_order(
    string $orderId,
    string $mpPaymentId,
    float $paidAmount,
    bool $isSandbox,
    ?string $payerEmail = null,
    ?string $customerName = null,
    ?array $providerPayment = null
): array {
    // Passo 1 (lock em mp_orders.json): valida ordem, idempotencia e valor minimo sem segurar dois locks simultaneos
    $precheck = grid402_mp_with_orders(static function (array &$store) use ($orderId, $mpPaymentId, $paidAmount, $isSandbox): array {
        if (!isset($store['orders'][$orderId])) {
            return [['done' => true, 'response' => ['ok' => false, 'code' => 404, 'error' => 'OrderNotFound', 'message' => 'Ordem nao encontrada.']], false];
        }

        $order = $store['orders'][$orderId];
        if (!empty($order['pass_token']) && $order['status'] === 'approved') {
            return [['done' => true, 'response' => [
                'ok' => true,
                'code' => 200,
                'order_id' => $orderId,
                'status' => 'approved',
                'pass_token' => $order['pass_token'],
                'tier' => $order['tier'],
                'credits' => $order['credits'],
                'raw_usdc_units' => (int) ($order['raw_usdc_units'] ?? 0),
                'ttl_days' => $order['ttl_days'],
                'sandbox' => (bool) ($order['sandbox'] ?? $isSandbox),
                'topup_applied' => !empty($order['topup_applied']),
                'credits_added' => !empty($order['topup_applied']) ? (int) ($order['credits_added'] ?? $order['credits']) : null,
                'credits_remaining' => isset($order['credits_remaining']) ? (int) $order['credits_remaining'] : null,
                'idempotent' => true,
            ]], false];
        }

        // Protecao contra reutilizacao de um mesmo mp_payment_id em ordens diferentes
        if ($mpPaymentId !== '' && isset($store['payment_map'][$mpPaymentId])) {
            $existingOrderId = (string) $store['payment_map'][$mpPaymentId];
            if ($existingOrderId !== $orderId && !empty($store['orders'][$existingOrderId]['pass_token'])) {
                $existing = $store['orders'][$existingOrderId];
                return [['done' => true, 'response' => [
                    'ok' => true,
                    'code' => 200,
                    'order_id' => $existingOrderId,
                    'status' => 'approved',
                    'pass_token' => $existing['pass_token'],
                    'tier' => $existing['tier'],
                    'credits' => $existing['credits'],
                    'raw_usdc_units' => (int) ($existing['raw_usdc_units'] ?? 0),
                    'ttl_days' => $existing['ttl_days'],
                    'sandbox' => (bool) ($existing['sandbox'] ?? $isSandbox),
                    'topup_applied' => !empty($existing['topup_applied']),
                    'credits_added' => !empty($existing['topup_applied']) ? (int) ($existing['credits_added'] ?? $existing['credits']) : null,
                    'credits_remaining' => isset($existing['credits_remaining']) ? (int) $existing['credits_remaining'] : null,
                    'idempotent' => true,
                ]], false];
            }
        }

        $expectedBrl = (float) ($order['amount_brl'] ?? 0);
        if ($expectedBrl <= 0.0 || $paidAmount <= 0.0 || ($paidAmount + 0.01) < $expectedBrl) {
            return [['done' => true, 'response' => ['ok' => false, 'code' => 402, 'error' => 'InsufficientAmount', 'message' => 'Valor pago inferior ao valor do pacote.']], false];
        }

        return [['done' => false, 'order' => $order], false];
    });

    if (!is_array($precheck)) {
        return ['ok' => false, 'code' => 500, 'error' => 'StorageError', 'message' => 'Falha ao acessar armazenamento de ordens Mercado Pago.'];
    }
    if (!empty($precheck['done'])) {
        return $precheck['response'];
    }

    $orderSnapshot = $precheck['order'];
    $topupTokenTarget = trim((string) ($orderSnapshot['topup_token'] ?? ''));
    $isTopupOrder = ($topupTokenTarget !== '');

    if ($isTopupOrder) {
        // Protecao defensiva no webhook/confirmacao: nunca creditar 10.000 creditos finance_pack em pass irrestrito
        if (strtolower(trim((string) ($orderSnapshot['tier'] ?? ''))) === 'finance_pack') {
            $targetStatus = grid402_get_session_pass_status($topupTokenTarget);
            if (empty($targetStatus['ok']) || !grid402_mp_is_finance_pack_compatible_pass($targetStatus)) {
                grid402_mp_log_gateway_error(
                    'topup_blocked_finance_pack',
                    'Top-up finance_pack bloqueado defensivamente na ordem ' . $orderId . ' (pass alvo incompativel/irrestrito).',
                    400
                );
                return [
                    'ok' => false,
                    'code' => 400,
                    'error' => 'IncompatibleTopupTier',
                    'message' => 'Top-up de finance_pack bloqueado: o Session Pass alvo nao e restrito ao finance_pack.',
                ];
            }
        }
        $topupCredits = (int) ($orderSnapshot['credits'] ?? 0);
        $topupExtendDays = (int) ($orderSnapshot['ttl_days'] ?? 180);
        $topupRes = grid402_topup_session_pass(
            $topupTokenTarget,
            $topupCredits,
            $topupExtendDays,
            'mp_order_' . $orderId,
            [
                'source' => 'mercadopago_' . (string) ($orderSnapshot['method'] ?? 'pix'),
                'outcome' => 'topup',
            ]
        );
        if (empty($topupRes['ok']) || empty($topupRes['pass_token'])) {
            return [
                'ok' => false,
                'code' => (int) ($topupRes['code'] ?? 500),
                'error' => (string) ($topupRes['error'] ?? 'PassTopupFailed'),
                'message' => (string) ($topupRes['message'] ?? 'Falha ao recarregar Session Pass.'),
            ];
        }
        $issued = [
            'pass_token' => (string) $topupRes['pass_token'],
            'credits_total' => (int) ($topupRes['credits_total'] ?? $topupCredits),
            'credits_remaining' => (int) ($topupRes['credits_remaining'] ?? $topupCredits),
            'credits_added' => (int) ($topupRes['credits_added'] ?? $topupCredits),
            'expires_at' => (string) ($topupRes['expires_at'] ?? ''),
            'topup_applied' => true,
        ];
    } else {
        // Passo 2 (fora do lock de mp_orders.json): emite Session Pass idempotente em session_passes.json
        $orderTier = strtolower(trim((string) ($orderSnapshot['tier'] ?? '')));
        $orderBonusCredits = max(0, (int) ($orderSnapshot['bonus_credits'] ?? 0));
        $orderTotalCredits = max(1, (int) ($orderSnapshot['credits'] ?? 50));
        if ($orderBonusCredits > 0 && function_exists('grid402_first_topup_redeem')) {
            grid402_first_topup_redeem($orderId);
        }
        if ($orderBonusCredits > 0 && $orderTier !== 'finance_pack' && function_exists('grid402_pass_repository') && method_exists(grid402_pass_repository(), 'issueExactPass')) {
            $repo = grid402_pass_repository();
            $issued = $repo->issueExactPass(
                'mp_pay_' . $mpPaymentId,
                $orderTotalCredits,
                max(1, (int) ($orderSnapshot['ttl_days'] ?? 180)),
                $orderTier !== '' ? $orderTier : 'starter',
                ((int) ($orderSnapshot['raw_usdc_units'] ?? 2000000)) / 1000000.0,
                $isSandbox
            );
        } elseif (!$isSandbox && $orderTier === 'micro' && function_exists('grid402_pass_repository')) {
            $repo = grid402_pass_repository();
            if (method_exists($repo, 'issueExactPass')) {
                $issued = $repo->issueExactPass(
                    'mp_pay_' . $mpPaymentId,
                    max(1, (int) ($orderSnapshot['credits'] ?? 50)),
                    max(1, (int) ($orderSnapshot['ttl_days'] ?? 90)),
                    'micro',
                    ((int) ($orderSnapshot['raw_usdc_units'] ?? 250000)) / 1000000.0,
                    false
                );
            } else {
                $issued = grid402_issue_session_pass('mp_pay_' . $mpPaymentId, (int) $orderSnapshot['raw_usdc_units'], false);
            }
        } elseif ($orderTier === 'finance_pack' && function_exists('grid402_pass_repository')) {
            $repo = grid402_pass_repository();
            $financeEndpoints = grid402_mp_finance_pack_endpoints();
            if ($repo instanceof JsonFlockPassRepository) {
                $issued = $repo->issueExactPass(
                    'mp_pay_' . $mpPaymentId,
                    10000,
                    365,
                    'finance_pack',
                    ((int) ($orderSnapshot['raw_usdc_units'] ?? 5000000)) / 1000000.0,
                    $isSandbox,
                    null,
                    $financeEndpoints,
                    true
                );
            } else {
                $issued = grid402_issue_session_pass('mp_pay_' . $mpPaymentId, (int) $orderSnapshot['raw_usdc_units'], $isSandbox);
            }
        } else {
            $issued = grid402_issue_session_pass('mp_pay_' . $mpPaymentId, (int) $orderSnapshot['raw_usdc_units'], $isSandbox);
        }
        if (empty($issued['pass_token'])) {
            return ['ok' => false, 'code' => 500, 'error' => 'PassIssuanceFailed', 'message' => 'Falha ao emitir Session Pass.'];
        }
        if ($orderTier === 'finance_pack' && !(isset($repo) && $repo instanceof JsonFlockPassRepository)) {
            if (function_exists('grid402_update_session_pass_limits')) {
                grid402_update_session_pass_limits((string) $issued['pass_token'], null, grid402_mp_finance_pack_endpoints());
            }
            $passesFile = defined('GRID402_FILE_PASSES') ? GRID402_FILE_PASSES : (dirname(__DIR__) . '/private_data/session_passes.json');
            $fpPass = @fopen($passesFile, 'c+');
            if ($fpPass && flock($fpPass, LOCK_EX)) {
                $passesStore = grid402_read_locked_json($fpPass, []);
                $passId = (string) ($issued['pass_id'] ?? '');
                if ($passId === '' && !empty($issued['pass_token'])) {
                    $passId = (string) (grid402_pass_verify_token_format((string) $issued['pass_token']) ?? '');
                }
                if ($passId !== '' && isset($passesStore[$passId]) && is_array($passesStore[$passId])) {
                    $expEpoch = time() + (365 * 86400);
                    $passesStore[$passId]['tier'] = 'finance_pack';
                    $passesStore[$passId]['allowed_endpoints'] = grid402_mp_finance_pack_endpoints();
                    $passesStore[$passId]['locked_limits'] = true;
                    $passesStore[$passId]['credits_total'] = 10000;
                    $passesStore[$passId]['credits_remaining'] = 10000;
                    $passesStore[$passId]['expires_at'] = gmdate('Y-m-d\TH:i:s\Z', $expEpoch);
                    $passesStore[$passId]['expires_epoch'] = $expEpoch;
                    $issued['credits_total'] = 10000;
                    $issued['expires_at'] = $passesStore[$passId]['expires_at'];
                    ftruncate($fpPass, 0);
                    rewind($fpPass);
                    fwrite($fpPass, (string) json_encode($passesStore, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                    fflush($fpPass);
                }
                flock($fpPass, LOCK_UN);
                fclose($fpPass);
            } elseif ($fpPass) {
                fclose($fpPass);
            }
        }
    }

    // Passo 3 (lock rápido em mp_orders.json): persiste aprovacao respeitando idempotencia concorrente
    $res = grid402_mp_with_orders(static function (array &$store) use ($orderId, $mpPaymentId, $issued, $isSandbox, $isTopupOrder, $providerPayment): array {
        if (!isset($store['orders'][$orderId])) {
            return [['ok' => false, 'code' => 404, 'error' => 'OrderNotFound', 'message' => 'Ordem nao encontrada.'], false];
        }
        $order = $store['orders'][$orderId];
        if (!empty($order['pass_token']) && $order['status'] === 'approved') {
            return [[
                'ok' => true,
                'code' => 200,
                'order_id' => $orderId,
                'status' => 'approved',
                'pass_token' => $order['pass_token'],
                'tier' => $order['tier'],
                'credits' => $order['credits'],
                'raw_usdc_units' => (int) ($order['raw_usdc_units'] ?? 0),
                'ttl_days' => $order['ttl_days'],
                'sandbox' => (bool) ($order['sandbox'] ?? $isSandbox),
                'topup_applied' => !empty($order['topup_applied']),
                'credits_added' => !empty($order['topup_applied']) ? (int) ($order['credits_added'] ?? $order['credits']) : null,
                'credits_remaining' => isset($order['credits_remaining']) ? (int) $order['credits_remaining'] : null,
                'idempotent' => true,
            ], false];
        }

        $now = time();
        if ($providerPayment !== null && $order['status'] !== 'approved' && !array_key_exists('approved_at', $order)) {
            $approvedAt = grid402_mp_pix_approved_at($providerPayment, (string) ($order['method'] ?? ''), $now);
            if ($approvedAt !== null) {
                $store['orders'][$orderId]['approved_at'] = $approvedAt;
            }
        }
        $store['orders'][$orderId]['status'] = 'approved';
        $store['orders'][$orderId]['mp_payment_id'] = $mpPaymentId;
        $store['orders'][$orderId]['pass_token'] = $issued['pass_token'];
        $store['orders'][$orderId]['sandbox'] = (bool) ($order['sandbox'] ?? $isSandbox);
        $store['orders'][$orderId]['topup_applied'] = $isTopupOrder;
        if ($isTopupOrder) {
            $store['orders'][$orderId]['credits_added'] = (int) ($issued['credits_added'] ?? $order['credits']);
            $store['orders'][$orderId]['credits_remaining'] = (int) ($issued['credits_remaining'] ?? 0);
        }
        $store['orders'][$orderId]['updated_at'] = $now;
        unset($store['orders'][$orderId]['qr_code_base64']);
        if ($mpPaymentId !== '') {
            $store['payment_map'][$mpPaymentId] = $orderId;
        }

        return [[
            'ok' => true,
            'code' => 200,
            'order_id' => $orderId,
            'status' => 'approved',
            'pass_token' => $issued['pass_token'],
            'tier' => $order['tier'],
            'credits' => $issued['credits_total'] ?? $order['credits'],
            'raw_usdc_units' => (int) ($order['raw_usdc_units'] ?? 0),
            'ttl_days' => $order['ttl_days'],
            'expires_at' => $issued['expires_at'] ?? null,
            'sandbox' => (bool) ($order['sandbox'] ?? $isSandbox),
            'method' => (string) ($order['method'] ?? 'pix'),
            'payer_country_code' => $order['payer_country_code'] ?? null,
            'topup_applied' => $isTopupOrder,
            'credits_added' => $isTopupOrder ? (int) ($issued['credits_added'] ?? $order['credits']) : null,
            'credits_remaining' => $isTopupOrder ? (int) ($issued['credits_remaining'] ?? 0) : null,
            'idempotent' => false,
        ], true];
    });

    if (!empty($res['ok']) && empty($res['idempotent'])) {
        $usdcEquivalent = ((int) ($res['raw_usdc_units'] ?? 0)) / 1000000.0;
        $isOrderSandbox = !empty($res['sandbox']);
        $priceUsdcStr = $isOrderSandbox ? '0.0000' : number_format($usdcEquivalent, 4, '.', '');
        $res['price_usdc'] = $priceUsdcStr;
        $proofId = 'mp_pay_' . ($mpPaymentId !== '' ? $mpPaymentId : $orderId);
        $orderCountry = function_exists('grid402_normalize_country_code')
            ? grid402_normalize_country_code((string) ($res['payer_country_code'] ?? ''))
            : null;
        if ($orderCountry === null && (($res['method'] ?? '') === 'pix')) {
            $orderCountry = 'BR';
        }
        if (function_exists('grid402_record_telemetry')) {
            grid402_record_telemetry(
                'pass',
                200,
                !$isOrderSandbox,
                $proofId,
                null,
                $isOrderSandbox ? 0.0 : $usdcEquivalent,
                $isOrderSandbox ? 'sandbox' : 'paid',
                ['payment_source' => $isOrderSandbox ? 'sandbox' : 'mercadopago', 'country_code' => $orderCountry]
            );
        }
        if (function_exists('grid402_log_request')) {
            grid402_log_request([
                'service' => 'pass',
                'status' => 200,
                'payment_source' => $isOrderSandbox ? 'sandbox' : 'mercadopago',
                'price_usdc' => $priceUsdcStr,
                'country_code' => $orderCountry,
                'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? 'POST'),
            ]);
            $res['logged_paid_request'] = true;
        }
        if (!$isOrderSandbox && function_exists('grid402_growth_event')) {
            grid402_growth_event('pass_purchase', [
                'service' => 'pass',
                'payer' => 'mp_' . $orderId,
                'amount_usdc' => $usdcEquivalent,
                'proof' => $proofId,
            ]);
        }
        if (!$isOrderSandbox && function_exists('grid402_notify_telegram_purchase')) {
            grid402_notify_telegram_purchase('pass (' . ($res['tier'] ?? 'starter') . ' Pix/MP)', $usdcEquivalent, $proofId, false, 'base', $orderCountry);
        }

        // E-mail transacional idempotente via Resend (fail-safe e Zero-PII)
        if (($orderSnapshot['email_status'] ?? '') !== 'sent' && function_exists('grid402_mailer_send_session_pass')) {
            try {
                $recipientEmail = '';
                $candidateMpEmail = trim((string) ($payerEmail ?? ''));
                $candidateOrderEmail = trim((string) ($orderSnapshot['payer_email'] ?? ''));
                if ($candidateMpEmail !== '' && grid402_mailer_is_deliverable_email($candidateMpEmail)) {
                    $recipientEmail = $candidateMpEmail;
                } elseif ($candidateOrderEmail !== '' && grid402_mailer_is_deliverable_email($candidateOrderEmail)) {
                    $recipientEmail = $candidateOrderEmail;
                }

                $amountBrl = (float) ($orderSnapshot['amount_brl'] ?? $paidAmount);
                $expiresDisplay = (string) ($res['expires_at'] ?? '');
                if ($expiresDisplay === '') {
                    $ttlDays = max(1, (int) ($orderSnapshot['ttl_days'] ?? 180));
                    $expiresDisplay = gmdate('Y-m-d\TH:i:s\Z', time() + ($ttlDays * 86400));
                }

                $mailRes = grid402_mailer_send_session_pass($recipientEmail, [
                    'customer_name' => trim((string) ($customerName ?? '')) !== '' ? trim((string) $customerName) : 'Cliente',
                    'amount_display' => 'R$ ' . number_format($amountBrl, 2, ',', '.'),
                    'pass_token' => (string) ($res['pass_token'] ?? ''),
                    'credits_total' => (string) ($res['credits'] ?? $orderSnapshot['credits'] ?? 0),
                    'tier' => (string) ($orderSnapshot['label'] ?? $res['tier'] ?? 'Session Pass'),
                    'expires_at' => $expiresDisplay,
                ]);

                $mailStatus = (string) ($mailRes['status'] ?? 'failed');
                $mailSent = !empty($mailRes['sent']);
                $mailSentAt = $mailSent ? gmdate('Y-m-d\TH:i:s\Z') : null;

                grid402_mp_with_orders(static function (array &$store) use ($orderId, $mailStatus, $mailSent, $mailSentAt): array {
                    if (!isset($store['orders'][$orderId])) {
                        return [false, false];
                    }
                    if (($store['orders'][$orderId]['email_status'] ?? '') === 'sent') {
                        return [false, false];
                    }
                    $store['orders'][$orderId]['email_status'] = $mailStatus;
                    if ($mailSent && $mailSentAt !== null) {
                        $store['orders'][$orderId]['email_sent_at'] = $mailSentAt;
                        unset($store['orders'][$orderId]['payer_email']);
                    }
                    $store['orders'][$orderId]['updated_at'] = time();
                    return [true, true];
                });

                $res['email_status'] = $mailStatus;
                if ($mailSentAt !== null) {
                    $res['email_sent_at'] = $mailSentAt;
                }
            } catch (\Throwable $e) {
                $res['email_status'] = 'failed';
            }
        }
    }

    return $res;
}

/**
 * Consulta pagamento no Mercado Pago e sincroniza ordem local se aprovado.
 */
function grid402_mp_sync_payment(string $mpPaymentId, ?string $expectedOrderId = null): array {
    $resp = grid402_mp_http('GET', '/v1/payments/' . rawurlencode($mpPaymentId));
    if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['data'])) {
        $detail = grid402_mp_sanitize_error_detail($resp, 'Nao foi possivel consultar o pagamento no Mercado Pago.');
        grid402_mp_log_gateway_error('sync_payment', $detail, 502);
        return ['ok' => false, 'code' => 502, 'error' => 'MercadoPagoLookupFailed', 'message' => $detail, 'error_detail' => $detail];
    }

    $payment = $resp['data'];
    $mpStatus = strtolower((string) ($payment['status'] ?? 'pending'));
    $extRef = (string) ($payment['external_reference'] ?? '');
    $orderId = $extRef !== '' ? $extRef : (string) $expectedOrderId;
    if ($orderId === '') {
        return ['ok' => false, 'code' => 404, 'error' => 'OrderReferenceMissing', 'message' => 'Pagamento sem external_reference correspondente.'];
    }
    if ($expectedOrderId !== null && $expectedOrderId !== '' && $extRef !== '' && $extRef !== $expectedOrderId) {
        return ['ok' => false, 'code' => 400, 'error' => 'OrderMismatch', 'message' => 'Pagamento nao pertence a ordem informada.'];
    }

    if ($mpStatus === 'approved') {
        $payCurrency = strtoupper(trim((string) ($payment['currency_id'] ?? '')));
        if ($payCurrency !== '' && $payCurrency !== 'BRL') {
            return ['ok' => false, 'code' => 402, 'error' => 'CurrencyMismatch', 'message' => 'Moeda do pagamento Mercado Pago diferente de BRL.'];
        }
        $expectedCollector = grid402_mp_expected_collector_id();
        if ($expectedCollector !== '') {
            $actualCollector = trim((string) ($payment['collector_id'] ?? ''));
            if ($actualCollector === '' || !hash_equals($expectedCollector, $actualCollector)) {
                return ['ok' => false, 'code' => 403, 'error' => 'CollectorMismatch', 'message' => 'Conta recebedora (collector_id) divergente da configurada.'];
            }
        }
        $paidAmount = (float) ($payment['transaction_amount'] ?? 0);
        $isLive = isset($payment['live_mode']) ? !$payment['live_mode'] : grid402_mp_is_sandbox();
        $mpPayerEmail = trim((string) ($payment['payer']['email'] ?? ''));
        $mpPayerName = trim((string) ($payment['payer']['first_name'] ?? ''));
        return grid402_mp_finalize_approved_order(
            $orderId,
            (string) ($payment['id'] ?? $mpPaymentId),
            $paidAmount,
            $isLive,
            $mpPayerEmail !== '' ? $mpPayerEmail : null,
            $mpPayerName !== '' ? $mpPayerName : null,
            $payment
        );
    }

    if (in_array($mpStatus, ['rejected', 'cancelled', 'refunded', 'charged_back'], true)) {
        grid402_mp_with_orders(static function (array &$store) use ($orderId, $mpStatus, $mpPaymentId): array {
            if (isset($store['orders'][$orderId]) && $store['orders'][$orderId]['status'] === 'pending') {
                $store['orders'][$orderId]['status'] = $mpStatus;
                $store['orders'][$orderId]['mp_payment_id'] = $mpPaymentId;
                $store['orders'][$orderId]['updated_at'] = time();
                return [true, true];
            }
            return [false, false];
        });
    }

    return [
        'ok' => true,
        'code' => 200,
        'order_id' => $orderId,
        'status' => $mpStatus,
        'pass_token' => null,
    ];
}

/**
 * Consulta merchant_order do Checkout Pro (GET /merchant_orders/{id}) e processa pagamentos aprovados.
 */
function grid402_mp_sync_merchant_order(string $merchantOrderId): array {
    $resp = grid402_mp_http('GET', '/merchant_orders/' . rawurlencode($merchantOrderId));
    if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['data'])) {
        $detail = grid402_mp_sanitize_error_detail($resp, 'Nao foi possivel consultar a merchant_order no Mercado Pago.');
        grid402_mp_log_gateway_error('sync_merchant_order', $detail, 502);
        return ['ok' => false, 'code' => 502, 'error' => 'MercadoPagoLookupFailed', 'message' => $detail, 'error_detail' => $detail];
    }

    $orderData = $resp['data'];
    $extRef = trim((string) ($orderData['external_reference'] ?? ''));
    $payments = is_array($orderData['payments'] ?? null) ? $orderData['payments'] : [];

    foreach ($payments as $p) {
        if (!is_array($p)) {
            continue;
        }
        $pStatus = strtolower(trim((string) ($p['status'] ?? '')));
        if ($pStatus !== 'approved') {
            continue;
        }
        $pid = trim((string) ($p['id'] ?? ''));
        if ($pid !== '') {
            $syncRes = grid402_mp_sync_payment($pid, $extRef !== '' ? $extRef : null);
            if (!empty($syncRes['ok']) || (int) ($syncRes['code'] ?? 0) !== 502) {
                return $syncRes;
            }
        }
        // Fallback resiliente quando GET /v1/payments/{id} falhar mas a merchant_order já trouxer pagamento aprovado
        $fbCurrency = strtoupper(trim((string) ($p['currency_id'] ?? $orderData['currency_id'] ?? '')));
        if ($fbCurrency !== '' && $fbCurrency !== 'BRL') {
            return ['ok' => false, 'code' => 402, 'error' => 'CurrencyMismatch', 'message' => 'Moeda da merchant_order diferente de BRL.'];
        }
        $expectedCollectorFb = grid402_mp_expected_collector_id();
        if ($expectedCollectorFb !== '') {
            $actualCollectorFb = trim((string) ($p['collector_id'] ?? $orderData['collector']['id'] ?? $orderData['collector_id'] ?? ''));
            if ($actualCollectorFb === '' || !hash_equals($expectedCollectorFb, $actualCollectorFb)) {
                return ['ok' => false, 'code' => 403, 'error' => 'CollectorMismatch', 'message' => 'Conta recebedora (collector_id) divergente na merchant_order.'];
            }
        }
        $paidAmt = (float) ($p['total_paid_amount'] ?? $p['transaction_amount'] ?? $orderData['paid_amount'] ?? 0);
        $isFbSandbox = isset($p['live_mode'])
            ? !$p['live_mode']
            : (isset($orderData['live_mode']) ? !$orderData['live_mode'] : grid402_mp_is_sandbox());
        if ($extRef !== '' && $paidAmt > 0) {
            return grid402_mp_finalize_approved_order(
                $extRef,
                $pid !== '' ? $pid : ('mo_' . $merchantOrderId),
                $paidAmt,
                $isFbSandbox
            );
        }
    }

    return [
        'ok' => true,
        'code' => 200,
        'order_id' => $extRef !== '' ? $extRef : null,
        'merchant_order_id' => $merchantOrderId,
        'status' => strtolower(trim((string) ($orderData['order_status'] ?? $orderData['status'] ?? 'pending'))),
        'pass_token' => null,
    ];
}

/**
 * Processa notificacao de webhook do Mercado Pago (payment e merchant_order).
 */
function grid402_mp_handle_webhook(array $headers, string $rawBody, array $query): array {
    $normHeaders = [];
    foreach ($headers as $k => $v) {
        $normHeaders[strtolower((string) $k)] = (string) $v;
    }

    $body = @json_decode($rawBody, true);
    $body = is_array($body) ? $body : [];

    $dataId = trim((string) ($query['data_id'] ?? $query['data.id'] ?? $body['data']['id'] ?? $query['id'] ?? ''));
    if ($dataId === '' && !empty($body['resource']) && is_string($body['resource'])) {
        if (preg_match('#/([A-Za-z0-9_-]+)(?:\?.*)?$#', $body['resource'], $rm) === 1) {
            $dataId = trim($rm[1]);
        }
    }
    $topic = strtolower(trim((string) ($query['type'] ?? $query['topic'] ?? $body['type'] ?? $body['topic'] ?? $body['action'] ?? '')));

    $secret = grid402_mp_webhook_secret();
    if ($secret === '' && !grid402_mp_is_sandbox()) {
        return ['ok' => false, 'code' => 503, 'error' => 'WebhookSecretNotConfigured', 'message' => 'GRID402_MP_WEBHOOK_SECRET ausente em producao.'];
    }
    if ($secret !== '') {
        $xSig = $normHeaders['x-signature'] ?? '';
        $xReqId = $normHeaders['x-request-id'] ?? '';
        if (!grid402_mp_verify_webhook_signature($xSig, $xReqId, $dataId, $secret)) {
            return ['ok' => false, 'code' => 401, 'error' => 'InvalidSignature', 'message' => 'Assinatura HMAC do webhook invalida.'];
        }
    }

    if ($dataId === '') {
        return ['ok' => true, 'code' => 200, 'ignored' => true];
    }

    if (str_contains($topic, 'merchant_order')) {
        return grid402_mp_sync_merchant_order($dataId);
    }

    if (str_contains($topic, 'preapproval') || str_contains($topic, 'authorized_payment')) {
        if (!function_exists('grid402_mp_sub_handle_webhook_event') && is_file(__DIR__ . '/mp_subscriptions.php')) {
            require_once __DIR__ . '/mp_subscriptions.php';
        }
        if (function_exists('grid402_mp_sub_handle_webhook_event')) {
            return grid402_mp_sub_handle_webhook_event($topic, $dataId, $body);
        }
        return ['ok' => true, 'code' => 200, 'ignored' => true];
    }

    if ($topic !== '' && !str_contains($topic, 'payment')) {
        return ['ok' => true, 'code' => 200, 'ignored' => true];
    }

    return grid402_mp_sync_payment($dataId);
}

/**
 * Consulta status da ordem para polling no frontend ou retorno do Checkout Pro.
 */
function grid402_mp_get_order_status(string $orderId, ?string $paymentIdHint = null): array {
    $orderId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($orderId));
    if ($orderId === '') {
        return ['ok' => false, 'code' => 400, 'error' => 'MissingOrderId', 'message' => 'Parametro order_id obrigatorio e deve conter caracteres validos.'];
    }

    $order = grid402_mp_with_orders(static function (array &$store) use ($orderId): array {
        return [$store['orders'][$orderId] ?? null, false];
    });

    if (!$order) {
        return ['ok' => false, 'code' => 404, 'error' => 'OrderNotFound', 'message' => 'Ordem nao encontrada.'];
    }

    if ($order['status'] === 'approved' && !empty($order['pass_token'])) {
        return [
            'ok' => true,
            'code' => 200,
            'order_id' => $order['order_id'],
            'tier' => $order['tier'],
            'label' => $order['label'],
            'amount_brl' => $order['amount_brl'],
            'credits' => $order['credits'],
            'ttl_days' => $order['ttl_days'],
            'status' => 'approved',
            'sandbox' => (bool) ($order['sandbox'] ?? false),
            'pass_token' => $order['pass_token'],
            'topup_applied' => !empty($order['topup_applied']),
            'credits_added' => !empty($order['topup_applied']) ? (int) ($order['credits_added'] ?? $order['credits']) : null,
            'credits_remaining' => isset($order['credits_remaining']) ? (int) $order['credits_remaining'] : null,
        ];
    }

    $pid = trim((string) ($paymentIdHint ?? $order['mp_payment_id'] ?? ''));
    $hasTransport = is_callable($GLOBALS['grid402_mp_http_transport'] ?? null);
    if ($order['status'] === 'pending' && (!empty($hasTransport) || empty($order['sandbox']))) {
        if ($pid !== '') {
            $sync = grid402_mp_sync_payment($pid, $orderId);
            if (!empty($sync['pass_token'])) {
                return $sync;
            }
            if (isset($sync['status'])) {
                $order['status'] = $sync['status'];
            }
        } else {
            // Fallback Checkout Pro: quando webhook atrasa e nao ha payment_id na URL, busca por external_reference
            $searchResp = grid402_mp_http('GET', '/v1/payments/search?external_reference=' . rawurlencode($orderId) . '&sort=date_created&criteria=desc');
            $results = is_array($searchResp['data']['results'] ?? null) ? $searchResp['data']['results'] : [];
            if ($searchResp['status'] >= 200 && $searchResp['status'] < 300 && !empty($results)) {
                $chosen = null;
                foreach ($results as $cand) {
                    if (is_array($cand) && strtolower((string) ($cand['status'] ?? '')) === 'approved') {
                        $chosen = $cand;
                        break;
                    }
                }
                if ($chosen === null && is_array($results[0])) {
                    $chosen = $results[0];
                }
                if ($chosen !== null && !empty($chosen['id'])) {
                    $chosenStatus = strtolower((string) ($chosen['status'] ?? 'pending'));
                    if ($chosenStatus === 'approved') {
                        $paidAmt = (float) ($chosen['transaction_amount'] ?? 0);
                        $isOrderSandbox = isset($chosen['live_mode']) ? !$chosen['live_mode'] : grid402_mp_is_sandbox();
                        $chosenEmail = trim((string) ($chosen['payer']['email'] ?? ''));
                        $chosenName = trim((string) ($chosen['payer']['first_name'] ?? ''));
                        $fin = grid402_mp_finalize_approved_order(
                            $orderId,
                            (string) $chosen['id'],
                            $paidAmt,
                            $isOrderSandbox,
                            $chosenEmail !== '' ? $chosenEmail : null,
                            $chosenName !== '' ? $chosenName : null,
                            $chosen
                        );
                        if (!empty($fin['pass_token'])) {
                            return $fin;
                        }
                    } else {
                        $order['status'] = $chosenStatus;
                    }
                }
            }
        }
    }

    return [
        'ok' => true,
        'code' => 200,
        'order_id' => $order['order_id'],
        'tier' => $order['tier'],
        'label' => $order['label'],
        'amount_brl' => $order['amount_brl'],
        'credits' => $order['credits'],
        'ttl_days' => $order['ttl_days'],
        'status' => $order['status'],
        'sandbox' => (bool) ($order['sandbox'] ?? false),
        'pass_token' => $order['pass_token'] ?? null,
    ];
}

/**
 * Aprova ordem simulada apenas quando GRID402_MP_SANDBOX=true.
 */
function grid402_mp_sandbox_approve(string $orderId): array {
    if (!grid402_mp_is_sandbox()) {
        return ['ok' => false, 'code' => 403, 'error' => 'SandboxDisabled', 'message' => 'Aprovacao simulada disponivel apenas com GRID402_MP_SANDBOX=true.'];
    }

    $orderId = trim($orderId);
    $order = grid402_mp_with_orders(static function (array &$store) use ($orderId): array {
        return [$store['orders'][$orderId] ?? null, false];
    });
    if (!$order) {
        return ['ok' => false, 'code' => 404, 'error' => 'OrderNotFound', 'message' => 'Ordem nao encontrada.'];
    }

    return grid402_mp_finalize_approved_order(
        $orderId,
        'sandbox_' . $orderId,
        (float) $order['amount_brl'],
        true
    );
}
