<?php
/**
 * Suite de Regressao — Bloco 1: Endurecimento de Integridade, Oraculo, SLA, Zero-DB, Incentiv/Solana e HMAC
 */

declare(strict_types=1);

$testDir = sys_get_temp_dir() . '/grid402_block1_test_' . bin2hex(random_bytes(4));
mkdir($testDir, 0777, true);
putenv("GRID402_STORAGE_DIR={$testDir}");
putenv('GRID402_PRIVATE_DIR=' . $testDir);
putenv('GRID402_DISABLE_TELEGRAM=1');
putenv('GRID402_X402_NETWORK=base');
putenv('GRID402_INCENTIV_X402_ENABLED=false');
putenv('GRID402_PASS_HMAC_SECRET=');
putenv('GRID402_PASS_HMAC_SECRET_PREVIOUS=');

define('GRID402_EXEC', true);
define('GRID402_TESTING', true);

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/x402.php';
require_once __DIR__ . '/../public_html/facilitator.php';
require_once __DIR__ . '/../public_html/services/oracle_signer.php';
require_once __DIR__ . '/../public_html/services/pass.php';
require_once __DIR__ . '/../public_html/services/pass_repository.php';

echo "=== Testes de Endurecimento — Bloco 1 ===\n\n";

$passed = 0;
$failed = 0;

function b1_assert(string $name, bool $cond, string $details = ''): void {
    global $passed, $failed;
    if ($cond) {
        echo "[PASS] {$name}\n";
        $passed++;
    } else {
        echo "[FAIL] {$name}" . ($details !== '' ? " - {$details}" : '') . "\n";
        $failed++;
    }
}

$runSubprocess = static function (string $phpBody, array $extraEnv = []): array {
    $scriptFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grid402_b1_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($scriptFile, "<?php\n" . $phpBody);
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $env = array_merge(getenv(), $extraEnv);
    $proc = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($scriptFile), $descriptors, $pipes, dirname(__DIR__), $env);
    $stdout = '';
    $stderr = '';
    $code = -1;
    if (is_resource($proc)) {
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
    }
    @unlink($scriptFile);
    return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
};

// 1. Oraculo: rejeita oracle_address vazio (OracleAddressMissing)
$signedPayload = ['service' => 'forex', 'ok' => true];
grid402_sign_data($signedPayload, false);
$missingAddrPayload = $signedPayload;
$missingAddrPayload['_oracle_proof']['oracle_address'] = '';
$resMissingAddr = grid402_verify_oracle_proof($missingAddrPayload);
b1_assert(
    'Oraculo rejeita oracle_address vazio com OracleAddressMissing',
    empty($resMissingAddr['valid']) && ($resMissingAddr['error'] ?? '') === 'OracleAddressMissing',
    json_encode($resMissingAddr)
);

// 2. Oraculo: rejeita forjamento sandbox=true com chave default quando chave de producao esta configurada
$prodPubPem = "-----BEGIN PUBLIC KEY-----\nMFYwEAYHKoZIzj0CAQYFK4EEAAoDQgAEh2tx24AxfIX8nMoL7zYT/FQl2AG5lWQA\nNF2ZUjs9hdzzz/HA2aj3vsicZwfzbkVk2iqITNPFwCx0hYCkl6PZbA==\n-----END PUBLIC KEY-----";
$forgedSandbox = ['service' => 'cnpj', 'forged' => true];
// Assina com a chave default hardcoded no repo
$forgedSandbox['_oracle_proof'] = [
    'oracle_address' => GRID402_WALLET_ADDRESS,
    'timestamp' => time(),
    'data_hash' => grid402_compute_data_hash($forgedSandbox),
    'algorithm' => 'secp256k1-sha256',
    'sandbox' => true,
];
$msgToSign = $forgedSandbox['_oracle_proof']['data_hash'] . ':' . $forgedSandbox['_oracle_proof']['timestamp'] . ':sandbox';
$sigBin = '';
$defPk = openssl_pkey_get_private(GRID402_DEFAULT_ORACLE_PRIVKEY);
openssl_sign($msgToSign, $sigBin, $defPk, OPENSSL_ALGO_SHA256);
$forgedSandbox['_oracle_proof']['signature'] = '0x' . bin2hex($sigBin);

$subForge = $runSubprocess(
    "define('GRID402_EXEC', true);\n"
    . "require " . var_export(__DIR__ . '/../public_html/config.php', true) . ";\n"
    . "require " . var_export(__DIR__ . '/../public_html/services/oracle_signer.php', true) . ";\n"
    . "\$payload = json_decode(" . var_export((string) json_encode($forgedSandbox), true) . ", true);\n"
    . "\$r = grid402_verify_oracle_proof(\$payload);\n"
    . "echo json_encode(\$r);\n",
    [
        'GRID402_ORACLE_PUBLIC_KEY' => str_replace("\n", '\\n', $prodPubPem),
        'GRID402_ORACLE_PRIVATE_KEY' => '',
    ]
);
$forgeJson = json_decode($subForge['stdout'], true);
b1_assert(
    'Oraculo rejeita sandbox=true forjado com chave hardcoded quando chave de producao esta configurada',
    is_array($forgeJson) && empty($forgeJson['valid']) && ($forgeJson['error'] ?? '') === 'InvalidSignature',
    $subForge['stdout']
);

// 3. Oraculo: sign_data nao anexa _oracle_proof vazio quando PEM privada e invalida
$subBadPem = $runSubprocess(
    "define('GRID402_EXEC', true);\n"
    . "require " . var_export(__DIR__ . '/../public_html/config.php', true) . ";\n"
    . "require " . var_export(__DIR__ . '/../public_html/services/oracle_signer.php', true) . ";\n"
    . "\$d = ['service' => 'forex', 'v' => 1];\n"
    . "grid402_sign_data(\$d, false);\n"
    . "echo json_encode(['has_proof' => isset(\$d['_oracle_proof'])]);\n",
    ['GRID402_ORACLE_PRIVATE_KEY' => 'INVALID_PEM_KEY']
);
$badPemJson = json_decode($subBadPem['stdout'], true);
b1_assert(
    'Oraculo nao anexa _oracle_proof vazio quando chave PEM e invalida',
    is_array($badPemJson) && $badPemJson['has_proof'] === false,
    $subBadPem['stdout']
);

// 4. SLA 30d: nao fabrica dias passados como UP/100%/42ms/288 probes
@unlink(GRID402_FILE_UPTIME_HISTORY);
$uptime = grid402_record_uptime_snapshot(35, 35, 50.0);
$days = $uptime['days'] ?? [];
$noDataDay = $days[0] ?? [];
$todayDay = $days[count($days) - 1] ?? [];
b1_assert(
    'SLA 30d preenche dias sem medicao com NO_DATA (0 probes, uptime_pct=null) e calcula media apenas sobre dias medidos',
    count($days) === 30
        && ($noDataDay['status'] ?? '') === 'NO_DATA'
        && ($noDataDay['probes_count'] ?? -1) === 0
        && $noDataDay['uptime_pct'] === null
        && ($todayDay['status'] ?? '') === 'UP'
        && ($todayDay['measured'] ?? false) === true
        && (int) ($uptime['measured_days'] ?? 0) === 1
        && (float) ($uptime['overall_uptime_pct'] ?? 0.0) === 100.0,
    json_encode($uptime)
);

// 5. Zero-DB: used_txs.json e used_nonces.json corrompidos falham fechado sem sobrescrever
file_put_contents(GRID402_FILE_USED_TXS, '{corrupted_json');
$txLockCorrupt = grid402_claim_transaction_lock('0x' . str_repeat('a', 64));
b1_assert(
    'used_txs.json corrompido falha fechado (false) e preserva o arquivo sem truncar',
    $txLockCorrupt === false && file_get_contents(GRID402_FILE_USED_TXS) === '{corrupted_json'
);
@unlink(GRID402_FILE_USED_TXS);

file_put_contents(GRID402_FILE_USED_NONCES, '{corrupted_nonces');
$nonceCorrupt = grid402_claim_nonce('0x1111111111111111111111111111111111111111:0x' . str_repeat('b', 64));
b1_assert(
    'used_nonces.json corrompido falha fechado (false) e preserva o arquivo sem truncar',
    $nonceCorrupt === false && file_get_contents(GRID402_FILE_USED_NONCES) === '{corrupted_nonces'
);
@unlink(GRID402_FILE_USED_NONCES);

// 6. Zero-DB: claim_transaction_lock preserva case de assinatura Solana Base58
$solSigUpper = '5KQwrPbwdL6PhXujxW37FSSQZ1JiwsST4cqQzDeyXtP79zkvFD37FSSQZ1JiwsST4cqQzDeyXtP79zkvF';
$solSigLower = strtolower($solSigUpper);
$c1 = grid402_claim_transaction_lock($solSigUpper);
$c2 = grid402_claim_transaction_lock($solSigUpper);
$c3 = grid402_claim_transaction_lock($solSigLower);
$usedTxs = json_decode((string) file_get_contents(GRID402_FILE_USED_TXS), true);
b1_assert(
    'claim_transaction_lock preserva case Base58 Solana e bloqueia replay exato',
    $c1 === true && $c2 === false && $c3 === true && isset($usedTxs[$solSigUpper]),
    json_encode($usedTxs)
);

// 7. IP confiavel: ignora CF-Connecting-IP de REMOTE_ADDR publico mesmo com GRID402_TRUST_CF_HEADER=true
$subIp = $runSubprocess(
    "\$_SERVER['REMOTE_ADDR'] = '198.51.100.10';\n"
    . "\$_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.99';\n"
    . "define('GRID402_EXEC', true);\n"
    . "require " . var_export(__DIR__ . '/../public_html/config.php', true) . ";\n"
    . "echo grid402_get_trusted_client_ip();\n",
    ['GRID402_TRUST_CF_HEADER' => 'true', 'GRID402_TRUSTED_PROXIES' => '']
);
b1_assert(
    'grid402_get_trusted_client_ip ignora CF-Connecting-IP quando REMOTE_ADDR nao e proxy confiavel',
    trim($subIp['stdout']) === '198.51.100.10',
    $subIp['stdout']
);

// 8. Incentiv desabilitado por padrao rejeita incentiv-eoa-tx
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
    'payload' => ['signedTransaction' => '0x' . str_repeat('ab', 40)],
]));
$resIncDisabled = grid402_verify_exact_payment($incPayload, 10000, 'https://grid402.online/api/v1/lei');
b1_assert(
    'incentiv-eoa-tx e rejeitado quando GRID402_INCENTIV_X402_ENABLED=false',
    empty($resIncDisabled['valid']) && ($resIncDisabled['code'] ?? 0) === 402,
    json_encode($resIncDisabled)
);

// 9. nonceKey canonico: SVM (Base64 URL-safe/whitespace) e Incentiv (com/sem 0x) geram mesmo nonceKey
$subNonce = $runSubprocess(
    "define('GRID402_EXEC', true);\n"
    . "require " . var_export(__DIR__ . '/../public_html/config.php', true) . ";\n"
    . "require " . var_export(__DIR__ . '/../public_html/facilitator.php', true) . ";\n"
    . "\$GLOBALS['grid402_facilitator_transport'] = static function (string \$url): array {\n"
    . "  if (str_ends_with(\$url, '/verify')) return ['status' => 200, 'body' => '{\"isValid\":true}', 'error' => null];\n"
    . "  return ['status' => 200, 'body' => '{\"success\":true,\"transaction\":\"0x" . str_repeat('cc', 32) . "\",\"network\":\"eip155:24101\"}', 'error' => null];\n"
    . "};\n"
    . "\$hexRaw = 'ABcd' . str_repeat('ef', 38);\n"
    . "\$p1 = base64_encode(json_encode(['x402Version'=>2,'accepted'=>['scheme'=>'incentiv-eoa-tx','network'=>'eip155:24101','asset'=>'0x16e43840d8D79896A389a3De85aB0B0210C05685','amount'=>'10000','payTo'=>GRID402_WALLET_ADDRESS],'payload'=>['signedTransaction'=>'0x'.\$hexRaw]]));\n"
    . "\$p2 = base64_encode(json_encode(['x402Version'=>2,'accepted'=>['scheme'=>'incentiv-eoa-tx','network'=>'eip155:24101','asset'=>'0x16e43840d8D79896A389a3De85aB0B0210C05685','amount'=>'10000','payTo'=>GRID402_WALLET_ADDRESS],'payload'=>['signedTransaction'=>strtolower(\$hexRaw)]]));\n"
    . "\$r1 = grid402_validate_exact_payment(\$p1, 10000, 'https://grid402.online/api/v1/lei');\n"
    . "\$r2 = grid402_validate_exact_payment(\$p2, 10000, 'https://grid402.online/api/v1/lei');\n"
    . "echo json_encode(['r1' => \$r1['valid'] ?? false, 'r2_code' => \$r2['code'] ?? 0, 'r2_cat' => \$r2['category'] ?? '']);\n",
    ['GRID402_STORAGE_DIR' => $testDir, 'GRID402_INCENTIV_X402_ENABLED' => 'true', 'GRID402_FACILITATOR_MODE' => 'settle']
);
$nonceJson = json_decode($subNonce['stdout'], true);
b1_assert(
    'nonceKey canonico bloqueia replay Incentiv com/sem prefixo 0x e caixa diferente',
    is_array($nonceJson) && $nonceJson['r1'] === true && $nonceJson['r2_code'] === 403 && $nonceJson['r2_cat'] === 'replay',
    $subNonce['stdout']
);

// 10. Solana SPL fallback: valida mint USDC oficial e rejeita multiplas transferencias
$buildSolTx = static function (string $mintBin, array $amounts): string {
    $splTokenBin = hex2bin('06ddf6e1d765a193d9cbe146ceeb79ac1cb485ed5f5b37913a8cf5857eff00a9');
    $feePayer = str_repeat("\x11", 32);
    $srcAta = str_repeat("\x22", 32);
    $dstAta = str_repeat("\x33", 32);
    $accounts = [$feePayer, $srcAta, $mintBin, $dstAta, $splTokenBin]; // indices 0,1,2,3,4
    $bin = "\x01" . str_repeat("\xaa", 64); // 1 sig
    $bin .= "\x01\x00\x01"; // message header
    $bin .= chr(count($accounts));
    foreach ($accounts as $a) {
        $bin .= $a;
    }
    $bin .= str_repeat("\xbb", 32); // recent blockhash
    $bin .= chr(count($amounts));
    foreach ($amounts as $amt) {
        $bin .= "\x04"; // progIdx = 4 (SPL Token)
        $bin .= "\x04\x01\x02\x03\x00"; // 4 accounts: src(1), mint(2), dst(3), owner(0)
        $ixData = chr(12) . pack('P', $amt) . chr(6); // TransferChecked, decimals=6
        $bin .= chr(strlen($ixData)) . $ixData;
    }
    return $bin;
};
$usdcMintBin = grid402_base58_decode('EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v');
$fakeMintBin = str_repeat("\x99", 32);
$txValidSingle = $buildSolTx((string) $usdcMintBin, [50000]);
$txWrongMint = $buildSolTx($fakeMintBin, [50000]);
$txMultiTransfer = $buildSolTx((string) $usdcMintBin, [5000, 20000000]);

b1_assert(
    'Solana SPL fallback aceita TransferChecked unica com mint USDC oficial',
    grid402_solana_extract_spl_transfer_amount($txValidSingle) === 50000
);
b1_assert(
    'Solana SPL fallback rejeita mint diferente do USDC oficial',
    grid402_solana_extract_spl_transfer_amount($txWrongMint) === null
);
b1_assert(
    'Solana SPL fallback retorna null quando ha multiplas transferencias SPL na mesma transacao',
    grid402_solana_extract_spl_transfer_amount($txMultiTransfer) === null
);

// 11. Separacao de chaves HMAC de Session Pass + rotacao sem downtime
$subHmac = $runSubprocess(
    "define('GRID402_EXEC', true);\n"
    . "putenv('GRID402_PASS_HMAC_SECRET=');\n"
    . "putenv('GRID402_PASS_HMAC_SECRET_PREVIOUS=');\n"
    . "putenv('GRID402_ORACLE_PRIVATE_KEY=');\n"
    . "require " . var_export(__DIR__ . '/../public_html/config.php', true) . ";\n"
    . "require " . var_export(__DIR__ . '/../public_html/services/pass.php', true) . ";\n"
    . "\$pid = 'liveaabbccdd1122';\n"
    . "\$legacyToken = 'pass_g402_' . \$pid . '_' . grid402_pass_sign_id(\$pid);\n"
    . "putenv('GRID402_PASS_HMAC_SECRET=dedicado_v1_secret_32bytes');\n"
    . "\$v1Token = 'pass_g402_' . \$pid . '_' . grid402_pass_sign_id(\$pid);\n"
    . "\$legacyStillValidUnderV1 = (grid402_pass_verify_token_format(\$legacyToken) === \$pid);\n"
    . "putenv('GRID402_PASS_HMAC_SECRET_PREVIOUS=dedicado_v1_secret_32bytes');\n"
    . "putenv('GRID402_PASS_HMAC_SECRET=dedicado_v2_secret_32bytes');\n"
    . "\$v1StillValidAfterRotation = (grid402_pass_verify_token_format(\$v1Token) === \$pid);\n"
    . "\$v2Token = 'pass_g402_' . \$pid . '_' . grid402_pass_sign_id(\$pid);\n"
    . "\$v2Valid = (grid402_pass_verify_token_format(\$v2Token) === \$pid);\n"
    . "echo json_encode(['diff' => \$legacyToken !== \$v1Token && \$v1Token !== \$v2Token, 'legacy_ok' => \$legacyStillValidUnderV1, 'v1_ok' => \$v1StillValidAfterRotation, 'v2_ok' => \$v2Valid]);\n",
    ['GRID402_STORAGE_DIR' => $testDir]
);
$hmacJson = json_decode($subHmac['stdout'], true);
b1_assert(
    'Separacao de chaves HMAC mantem passes legados e rotacionados validos sem downtime',
    is_array($hmacJson) && $hmacJson['diff'] === true && $hmacJson['legacy_ok'] === true && $hmacJson['v1_ok'] === true && $hmacJson['v2_ok'] === true,
    $subHmac['stdout']
);

// 12. Classificacao comercial de passe reconhece prefixo incentiv:
b1_assert(
    'grid402_pass_activity_class classifica incentiv:0x... como commercial',
    grid402_pass_activity_class(['mode' => 'production', 'tx_hash' => 'incentiv:0x' . str_repeat('a', 64)]) === 'commercial'
);

// 13. SSRF IPv4-mapped IPv6 (::ffff:127.0.0.1 etc.)
b1_assert(
    'grid402_is_private_or_reserved_ip bloqueia IPv4-mapped IPv6 privados/loopback e libera publico',
    grid402_is_private_or_reserved_ip('::ffff:127.0.0.1') === true
        && grid402_is_private_or_reserved_ip('::ffff:169.254.169.254') === true
        && grid402_is_private_or_reserved_ip('::ffff:10.0.0.1') === true
        && grid402_is_private_or_reserved_ip('::ffff:8.8.8.8') === false
);

// 14. /mcp respeita Idempotency-Key + Session Pass (zero debito no replay e header X-Idempotent-Replay)
require_once __DIR__ . '/helpers_server.php';
grid402_atomic_write($testDir . '/summary_free.json', [
    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    'services' => ['forex' => ['status' => 'UP', 'price_usdc' => '0.0050']],
]);
grid402_atomic_write($testDir . '/forex_cache.json', [
    'status' => 'success',
    'service' => 'forex',
    'rates' => ['USD' => ['bid' => '5.50', 'ask' => '5.52']],
    'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'cached' => true,
]);
$mcpPassTx = '0x' . bin2hex(random_bytes(32));
$mcpPassIssued = (new JsonFlockPassRepository($testDir))->issuePass($mcpPassTx, 2000000, false);
$mcpPassTok = (string) ($mcpPassIssued['pass_token'] ?? '');
$mcpServer = grid402_start_server([
    'docroot' => __DIR__ . '/../public_html',
    'router' => __DIR__ . '/../public_html/router.php',
    'probe' => '/status',
    'env' => [
        'GRID402_STORAGE_DIR' => $testDir,
        'GRID402_PRIVATE_DIR' => $testDir,
        'GRID402_DISABLE_TELEGRAM' => '1',
        'GRID402_PASS_HMAC_SECRET' => '',
        'GRID402_PASS_HMAC_SECRET_PREVIOUS' => '',
    ],
]);
try {
    $mcpCall = static function (string $url, string $token, string $idemKey): array {
        $ch = curl_init($url);
        $hdrs = [];
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => (string) json_encode([
                'jsonrpc' => '2.0',
                'id' => 77,
                'method' => 'tools/call',
                'params' => ['name' => 'grid402_forex', 'arguments' => (object) []],
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-Payment: ' . $token,
                'Idempotency-Key: ' . $idemKey,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$hdrs): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $hdrs[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
            CURLOPT_TIMEOUT => 8,
        ]);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $code, 'headers' => $hdrs, 'body' => $body, 'json' => json_decode($body, true)];
    };
    $idemKeyVal = 'mcp-idem-' . bin2hex(random_bytes(6));
    $m1 = $mcpCall($mcpServer['base_url'] . '/mcp', $mcpPassTok, $idemKeyVal);
    $m2 = $mcpCall($mcpServer['base_url'] . '/mcp', $mcpPassTok, $idemKeyVal);
    $balAfter = (new JsonFlockPassRepository($testDir))->getPassStatus($mcpPassTok);
    b1_assert(
        '/mcp respeita Idempotency-Key com Session Pass (debita 1 credito e emite X-Idempotent-Replay: true)',
        $m1['code'] === 200
            && $m2['code'] === 200
            && is_array($m2['json'])
            && ($m1['headers']['x-idempotent-replay'] ?? '') === 'false'
            && ($m2['headers']['x-idempotent-replay'] ?? '') === 'true'
            && (int) ($balAfter['credits_remaining'] ?? -1) === 399,
        json_encode(['m1_code' => $m1['code'], 'm2_code' => $m2['code'], 'm2_body' => substr((string) $m2['body'], 0, 500), 'm1_hdr' => $m1['headers'], 'm2_hdr' => $m2['headers'], 'bal' => $balAfter])
    );
} finally {
    grid402_stop_server($mcpServer);
}

// Limpeza
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) {
    $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
}
@rmdir($testDir);

echo "\nResumo Bloco 1: {$passed} passaram | {$failed} falharam.\n";
exit($failed > 0 ? 1 : 0);
