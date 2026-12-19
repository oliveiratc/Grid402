<?php
/**
 * Grid402 // Cron Diário de Backup Automático Zero-DB
 *
 * Uso (CLI / Hostinger Cron):
 *   /usr/bin/php /home/<usuario>/domains/grid402.online/public_html/cron/backup_storage.php
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Acesso direto proibido.');
}

define('GRID402_EXEC', true);

$publicHtml = dirname(__DIR__);
require_once $publicHtml . '/config.php';
require_once $publicHtml . '/x402.php';
require_once $publicHtml . '/services/admin_insights.php';
require_once $publicHtml . '/services/backup_manager.php';

$purgeSummary = function_exists('grid402_purge_expired_logs') ? grid402_purge_expired_logs(180) : null;
$result = grid402_run_backup();

$summary = [
    'status' => $result['status'],
    'artifact' => $result['artifact_name'],
    'tier' => $result['tier'],
    'files_count' => $result['files_count'],
    'size_bytes' => $result['size_bytes'],
    'local_ok' => $result['local_ok'],
    'telegram_configured' => $result['telegram_configured'],
    'telegram_ok' => $result['telegram_ok'],
    'github_configured' => $result['github_configured'],
    'github_ok' => $result['github_ok'],
    'gcs_configured' => $result['gcs_configured'],
    'gcs_ok' => $result['gcs_ok'],
    'log_purge' => $purgeSummary,
    'error' => $result['error'],
];

echo '[Grid402 Backup] ' . json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;

if ($result['status'] === 'ok') {
    exit(0);
}
if ($result['status'] === 'degraded') {
    exit(2);
}
exit(1);
