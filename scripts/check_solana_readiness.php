<?php
/**
 * Grid402 - Pre-Checagem CLI Somente Leitura de Prontidao Solana x402
 *
 * Nunca assina transacoes e nunca expoe segredos ou chaves privadas.
 * Verifica via RPC Solana e gerador local de desafio HTTP 402:
 *   a) Saldo nativo SOL (> 0 lamports) da carteira oficial (GRID402_SOLANA_WALLET / GRID402_SOLANA_WALLET_ADDRESS)
 *   b) Existencia da ATA SPL USDC (EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v)
 *   c) Presenca de solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp no desafio HTTP 402 quando GRID402_SOLANA_X402_ENABLED=true
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/facilitator.php';
require_once __DIR__ . '/../public_html/x402.php';

const GRID402_SOLANA_CAIP2_NETWORK = 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp';
const GRID402_SOLANA_DEFAULT_WALLET = 'CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C';
const GRID402_SOLANA_DEFAULT_USDC_MINT = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';

/**
 * Resolve a carteira Solana oficial priorizando argumento explicito, GRID402_SOLANA_WALLET e GRID402_SOLANA_WALLET_ADDRESS.
 */
function grid402_solana_readiness_resolve_wallet(?string $wallet = null): string {
    if ($wallet !== null && trim($wallet) !== '') {
        return trim($wallet);
    }
    if (function_exists('grid402_env')) {
        $aliasWallet = trim((string) grid402_env('GRID402_SOLANA_WALLET', ''));
        if ($aliasWallet !== '') {
            return $aliasWallet;
        }
    }
    if (defined('GRID402_SOLANA_WALLET_ADDRESS') && trim((string) GRID402_SOLANA_WALLET_ADDRESS) !== '') {
        return trim((string) GRID402_SOLANA_WALLET_ADDRESS);
    }
    return GRID402_SOLANA_DEFAULT_WALLET;
}

/**
 * Retorna lista ordenada de RPCs saudaveis da Solana Mainnet.
 *
 * @return string[]
 */
function grid402_solana_readiness_rpc_urls(?string $overrideRpc = null): array {
    $urls = [];
    if ($overrideRpc !== null && trim($overrideRpc) !== '' && str_starts_with(trim($overrideRpc), 'https://')) {
        $urls[] = trim($overrideRpc);
    }
    $envPrimary = defined('GRID402_SOLANA_RPC_URL') ? trim((string) GRID402_SOLANA_RPC_URL) : '';
    if ($envPrimary !== '' && str_starts_with($envPrimary, 'https://')) {
        $urls[] = $envPrimary;
    }
    $envFallback = function_exists('grid402_env') ? trim((string) grid402_env('GRID402_RPC_SOLANA', '')) : '';
    if ($envFallback !== '' && str_starts_with($envFallback, 'https://')) {
        $urls[] = $envFallback;
    }
    foreach ([
        'https://api.mainnet-beta.solana.com',
        'https://solana-rpc.publicnode.com',
        'https://solana.drpc.org',
        'https://rpc.ankr.com/solana',
    ] as $def) {
        $urls[] = $def;
    }
    return array_values(array_unique($urls));
}

/**
 * Executa chamada JSON-RPC somente leitura na Solana (com transport injetavel para testes offline).
 */
function grid402_solana_rpc_post(string $rpcUrl, string $method, array $params, ?callable $rpcTransport = null): array {
    $payload = (string) json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => $method,
        'params' => $params,
    ], JSON_UNESCAPED_SLASHES);

    if ($rpcTransport !== null) {
        return $rpcTransport($rpcUrl, $method, $params, $payload);
    }

    $sslVerify = defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true;
    $ch = curl_init($rpcUrl);
    $curlOpts = [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'Grid402-Solana-Readiness/1.1',
        CURLOPT_SSL_VERIFYPEER => $sslVerify,
        CURLOPT_SSL_VERIFYHOST => $sslVerify ? 2 : 0,
    ];
    if ($sslVerify && PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        $curlOpts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
    }
    curl_setopt_array($ch, $curlOpts);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($status !== 200 || !is_string($raw) || $raw === '') {
        return ['ok' => false, 'http_status' => $status, 'error' => $err !== '' ? $err : ('HTTP ' . $status), 'result' => null];
    }
    $decoded = @json_decode($raw, true);
    if (!is_array($decoded) || isset($decoded['error'])) {
        $rpcErr = is_array($decoded['error'] ?? null) ? (string) ($decoded['error']['message'] ?? 'rpc_error') : 'invalid_json';
        return ['ok' => false, 'http_status' => $status, 'error' => $rpcErr, 'result' => null];
    }
    return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => $decoded['result'] ?? null];
}

/**
 * Inspeciona localmente a emissao da rede Solana no desafio HTTP 402 (somente leitura).
 *
 * @return array{solana_x402_enabled: bool, challenge_402_checked: bool, has_solana_in_402: bool, challenge_402_networks: string[]}
 */
function grid402_solana_inspect_402_challenge(
    ?bool $solanaEnabledOverride = null,
    ?callable $challengeAcceptsProvider = null
): array {
    $solanaEnabled = $solanaEnabledOverride ?? (function_exists('grid402_is_solana_x402_enabled') ? grid402_is_solana_x402_enabled() : false);

    $accepts = [];
    if ($challengeAcceptsProvider !== null) {
        $rawAccepts = $challengeAcceptsProvider();
        if (is_array($rawAccepts)) {
            $accepts = $rawAccepts;
        }
    } elseif (function_exists('grid402_build_accepts')) {
        $accepts = grid402_build_accepts(defined('GRID402_USDC_REQUIRED_RAW') ? (int) GRID402_USDC_REQUIRED_RAW : 5000);
    }

    $networks = [];
    $hasSolanaIn402 = false;
    foreach ($accepts as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $net = (string) ($entry['network'] ?? '');
        if ($net !== '') {
            $networks[] = $net;
        }
        if ($net === GRID402_SOLANA_CAIP2_NETWORK) {
            $hasSolanaIn402 = true;
        }
    }

    return [
        'solana_x402_enabled' => $solanaEnabled,
        'challenge_402_checked' => $solanaEnabled,
        'has_solana_in_402' => $hasSolanaIn402,
        'challenge_402_networks' => array_values(array_unique($networks)),
    ];
}

/**
 * Executa a checagem de prontidao on-chain Solana (SOL + ATA SPL USDC) e do desafio HTTP 402.
 *
 * @return array<string, mixed>
 */
function grid402_check_solana_readiness(
    ?string $wallet = null,
    ?string $usdcMint = null,
    ?array $rpcUrls = null,
    ?callable $rpcTransport = null,
    ?bool $solanaEnabledOverride = null,
    ?callable $challengeAcceptsProvider = null
): array {
    $walletAddr = grid402_solana_readiness_resolve_wallet($wallet);
    $mintAddr = trim((string) ($usdcMint ?? (defined('GRID402_SOLANA_USDC_MINT') ? GRID402_SOLANA_USDC_MINT : GRID402_SOLANA_DEFAULT_USDC_MINT)));
    $rpcs = $rpcUrls ?? grid402_solana_readiness_rpc_urls();
    $challengeInfo = grid402_solana_inspect_402_challenge($solanaEnabledOverride, $challengeAcceptsProvider);

    $errors = [];
    $rpcUsed = null;
    $solLamports = null;
    $ataAccounts = [];
    $usdcUiAmount = 0.0;

    foreach ($rpcs as $rpcUrl) {
        $balResp = grid402_solana_rpc_post($rpcUrl, 'getBalance', [$walletAddr, ['commitment' => 'confirmed']], $rpcTransport);
        if (empty($balResp['ok']) || !is_array($balResp['result'] ?? null) || !array_key_exists('value', $balResp['result'])) {
            $errors[] = "{$rpcUrl} (getBalance): " . (string) ($balResp['error'] ?? 'falha');
            continue;
        }

        $ataResp = grid402_solana_rpc_post(
            $rpcUrl,
            'getTokenAccountsByOwner',
            [$walletAddr, ['mint' => $mintAddr], ['encoding' => 'jsonParsed', 'commitment' => 'confirmed']],
            $rpcTransport
        );
        if (empty($ataResp['ok']) || !is_array($ataResp['result'] ?? null) || !is_array($ataResp['result']['value'] ?? null)) {
            $errors[] = "{$rpcUrl} (getTokenAccountsByOwner): " . (string) ($ataResp['error'] ?? 'falha');
            continue;
        }

        $rpcUsed = $rpcUrl;
        $solLamports = (int) ($balResp['result']['value'] ?? 0);
        foreach ($ataResp['result']['value'] as $acct) {
            $pubkey = (string) ($acct['pubkey'] ?? '');
            $tokenAmt = $acct['account']['data']['parsed']['info']['tokenAmount'] ?? [];
            $uiAmt = (float) ($tokenAmt['uiAmount'] ?? 0.0);
            $rawAmt = (string) ($tokenAmt['amount'] ?? '0');
            $usdcUiAmount += $uiAmt;
            $ataAccounts[] = [
                'pubkey' => $pubkey,
                'amount_raw' => $rawAmt,
                'ui_amount' => $uiAmt,
            ];
        }
        break;
    }

    if ($rpcUsed === null) {
        $missing = ['rpc_connectivity'];
        if ($challengeInfo['solana_x402_enabled'] && !$challengeInfo['has_solana_in_402']) {
            $missing[] = 'challenge_402_solana';
        }
        return [
            'ready' => false,
            'wallet' => $walletAddr,
            'usdc_mint' => $mintAddr,
            'solana_network_caip2' => GRID402_SOLANA_CAIP2_NETWORK,
            'has_sol' => false,
            'sol_lamports' => 0,
            'sol_balance' => 0.0,
            'has_usdc_ata' => false,
            'ata_accounts' => [],
            'usdc_balance' => 0.0,
            'solana_x402_enabled' => $challengeInfo['solana_x402_enabled'],
            'challenge_402_checked' => $challengeInfo['challenge_402_checked'],
            'has_solana_in_402' => $challengeInfo['has_solana_in_402'],
            'challenge_402_networks' => $challengeInfo['challenge_402_networks'],
            'rpc_used' => null,
            'rpc_errors' => $errors,
            'missing' => $missing,
            'next_step' => 'Configure GRID402_SOLANA_RPC_URL com um RPC Solana Mainnet saudavel e tente novamente.',
        ];
    }

    $hasSol = $solLamports > 0;
    $hasAta = count($ataAccounts) > 0;
    $missing = [];
    if (!$hasSol) {
        $missing[] = 'sol_balance';
    }
    if (!$hasAta) {
        $missing[] = 'usdc_ata';
    }
    if ($challengeInfo['solana_x402_enabled'] && !$challengeInfo['has_solana_in_402']) {
        $missing[] = 'challenge_402_solana';
    }

    $ready = empty($missing);

    if ($ready) {
        $nextStep = $challengeInfo['solana_x402_enabled']
            ? 'Prontidao Solana x402 confirmada (SOL > 0, ATA SPL USDC ativa e desafio HTTP 402 anunciando ' . GRID402_SOLANA_CAIP2_NETWORK . ').'
            : 'Carteira pronta on-chain. Defina GRID402_SOLANA_X402_ENABLED=true no .env de producao e execute novamente para validar o desafio HTTP 402.';
    } else {
        $actions = [];
        if (!$hasSol) {
            $actions[] = 'envie pequena fracao de SOL (ex.: 0.005 SOL) para ' . $walletAddr;
        }
        if (!$hasAta) {
            $actions[] = 'crie/inicialize a ATA SPL USDC (' . $mintAddr . ') para ' . $walletAddr;
        }
        if ($challengeInfo['solana_x402_enabled'] && !$challengeInfo['has_solana_in_402']) {
            $actions[] = 'corrija a configuracao x402 para incluir ' . GRID402_SOLANA_CAIP2_NETWORK . ' no desafio HTTP 402 (verifique GRID402_X402_NETWORK=base)';
        }
        $nextStep = 'Pendencia(s) detectada(s): ' . implode('; ', $actions) . '.';
    }

    return [
        'ready' => $ready,
        'wallet' => $walletAddr,
        'usdc_mint' => $mintAddr,
        'solana_network_caip2' => GRID402_SOLANA_CAIP2_NETWORK,
        'has_sol' => $hasSol,
        'sol_lamports' => $solLamports,
        'sol_balance' => round($solLamports / 1e9, 9),
        'has_usdc_ata' => $hasAta,
        'ata_accounts' => $ataAccounts,
        'usdc_balance' => round($usdcUiAmount, 6),
        'solana_x402_enabled' => $challengeInfo['solana_x402_enabled'],
        'challenge_402_checked' => $challengeInfo['challenge_402_checked'],
        'has_solana_in_402' => $challengeInfo['has_solana_in_402'],
        'challenge_402_networks' => $challengeInfo['challenge_402_networks'],
        'rpc_used' => $rpcUsed,
        'rpc_errors' => $errors,
        'missing' => $missing,
        'next_step' => $nextStep,
    ];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $args = $_SERVER['argv'] ?? [];
    $asJson = in_array('--json', $args, true);
    $walletArg = null;
    $rpcArg = null;
    foreach ($args as $arg) {
        if (str_starts_with($arg, '--wallet=')) {
            $walletArg = substr($arg, strlen('--wallet='));
        } elseif (str_starts_with($arg, '--rpc-url=')) {
            $rpcArg = substr($arg, strlen('--rpc-url='));
        }
    }

    $rpcs = grid402_solana_readiness_rpc_urls($rpcArg);
    $report = grid402_check_solana_readiness($walletArg, null, $rpcs);

    if ($asJson) {
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "=== Grid402 Solana x402 Readiness Check (Read-Only) ===\n";
        echo "Carteira: {$report['wallet']}\n";
        echo "USDC Mint: {$report['usdc_mint']}\n";
        echo "RPC Usado: " . ($report['rpc_used'] ?? 'NENHUM DISPONIVEL') . "\n";
        echo "Saldo SOL: {$report['sol_balance']} SOL ({$report['sol_lamports']} lamports) -> " . ($report['has_sol'] ? 'OK' : 'AUSENTE') . "\n";
        echo "ATA SPL USDC: " . ($report['has_usdc_ata'] ? ('OK (' . count($report['ata_accounts']) . ' conta(s), saldo=' . $report['usdc_balance'] . ' USDC)') : 'AUSENTE') . "\n";
        echo "Flag GRID402_SOLANA_X402_ENABLED: " . ($report['solana_x402_enabled'] ? 'true' : 'false') . "\n";
        if ($report['solana_x402_enabled']) {
            echo "Desafio HTTP 402 (" . GRID402_SOLANA_CAIP2_NETWORK . "): " . ($report['has_solana_in_402'] ? 'PRESENTE' : 'AUSENTE') . "\n";
        } else {
            echo "Desafio HTTP 402 (" . GRID402_SOLANA_CAIP2_NETWORK . "): NAO ATIVO (pre-voo com flag false)\n";
        }
        if (!empty($report['missing'])) {
            echo "Pendencias: " . implode(', ', $report['missing']) . "\n";
        }
        echo "Status Final: " . ($report['ready'] ? 'READY (exit 0)' : 'NOT READY (exit 1)') . "\n";
        echo "Proximo Passo: {$report['next_step']}\n";
    }
    exit($report['ready'] ? 0 : 1);
}
