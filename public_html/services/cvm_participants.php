<?php
/**
 * Grid402 - Micro-serviço CVM Participantes / Companhias Abertas (Entity-Only / Zero-PII)
 * Endpoint: GET /api/v1/cvm-participants?cnpj=...
 *
 * Fonte oficial: Portal de Dados Abertos da CVM (https://dados.cvm.gov.br/dados/CIA_ABERTA/CAD/DADOS/cad_cia_aberta.csv)
 * Delimitador ';', codificação latin-1 convertida para UTF-8, índice local atômico Zero-DB.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/cnpj.php';
require_once __DIR__ . '/cgu_index.php';

function grid402_cvm_index_file(?string $indexDir = null): string {
    return grid402_cgu_index_dir($indexDir) . '/cvm_participants_index.json';
}

function grid402_cvm_csv_url(): string {
    return (string) grid402_env(
        'GRID402_CVM_CIA_ABERTA_URL',
        'https://dados.cvm.gov.br/dados/CIA_ABERTA/CAD/DADOS/cad_cia_aberta.csv'
    );
}

function grid402_cvm_max_age_seconds(): int {
    return max(3600, (int) grid402_env('GRID402_CVM_MAX_AGE_SECONDS', '172800')); // 48h
}

function grid402_cvm_stale_max_age_seconds(): int {
    return max(86400, (int) grid402_env('GRID402_CVM_STALE_MAX_AGE_SECONDS', '604800')); // 7d
}

/**
 * Converte string latin-1/ISO-8859-1 para UTF-8 sem depender de mbstring.
 */
function grid402_cvm_to_utf8(string $text): string {
    if ($text === '') {
        return '';
    }
    if (preg_match('//u', $text) === 1) {
        return $text;
    }
    if (function_exists('iconv')) {
        $converted = @iconv('ISO-8859-1', 'UTF-8//IGNORE', $text);
        if (is_string($converted) && $converted !== '') {
            return $converted;
        }
    }
    // Fallback ISO-8859-1 -> UTF-8 puro em PHP
    $out = '';
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        $byte = ord($text[$i]);
        if ($byte < 0x80) {
            $out .= chr($byte);
        } else {
            $out .= chr(0xC0 | ($byte >> 6)) . chr(0x80 | ($byte & 0x3F));
        }
    }
    return $out;
}

/**
 * Faz HTTP GET do CSV oficial da CVM (suporta mock offline via $GLOBALS['grid402_cvm_http_transport']).
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_cvm_http_get(string $url, int $timeoutSec = 10): array {
    $transport = $GLOBALS['grid402_cvm_http_transport'] ?? null;
    if (is_callable($transport)) {
        return $transport($url, $timeoutSec);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_USERAGENT => 'Grid402-CVM-Sync/1.0 (+https://grid402.online)',
        CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
        CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        'ok' => ($status >= 200 && $status < 300 && is_string($raw) && $raw !== ''),
        'status' => $status,
        'body' => is_string($raw) ? $raw : '',
        'error' => $err !== '' ? $err : ($status !== 200 ? "HTTP {$status}" : null),
    ];
}

/**
 * Faz parse do CSV CVM (delimitador ';' ou ',', latin-1 -> UTF-8) filtrando apenas CNPJs PJ válidos.
 *
 * @return array{by_cnpj:array<string,array<string,mixed>>,total_cnpjs:int,skipped_invalid:int}
 */
function grid402_cvm_parse_csv_content(string $csvContent): array {
    $fp = fopen('php://temp', 'r+');
    if ($fp === false) {
        throw new RuntimeException('Falha ao abrir buffer temporário CSV CVM.');
    }

    fwrite($fp, $csvContent);
    rewind($fp);

    $byCnpj = [];
    $skippedInvalid = 0;

    try {
        $firstLine = fgets($fp);
        if ($firstLine === false) {
            return ['by_cnpj' => [], 'total_cnpjs' => 0, 'skipped_invalid' => 0];
        }
        $firstLine = ltrim($firstLine, "\xEF\xBB\xBF");
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
        rewind($fp);

        $headers = fgetcsv($fp, 0, $delimiter, '"', '\\');
        if (!is_array($headers)) {
            return ['by_cnpj' => [], 'total_cnpjs' => 0, 'skipped_invalid' => 0];
        }

        $colMap = [];
        foreach ($headers as $idx => $h) {
            $norm = strtoupper(trim(ltrim(grid402_cvm_to_utf8((string) $h), "\xEF\xBB\xBF")));
            $colMap[$norm] = (int) $idx;
        }

        $cnpjIdx = $colMap['CNPJ_CIA'] ?? $colMap['CNPJ'] ?? null;
        if ($cnpjIdx === null) {
            throw new RuntimeException('CSV CVM sem coluna CNPJ_CIA/CNPJ.');
        }

        $getCol = static function (array $row, array $candidates) use ($colMap): string {
            foreach ($candidates as $cand) {
                if (isset($colMap[$cand]) && isset($row[$colMap[$cand]])) {
                    return trim(grid402_cvm_to_utf8((string) $row[$colMap[$cand]]));
                }
            }
            return '';
        };

        while (($row = fgetcsv($fp, 0, $delimiter, '"', '\\')) !== false) {
            if (!is_array($row) || !isset($row[$cnpjIdx])) {
                continue;
            }
            $digits = preg_replace('/\D/', '', (string) $row[$cnpjIdx]) ?? '';
            if (strlen($digits) !== 14 || !grid402_validate_cnpj_digits($digits)) {
                if ($digits !== '') {
                    $skippedInvalid++;
                }
                continue;
            }

            $record = [
                'registry_type' => 'CIA_ABERTA',
                'cnpj' => grid402_format_cnpj($digits),
                'legal_name' => $getCol($row, ['DENOM_SOCIAL', 'RAZAO_SOCIAL', 'NOME']),
                'trade_name' => $getCol($row, ['DENOM_COMERC', 'NOME_FANTASIA']),
                'cvm_code' => $getCol($row, ['CD_CVM', 'CODIGO_CVM']),
                'situation' => $getCol($row, ['SIT', 'SITUACAO']),
                'category' => $getCol($row, ['CATEG_REG', 'CATEGORIA']),
                'issuer_type' => $getCol($row, ['TP_MERC', 'TP_EMISSOR']),
                'registration_date' => $getCol($row, ['DT_REG', 'DATA_REGISTRO']),
                'cancellation_date' => $getCol($row, ['DT_CANCEL']) ?: null,
                'sector' => $getCol($row, ['SETOR_ATIV', 'SETOR']) ?: null,
            ];

            // Prefere registro ATIVO caso o mesmo CNPJ apareça mais de uma vez
            if (!isset($byCnpj[$digits]) || strtoupper($record['situation']) === 'ATIVO') {
                $byCnpj[$digits] = $record;
            }
        }
    } finally {
        fclose($fp);
    }

    return [
        'by_cnpj' => $byCnpj,
        'total_cnpjs' => count($byCnpj),
        'skipped_invalid' => $skippedInvalid,
    ];
}

/**
 * Sincroniza índice local de participantes PJ da CVM a partir do CSV oficial.
 *
 * @return array<string,mixed>
 */
function grid402_cvm_sync_index(?string $url = null, ?string $outputDir = null, int $timeoutSec = 10): array {
    $csvUrl = trim((string) ($url ?? grid402_cvm_csv_url()));
    $destFile = grid402_cvm_index_file($outputDir);

    $resp = grid402_cvm_http_get($csvUrl, $timeoutSec);
    if (empty($resp['ok'])) {
        return [
            'ok' => false,
            'status' => 'download_failed',
            'error' => (string) ($resp['error'] ?? 'CVM CSV download failed'),
            'preserved_previous' => is_file($destFile),
        ];
    }

    $body = (string) $resp['body'];
    $lowerHead = strtolower(ltrim(substr($body, 0, 256)));
    if (str_starts_with($lowerHead, '<!doctype') || str_starts_with($lowerHead, '<html')) {
        return [
            'ok' => false,
            'status' => 'invalid_content',
            'error' => 'CVM endpoint returned HTML instead of CSV',
            'preserved_previous' => is_file($destFile),
        ];
    }

    try {
        $parsed = grid402_cvm_parse_csv_content($body);
    } catch (Throwable $e) {
        return [
            'ok' => false,
            'status' => 'parse_failed',
            'error' => $e->getMessage(),
            'preserved_previous' => is_file($destFile),
        ];
    }

    if ($parsed['total_cnpjs'] === 0) {
        return [
            'ok' => false,
            'status' => 'empty_dataset',
            'error' => 'CVM CSV produced zero valid PJ records',
            'preserved_previous' => is_file($destFile),
        ];
    }

    $now = time();
    $payload = [
        'schema_version' => 1,
        'source' => 'CVM Dados Abertos (cad_cia_aberta.csv)',
        'source_url' => $csvUrl,
        'dataset_as_of' => gmdate('Y-m-d', $now),
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
        'updated_ts' => $now,
        'counts' => [
            'total_cnpjs' => $parsed['total_cnpjs'],
            'skipped_invalid' => $parsed['skipped_invalid'],
        ],
        'by_cnpj' => $parsed['by_cnpj'],
    ];

    if (!grid402_atomic_write($destFile, $payload)) {
        return [
            'ok' => false,
            'status' => 'write_failed',
            'error' => 'Failed to persist cvm_participants_index.json',
            'preserved_previous' => is_file($destFile),
        ];
    }

    return [
        'ok' => true,
        'status' => 'synced',
        'index_file' => $destFile,
        'dataset_as_of' => $payload['dataset_as_of'],
        'counts' => $payload['counts'],
        'index' => $payload,
    ];
}

/**
 * Lê índice local CVM com cache em memória por processo (invalidado por mtime + size).
 *
 * @return array<string,mixed>|null
 */
function grid402_cvm_load_index(?string $indexDir = null, bool $reset = false): ?array {
    static $cache = [];
    if ($reset) {
        $cache = [];
        return null;
    }

    $file = grid402_cvm_index_file($indexDir);
    if (!is_file($file) || !is_readable($file)) {
        return null;
    }
    clearstatcache(true, $file);
    $key = $file . ':' . (@filemtime($file) ?: 0) . ':' . (@filesize($file) ?: 0);
    if (isset($cache[$key]) && is_array($cache[$key])) {
        return $cache[$key];
    }

    $raw = @file_get_contents($file);
    $decoded = is_string($raw) ? @json_decode($raw, true) : null;
    if (!is_array($decoded) || !isset($decoded['by_cnpj']) || !is_array($decoded['by_cnpj'])) {
        return null;
    }
    $cache = [$key => $decoded];
    return $decoded;
}

/**
 * Consulta CNPJ (14 dígitos) no cadastro de participantes PJ da CVM.
 */
function grid402_service_cvm_participants(string $cnpj, bool $bypassCache = false, ?string $indexDir = null, bool $allowBootstrap = true): array {
    $clean = preg_replace('/\D/', '', trim($cnpj)) ?? '';
    if (!grid402_validate_cnpj_digits($clean)) {
        return [
            'success' => false,
            'error' => 'InvalidCNPJ',
            'message' => 'O CNPJ informado é matematicamente inválido ou possui dígitos verificadores incorretos.',
            'cnpj' => $cnpj,
            'code' => 400,
        ];
    }

    $checkedAt = gmdate('Y-m-d\TH:i:s\Z');
    $index = null;
    $sourceMode = 'local_index';
    $isStale = false;
    $cached = true;

    if ($bypassCache) {
        $sync = grid402_cvm_sync_index(null, $indexDir, 6);
        if (!empty($sync['ok']) && isset($sync['index'])) {
            $index = $sync['index'];
            $sourceMode = 'live_csv_sync';
            $cached = false;
        }
    }

    if ($index === null) {
        $loaded = grid402_cvm_load_index($indexDir);
        if (is_array($loaded)) {
            $updatedTs = isset($loaded['updated_ts']) ? (int) $loaded['updated_ts'] : 0;
            $age = $updatedTs > 0 ? max(0, time() - $updatedTs) : PHP_INT_MAX;
            if ($age <= grid402_cvm_max_age_seconds()) {
                $index = $loaded;
            } elseif ($age <= grid402_cvm_stale_max_age_seconds()) {
                $index = $loaded;
                $isStale = true;
                $sourceMode = 'stale_local_index';
            }
        }
    }

    if ($index === null && !$bypassCache && $allowBootstrap) {
        // Tentativa pontual de bootstrap apenas se índice não existir
        $sync = grid402_cvm_sync_index(null, $indexDir, 5);
        if (!empty($sync['ok']) && isset($sync['index'])) {
            $index = $sync['index'];
            $sourceMode = 'bootstrap_csv_sync';
            $cached = false;
        }
    }

    if (!is_array($index) || !isset($index['by_cnpj'])) {
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'message' => 'Base de dados abertos da CVM temporariamente indisponível. Nenhum crédito foi cobrado.',
            'code' => 503,
            'cadastros_status' => ['cvm_participants' => 'UNAVAILABLE'],
        ];
    }

    $entry = $index['by_cnpj'][$clean] ?? null;
    $found = is_array($entry);

    return [
        'success' => true,
        'schema_version' => 1,
        'service' => 'cvm-participants',
        'cnpj' => grid402_format_cnpj($clean),
        'cnpj_raw' => $clean,
        'found' => $found,
        'registry_type' => $found ? (string) ($entry['registry_type'] ?? 'CIA_ABERTA') : null,
        'cvm_code' => $found ? (string) ($entry['cvm_code'] ?? '') : null,
        'legal_name' => $found ? (string) ($entry['legal_name'] ?? '') : null,
        'trade_name' => $found ? (string) ($entry['trade_name'] ?? '') : null,
        'situation' => $found ? (string) ($entry['situation'] ?? '') : null,
        'category' => $found ? (string) ($entry['category'] ?? '') : null,
        'issuer_type' => $found ? (string) ($entry['issuer_type'] ?? '') : null,
        'registration_date' => $found ? (string) ($entry['registration_date'] ?? '') : null,
        'cancellation_date' => $found ? ($entry['cancellation_date'] ?? null) : null,
        'sector' => $found ? ($entry['sector'] ?? null) : null,
        'cadastros_status' => [
            'cvm_participants' => $found ? 'REGISTERED' : 'NOT_FOUND',
        ],
        'dataset_as_of' => (string) ($index['dataset_as_of'] ?? substr((string) ($index['updated_at'] ?? $checkedAt), 0, 10)),
        'total_indexed_entities' => (int) ($index['counts']['total_cnpjs'] ?? count($index['by_cnpj'])),
        'source_mode' => $sourceMode,
        'source_category' => 'official_open_data',
        'fonte_oficial' => 'Comissão de Valores Mobiliários (CVM — Dados Abertos cad_cia_aberta.csv)',
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
        'data_protection_compliance' => 'LGPD Art. 1º (Entity-Only — exclusivamente Pessoa Jurídica regulada)',
        'cached' => $cached,
        'stale' => $isStale,
        'checked_at' => $checkedAt,
    ];
}

/**
 * Teaser HTTP 402 estático para /api/v1/cvm-participants.
 */
function grid402_teaser_cvm_participants(string $cnpj): array {
    $clean = preg_replace('/\D/', '', trim($cnpj)) ?? '';
    return [
        'preview' => [
            'cnpj' => strlen($clean) === 14 ? grid402_format_cnpj($clean) : $cnpj,
            'base_oficial' => 'CVM Dados Abertos (Companhias Abertas)',
            'escopo' => 'Cadastro regulado de Pessoa Jurídica',
        ],
        'locked_fields' => ['found', 'cvm_code', 'situation', 'category', 'registration_date', '_oracle_proof'],
    ];
}
