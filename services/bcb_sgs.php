<?php
/**
 * Grid402 - Micro-servico Generico de Series Temporais do Banco Central (BCB SGS)
 * Endpoint: GET /api/v1/bcb-sgs?series=432&last=12 ou ?series=432&start=YYYY-MM-DD&end=YYYY-MM-DD
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/bcb_sgs_client.php';

/**
 * Valida parametros de consulta do /api/v1/bcb-sgs antes de qualquer cobranca.
 *
 * @return array{ok:bool,params?:array{series:int,mode:string,last:?int,start:?string,end:?string},error?:string,message?:string,code?:int}
 */
function grid402_bcb_sgs_validate_params(array $query): array {
    $rawSeries = trim((string) ($query['series'] ?? ''));
    if ($rawSeries === '' || !ctype_digit($rawSeries)) {
        return [
            'ok' => false,
            'error' => 'InvalidParameter',
            'message' => 'Query parameter "series" is required and must be a positive integer SGS code (e.g. series=432).',
            'code' => 400,
        ];
    }

    $seriesId = (int) $rawSeries;
    if ($seriesId < 1 || $seriesId > 9999999) {
        return [
            'ok' => false,
            'error' => 'InvalidParameter',
            'message' => 'Query parameter "series" must be between 1 and 9999999.',
            'code' => 400,
        ];
    }

    $rawStart = trim((string) ($query['start'] ?? ''));
    $rawEnd = trim((string) ($query['end'] ?? ''));
    $rawLast = trim((string) ($query['last'] ?? ''));

    if ($rawStart !== '' || $rawEnd !== '') {
        if ($rawStart === '' || $rawEnd === '') {
            return [
                'ok' => false,
                'error' => 'InvalidParameter',
                'message' => 'Both "start" and "end" parameters (YYYY-MM-DD) are required when filtering by date range.',
                'code' => 400,
            ];
        }

        if ($rawLast !== '') {
            return [
                'ok' => false,
                'error' => 'InvalidParameter',
                'message' => 'Do not combine "last" with "start"/"end". Choose either last=1..120 or a date range.',
                'code' => 400,
            ];
        }

        $dtStart = DateTimeImmutable::createFromFormat('!Y-m-d', $rawStart);
        $dtEnd = DateTimeImmutable::createFromFormat('!Y-m-d', $rawEnd);
        if (!$dtStart || $dtStart->format('Y-m-d') !== $rawStart || !$dtEnd || $dtEnd->format('Y-m-d') !== $rawEnd) {
            return [
                'ok' => false,
                'error' => 'InvalidParameter',
                'message' => 'Parameters "start" and "end" must follow strict YYYY-MM-DD format.',
                'code' => 400,
            ];
        }

        if ($dtStart > $dtEnd) {
            return [
                'ok' => false,
                'error' => 'InvalidParameter',
                'message' => '"start" date must be less than or equal to "end" date.',
                'code' => 400,
            ];
        }

        $daysDiff = (int) $dtStart->diff($dtEnd)->format('%a');
        if ($daysDiff > 1827) {
            return [
                'ok' => false,
                'error' => 'InvalidParameter',
                'message' => 'Maximum allowed date window is 5 years (1827 days) per request.',
                'code' => 400,
            ];
        }

        return [
            'ok' => true,
            'params' => [
                'series' => $seriesId,
                'mode' => 'range',
                'last' => null,
                'start' => $rawStart,
                'end' => $rawEnd,
            ],
        ];
    }

    if ($rawLast === '') {
        $last = 12;
    } else {
        if (!ctype_digit($rawLast)) {
            return [
                'ok' => false,
                'error' => 'InvalidParameter',
                'message' => 'Query parameter "last" must be an integer between 1 and 120.',
                'code' => 400,
            ];
        }
        $last = (int) $rawLast;
        if ($last < 1 || $last > 120) {
            return [
                'ok' => false,
                'error' => 'InvalidParameter',
                'message' => 'Query parameter "last" must be between 1 and 120.',
                'code' => 400,
            ];
        }
    }

    return [
        'ok' => true,
        'params' => [
            'series' => $seriesId,
            'mode' => 'last',
            'last' => $last,
            'start' => null,
            'end' => null,
        ],
    ];
}

/**
 * Aplica eviction LRU/mtime no diretorio de cache mantendo o teto configurado (padrao 500 arquivos).
 */
function grid402_bcb_sgs_cache_evict(string $cacheDir, int $maxFiles = 500): void {
    $limit = max(1, $maxFiles);
    $files = glob(rtrim($cacheDir, '/\\') . DIRECTORY_SEPARATOR . '*.json');
    if (!is_array($files) || count($files) < $limit) {
        return;
    }

    $entries = [];
    foreach ($files as $file) {
        $mtime = @filemtime($file);
        $entries[] = [
            'path' => $file,
            'mtime' => $mtime === false ? 0 : (int) $mtime,
        ];
    }

    usort($entries, static function (array $a, array $b): int {
        return $a['mtime'] <=> $b['mtime'];
    });

    $toRemove = count($entries) - ($limit - 1);
    for ($i = 0; $i < $toRemove; $i++) {
        @unlink($entries[$i]['path']);
    }
}

/**
 * Executa a consulta de serie temporal no BCB SGS com cache atômico e stale-if-error.
 */
function grid402_service_bcb_sgs(array $query = [], bool $forceRefresh = false): array {
    $validation = grid402_bcb_sgs_validate_params($query);
    if (empty($validation['ok'])) {
        return [
            'success' => false,
            'status' => 'ERROR',
            'service' => 'bcb-sgs',
            'error' => (string) ($validation['error'] ?? 'InvalidParameter'),
            'message' => (string) ($validation['message'] ?? 'Invalid parameters.'),
            'code' => (int) ($validation['code'] ?? 400),
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    $params = $validation['params'];
    $seriesId = (int) $params['series'];
    $mode = (string) $params['mode'];

    $cacheDir = defined('GRID402_DIR_SGS_CACHE')
        ? GRID402_DIR_SGS_CACHE
        : ((defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : __DIR__ . '/../private_data') . '/sgs_cache');

    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }

    $cacheKey = $mode === 'range'
        ? sprintf('sgs_%d_%s_%s.json', $seriesId, (string) $params['start'], (string) $params['end'])
        : sprintf('sgs_%d_last_%d.json', $seriesId, (int) $params['last']);
    $cacheFile = rtrim($cacheDir, '/\\') . DIRECTORY_SEPARATOR . $cacheKey;
    $cacheTtl = 3600; // 1 hora
    $useOverride = is_callable($GLOBALS['grid402_bcb_sgs_http_transport'] ?? null);

    if (!$forceRefresh && !$useOverride && file_exists($cacheFile)) {
        $mtime = filemtime($cacheFile);
        if ($mtime !== false && (time() - $mtime) < $cacheTtl) {
            $cached = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['points'])) {
                $cached['cached'] = true;
                $cached['stale'] = false;
                return $cached;
            }
        }
    }

    $isoNow = gmdate('Y-m-d\TH:i:s\Z');
    $fetchOpts = $mode === 'range'
        ? ['mode' => 'range', 'start' => $params['start'], 'end' => $params['end']]
        : ['mode' => 'last', 'last' => (int) $params['last']];

    $upstream = grid402_bcb_sgs_fetch_series($seriesId, $fetchOpts);
    if (empty($upstream['ok']) || empty($upstream['points'])) {
        if (!$useOverride && file_exists($cacheFile)) {
            $stale = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($stale) && isset($stale['points'])) {
                $stale['cached'] = true;
                $stale['stale'] = true;
                $stale['stale_warning'] = 'BCB SGS upstream temporarily unavailable; serving last verified real cache.';
                return $stale;
            }
        }

        return [
            'success' => false,
            'status' => 'DOWN',
            'service' => 'bcb-sgs',
            'error' => 'UpstreamUnavailable',
            'message' => 'BCB SGS upstream is temporarily unavailable or returned no data for the requested series, and no cached data exists. No synthetic values generated and no fee charged.',
            'code' => 503,
            'timestamp' => $isoNow,
        ];
    }

    $points = $upstream['points'];
    $truncated = false;
    if (count($points) > 120) {
        $points = array_slice($points, -120);
        $truncated = true;
    }

    $publicPoints = array_map(static function (array $pt): array {
        return [
            'date' => $pt['date'],
            'value' => $pt['value'],
        ];
    }, $points);
    $latest = end($publicPoints);

    $result = [
        'success' => true,
        'schema_version' => 1,
        'status' => 'success',
        'service' => 'bcb-sgs',
        'timestamp' => $isoNow,
        'series_id' => $seriesId,
        'query' => [
            'mode' => $mode,
            'last' => $params['last'],
            'start' => $params['start'],
            'end' => $params['end'],
        ],
        'count' => count($publicPoints),
        'truncated' => $truncated,
        'points' => $publicPoints,
        'latest' => $latest,
        'source' => 'Banco Central do Brasil (SGS)',
        'upstream_driver' => (string) ($upstream['driver'] ?? 'rest'),
        'source_category' => 'official_open_data',
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
        'cached' => false,
        'stale' => false,
    ];

    if (!$useOverride) {
        $maxFiles = defined('GRID402_BCB_SGS_CACHE_MAX_FILES')
            ? (int) GRID402_BCB_SGS_CACHE_MAX_FILES
            : (int) (function_exists('grid402_env') ? grid402_env('GRID402_BCB_SGS_CACHE_MAX_FILES', '500') : 500);
        grid402_bcb_sgs_cache_evict($cacheDir, $maxFiles);

        if (function_exists('grid402_atomic_write')) {
            grid402_atomic_write($cacheFile, $result);
        } else {
            @file_put_contents($cacheFile, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }

    return $result;
}

/**
 * Gera amostra estrutural estatica/mascarada (teaser) no HTTP 402 para /api/v1/bcb-sgs.
 */
function grid402_teaser_bcb_sgs(): array {
    return [
        'source' => 'Banco Central do Brasil (SGS)',
        'preview_mode' => 'static_schema_sample',
        'series_id' => '[LOCKED — unlock via x402 or Session Pass]',
        'supported_params' => ['series (required)', 'last (1..120)', 'start & end (YYYY-MM-DD, max 5y)'],
        'sample_schema' => [
            'series_id' => 432,
            'count' => 2,
            'truncated' => false,
            'points' => [
                ['date' => '2026-12-09', 'value' => 11.25],
                ['date' => '2026-12-10', 'value' => 11.25],
            ],
            'latest' => ['date' => '2026-12-10', 'value' => 11.25],
        ],
        'locked_fields' => [
            'series_id',
            'points',
            'latest',
            '_oracle_proof',
        ],
    ];
}
