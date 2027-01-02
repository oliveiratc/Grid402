<?php
/**
 * Grid402 - Motor de Bônus de 50% na 1ª Recarga + Cupons Rastreáveis de Criadores (Zero-DB & Zero-PII)
 *
 * Regras invariantes:
 * - Elegível apenas na 1ª compra avulsa paga via Mercado Pago (micro, starter, pro, fleet)
 *   ou Stripe (starter_usd).
 * - Exclui explicitamente finance_pack, recargas subsequentes (topup_token != '') e assinaturas mensais.
 * - Armazena apenas HMAC-SHA256 irreversível de e-mail normalizado e IP confiável (zero PII em texto claro).
 * - Reserva atômica (TTL 24h) + efetivação idempotente por order_id sob flock(LOCK_EX) exclusivo.
 * - Desligado por padrão via GRID402_FIRST_TOPUP_BONUS_ENABLED=false até ativação explícita no .env.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';

if (!defined('GRID402_FIRST_TOPUP_RESERVATION_TTL')) {
    define('GRID402_FIRST_TOPUP_RESERVATION_TTL', 86400); // 24h
}

function grid402_first_topup_file(): string {
    $env = trim((string) grid402_env('GRID402_FILE_FIRST_TOPUP_PROMO', ''));
    if ($env !== '') {
        return $env;
    }
    $dir = defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : (dirname(__DIR__) . '/private_data');
    return rtrim((string) $dir, '/\\') . '/first_topup_promo.json';
}

function grid402_first_topup_is_enabled(): bool {
    if (array_key_exists('grid402_first_topup_enabled_override', $GLOBALS)) {
        return (bool) $GLOBALS['grid402_first_topup_enabled_override'];
    }
    $raw = strtolower(trim((string) grid402_env('GRID402_FIRST_TOPUP_BONUS_ENABLED', 'false')));
    return in_array($raw, ['1', 'true', 'yes', 'on'], true);
}

function grid402_first_topup_hmac_secret(): string {
    $key = trim((string) grid402_env('GRID402_PROMO_HMAC_SECRET', ''));
    if ($key !== '') {
        return $key;
    }
    $ipSalt = function_exists('grid402_ip_hash_secret') ? grid402_ip_hash_secret('grid402_first_topup') : 'grid402_first_topup';
    return hash_hmac('sha256', 'first-topup-v1', $ipSalt);
}

function grid402_first_topup_email_hmac(string $email): string {
    $norm = strtolower(trim($email));
    if ($norm === '' || filter_var($norm, FILTER_VALIDATE_EMAIL) === false) {
        return '';
    }
    return hash_hmac('sha256', 'email:' . $norm, grid402_first_topup_hmac_secret());
}

function grid402_first_topup_ip_hmac(?string $ip = null): string {
    $resolved = $ip !== null && trim($ip) !== ''
        ? trim($ip)
        : (function_exists('grid402_get_trusted_client_ip') ? grid402_get_trusted_client_ip() : (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    return hash_hmac('sha256', 'ip:' . strtolower($resolved), grid402_first_topup_hmac_secret());
}

/**
 * Mapa de pacotes elegíveis ao bônus de 50% na 1ª compra avulsa (base -> +50% exato).
 *
 * @return array<string, int>
 */
function grid402_first_topup_eligible_tiers(): array {
    return [
        'micro' => 50,
        'starter' => 400,
        'pro' => 1200,
        'fleet' => 6000,
        'starter_usd' => 1000,
    ];
}

function grid402_first_topup_normalize_coupon(string $rawCode): string {
    $code = strtoupper(trim($rawCode));
    if ($code === '' || strlen($code) > 40 || preg_match('/^[A-Z0-9_-]+$/', $code) !== 1) {
        return '';
    }
    return $code;
}

/**
 * Carrega catálogo de cupons rastreáveis a partir de GRID402_FIRST_TOPUP_COUPONS_JSON (ou override de teste).
 *
 * @return array<string, array{code:string,partner:string,max_claims:int,bonus_pct:int,enabled:bool,ends_at:?string}>
 */
function grid402_first_topup_coupons(): array {
    if (is_array($GLOBALS['grid402_first_topup_coupons_override'] ?? null)) {
        $rawMap = $GLOBALS['grid402_first_topup_coupons_override'];
    } else {
        $json = trim((string) grid402_env('GRID402_FIRST_TOPUP_COUPONS_JSON', ''));
        $decoded = $json !== '' ? @json_decode($json, true) : null;
        $rawMap = is_array($decoded) ? $decoded : [];
    }

    $defaultMax = max(1, (int) grid402_env('GRID402_FIRST_TOPUP_DEFAULT_MAX_CLAIMS', '200'));
    $out = [];

    foreach ($rawMap as $k => $cfg) {
        if (!is_array($cfg)) {
            continue;
        }
        $code = grid402_first_topup_normalize_coupon((string) $k);
        if ($code === '') {
            continue;
        }
        $out[$code] = [
            'code' => $code,
            'partner' => substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($cfg['partner'] ?? 'creator')) ?? 'creator', 0, 40) ?: 'creator',
            'max_claims' => max(1, (int) ($cfg['max_claims'] ?? $defaultMax)),
            'bonus_pct' => 50,
            'enabled' => !array_key_exists('enabled', $cfg) || (bool) $cfg['enabled'],
            'ends_at' => !empty($cfg['ends_at']) ? (string) $cfg['ends_at'] : null,
        ];
    }

    return $out;
}

/**
 * Executa operação atômica sobre first_topup_promo.json com flock(LOCK_EX) exclusivo.
 */
function grid402_first_topup_with_store(callable $cb): mixed {
    $file = grid402_first_topup_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
        @chmod($dir, 0700);
    }
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return null;
    }

    $result = null;
    if (flock($fp, LOCK_EX)) {
        $read = grid402_read_locked_json_strict($fp, [
            'schema_version' => 1,
            'reservations' => [],
            'redeemed' => [],
            'used_emails' => [],
            'used_ips' => [],
            'coupon_stats' => [],
        ]);
        if (empty($read['ok'])) {
            flock($fp, LOCK_UN);
            fclose($fp);
            return ['_storage_error' => true];
        }
        $store = $read['data'];
        $store['reservations'] = is_array($store['reservations'] ?? null) ? $store['reservations'] : [];
        $store['redeemed'] = is_array($store['redeemed'] ?? null) ? $store['redeemed'] : [];
        $store['used_emails'] = is_array($store['used_emails'] ?? null) ? $store['used_emails'] : [];
        $store['used_ips'] = is_array($store['used_ips'] ?? null) ? $store['used_ips'] : [];
        $store['coupon_stats'] = is_array($store['coupon_stats'] ?? null) ? $store['coupon_stats'] : [];

        [$result, $dirty] = $cb($store);
        if ($dirty) {
            grid402_write_locked_json($fp, $store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
    return $result;
}

/**
 * Expurga reservas pendentes expiradas (>24h).
 */
function grid402_first_topup_purge_expired(array &$store, int $now): bool {
    $dirty = false;
    foreach ($store['reservations'] as $orderId => $res) {
        if (!is_array($res)) {
            unset($store['reservations'][$orderId]);
            $dirty = true;
            continue;
        }
        $exp = (int) ($res['expires_at'] ?? 0);
        if ($exp > 0 && $exp < $now) {
            $emailHmac = (string) ($res['email_hmac'] ?? '');
            $ipHmac = (string) ($res['ip_hmac'] ?? '');
            if ($emailHmac !== '' && ($store['used_emails'][$emailHmac] ?? '') === ('res:' . $orderId)) {
                unset($store['used_emails'][$emailHmac]);
            }
            if ($ipHmac !== '' && ($store['used_ips'][$ipHmac] ?? '') === ('res:' . $orderId)) {
                unset($store['used_ips'][$ipHmac]);
            }
            unset($store['reservations'][$orderId]);
            $dirty = true;
        }
    }
    return $dirty;
}

/**
 * Calcula prévia pública de elegibilidade e bônus de 50% (sem alterar estado e sem PII).
 *
 * @return array<string,mixed>
 */
function grid402_first_topup_preview(string $tier, string $rawCoupon = '', string $topupToken = ''): array {
    $tierKey = strtolower(trim($tier));
    $eligible = grid402_first_topup_eligible_tiers();
    $couponCode = grid402_first_topup_normalize_coupon($rawCoupon);

    if (trim($topupToken) !== '') {
        return [
            'ok' => true,
            'eligible' => false,
            'reason' => 'topup_not_eligible',
            'message' => 'O bônus de 50% é válido apenas na primeira compra avulsa (não se aplica a recargas subsequentes).',
            'bonus_credits' => 0,
        ];
    }

    if (!isset($eligible[$tierKey])) {
        return [
            'ok' => true,
            'eligible' => false,
            'reason' => 'tier_not_eligible',
            'message' => 'Pacote inelegível ao bônus de 50% (exclui finance_pack e assinaturas mensais).',
            'bonus_credits' => 0,
        ];
    }

    $baseCredits = $eligible[$tierKey];
    if (!grid402_first_topup_is_enabled()) {
        return [
            'ok' => true,
            'eligible' => false,
            'reason' => 'promo_disabled',
            'message' => 'Campanha promocional de 1ª recarga não está ativa no momento.',
            'base_credits' => $baseCredits,
            'bonus_credits' => 0,
            'total_credits' => $baseCredits,
        ];
    }

    $coupons = grid402_first_topup_coupons();
    if ($couponCode === '' || !isset($coupons[$couponCode])) {
        return [
            'ok' => true,
            'eligible' => false,
            'reason' => 'coupon_invalid',
            'message' => 'Informe um cupom promocional válido para receber +50% na 1ª recarga.',
            'base_credits' => $baseCredits,
            'bonus_credits' => 0,
            'total_credits' => $baseCredits,
        ];
    }

    $cfg = $coupons[$couponCode];
    if (empty($cfg['enabled']) || (!empty($cfg['ends_at']) && strtotime((string) $cfg['ends_at']) < time())) {
        return [
            'ok' => true,
            'eligible' => false,
            'reason' => 'coupon_inactive',
            'message' => 'Este cupom está desativado ou expirado.',
            'base_credits' => $baseCredits,
            'bonus_credits' => 0,
            'total_credits' => $baseCredits,
        ];
    }

    $bonusCredits = (int) floor($baseCredits * 0.5);
    $totalCredits = $baseCredits + $bonusCredits;

    $remaining = $cfg['max_claims'];
    $file = grid402_first_topup_file();
    if (is_file($file)) {
        $data = @json_decode((string) @file_get_contents($file), true);
        if (is_array($data)) {
            $now = time();
            $used = 0;
            foreach (($data['reservations'] ?? []) as $r) {
                if (is_array($r) && ($r['coupon_code'] ?? '') === $couponCode && (int) ($r['expires_at'] ?? 0) >= $now) {
                    $used++;
                }
            }
            foreach (($data['redeemed'] ?? []) as $r) {
                if (is_array($r) && ($r['coupon_code'] ?? '') === $couponCode) {
                    $used++;
                }
            }
            $remaining = max(0, $cfg['max_claims'] - $used);
        }
    }

    if ($remaining <= 0) {
        return [
            'ok' => true,
            'eligible' => false,
            'reason' => 'coupon_exhausted',
            'message' => 'Limite global deste cupom foi atingido.',
            'base_credits' => $baseCredits,
            'bonus_credits' => 0,
            'total_credits' => $baseCredits,
            'remaining_claims' => 0,
        ];
    }

    return [
        'ok' => true,
        'eligible' => true,
        'coupon_code' => $couponCode,
        'partner' => $cfg['partner'],
        'tier' => $tierKey,
        'bonus_pct' => 50,
        'base_credits' => $baseCredits,
        'bonus_credits' => $bonusCredits,
        'total_credits' => $totalCredits,
        'remaining_claims' => $remaining,
    ];
}

/**
 * Reserva atomicamente um bônus de 50% na criação do pedido (Pix/Checkout Pro/Stripe).
 * Retorna ['applied' => bool, 'reason' => string, 'coupon_code' => string, 'bonus_credits' => int, 'total_credits' => int].
 */
function grid402_first_topup_reserve(
    string $orderId,
    string $tier,
    string $rawCoupon,
    string $email = '',
    string $topupToken = '',
    ?string $clientIp = null
): array {
    $tierKey = strtolower(trim($tier));
    $eligible = grid402_first_topup_eligible_tiers();
    $baseCredits = $eligible[$tierKey] ?? 0;
    $couponCode = grid402_first_topup_normalize_coupon($rawCoupon);

    if ($couponCode === '') {
        return ['applied' => false, 'reason' => 'no_coupon', 'coupon_code' => '', 'bonus_credits' => 0, 'total_credits' => $baseCredits];
    }
    if (trim($topupToken) !== '') {
        return ['applied' => false, 'reason' => 'topup_not_eligible', 'coupon_code' => $couponCode, 'bonus_credits' => 0, 'total_credits' => $baseCredits];
    }
    if (!isset($eligible[$tierKey])) {
        return ['applied' => false, 'reason' => 'tier_not_eligible', 'coupon_code' => $couponCode, 'bonus_credits' => 0, 'total_credits' => $baseCredits];
    }
    if (!grid402_first_topup_is_enabled()) {
        return ['applied' => false, 'reason' => 'promo_disabled', 'coupon_code' => $couponCode, 'bonus_credits' => 0, 'total_credits' => $baseCredits];
    }

    $coupons = grid402_first_topup_coupons();
    if (!isset($coupons[$couponCode])) {
        return ['applied' => false, 'reason' => 'coupon_invalid', 'coupon_code' => $couponCode, 'bonus_credits' => 0, 'total_credits' => $baseCredits];
    }
    $cfg = $coupons[$couponCode];
    if (empty($cfg['enabled']) || (!empty($cfg['ends_at']) && strtotime((string) $cfg['ends_at']) < time())) {
        return ['applied' => false, 'reason' => 'coupon_inactive', 'coupon_code' => $couponCode, 'bonus_credits' => 0, 'total_credits' => $baseCredits];
    }

    $bonusCredits = (int) floor($baseCredits * 0.5);
    $totalCredits = $baseCredits + $bonusCredits;
    $emailHmac = grid402_first_topup_email_hmac($email);
    $ipHmac = grid402_first_topup_ip_hmac($clientIp);
    $now = time();
    $ttl = defined('GRID402_FIRST_TOPUP_RESERVATION_TTL') ? (int) GRID402_FIRST_TOPUP_RESERVATION_TTL : 86400;

    $out = grid402_first_topup_with_store(static function (array &$store) use (
        $orderId, $tierKey, $couponCode, $cfg, $baseCredits, $bonusCredits, $totalCredits, $emailHmac, $ipHmac, $now, $ttl
    ): array {
        $dirty = grid402_first_topup_purge_expired($store, $now);

        if (isset($store['redeemed'][$orderId])) {
            return [['applied' => true, 'reason' => 'already_redeemed', 'coupon_code' => $couponCode, 'bonus_credits' => (int) ($store['redeemed'][$orderId]['bonus_credits'] ?? $bonusCredits), 'total_credits' => $totalCredits], $dirty];
        }
        if (isset($store['reservations'][$orderId])) {
            return [['applied' => true, 'reason' => 'already_reserved', 'coupon_code' => $couponCode, 'bonus_credits' => (int) ($store['reservations'][$orderId]['bonus_credits'] ?? $bonusCredits), 'total_credits' => $totalCredits], $dirty];
        }

        // Anti-abuso Zero-PII: bloqueia se email_hmac OU ip_hmac já usou / reservou o bônus
        if ($emailHmac !== '' && isset($store['used_emails'][$emailHmac])) {
            return [['applied' => false, 'reason' => 'first_topup_already_used', 'coupon_code' => $couponCode, 'bonus_credits' => 0, 'total_credits' => $baseCredits], $dirty];
        }
        if ($ipHmac !== '' && isset($store['used_ips'][$ipHmac])) {
            return [['applied' => false, 'reason' => 'first_topup_already_used', 'coupon_code' => $couponCode, 'bonus_credits' => 0, 'total_credits' => $baseCredits], $dirty];
        }

        // Teto global da campanha/cupom
        $activeCount = 0;
        foreach ($store['reservations'] as $r) {
            if (is_array($r) && ($r['coupon_code'] ?? '') === $couponCode) {
                $activeCount++;
            }
        }
        foreach ($store['redeemed'] as $r) {
            if (is_array($r) && ($r['coupon_code'] ?? '') === $couponCode) {
                $activeCount++;
            }
        }
        if ($activeCount >= $cfg['max_claims']) {
            return [['applied' => false, 'reason' => 'coupon_exhausted', 'coupon_code' => $couponCode, 'bonus_credits' => 0, 'total_credits' => $baseCredits], $dirty];
        }

        $store['reservations'][$orderId] = [
            'order_id' => $orderId,
            'tier' => $tierKey,
            'coupon_code' => $couponCode,
            'partner' => $cfg['partner'],
            'base_credits' => $baseCredits,
            'bonus_credits' => $bonusCredits,
            'total_credits' => $totalCredits,
            'email_hmac' => $emailHmac,
            'ip_hmac' => $ipHmac,
            'created_at' => $now,
            'expires_at' => $now + $ttl,
        ];
        if ($emailHmac !== '') {
            $store['used_emails'][$emailHmac] = 'res:' . $orderId;
        }
        if ($ipHmac !== '') {
            $store['used_ips'][$ipHmac] = 'res:' . $orderId;
        }
        $stats = $store['coupon_stats'][$couponCode] ?? ['partner' => $cfg['partner'], 'reserved' => 0, 'redeemed' => 0, 'bonus_credits_granted' => 0];
        $stats['reserved'] = (int) ($stats['reserved'] ?? 0) + 1;
        $store['coupon_stats'][$couponCode] = $stats;

        return [[
            'applied' => true,
            'reason' => 'reserved',
            'coupon_code' => $couponCode,
            'partner' => $cfg['partner'],
            'bonus_credits' => $bonusCredits,
            'total_credits' => $totalCredits,
        ], true];
    });

    if (!is_array($out) || !empty($out['_storage_error'])) {
        return ['applied' => false, 'reason' => 'storage_unavailable', 'coupon_code' => $couponCode, 'bonus_credits' => 0, 'total_credits' => $baseCredits];
    }
    return $out;
}

/**
 * Efetiva reserva após pagamento confirmado (idempotente por order_id).
 */
function grid402_first_topup_redeem(string $orderId): array {
    $now = time();
    $out = grid402_first_topup_with_store(static function (array &$store) use ($orderId, $now): array {
        $dirty = grid402_first_topup_purge_expired($store, $now);

        if (isset($store['redeemed'][$orderId])) {
            return [['ok' => true, 'idempotent' => true, 'record' => $store['redeemed'][$orderId]], $dirty];
        }
        if (!isset($store['reservations'][$orderId]) || !is_array($store['reservations'][$orderId])) {
            return [['ok' => false, 'reason' => 'reservation_not_found'], $dirty];
        }

        $res = $store['reservations'][$orderId];
        unset($store['reservations'][$orderId]);
        $res['redeemed_at'] = $now;
        $store['redeemed'][$orderId] = $res;

        $emailHmac = (string) ($res['email_hmac'] ?? '');
        $ipHmac = (string) ($res['ip_hmac'] ?? '');
        if ($emailHmac !== '') {
            $store['used_emails'][$emailHmac] = 'red:' . $orderId;
        }
        if ($ipHmac !== '') {
            $store['used_ips'][$ipHmac] = 'red:' . $orderId;
        }

        $couponCode = (string) ($res['coupon_code'] ?? '');
        if ($couponCode !== '') {
            $stats = $store['coupon_stats'][$couponCode] ?? ['partner' => (string) ($res['partner'] ?? 'creator'), 'reserved' => 0, 'redeemed' => 0, 'bonus_credits_granted' => 0];
            $stats['redeemed'] = (int) ($stats['redeemed'] ?? 0) + 1;
            $stats['bonus_credits_granted'] = (int) ($stats['bonus_credits_granted'] ?? 0) + (int) ($res['bonus_credits'] ?? 0);
            $store['coupon_stats'][$couponCode] = $stats;
        }

        return [['ok' => true, 'idempotent' => false, 'record' => $res], true];
    });

    return is_array($out) ? $out : ['ok' => false, 'reason' => 'storage_unavailable'];
}

/**
 * Libera imediatamente uma reserva pendente caso a criação do pagamento no gateway falhe.
 */
function grid402_first_topup_release(string $orderId): void {
    grid402_first_topup_with_store(static function (array &$store) use ($orderId): array {
        if (!isset($store['reservations'][$orderId]) || !is_array($store['reservations'][$orderId])) {
            return [false, false];
        }
        $res = $store['reservations'][$orderId];
        $emailHmac = (string) ($res['email_hmac'] ?? '');
        $ipHmac = (string) ($res['ip_hmac'] ?? '');
        if ($emailHmac !== '' && ($store['used_emails'][$emailHmac] ?? '') === ('res:' . $orderId)) {
            unset($store['used_emails'][$emailHmac]);
        }
        if ($ipHmac !== '' && ($store['used_ips'][$ipHmac] ?? '') === ('res:' . $orderId)) {
            unset($store['used_ips'][$ipHmac]);
        }
        unset($store['reservations'][$orderId]);
        return [true, true];
    });
}
