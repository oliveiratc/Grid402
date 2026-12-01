<?php
/**
 * Grid402 // Utilitário CLI de Restauração Segura de Backups (.g402bak)
 *
 * Uso:
 *   php scripts/restore_backup.php --file=<caminho.g402bak> --dry-run
 *   php scripts/restore_backup.php --file=<caminho.g402bak> --force [--target=<dir>]
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este script deve ser executado apenas via CLI.\n");
}

define('GRID402_EXEC', true);

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/public_html/config.php';
require_once $projectRoot . '/public_html/services/backup_manager.php';

$opts = getopt('', ['file:', 'dry-run', 'force', 'target::', 'key::', 'help']);
if ($opts === false || isset($opts['help']) || empty($opts['file'])) {
    echo "Uso:\n";
    echo "  php scripts/restore_backup.php --file=<caminho.g402bak> --dry-run [--key=<chave>]\n";
    echo "  php scripts/restore_backup.php --file=<caminho.g402bak> --force [--target=<dir>] [--key=<chave>]\n";
    exit(isset($opts['help']) ? 0 : 1);
}

$backupFile = trim((string) $opts['file']);
$dryRun = array_key_exists('dry-run', $opts);
$force = array_key_exists('force', $opts);
$targetDir = !empty($opts['target'])
    ? rtrim(trim((string) $opts['target']), '/\\')
    : grid402_backup_resolve_storage_dir();
$rawKeyOverride = array_key_exists('key', $opts) ? (string) $opts['key'] : null;

if (!is_file($backupFile) || !is_readable($backupFile)) {
    fwrite(STDERR, "[ERRO] Arquivo de backup não encontrado ou ilegível.\n");
    exit(1);
}

try {
    $binaryKey = grid402_backup_parse_encryption_key($rawKeyOverride);
    $encryptedBytes = file_get_contents($backupFile);
    if (!is_string($encryptedBytes)) {
        throw new RuntimeException('Falha ao ler arquivo de backup.');
    }

    $decoded = grid402_backup_decrypt_and_verify($encryptedBytes, $binaryKey);
    $manifest = $decoded['manifest'];
    $files = $decoded['files'];

    echo "=== Validação AES-256-GCM + SHA-256 OK ===\n";
    echo "Criado em : " . ($manifest['created_at'] ?? 'desconhecido') . "\n";
    echo "Arquivos  : " . count($files) . "\n";
    foreach ($files as $name => $content) {
        echo "  [OK] {$name} (" . strlen($content) . " bytes)\n";
    }

    if ($dryRun) {
        echo "Modo --dry-run ativo: nenhum arquivo no destino foi alterado.\n";
        exit(0);
    }

    if (!$force) {
        fwrite(STDERR, "[AVISO] Especifique --dry-run para validar ou --force para restaurar no destino.\n");
        exit(2);
    }

    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
        throw new RuntimeException('Não foi possível criar o diretório de destino.');
    }

    // Snapshot pré-restore automático antes de sobrescrever qualquer arquivo
    $preRestoreBase = !grid402_backup_is_inside_public_html($targetDir)
        ? dirname($targetDir) . DIRECTORY_SEPARATOR . 'grid402_backups'
        : $targetDir . DIRECTORY_SEPARATOR . 'backups';
    $preRestoreDir = $preRestoreBase . DIRECTORY_SEPARATOR . 'pre_restore_' . gmdate('Ymd_His');

    $backedUpCount = 0;
    foreach (array_keys($files) as $name) {
        $existingPath = $targetDir . DIRECTORY_SEPARATOR . $name;
        if (is_file($existingPath)) {
            if (!is_dir($preRestoreDir) && !@mkdir($preRestoreDir, 0700, true)) {
                throw new RuntimeException('Não foi possível criar diretório de snapshot pré-restore.');
            }
            $existingRaw = @file_get_contents($existingPath);
            if (is_string($existingRaw)) {
                if (!grid402_backup_write_atomic($preRestoreDir . DIRECTORY_SEPARATOR . $name, $existingRaw)) {
                    throw new RuntimeException('Falha ao salvar pré-restore de: ' . $name);
                }
                $backedUpCount++;
            }
        }
    }

    if ($backedUpCount > 0 && grid402_backup_is_inside_public_html($preRestoreBase)) {
        grid402_backup_ensure_htaccess($preRestoreBase);
    }

    $restoredCount = 0;
    foreach ($files as $name => $content) {
        $destPath = $targetDir . DIRECTORY_SEPARATOR . $name;
        if (!grid402_backup_write_atomic($destPath, $content)) {
            throw new RuntimeException('Falha ao gravar arquivo restaurado: ' . $name);
        }
        $restoredCount++;
    }

    echo "Pré-restore salvo ({$backedUpCount} arquivo(s) preservado(s)).\n";
    echo "Restauração concluída com sucesso: {$restoredCount} arquivo(s) restaurado(s).\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[ERRO] " . $e->getMessage() . "\n");
    exit(1);
}
