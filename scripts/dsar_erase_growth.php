<?php
/**
 * Grid402 // CLI DSAR - Eliminação / Anonimização de Dados de Builder (/growth)
 *
 * Uso:
 *   php scripts/dsar_erase_growth.php --identifier=email@exemplo.com
 *   php scripts/dsar_erase_growth.php bld_1234567890abcdef
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Acesso restrito ao CLI.\n");
}

define('GRID402_EXEC', true);

require_once dirname(__DIR__) . '/public_html/config.php';
require_once dirname(__DIR__) . '/public_html/growth.php';

$identifier = '';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--identifier=')) {
        $identifier = trim(substr($arg, strlen('--identifier=')));
        break;
    }
    if (!str_starts_with($arg, '--') && $identifier === '') {
        $identifier = trim($arg);
    }
}

if ($identifier === '') {
    fwrite(STDERR, "Uso: php scripts/dsar_erase_growth.php --identifier=<email|builder_id|slug>\n");
    exit(1);
}

$res = grid402_growth_delete_builder_pii($identifier);
echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit(!empty($res['ok']) ? 0 : 1);
