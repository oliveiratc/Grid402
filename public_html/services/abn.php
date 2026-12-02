<?php
/**
 * Grid402 - Consulta Corporativa Australiana via ASIC Company Dataset (/api/v1/abn)
 *
 * Fonte 100% publica, oficial e Zero-PII:
 * - Australian Securities and Investments Commission (ASIC) Company Dataset via data.gov.au CKAN API
 * - Licenca: Creative Commons Attribution 3.0 Australia (CC BY 3.0 AU)
 * - Escopo: Exclusivamente empresas registradas (companies). Nao inclui Sole Traders / pessoas fisicas.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';

/**
 * Valida o digito verificador oficial do ABN (11 digitos, modulo 89).
 */
function grid402_abn_check_digit_abn(string $digits): bool {
    if (preg_match('/^[0-9]{11}$/', $digits) !== 1) {
        return false;
    }
    $weights = [10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19];
    $first = (int) $digits[0] - 1;
    if ($first < 0) {
        return false;
    }
    $sum = $first * $weights[0];
    for ($i = 1; $i < 11; $i++) {
        $sum += ((int) $digits[$i]) * $weights[$i];
    }
    return ($sum % 89) === 0;
}

/**
 * Valida o digito verificador oficial do ACN (9 digitos, modulo 10).
 */
function grid402_abn_check_digit_acn(string $digits): bool {
    if (preg_match('/^[0-9]{9}$/', $digits) !== 1) {
        return false;
    }
    $weights = [8, 7, 6, 5, 4, 3, 2, 1];
    $sum = 0;
    for ($i = 0; $i < 8; $i++) {
        $sum += ((int) $digits[$i]) * $weights[$i];
    }
    $complement = (10 - ($sum % 10)) % 10;
    return $complement === (int) $digits[8];
}

/**
 * Valida e normaliza parametros de entrada (abn ou acn) antes da cobranca x402/Session Pass.
 *
 * @return array<string, mixed>
 */
function grid402_abn_validate_input(string $abn = '', string $acn = ''): array {
    $cleanAbn = preg_replace('/[\s.\-]+/', '', trim($abn)) ?? '';
    $cleanAcn = preg_replace('/[\s.\-]+/', '', trim($acn)) ?? '';

    if ($cleanAbn === '' && $cleanAcn === '') {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'MissingAbnIdentifier',
            'message' => 'Provide either query parameter "abn" (11 digits) or "acn" (9 digits). No fee was charged.',
        ];
    }

    if ($cleanAbn !== '' && !grid402_abn_check_digit_abn($cleanAbn)) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidAbnFormat',
            'message' => 'Invalid ABN format or check digit. Provide an 11-digit Australian Business Number with a valid mod-89 check digit (e.g. 53004085616). No fee was charged.',
        ];
    }

    if ($cleanAcn !== '' && !grid402_abn_check_digit_acn($cleanAcn)) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidAcnFormat',
            'message' => 'Invalid ACN format or check digit. Provide a 9-digit Australian Company Number with a valid mod-10 check digit (e.g. 004085616). No fee was charged.',
        ];
    }

    $lookupField = $cleanAbn !== '' ? 'ABN' : 'ACN';
    $lookupValue = $cleanAbn !== '' ? $cleanAbn : $cleanAcn;

    return [
        'ok' => true,
        'abn' => $cleanAbn,
        'acn' => $cleanAcn,
        'lookup_field' => $lookupField,
        'lookup_value' => $lookupValue,
    ];
}

/**
 * Executa GET HTTPS para API CKAN do data.gov.au com transporte injetavel para testes offline.
 *
 * @return array{ok: bool, status: int, data: mixed, error: ?string}
 */
function grid402_abn_http_get(string $url, int $timeoutSec = 8, ?callable $httpTransport = null): array {
    $override = $httpTransport ?? ($GLOBALS['grid402_abn_http_override'] ?? null);
    if (is_callable($override)) {
        return $override($url, $timeoutSec);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'User-Agent: Grid402/3.10 (+https://grid402.online)',
        ],
        CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
        CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false || !is_string($raw) || $status < 200 || $status >= 300) {
        return [
            'ok' => false,
            'status' => $status,
            'data' => null,
            'error' => $err !== '' ? $err : ('HTTP ' . $status),
        ];
    }

    $decoded = @json_decode($raw, true);
    if (!is_array($decoded)) {
        return [
            'ok' => false,
            'status' => $status,
            'data' => null,
            'error' => 'Invalid JSON from data.gov.au CKAN API',
        ];
    }

    return [
        'ok' => true,
        'status' => $status,
        'data' => $decoded,
        'error' => null,
    ];
}

/**
 * Grava JSON em cache usando escrita atomica quando disponivel.
 */
function grid402_abn_write_cache(string $path, array $payload): void {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($encoded)) {
        return;
    }
    if (function_exists('grid402_atomic_write')) {
        grid402_atomic_write($path, $encoded);
    } else {
        @file_put_contents($path, $encoded, LOCK_EX);
    }
}

/**
 * Resolve o resource_id ativo e a data as_of do ASIC Company Dataset no data.gov.au.
 *
 * @return array<string, mixed>
 */
function grid402_abn_resolve_asic_resource(string $privateDir, bool $forceRefresh = false, ?callable $httpTransport = null): array {
    $cachePath = rtrim($privateDir, '/\\') . '/abn_asic_resource_cache.json';
    $now = time();

    if (!$forceRefresh && is_file($cachePath)) {
        $raw = @file_get_contents($cachePath);
        if (is_string($raw) && $raw !== '') {
            $cached = @json_decode($raw, true);
            if (
                is_array($cached)
                && !empty($cached['resource_id'])
                && isset($cached['cached_at'])
                && ($now - (int) $cached['cached_at']) < 86400
            ) {
                return [
                    'ok' => true,
                    'resource_id' => (string) $cached['resource_id'],
                    'dataset_as_of' => $cached['dataset_as_of'] ?? null,
                    'from_cache' => true,
                ];
            }
        }
    }

    $pkgUrl = 'https://data.gov.au/data/api/3/action/package_show?id=asic-companies';
    $resp = grid402_abn_http_get($pkgUrl, 8, $httpTransport);
    if (empty($resp['ok']) || !is_array($resp['data']) || empty($resp['data']['success'])) {
        return [
            'ok' => false,
            'code' => 503,
            'error' => 'AsicUpstreamUnavailable',
            'message' => 'Failed to resolve active ASIC resource metadata from data.gov.au.',
        ];
    }

    $resources = $resp['data']['result']['resources'] ?? [];
    if (!is_array($resources)) {
        $resources = [];
    }

    $chosen = null;
    foreach ($resources as $res) {
        if (!is_array($res)) {
            continue;
        }
        $fmt = strtoupper(trim((string) ($res['format'] ?? '')));
        $dsActive = !empty($res['datastore_active']);
        if ($fmt === 'CSV' && $dsActive && !empty($res['id'])) {
            $chosen = $res;
            break;
        }
    }
    if ($chosen === null) {
        foreach ($resources as $res) {
            if (is_array($res) && !empty($res['datastore_active']) && !empty($res['id'])) {
                $chosen = $res;
                break;
            }
        }
    }

    if ($chosen === null) {
        return [
            'ok' => false,
            'code' => 503,
            'error' => 'AsicDatastoreResourceMissing',
            'message' => 'No active CKAN datastore resource found for asic-companies.',
        ];
    }

    $resourceId = (string) $chosen['id'];
    $datasetAsOf = $chosen['last_modified'] ?? ($resp['data']['result']['metadata_modified'] ?? null);
    if (is_string($datasetAsOf) && trim($datasetAsOf) === '') {
        $datasetAsOf = null;
    }

    grid402_abn_write_cache($cachePath, [
        'resource_id' => $resourceId,
        'dataset_as_of' => $datasetAsOf,
        'cached_at' => $now,
    ]);

    return [
        'ok' => true,
        'resource_id' => $resourceId,
        'dataset_as_of' => $datasetAsOf,
        'from_cache' => false,
    ];
}

/**
 * Normaliza o registro retornado pelo CKAN datastore_search da ASIC.
 *
 * @param array<int, array<string, mixed>> $records
 * @return array<string, mixed>|null
 */
function grid402_abn_pick_primary_record(array $records): ?array {
    if ($records === []) {
        return null;
    }
    foreach ($records as $rec) {
        if (is_array($rec) && strtoupper(trim((string) ($rec['Current Name Indicator'] ?? ''))) === 'Y') {
            return $rec;
        }
    }
    return is_array($records[0]) ? $records[0] : null;
}

/**
 * Executa a consulta corporativa ASIC via ABN ou ACN.
 *
 * @return array<string, mixed>
 */
function grid402_service_abn(string $abn = '', string $acn = '', ?callable $httpTransport = null): array {
    $val = grid402_abn_validate_input($abn, $acn);
    if (empty($val['ok'])) {
        return [
            'error' => true,
            'code' => (int) ($val['code'] ?? 400),
            'error_code' => (string) ($val['error'] ?? 'InvalidAbnInput'),
            'message' => (string) ($val['message'] ?? 'Invalid ABN/ACN parameter.'),
        ];
    }

    $privateDir = defined('GRID402_PRIVATE_DIR') ? (string) GRID402_PRIVATE_DIR : sys_get_temp_dir();
    $field = (string) $val['lookup_field'];
    $value = (string) $val['lookup_value'];
    $cacheFile = rtrim($privateDir, '/\\') . '/abn_cache/' . strtolower($field) . '_' . $value . '.json';
    $now = time();

    if (is_file($cacheFile)) {
        $rawCache = @file_get_contents($cacheFile);
        if (is_string($rawCache) && $rawCache !== '') {
            $cached = @json_decode($rawCache, true);
            if (is_array($cached) && isset($cached['_cached_at']) && ($now - (int) $cached['_cached_at']) < 86400) {
                unset($cached['_cached_at']);
                $cached['cached'] = true;
                return $cached;
            }
        }
    }

    $resMeta = grid402_abn_resolve_asic_resource($privateDir, false, $httpTransport);
    if (empty($resMeta['ok'])) {
        return [
            'error' => true,
            'code' => 503,
            'error_code' => (string) ($resMeta['error'] ?? 'AsicUpstreamUnavailable'),
            'service' => 'abn',
            'message' => 'ASIC data.gov.au CKAN API is temporarily unavailable. No fee was charged.',
        ];
    }

    $resourceId = (string) $resMeta['resource_id'];
    $datasetAsOf = $resMeta['dataset_as_of'] ?? null;

    $buildSearchUrl = static function (string $rid) use ($field, $value): string {
        $filtersJson = json_encode([$field => $value], JSON_UNESCAPED_SLASHES);
        return 'https://data.gov.au/data/api/3/action/datastore_search?resource_id='
            . rawurlencode($rid)
            . '&filters=' . rawurlencode((string) $filtersJson)
            . '&limit=10';
    };

    $searchResp = grid402_abn_http_get($buildSearchUrl($resourceId), 8, $httpTransport);
    // Se o resource_id rotacionou (terca-feira semanal), re-resolve 1 vez
    if (empty($searchResp['ok']) && (int) ($searchResp['status'] ?? 0) === 404) {
        $resMeta = grid402_abn_resolve_asic_resource($privateDir, true, $httpTransport);
        if (!empty($resMeta['ok'])) {
            $resourceId = (string) $resMeta['resource_id'];
            $datasetAsOf = $resMeta['dataset_as_of'] ?? $datasetAsOf;
            $searchResp = grid402_abn_http_get($buildSearchUrl($resourceId), 8, $httpTransport);
        }
    }

    if (empty($searchResp['ok']) || !is_array($searchResp['data']) || empty($searchResp['data']['success'])) {
        return [
            'error' => true,
            'code' => 503,
            'error_code' => 'AsicUpstreamUnavailable',
            'service' => 'abn',
            'message' => 'ASIC data.gov.au CKAN API is temporarily unavailable. No fee was charged.',
        ];
    }

    $records = $searchResp['data']['result']['records'] ?? [];
    if (!is_array($records)) {
        $records = [];
    }

    $primary = grid402_abn_pick_primary_record($records);
    $basePayload = [
        'service' => 'abn',
        'status' => 'UP',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $now),
        'cached' => false,
        'query' => [
            'abn' => $val['abn'] !== '' ? $val['abn'] : null,
            'acn' => $val['acn'] !== '' ? $val['acn'] : null,
        ],
        'gst_available' => false,
        'gst_note' => 'ASIC Company Dataset snapshot does not include GST registration status (ABR lookup planned for v2).',
        'dataset_as_of' => $datasetAsOf,
        'source' => 'Australian Securities and Investments Commission (ASIC) Company Dataset via data.gov.au',
        'source_category' => 'official_open_data',
        'legal_license' => 'Creative Commons Attribution 3.0 Australia (CC BY 3.0 AU)',
        'legal_disclaimer' => 'Source: Australian Securities and Investments Commission (ASIC) via data.gov.au under CC BY 3.0 AU. Not endorsed by ASIC or the Australian Government. Weekly Tuesday snapshot; informational output only.',
        'data_protection_compliance' => 'Zero PII (Corporate Companies Only — ASIC Company Register excludes Sole Traders)',
    ];

    if ($primary !== null) {
        $abnVal = trim((string) ($primary['ABN'] ?? ''));
        $acnVal = trim((string) ($primary['ACN'] ?? ''));
        $companyName = trim((string) ($primary['Company Name'] ?? ''));
        $currentName = trim((string) ($primary['Current Name'] ?? ''));
        if ($currentName === '' && $companyName !== '') {
            $currentName = $companyName;
        }
        $payload = array_merge($basePayload, [
            'found' => true,
            'entity' => [
                'abn' => $abnVal !== '' ? $abnVal : null,
                'acn' => $acnVal !== '' ? $acnVal : null,
                'company_name' => $companyName !== '' ? $companyName : null,
                'current_name' => $currentName !== '' ? $currentName : null,
                'type' => ($primary['Type'] ?? null),
                'class' => ($primary['Class'] ?? null),
                'sub_class' => ($primary['Sub Class'] ?? null),
                'status' => ($primary['Status'] ?? null),
                'registration_date' => ($primary['Date of Registration'] ?? null),
                'deregistration_date' => ($primary['Date of Deregistration'] ?? null),
                'previous_state' => ($primary['Previous State of Registration'] ?? null),
                'state_registration_number' => ($primary['State Registration number'] ?? null),
            ],
        ]);
    } else {
        $payload = array_merge($basePayload, [
            'found' => false,
            'reason' => 'not_in_asic_company_dataset',
            'note' => 'ABN/ACN passed check-digit validation, but is not listed in the ASIC Company Dataset. This ABN may belong to a non-company entity (sole trader, partnership, or trust) which is outside this corporate-only registry.',
            'entity' => null,
        ]);
    }

    grid402_abn_write_cache($cacheFile, $payload + ['_cached_at' => $now]);

    return $payload;
}

/**
 * Alias de compatibilidade.
 */
function grid402_get_abn_data(string $abn = '', string $acn = '', ?callable $httpTransport = null): array {
    return grid402_service_abn($abn, $acn, $httpTransport);
}

/**
 * Gera previa gratuita (Teaser HTTP 402) para o endpoint /api/v1/abn.
 */
function grid402_preview_abn(string $abn = '', string $acn = ''): array {
    $val = grid402_abn_validate_input($abn, $acn);
    $id = !empty($val['ok']) ? (string) $val['lookup_value'] : '53004085616';
    return [
        'identifier' => $id,
        'registry' => 'ASIC Company Dataset (data.gov.au)',
        'verification_status' => 'CHECK_DIGIT_VALID_LOCKED',
        'gst_available' => false,
    ];
}
