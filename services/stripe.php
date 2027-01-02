<?php
/**
 * Grid402 - Checkout Cartao Internacional / Apple Pay em USD via Stripe REST API
 *
 * PHP 8.1+ cURL puro (zero dependencias Composer), timeouts rigorosos (4s connect / 10s total),
 * validacao obrigatoria HMAC-SHA256 Stripe-Signature (tolerancia <= 300s, hash_equals),
 * persistencia atomica via flock(LOCK_EX) em stripe_orders.json / stripe_subscriptions.json,
 * idempotencia estrita, bloqueio de top-up em passes com locked_limits=true e politica Zero-PII.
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
 * Tabela oficial de planos e pacotes em USD via Stripe Checkout.
 *
 * @return array<string, array<string, mixed>>
 */
function grid402_stripe_packages(): array {
    return [
        'starter_usd' => [
            'tier' => 'starter_usd',
            'label' => 'Starter Pass (USD)',
            'amount_cents' => 500,
            'amount_usd' => 5.00,
            'raw_usdc_units' => 5000000,
            'credits' => 1000,
            'ttl_days' => 180,
            'mode' => 'payment',
            'interval' => null,
        ],
        'pro_monthly_usd' => [
            'tier' => 'pro_monthly_usd',
            'label' => 'Pro Monthly (USD)',
            'amount_cents' => 1500,
            'amount_usd' => 15.00,
            'raw_usdc_units' => 15000000,
            'credits' => 3500,
            'ttl_days' => 45,
            'mode' => 'subscription',
            'interval' => 'month',
        ],
        'fleet_monthly_usd' => [
            'tier' => 'fleet_monthly_usd',
            'label' => 'Fleet Monthly (USD)',
            'amount_cents' => 4900,
            'amount_usd' => 49.00,
            'raw_usdc_units' => 49000000,
            'credits' => 15000,
            'ttl_days' => 45,
            'mode' => 'subscription',
            'interval' => 'month',
        ],
    ];
}

function grid402_stripe_secret_key(): string {
    if (array_key_exists('grid402_stripe_secret_key_override', $GLOBALS)) {
        return trim((string) $GLOBALS['grid402_stripe_secret_key_override']);
    }
    $val = function_exists('grid402_env')
        ? (string) grid402_env('GRID402_STRIPE_SECRET_KEY', '')
        : (string) (getenv('GRID402_STRIPE_SECRET_KEY') ?: '');
    return trim($val);
}

function grid402_stripe_webhook_secret(): string {
    if (array_key_exists('grid402_stripe_webhook_secret_override', $GLOBALS)) {
        return trim((string) $GLOBALS['grid402_stripe_webhook_secret_override']);
    }
    $val = function_exists('grid402_env')
        ? (string) grid402_env('GRID402_STRIPE_WEBHOOK_SECRET', '')
        : (string) (getenv('GRID402_STRIPE_WEBHOOK_SECRET') ?: '');
    return trim($val);
}

function grid402_stripe_currency(): string {
    $val = function_exists('grid402_env')
        ? strtolower(trim((string) grid402_env('GRID402_STRIPE_CURRENCY', 'usd')))
        : 'usd';
    return $val !== '' ? $val : 'usd';
}

function grid402_stripe_success_url(): string {
    $val = function_exists('grid402_env')
        ? trim((string) grid402_env('GRID402_STRIPE_SUCCESS_URL', ''))
        : '';
    if ($val !== '') {
        return $val;
    }
    $domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
    return $domain . '/pass?stripe_session_id={CHECKOUT_SESSION_ID}';
}

function grid402_stripe_cancel_url(): string {
    $val = function_exists('grid402_env')
        ? trim((string) grid402_env('GRID402_STRIPE_CANCEL_URL', ''))
        : '';
    if ($val !== '') {
        return $val;
    }
    $domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
    return $domain . '/pass?stripe_canceled=1';
}

function grid402_stripe_orders_file(): string {
    if (defined('GRID402_FILE_STRIPE_ORDERS')) {
        return (string) GRID402_FILE_STRIPE_ORDERS;
    }
    $dir = defined('GRID402_PRIVATE_DIR') ? (string) GRID402_PRIVATE_DIR : (dirname(__DIR__) . '/private_data');
    return rtrim($dir, '/\\') . '/stripe_orders.json';
}

function grid402_stripe_subscriptions_file(): string {
    if (defined('GRID402_FILE_STRIPE_SUBSCRIPTIONS')) {
        return (string) GRID402_FILE_STRIPE_SUBSCRIPTIONS;
    }
    $dir = defined('GRID402_PRIVATE_DIR') ? (string) GRID402_PRIVATE_DIR : (dirname(__DIR__) . '/private_data');
    return rtrim($dir, '/\\') . '/stripe_subscriptions.json';
}

/**
 * Executa operacao atomica sobre stripe_orders.json protegido por flock(LOCK_EX).
 */
function grid402_stripe_with_orders(callable $callback): mixed {
    $file = grid402_stripe_orders_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return null;
    }

    $result = null;
    try {
        if (flock($fp, LOCK_EX)) {
            try {
                $store = grid402_read_locked_json($fp, []);
                if (!isset($store['orders']) || !is_array($store['orders'])) {
                    $store['orders'] = [];
                }
                if (!isset($store['session_map']) || !is_array($store['session_map'])) {
                    $store['session_map'] = [];
                }

                [$result, $dirty] = $callback($store);

                if ($dirty) {
                    ftruncate($fp, 0);
                    rewind($fp);
                    fwrite($fp, (string) json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                    fflush($fp);
                }
            } finally {
                flock($fp, LOCK_UN);
            }
        }
    } finally {
        fclose($fp);
    }

    return $result;
}

/**
 * Executa operacao atomica sobre stripe_subscriptions.json protegido por flock(LOCK_EX).
 */
function grid402_stripe_with_subscriptions(callable $callback): mixed {
    $file = grid402_stripe_subscriptions_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return null;
    }

    $result = null;
    try {
        if (flock($fp, LOCK_EX)) {
            try {
                $store = grid402_read_locked_json($fp, []);
                if (!isset($store['subscriptions']) || !is_array($store['subscriptions'])) {
                    $store['subscriptions'] = [];
                }
                if (!isset($store['stripe_sub_map']) || !is_array($store['stripe_sub_map'])) {
                    $store['stripe_sub_map'] = [];
                }
                if (!isset($store['session_map']) || !is_array($store['session_map'])) {
                    $store['session_map'] = [];
                }
                if (!isset($store['processed_invoices']) || !is_array($store['processed_invoices'])) {
                    $store['processed_invoices'] = [];
                }

                [$result, $dirty] = $callback($store);

                if ($dirty) {
                    ftruncate($fp, 0);
                    rewind($fp);
                    fwrite($fp, (string) json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                    fflush($fp);
                }
            } finally {
                flock($fp, LOCK_UN);
            }
        }
    } finally {
        fclose($fp);
    }

    return $result;
}

/**
 * Remove segredos e PII antes de retornar ou registrar detalhes de erro da Stripe.
 */
function grid402_stripe_sanitize_error_detail(array $resp, string $fallback): string {
    $parts = [];
    $httpCode = (int) ($resp['http_code'] ?? $resp['status'] ?? 0);
    if ($httpCode > 0) {
        $parts[] = 'HTTP ' . $httpCode;
    }

    $data = is_array($resp['data'] ?? null) ? $resp['data'] : [];
    $errObj = is_array($data['error'] ?? null) ? $data['error'] : [];
    $msg = trim((string) ($errObj['message'] ?? $data['message'] ?? ''));
    $code = trim((string) ($errObj['code'] ?? $errObj['type'] ?? ''));
    if ($code !== '') {
        $parts[] = $code;
    }
    if ($msg !== '') {
        $parts[] = $msg;
    }

    $transportErr = trim((string) ($resp['error'] ?? ''));
    if ($transportErr !== '' && empty($parts)) {
        $parts[] = $transportErr;
    }

    $detail = !empty($parts) ? implode(' | ', $parts) : $fallback;
    $detail = preg_replace('/Bearer\s+[A-Za-z0-9._-]+/i', 'Bearer [REDACTED]', $detail) ?? $detail;
    $detail = preg_replace('/(?:sk|rk|pk|whsec)_(?:live|test)?_[A-Za-z0-9]+/i', '[STRIPE_SECRET_REDACTED]', $detail) ?? $detail;
    $detail = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '[EMAIL_REDACTED]', $detail) ?? $detail;
    $detail = preg_replace('/[\r\n\t]+/', ' ', trim($detail)) ?? trim($detail);
    return substr($detail, 0, 220);
}

function grid402_stripe_log_gateway_error(string $operation, string $safeDetail, int $httpCode = 502): void {
    if (function_exists('grid402_log_request')) {
        grid402_log_request([
            'service' => 'pass-stripe',
            'status' => $httpCode,
            'payment_source' => 'pass',
            'error' => 'StripeGatewayError[' . $operation . ']: ' . $safeDetail,
            'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? 'POST'),
        ]);
    }
}

/**
 * Cliente HTTP para a API REST da Stripe (application/x-www-form-urlencoded).
 * Suporta $GLOBALS['grid402_stripe_transport'] para testes offline deterministicos.
 *
 * @return array{http_code: int, data: array<string, mixed>, error: string}
 */
function grid402_stripe_http(string $method, string $path, ?array $formParams = null, ?string $idempotencyKey = null): array {
    $secretKey = grid402_stripe_secret_key();
    if ($secretKey === '') {
        return ['http_code' => 0, 'data' => [], 'error' => 'GRID402_STRIPE_SECRET_KEY missing.'];
    }

    $base = defined('GRID402_STRIPE_API_BASE') ? rtrim((string) GRID402_STRIPE_API_BASE, '/') : 'https://api.stripe.com';
    $url = $base . $path;
    $upperMethod = strtoupper($method);
    $encodedBody = ($formParams !== null && $upperMethod !== 'GET')
        ? http_build_query($formParams, '', '&', PHP_QUERY_RFC3986)
        : '';

    $headers = [
        'Authorization: Bearer ' . $secretKey,
        'Accept: application/json',
    ];
    if ($upperMethod === 'POST') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    if ($idempotencyKey !== null && $idempotencyKey !== '' && $upperMethod === 'POST') {
        $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    }

    $customTransport = $GLOBALS['grid402_stripe_transport'] ?? null;
    if (is_callable($customTransport)) {
        $resp = $customTransport($url, $headers, $encodedBody, $upperMethod);
        $httpCode = is_array($resp) ? (int) ($resp['http_code'] ?? $resp['status'] ?? 0) : 0;
        $rawBody = is_array($resp) ? ($resp['body'] ?? '') : '';
        $err = is_array($resp) ? trim((string) ($resp['error'] ?? '')) : 'invalid_stripe_transport_response';
        if (is_array($rawBody)) {
            $decoded = $rawBody;
        } else {
            $decoded = is_string($rawBody) && $rawBody !== '' ? @json_decode($rawBody, true) : [];
        }
        return [
            'http_code' => $httpCode,
            'data' => is_array($decoded) ? $decoded : [],
            'error' => $err,
        ];
    }

    if (!function_exists('curl_init')) {
        return ['http_code' => 0, 'data' => [], 'error' => 'cURL extension unavailable.'];
    }

    $sslVerify = defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true;
    $ch = @curl_init($url);
    if ($ch === false) {
        return ['http_code' => 0, 'data' => [], 'error' => 'Failed to initialize cURL.'];
    }

    $opts = [
        CURLOPT_CUSTOMREQUEST => $upperMethod,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT => 'Grid402-Stripe-Client/1.0',
        CURLOPT_SSL_VERIFYPEER => $sslVerify,
        CURLOPT_SSL_VERIFYHOST => $sslVerify ? 2 : 0,
    ];
    if ($upperMethod === 'POST') {
        $opts[CURLOPT_POSTFIELDS] = $encodedBody;
    }

    @curl_setopt_array($ch, $opts);
    $raw = @curl_exec($ch);
    $httpCode = (int) @curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = trim((string) @curl_error($ch));
    @curl_close($ch);

    if (!is_string($raw) || $httpCode === 0) {
        return [
            'http_code' => 0,
            'data' => [],
            'error' => $curlErr !== '' ? $curlErr : 'Network failure contacting Stripe API.',
        ];
    }

    $decoded = @json_decode($raw, true);
    return [
        'http_code' => $httpCode,
        'data' => is_array($decoded) ? $decoded : [],
        'error' => '',
    ];
}

/**
 * Valida token pass_g402_... opcional para top-up, rejeitando passes com locked_limits=true (HTTP 400).
 *
 * @return array<string, mixed>
 */
function grid402_stripe_validate_topup_token(string $topupPassToken): array {
    $clean = strtolower(trim($topupPassToken));
    if ($clean === '') {
        return ['valid' => true, 'token' => ''];
    }

    if (grid402_pass_verify_token_format($clean) === null) {
        return [
            'valid' => false,
            'code' => 400,
            'error' => 'InvalidTopupToken',
            'message' => 'The topup_pass_token format or HMAC signature is invalid.',
        ];
    }

    $status = grid402_get_session_pass_status($clean);
    if (empty($status['ok'])) {
        return [
            'valid' => false,
            'code' => 404,
            'error' => 'TopupPassNotFound',
            'message' => 'Session Pass specified for top-up was not found.',
        ];
    }

    $tierLower = strtolower(trim((string) ($status['tier'] ?? '')));
    if (!empty($status['locked_limits']) || $tierLower === 'finance_pack') {
        return [
            'valid' => false,
            'code' => 400,
            'error' => 'LockedLimitsTopupRejected',
            'message' => 'Top-up is not allowed on a Session Pass with locked_limits enabled (such as finance_pack, promo, or sandbox passes).',
        ];
    }

    return [
        'valid' => true,
        'token' => (string) ($status['pass_token'] ?? $clean),
        'status' => $status,
    ];
}

/**
 * Cria uma Stripe Checkout Session em USD (avulso/top-up ou assinatura mensal) e persiste estado pendente.
 *
 * @return array<string, mixed>
 */
function grid402_stripe_create_checkout(string $tier, string $customerEmail = '', string $topupPassToken = '', string $couponCode = ''): array {
    if (grid402_stripe_secret_key() === '') {
        return [
            'ok' => false,
            'code' => 503,
            'error' => 'StripeNotConfigured',
            'message' => 'Stripe USD checkout is not configured on this server. Please use USDC or Mercado Pago.',
        ];
    }

    $packages = grid402_stripe_packages();
    $tierKey = strtolower(trim($tier));
    if (!isset($packages[$tierKey])) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidTier',
            'message' => 'Invalid USD tier. Choose starter_usd, pro_monthly_usd, or fleet_monthly_usd.',
        ];
    }
    $pkg = $packages[$tierKey];

    $topupCheck = grid402_stripe_validate_topup_token($topupPassToken);
    if (empty($topupCheck['valid'])) {
        return [
            'ok' => false,
            'code' => (int) ($topupCheck['code'] ?? 400),
            'error' => (string) ($topupCheck['error'] ?? 'InvalidTopupToken'),
            'message' => (string) ($topupCheck['message'] ?? 'Invalid top-up pass token.'),
        ];
    }
    $cleanTopupToken = (string) ($topupCheck['token'] ?? '');

    $trimmedEmail = trim($customerEmail);
    $validEmail = null;
    if ($trimmedEmail !== '') {
        $checkedEmail = filter_var($trimmedEmail, FILTER_VALIDATE_EMAIL);
        if ($checkedEmail === false) {
            return [
                'ok' => false,
                'code' => 400,
                'error' => 'InvalidCustomerEmail',
                'message' => 'Please provide a valid customer_email address.',
            ];
        }
        $deliverable = function_exists('grid402_mailer_is_deliverable_email')
            ? grid402_mailer_is_deliverable_email($checkedEmail)
            : true;
        if ($deliverable) {
            $validEmail = $checkedEmail;
        }
    }

    $currency = grid402_stripe_currency();
    $isSub = ($pkg['mode'] === 'subscription');
    $localId = ($isSub ? 'st_sub_' : 'st_ord_') . bin2hex(random_bytes(8));

    $promoRes = ['applied' => false, 'reason' => 'no_coupon', 'coupon_code' => '', 'bonus_credits' => 0, 'total_credits' => (int) $pkg['credits']];
    $normCouponStripe = function_exists('grid402_first_topup_normalize_coupon') ? grid402_first_topup_normalize_coupon($couponCode) : '';
    if ($normCouponStripe !== '' && function_exists('grid402_first_topup_reserve')) {
        $promoRes = grid402_first_topup_reserve($localId, $tierKey, $normCouponStripe, (string) ($validEmail ?? ''), $cleanTopupToken);
    }
    $orderBaseCredits = (int) $pkg['credits'];
    $orderBonusCredits = (!$isSub && !empty($promoRes['applied'])) ? (int) ($promoRes['bonus_credits'] ?? 0) : 0;
    $orderTotalCredits = $orderBaseCredits + $orderBonusCredits;

    $formParams = [
        'mode' => $pkg['mode'],
        'success_url' => grid402_stripe_success_url(),
        'cancel_url' => grid402_stripe_cancel_url(),
        'client_reference_id' => $localId,
        'line_items[0][quantity]' => 1,
        'line_items[0][price_data][currency]' => $currency,
        'line_items[0][price_data][unit_amount]' => (int) $pkg['amount_cents'],
        'line_items[0][price_data][product_data][name]' => 'Grid402 ' . $pkg['label'],
        'line_items[0][price_data][product_data][description]' => 'Prepaid Session Pass (' . number_format($orderTotalCredits, 0, '.', ',') . ' credits)',
        'metadata[tier]' => $pkg['tier'],
        'metadata[credits]' => (string) $orderTotalCredits,
    ];

    if ($isSub) {
        $formParams['line_items[0][price_data][recurring][interval]'] = (string) ($pkg['interval'] ?? 'month');
        $formParams['subscription_data[description]'] = 'Grid402 Session Pass';
        $formParams['subscription_data[metadata][subscription_id]'] = $localId;
        $formParams['subscription_data[metadata][tier]'] = $pkg['tier'];
        $formParams['metadata[subscription_id]'] = $localId;
        if ($cleanTopupToken !== '') {
            $formParams['subscription_data[metadata][topup_pass_token]'] = $cleanTopupToken;
            $formParams['metadata[topup_pass_token]'] = $cleanTopupToken;
        }
    } else {
        $formParams['payment_intent_data[statement_descriptor]'] = 'GRID402';
        $formParams['payment_intent_data[metadata][order_id]'] = $localId;
        $formParams['payment_intent_data[metadata][tier]'] = $pkg['tier'];
        $formParams['metadata[order_id]'] = $localId;
        if ($cleanTopupToken !== '') {
            $formParams['payment_intent_data[metadata][topup_pass_token]'] = $cleanTopupToken;
            $formParams['metadata[topup_pass_token]'] = $cleanTopupToken;
        }
    }

    if ($validEmail !== null) {
        $formParams['customer_email'] = $validEmail;
    }

    $resp = grid402_stripe_http('POST', '/v1/checkout/sessions', $formParams, $localId);
    if ($resp['http_code'] < 200 || $resp['http_code'] >= 300 || empty($resp['data']['id']) || empty($resp['data']['url'])) {
        if (!empty($promoRes['applied']) && function_exists('grid402_first_topup_release')) {
            grid402_first_topup_release($localId);
        }
        $detail = grid402_stripe_sanitize_error_detail($resp, 'Failed to create Stripe Checkout Session.');
        grid402_stripe_log_gateway_error('create_checkout', $detail, 502);
        return [
            'ok' => false,
            'code' => 502,
            'error' => 'StripeGatewayError',
            'message' => $detail,
        ];
    }

    $sessionId = (string) $resp['data']['id'];
    $checkoutUrl = (string) $resp['data']['url'];
    $isLivemode = isset($resp['data']['livemode']) ? (bool) $resp['data']['livemode'] : !str_starts_with(grid402_stripe_secret_key(), 'sk_test_');
    $now = time();

    if ($isSub) {
        $subRecord = [
            'subscription_id' => $localId,
            'stripe_session_id' => $sessionId,
            'stripe_subscription_id' => null,
            'tier' => $pkg['tier'],
            'label' => $pkg['label'],
            'amount_cents' => (int) $pkg['amount_cents'],
            'amount_usd' => (float) $pkg['amount_usd'],
            'currency' => $currency,
            'credits_per_cycle' => (int) $pkg['credits'],
            'ttl_days' => (int) $pkg['ttl_days'],
            'status' => 'pending',
            'sandbox' => !$isLivemode,
            'pass_token' => ($cleanTopupToken !== '' ? $cleanTopupToken : null),
            'topup_token' => ($cleanTopupToken !== '' ? $cleanTopupToken : null),
            'cycles_paid' => 0,
            'customer_email' => $validEmail,
            'email_status' => null,
            'last_email_cycle' => 0,
            'email_sent_at' => null,
            'last_payment_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        grid402_stripe_with_subscriptions(static function (array &$store) use ($localId, $sessionId, $subRecord): array {
            $store['subscriptions'][$localId] = $subRecord;
            $store['session_map'][$sessionId] = $localId;
            return [true, true];
        });
    } else {
        $orderRecord = [
            'order_id' => $localId,
            'stripe_session_id' => $sessionId,
            'stripe_payment_intent' => null,
            'tier' => $pkg['tier'],
            'label' => $pkg['label'],
            'mode' => $pkg['mode'],
            'amount_cents' => (int) $pkg['amount_cents'],
            'amount_usd' => (float) $pkg['amount_usd'],
            'raw_usdc_units' => (int) $pkg['raw_usdc_units'],
            'currency' => $currency,
            'base_credits' => $orderBaseCredits,
            'bonus_credits' => $orderBonusCredits,
            'credits' => $orderTotalCredits,
            'coupon_code' => !empty($promoRes['applied']) ? (string) ($promoRes['coupon_code'] ?? '') : '',
            'promo_reason' => (string) ($promoRes['reason'] ?? ''),
            'ttl_days' => (int) $pkg['ttl_days'],
            'status' => 'pending',
            'sandbox' => !$isLivemode,
            'pass_token' => null,
            'topup_token' => ($cleanTopupToken !== '' ? $cleanTopupToken : null),
            'topup_applied' => false,
            'customer_email' => $validEmail,
            'email_status' => null,
            'email_sent_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        grid402_stripe_with_orders(static function (array &$store) use ($localId, $sessionId, $orderRecord): array {
            $store['orders'][$localId] = $orderRecord;
            $store['session_map'][$sessionId] = $localId;
            return [true, true];
        });
    }

    return [
        'ok' => true,
        'code' => 200,
        'checkout_url' => $checkoutUrl,
        'session_id' => $sessionId,
        'order_id' => $localId,
        'subscription_id' => $isSub ? $localId : null,
        'tier' => $pkg['tier'],
        'label' => $pkg['label'],
        'mode' => $pkg['mode'],
        'amount_cents' => (int) $pkg['amount_cents'],
        'amount_usd' => (float) $pkg['amount_usd'],
        'currency' => $currency,
        'base_credits' => $orderBaseCredits,
        'bonus_credits' => $orderBonusCredits,
        'credits' => $orderTotalCredits,
        'coupon_code' => (!$isSub && !empty($promoRes['applied'])) ? (string) ($promoRes['coupon_code'] ?? '') : null,
        'promo_applied' => (!$isSub && !empty($promoRes['applied'])),
        'promo_reason' => (string) ($promoRes['reason'] ?? ''),
        'ttl_days' => (int) $pkg['ttl_days'],
        'status' => 'pending',
        'topup_pass_token' => ($cleanTopupToken !== '' ? $cleanTopupToken : null),
    ];
}

/**
 * Valida o cabecalho Stripe-Signature (t=<ts>,v1=<hex>) com tolerancia <= 300s e hash_equals().
 */
function grid402_stripe_verify_webhook_signature(string $signatureHeader, string $rawBody, string $secret, ?int $nowTs = null): bool {
    if ($secret === '' || trim($signatureHeader) === '') {
        return false;
    }

    $timestamp = null;
    $signatures = [];
    foreach (explode(',', $signatureHeader) as $part) {
        $kv = explode('=', trim($part), 2);
        if (count($kv) !== 2) {
            continue;
        }
        $k = strtolower(trim($kv[0]));
        $v = trim($kv[1]);
        if ($k === 't' && ctype_digit($v) && (int) $v > 0) {
            $timestamp = (int) $v;
        } elseif ($k === 'v1' && preg_match('/^[a-f0-9]{64}$/i', $v) === 1) {
            $signatures[] = strtolower($v);
        }
    }

    if ($timestamp === null || empty($signatures)) {
        return false;
    }

    $now = $nowTs ?? time();
    if (abs($now - $timestamp) > 300) {
        return false;
    }

    $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
    foreach ($signatures as $v1) {
        if (hash_equals($expected, $v1)) {
            return true;
        }
    }

    return false;
}

/**
 * Infere o tier USD pelo metadata ou pelo valor em centavos.
 */
function grid402_stripe_resolve_tier_from_payload(array $metadata, int $amountCents, string $mode = 'payment'): ?string {
    $packages = grid402_stripe_packages();
    $metaTier = strtolower(trim((string) ($metadata['tier'] ?? '')));
    if ($metaTier !== '' && isset($packages[$metaTier])) {
        return $metaTier;
    }
    foreach ($packages as $key => $pkg) {
        if ((int) $pkg['amount_cents'] === $amountCents && ($mode === '' || $pkg['mode'] === $mode)) {
            return $key;
        }
    }
    return null;
}

/**
 * Finaliza uma compra avulsa ou top-up USD (mode=payment) de forma estritamente idempotente.
 *
 * @return array<string, mixed>
 */
function grid402_stripe_finalize_payment_order(array $session): array {
    $sessionId = trim((string) ($session['id'] ?? ''));
    $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
    $refOrderId = trim((string) ($metadata['order_id'] ?? $session['client_reference_id'] ?? ''));
    $packages = grid402_stripe_packages();
    $amountTotal = isset($session['amount_total']) ? (int) $session['amount_total'] : 0;
    $resolvedTier = grid402_stripe_resolve_tier_from_payload($metadata, $amountTotal, 'payment') ?? 'starter_usd';
    $pkgDefault = $packages[$resolvedTier];
    $paymentIntent = trim((string) ($session['payment_intent'] ?? ''));
    $isLivemode = isset($session['livemode']) ? (bool) $session['livemode'] : true;
    $rawTopupMeta = trim((string) ($metadata['topup_pass_token'] ?? ''));
    $currency = strtolower(trim((string) ($session['currency'] ?? grid402_stripe_currency())));

    // Passo 1 (lock em stripe_orders.json): localiza ou registra ordem e checa idempotencia/valor
    $precheck = grid402_stripe_with_orders(static function (array &$store) use (
        $sessionId,
        $refOrderId,
        $pkgDefault,
        $amountTotal,
        $paymentIntent,
        $isLivemode,
        $rawTopupMeta,
        $currency
    ): array {
        $orderId = '';
        if ($sessionId !== '' && isset($store['session_map'][$sessionId])) {
            $orderId = (string) $store['session_map'][$sessionId];
        } elseif ($refOrderId !== '' && isset($store['orders'][$refOrderId])) {
            $orderId = $refOrderId;
        }

        $dirty = false;
            if ($orderId === '') {
                $hasGrid402Ref = ($refOrderId !== '' && str_starts_with($refOrderId, 'st_ord_'))
                    || isset($metadata['order_id'])
                    || isset($metadata['tier']);
                if (!$hasGrid402Ref) {
                    return [['done' => true, 'response' => ['ok' => true, 'code' => 200, 'ignored' => true, 'reason' => 'UnrecognizedCheckoutSession']], false];
                }
                if ($sessionId === '' && $refOrderId === '') {
                    return [['done' => true, 'response' => ['ok' => false, 'code' => 400, 'error' => 'MissingSessionReference', 'message' => 'Checkout session missing id and order reference.']], false];
                }
            $orderId = $refOrderId !== '' ? $refOrderId : ('st_ord_' . substr(hash('sha256', $sessionId), 0, 16));
            $now = time();
            $validTopup = '';
            if ($rawTopupMeta !== '' && grid402_pass_verify_token_format($rawTopupMeta) !== null) {
                $validTopup = strtolower($rawTopupMeta);
            }
            $store['orders'][$orderId] = [
                'order_id' => $orderId,
                'stripe_session_id' => $sessionId !== '' ? $sessionId : null,
                'stripe_payment_intent' => $paymentIntent !== '' ? $paymentIntent : null,
                'tier' => $pkgDefault['tier'],
                'label' => $pkgDefault['label'],
                'mode' => 'payment',
                'amount_cents' => (int) $pkgDefault['amount_cents'],
                'amount_usd' => (float) $pkgDefault['amount_usd'],
                'raw_usdc_units' => (int) $pkgDefault['raw_usdc_units'],
                'currency' => $currency !== '' ? $currency : 'usd',
                'credits' => (int) $pkgDefault['credits'],
                'ttl_days' => (int) $pkgDefault['ttl_days'],
                'status' => 'pending',
                'sandbox' => !$isLivemode,
                'pass_token' => null,
                'topup_token' => ($validTopup !== '' ? $validTopup : null),
                'topup_applied' => false,
                'customer_email' => null,
                'email_status' => null,
                'email_sent_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($sessionId !== '') {
                $store['session_map'][$sessionId] = $orderId;
            }
            $dirty = true;
        }

        $order = $store['orders'][$orderId];
        if (!empty($order['pass_token']) && ($order['status'] ?? '') === 'approved') {
            return [[
                'done' => true,
                'response' => [
                    'ok' => true,
                    'code' => 200,
                    'idempotent' => true,
                    'order_id' => $orderId,
                    'session_id' => $order['stripe_session_id'] ?? $sessionId,
                    'status' => 'approved',
                    'mode' => 'payment',
                    'tier' => $order['tier'],
                    'label' => $order['label'] ?? $order['tier'],
                    'amount_cents' => (int) ($order['amount_cents'] ?? 0),
                    'amount_usd' => (float) ($order['amount_usd'] ?? 0),
                    'credits' => (int) ($order['credits'] ?? 0),
                    'ttl_days' => (int) ($order['ttl_days'] ?? 180),
                    'pass_token' => $order['pass_token'],
                    'topup_applied' => !empty($order['topup_applied']),
                    'credits_added' => !empty($order['topup_applied']) ? (int) ($order['credits_added'] ?? $order['credits']) : null,
                    'credits_remaining' => isset($order['credits_remaining']) ? (int) $order['credits_remaining'] : null,
                    'sandbox' => !empty($order['sandbox']),
                ],
            ], $dirty];
        }

        $expectedCents = (int) ($order['amount_cents'] ?? 0);
        if ($expectedCents <= 0 || $amountTotal <= 0 || $amountTotal < $expectedCents) {
            return [[
                'done' => true,
                'response' => [
                    'ok' => false,
                    'code' => 402,
                    'error' => 'InsufficientAmount',
                    'message' => 'Paid amount is missing, zero, or lower than the selected tier price.',
                ],
            ], $dirty];
        }
        $expectedCurrency = strtolower(trim((string) ($order['currency'] ?? grid402_stripe_currency())));
        $actualCurrency = strtolower(trim($currency));
        if ($actualCurrency === '' || $actualCurrency !== $expectedCurrency) {
            return [[
                'done' => true,
                'response' => [
                    'ok' => false,
                    'code' => 402,
                    'error' => 'CurrencyMismatch',
                    'message' => 'Paid currency does not match the expected order currency.',
                ],
            ], $dirty];
        }

        return [['done' => false, 'order_id' => $orderId, 'order' => $order], $dirty];
    });

    if (!is_array($precheck)) {
        return ['ok' => false, 'code' => 500, 'error' => 'StorageError', 'message' => 'Failed to access Stripe orders storage.'];
    }
    if (!empty($precheck['done'])) {
        return $precheck['response'];
    }

    $orderId = (string) $precheck['order_id'];
    $orderSnapshot = $precheck['order'];
    $topupTokenTarget = trim((string) ($orderSnapshot['topup_token'] ?? ''));
    if ($topupTokenTarget === '' && $rawTopupMeta !== '') {
        $topupTokenTarget = $rawTopupMeta;
    }
    $isTopup = ($topupTokenTarget !== '');
    $credits = max(1, (int) ($orderSnapshot['credits'] ?? $pkgDefault['credits']));
    $ttlDays = max(1, (int) ($orderSnapshot['ttl_days'] ?? $pkgDefault['ttl_days']));
    $amountUsd = (float) ($orderSnapshot['amount_usd'] ?? $pkgDefault['amount_usd']);
    $isSandbox = !empty($orderSnapshot['sandbox']);

    // Passo 2 (fora do lock de stripe_orders.json): emite ou recarrega o Session Pass
    if ($isTopup) {
        $check = grid402_stripe_validate_topup_token($topupTokenTarget);
        if (empty($check['valid'])) {
            return [
                'ok' => false,
                'code' => (int) ($check['code'] ?? 400),
                'error' => (string) ($check['error'] ?? 'LockedLimitsTopupRejected'),
                'message' => (string) ($check['message'] ?? 'Top-up rejected for incompatible Session Pass.'),
            ];
        }
        $topupRes = grid402_topup_session_pass(
            (string) $check['token'],
            $credits,
            $ttlDays,
            'stripe_order_' . $orderId,
            [
                'source' => 'stripe_usd',
                'outcome' => 'topup',
            ]
        );
        if (empty($topupRes['ok']) || empty($topupRes['pass_token'])) {
            return [
                'ok' => false,
                'code' => (int) ($topupRes['code'] ?? 500),
                'error' => (string) ($topupRes['error'] ?? 'PassTopupFailed'),
                'message' => (string) ($topupRes['message'] ?? 'Failed to top up Session Pass.'),
            ];
        }
        $issued = [
            'pass_token' => (string) $topupRes['pass_token'],
            'credits_total' => (int) ($topupRes['credits_total'] ?? $credits),
            'credits_remaining' => (int) ($topupRes['credits_remaining'] ?? $credits),
            'credits_added' => (int) ($topupRes['credits_added'] ?? $credits),
            'expires_at' => (string) ($topupRes['expires_at'] ?? ''),
        ];
    } else {
        $txLockKey = 'stripe_sess_' . ($sessionId !== '' ? $sessionId : $orderId);
        if ((int) ($orderSnapshot['bonus_credits'] ?? 0) > 0 && function_exists('grid402_first_topup_redeem')) {
            grid402_first_topup_redeem($orderId);
        }
        $repo = grid402_pass_repository();
        $opening = ['endpoint' => 'stripe_usd', 'outcome' => 'topup'];
        if ($repo instanceof JsonFlockPassRepository) {
            $issuedRaw = $repo->issueExactPass(
                $txLockKey, $credits, $ttlDays, (string) ($orderSnapshot['tier'] ?? 'starter_usd'), $amountUsd, false, $opening
            );
        } elseif (method_exists($repo, 'issueExactPass')) {
            $issuedRaw = $repo->issueExactPass(
                $txLockKey, $credits, $ttlDays, (string) ($orderSnapshot['tier'] ?? 'starter_usd'), $amountUsd, false
            );
        } else {
            $issuedRaw = grid402_issue_session_pass($txLockKey, (int) ($orderSnapshot['raw_usdc_units'] ?? 5000000), false);
        }
        if (empty($issuedRaw['pass_token'])) {
            return ['ok' => false, 'code' => 500, 'error' => 'PassIssuanceFailed', 'message' => 'Failed to issue Session Pass.'];
        }
        if (!($repo instanceof JsonFlockPassRepository)) {
            $repo->recordStatementEvent((string) $issuedRaw['pass_token'], [
                'ts_epoch' => time(),
                'endpoint' => 'stripe_usd',
                'credits_debited' => 0,
                'credits_credited' => $credits,
                'credits_after' => (int) ($issuedRaw['credits_remaining'] ?? $credits),
                'http_status' => 200,
                'outcome' => 'topup',
            ]);
        }
        $issued = [
            'pass_token' => (string) $issuedRaw['pass_token'],
            'credits_total' => (int) ($issuedRaw['credits_total'] ?? $credits),
            'credits_remaining' => (int) ($issuedRaw['credits_remaining'] ?? $credits),
            'credits_added' => null,
            'expires_at' => (string) ($issuedRaw['expires_at'] ?? ''),
        ];
    }

    // Passo 3 (lock rapido em stripe_orders.json): grava aprovacao garantindo idempotencia concorrente
    $res = grid402_stripe_with_orders(static function (array &$store) use ($orderId, $sessionId, $paymentIntent, $issued, $isTopup): array {
        if (!isset($store['orders'][$orderId])) {
            return [['ok' => false, 'code' => 404, 'error' => 'OrderNotFound', 'message' => 'Stripe order not found.'], false];
        }
        $cur = $store['orders'][$orderId];
        if (!empty($cur['pass_token']) && ($cur['status'] ?? '') === 'approved') {
            return [[
                'ok' => true,
                'code' => 200,
                'idempotent' => true,
                'order_id' => $orderId,
                'session_id' => $cur['stripe_session_id'] ?? $sessionId,
                'status' => 'approved',
                'mode' => 'payment',
                'tier' => $cur['tier'],
                'label' => $cur['label'] ?? $cur['tier'],
                'amount_cents' => (int) ($cur['amount_cents'] ?? 0),
                'amount_usd' => (float) ($cur['amount_usd'] ?? 0),
                'credits' => (int) ($cur['credits'] ?? 0),
                'ttl_days' => (int) ($cur['ttl_days'] ?? 180),
                'pass_token' => $cur['pass_token'],
                'topup_applied' => !empty($cur['topup_applied']),
                'credits_added' => !empty($cur['topup_applied']) ? (int) ($cur['credits_added'] ?? $cur['credits']) : null,
                'credits_remaining' => isset($cur['credits_remaining']) ? (int) $cur['credits_remaining'] : null,
                'sandbox' => !empty($cur['sandbox']),
            ], false];
        }

        $now = time();
        $store['orders'][$orderId]['status'] = 'approved';
        if ($sessionId !== '') {
            $store['orders'][$orderId]['stripe_session_id'] = $sessionId;
            $store['session_map'][$sessionId] = $orderId;
        }
        if ($paymentIntent !== '') {
            $store['orders'][$orderId]['stripe_payment_intent'] = $paymentIntent;
        }
        $store['orders'][$orderId]['pass_token'] = $issued['pass_token'];
        $store['orders'][$orderId]['topup_applied'] = $isTopup;
        $store['orders'][$orderId]['credits_remaining'] = (int) $issued['credits_remaining'];
        if ($isTopup) {
            $store['orders'][$orderId]['credits_added'] = (int) $issued['credits_added'];
        }
        $store['orders'][$orderId]['updated_at'] = $now;

        $updated = $store['orders'][$orderId];
        return [[
            'ok' => true,
            'code' => 200,
            'idempotent' => false,
            'order_id' => $orderId,
            'session_id' => $updated['stripe_session_id'] ?? $sessionId,
            'status' => 'approved',
            'mode' => 'payment',
            'tier' => $updated['tier'],
            'label' => $updated['label'] ?? $updated['tier'],
            'amount_cents' => (int) ($updated['amount_cents'] ?? 0),
            'amount_usd' => (float) ($updated['amount_usd'] ?? 0),
            'credits' => (int) ($issued['credits_total'] ?? $updated['credits']),
            'ttl_days' => (int) ($updated['ttl_days'] ?? 180),
            'expires_at' => $issued['expires_at'] ?? null,
            'pass_token' => $issued['pass_token'],
            'topup_applied' => $isTopup,
            'credits_added' => $isTopup ? (int) $issued['credits_added'] : null,
            'credits_remaining' => (int) $issued['credits_remaining'],
            'sandbox' => !empty($updated['sandbox']),
        ], true];
    });

    if (!empty($res['ok']) && empty($res['idempotent'])) {
        $proofId = 'stripe_' . ($sessionId !== '' ? $sessionId : $orderId);
        if (function_exists('grid402_record_telemetry')) {
            grid402_record_telemetry(
                'pass',
                200,
                !$isSandbox,
                $proofId,
                null,
                $isSandbox ? 0.0 : $amountUsd,
                $isSandbox ? 'sandbox' : 'paid',
                ['payment_source' => $isSandbox ? 'sandbox' : 'stripe', 'tier' => (string) ($res['tier'] ?? 'starter_usd')]
            );
        }
        if (function_exists('grid402_log_request')) {
            grid402_log_request([
                'service' => 'pass-stripe',
                'status' => 200,
                'payment_source' => $isSandbox ? 'sandbox' : 'stripe',
                'price_usdc' => $isSandbox ? '0.0000' : number_format($amountUsd, 4, '.', ''),
                'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? 'POST'),
            ]);
            $res['logged_paid_request'] = true;
        }
        if (!$isSandbox && function_exists('grid402_growth_event')) {
            grid402_growth_event('pass_purchase', [
                'service' => 'pass',
                'payer' => 'stripe_' . $orderId,
                'amount_usdc' => $amountUsd,
                'proof' => $proofId,
            ]);
        }
        if (!$isSandbox && function_exists('grid402_notify_telegram_purchase')) {
            $stripeCountry = trim((string) ($session['customer_details']['address']['country'] ?? ''));
            grid402_notify_telegram_purchase(
                'pass (' . ($res['tier'] ?? 'starter_usd') . ' Stripe USD)',
                $amountUsd,
                $proofId,
                false,
                'stripe',
                $stripeCountry !== '' ? strtoupper($stripeCountry) : null
            );
        }

        // E-mail transacional idempotente em ingles via Resend (fail-safe e Zero-PII)
        if (($orderSnapshot['email_status'] ?? '') !== 'sent' && function_exists('grid402_mailer_send_session_pass')) {
            try {
                $candidateHookEmail = trim((string) ($session['customer_details']['email'] ?? $session['customer_email'] ?? ''));
                $candidateOrderEmail = trim((string) ($orderSnapshot['customer_email'] ?? ''));
                $recipientEmail = '';
                if ($candidateHookEmail !== '' && grid402_mailer_is_deliverable_email($candidateHookEmail)) {
                    $recipientEmail = $candidateHookEmail;
                } elseif ($candidateOrderEmail !== '' && grid402_mailer_is_deliverable_email($candidateOrderEmail)) {
                    $recipientEmail = $candidateOrderEmail;
                }

                $customerName = trim((string) ($session['customer_details']['name'] ?? ''));
                $expiresDisplay = (string) ($res['expires_at'] ?? '');
                if ($expiresDisplay === '') {
                    $expiresDisplay = gmdate('Y-m-d\TH:i:s\Z', time() + ($ttlDays * 86400));
                }

                $mailRes = grid402_mailer_send_session_pass($recipientEmail, [
                    'lang' => 'en',
                    'customer_name' => $customerName !== '' ? $customerName : 'Customer',
                    'amount_display' => '$' . number_format($amountUsd, 2, '.', '') . ' USD',
                    'pass_token' => (string) ($res['pass_token'] ?? ''),
                    'credits_total' => (string) ($res['credits'] ?? $credits),
                    'tier' => (string) ($res['label'] ?? $res['tier'] ?? 'Starter Pass (USD)'),
                    'expires_at' => $expiresDisplay,
                ]);

                $mailStatus = (string) ($mailRes['status'] ?? 'failed');
                $mailSent = !empty($mailRes['sent']);
                $mailSentAt = $mailSent ? gmdate('Y-m-d\TH:i:s\Z') : null;

                grid402_stripe_with_orders(static function (array &$store) use ($orderId, $mailStatus, $mailSent, $mailSentAt): array {
                    if (!isset($store['orders'][$orderId])) {
                        return [false, false];
                    }
                    if (($store['orders'][$orderId]['email_status'] ?? '') === 'sent') {
                        return [false, false];
                    }
                    $store['orders'][$orderId]['email_status'] = $mailStatus;
                    if ($mailSent && $mailSentAt !== null) {
                        $store['orders'][$orderId]['email_sent_at'] = $mailSentAt;
                    }
                    // Zero-PII: sempre limpa customer_email apos tentativa de envio
                    unset($store['orders'][$orderId]['customer_email']);
                    $store['orders'][$orderId]['updated_at'] = time();
                    return [true, true];
                });

                $res['email_status'] = $mailStatus;
                if ($mailSentAt !== null) {
                    $res['email_sent_at'] = $mailSentAt;
                }
            } catch (\Throwable $e) {
                $res['email_status'] = 'failed';
                grid402_stripe_with_orders(static function (array &$store) use ($orderId): array {
                    if (isset($store['orders'][$orderId])) {
                        unset($store['orders'][$orderId]['customer_email']);
                        return [true, true];
                    }
                    return [false, false];
                });
            }
        } elseif (!empty($orderSnapshot['customer_email'])) {
            grid402_stripe_with_orders(static function (array &$store) use ($orderId): array {
                if (isset($store['orders'][$orderId]['customer_email'])) {
                    unset($store['orders'][$orderId]['customer_email']);
                    return [true, true];
                }
                return [false, false];
            });
        }
    }

    return $res;
}

/**
 * Aplica um ciclo pago de assinatura USD (checkout inicial ou renovacao invoice.paid) de forma idempotente.
 *
 * @return array<string, mixed>
 */
function grid402_stripe_apply_subscription_paid_cycle(
    string $localSubId,
    string $invoiceRef,
    int $paidCents,
    ?string $customerEmail = null,
    ?string $customerName = null,
    string $sessionId = '',
    ?string $currency = null
): array {
    $cleanSubId = trim($localSubId);
    $cleanInvRef = trim($invoiceRef);
    if ($cleanSubId === '' || $cleanInvRef === '') {
        return ['ok' => false, 'code' => 400, 'error' => 'InvalidSubscriptionCycle', 'message' => 'Missing subscription_id or invoice reference.'];
    }

    $precheck = grid402_stripe_with_subscriptions(static function (array &$store) use ($cleanSubId, $cleanInvRef, $paidCents, $sessionId, $currency): array {
        if (!isset($store['subscriptions'][$cleanSubId]) || !is_array($store['subscriptions'][$cleanSubId])) {
            return [['done' => true, 'response' => ['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Stripe subscription not found.']], false];
        }
        $sub = $store['subscriptions'][$cleanSubId];
        $linkedSessionId = $sessionId !== '' ? $sessionId : trim((string) ($sub['stripe_session_id'] ?? ''));
        $sessionKey = $linkedSessionId !== '' ? ('session_' . $linkedSessionId) : '';
        $isUnboundCycle1Invoice = $sessionKey !== ''
            && str_starts_with($cleanInvRef, 'in_')
            && isset($store['processed_invoices'][$sessionKey])
            && empty($sub['first_cycle_invoice_bound'])
            && (int) ($sub['cycles_paid'] ?? 0) === 1;

        if (isset($store['processed_invoices'][$cleanInvRef])
            || ($sessionId !== '' && isset($store['processed_invoices']['session_' . $sessionId]))
            || $isUnboundCycle1Invoice
        ) {
            $dirtyBind = false;
            if ($isUnboundCycle1Invoice) {
                $store['subscriptions'][$cleanSubId]['first_cycle_invoice_bound'] = $cleanInvRef;
                $store['processed_invoices'][$cleanInvRef] = $store['processed_invoices'][$sessionKey];
                $dirtyBind = true;
            }
            $prev = $store['processed_invoices'][$cleanInvRef] ?? ($sessionKey !== '' ? ($store['processed_invoices'][$sessionKey] ?? []) : []);
            return [[
                'done' => true,
                'response' => [
                    'ok' => true,
                    'code' => 200,
                    'idempotent' => true,
                    'subscription_id' => $cleanSubId,
                    'session_id' => $sub['stripe_session_id'] ?? $sessionId,
                    'status' => (string) ($sub['status'] ?? 'active'),
                    'mode' => 'subscription',
                    'tier' => (string) ($sub['tier'] ?? ''),
                    'label' => (string) ($sub['label'] ?? $sub['tier'] ?? ''),
                    'amount_cents' => (int) ($sub['amount_cents'] ?? 0),
                    'amount_usd' => (float) ($sub['amount_usd'] ?? 0),
                    'pass_token' => $sub['pass_token'] ?? null,
                    'credits' => (int) ($sub['credits_per_cycle'] ?? 0),
                    'credits_added' => (int) ($prev['credited'] ?? $sub['credits_per_cycle'] ?? 0),
                    'cycles_paid' => (int) ($sub['cycles_paid'] ?? 1),
                    'sandbox' => !empty($sub['sandbox']),
                ],
            ], $dirtyBind];
        }

        $subStatus = strtolower((string) ($sub['status'] ?? 'pending'));
        if ($subStatus === 'canceled' || $subStatus === 'cancelled') {
            return [[
                'done' => true,
                'response' => [
                    'ok' => false,
                    'code' => 409,
                    'error' => 'SubscriptionCanceled',
                    'message' => 'Subscription is canceled and cannot receive new credits.',
                ],
            ], false];
        }

        $expectedCents = (int) ($sub['amount_cents'] ?? 0);
        if ($expectedCents <= 0 || $paidCents <= 0 || $paidCents < $expectedCents) {
            return [[
                'done' => true,
                'response' => [
                    'ok' => false,
                    'code' => 402,
                    'error' => 'InsufficientAmount',
                    'message' => 'Paid amount is missing, zero, or lower than the subscription plan price.',
                ],
            ], false];
        }
        if ($currency !== null) {
            $expectedCurrency = strtolower(trim((string) ($sub['currency'] ?? grid402_stripe_currency())));
            $actualCurrency = strtolower(trim($currency));
            if ($actualCurrency === '' || $actualCurrency !== $expectedCurrency) {
                return [[
                    'done' => true,
                    'response' => [
                        'ok' => false,
                        'code' => 402,
                        'error' => 'CurrencyMismatch',
                        'message' => 'Paid currency does not match the expected subscription currency.',
                    ],
                ], false];
            }
        }

        return [['done' => false, 'sub' => $sub], false];
    });

    if (!is_array($precheck)) {
        return ['ok' => false, 'code' => 500, 'error' => 'StorageError', 'message' => 'Failed to access Stripe subscriptions storage.'];
    }
    if (!empty($precheck['done'])) {
        return $precheck['response'];
    }

    $subSnapshot = $precheck['sub'];
    $credits = max(1, (int) ($subSnapshot['credits_per_cycle'] ?? 3500));
    $ttlDays = max(30, (int) ($subSnapshot['ttl_days'] ?? 45));
    $existingToken = trim((string) ($subSnapshot['pass_token'] ?? ''));
    $amountUsd = (float) ($subSnapshot['amount_usd'] ?? 15.00);
    $isSandbox = !empty($subSnapshot['sandbox']);
    $tierName = (string) ($subSnapshot['tier'] ?? 'pro_monthly_usd');

    if ($existingToken !== '') {
        $check = grid402_stripe_validate_topup_token($existingToken);
        if (empty($check['valid'])) {
            return [
                'ok' => false,
                'code' => (int) ($check['code'] ?? 400),
                'error' => (string) ($check['error'] ?? 'LockedLimitsTopupRejected'),
                'message' => (string) ($check['message'] ?? 'Subscription target pass is incompatible.'),
            ];
        }
        $topupRes = grid402_topup_session_pass(
            (string) $check['token'],
            $credits,
            $ttlDays,
            'stripe_inv_' . $cleanInvRef,
            [
                'source' => 'stripe_subscription',
                'outcome' => 'subscription_renewal',
            ]
        );
        if (empty($topupRes['ok']) || empty($topupRes['pass_token'])) {
            return [
                'ok' => false,
                'code' => (int) ($topupRes['code'] ?? 500),
                'error' => (string) ($topupRes['error'] ?? 'SubscriptionTopupFailed'),
                'message' => (string) ($topupRes['message'] ?? 'Failed to apply subscription renewal credits.'),
            ];
        }
        $targetToken = (string) $topupRes['pass_token'];
        $creditsRemaining = (int) ($topupRes['credits_remaining'] ?? $credits);
        $creditsTotal = (int) ($topupRes['credits_total'] ?? $credits);
        $expiresAt = (string) ($topupRes['expires_at'] ?? '');
    } else {
        $repo = grid402_pass_repository();
        $initTxKey = 'stripe_sub_init_' . $cleanSubId;
        if ($repo instanceof JsonFlockPassRepository) {
            $issued = $repo->issueExactPass($initTxKey, $credits, $ttlDays, $tierName, $amountUsd, false, [
                'endpoint' => 'stripe_subscription',
                'outcome' => 'subscription_renewal',
            ]);
        } elseif (method_exists($repo, 'issueExactPass')) {
            $issued = $repo->issueExactPass($initTxKey, $credits, $ttlDays, $tierName, $amountUsd, false);
        } else {
            $issued = grid402_issue_session_pass($initTxKey, $credits * 5000, false);
        }
        if (empty($issued['pass_token'])) {
            return ['ok' => false, 'code' => 500, 'error' => 'PassIssuanceFailed', 'message' => 'Failed to issue subscription Session Pass.'];
        }
        $targetToken = (string) $issued['pass_token'];
        $creditsRemaining = (int) ($issued['credits_remaining'] ?? $credits);
        $creditsTotal = (int) ($issued['credits_total'] ?? $credits);
        $expiresAt = (string) ($issued['expires_at'] ?? '');

        if (!($repo instanceof JsonFlockPassRepository)) {
            $repo->recordStatementEvent($targetToken, [
                'ts_epoch' => time(),
                'endpoint' => 'stripe_subscription',
                'credits_debited' => 0,
                'credits_credited' => $credits,
                'credits_after' => $creditsRemaining,
                'http_status' => 200,
                'outcome' => 'subscription_renewal',
            ]);
        }
    }

    $saved = grid402_stripe_with_subscriptions(static function (array &$store) use ($cleanSubId, $cleanInvRef, $sessionId, $targetToken, $credits, $creditsTotal, $creditsRemaining, $isSandbox): array {
        if (!isset($store['subscriptions'][$cleanSubId]) || !is_array($store['subscriptions'][$cleanSubId])) {
            return [['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Stripe subscription not found.'], false];
        }
        $subNowCur = $store['subscriptions'][$cleanSubId];
        $linkedSess = $sessionId !== '' ? $sessionId : trim((string) ($subNowCur['stripe_session_id'] ?? ''));
        $sessKey = $linkedSess !== '' ? ('session_' . $linkedSess) : '';
        $isUnboundC1 = $sessKey !== ''
            && str_starts_with($cleanInvRef, 'in_')
            && isset($store['processed_invoices'][$sessKey])
            && empty($subNowCur['first_cycle_invoice_bound'])
            && (int) ($subNowCur['cycles_paid'] ?? 0) === 1;
        if (isset($store['processed_invoices'][$cleanInvRef])
            || ($sessionId !== '' && isset($store['processed_invoices']['session_' . $sessionId]))
            || $isUnboundC1
        ) {
            $dirtyBind = false;
            if ($isUnboundC1) {
                $store['subscriptions'][$cleanSubId]['first_cycle_invoice_bound'] = $cleanInvRef;
                $store['processed_invoices'][$cleanInvRef] = $store['processed_invoices'][$sessKey];
                $dirtyBind = true;
            }
            $subNow = $store['subscriptions'][$cleanSubId];
            return [[
                'ok' => true,
                'code' => 200,
                'idempotent' => true,
                'subscription_id' => $cleanSubId,
                'session_id' => $subNow['stripe_session_id'] ?? $sessionId,
                'status' => (string) ($subNow['status'] ?? 'active'),
                'mode' => 'subscription',
                'tier' => (string) ($subNow['tier'] ?? ''),
                'label' => (string) ($subNow['label'] ?? $subNow['tier'] ?? ''),
                'amount_cents' => (int) ($subNow['amount_cents'] ?? 0),
                'amount_usd' => (float) ($subNow['amount_usd'] ?? 0),
                'pass_token' => $subNow['pass_token'] ?? $targetToken,
                'credits' => (int) ($subNow['credits_per_cycle'] ?? $credits),
                'credits_added' => $credits,
                'cycles_paid' => (int) ($subNow['cycles_paid'] ?? 1),
                'sandbox' => $isSandbox,
            ], $dirtyBind];
        }

        $now = time();
        $nowIso = gmdate('Y-m-d\TH:i:s\Z', $now);
        $newCycleNum = (int) ($store['subscriptions'][$cleanSubId]['cycles_paid'] ?? 0) + 1;
        $store['subscriptions'][$cleanSubId]['status'] = 'active';
        $store['subscriptions'][$cleanSubId]['pass_token'] = $targetToken;
        $store['subscriptions'][$cleanSubId]['cycles_paid'] = $newCycleNum;
        $store['subscriptions'][$cleanSubId]['last_payment_at'] = $nowIso;
        $store['subscriptions'][$cleanSubId]['updated_at'] = $now;
        $invRecord = [
            'subscription_id' => $cleanSubId,
            'credited' => $credits,
            'ts' => $nowIso,
        ];
        $store['processed_invoices'][$cleanInvRef] = $invRecord;
        if ($newCycleNum === 1 && str_starts_with($cleanInvRef, 'in_')) {
            $store['subscriptions'][$cleanSubId]['first_cycle_invoice_bound'] = $cleanInvRef;
            if ($sessKey !== '') {
                $store['processed_invoices'][$sessKey] = $invRecord;
            }
        }

        $subNow = $store['subscriptions'][$cleanSubId];
        return [[
            'ok' => true,
            'code' => 200,
            'idempotent' => false,
            'subscription_id' => $cleanSubId,
            'session_id' => $subNow['stripe_session_id'] ?? $sessionId,
            'status' => 'active',
            'mode' => 'subscription',
            'tier' => (string) ($subNow['tier'] ?? ''),
            'label' => (string) ($subNow['label'] ?? $subNow['tier'] ?? ''),
            'amount_cents' => (int) ($subNow['amount_cents'] ?? 0),
            'amount_usd' => (float) ($subNow['amount_usd'] ?? 0),
            'pass_token' => $targetToken,
            'credits' => $creditsTotal,
            'credits_added' => $credits,
            'credits_remaining' => $creditsRemaining,
            'cycles_paid' => (int) $subNow['cycles_paid'],
            'sandbox' => $isSandbox,
        ], true];
    });

    if (!empty($saved['ok']) && empty($saved['idempotent'])) {
        $saved['credits_remaining'] = $creditsRemaining;
        $saved['credits_total'] = $creditsTotal;
        $saved['expires_at'] = $expiresAt;

        $proofId = 'stripe_inv_' . $cleanInvRef;
        if (function_exists('grid402_record_telemetry')) {
            grid402_record_telemetry(
                'pass',
                200,
                !$isSandbox,
                $proofId,
                null,
                $isSandbox ? 0.0 : $amountUsd,
                $isSandbox ? 'sandbox' : 'paid',
                ['payment_source' => $isSandbox ? 'sandbox' : 'stripe', 'tier' => $tierName]
            );
        }
        if (function_exists('grid402_log_request')) {
            grid402_log_request([
                'service' => 'pass-stripe-subscription',
                'status' => 200,
                'payment_source' => $isSandbox ? 'sandbox' : 'stripe',
                'price_usdc' => $isSandbox ? '0.0000' : number_format($amountUsd, 4, '.', ''),
                'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? 'POST'),
            ]);
            $saved['logged_paid_request'] = true;
        }
        if (!$isSandbox && function_exists('grid402_notify_telegram_purchase')) {
            grid402_notify_telegram_purchase(
                'subscription (' . $tierName . ' Stripe USD ciclo #' . ($saved['cycles_paid'] ?? 1) . ')',
                $amountUsd,
                $proofId,
                false,
                'stripe',
                null
            );
        }

        // E-mail transacional idempotente por ciclo de assinatura em ingles (fail-safe e Zero-PII)
        $currentCycle = (int) ($saved['cycles_paid'] ?? 1);
        $lastEmailCycle = (int) ($subSnapshot['last_email_cycle'] ?? 0);
        if ($lastEmailCycle < $currentCycle && function_exists('grid402_mailer_send_session_pass')) {
            try {
                $candidateHookEmail = trim((string) ($customerEmail ?? ''));
                $candidateSubEmail = trim((string) ($subSnapshot['customer_email'] ?? ''));
                $recipientEmail = '';
                if ($candidateHookEmail !== '' && grid402_mailer_is_deliverable_email($candidateHookEmail)) {
                    $recipientEmail = $candidateHookEmail;
                } elseif ($candidateSubEmail !== '' && grid402_mailer_is_deliverable_email($candidateSubEmail)) {
                    $recipientEmail = $candidateSubEmail;
                }

                $expiresDisplay = $expiresAt !== ''
                    ? $expiresAt
                    : gmdate('Y-m-d\TH:i:s\Z', time() + ($ttlDays * 86400));

                $mailRes = grid402_mailer_send_session_pass($recipientEmail, [
                    'lang' => 'en',
                    'customer_name' => trim((string) ($customerName ?? '')) !== '' ? trim((string) $customerName) : 'Customer',
                    'amount_display' => '$' . number_format($amountUsd, 2, '.', '') . ' USD',
                    'pass_token' => $targetToken,
                    'credits_total' => (string) $creditsTotal,
                    'tier' => (string) ($subSnapshot['label'] ?? $tierName),
                    'expires_at' => $expiresDisplay,
                ]);

                $mailStatus = (string) ($mailRes['status'] ?? 'failed');
                $mailSent = !empty($mailRes['sent']);
                $mailSentAt = $mailSent ? gmdate('Y-m-d\TH:i:s\Z') : null;

                grid402_stripe_with_subscriptions(static function (array &$store) use ($cleanSubId, $cleanInvRef, $currentCycle, $mailStatus, $mailSent, $mailSentAt): array {
                    if (!isset($store['subscriptions'][$cleanSubId]) || !is_array($store['subscriptions'][$cleanSubId])) {
                        return [false, false];
                    }
                    $store['subscriptions'][$cleanSubId]['email_status'] = $mailStatus;
                    if ($mailSent && $mailSentAt !== null) {
                        $store['subscriptions'][$cleanSubId]['last_email_cycle'] = $currentCycle;
                        $store['subscriptions'][$cleanSubId]['email_sent_at'] = $mailSentAt;
                    }
                    // Zero-PII: limpa customer_email apos envio
                    unset($store['subscriptions'][$cleanSubId]['customer_email']);
                    if (isset($store['processed_invoices'][$cleanInvRef]) && is_array($store['processed_invoices'][$cleanInvRef])) {
                        $store['processed_invoices'][$cleanInvRef]['email_status'] = $mailStatus;
                    }
                    $store['subscriptions'][$cleanSubId]['updated_at'] = time();
                    return [true, true];
                });

                $saved['email_status'] = $mailStatus;
                if ($mailSentAt !== null) {
                    $saved['email_sent_at'] = $mailSentAt;
                }
            } catch (\Throwable $e) {
                $saved['email_status'] = 'failed';
                grid402_stripe_with_subscriptions(static function (array &$store) use ($cleanSubId): array {
                    if (isset($store['subscriptions'][$cleanSubId])) {
                        unset($store['subscriptions'][$cleanSubId]['customer_email']);
                        return [true, true];
                    }
                    return [false, false];
                });
            }
        } elseif (!empty($subSnapshot['customer_email'])) {
            grid402_stripe_with_subscriptions(static function (array &$store) use ($cleanSubId): array {
                if (isset($store['subscriptions'][$cleanSubId]['customer_email'])) {
                    unset($store['subscriptions'][$cleanSubId]['customer_email']);
                    return [true, true];
                }
                return [false, false];
            });
        }
    }

    return $saved;
}

/**
 * Trata evento checkout.session.completed (payment ou subscription).
 *
 * @return array<string, mixed>
 */
function grid402_stripe_process_checkout_session(array $session): array {
    $sessionId = trim((string) ($session['id'] ?? ''));
    $mode = strtolower(trim((string) ($session['mode'] ?? 'payment')));
    $paymentStatus = strtolower(trim((string) ($session['payment_status'] ?? '')));

    if ($mode === 'subscription') {
        $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $stripeSubId = trim((string) ($session['subscription'] ?? ''));
        $invoiceId = trim((string) ($session['invoice'] ?? ''));
        $refSubId = trim((string) ($metadata['subscription_id'] ?? $session['client_reference_id'] ?? ''));
        $amountTotal = isset($session['amount_total']) ? (int) $session['amount_total'] : 0;
        $packages = grid402_stripe_packages();
        $resolvedTier = grid402_stripe_resolve_tier_from_payload($metadata, $amountTotal, 'subscription') ?? 'pro_monthly_usd';
        $pkgDefault = $packages[$resolvedTier];
        $isLivemode = isset($session['livemode']) ? (bool) $session['livemode'] : true;
        $currency = strtolower(trim((string) ($session['currency'] ?? grid402_stripe_currency())));
        $rawTopupMeta = trim((string) ($metadata['topup_pass_token'] ?? ''));

        $hasGrid402SubRef = ($refSubId !== '' && str_starts_with($refSubId, 'st_sub_'))
            || isset($metadata['subscription_id'])
            || isset($metadata['tier']);

        $localSubId = grid402_stripe_with_subscriptions(static function (array &$store) use (
            $sessionId,
            $stripeSubId,
            $refSubId,
            $pkgDefault,
            $isLivemode,
            $currency,
            $rawTopupMeta,
            $hasGrid402SubRef
        ): array {
            $foundId = '';
            if ($sessionId !== '' && isset($store['session_map'][$sessionId])) {
                $foundId = (string) $store['session_map'][$sessionId];
            } elseif ($stripeSubId !== '' && isset($store['stripe_sub_map'][$stripeSubId])) {
                $foundId = (string) $store['stripe_sub_map'][$stripeSubId];
            } elseif ($refSubId !== '' && isset($store['subscriptions'][$refSubId])) {
                $foundId = $refSubId;
            }

            $dirty = false;
            if ($foundId === '') {
                if (!$hasGrid402SubRef) {
                    return ['', false];
                }
                $foundId = $refSubId !== ''
                    ? $refSubId
                    : ('st_sub_' . substr(hash('sha256', $stripeSubId !== '' ? $stripeSubId : $sessionId), 0, 16));
                $validTopup = '';
                if ($rawTopupMeta !== '' && grid402_pass_verify_token_format($rawTopupMeta) !== null) {
                    $validTopup = strtolower($rawTopupMeta);
                }
                $now = time();
                $store['subscriptions'][$foundId] = [
                    'subscription_id' => $foundId,
                    'stripe_session_id' => $sessionId !== '' ? $sessionId : null,
                    'stripe_subscription_id' => $stripeSubId !== '' ? $stripeSubId : null,
                    'tier' => $pkgDefault['tier'],
                    'label' => $pkgDefault['label'],
                    'amount_cents' => (int) $pkgDefault['amount_cents'],
                    'amount_usd' => (float) $pkgDefault['amount_usd'],
                    'currency' => $currency !== '' ? $currency : 'usd',
                    'credits_per_cycle' => (int) $pkgDefault['credits'],
                    'ttl_days' => (int) $pkgDefault['ttl_days'],
                    'status' => 'pending',
                    'sandbox' => !$isLivemode,
                    'pass_token' => ($validTopup !== '' ? $validTopup : null),
                    'topup_token' => ($validTopup !== '' ? $validTopup : null),
                    'cycles_paid' => 0,
                    'customer_email' => null,
                    'email_status' => null,
                    'last_email_cycle' => 0,
                    'email_sent_at' => null,
                    'last_payment_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $dirty = true;
            }

            if ($stripeSubId !== '') {
                if (($store['subscriptions'][$foundId]['stripe_subscription_id'] ?? null) !== $stripeSubId) {
                    $store['subscriptions'][$foundId]['stripe_subscription_id'] = $stripeSubId;
                    $dirty = true;
                }
                if (($store['stripe_sub_map'][$stripeSubId] ?? null) !== $foundId) {
                    $store['stripe_sub_map'][$stripeSubId] = $foundId;
                    $dirty = true;
                }
            }
            if ($sessionId !== '' && ($store['session_map'][$sessionId] ?? null) !== $foundId) {
                $store['session_map'][$sessionId] = $foundId;
                $dirty = true;
            }

            return [$foundId, $dirty];
        });

        if ($localSubId === '') {
            return ['ok' => true, 'code' => 200, 'ignored' => true, 'reason' => 'UnrecognizedSubscriptionSession'];
        }
        if (!is_string($localSubId)) {
            return ['ok' => false, 'code' => 500, 'error' => 'StorageError', 'message' => 'Failed to register Stripe subscription.'];
        }

        if ($paymentStatus === 'paid') {
            $invoiceRef = $invoiceId !== '' ? $invoiceId : ('session_' . ($sessionId !== '' ? $sessionId : $localSubId));
            $customerEmail = trim((string) ($session['customer_details']['email'] ?? $session['customer_email'] ?? ''));
            $customerName = trim((string) ($session['customer_details']['name'] ?? ''));
            return grid402_stripe_apply_subscription_paid_cycle(
                $localSubId,
                $invoiceRef,
                $amountTotal,
                $customerEmail !== '' ? $customerEmail : null,
                $customerName !== '' ? $customerName : null,
                $sessionId,
                $currency
            );
        }

        if ($paymentStatus === 'no_payment_required') {
            return [
                'ok' => false,
                'code' => 402,
                'error' => 'ZeroAmountNotAccepted',
                'message' => 'Zero-amount or 100% discounted checkout sessions are not accepted.',
            ];
        }

        return [
            'ok' => true,
            'code' => 200,
            'subscription_id' => $localSubId,
            'session_id' => $sessionId,
            'status' => 'pending',
            'mode' => 'subscription',
        ];
    }

    if ($paymentStatus === 'no_payment_required') {
        return [
            'ok' => false,
            'code' => 402,
            'error' => 'ZeroAmountNotAccepted',
            'message' => 'Zero-amount or 100% discounted checkout sessions are not accepted.',
        ];
    }

    if ($paymentStatus !== '' && $paymentStatus !== 'paid') {
        return [
            'ok' => true,
            'code' => 200,
            'session_id' => $sessionId,
            'status' => 'pending',
            'mode' => 'payment',
        ];
    }

    return grid402_stripe_finalize_payment_order($session);
}

/**
 * Trata evento invoice.paid (ativacao inicial ou renovacao mensal de assinatura USD).
 *
 * @return array<string, mixed>
 */
function grid402_stripe_process_invoice_paid(array $invoice): array {
    $invoiceId = trim((string) ($invoice['id'] ?? ''));
    $stripeSubId = trim((string) (
        $invoice['subscription']
        ?? ($invoice['parent']['subscription_details']['subscription'] ?? '')
    ));

    if ($invoiceId === '' || $stripeSubId === '') {
        return ['ok' => true, 'code' => 200, 'ignored' => true];
    }

    $metadata = [];
    if (is_array($invoice['subscription_details']['metadata'] ?? null)) {
        $metadata = $invoice['subscription_details']['metadata'];
    } elseif (is_array($invoice['parent']['subscription_details']['metadata'] ?? null)) {
        $metadata = $invoice['parent']['subscription_details']['metadata'];
    } elseif (is_array($invoice['lines']['data'][0]['metadata'] ?? null)) {
        $metadata = $invoice['lines']['data'][0]['metadata'];
    }

    $amountPaid = isset($invoice['amount_paid']) ? (int) $invoice['amount_paid'] : 0;
    $resolvedTier = grid402_stripe_resolve_tier_from_payload($metadata, $amountPaid, 'subscription');
    $packages = grid402_stripe_packages();
    $isLivemode = isset($invoice['livemode']) ? (bool) $invoice['livemode'] : true;
    $currency = strtolower(trim((string) ($invoice['currency'] ?? grid402_stripe_currency())));
    $refSubId = trim((string) ($metadata['subscription_id'] ?? ''));
    $rawTopupMeta = trim((string) ($metadata['topup_pass_token'] ?? ''));

    $localSubId = grid402_stripe_with_subscriptions(static function (array &$store) use (
        $stripeSubId,
        $refSubId,
        $resolvedTier,
        $packages,
        $isLivemode,
        $currency,
        $rawTopupMeta
    ): array {
        if (isset($store['stripe_sub_map'][$stripeSubId])) {
            return [(string) $store['stripe_sub_map'][$stripeSubId], false];
        }
        if ($refSubId !== '' && isset($store['subscriptions'][$refSubId])) {
            $store['subscriptions'][$refSubId]['stripe_subscription_id'] = $stripeSubId;
            $store['stripe_sub_map'][$stripeSubId] = $refSubId;
            return [$refSubId, true];
        }
        if ($resolvedTier !== null && isset($packages[$resolvedTier])) {
            $pkg = $packages[$resolvedTier];
            $newId = $refSubId !== '' ? $refSubId : ('st_sub_' . substr(hash('sha256', $stripeSubId), 0, 16));
            $validTopup = '';
            if ($rawTopupMeta !== '' && grid402_pass_verify_token_format($rawTopupMeta) !== null) {
                $validTopup = strtolower($rawTopupMeta);
            }
            $now = time();
            $store['subscriptions'][$newId] = [
                'subscription_id' => $newId,
                'stripe_session_id' => null,
                'stripe_subscription_id' => $stripeSubId,
                'tier' => $pkg['tier'],
                'label' => $pkg['label'],
                'amount_cents' => (int) $pkg['amount_cents'],
                'amount_usd' => (float) $pkg['amount_usd'],
                'currency' => $currency !== '' ? $currency : 'usd',
                'credits_per_cycle' => (int) $pkg['credits'],
                'ttl_days' => (int) $pkg['ttl_days'],
                'status' => 'pending',
                'sandbox' => !$isLivemode,
                'pass_token' => ($validTopup !== '' ? $validTopup : null),
                'topup_token' => ($validTopup !== '' ? $validTopup : null),
                'cycles_paid' => 0,
                'customer_email' => null,
                'email_status' => null,
                'last_email_cycle' => 0,
                'email_sent_at' => null,
                'last_payment_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $store['stripe_sub_map'][$stripeSubId] = $newId;
            return [$newId, true];
        }
        return ['', false];
    });

    if (!is_string($localSubId) || $localSubId === '') {
        return ['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Corresponding Stripe subscription not found.'];
    }

    $customerEmail = trim((string) ($invoice['customer_email'] ?? ''));
    $customerName = trim((string) ($invoice['customer_name'] ?? ''));

    return grid402_stripe_apply_subscription_paid_cycle(
        $localSubId,
        $invoiceId,
        $amountPaid,
        $customerEmail !== '' ? $customerEmail : null,
        $customerName !== '' ? $customerName : null,
        '',
        $currency
    );
}

/**
 * Trata evento customer.subscription.deleted, marcando assinatura como canceled sem remover creditos ja pagos.
 *
 * @return array<string, mixed>
 */
function grid402_stripe_process_subscription_deleted(array $subscriptionObj): array {
    $stripeSubId = trim((string) ($subscriptionObj['id'] ?? ''));
    $metadata = is_array($subscriptionObj['metadata'] ?? null) ? $subscriptionObj['metadata'] : [];
    $refSubId = trim((string) ($metadata['subscription_id'] ?? ''));

    if ($stripeSubId === '' && $refSubId === '') {
        return ['ok' => true, 'code' => 200, 'ignored' => true];
    }

    $res = grid402_stripe_with_subscriptions(static function (array &$store) use ($stripeSubId, $refSubId): array {
        $localId = '';
        if ($stripeSubId !== '' && isset($store['stripe_sub_map'][$stripeSubId])) {
            $localId = (string) $store['stripe_sub_map'][$stripeSubId];
        } elseif ($refSubId !== '' && isset($store['subscriptions'][$refSubId])) {
            $localId = $refSubId;
        }
        if ($localId === '' || !isset($store['subscriptions'][$localId])) {
            return [['ok' => true, 'code' => 200, 'ignored' => true], false];
        }
        if (($store['subscriptions'][$localId]['status'] ?? '') !== 'canceled') {
            $store['subscriptions'][$localId]['status'] = 'canceled';
            $store['subscriptions'][$localId]['updated_at'] = time();
            return [['ok' => true, 'code' => 200, 'subscription_id' => $localId, 'status' => 'canceled'], true];
        }
        return [['ok' => true, 'code' => 200, 'subscription_id' => $localId, 'status' => 'canceled', 'idempotent' => true], false];
    });

    return is_array($res) ? $res : ['ok' => false, 'code' => 500, 'error' => 'StorageError', 'message' => 'Failed to update canceled Stripe subscription.'];
}

/**
 * Processa requisicao de webhook da Stripe com validacao HMAC-SHA256 obrigatoria.
 *
 * @return array<string, mixed>
 */
function grid402_stripe_handle_webhook(array $headers, string $rawBody): array {
    $normHeaders = [];
    foreach ($headers as $k => $v) {
        $normHeaders[strtolower((string) $k)] = (string) $v;
    }

    $secret = grid402_stripe_webhook_secret();
    if ($secret === '') {
        return [
            'ok' => false,
            'code' => 503,
            'error' => 'StripeWebhookNotConfigured',
            'message' => 'GRID402_STRIPE_WEBHOOK_SECRET is not configured.',
        ];
    }

    $sigHeader = $normHeaders['stripe-signature'] ?? '';
    if (!grid402_stripe_verify_webhook_signature($sigHeader, $rawBody, $secret)) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidStripeSignature',
            'message' => 'Invalid or expired Stripe-Signature header.',
        ];
    }

    $event = @json_decode($rawBody, true);
    if (!is_array($event) || empty($event['type'])) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidStripePayload',
            'message' => 'Invalid JSON event payload from Stripe.',
        ];
    }

    $eventType = (string) $event['type'];
    $obj = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];

    return match ($eventType) {
        'checkout.session.completed' => grid402_stripe_process_checkout_session($obj),
        'invoice.paid' => grid402_stripe_process_invoice_paid($obj),
        'customer.subscription.deleted' => grid402_stripe_process_subscription_deleted($obj),
        default => ['ok' => true, 'code' => 200, 'ignored' => true, 'event_type' => $eventType],
    };
}

/**
 * Consulta o status de uma Checkout Session Stripe e devolve o pass_token emitido quando pago.
 *
 * @return array<string, mixed>
 */
function grid402_stripe_get_session_status(string $sessionId): array {
    $cleanSessionId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($sessionId)) ?? '';
    if ($cleanSessionId === '') {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'MissingSessionId',
            'message' => 'Query parameter session_id is required.',
        ];
    }

    // 1. Verifica em stripe_orders.json
    $order = grid402_stripe_with_orders(static function (array &$store) use ($cleanSessionId): array {
        $oid = $store['session_map'][$cleanSessionId] ?? null;
        if (is_string($oid) && isset($store['orders'][$oid])) {
            return [$store['orders'][$oid], false];
        }
        foreach (($store['orders'] ?? []) as $cand) {
            if (is_array($cand) && ($cand['stripe_session_id'] ?? '') === $cleanSessionId) {
                return [$cand, false];
            }
        }
        return [null, false];
    });

    if (is_array($order)) {
        if (($order['status'] ?? '') === 'approved' && !empty($order['pass_token'])) {
            return [
                'ok' => true,
                'code' => 200,
                'session_id' => $cleanSessionId,
                'order_id' => $order['order_id'],
                'mode' => 'payment',
                'tier' => $order['tier'],
                'label' => $order['label'] ?? $order['tier'],
                'amount_cents' => (int) ($order['amount_cents'] ?? 0),
                'amount_usd' => (float) ($order['amount_usd'] ?? 0),
                'currency' => (string) ($order['currency'] ?? 'usd'),
                'credits' => (int) ($order['credits'] ?? 0),
                'ttl_days' => (int) ($order['ttl_days'] ?? 180),
                'status' => 'approved',
                'pass_token' => $order['pass_token'],
                'topup_applied' => !empty($order['topup_applied']),
                'credits_added' => !empty($order['topup_applied']) ? (int) ($order['credits_added'] ?? $order['credits']) : null,
                'credits_remaining' => isset($order['credits_remaining']) ? (int) $order['credits_remaining'] : null,
                'sandbox' => !empty($order['sandbox']),
            ];
        }

        if (($order['status'] ?? 'pending') === 'pending' && grid402_stripe_secret_key() !== '') {
            $resp = grid402_stripe_http('GET', '/v1/checkout/sessions/' . rawurlencode($cleanSessionId));
            if ($resp['http_code'] >= 200 && $resp['http_code'] < 300 && !empty($resp['data']['id'])) {
                $pStatus = strtolower((string) ($resp['data']['payment_status'] ?? ''));
                if ($pStatus === 'paid') {
                    return grid402_stripe_process_checkout_session($resp['data']);
                }
            }
        }

        return [
            'ok' => true,
            'code' => 200,
            'session_id' => $cleanSessionId,
            'order_id' => $order['order_id'],
            'mode' => 'payment',
            'tier' => $order['tier'],
            'label' => $order['label'] ?? $order['tier'],
            'amount_cents' => (int) ($order['amount_cents'] ?? 0),
            'amount_usd' => (float) ($order['amount_usd'] ?? 0),
            'currency' => (string) ($order['currency'] ?? 'usd'),
            'credits' => (int) ($order['credits'] ?? 0),
            'ttl_days' => (int) ($order['ttl_days'] ?? 180),
            'status' => (string) ($order['status'] ?? 'pending'),
            'pass_token' => null,
            'sandbox' => !empty($order['sandbox']),
        ];
    }

    // 2. Verifica em stripe_subscriptions.json
    $sub = grid402_stripe_with_subscriptions(static function (array &$store) use ($cleanSessionId): array {
        $sid = $store['session_map'][$cleanSessionId] ?? null;
        if (is_string($sid) && isset($store['subscriptions'][$sid])) {
            return [$store['subscriptions'][$sid], false];
        }
        foreach (($store['subscriptions'] ?? []) as $cand) {
            if (is_array($cand) && ($cand['stripe_session_id'] ?? '') === $cleanSessionId) {
                return [$cand, false];
            }
        }
        return [null, false];
    });

    if (is_array($sub)) {
        if ((($sub['status'] ?? '') === 'active' || (int) ($sub['cycles_paid'] ?? 0) > 0) && !empty($sub['pass_token'])) {
            $creditsRemaining = null;
            $passSt = grid402_get_session_pass_status((string) $sub['pass_token']);
            if (!empty($passSt['ok'])) {
                $creditsRemaining = (int) ($passSt['credits_remaining'] ?? 0);
            }
            return [
                'ok' => true,
                'code' => 200,
                'session_id' => $cleanSessionId,
                'subscription_id' => $sub['subscription_id'],
                'mode' => 'subscription',
                'tier' => $sub['tier'],
                'label' => $sub['label'] ?? $sub['tier'],
                'amount_cents' => (int) ($sub['amount_cents'] ?? 0),
                'amount_usd' => (float) ($sub['amount_usd'] ?? 0),
                'currency' => (string) ($sub['currency'] ?? 'usd'),
                'credits' => (int) ($sub['credits_per_cycle'] ?? 0),
                'cycles_paid' => (int) ($sub['cycles_paid'] ?? 0),
                'status' => (string) ($sub['status'] ?? 'active'),
                'pass_token' => $sub['pass_token'],
                'credits_remaining' => $creditsRemaining,
                'sandbox' => !empty($sub['sandbox']),
            ];
        }

        if (($sub['status'] ?? 'pending') === 'pending' && grid402_stripe_secret_key() !== '') {
            $resp = grid402_stripe_http('GET', '/v1/checkout/sessions/' . rawurlencode($cleanSessionId));
            if ($resp['http_code'] >= 200 && $resp['http_code'] < 300 && !empty($resp['data']['id'])) {
                $pStatus = strtolower((string) ($resp['data']['payment_status'] ?? ''));
                if ($pStatus === 'paid') {
                    return grid402_stripe_process_checkout_session($resp['data']);
                }
            }
        }

        return [
            'ok' => true,
            'code' => 200,
            'session_id' => $cleanSessionId,
            'subscription_id' => $sub['subscription_id'],
            'mode' => 'subscription',
            'tier' => $sub['tier'],
            'label' => $sub['label'] ?? $sub['tier'],
            'amount_cents' => (int) ($sub['amount_cents'] ?? 0),
            'amount_usd' => (float) ($sub['amount_usd'] ?? 0),
            'currency' => (string) ($sub['currency'] ?? 'usd'),
            'credits' => (int) ($sub['credits_per_cycle'] ?? 0),
            'cycles_paid' => (int) ($sub['cycles_paid'] ?? 0),
            'status' => (string) ($sub['status'] ?? 'pending'),
            'pass_token' => null,
            'sandbox' => !empty($sub['sandbox']),
        ];
    }

    return [
        'ok' => false,
        'code' => 404,
        'error' => 'SessionNotFound',
        'message' => 'Stripe checkout session not found.',
    ];
}

/**
 * Busca assinatura Stripe USD vinculada a um Session Pass para exibicao no /payment-dashboard (Zero-PII).
 *
 * @return array<string, mixed>|null
 */
function grid402_stripe_sub_find_by_pass_token(string $passToken): ?array {
    $clean = strtolower(trim($passToken));
    if ($clean === '' || !function_exists('grid402_pass_verify_token_format') || grid402_pass_verify_token_format($clean) === null) {
        return null;
    }

    $found = grid402_stripe_with_subscriptions(static function (array &$store) use ($clean): array {
        $match = null;
        foreach (($store['subscriptions'] ?? []) as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            if (strtolower(trim((string) ($sub['pass_token'] ?? ''))) !== $clean) {
                continue;
            }
            $match = [
                'provider' => 'stripe_usd',
                'subscription_id' => (string) ($sub['subscription_id'] ?? ''),
                'tier' => (string) ($sub['tier'] ?? ''),
                'label' => (string) ($sub['label'] ?? $sub['tier'] ?? 'Stripe USD Subscription'),
                'amount_usd' => (float) ($sub['amount_usd'] ?? 0),
                'currency' => strtoupper((string) ($sub['currency'] ?? 'usd')),
                'credits_per_cycle' => (int) ($sub['credits_per_cycle'] ?? 0),
                'status' => (string) ($sub['status'] ?? 'pending'),
                'cycles_paid' => (int) ($sub['cycles_paid'] ?? 0),
                'last_payment_at' => $sub['last_payment_at'] ?? null,
            ];
            if ($match['status'] === 'active') {
                break;
            }
        }
        return [$match, false];
    });

    return is_array($found) ? $found : null;
}
