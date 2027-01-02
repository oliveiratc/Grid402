<?php
/**
 * Grid402 - Micro-serviço BCB Quadro Geral de Proibidos (QGP) e Inabilitados (QGI) — Entity-Only
 * Endpoint: GET /api/v1/bcb-proibidos?cnpj=...
 *
 * Fonte oficial: API OData Olinda do Banco Central do Brasil (Gepad_QuadrosGeraisInternet).
 * Política estrita Zero-PII: descarta 100% dos registros de Pessoa Física (CPF),
 * persistindo e retornando exclusivamente registros de Pessoa Jurídica (CNPJ 14 dígitos válidos).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/cnpj.php';
require_once __DIR__ . '/cgu_index.php';

function grid402_bcb_proibidos_index_file(?string $indexDir = null): string {
    return grid402_cgu_index_dir($indexDir) . '/bcb_proibidos_index.json';
}

function grid402_bcb_proibidos_odata_base(): string {
    return rtrim((string) grid402_env(
        'GRID402_BCB_QGP_ODATA_BASE',
        'https://olinda.bcb.gov.br/olinda/servico/Gepad_QuadrosGeraisInternet/versao/v1/odata'
    ), '/');
}

function grid402_bcb_proibidos_max_age_seconds(): int {
    return max(3600, (int) grid402_env('GRID402_BCB_QGP_MAX_AGE_SECONDS', '86400')); // 24h
}

function grid402_bcb_proibidos_stale_max_age_seconds(): int {
    return max(86400, (int) grid402_env('GRID402_BCB_QGP_STALE_MAX_AGE_SECONDS', '604800')); // 7d
}

/**
 * Executa HTTP GET contra Olinda BCB com suporte a transporte mockado offline.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_bcb_proibidos_http_get(string $url, int $timeoutSec = 8): array {
    $transport = $GLOBALS['grid402_bcb_proibidos_http_transport'] ?? null;
    if (is_callable($transport)) {
        return $transport($url, $timeoutSec);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'Grid402-BCB-Compliance/1.0 (+https://grid402.online)',
        CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
        CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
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
 * Extrai documento CNPJ válido (14 dígitos) de um registro Olinda BCB; retorna null para PF/CPF ou inválido.
 */
function grid402_bcb_proibidos_extract_pj_cnpj(array $row): ?string {
    $candidates = [
        $row['CPF_CNPJ'] ?? null,
        $row['CNPJ'] ?? null,
        $row['Cnpj'] ?? null,
        $row['cnpj'] ?? null,
        $row['CNPJ_CPF'] ?? null,
        $row['CpfCnpj'] ?? null,
        $row['cpfCnpj'] ?? null,
        $row['Documento'] ?? null,
        $row['documento'] ?? null,
    ];
    foreach ($candidates as $val) {
        if ($val === null || $val === '') {
            continue;
        }
        $raw = (string) $val;
        // Se contiver máscara típica de CPF (***.123.456-**) ou menos de 14 dígitos, rejeita
        if (str_contains($raw, '*')) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if (strlen($digits) === 14 && grid402_validate_cnpj_digits($digits)) {
            return $digits;
        }
    }
    return null;
}

/**
 * Processa um quadro OData Olinda (QGP ou QGI) descartando 100% dos registros PF/CPF.
 *
 * @return array{ok:bool,by_cnpj:array<string,array<int,array<string,mixed>>>,pj_rows:int,skipped_pf:int,error:?string}
 */
function grid402_bcb_proibidos_parse_odata_json(string $rawBody, string $boardCode): array {
    $decoded = @json_decode($rawBody, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'by_cnpj' => [], 'pj_rows' => 0, 'skipped_pf' => 0, 'error' => "Invalid JSON for {$boardCode}"];
    }

    $rows = isset($decoded['value']) && is_array($decoded['value']) ? $decoded['value'] : (array_is_list($decoded) ? $decoded : null);
    if ($rows === null) {
        return ['ok' => false, 'by_cnpj' => [], 'pj_rows' => 0, 'skipped_pf' => 0, 'error' => "Unexpected OData envelope for {$boardCode}"];
    }

    $byCnpj = [];
    $pjRows = 0;
    $skippedPf = 0;

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $tipoPessoa = strtoupper(trim((string) ($row['TipoPessoa'] ?? $row['tipoPessoa'] ?? '')));
        if ($tipoPessoa === 'F' || str_contains($tipoPessoa, 'FISICA')) {
            $skippedPf++;
            continue;
        }

        $cnpj = grid402_bcb_proibidos_extract_pj_cnpj($row);
        if ($cnpj === null) {
            $skippedPf++;
            continue;
        }

        $entry = [
            'board' => $boardCode,
            'legal_name' => trim((string) ($row['Nome'] ?? $row['nome'] ?? $row['RazaoSocial'] ?? '')),
            'penalty' => trim((string) ($row['Penalidade'] ?? $row['penalidade'] ?? $row['TipoPenalidade'] ?? ($boardCode === 'QGP' ? 'Proibição de atuar' : 'Inabilitação'))),
            'process_number' => trim((string) ($row['PAS'] ?? $row['NumeroProcesso'] ?? $row['Processo'] ?? $row['numeroProcesso'] ?? '')),
            'start_date' => ($v = trim((string) ($row['Inicio_do_cumprimento'] ?? $row['DataInicioCumprimento'] ?? $row['DataInicio'] ?? $row['dataInicio'] ?? ''))) !== '' ? $v : null,
            'end_date' => ($v = trim((string) ($row['Prazo_final_penalidade'] ?? $row['DataFimCumprimento'] ?? $row['DataFim'] ?? $row['dataFim'] ?? ''))) !== '' ? $v : null,
            'duration_years' => $row['Prazo_em_anos'] ?? $row['PrazoAnos'] ?? null,
        ];

        $byCnpj[$cnpj][] = $entry;
        $pjRows++;
    }

    return ['ok' => true, 'by_cnpj' => $byCnpj, 'pj_rows' => $pjRows, 'skipped_pf' => $skippedPf, 'error' => null];
}

/**
 * Sincroniza QGP e QGI oficiais do BCB em bcb_proibidos_index.json (Entity-Only, atômico).
 *
 * @return array<string,mixed>
 */
function grid402_bcb_proibidos_sync_index(?string $outputDir = null, int $timeoutSec = 8): array {
    $base = grid402_bcb_proibidos_odata_base();
    $destFile = grid402_bcb_proibidos_index_file($outputDir);
    $amp = chr(38);

    $feeds = [
        'QGP' => "{$base}/QuadroGeralProibidos?" . '$format=json' . $amp . '$top=10000',
        'QGI' => "{$base}/QuadroGeralInabilitados?" . '$format=json' . $amp . '$top=10000',
    ];

    $merged = [];
    $totalPj = 0;
    $skippedPf = 0;
    $okFeeds = 0;
    $errors = [];

    foreach ($feeds as $board => $url) {
        $resp = grid402_bcb_proibidos_http_get($url, $timeoutSec);
        if (empty($resp['ok'])) {
            $errors[$board] = (string) ($resp['error'] ?? "HTTP failure on {$board}");
            continue;
        }
        $parsed = grid402_bcb_proibidos_parse_odata_json((string) $resp['body'], $board);
        if (empty($parsed['ok'])) {
            $errors[$board] = (string) ($parsed['error'] ?? "Parse failure on {$board}");
            continue;
        }
        $okFeeds++;
        $totalPj += $parsed['pj_rows'];
        $skippedPf += $parsed['skipped_pf'];
        foreach ($parsed['by_cnpj'] as $cnpj => $rows) {
            if (!isset($merged[$cnpj])) {
                $merged[$cnpj] = [];
            }
            $merged[$cnpj] = array_merge($merged[$cnpj], $rows);
        }
    }

    if ($okFeeds === 0) {
        return [
            'ok' => false,
            'status' => 'all_feeds_failed',
            'errors' => $errors,
            'preserved_previous' => is_file($destFile),
        ];
    }

    $now = time();
    $payload = [
        'schema_version' => 1,
        'source' => 'Banco Central do Brasil (Olinda OData Gepad_QuadrosGeraisInternet)',
        'individuals_excluded' => true,
        'boards_synced' => array_keys(array_diff_key($feeds, $errors)),
        'boards_failed' => $errors,
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
        'updated_ts' => $now,
        'counts' => [
            'total_cnpjs' => count($merged),
            'pj_rows' => $totalPj,
            'skipped_pf' => $skippedPf,
        ],
        'by_cnpj' => $merged,
    ];

    if (!grid402_atomic_write($destFile, $payload)) {
        return [
            'ok' => false,
            'status' => 'write_failed',
            'errors' => ['write' => 'Failed to persist bcb_proibidos_index.json'],
            'preserved_previous' => is_file($destFile),
        ];
    }

    return [
        'ok' => true,
        'status' => empty($errors) ? 'synced' : 'partial',
        'index_file' => $destFile,
        'counts' => $payload['counts'],
        'boards_failed' => $errors,
        'index' => $payload,
    ];
}

/**
 * Ingestão autenticada de snapshot OData QGP/QGI (Entity-Only, re-filtragem obrigatória server-side).
 *
 * Aceita payload no formato:
 *   { "QGP": [...], "QGI": [...], "skipped_pf_upstream": 123, "source_note": "..." }
 * (ou envelopes OData {"value": [...]} em cada chave).
 *
 * @return array<string,mixed>
 */
function grid402_bcb_proibidos_ingest_snapshot(array $boardsPayload, ?string $outputDir = null): array {
    $allowedBoards = ['QGP', 'QGI'];
    $merged = [];
    $boardsSynced = [];
    $totalPj = 0;
    $skippedPf = 0;

    foreach ($allowedBoards as $board) {
        if (!array_key_exists($board, $boardsPayload)) {
            continue;
        }
        $rawBoard = $boardsPayload[$board];
        if (!is_array($rawBoard)) {
            return [
                'ok' => false,
                'status' => 'invalid_board_payload',
                'error' => "Invalid array payload for {$board}",
            ];
        }
        $encoded = json_encode(isset($rawBoard['value']) ? $rawBoard : ['value' => $rawBoard], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)) {
            return [
                'ok' => false,
                'status' => 'encode_failed',
                'error' => "Failed to normalize JSON for {$board}",
            ];
        }
        $parsed = grid402_bcb_proibidos_parse_odata_json($encoded, $board);
        if (empty($parsed['ok'])) {
            return [
                'ok' => false,
                'status' => 'parse_failed',
                'error' => (string) ($parsed['error'] ?? "Parse failure on {$board}"),
            ];
        }
        $boardsSynced[] = $board;
        $totalPj += $parsed['pj_rows'];
        $skippedPf += $parsed['skipped_pf'];
        foreach ($parsed['by_cnpj'] as $cnpj => $rows) {
            if (!isset($merged[$cnpj])) {
                $merged[$cnpj] = [];
            }
            $merged[$cnpj] = array_merge($merged[$cnpj], $rows);
        }
    }

    if (empty($boardsSynced)) {
        return [
            'ok' => false,
            'status' => 'empty_boards',
            'error' => 'Provide at least one board key: QGP or QGI.',
        ];
    }

    $upstreamSkipped = max(0, (int) ($boardsPayload['skipped_pf_upstream'] ?? 0));
    $destFile = grid402_bcb_proibidos_index_file($outputDir);
    $now = time();
    $payload = [
        'schema_version' => 1,
        'source' => 'Banco Central do Brasil (Olinda OData Gepad_QuadrosGeraisInternet — synced snapshot)',
        'individuals_excluded' => true,
        'boards_synced' => $boardsSynced,
        'boards_failed' => [],
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
        'updated_ts' => $now,
        'counts' => [
            'total_cnpjs' => count($merged),
            'pj_rows' => $totalPj,
            'skipped_pf' => $skippedPf + $upstreamSkipped,
        ],
        'by_cnpj' => $merged,
    ];

    if (!grid402_atomic_write($destFile, $payload)) {
        return [
            'ok' => false,
            'status' => 'write_failed',
            'error' => 'Failed to persist bcb_proibidos_index.json',
            'preserved_previous' => is_file($destFile),
        ];
    }

    grid402_bcb_proibidos_load_index(null, true);

    return [
        'ok' => true,
        'status' => 'synced',
        'boards_synced' => $boardsSynced,
        'updated_at' => $payload['updated_at'],
        'counts' => $payload['counts'],
        'index_file' => $destFile,
    ];
}

/**
 * Carrega índice local BCB QGP/QGI em memória por processo (invalidado por mtime/size).
 *
 * @return array<string,mixed>|null
 */
function grid402_bcb_proibidos_load_index(?string $indexDir = null, bool $reset = false): ?array {
    static $cache = [];
    if ($reset) {
        $cache = [];
        return null;
    }

    $file = grid402_bcb_proibidos_index_file($indexDir);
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
 * Consulta CNPJ (14 dígitos) nos quadros oficiais QGP e QGI do Banco Central (Entity-Only).
 */
function grid402_service_bcb_proibidos(string $cnpj, bool $bypassCache = false, ?string $indexDir = null, bool $allowBootstrap = true): array {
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
        $sync = grid402_bcb_proibidos_sync_index($indexDir, 6);
        if (!empty($sync['ok']) && isset($sync['index'])) {
            $index = $sync['index'];
            $sourceMode = empty($sync['boards_failed']) ? 'live_odata_sync' : 'live_odata_partial';
            $cached = false;
        }
    }

    if ($index === null) {
        $loaded = grid402_bcb_proibidos_load_index($indexDir);
        if (is_array($loaded)) {
            $updatedTs = isset($loaded['updated_ts']) ? (int) $loaded['updated_ts'] : 0;
            $age = $updatedTs > 0 ? max(0, time() - $updatedTs) : PHP_INT_MAX;
            if ($age <= grid402_bcb_proibidos_max_age_seconds()) {
                $index = $loaded;
            } elseif ($age <= grid402_bcb_proibidos_stale_max_age_seconds()) {
                $index = $loaded;
                $isStale = true;
                $sourceMode = 'stale_local_index';
            }
        }
    }

    if ($index === null && !$bypassCache && $allowBootstrap) {
        $sync = grid402_bcb_proibidos_sync_index($indexDir, 5);
        if (!empty($sync['ok']) && isset($sync['index'])) {
            $index = $sync['index'];
            $sourceMode = empty($sync['boards_failed']) ? 'bootstrap_odata_sync' : 'bootstrap_odata_partial';
            $cached = false;
        }
    }

    if (!is_array($index) || !isset($index['by_cnpj'])) {
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'message' => 'API Olinda do Banco Central (QGP/QGI) temporariamente indisponível. Nenhum crédito foi cobrado.',
            'code' => 503,
            'cadastros_status' => ['bcb_proibidos' => 'UNAVAILABLE'],
        ];
    }

    $records = $index['by_cnpj'][$clean] ?? [];
    $records = is_array($records) ? array_values($records) : [];
    $found = count($records) > 0;

    return [
        'success' => true,
        'schema_version' => 1,
        'service' => 'bcb-proibidos',
        'cnpj' => grid402_format_cnpj($clean),
        'cnpj_raw' => $clean,
        'found' => $found,
        'total_records' => count($records),
        'records' => $records,
        'boards_consulted' => $index['boards_synced'] ?? ['QGP', 'QGI'],
        'cadastros_status' => [
            'bcb_proibidos' => $found ? 'HIT' : 'CLEAN',
        ],
        'individuals_excluded' => true,
        'skipped_pf' => (int) ($index['counts']['skipped_pf'] ?? 0),
        'data_as_of' => (string) ($index['updated_at'] ?? $checkedAt),
        'source_mode' => $sourceMode,
        'source_category' => 'official_open_data',
        'fonte_oficial' => 'Banco Central do Brasil (Olinda OData — QGP e QGI, Entity-Only)',
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
        'data_protection_compliance' => 'LGPD Art. 1º (Entity-Only — CPFs/Pessoas Físicas descartados na origem)',
        'cached' => $cached,
        'stale' => $isStale,
        'checked_at' => $checkedAt,
    ];
}

/**
 * Teaser HTTP 402 estático para /api/v1/bcb-proibidos.
 */
function grid402_teaser_bcb_proibidos(string $cnpj): array {
    $clean = preg_replace('/\D/', '', trim($cnpj)) ?? '';
    return [
        'preview' => [
            'cnpj' => strlen($clean) === 14 ? grid402_format_cnpj($clean) : $cnpj,
            'base_oficial' => 'Banco Central do Brasil (Olinda QGP/QGI)',
            'escopo' => 'Penalidades PJ (CPFs descartados na origem)',
        ],
        'locked_fields' => ['found', 'total_records', 'records', 'cadastros_status', 'skipped_pf', '_oracle_proof'],
    ];
}
