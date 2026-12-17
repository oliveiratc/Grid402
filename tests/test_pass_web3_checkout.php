<?php
/**
 * Testes automatizados da change pass-web3-gasless-and-solana-1click:
 * - Proxy Solana (/api/v1/pass/solana-context) e validação Base58
 * - Suporte e validação de topup_token em POST /api/v1/pass
 * - Presença dos fluxos EVM Gasless, Solana 1-Click, polling ampliado e clickwrap em pass.php
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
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
assertTrue(str_contains($passHtml, 'if (!ensurePassClickwrapAccepted(fb)) return;'), 'connectAndPayWeb3Pass valida clickwrap antes de abrir carteira');
assertTrue(str_contains($passHtml, "selectedPassChain === 'ethereum' ? 15 : 10"), 'pass.php usa polling ampliado (15 tentativas Ethereum / 10 L2)');

$htaccess = (string) file_get_contents(__DIR__ . '/../public_html/.htaccess');
assertTrue(str_contains($htaccess, 'api/v1/pass/solana-context'), '.htaccess expõe rota /api/v1/pass/solana-context');

$indexPhp = (string) file_get_contents(__DIR__ . '/../public_html/index.php');
assertTrue(str_contains($indexPhp, "'pass-solana-context'"), 'index.php registra pass-solana-context em $validApiEndpoints');
assertTrue(str_contains($indexPhp, '$cleanPassTopup'), 'index.php suporta topup_token em case pass');

// 3. Teste HTTP local via servidor embutido PHP
$port = 18402;
$docRoot = realpath(__DIR__ . '/../public_html');
$cmd = sprintf('php -S 127.0.0.1:%d -t %s', $port, escapeshellarg((string) $docRoot));
$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$proc = proc_open($cmd, $descriptors, $pipes);
assertTrue(is_resource($proc), 'Servidor HTTP local PHP iniciado para testes de rota');

if (is_resource($proc)) {
    usleep(450000);

    $ch = curl_init("http://127.0.0.1:{$port}/api/v1/pass/solana-context?owner=bad");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = @json_decode($body, true);
    assertTrue($status === 400 && ($json['error'] ?? '') === 'InvalidSolanaAddress', 'GET /api/v1/pass/solana-context?owner=bad retorna HTTP 400 InvalidSolanaAddress');

    $ch2 = curl_init("http://127.0.0.1:{$port}/api/v1/pass");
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

    foreach ($pipes as $p) {
        @fclose($p);
    }
    @proc_terminate($proc);
    @proc_close($proc);
}

echo "\nRESULTADO: {$passed} aprovados, {$failed} falhas\n";
exit($failed > 0 ? 1 : 0);
