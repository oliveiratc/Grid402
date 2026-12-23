<?php
/**
 * Testes da integracao Incentiv Mainnet (eip155:24101 / incentiv-eoa-tx) no /api/v1/lei
 */

declare(strict_types=1);

$testDir = sys_get_temp_dir() . '/grid402_incentiv_test_' . uniqid();
mkdir($testDir, 0777, true);
putenv("GRID402_STORAGE_DIR={$testDir}");
putenv('GRID402_X402_NETWORK=base');
putenv('GRID402_FACILITATOR_MODE=settle');
putenv('GRID402_INCENTIV_FACILITATOR_URL=https://x402.incentiv.io');
putenv('GRID402_DISABLE_TELEGRAM=1');

define('GRID402_EXEC', true);
define('GRID402_TESTING', true);

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/x402.php';
require_once __DIR__ . '/../public_html/facilitator.php';
require_once __DIR__ . '/../public_html/services/oracle_signer.php';

echo "=== Testes de Integracao Incentiv x402 (eip155:24101) no /api/v1/lei ===\n\n";

$passed = 0;
$failed = 0;

function inc_assert(string $name, bool $cond, string $details = ''): void {
    global $passed, $failed;
    if ($cond) {
        echo "[PASS] {$name}\n";
        $passed++;
    } else {
        echo "[FAIL] {$name}" . ($details !== '' ? " - {$details}" : '') . "\n";
        $failed++;
    }
}

// 1. Por padrao (sem GRID402_INCENTIV_X402_ENABLED), accepts[] de lei NAO inclui incentiv-eoa-tx (conformidade CDP Bazaar)
$leiDefaultAccepts = grid402_build_accepts(10000, 'lei');
$hasIncDefault = false;
foreach ($leiDefaultAccepts as $offer) {
    if (($offer['scheme'] ?? '') === 'incentiv-eoa-tx') {
        $hasIncDefault = true;
    }
}
inc_assert(
    'accepts[] padrao de lei NAO inclui incentiv-eoa-tx (compatibilidade CDP Bazaar)',
    !$hasIncDefault && count($leiDefaultAccepts) === 3,
    json_encode($leiDefaultAccepts)
);

// 1b. Com GRID402_INCENTIV_X402_ENABLED=true (liquidacao ativa) SEM advertise, accepts[] mantem conformidade CDP Bazaar (sem scheme customizado)
putenv('GRID402_INCENTIV_X402_ENABLED=true');
putenv('GRID402_INCENTIV_ADVERTISE_402=false');
$leiAcceptsNoAdv = grid402_build_accepts(10000, 'lei');
$hasIncNoAdv = false;
foreach ($leiAcceptsNoAdv as $offer) {
    if (($offer['scheme'] ?? '') === 'incentiv-eoa-tx') {
        $hasIncNoAdv = true;
    }
}
inc_assert(
    'Com GRID402_INCENTIV_X402_ENABLED=true e sem ADVERTISE_402, accepts[] preserva conformidade CDP Bazaar',
    !$hasIncNoAdv
);

// 1c. Com GRID402_INCENTIV_ADVERTISE_402=true (ou ?network=incentiv), accepts[] inclui incentiv-eoa-tx em rotas de dados (exceto /pass)
putenv('GRID402_INCENTIV_ADVERTISE_402=true');
$leiAccepts = grid402_build_accepts(10000, 'lei');
$leiInc = null;
foreach ($leiAccepts as $offer) {
    if (($offer['scheme'] ?? '') === 'incentiv-eoa-tx' && ($offer['network'] ?? '') === 'eip155:24101') {
        $leiInc = $offer;
    }
}
inc_assert(
    'accepts[] de lei inclui oferta incentiv-eoa-tx em eip155:24101 com extra={} quando ADVERTISE_402=true',
    is_array($leiInc)
    && ($leiInc['asset'] ?? '') === '0x16e43840d8D79896A389a3De85aB0B0210C05685'
    && ($leiInc['amount'] ?? '') === '10000'
    && strtolower((string) ($leiInc['payTo'] ?? '')) === strtolower(GRID402_WALLET_ADDRESS)
    && (int) ($leiInc['maxTimeoutSeconds'] ?? 0) === 300
    && is_object($leiInc['extra'] ?? null)
    && json_encode($leiInc['extra']) === '{}',
    json_encode($leiAccepts)
);

$otherAccepts = grid402_build_accepts(5000, 'extract');
$hasIncOther = false;
foreach ($otherAccepts as $offer) {
    if (($offer['scheme'] ?? '') === 'incentiv-eoa-tx' && ($offer['network'] ?? '') === 'eip155:24101') {
        $hasIncOther = true;
    }
}
inc_assert('accepts[] de outros servicos de dados (extract) tambem inclui incentiv-eoa-tx quando opt-in advertise ativo', $hasIncOther);

$passAccepts = grid402_build_accepts(2000000, 'pass');
$hasIncPass = false;
foreach ($passAccepts as $offer) {
    if (($offer['scheme'] ?? '') === 'incentiv-eoa-tx') {
        $hasIncPass = true;
    }
}
inc_assert('accepts[] de /api/v1/pass NAO inclui incentiv-eoa-tx (trava de seguranca)', !$hasIncPass);

putenv('GRID402_INCENTIV_ADVERTISE_402=false');
$_GET['network'] = 'incentiv';
$queryOptInAccepts = grid402_build_accepts(5000, 'forex');
$hasIncQuery = false;
foreach ($queryOptInAccepts as $offer) {
    if (($offer['scheme'] ?? '') === 'incentiv-eoa-tx') {
        $hasIncQuery = true;
    }
}
unset($_GET['network']);
inc_assert('accepts[] inclui incentiv-eoa-tx quando cliente solicita explicitamente ?network=incentiv', $hasIncQuery);

// 2. Roteamento de facilitador para eip155:24101
$cands = grid402_resolve_facilitator_candidates('eip155:24101');
inc_assert(
    'eip155:24101 roteia exclusivamente para https://x402.incentiv.io sem auth',
    count($cands) === 1
    && ($cands[0]['name'] ?? '') === 'incentiv'
    && ($cands[0]['base_url'] ?? '') === 'https://x402.incentiv.io'
    && ($cands[0]['verify_path'] ?? '') === '/verify'
    && ($cands[0]['settle_path'] ?? '') === '/settle'
    && ($cands[0]['auth_mode'] ?? '') === 'public',
    json_encode($cands)
);

// 3. Montagem de payload x402 v2 Incentiv (incentiv-eoa-tx) e mock do facilitador
$signedTxSample = '0x02f874825e2580843b9aca00843b9aca008252089416e43840d8d79896a389a3de85ab0b0210c056858080c001a0' . bin2hex(random_bytes(32)) . 'a0' . bin2hex(random_bytes(32));
$incPayload = base64_encode((string) json_encode([
    'x402Version' => 2,
    'accepted' => [
        'scheme' => 'incentiv-eoa-tx',
        'network' => 'eip155:24101',
        'asset' => '0x16e43840d8D79896A389a3De85aB0B0210C05685',
        'amount' => '10000',
        'payTo' => GRID402_WALLET_ADDRESS,
        'maxTimeoutSeconds' => 300,
        'extra' => (object) [],
    ],
    'payload' => [
        'signedTransaction' => $signedTxSample,
    ],
]));

// Bloqueio estrito em /api/v1/pass e /api/v1/pass-emitir (trava contra emissao de Session Pass via facilitador externo)
$callsOutside = 0;
$GLOBALS['grid402_facilitator_transport'] = static function () use (&$callsOutside): array {
    $callsOutside++;
    return ['status' => 200, 'body' => '{"isValid":true}', 'error' => null];
};
$resPass = grid402_verify_exact_payment($incPayload, 10000, 'https://grid402.online/api/v1/pass');
$resPassEmitir = grid402_verify_exact_payment($incPayload, 10000, 'https://grid402.online/api/v1/pass-emitir');
inc_assert(
    'Bloqueia incentiv-eoa-tx em /api/v1/pass e /api/v1/pass-emitir antes de chamar facilitador',
    empty($resPass['valid']) && ($resPass['code'] ?? 0) === 402
    && empty($resPassEmitir['valid']) && ($resPassEmitir['code'] ?? 0) === 402
    && $callsOutside === 0,
    "callsOutside={$callsOutside}"
);

// 4. Verify + Settle completos no /api/v1/lei
$seenUrls = [];
$seenBodies = [];
$settleTxHash = '0x' . bin2hex(random_bytes(32));
$GLOBALS['grid402_facilitator_transport'] = static function (string $url, array $headers, string $bodyRaw) use (&$seenUrls, &$seenBodies, $settleTxHash): array {
    $seenUrls[] = $url;
    $seenBodies[] = json_decode($bodyRaw, true);
    if (str_ends_with($url, '/verify')) {
        return ['status' => 200, 'body' => (string) json_encode(['isValid' => true, 'payer' => '0x1111111111111111111111111111111111111111']), 'error' => null];
    }
    if (str_ends_with($url, '/settle')) {
        return ['status' => 200, 'body' => (string) json_encode(['success' => true, 'transaction' => $settleTxHash, 'network' => 'eip155:24101', 'payer' => '0x1111111111111111111111111111111111111111']), 'error' => null];
    }
    return ['status' => 500, 'body' => '', 'error' => 'unexpected'];
};

$settled = grid402_validate_exact_payment($incPayload, 10000, 'https://grid402.online/api/v1/lei?lei=HWUPKR0MPOU8FGXBT394');
unset($GLOBALS['grid402_facilitator_transport']);

inc_assert(
    'Verify + Settle em /api/v1/lei com incentiv-eoa-tx conclui com valid=true, source=facilitator e eip155:24101',
    !empty($settled['valid'])
    && ($settled['code'] ?? 0) === 200
    && ($settled['source'] ?? '') === 'facilitator'
    && ($settled['facilitator'] ?? '') === 'incentiv'
    && ($settled['network'] ?? '') === 'eip155:24101'
    && ($settled['settlement_tx'] ?? '') === strtolower($settleTxHash)
    && ($settled['lock_key'] ?? '') === ('incentiv:' . strtolower($settleTxHash))
    && count($seenUrls) === 2
    && $seenUrls[0] === 'https://x402.incentiv.io/verify'
    && $seenUrls[1] === 'https://x402.incentiv.io/settle'
    && ($seenBodies[0]['paymentRequirements']['scheme'] ?? '') === 'incentiv-eoa-tx',
    json_encode($settled)
);

// 5. Anti-replay da mesma signedTransaction
$replay = grid402_validate_exact_payment($incPayload, 10000, 'https://grid402.online/api/v1/lei?lei=HWUPKR0MPOU8FGXBT394');
inc_assert(
    'Reenvio da mesma signedTransaction Incentiv bloqueado com HTTP 403 replay',
    empty($replay['valid']) && ($replay['code'] ?? 0) === 403 && ($replay['category'] ?? '') === 'replay',
    json_encode($replay)
);

// 6. Binding no oracle_signer.php
$binding = grid402_extract_settlement_binding($settled);
inc_assert(
    'oracle_signer mapeia eip155:24101 para settlement_network=incentiv e settlement_caip2=eip155:24101',
    is_array($binding)
    && ($binding['settlement_network'] ?? '') === 'incentiv'
    && ($binding['settlement_caip2'] ?? '') === 'eip155:24101'
    && ($binding['settlement_tx'] ?? '') === strtolower($settleTxHash),
    json_encode($binding)
);

// Limpeza
@array_map('unlink', glob($testDir . '/*') ?: []);
@rmdir($testDir);

echo "\nResumo Incentiv x402: {$passed} passaram, {$failed} falharam.\n";
exit($failed > 0 ? 1 : 0);
