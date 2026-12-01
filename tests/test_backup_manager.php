<?php
/**
 * Testes Unitários e de Integração: Rotina de Backup Automático Zero-DB
 */

declare(strict_types=1);

echo "=== Testando Rotina de Backup Automático Zero-DB ===\n";

define('GRID402_EXEC', true);

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/backup_manager.php';

function bkp_assert(string $label, bool $condition): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$label}\n");
        exit(1);
    }
}

function bkp_rrmdir(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir) ?: [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            bkp_rrmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grid402_backup_test_' . bin2hex(random_bytes(4));
$storageDir = $tmpRoot . DIRECTORY_SEPARATOR . 'storage';
$backupDir = $tmpRoot . DIRECTORY_SEPARATOR . 'backups';
$restoreDir = $tmpRoot . DIRECTORY_SEPARATOR . 'restored';
mkdir($storageDir, 0755, true);
mkdir($backupDir, 0755, true);

try {
    $validKeyHex = bin2hex(random_bytes(32));
    $validKeyB64 = 'base64:' . base64_encode(random_bytes(32));

    // Popula storage com arquivos críticos + arquivos que DEVEM ser excluídos
    file_put_contents($storageDir . '/session_passes.json', json_encode(['passes' => ['p1' => ['credits' => 42]]]));
    file_put_contents($storageDir . '/pass_statements.json', json_encode(['statements' => []]));
    file_put_contents($storageDir . '/mp_orders.json', json_encode(['orders' => [['id' => 'mp_1']]]));
    file_put_contents($storageDir . '/metrics.json', json_encode(['total_revenue_usdc' => 12.5]));
    file_put_contents($storageDir . '/requests.jsonl', "{\"ts\":1,\"path\":\"/cnpj\"}\n");
    file_put_contents($storageDir . '/requests.jsonl.1', "{\"ts\":0,\"path\":\"/cep\"}\n");

    // Excluídos obrigatórios
    file_put_contents($storageDir . '/.env', "GRID402_CRON_SECRET=super_secret_should_not_backup\n");
    file_put_contents($storageDir . '/forex_cache.json', json_encode(['cached' => true]));
    file_put_contents($storageDir . '/summary_free.json', json_encode(['services' => []]));
    mkdir($storageDir . '/sanctions_index', 0755, true);
    file_put_contents($storageDir . '/sanctions_index/meta.json', json_encode(['count' => 100]));

    // --- 1. Chave ausente ou inválida bloqueia execução ---
    echo "[1/8] Testando validação de chave AES-256-GCM... ";
    $thrownMissing = false;
    try {
        grid402_backup_parse_encryption_key('');
    } catch (RuntimeException $e) {
        $thrownMissing = true;
    }
    bkp_assert('Chave vazia deve lançar exceção', $thrownMissing);

    $thrownShort = false;
    try {
        grid402_backup_parse_encryption_key('abcd1234');
    } catch (RuntimeException $e) {
        $thrownShort = true;
    }
    bkp_assert('Chave curta deve lançar exceção', $thrownShort);

    bkp_assert('Chave hex de 64 chars deve decodificar para 32 bytes', strlen(grid402_backup_parse_encryption_key($validKeyHex)) === 32);
    bkp_assert('Chave base64: deve decodificar para 32 bytes', strlen(grid402_backup_parse_encryption_key($validKeyB64)) === 32);
    echo "OK!\n";

    // --- 2. Allowlist, manifesto SHA-256, criptografia AES-256-GCM e adulteração ---
    echo "[2/8] Testando empacotamento allowlist, criptografia G402BAK1 e detecção de adulteração... ";
    $res1 = grid402_run_backup([
        'storage_dir' => $storageDir,
        'backup_dir' => $backupDir,
        'encryption_key' => $validKeyHex,
        'now' => new DateTimeImmutable('2026-12-01T06:30:00Z'), // Terça -> daily
        'telegram_config' => ['GRID402_BACKUP_TELEGRAM_ENABLED' => 'false'],
        'github_config' => ['GRID402_BACKUP_GITHUB_TOKEN' => ''],
        'gcs_config' => ['GRID402_BACKUP_GCS_BUCKET' => ''],
        'notify' => false,
    ]);

    bkp_assert('Backup local sem GCS deve retornar status ok', $res1['status'] === 'ok');
    bkp_assert('local_ok deve ser true', $res1['local_ok'] === true);
    bkp_assert('Tier em terça-feira deve ser daily', $res1['tier'] === 'daily');
    bkp_assert('Devem ser incluídos exatamente 6 arquivos críticos', $res1['files_count'] === 6);

    $artifactPath = $backupDir . DIRECTORY_SEPARATOR . $res1['artifact_name'];
    bkp_assert('Artefato .g402bak deve existir no disco', is_file($artifactPath));
    $rawEncrypted = file_get_contents($artifactPath);
    bkp_assert('Arquivo deve começar com magic G402BAK1', str_starts_with($rawEncrypted, 'G402BAK1'));
    bkp_assert('Segredo .env não pode aparecer em texto claro', !str_contains($rawEncrypted, 'super_secret_should_not_backup'));

    $decrypted = grid402_backup_decrypt_and_verify($rawEncrypted, grid402_backup_parse_encryption_key($validKeyHex));
    bkp_assert('Manifesto deve listar 6 arquivos', count($decrypted['files']) === 6);
    bkp_assert('session_passes.json deve estar no pacote', isset($decrypted['files']['session_passes.json']));
    bkp_assert('requests.jsonl e .1 devem estar no pacote', isset($decrypted['files']['requests.jsonl']) && isset($decrypted['files']['requests.jsonl.1']));
    bkp_assert('.env não pode estar no pacote', !isset($decrypted['files']['.env']));
    bkp_assert('forex_cache.json não pode estar no pacote', !isset($decrypted['files']['forex_cache.json']));
    bkp_assert('summary_free.json não pode estar no pacote', !isset($decrypted['files']['summary_free.json']));

    // Adulteração de 1 byte no final do ciphertext
    $tampered = $rawEncrypted;
    $lastIdx = strlen($tampered) - 1;
    $tampered[$lastIdx] = chr(ord($tampered[$lastIdx]) ^ 0x01);
    $tamperRejected = false;
    try {
        grid402_backup_decrypt_and_verify($tampered, grid402_backup_parse_encryption_key($validKeyHex));
    } catch (RuntimeException $e) {
        $tamperRejected = true;
    }
    bkp_assert('Adulteração de 1 byte deve falhar na tag GCM', $tamperRejected);
    echo "OK!\n";

    // --- 3. JSON corrompido aborta com erro explícito ---
    echo "[3/8] Testando falha explícita com JSON crítico corrompido... ";
    $corruptStorage = $tmpRoot . DIRECTORY_SEPARATOR . 'corrupt_storage';
    mkdir($corruptStorage, 0755, true);
    file_put_contents($corruptStorage . '/metrics.json', '{invalid-json');
    $resCorrupt = grid402_run_backup([
        'storage_dir' => $corruptStorage,
        'backup_dir' => $tmpRoot . '/corrupt_backups',
        'encryption_key' => $validKeyHex,
        'telegram_config' => ['GRID402_BACKUP_TELEGRAM_ENABLED' => 'false'],
        'github_config' => ['GRID402_BACKUP_GITHUB_TOKEN' => ''],
        'gcs_config' => ['GRID402_BACKUP_GCS_BUCKET' => ''],
        'notify' => false,
    ]);
    bkp_assert('JSON corrompido deve retornar status failed', $resCorrupt['status'] === 'failed');
    bkp_assert('Erro deve citar o arquivo corrompido', str_contains($resCorrupt['error'], 'metrics.json'));
    echo "OK!\n";

    // --- 4. Rotação GFS local (7 diários + 4 semanais) ---
    echo "[4/8] Testando rotação GFS local (7 diários + 4 semanais)... ";
    $gfsDir = $tmpRoot . DIRECTORY_SEPARATOR . 'gfs_local';
    mkdir($gfsDir, 0755, true);
    for ($d = 1; $d <= 10; $d++) {
        $dayStr = sprintf('202611%02d_063000', $d);
        file_put_contents($gfsDir . "/grid402_daily_{$dayStr}.g402bak", 'x');
    }
    for ($w = 1; $w <= 6; $w++) {
        $wkStr = sprintf('202610%02d_063000', $w);
        file_put_contents($gfsDir . "/grid402_weekly_{$wkStr}.g402bak", 'x');
    }
    $rot = grid402_backup_rotate_local($gfsDir, 7, 4);
    bkp_assert('Rotação deve manter 11 arquivos (7 diários + 4 semanais)', $rot['kept'] === 11);
    bkp_assert('Rotação deve deletar 5 excedentes (3 diários + 2 semanais)', $rot['deleted'] === 5);
    bkp_assert('Diário mais antigo (01) deve ter sido removido', !is_file($gfsDir . '/grid402_daily_20261101_063000.g402bak'));
    bkp_assert('Diário mais recente (10) deve permanecer', is_file($gfsDir . '/grid402_daily_20261110_063000.g402bak'));
    bkp_assert('Semanal mais antigo (01) deve ter sido removido', !is_file($gfsDir . '/grid402_weekly_20261001_063000.g402bak'));
    bkp_assert('Semanal mais recente (06) deve permanecer', is_file($gfsDir . '/grid402_weekly_20261006_063000.g402bak'));
    echo "OK!\n";

    // --- 5. Cliente GCS em PHP puro (JWT RS256 + upload + rotação GFS mockada) ---
    echo "[5/8] Testando cliente GCS PHP puro com mock HTTP e chave RSA... ";
    $rsaConfig = [];
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $phpDir = dirname(PHP_BINARY);
        $candidates = [
            $phpDir . '\\extras\\ssl\\openssl.cnf',
            $phpDir . '\\openssl.cnf',
        ];
        foreach ($candidates as $cand) {
            if (is_file($cand)) {
                $rsaConfig['config'] = $cand;
                break;
            }
        }
    }
    $rsaRes = openssl_pkey_new(array_merge([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ], $rsaConfig));
    bkp_assert('Geração de chave RSA de teste deve funcionar', $rsaRes !== false);
    $rsaPem = '';
    openssl_pkey_export($rsaRes, $rsaPem, null, $rsaConfig);

    $calls = [];
    $deletedRemote = [];
    $mockTransportOk = function (string $method, string $url, array $headers, ?string $body) use (&$calls, &$deletedRemote): array {
        $calls[] = ['method' => $method, 'url' => $url];
        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            return ['status' => 200, 'body' => json_encode(['access_token' => 'mock_token_123']), 'error' => ''];
        }
        if ($method === 'POST' && str_contains($url, '/upload/storage/v1/b/')) {
            return ['status' => 200, 'body' => json_encode(['name' => 'storage/mock.g402bak', 'size' => (string) strlen((string) $body)]), 'error' => ''];
        }
        if ($method === 'GET' && str_contains($url, '/storage/v1/b/')) {
            $items = [];
            for ($d = 1; $d <= 8; $d++) {
                $items[] = ['name' => sprintf('storage/grid402_daily_202611%02d_063000.g402bak', $d)];
            }
            $items[] = ['name' => 'storage/grid402_weekly_20261206_063000.g402bak'];
            return ['status' => 200, 'body' => json_encode(['items' => $items]), 'error' => ''];
        }
        if ($method === 'DELETE' && str_contains($url, '/storage/v1/b/')) {
            $deletedRemote[] = urldecode(basename((string) parse_url($url, PHP_URL_PATH)));
            return ['status' => 204, 'body' => '', 'error' => ''];
        }
        return ['status' => 500, 'body' => 'unexpected', 'error' => ''];
    };

    $resGcsOk = grid402_run_backup([
        'storage_dir' => $storageDir,
        'backup_dir' => $backupDir,
        'encryption_key' => $validKeyB64,
        'now' => new DateTimeImmutable('2026-12-06T06:30:00Z'), // Domingo -> weekly
        'telegram_config' => ['GRID402_BACKUP_TELEGRAM_ENABLED' => 'false'],
        'github_config' => ['GRID402_BACKUP_GITHUB_TOKEN' => ''],
        'gcs_config' => [
            'GRID402_BACKUP_GCS_BUCKET' => 'grid402-test-bucket',
            'GRID402_BACKUP_GCS_PREFIX' => 'storage/',
            'GRID402_BACKUP_GCS_SA_EMAIL' => 'backup@grid402.iam.gserviceaccount.com',
            'GRID402_BACKUP_GCS_PRIVATE_KEY' => $rsaPem,
        ],
        'http_transport' => $mockTransportOk,
        'notify' => false,
    ]);
    bkp_assert('Backup em domingo deve ter tier weekly', $resGcsOk['tier'] === 'weekly');
    bkp_assert('Upload GCS mockado deve retornar status ok', $resGcsOk['status'] === 'ok');
    bkp_assert('gcs_ok deve ser true', $resGcsOk['gcs_ok'] === true);
    bkp_assert('Rotação remota deve remover o 8º diário mais antigo', count($deletedRemote) === 1 && str_contains($deletedRemote[0], '20261101'));
    echo "OK!\n";

    // --- 6. Falha no GCS preserva backup local e marca degraded ---
    echo "[6/8] Testando resiliência em falha GCS (status degraded + local preservado)... ";
    $mockTransportFail = function (string $method, string $url): array {
        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            return ['status' => 200, 'body' => json_encode(['access_token' => 'mock_token_123']), 'error' => ''];
        }
        return ['status' => 503, 'body' => 'Service Unavailable', 'error' => 'simulated GCS outage'];
    };
    $resGcsFail = grid402_run_backup([
        'storage_dir' => $storageDir,
        'backup_dir' => $backupDir,
        'encryption_key' => $validKeyHex,
        'now' => new DateTimeImmutable('2026-12-02T06:30:00Z'),
        'telegram_config' => ['GRID402_BACKUP_TELEGRAM_ENABLED' => 'false'],
        'github_config' => ['GRID402_BACKUP_GITHUB_TOKEN' => ''],
        'gcs_config' => [
            'GRID402_BACKUP_GCS_BUCKET' => 'grid402-test-bucket',
            'GRID402_BACKUP_GCS_PREFIX' => 'storage/',
            'GRID402_BACKUP_GCS_SA_EMAIL' => 'backup@grid402.iam.gserviceaccount.com',
            'GRID402_BACKUP_GCS_PRIVATE_KEY' => $rsaPem,
        ],
        'http_transport' => $mockTransportFail,
        'notify' => false,
    ]);
    bkp_assert('Falha GCS deve retornar status degraded', $resGcsFail['status'] === 'degraded');
    bkp_assert('local_ok deve continuar true', $resGcsFail['local_ok'] === true);
    bkp_assert('gcs_ok deve ser false', $resGcsFail['gcs_ok'] === false);
    bkp_assert('Artefato local deve existir no disco mesmo com falha GCS', is_file($backupDir . DIRECTORY_SEPARATOR . $resGcsFail['artifact_name']));
    echo "OK!\n";

    // --- 6b. Off-site gratuito: Telegram sendDocument + GitHub privado com rotação GFS e falha parcial ---
    echo "[6b/8] Testando off-site gratuito (Telegram sendDocument + GitHub GFS + redação de token)... ";
    $tgCaptured = null;
    $ghDeleted = [];
    $mockFreeTransport = function (string $method, string $url, array $headers, ?string $body) use (&$tgCaptured, &$ghDeleted): array {
        if (str_contains($url, 'api.telegram.org/bot')) {
            $tgCaptured = ['url' => $url, 'headers' => $headers, 'body' => (string) $body];
            return ['status' => 200, 'body' => json_encode(['ok' => true, 'result' => ['message_id' => 99]]), 'error' => ''];
        }
        if ($method === 'PUT' && str_contains($url, 'api.github.com/repos/oliveiratc/grid402-backups/contents/')) {
            return ['status' => 201, 'body' => json_encode(['content' => ['path' => 'storage/mock.g402bak']]), 'error' => ''];
        }
        if ($method === 'GET' && str_contains($url, 'api.github.com/repos/oliveiratc/grid402-backups/contents/')) {
            $items = [];
            for ($d = 1; $d <= 8; $d++) {
                $items[] = [
                    'type' => 'file',
                    'name' => sprintf('grid402_daily_202611%02d_063000.g402bak', $d),
                    'path' => sprintf('storage/grid402_daily_202611%02d_063000.g402bak', $d),
                    'sha' => 'sha_' . $d,
                ];
            }
            return ['status' => 200, 'body' => json_encode($items), 'error' => ''];
        }
        if ($method === 'DELETE' && str_contains($url, 'api.github.com/repos/oliveiratc/grid402-backups/contents/')) {
            $ghDeleted[] = basename((string) parse_url($url, PHP_URL_PATH));
            return ['status' => 200, 'body' => json_encode(['commit' => ['sha' => 'del']]), 'error' => ''];
        }
        return ['status' => 500, 'body' => 'unexpected', 'error' => ''];
    };

    $resFreeOk = grid402_run_backup([
        'storage_dir' => $storageDir,
        'backup_dir' => $backupDir,
        'encryption_key' => $validKeyHex,
        'now' => new DateTimeImmutable('2026-12-03T06:30:00Z'),
        'telegram_config' => [
            'GRID402_BACKUP_TELEGRAM_ENABLED' => 'true',
            'GRID402_BACKUP_TELEGRAM_BOT_TOKEN' => '123456:ABC_mock_tg_token',
            'GRID402_BACKUP_TELEGRAM_CHAT_ID' => '999888777',
        ],
        'github_config' => [
            'GRID402_BACKUP_GITHUB_REPO' => 'oliveiratc/grid402-backups',
            'GRID402_BACKUP_GITHUB_TOKEN' => 'github_pat_mock_secret_token_12345',
            'GRID402_BACKUP_GITHUB_BRANCH' => 'main',
            'GRID402_BACKUP_GITHUB_PREFIX' => 'storage',
        ],
        'gcs_config' => ['GRID402_BACKUP_GCS_BUCKET' => ''],
        'http_transport' => $mockFreeTransport,
        'notify' => false,
    ]);
    bkp_assert('Backup gratuito dual (TG + GitHub) deve retornar ok', $resFreeOk['status'] === 'ok');
    bkp_assert('telegram_ok deve ser true', $resFreeOk['telegram_ok'] === true);
    bkp_assert('github_ok deve ser true', $resFreeOk['github_ok'] === true);
    bkp_assert('Telegram sendDocument deve enviar multipart com arquivo .g402bak', $tgCaptured !== null && str_contains($tgCaptured['body'], '.g402bak') && str_contains($tgCaptured['body'], 'G402BAK1'));
    bkp_assert('GitHub GFS deve deletar o 8º diário mais antigo', count($ghDeleted) === 1 && str_contains($ghDeleted[0], '20261101'));

    // Falha parcial: Telegram OK + GitHub falha vazando token no erro bruto -> deve ser redigido
    $mockPartialFail = function (string $method, string $url): array {
        if (str_contains($url, 'api.telegram.org/bot')) {
            return ['status' => 200, 'body' => json_encode(['ok' => true]), 'error' => ''];
        }
        return ['status' => 500, 'body' => 'err', 'error' => 'failed with github_pat_leak_999 and bot12345:SECRET_TG'];
    };
    $resPartial = grid402_run_backup([
        'storage_dir' => $storageDir,
        'backup_dir' => $backupDir,
        'encryption_key' => $validKeyHex,
        'now' => new DateTimeImmutable('2026-12-04T06:30:00Z'),
        'telegram_config' => [
            'GRID402_BACKUP_TELEGRAM_ENABLED' => 'true',
            'GRID402_BACKUP_TELEGRAM_BOT_TOKEN' => '123456:ABC_mock_tg_token',
            'GRID402_BACKUP_TELEGRAM_CHAT_ID' => '999888777',
        ],
        'github_config' => [
            'GRID402_BACKUP_GITHUB_REPO' => 'oliveiratc/grid402-backups',
            'GRID402_BACKUP_GITHUB_TOKEN' => 'github_pat_leak_999',
        ],
        'gcs_config' => ['GRID402_BACKUP_GCS_BUCKET' => ''],
        'http_transport' => $mockPartialFail,
        'notify' => false,
    ]);
    bkp_assert('Falha parcial no GitHub deve retornar degraded', $resPartial['status'] === 'degraded');
    bkp_assert('telegram_ok deve continuar true na falha parcial do GitHub', $resPartial['telegram_ok'] === true);
    bkp_assert('github_ok deve ser false', $resPartial['github_ok'] === false);
    bkp_assert('Tokens Telegram e GitHub devem ser redigidos no erro', !str_contains($resPartial['error'], 'github_pat_leak_999') && !str_contains($resPartial['error'], 'SECRET_TG'));
    echo "OK!\n";

    // --- 7. Frescor > 28h e sanitização no /admin ---
    echo "[7/8] Testando checagem de frescor (> 28h) e sanitização de status... ";
    $healthFresh = grid402_get_backup_health($storageDir, new DateTimeImmutable('2026-12-04T12:30:00Z'), false);
    bkp_assert('Com 6h não deve estar stale', $healthFresh['is_stale'] === false);

    $healthStale = grid402_get_backup_health($storageDir, new DateTimeImmutable('2026-12-05T12:00:00Z'), false);
    bkp_assert('Com > 28h deve estar stale', $healthStale['is_stale'] === true);
    bkp_assert('Status efetivo deve virar stale', $healthStale['status'] === 'stale');
    $jsonHealth = (string) json_encode($healthStale);
    bkp_assert('Resumo não deve vazar caminho completo de disco', !str_contains($jsonHealth, $tmpRoot));
    echo "OK!\n";

    // --- 8. Script CLI restore_backup.php (--dry-run e --force com pré-restore) ---
    echo "[8/8] Testando scripts/restore_backup.php (--dry-run e --force)... ";
    mkdir($restoreDir, 0755, true);
    file_put_contents($restoreDir . '/metrics.json', json_encode(['total_revenue_usdc' => 0.0]));

    $restoreScript = realpath(__DIR__ . '/../scripts/restore_backup.php');
    $cmdDry = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg((string) $restoreScript)
        . ' --file=' . escapeshellarg($artifactPath)
        . ' --target=' . escapeshellarg($restoreDir)
        . ' --key=' . escapeshellarg($validKeyHex)
        . ' --dry-run';
    exec($cmdDry, $dryOut, $dryCode);
    bkp_assert('--dry-run deve retornar código 0', $dryCode === 0);
    $stillOld = json_decode((string) file_get_contents($restoreDir . '/metrics.json'), true);
    bkp_assert('--dry-run não deve modificar arquivo no destino', (float) ($stillOld['total_revenue_usdc'] ?? -1) === 0.0);

    $cmdForce = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg((string) $restoreScript)
        . ' --file=' . escapeshellarg($artifactPath)
        . ' --target=' . escapeshellarg($restoreDir)
        . ' --key=' . escapeshellarg($validKeyHex)
        . ' --force';
    exec($cmdForce, $forceOut, $forceCode);
    bkp_assert('--force deve retornar código 0', $forceCode === 0);

    $restoredMetrics = json_decode((string) file_get_contents($restoreDir . '/metrics.json'), true);
    bkp_assert('--force deve restaurar metrics.json fielmente', (float) ($restoredMetrics['total_revenue_usdc'] ?? 0) === 12.5);
    $restoredPass = json_decode((string) file_get_contents($restoreDir . '/session_passes.json'), true);
    bkp_assert('--force deve restaurar session_passes.json fielmente', (int) ($restoredPass['passes']['p1']['credits'] ?? 0) === 42);

    $preRestoreFolders = glob($tmpRoot . '/grid402_backups/pre_restore_*') ?: [];
    bkp_assert('Snapshot pré-restore deve ter sido criado antes de sobrescrever', count($preRestoreFolders) === 1 && is_file($preRestoreFolders[0] . '/metrics.json'));
    echo "OK!\n";

    echo "=== Todos os testes de Backup Zero-DB PASSARAM! ===\n";
} finally {
    bkp_rrmdir($tmpRoot);
}
