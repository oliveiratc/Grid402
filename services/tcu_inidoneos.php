<?php
/**
 * Grid402 - Micro-serviço TCU Licitantes Inidôneos (Entity-Only / Zero-PII)
 * Endpoint: GET /api/v1/tcu-inidoneos?cnpj=...
 *
 * Fonte primária: sanções aplicadas pelo Tribunal de Contas da União (art. 46 da Lei 8.443/1992)
 * consolidadas no índice oficial CGU/CEIS (cgu_ceis_cnep_index.json), evitando bypass de WAF.
 * Suporta opcionalmente feed aberto configurado via GRID402_TCU_OPEN_DATA_URL (JSON/CSV Entity-Only).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/cnpj.php';
require_once __DIR__ . '/cgu_index.php';

/**
 * Remove acentos básicos para comparação determinística de nomes de órgão.
 */
function grid402_tcu_normalize_text(string $text): string {
    $map = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c',
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A',
        'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
        'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'Ç' => 'C',
    ];
    return strtoupper(trim(strtr($text, $map)));
}

/**
 * Verifica se um registro de sanção foi emitido pelo Tribunal de Contas da União (TCU).
 */
function grid402_tcu_is_tcu_record(array $record): bool {
    $orgao = grid402_tcu_normalize_text((string) ($record['orgao_sancionador'] ?? ''));
    $origem = grid402_tcu_normalize_text((string) ($record['cadastro'] ?? ''));
    if ($origem === 'TCU' || $origem === 'TCU_INIDONEOS') {
        return true;
    }
    if ($orgao === '') {
        return false;
    }
    if (str_contains($orgao, 'TRIBUNAL DE CONTAS DA UNIAO')) {
        return true;
    }
    return preg_match('/\bTCU\b/', $orgao) === 1;
}

/**
 * Caminho do índice opcional direto do TCU (quando GRID402_TCU_OPEN_DATA_URL é usado).
 */
function grid402_tcu_open_index_file(?string $indexDir = null): string {
    $dir = grid402_cgu_index_dir($indexDir);
    return $dir . '/tcu_inidoneos_index.json';
}

/**
 * Executa HTTP GET opcional do feed aberto TCU com suporte a mock offline.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_tcu_http_get(string $url, int $timeoutSec = 6): array {
    $transport = $GLOBALS['grid402_tcu_http_transport'] ?? null;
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
        CURLOPT_USERAGENT => 'Grid402-Compliance/2.0 (+https://grid402.online)',
        CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
        CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json,text/csv,*/*'],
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
 * Normaliza lista JSON aberta opcional do TCU em índice Entity-Only (descarta CPF/PF).
 *
 * @return array{ok:bool,index?:array<string,mixed>,error?:string}
 */
function grid402_tcu_sync_open_feed(?string $url = null, ?string $outputDir = null): array {
    $feedUrl = trim((string) ($url ?? grid402_env('GRID402_TCU_OPEN_DATA_URL', '')));
    if ($feedUrl === '') {
        return ['ok' => false, 'error' => 'GRID402_TCU_OPEN_DATA_URL not configured'];
    }

    $resp = grid402_tcu_http_get($feedUrl, 10);
    if (empty($resp['ok'])) {
        return ['ok' => false, 'error' => (string) ($resp['error'] ?? 'TCU open feed request failed')];
    }

    $decoded = @json_decode((string) $resp['body'], true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'TCU open feed did not return valid JSON array'];
    }
    $rows = isset($decoded['value']) && is_array($decoded['value']) ? $decoded['value'] : $decoded;

    $byCnpj = [];
    $skippedCpf = 0;
    $pjRows = 0;
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $rawDoc = (string) ($row['cnpj'] ?? $row['cpfCnpj'] ?? $row['cpf_cnpj'] ?? $row['documento'] ?? '');
        $digits = preg_replace('/\D/', '', $rawDoc) ?? '';
        if (strlen($digits) !== 14 || !grid402_validate_cnpj_digits($digits)) {
            if ($digits !== '') {
                $skippedCpf++;
            }
            continue;
        }
        $byCnpj[$digits][] = [
            'cadastro' => 'TCU_INIDONEOS',
            'orgao_sancionador' => (string) ($row['orgao'] ?? 'Tribunal de Contas da União'),
            'motivo' => (string) ($row['motivo'] ?? $row['tipo_sancao'] ?? 'Licitante inidôneo (art. 46 Lei 8.443/1992)'),
            'processo' => isset($row['processo']) ? (string) $row['processo'] : null,
            'data_inicio' => isset($row['data_inicio']) ? (string) $row['data_inicio'] : null,
            'data_fim' => isset($row['data_fim']) ? (string) $row['data_fim'] : null,
            'situacao' => (string) ($row['situacao'] ?? 'ATIVA'),
        ];
        $pjRows++;
    }

    $now = time();
    $payload = [
        'schema_version' => 1,
        'source' => 'TCU Open Data Feed (Entity-Only)',
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
        'updated_ts' => $now,
        'counts' => [
            'pj_rows' => $pjRows,
            'total_cnpjs' => count($byCnpj),
            'skipped_cpf' => $skippedCpf,
        ],
        'by_cnpj' => $byCnpj,
    ];

    $dest = grid402_tcu_open_index_file($outputDir);
    if (!grid402_atomic_write($dest, $payload)) {
        return ['ok' => false, 'error' => 'Failed to write tcu_inidoneos_index.json'];
    }

    return ['ok' => true, 'index_file' => $dest, 'index' => $payload];
}

/**
 * Consulta o índice opcional direto do TCU quando presente e íntegro.
 *
 * @return array<string,mixed>|null
 */
function grid402_tcu_lookup_open_index(string $cleanCnpj, ?int $maxAgeSeconds = null, ?string $indexDir = null): ?array {
    $file = grid402_tcu_open_index_file($indexDir);
    if (!is_file($file) || !is_readable($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    $data = is_string($raw) ? @json_decode($raw, true) : null;
    if (!is_array($data) || !isset($data['by_cnpj']) || !is_array($data['by_cnpj'])) {
        return null;
    }
    $updatedTs = isset($data['updated_ts']) ? (int) $data['updated_ts'] : (@filemtime($file) ?: 0);
    $limit = $maxAgeSeconds ?? grid402_cgu_index_max_age_seconds();
    if ($updatedTs <= 0 || ($limit > 0 && (time() - $updatedTs) > $limit)) {
        return null;
    }
    $rows = $data['by_cnpj'][$cleanCnpj] ?? [];
    return [
        'records' => is_array($rows) ? array_values($rows) : [],
        'data_as_of' => (string) ($data['updated_at'] ?? gmdate('Y-m-d\TH:i:s\Z', $updatedTs)),
        'counts' => is_array($data['counts'] ?? null) ? $data['counts'] : [],
        'source_mode' => 'tcu_open_index',
    ];
}

/**
 * Consulta pública de Licitantes Inidôneos do TCU para um CNPJ (14 dígitos).
 */
function grid402_service_tcu_inidoneos(string $cnpj, bool $bypassCache = false, ?string $indexDir = null): array {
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
    $openUrl = trim((string) grid402_env('GRID402_TCU_OPEN_DATA_URL', ''));

    // Em ?fresh=1 com URL aberta configurada, tenta sincronizar ao vivo sem burlar WAF
    if ($bypassCache && $openUrl !== '') {
        $sync = grid402_tcu_sync_open_feed($openUrl, $indexDir);
        if (!empty($sync['ok']) && isset($sync['index']['by_cnpj'])) {
            $records = $sync['index']['by_cnpj'][$clean] ?? [];
            $records = is_array($records) ? array_values($records) : [];
            $found = count($records) > 0;
            return [
                'success' => true,
                'schema_version' => 1,
                'service' => 'tcu-inidoneos',
                'cnpj' => grid402_format_cnpj($clean),
                'cnpj_raw' => $clean,
                'found' => $found,
                'total_records' => count($records),
                'records' => $records,
                'cadastros_status' => [
                    'tcu_inidoneos' => $found ? 'HIT' : 'CLEAN',
                ],
                'individuals_excluded' => true,
                'skipped_cpf' => (int) ($sync['index']['counts']['skipped_cpf'] ?? 0),
                'data_as_of' => (string) ($sync['index']['updated_at'] ?? $checkedAt),
                'source_mode' => 'live_open_feed',
                'source_category' => 'official_open_data',
                'fonte_oficial' => 'Tribunal de Contas da União (TCU Open Data Feed — art. 46 Lei 8.443/1992)',
                'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
                'data_protection_compliance' => 'LGPD Art. 1º (Entity-Only — CPFs descartados na origem)',
                'cached' => false,
                'stale' => false,
                'checked_at' => $checkedAt,
            ];
        }
    }

    // 1. Tenta índice aberto direto TCU se existir
    $openMaxAge = $bypassCache ? 0 : grid402_cgu_index_max_age_seconds();
    if (!$bypassCache) {
        $openHit = grid402_tcu_lookup_open_index($clean, $openMaxAge, $indexDir);
        if (is_array($openHit)) {
            $records = $openHit['records'];
            $found = count($records) > 0;
            return [
                'success' => true,
                'schema_version' => 1,
                'service' => 'tcu-inidoneos',
                'cnpj' => grid402_format_cnpj($clean),
                'cnpj_raw' => $clean,
                'found' => $found,
                'total_records' => count($records),
                'records' => $records,
                'cadastros_status' => [
                    'tcu_inidoneos' => $found ? 'HIT' : 'CLEAN',
                ],
                'individuals_excluded' => true,
                'skipped_cpf' => (int) ($openHit['counts']['skipped_cpf'] ?? 0),
                'data_as_of' => $openHit['data_as_of'],
                'source_mode' => 'tcu_open_index',
                'source_category' => 'official_open_data',
                'fonte_oficial' => 'Tribunal de Contas da União (TCU Open Data Feed — art. 46 Lei 8.443/1992)',
                'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
                'data_protection_compliance' => 'LGPD Art. 1º (Entity-Only — CPFs descartados na origem)',
                'cached' => true,
                'stale' => false,
                'checked_at' => $checkedAt,
            ];
        }
    }

    // 2. Fonte primária resiliente: sanções TCU consolidadas no índice oficial CGU/CEIS
    $cguMaxAge = grid402_cgu_index_max_age_seconds();
    $localCgu = grid402_cgu_lookup_local_index($clean, $cguMaxAge, $indexDir);
    $isStale = false;
    if (!is_array($localCgu)) {
        $localCgu = grid402_cgu_lookup_local_index($clean, grid402_cgu_stale_max_age_seconds(), $indexDir);
        if (is_array($localCgu)) {
            $isStale = true;
        }
    }

    if (!is_array($localCgu)) {
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'message' => 'Índice oficial de sanções TCU/CGU indisponível ou expirado. Nenhum crédito foi cobrado.',
            'code' => 503,
            'cadastros_status' => ['tcu_inidoneos' => 'UNAVAILABLE'],
        ];
    }

    $tcuRecords = [];
    foreach (($localCgu['sanctions'] ?? []) as $row) {
        if (is_array($row) && grid402_tcu_is_tcu_record($row)) {
            $tcuRecords[] = $row;
        }
    }

    $found = count($tcuRecords) > 0;
    return [
        'success' => true,
        'schema_version' => 1,
        'service' => 'tcu-inidoneos',
        'cnpj' => grid402_format_cnpj($clean),
        'cnpj_raw' => $clean,
        'found' => $found,
        'total_records' => count($tcuRecords),
        'records' => $tcuRecords,
        'cadastros_status' => [
            'tcu_inidoneos' => $found ? 'HIT' : 'CLEAN',
        ],
        'individuals_excluded' => true,
        'skipped_cpf' => (int) ($localCgu['counts']['skipped_cpf'] ?? 0),
        'data_as_of' => $localCgu['data_as_of'],
        'source_mode' => $isStale ? 'stale_cgu_ceis_index' : ($bypassCache ? 'cgu_ceis_index_refresh_fallback' : 'cgu_ceis_index'),
        'source_category' => 'official_open_data',
        'fonte_oficial' => 'Tribunal de Contas da União via Portal da Transparência CGU/CEIS (art. 46 Lei 8.443/1992)',
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
        'data_protection_compliance' => 'LGPD Art. 1º (Entity-Only — CPFs descartados na origem)',
        'cached' => !$bypassCache,
        'stale' => $isStale,
        'checked_at' => $checkedAt,
    ];
}

/**
 * Teaser HTTP 402 estático para /api/v1/tcu-inidoneos (zero chamadas externas).
 */
function grid402_teaser_tcu_inidoneos(string $cnpj): array {
    $clean = preg_replace('/\D/', '', trim($cnpj)) ?? '';
    return [
        'preview' => [
            'cnpj' => strlen($clean) === 14 ? grid402_format_cnpj($clean) : $cnpj,
            'base_oficial' => 'TCU Licitantes Inidôneos via CGU/CEIS (Entity-Only)',
            'escopo' => 'Art. 46 da Lei 8.443/1992 (somente Pessoa Jurídica)',
        ],
        'locked_fields' => ['found', 'total_records', 'records', 'cadastros_status', '_oracle_proof'],
    ];
}
