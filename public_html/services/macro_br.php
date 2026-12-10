<?php
/**
 * Grid402 - Micro-servico Macroeconomico e de Credito Brasil (IBC-Br, TR, Reservas, Juros e Inadimplencia SFN)
 * Endpoint: GET /api/v1/macro-br
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/bcb_sgs_client.php';

/**
 * Retorna o bundle curado macroeconomico e de credito do Banco Central do Brasil.
 */
function grid402_service_macro_br(bool $forceRefresh = false): array {
    $cacheFile = defined('GRID402_FILE_MACRO_BR')
        ? GRID402_FILE_MACRO_BR
        : ((defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : __DIR__ . '/../private_data') . '/macro_br_cache.json');
    $cacheTtl = 21600; // 6 horas
    $useOverride = is_callable($GLOBALS['grid402_bcb_sgs_http_transport'] ?? null);

    if (!$forceRefresh && !$useOverride && file_exists($cacheFile)) {
        $mtime = filemtime($cacheFile);
        if ($mtime !== false && (time() - $mtime) < $cacheTtl) {
            $cached = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['macro'])) {
                $cached['cached'] = true;
                $cached['stale'] = false;
                return $cached;
            }
        }
    }

    $isoNow = gmdate('Y-m-d\TH:i:s\Z');
    $specMap = [
        'ibc_br' => ['series' => 24363, 'last' => 1, 'unit' => 'index_pts'],
        'tr' => ['series' => 226, 'last' => 1, 'unit' => 'pct_monthly'],
        'international_reserves_usd_m' => ['series' => 13621, 'last' => 1, 'unit' => 'usd_millions'],
        'avg_credit_rate_pct' => ['series' => 20714, 'last' => 1, 'unit' => 'pct_annual'],
        'credit_delinquency_pct' => ['series' => 21082, 'last' => 1, 'unit' => 'pct_portfolio'],
    ];

    $batch = grid402_bcb_sgs_fetch_batch($specMap);

    $macro = [];
    $availableCount = 0;
    $drivers = [];
    foreach ($specMap as $key => $meta) {
        $item = $batch[$key] ?? null;
        if (!empty($item['ok']) && !empty($item['points'])) {
            $last = end($item['points']);
            $macro[$key] = [
                'series_id' => $meta['series'],
                'value' => (float) $last['value'],
                'reference_date' => (string) $last['date'],
                'unit' => $meta['unit'],
            ];
            $availableCount++;
            if (!empty($item['driver'])) {
                $drivers[$item['driver']] = true;
            }
        } else {
            $macro[$key] = null;
        }
    }

    // Requer pelo menos 3 das 5 series disponiveis
    if ($availableCount < 3) {
        if (!$useOverride && file_exists($cacheFile)) {
            $stale = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($stale) && isset($stale['macro'])) {
                $stale['cached'] = true;
                $stale['stale'] = true;
                $stale['stale_warning'] = 'BCB SGS macro feeds temporarily unavailable; serving last verified real cache.';
                return $stale;
            }
        }

        return [
            'success' => false,
            'status' => 'DOWN',
            'service' => 'macro-br',
            'error' => 'UpstreamUnavailable',
            'message' => 'BCB SGS macro and credit feeds are temporarily unavailable and no cached data exists. No synthetic values generated and no fee charged.',
            'code' => 503,
            'timestamp' => $isoNow,
        ];
    }

    $result = [
        'success' => true,
        'schema_version' => 1,
        'status' => 'success',
        'service' => 'macro-br',
        'timestamp' => $isoNow,
        'partial' => ($availableCount < count($specMap)),
        'macro' => $macro,
        'source' => 'Banco Central do Brasil (SGS Séries 24363, 226, 13621, 20714, 21082)',
        'upstream_drivers' => array_keys($drivers),
        'source_category' => 'official_open_data',
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
        'cached' => false,
        'stale' => false,
    ];

    if (!$useOverride) {
        if (function_exists('grid402_atomic_write')) {
            grid402_atomic_write($cacheFile, $result);
        } else {
            @file_put_contents($cacheFile, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }

    return $result;
}

/**
 * Gera amostra estrutural estatica/mascarada (teaser) no HTTP 402 para /api/v1/macro-br.
 */
function grid402_teaser_macro_br(): array {
    return [
        'source' => 'Banco Central do Brasil (SGS)',
        'preview_mode' => 'static_schema_sample',
        'indicators_available' => ['ibc_br', 'tr', 'international_reserves_usd_m', 'avg_credit_rate_pct', 'credit_delinquency_pct'],
        'macro' => '[LOCKED — unlock via x402 or Session Pass]',
        'sample_schema' => [
            'ibc_br' => ['series_id' => 24363, 'value' => 151.20, 'reference_date' => '2026-10-01', 'unit' => 'index_pts'],
            'tr' => ['series_id' => 226, 'value' => 0.08, 'reference_date' => '2026-12-01', 'unit' => 'pct_monthly'],
            'international_reserves_usd_m' => ['series_id' => 13621, 'value' => 362450, 'reference_date' => '2026-12-09', 'unit' => 'usd_millions'],
            'avg_credit_rate_pct' => ['series_id' => 20714, 'value' => 28.40, 'reference_date' => '2026-10-01', 'unit' => 'pct_annual'],
            'credit_delinquency_pct' => ['series_id' => 21082, 'value' => 3.20, 'reference_date' => '2026-10-01', 'unit' => 'pct_portfolio'],
        ],
        'locked_fields' => [
            'macro',
            '_oracle_proof',
        ],
    ];
}
