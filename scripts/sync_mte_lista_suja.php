<?php
/**
 * Script CLI: Sincroniza o índice local Zero-PII da Lista Suja do Trabalho Escravo (MTE).
 *
 * Uso:
 *   php scripts/sync_mte_lista_suja.php --from-file=/caminho/cadastro_de_empregadores.csv
 *   php scripts/sync_mte_lista_suja.php --url=https://www.gov.br/.../cadastro_de_empregadores.csv
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

define('GRID402_EXEC', true);
require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/mte_lista_suja_index.php';

$fromFile = null;
$url = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--from-file=')) {
        $fromFile = substr($arg, strlen('--from-file='));
    } elseif (str_starts_with($arg, '--url=')) {
        $url = substr($arg, strlen('--url='));
    }
}

if ($fromFile === null && $url === null) {
    fwrite(STDERR, "Uso: php scripts/sync_mte_lista_suja.php --from-file=<csv> | --url=<csv_url>\n");
    exit(1);
}

$csvContent = false;
$sourceRef = '';

if ($fromFile !== null) {
    if (!is_file($fromFile)) {
        fwrite(STDERR, "Arquivo nao encontrado: {$fromFile}\n");
        exit(1);
    }
    $csvContent = file_get_contents($fromFile);
    $sourceRef = 'local_csv:' . basename($fromFile);
} elseif ($url !== null) {
    if (!preg_match('#^https://#i', $url)) {
        fwrite(STDERR, "Apenas URLs HTTPS oficiais sao permitidas.\n");
        exit(1);
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_USERAGENT => 'Grid402-MTE-Sync/1.0 (+https://grid402.online)',
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false || $status < 200 || $status >= 400) {
        fwrite(STDERR, "Falha ao baixar CSV (HTTP {$status}): {$err}\n");
        exit(1);
    }
    $csvContent = (string) $raw;
    $sourceRef = $url;
}

if (!is_string($csvContent) || trim($csvContent) === '') {
    fwrite(STDERR, "CSV vazio ou ilegivel.\n");
    exit(1);
}

$parsed = grid402_mte_lista_suja_parse_csv($csvContent);
if ($parsed['cnpj_count'] === 0) {
    fwrite(STDERR, "Abortado: nenhum CNPJ valido encontrado no CSV (indice anterior preservado).\n");
    exit(1);
}

$indexPayload = [
    'schema_version' => 1,
    'registry' => 'LISTA_SUJA_MTE',
    'source' => 'Ministério do Trabalho e Emprego (MTE / SIT — Cadastro de Empregadores)',
    'source_ref' => $sourceRef,
    'data_as_of' => gmdate('Y-m-d\TH:i:s\Z'),
    'cnpj_count' => $parsed['cnpj_count'],
    'total_records' => $parsed['total_records'],
    'skipped_cpf_or_invalid' => $parsed['skipped_cpf_or_invalid'],
    'zero_pii' => true,
    'entries' => $parsed['entries'],
];

$targetPath = grid402_mte_lista_suja_index_path();
if (function_exists('grid402_atomic_write')) {
    grid402_atomic_write($targetPath, $indexPayload);
} else {
    $tmp = $targetPath . '.tmp.' . getmypid();
    file_put_contents($tmp, json_encode($indexPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    rename($tmp, $targetPath);
}

echo sprintf(
    "[Grid402 MTE Sync] Indice atualizado em %s: %d CNPJs (%d registros, %d CPFs/invalidos descartados).\n",
    $targetPath,
    $parsed['cnpj_count'],
    $parsed['total_records'],
    $parsed['skipped_cpf_or_invalid']
);
