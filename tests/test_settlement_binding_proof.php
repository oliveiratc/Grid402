<?php
/**
 * Testes do Binding Criptografico de Liquidacao (_billing.settlement_tx + _oracle_proof + /api/v1/verify)
 *
 * Verifica:
 * 1. Extracao e normalizacao multi-chain (Arbitrum, Base, Polygon, Optimism, Ethereum, Solana Base58).
 * 2. Rejeicao estrita de sandbox, Session Pass, RapidAPI, verify_only e payloads base64 brutos.
 * 3. Assinatura ECDSA com settlement_tx / settlement_network / settlement_caip2 e validacao no POST /api/v1/verify.
 * 4. Deteccao de adulteracao em swap de tx_hash ou troca de rede (DataHashMismatch).
 * 5. Retrocompatibilidade sem settlement_tx (sandbox / Session Pass) e endpoint real /api/v1/workdays em modo demo.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_server.php';

echo "=== Testes de Settlement Binding Proof (x402 + _oracle_proof) ===\n\n";

$defaultPrivSingleLine = "-----BEGIN PRIVATE KEY-----\\nMIGEAgEAMBAGByqGSM49AgEGBSuBBAAKBG0wawIBAQQgbx7yBcDIEAJOTpIxrSji\\nFuMG+zevhna+MX1NMJ1+yZ+hRANCAARmHsUjjU6W0zb8/uaJbQv8PQ4ToXMRBGTZ\\ngmgw8Rc7+YqJnqhKLmX0wIi9L9bsigil7fPURX2thUSwAM6AceQn\\n-----END PRIVATE KEY-----";
$defaultPubSingleLine = "-----BEGIN PUBLIC KEY-----\\nMFYwEAYHKoZIzj0CAQYFK4EEAAoDQgAEZh7FI41OltM2/P7miW0L/D0OE6FzEQRk\\n2YJoMPEXO/mKiZ6oSi5l9MCIvS/W7IoIpe3z1EV9rYVEsADOgHHkJw==\\n-----END PUBLIC KEY-----";
$defaultWallet = '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90';

putenv("GRID402_ORACLE_PRIVATE_KEY={$defaultPrivSingleLine}");
putenv("GRID402_ORACLE_PUBLIC_KEY={$defaultPubSingleLine}");
putenv("GRID402_ORACLE_WALLET={$defaultWallet}");

define('GRID402_EXEC', true);
define('GRID402_TESTING', true);
require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/oracle_signer.php';

try {
    $server = grid402_start_server([
        'docroot' => __DIR__ . '/../public_html',
        'probe' => '/health',
        'env' => [
            'GRID402_ORACLE_PRIVATE_KEY' => $defaultPrivSingleLine,
            'GRID402_ORACLE_PUBLIC_KEY' => $defaultPubSingleLine,
            'GRID402_ORACLE_WALLET' => $defaultWallet,
        ],
    ]);
} catch (Throwable $e) {
    echo "FALHA: Nao foi possivel iniciar o servidor embutido do PHP: " . $e->getMessage() . "\n";
    exit(1);
}

$baseUrl = $server['base_url'];
$passed = 0;
$failed = 0;

function sb_assert(string $name, bool $cond, string $details = ''): void {
    global $passed, $failed;
    if ($cond) {
        echo "[PASS] {$name}\n";
        $passed++;
    } else {
        echo "[FAIL] {$name}" . ($details !== '' ? " - {$details}" : '') . "\n";
        $failed++;
    }
}

function sb_http(string $url, string $method = 'GET', ?string $body = null, array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        'code' => $code,
        'body' => (string) $raw,
        'json' => json_decode((string) $raw, true),
    ];
}

try {
    // 1. Testes unitarios de grid402_extract_settlement_binding()
    $arbTxUpper = '0x' . strtoupper(str_repeat('a1b2c3d4', 8));
    $arbBinding = grid402_extract_settlement_binding([
        'valid' => true,
        'sandbox' => false,
        'source' => 'facilitator',
        'network' => 'eip155:42161',
        'settlement_tx' => $arbTxUpper,
    ]);
    sb_assert(
        'Extrai binding Arbitrum via facilitator (normaliza lowercase e CAIP-2 eip155:42161)',
        is_array($arbBinding)
        && $arbBinding['settlement_tx'] === strtolower($arbTxUpper)
        && $arbBinding['settlement_network'] === 'arbitrum'
        && $arbBinding['settlement_caip2'] === 'eip155:42161',
        json_encode($arbBinding)
    );

    $baseTx = '0x' . str_repeat('12ab34cd', 8);
    $baseBinding = grid402_extract_settlement_binding([
        'valid' => true,
        'sandbox' => false,
        'source' => 'tx_hash',
        'settlement_tx' => $baseTx,
    ]);
    sb_assert(
        'Extrai binding tx_hash direto sem network explicito assume Base (eip155:8453)',
        is_array($baseBinding)
        && $baseBinding['settlement_tx'] === $baseTx
        && $baseBinding['settlement_network'] === 'base'
        && $baseBinding['settlement_caip2'] === 'eip155:8453',
        json_encode($baseBinding)
    );

    $polyTx = '0x' . str_repeat('ff00ee11', 8);
    $polyBinding = grid402_extract_settlement_binding([
        'valid' => true,
        'sandbox' => false,
        'source' => 'multichain_polygon',
        'network' => 'polygon',
        'settlement_tx' => $polyTx,
    ]);
    sb_assert(
        'Extrai binding Polygon (eip155:137)',
        is_array($polyBinding)
        && $polyBinding['settlement_tx'] === $polyTx
        && $polyBinding['settlement_network'] === 'polygon'
        && $polyBinding['settlement_caip2'] === 'eip155:137',
        json_encode($polyBinding)
    );

    // Assinatura Solana Base58 com case misto preservado
    $solSig = '5VERv8NMvzbJMEkV8xnrLkEaWRtSz9CosKDYjCJjBRnbJLgp8uirBgmQpjKhoR4tjF3ZpRzrFmBV6UjKdiSZkQUW';
    $solBinding = grid402_extract_settlement_binding([
        'valid' => true,
        'sandbox' => false,
        'source' => 'solana_spl',
        'network' => 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp',
        'settlement_tx' => $solSig,
    ]);
    sb_assert(
        'Extrai binding Solana preservando case exato Base58 e CAIP-2',
        is_array($solBinding)
        && $solBinding['settlement_tx'] === $solSig
        && $solBinding['settlement_network'] === 'solana'
        && $solBinding['settlement_caip2'] === 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp',
        json_encode($solBinding)
    );

    $prefixedBinding = grid402_extract_settlement_binding([
        'valid' => true,
        'sandbox' => false,
        'source' => 'x402',
    ], 'arbitrum:' . $arbTxUpper);
    sb_assert(
        'Extrai binding de fallback prefixado arbitrum:0x...',
        is_array($prefixedBinding)
        && $prefixedBinding['settlement_tx'] === strtolower($arbTxUpper)
        && $prefixedBinding['settlement_network'] === 'arbitrum'
        && $prefixedBinding['settlement_caip2'] === 'eip155:42161',
        json_encode($prefixedBinding)
    );

    // Bloqueios negativos
    sb_assert('Rejeita sandbox=true', grid402_extract_settlement_binding(['sandbox' => true, 'settlement_tx' => $baseTx]) === null);
    sb_assert('Rejeita source=facilitator_verify_only', grid402_extract_settlement_binding(['source' => 'facilitator_verify_only', 'settlement_tx' => $baseTx]) === null);
    sb_assert('Rejeita source=pass', grid402_extract_settlement_binding(['source' => 'pass', 'settlement_tx' => $baseTx]) === null);
    sb_assert('Rejeita session_pass=true', grid402_extract_settlement_binding(['session_pass' => true, 'settlement_tx' => $baseTx]) === null);
    sb_assert('Rejeita source=rapidapi', grid402_extract_settlement_binding(['source' => 'rapidapi', 'settlement_tx' => $baseTx]) === null);
    sb_assert('Rejeita token de pass no fallback', grid402_extract_settlement_binding(['source' => 'x402'], 'pass_g402_abc123_deadbeef') === null);
    sb_assert('Rejeita proof demo no fallback', grid402_extract_settlement_binding(['source' => 'x402'], 'demo') === null);
    sb_assert('Rejeita payload x402 base64 no fallback', grid402_extract_settlement_binding(['source' => 'x402'], base64_encode('{"x402Version":2}')) === null);

    // 2. Assinatura ECDSA com binding e verificacao via POST /api/v1/verify
    $boundPayload = [
        'status' => 'PAID_QUERY_ACCEPTED',
        'service' => 'token-safety',
        'chain' => 'arbitrum',
        'verdict' => 'SAFE',
        'timestamp' => '2026-12-03T08:00:00Z',
        '_billing' => [
            'service' => 'token-safety',
            'price_usdc' => '0.0100',
            'payment_source' => 'facilitator',
            'credits_debited' => null,
            'credits_remaining' => null,
            'payer_last4' => 'beef',
            'digest_id' => '0123456789abcdef',
            'settlement_tx' => $arbBinding['settlement_tx'],
            'settlement_network' => $arbBinding['settlement_network'],
            'settlement_caip2' => $arbBinding['settlement_caip2'],
        ],
    ];
    grid402_sign_data($boundPayload, false);

    sb_assert(
        'Payload pago assinado inclui _oracle_proof com sandbox=false e assinatura secp256k1',
        !empty($boundPayload['_oracle_proof']['signature'])
        && ($boundPayload['_oracle_proof']['sandbox'] ?? true) === false,
        json_encode($boundPayload['_oracle_proof'] ?? [])
    );

    $verifyOk = sb_http(
        "{$baseUrl}/api/v1/verify",
        'POST',
        (string) json_encode($boundPayload),
        ['Content-Type: application/json', 'Accept: application/json']
    );
    $vOkJson = $verifyOk['json'] ?? [];
    sb_assert(
        'POST /api/v1/verify confirma AUTHENTIC_ORACLE_DATA e settlement_bound=true com tx e rede exatos',
        $verifyOk['code'] === 200
        && ($vOkJson['valid'] ?? false) === true
        && ($vOkJson['status'] ?? '') === 'AUTHENTIC_ORACLE_DATA'
        && ($vOkJson['settlement_bound'] ?? false) === true
        && ($vOkJson['settlement_tx'] ?? '') === $arbBinding['settlement_tx']
        && ($vOkJson['settlement_network'] ?? '') === 'arbitrum'
        && ($vOkJson['settlement_caip2'] ?? '') === 'eip155:42161',
        $verifyOk['body']
    );

    // 3. Ataque de tx swap
    $txSwapPayload = $boundPayload;
    $txSwapPayload['_billing']['settlement_tx'] = $polyTx;
    $verifyTxSwap = sb_http(
        "{$baseUrl}/api/v1/verify",
        'POST',
        (string) json_encode($txSwapPayload),
        ['Content-Type: application/json']
    );
    $vSwapJson = $verifyTxSwap['json'] ?? [];
    sb_assert(
        'POST /api/v1/verify detecta troca de settlement_tx (tx swap) e retorna DataHashMismatch',
        $verifyTxSwap['code'] === 200
        && ($vSwapJson['valid'] ?? true) === false
        && ($vSwapJson['error'] ?? '') === 'DataHashMismatch'
        && ($vSwapJson['status'] ?? '') === 'VERIFICATION_FAILED',
        $verifyTxSwap['body']
    );

    // 4. Ataque de troca de rede
    $netSwapPayload = $boundPayload;
    $netSwapPayload['_billing']['settlement_network'] = 'base';
    $verifyNetSwap = sb_http(
        "{$baseUrl}/api/v1/verify",
        'POST',
        (string) json_encode($netSwapPayload),
        ['Content-Type: application/json']
    );
    $vNetJson = $verifyNetSwap['json'] ?? [];
    sb_assert(
        'POST /api/v1/verify detecta troca de settlement_network e retorna DataHashMismatch',
        $verifyNetSwap['code'] === 200
        && ($vNetJson['valid'] ?? true) === false
        && ($vNetJson['error'] ?? '') === 'DataHashMismatch'
        && ($vNetJson['status'] ?? '') === 'VERIFICATION_FAILED',
        $verifyNetSwap['body']
    );

    // 5. Retrocompatibilidade sem settlement_tx
    $unboundPayload = [
        'status' => 'PAID_QUERY_ACCEPTED',
        'service' => 'workdays',
        '_billing' => [
            'service' => 'workdays',
            'price_usdc' => '0.0050',
            'payment_source' => 'pass',
            'credits_debited' => 1,
            'credits_remaining' => 99,
        ],
    ];
    grid402_sign_data($unboundPayload, false);
    $verifyUnbound = sb_http(
        "{$baseUrl}/api/v1/verify",
        'POST',
        (string) json_encode($unboundPayload),
        ['Content-Type: application/json']
    );
    $vUnboundJson = $verifyUnbound['json'] ?? [];
    sb_assert(
        'POST /api/v1/verify mantem retrocompatibilidade sem settlement_tx (settlement_bound=false)',
        $verifyUnbound['code'] === 200
        && ($vUnboundJson['valid'] ?? false) === true
        && ($vUnboundJson['status'] ?? '') === 'AUTHENTIC_ORACLE_DATA'
        && ($vUnboundJson['settlement_bound'] ?? true) === false
        && !array_key_exists('settlement_tx', $vUnboundJson),
        $verifyUnbound['body']
    );

    // 6. Integracao HTTP real em /api/v1/workdays (modo demo nao pode vazar settlement_tx)
    $demoRes = sb_http(
        "{$baseUrl}/api/v1/workdays?start=2026-12-01&end=2026-12-03",
        'GET',
        null,
        ['X-Payment: demo', 'Accept: application/json']
    );
    $demoJson = $demoRes['json'] ?? [];
    sb_assert(
        'GET /api/v1/workdays em sandbox retorna _billing e _oracle_proof sem settlement_tx',
        $demoRes['code'] === 200
        && is_array($demoJson)
        && !empty($demoJson['_billing']['digest_id'])
        && !empty($demoJson['_oracle_proof']['signature'])
        && !isset($demoJson['_billing']['settlement_tx'])
        && !isset($demoJson['_billing']['settlement_network']),
        $demoRes['body']
    );

    $verifyDemo = sb_http(
        "{$baseUrl}/api/v1/verify",
        'POST',
        $demoRes['body'],
        ['Content-Type: application/json']
    );
    $vDemoJson = $verifyDemo['json'] ?? [];
    sb_assert(
        'Retorno real de /api/v1/workdays (demo) passa em POST /api/v1/verify com settlement_bound=false',
        $verifyDemo['code'] === 200
        && ($vDemoJson['valid'] ?? false) === true
        && ($vDemoJson['status'] ?? '') === 'AUTHENTIC_ORACLE_DATA'
        && ($vDemoJson['settlement_bound'] ?? true) === false,
        $verifyDemo['body']
    );
} finally {
    grid402_stop_server($server);
}

echo "\nResumo: {$passed} passaram, {$failed} falharam.\n";
exit($failed > 0 ? 1 : 0);
