<?php
/**
 * Grid402 - Micro-servico de Inflacao e Reajustes Brasil (IPCA, INPC, IGP-M e IGP-DI)
 * Endpoint: GET /api/v1/inflation-br
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/bcb_sgs_client.php';

/**
 * Calcula variacao mensal, acumulado 12m composto e mes de referencia a partir de pontos SGS.
 *
 * @param array<int, array{date:string,raw_date:string,value:float}> $points
 * @return array{series_id:int,source_institution:string,monthly_pct:float,accumulated_12m_pct:float,reference_month:string,points_used:int}
 */
function grid402_inflation_br_summarize_series(int $seriesId, string $institution, array $points): array {
    $slice = count($points) > 12 ? array_slice($points, -12) : $points;
    $last = end($slice);

    $factor = 1.0;
    foreach ($slice as $pt) {
        $factor *= (1.0 + ((float) $pt['value'] / 100.0));
    }

    $refDate = (string) ($last['date'] ?? '');
    $refMonth = preg_match('/^(\d{4}-\d{2})/', $refDate, $m) ? $m[1] : gmdate('Y-m', strtotime('-1 month'));

    return [
        'series_id' => $seriesId,
        'source_institution' => $institution,
        'monthly_pct' => round((float) $last['value'], 4),
        'accumulated_12m_pct' => round(($factor - 1.0) * 100.0, 2),
        'reference_month' => $refMonth,
        'points_used' => count($slice),
    ];
}

/**
 * Retorna o bundle curado de inflacao brasileira (IPCA, INPC, IGP-M, IGP-DI).
 */
function grid402_service_inflation_br(bool $forceRefresh = false): array {
    $cacheFile = defined('GRID402_FILE_INFLATION_BR')
        ? GRID402_FILE_INFLATION_BR
        : ((defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : __DIR__ . '/../private_data') . '/inflation_br_cache.json');
    $cacheTtl = 21600; // 6 horas
    $useOverride = is_callable($GLOBALS['grid402_bcb_sgs_http_transport'] ?? null);

    if (!$forceRefresh && !$useOverride && file_exists($cacheFile)) {
        $mtime = filemtime($cacheFile);
        if ($mtime !== false && (time() - $mtime) < $cacheTtl) {
            $cached = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['indices'])) {
                $cached['cached'] = true;
                $cached['stale'] = false;
                return $cached;
            }
        }
    }

    $isoNow = gmdate('Y-m-d\TH:i:s\Z');
    $specMap = [
        'ipca' => ['series' => 433, 'last' => 12, 'institution' => 'IBGE'],
        'inpc' => ['series' => 188, 'last' => 12, 'institution' => 'IBGE'],
        'igpm' => ['series' => 189, 'last' => 12, 'institution' => 'FGV'],
        'igpdi' => ['series' => 190, 'last' => 12, 'institution' => 'FGV'],
    ];

    $batch = grid402_bcb_sgs_fetch_batch($specMap);

    $indices = [];
    $availableCount = 0;
    $drivers = [];
    foreach ($specMap as $key => $meta) {
        $item = $batch[$key] ?? null;
        if (!empty($item['ok']) && !empty($item['points'])) {
            $indices[$key] = grid402_inflation_br_summarize_series($meta['series'], $meta['institution'], $item['points']);
            $availableCount++;
            if (!empty($item['driver'])) {
                $drivers[$item['driver']] = true;
            }
        } else {
            $indices[$key] = null;
        }
    }

    // Requer IPCA + pelo menos 1 indice adicional valido
    $hasRequiredCore = ($indices['ipca'] !== null && $availableCount >= 2);
    if (!$hasRequiredCore) {
        if (!$useOverride && file_exists($cacheFile)) {
            $stale = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($stale) && isset($stale['indices'])) {
                $stale['cached'] = true;
                $stale['stale'] = true;
                $stale['stale_warning'] = 'BCB SGS inflation feeds temporarily unavailable; serving last verified real cache.';
                return $stale;
            }
        }

        return [
            'success' => false,
            'status' => 'DOWN',
            'service' => 'inflation-br',
            'error' => 'UpstreamUnavailable',
            'message' => 'BCB SGS inflation indices feeds are temporarily unavailable and no cached data exists. No synthetic values generated and no fee charged.',
            'code' => 503,
            'timestamp' => $isoNow,
        ];
    }

    $result = [
        'success' => true,
        'schema_version' => 1,
        'status' => 'success',
        'service' => 'inflation-br',
        'timestamp' => $isoNow,
        'partial' => ($availableCount < count($specMap)),
        'indices' => $indices,
        'source' => 'Banco Central do Brasil (SGS Séries 433, 188, 189, 190) / IBGE / FGV',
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
 * Gera amostra estrutural estatica/mascarada (teaser) no HTTP 402 para /api/v1/inflation-br.
 */
function grid402_teaser_inflation_br(): array {
    return [
        'source' => 'Banco Central do Brasil (SGS) / IBGE / FGV',
        'preview_mode' => 'static_schema_sample',
        'indices_available' => ['ipca', 'inpc', 'igpm', 'igpdi'],
        'ipca' => '[LOCKED — unlock via x402 or Session Pass]',
        'sample_schema' => [
            'ipca' => ['series_id' => 433, 'monthly_pct' => 0.35, 'accumulated_12m_pct' => 4.25, 'reference_month' => '2026-11'],
            'inpc' => ['series_id' => 188, 'monthly_pct' => 0.32, 'accumulated_12m_pct' => 4.10, 'reference_month' => '2026-11'],
            'igpm' => ['series_id' => 189, 'monthly_pct' => 0.48, 'accumulated_12m_pct' => 5.15, 'reference_month' => '2026-11'],
            'igpdi' => ['series_id' => 190, 'monthly_pct' => 0.45, 'accumulated_12m_pct' => 4.95, 'reference_month' => '2026-11'],
        ],
        'locked_fields' => [
            'indices',
            '_oracle_proof',
        ],
    ];
}
