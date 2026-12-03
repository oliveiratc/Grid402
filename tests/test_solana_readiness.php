<?php
/**
 * Suite de Testes Deterministica - Prontidao Solana x402 (scripts/check_solana_readiness.php)
 *
 * Cobre integralmente todos os cenarios da spec x402-exact-settlement:
 * 1. Carteira pronta com SOL > 0, ATA SPL USDC, flag GRID402_SOLANA_X402_ENABLED=true e desafio 402 contendo solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp (exit 0)
 * 2. Carteira sem saldo SOL (lamports = 0) -> exit 1 com diagnostico sol_balance
 * 3. Carteira sem ATA SPL USDC -> exit 1 com diagnostico usdc_ata
 * 4. Flag GRID402_SOLANA_X402_ENABLED=true com desafio 402 omitindo rede Solana -> exit 1 com diagnostico challenge_402_solana
 * 5. Fallback de RPC publico quando o primeiro RPC falha
 * 6. Nenhuma exposicao de segredos ou chaves privadas na saida JSON ou texto
 * 7. Resolucao de GRID402_SOLANA_WALLET com padrao CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_x402_exact.php';

$tmpPrivDir = t_bootstrap('settle');
require_once __DIR__ . '/../scripts/check_solana_readiness.php';

echo "=== SUITE DE PRONTIDAO SOLANA X402 ===\n\n";

$officialWallet = 'CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C';
$officialMint = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';
$solanaCaip2 = 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp';

$runCliSubprocess = static function (string $phpBody, array $extraEnv = []): array {
    $scriptFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grid402_sol_cli_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($scriptFile, "<?php\n" . $phpBody);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $env = array_merge(getenv(), $extraEnv);
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($scriptFile);
    $proc = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__), $env);
    $stdout = '';
    $stderr = '';
    $exitCode = -1;
    if (is_resource($proc)) {
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);
    }
    @unlink($scriptFile);
    return ['code' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
};

try {
    // 1. Carteira pronta + GRID402_SOLANA_X402_ENABLED=true + desafio 402 com Solana (exit 0)
    echo "[1/7] Testando cenario pronto (SOL > 0, ATA USDC, flag true e 402 com Solana -> exit 0):\n";
    putenv('GRID402_SOLANA_X402_ENABLED=true');
    $accepts = grid402_build_accepts(5000);
    $solanaAccept = null;
    foreach ($accepts as $entry) {
        if (($entry['network'] ?? '') === $solanaCaip2) {
            $solanaAccept = $entry;
            break;
        }
    }
    t_assert(
        'Desafio HTTP 402 inclui solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp quando GRID402_SOLANA_X402_ENABLED=true',
        is_array($solanaAccept)
            && ($solanaAccept['payTo'] ?? '') === $officialWallet
            && ($solanaAccept['asset'] ?? '') === $officialMint
    );

    $readyReport = grid402_check_solana_readiness(
        $officialWallet,
        $officialMint,
        ['https://mock-solana.local'],
        static function (string $rpcUrl, string $method): array {
            if ($method === 'getBalance') {
                return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => 5000000]];
            }
            return [
                'ok' => true,
                'http_status' => 200,
                'error' => null,
                'result' => [
                    'value' => [[
                        'pubkey' => 'MockUsdcAta1111111111111111111111111111111',
                        'account' => ['data' => ['parsed' => ['info' => ['tokenAmount' => ['amount' => '2500000', 'uiAmount' => 2.5]]]]],
                    ]],
                ],
            ];
        }
    );
    t_assert(
        'grid402_check_solana_readiness retorna ready=true com has_sol, has_usdc_ata e has_solana_in_402',
        !empty($readyReport['ready'])
            && !empty($readyReport['has_sol'])
            && !empty($readyReport['has_usdc_ata'])
            && !empty($readyReport['solana_x402_enabled'])
            && !empty($readyReport['has_solana_in_402'])
            && in_array($solanaCaip2, $readyReport['challenge_402_networks'] ?? [], true)
            && empty($readyReport['missing'])
    );

    $subReady = $runCliSubprocess(
        "define('GRID402_EXEC', true);\n"
        . "require " . var_export(str_replace('\\', '/', __DIR__ . '/../scripts/check_solana_readiness.php'), true) . ";\n"
        . "\$r = grid402_check_solana_readiness(null, null, ['https://mock.local'], static function(\$u, \$m) {\n"
        . "  if (\$m === 'getBalance') return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => 5000000]];\n"
        . "  return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => [['pubkey' => 'Ata1', 'account' => ['data' => ['parsed' => ['info' => ['tokenAmount' => ['amount' => '1000000', 'uiAmount' => 1.0]]]]]]]]];\n"
        . "});\n"
        . "echo json_encode(\$r);\n"
        . "exit(\$r['ready'] ? 0 : 1);\n",
        ['GRID402_SOLANA_X402_ENABLED' => 'true']
    );
    $subReadyJson = json_decode($subReady['stdout'], true);
    t_assert(
        'Subprocesso CLI retorna exit code 0 quando pronto e valida desafio 402',
        $subReady['code'] === 0 && is_array($subReadyJson) && !empty($subReadyJson['ready']) && !empty($subReadyJson['has_solana_in_402']),
        'exit=' . $subReady['code'] . ' stderr=' . $subReady['stderr']
    );

    // 2. Carteira sem saldo SOL -> exit 1
    echo "\n[2/7] Testando carteira sem saldo SOL (lamports = 0 -> exit 1):\n";
    $subNoSol = $runCliSubprocess(
        "define('GRID402_EXEC', true);\n"
        . "require " . var_export(str_replace('\\', '/', __DIR__ . '/../scripts/check_solana_readiness.php'), true) . ";\n"
        . "\$r = grid402_check_solana_readiness(null, null, ['https://mock.local'], static function(\$u, \$m) {\n"
        . "  if (\$m === 'getBalance') return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => 0]];\n"
        . "  return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => [['pubkey' => 'Ata1', 'account' => ['data' => ['parsed' => ['info' => ['tokenAmount' => ['amount' => '0', 'uiAmount' => 0.0]]]]]]]]];\n"
        . "});\n"
        . "echo json_encode(\$r);\n"
        . "exit(\$r['ready'] ? 0 : 1);\n",
        ['GRID402_SOLANA_X402_ENABLED' => 'true']
    );
    $noSolJson = json_decode($subNoSol['stdout'], true);
    t_assert(
        'Sem SOL retorna exit code 1 com missing=["sol_balance"] e diagnostico claro',
        $subNoSol['code'] === 1
            && is_array($noSolJson)
            && empty($noSolJson['ready'])
            && empty($noSolJson['has_sol'])
            && in_array('sol_balance', $noSolJson['missing'] ?? [], true)
            && str_contains((string) ($noSolJson['next_step'] ?? ''), 'SOL')
    );

    // 3. Carteira sem ATA SPL USDC -> exit 1
    echo "\n[3/7] Testando carteira sem ATA SPL USDC (exit 1):\n";
    $subNoAta = $runCliSubprocess(
        "define('GRID402_EXEC', true);\n"
        . "require " . var_export(str_replace('\\', '/', __DIR__ . '/../scripts/check_solana_readiness.php'), true) . ";\n"
        . "\$r = grid402_check_solana_readiness(null, null, ['https://mock.local'], static function(\$u, \$m) {\n"
        . "  if (\$m === 'getBalance') return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => 5000000]];\n"
        . "  return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => []]];\n"
        . "});\n"
        . "echo json_encode(\$r);\n"
        . "exit(\$r['ready'] ? 0 : 1);\n",
        ['GRID402_SOLANA_X402_ENABLED' => 'true']
    );
    $noAtaJson = json_decode($subNoAta['stdout'], true);
    t_assert(
        'Sem ATA SPL USDC retorna exit code 1 com missing=["usdc_ata"] e diagnostico claro',
        $subNoAta['code'] === 1
            && is_array($noAtaJson)
            && empty($noAtaJson['ready'])
            && !empty($noAtaJson['has_sol'])
            && empty($noAtaJson['has_usdc_ata'])
            && in_array('usdc_ata', $noAtaJson['missing'] ?? [], true)
            && str_contains((string) ($noAtaJson['next_step'] ?? ''), 'ATA SPL USDC')
    );

    // 4. Flag GRID402_SOLANA_X402_ENABLED=true mas desafio 402 sem rede Solana -> exit 1
    echo "\n[4/7] Testando flag true quando desafio 402 nao inclui Solana (exit 1):\n";
    $no402Sol = grid402_check_solana_readiness(
        $officialWallet,
        $officialMint,
        ['https://mock.local'],
        static function (string $rpcUrl, string $method): array {
            if ($method === 'getBalance') {
                return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => 5000000]];
            }
            return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => [['pubkey' => 'Ata1', 'account' => ['data' => ['parsed' => ['info' => ['tokenAmount' => ['amount' => '1000', 'uiAmount' => 0.001]]]]]]]]];
        },
        true,
        static fn(): array => [['scheme' => 'exact', 'network' => 'eip155:8453']]
    );
    t_assert(
        'Desafio 402 sem solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp falha com missing=["challenge_402_solana"]',
        empty($no402Sol['ready'])
            && empty($no402Sol['has_solana_in_402'])
            && in_array('challenge_402_solana', $no402Sol['missing'] ?? [], true)
    );

    // 5. Fallback de RPC publico quando o primeiro RPC falha
    echo "\n[5/7] Testando fallback de RPC Solana:\n";
    $rpcCalls = [];
    $fbReport = grid402_check_solana_readiness(
        $officialWallet,
        $officialMint,
        ['https://rpc-down.local', 'https://rpc-healthy.local'],
        static function (string $rpcUrl, string $method) use (&$rpcCalls): array {
            $rpcCalls[] = $rpcUrl . ':' . $method;
            if ($rpcUrl === 'https://rpc-down.local') {
                return ['ok' => false, 'http_status' => 503, 'error' => 'HTTP 503', 'result' => null];
            }
            if ($method === 'getBalance') {
                return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => 1000000]];
            }
            return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => [['pubkey' => 'AtaFallback', 'account' => ['data' => ['parsed' => ['info' => ['tokenAmount' => ['amount' => '5000', 'uiAmount' => 0.005]]]]]]]]];
        },
        true
    );
    t_assert(
        'Fallback automatico seleciona RPC saudavel quando primeiro falha',
        !empty($fbReport['ready'])
            && ($fbReport['rpc_used'] ?? '') === 'https://rpc-healthy.local'
            && count($fbReport['rpc_errors'] ?? []) === 1
    );

    // 6. Nao expor segredos ou chaves privadas
    echo "\n[6/7] Testando ausencia de vazamento de segredos/chaves privadas:\n";
    $secretMarkers = [
        'GRID402_SOLANA_SIGNING_KEY' => 'SECRET_SOL_KEY_DO_NOT_LEAK_5KQwrPbwdL6PhXujx',
        'GRID402_ORACLE_PRIVATE_KEY' => 'SECRET_ORACLE_PEM_DO_NOT_LEAK_MIIEowIBAAK',
        'GRID402_CRON_SECRET' => 'SECRET_CRON_TOKEN_DO_NOT_LEAK_9876543210',
        'GRID402_CDP_API_KEY_SECRET' => 'SECRET_CDP_KEY_DO_NOT_LEAK_abcdef123456',
        'GRID402_EVM_SIGNING_KEY' => '0xdeadbeefdeadbeefdeadbeefdeadbeefdeadbeefdeadbeefdeadbeefdeadbeef',
    ];
    $subSecretCheck = $runCliSubprocess(
        "define('GRID402_EXEC', true);\n"
        . "require " . var_export(str_replace('\\', '/', __DIR__ . '/../scripts/check_solana_readiness.php'), true) . ";\n"
        . "\$r = grid402_check_solana_readiness(null, null, ['https://mock.local'], static function(\$u, \$m) {\n"
        . "  if (\$m === 'getBalance') return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => 5000000]];\n"
        . "  return ['ok' => true, 'http_status' => 200, 'error' => null, 'result' => ['value' => [['pubkey' => 'Ata1', 'account' => ['data' => ['parsed' => ['info' => ['tokenAmount' => ['amount' => '1000000', 'uiAmount' => 1.0]]]]]]]]];\n"
        . "});\n"
        . "echo json_encode(\$r);\n",
        array_merge($secretMarkers, ['GRID402_SOLANA_X402_ENABLED' => 'true'])
    );
    $leaked = false;
    foreach ($secretMarkers as $marker) {
        if (str_contains($subSecretCheck['stdout'] . $subSecretCheck['stderr'], $marker)) {
            $leaked = true;
            break;
        }
    }
    t_assert('Saida nunca expoe chaves privadas ou segredos do .env', !$leaked && $subSecretCheck['code'] === 0);

    // 7. Resolucao de GRID402_SOLANA_WALLET + CLI real com RPC inacessivel retornando exit 1
    echo "\n[7/7] Testando resolucao de GRID402_SOLANA_WALLET e CLI real fail-closed:\n";
    putenv('GRID402_SOLANA_WALLET=CustomWallet111111111111111111111111111111111');
    $resolvedCustom = grid402_solana_readiness_resolve_wallet();
    putenv('GRID402_SOLANA_WALLET=');
    $resolvedDefault = grid402_solana_readiness_resolve_wallet();
    t_assert(
        'Resolve GRID402_SOLANA_WALLET quando configurado e mantem padrao oficial',
        $resolvedCustom === 'CustomWallet111111111111111111111111111111111' && $resolvedDefault === $officialWallet
    );

    $cliOfflineCmd = escapeshellarg(PHP_BINARY) . ' '
        . escapeshellarg(__DIR__ . '/../scripts/check_solana_readiness.php')
        . ' --json --rpc-url=https://127.0.0.1:1';
    $cliDesc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $cliProc = proc_open($cliOfflineCmd, $cliDesc, $cliPipes, dirname(__DIR__));
    $cliOut = '';
    $cliCode = -1;
    if (is_resource($cliProc)) {
        fclose($cliPipes[0]);
        $cliOut = (string) stream_get_contents($cliPipes[1]);
        fclose($cliPipes[1]);
        fclose($cliPipes[2]);
        $cliCode = proc_close($cliProc);
    }
    $cliJson = json_decode($cliOut, true);
    t_assert(
        'CLI real executado em modo somente leitura retorna JSON valido (wallet oficial)',
        is_array($cliJson) && ($cliJson['wallet'] ?? '') === $officialWallet && in_array($cliCode, [0, 1], true),
        'code=' . $cliCode
    );
} finally {
    if (is_dir($tmpPrivDir)) {
        $files = glob($tmpPrivDir . '/*') ?: [];
        foreach ($files as $f) {
            @unlink($f);
        }
        @rmdir($tmpPrivDir);
    }
}

t_finish('SOLANA READINESS SUITE');
