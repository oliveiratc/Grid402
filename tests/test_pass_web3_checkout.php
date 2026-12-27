<?php
/**
 * Testes automatizados da change pass-web3-gasless-and-solana-1click:
 * - Proxy Solana (/api/v1/pass/solana-context) e validação Base58
 * - Suporte e validação de topup_token em POST /api/v1/pass
 * - Presença dos fluxos EVM Gasless, Solana 1-Click, polling ampliado e clickwrap em pass.php
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
$tmpSolRlFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'g402_sol_ctx_rl_' . getmypid() . '.json';
$tmpSolCacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'g402_sol_ctx_cache_' . getmypid() . '.json';
define('GRID402_FILE_SOLANA_CTX_RATE_LIMIT', $tmpSolRlFile);
define('GRID402_FILE_SOLANA_CTX_CACHE', $tmpSolCacheFile);
require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/multichain.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$label}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$label}\n";
        $failed++;
    }
}

echo "=== GRID402 - TESTES WEB3 GASLESS & SOLANA 1-CLICK ===\n\n";

// 1. Validação unitária do helper Solana Checkout Context
$invCtx = grid402_rpc_get_solana_checkout_context('invalid_addr');
assertTrue(
    ($invCtx['ok'] ?? true) === false && ($invCtx['code'] ?? 0) === 400 && ($invCtx['error'] ?? '') === 'InvalidSolanaAddress',
    'grid402_rpc_get_solana_checkout_context rejeita endereço Solana inválido com 400 InvalidSolanaAddress'
);

$emptyCtx = grid402_rpc_get_solana_checkout_context('');
assertTrue(
    ($emptyCtx['ok'] ?? true) === false && ($emptyCtx['code'] ?? 0) === 400 && ($emptyCtx['error'] ?? '') === 'InvalidSolanaAddress',
    'grid402_rpc_get_solana_checkout_context rejeita endereço vazio com 400 InvalidSolanaAddress'
);

// 2. Verificação estática dos fluxos em pass.php e rotas em .htaccess / index.php
$passHtml = (string) file_get_contents(__DIR__ . '/../public_html/pass.php');
assertTrue(str_contains($passHtml, 'async function tryEvmGaslessX402('), 'pass.php implementa fluxo EVM Gasless EIP-3009');
assertTrue(str_contains($passHtml, 'async function paySolanaPass1Click('), 'pass.php implementa fluxo Solana 1-Click');
assertTrue(str_contains($passHtml, '/api/v1/pass/solana-context?owner='), 'pass.php consulta /api/v1/pass/solana-context');
assertTrue(
    str_contains($passHtml, 'if (!ensurePassClickwrapAccepted(fb, () => connectAndPayWeb3Pass(btn), buildClickwrapContext(\'web3\','),
    'connectAndPayWeb3Pass valida clickwrap antes de abrir carteira'
);
assertTrue(str_contains($passHtml, "selectedPassChain === 'ethereum' ? 15 : 10"), 'pass.php usa polling ampliado (15 tentativas Ethereum / 10 L2)');

$htaccess = (string) file_get_contents(__DIR__ . '/../public_html/.htaccess');
assertTrue(str_contains($htaccess, 'api/v1/pass/solana-context'), '.htaccess expõe rota /api/v1/pass/solana-context');

$indexPhp = (string) file_get_contents(__DIR__ . '/../public_html/index.php');
assertTrue(str_contains($indexPhp, "'pass-solana-context'"), 'index.php registra pass-solana-context em $validApiEndpoints');
assertTrue(str_contains($indexPhp, '$cleanPassTopup'), 'index.php suporta topup_token em case pass');
assertTrue(str_contains($indexPhp, 'grid402_solana_checkout_rate_limit_check'), 'index.php aplica rate limit em pass-solana-context');
assertTrue(str_contains($indexPhp, "header('Retry-After: ' . \$retryAfter)"), 'index.php emite Retry-After em HTTP 429 no pass-solana-context');

assertTrue(
    str_contains($passHtml, "sha384-ujeTtvHxhu2g5lnu14Roii2ajvVKJ74KQ6eo6GGfAi0IrKZ1YkF8N68Iw5VmIJO0"),
    'pass.php fixa hash SRI SHA-384 verificado para @solana/web3.js@1.95.8'
);
assertTrue(str_contains($passHtml, "s.crossOrigin = 'anonymous'"), 'pass.php define crossOrigin anonymous ao carregar SDK Solana');
assertTrue(str_contains($passHtml, 's.remove();'), 'pass.php remove tag script com falha para permitir retry seguro');

// 2.1. Testes unitários do rate limit de janela curta e cache atômico Solana
$baseTs = 1766619600;
$r1 = grid402_solana_checkout_rate_limit_check('203.0.113.10', 3, 60, $baseTs);
$r2 = grid402_solana_checkout_rate_limit_check('203.0.113.10', 3, 60, $baseTs + 1);
$r3 = grid402_solana_checkout_rate_limit_check('203.0.113.10', 3, 60, $baseTs + 2);
$r4 = grid402_solana_checkout_rate_limit_check('203.0.113.10', 3, 60, $baseTs + 3);
assertTrue(
    $r1['allowed'] && $r2['allowed'] && $r3['allowed'] && !$r4['allowed'] && $r4['retry_after'] >= 1,
    'grid402_solana_checkout_rate_limit_check permite até o limite e bloqueia excedente com retry_after'
);
$rOtherIp = grid402_solana_checkout_rate_limit_check('203.0.113.11', 3, 60, $baseTs + 3);
assertTrue($rOtherIp['allowed'] === true && $rOtherIp['used'] === 1, 'Rate limit isola IPs distintos corretamente');
$rAfterWin = grid402_solana_checkout_rate_limit_check('203.0.113.10', 3, 60, $baseTs + 61);
assertTrue($rAfterWin['allowed'] === true && $rAfterWin['used'] === 1, 'Rate limit reseta janela após 60 segundos');

$sampleCache = [
    'blockhash' => ['value' => 'TestBlockhash111111111111111111111111111111', 'lastValidBlockHeight' => 123, 'expires_at' => $baseTs + 15],
];
grid402_solana_checkout_cache_write($sampleCache);
$readBack = grid402_solana_checkout_cache_read();
assertTrue(
    ($readBack['blockhash']['value'] ?? '') === 'TestBlockhash111111111111111111111111111111',
    'Cache atômico de checkout Solana grava e relê blockhash corretamente'
);

// 3. Teste HTTP local via servidor embutido PHP (usando helpers_server para teardown seguro no Windows)
require_once __DIR__ . '/helpers_server.php';
$tmpWeb3Dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'g402_web3_http_' . getmypid() . '_' . bin2hex(random_bytes(3));
@mkdir($tmpWeb3Dir, 0775, true);
$server = null;
try {
    $server = grid402_start_server([
        'docroot' => __DIR__ . '/../public_html',
        'router' => __DIR__ . '/router.php',
        'probe' => '/status',
        'env' => [
            'GRID402_STORAGE_DIR' => $tmpWeb3Dir,
            'GRID402_FILE_SOLANA_CTX_RATE_LIMIT' => $tmpSolRlFile,
            'GRID402_FILE_SOLANA_CTX_CACHE' => $tmpSolCacheFile,
            'GRID402_DISABLE_TELEGRAM' => '1',
        ],
    ]);
    assertTrue(true, 'Servidor HTTP local PHP iniciado para testes de rota');

    $ch = curl_init($server['base_url'] . '/api/v1/pass/solana-context?owner=bad');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = @json_decode($body, true);
    assertTrue($status === 400 && ($json['error'] ?? '') === 'InvalidSolanaAddress', 'GET /api/v1/pass/solana-context?owner=bad retorna HTTP 400 InvalidSolanaAddress');

    $ch2 = curl_init($server['base_url'] . '/api/v1/pass');
    curl_setopt_array($ch2, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['topup_token' => 'token_invalido']),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Payment: demo'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
    ]);
    $body2 = (string) curl_exec($ch2);
    $status2 = (int) curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    curl_close($ch2);
    assertTrue(in_array($status2, [400, 403], true), 'POST /api/v1/pass rejeita topup_token/sandbox inválido antes de emitir passe (HTTP ' . $status2 . ')');
} finally {
    if ($server !== null) {
        grid402_stop_server($server);
    }
    foreach (glob($tmpWeb3Dir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpWeb3Dir);
}

@unlink($tmpSolRlFile);
@unlink($tmpSolCacheFile);

echo "\nRESULTADO: {$passed} aprovados, {$failed} falhas\n";
exit($failed > 0 ? 1 : 0);
