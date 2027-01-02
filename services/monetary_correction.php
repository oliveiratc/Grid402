<?php
/**
 * Grid402 - Micro-serviço de Correção Monetária Oficial do Brasil
 * Endpoint: GET /api/v1/monetary-correction?amount=1000&index=ipca&start_date=2025-01-01&end_date=2025-06-01
 *
 * Reaproveita o cliente unificado bcb_sgs_client.php (OData + fallback REST oficial do Banco Central).
 * Índices suportados: ipca (433), inpc (188), igpm (189), igpdi (190), selic (4390 mensal), tr (226 mensal).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/bcb_sgs_client.php';

/**
 * Mapa oficial de índices mensais suportados e respectivas séries BCB SGS.
 *
 * @return array<string, array{series:int,label:string,institution:string,methodology:string}>
 */
function grid402_monetary_supported_indices(): array {
    return [
        'ipca' => [
            'series' => 433,
            'label' => 'IPCA (Índice Nacional de Preços ao Consumidor Amplo)',
            'institution' => 'IBGE / BCB SGS 433',
            'methodology' => 'Capitalização mensal composta: V_final = V_inicial * prod(1 + taxa_i / 100)',
        ],
        'inpc' => [
            'series' => 188,
            'label' => 'INPC (Índice Nacional de Preços ao Consumidor)',
            'institution' => 'IBGE / BCB SGS 188',
            'methodology' => 'Capitalização mensal composta: V_final = V_inicial * prod(1 + taxa_i / 100)',
        ],
        'igpm' => [
            'series' => 189,
            'label' => 'IGP-M (Índice Geral de Preços - Mercado)',
            'institution' => 'FGV / BCB SGS 189',
            'methodology' => 'Capitalização mensal composta: V_final = V_inicial * prod(1 + taxa_i / 100)',
        ],
        'igpdi' => [
            'series' => 190,
            'label' => 'IGP-DI (Índice Geral de Preços - Disponibilidade Interna)',
            'institution' => 'FGV / BCB SGS 190',
            'methodology' => 'Capitalização mensal composta: V_final = V_inicial * prod(1 + taxa_i / 100)',
        ],
        'selic' => [
            'series' => 4390,
            'label' => 'Taxa Selic acumulada no mês',
            'institution' => 'Banco Central do Brasil / BCB SGS 4390',
            'methodology' => 'Capitalização mensal composta: V_final = V_inicial * prod(1 + selic_mensal_i / 100)',
        ],
        'tr' => [
            'series' => 226,
            'label' => 'Taxa Referencial (TR) mensal',
            'institution' => 'Banco Central do Brasil / BCB SGS 226',
            'methodology' => 'Capitalização mensal composta: V_final = V_inicial * prod(1 + tr_i / 100)',
        ],
    ];
}

/**
 * Valida data no formato YYYY-MM-DD real.
 */
function grid402_monetary_is_valid_date(string $date): bool {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/**
 * Executa cálculo composto oficial de correção monetária entre start_date e end_date.
 */
function grid402_service_monetary_correction(mixed $rawAmount, string $rawIndex, string $startDate, string $endDate): array {
    $indices = grid402_monetary_supported_indices();
    $indexKey = strtolower(trim($rawIndex));
    $start = trim($startDate);
    $end = trim($endDate);

    if (!isset($indices[$indexKey])) {
        return [
            'success' => false,
            'error' => 'InvalidIndex',
            'message' => 'Índice inválido. Use: ' . implode(', ', array_keys($indices)) . '.',
            'code' => 400,
        ];
    }

    $amountStr = str_replace(',', '.', trim((string) $rawAmount));
    if ($amountStr === '' || !is_numeric($amountStr) || (float) $amountStr <= 0 || !is_finite((float) $amountStr)) {
        return [
            'success' => false,
            'error' => 'InvalidAmount',
            'message' => 'Informe um valor numérico positivo em amount (ex.: 1000 ou 1250.50).',
            'code' => 400,
        ];
    }
    $amount = (float) $amountStr;

    if (!grid402_monetary_is_valid_date($start) || !grid402_monetary_is_valid_date($end)) {
        return [
            'success' => false,
            'error' => 'InvalidDate',
            'message' => 'Datas inválidas. Utilize o formato YYYY-MM-DD em start_date e end_date.',
            'code' => 400,
        ];
    }

    $startTs = strtotime($start . ' 00:00:00 UTC');
    $endTs = strtotime($end . ' 00:00:00 UTC');
    if ($startTs === false || $endTs === false || $startTs > $endTs) {
        return [
            'success' => false,
            'error' => 'InvalidDateRange',
            'message' => 'start_date deve ser menor ou igual a end_date.',
            'code' => 400,
        ];
    }

    // Janela máxima de 10 anos (3665 dias)
    if (($endTs - $startTs) > (3665 * 86400)) {
        return [
            'success' => false,
            'error' => 'DateRangeTooLarge',
            'message' => 'A janela máxima suportada por consulta é de 10 anos.',
            'code' => 400,
        ];
    }

    $spec = $indices[$indexKey];
    $seriesId = (int) $spec['series'];
    $cacheDir = defined('GRID402_DIR_SGS_CACHE')
        ? GRID402_DIR_SGS_CACHE
        : ((defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : __DIR__ . '/../private_data') . '/sgs_cache');
    $cacheFile = rtrim($cacheDir, '/\\') . '/monetary_' . $seriesId . '_' . $start . '_' . $end . '.json';
    $cacheTtl = 21600; // 6 horas
    $useOverride = is_callable($GLOBALS['grid402_bcb_sgs_http_transport'] ?? null);

    $points = null;
    $driver = null;
    $cached = false;
    $stale = false;

    if (!$useOverride && is_file($cacheFile)) {
        $mtime = @filemtime($cacheFile);
        if ($mtime !== false && (time() - $mtime) < $cacheTtl) {
            $decoded = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($decoded) && isset($decoded['points']) && is_array($decoded['points'])) {
                $points = $decoded['points'];
                $driver = (string) ($decoded['driver'] ?? 'cache');
                $cached = true;
            }
        }
    }

    if ($points === null) {
        $fetch = grid402_bcb_sgs_fetch_series($seriesId, [
            'mode' => 'range',
            'start' => $start,
            'end' => $end,
        ]);
        if (!empty($fetch['ok']) && is_array($fetch['points'])) {
            $points = $fetch['points'];
            $driver = (string) ($fetch['driver'] ?? 'rest');
            if (!$useOverride) {
                grid402_atomic_write($cacheFile, [
                    'series_id' => $seriesId,
                    'driver' => $driver,
                    'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
                    'points' => $points,
                ]);
            }
        } elseif (!$useOverride && is_file($cacheFile)) {
            $decoded = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($decoded) && isset($decoded['points']) && is_array($decoded['points'])) {
                $points = $decoded['points'];
                $driver = 'stale_cache';
                $cached = true;
                $stale = true;
            }
        }
    }

    if ($points === null) {
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'message' => 'Séries oficiais do Banco Central (SGS) temporariamente indisponíveis. Nenhum crédito foi cobrado.',
            'code' => 503,
        ];
    }

    $factor = 1.0;
    $periodsUsed = 0;
    $seriesBreakdown = [];
    $startMonth = substr($start, 0, 7);
    $endMonth = substr($end, 0, 7);

    foreach ($points as $pt) {
        if (!is_array($pt) || !isset($pt['value'], $pt['date'])) {
            continue;
        }
        $ptMonth = substr((string) $pt['date'], 0, 7);
        if ($ptMonth < $startMonth || $ptMonth > $endMonth) {
            continue;
        }
        $rate = (float) $pt['value'];
        $factor *= (1.0 + ($rate / 100.0));
        $periodsUsed++;
        $seriesBreakdown[] = [
            'reference_month' => $ptMonth,
            'rate_pct' => round($rate, 6),
        ];
    }

    $correctedAmount = round($amount * $factor, 2);
    $totalVariationPct = round(($factor - 1.0) * 100.0, 4);

    return [
        'success' => true,
        'schema_version' => 1,
        'service' => 'monetary-correction',
        'index' => $indexKey,
        'index_label' => $spec['label'],
        'series_id' => $seriesId,
        'start_date' => $start,
        'end_date' => $end,
        'original_amount' => round($amount, 2),
        'corrected_amount' => $correctedAmount,
        'adjustment_amount' => round($correctedAmount - $amount, 2),
        'adjustment_factor' => round($factor, 8),
        'total_variation_pct' => $totalVariationPct,
        'periods_count' => $periodsUsed,
        'periods' => $seriesBreakdown,
        'methodology' => $spec['methodology'],
        'driver' => $driver,
        'source_category' => 'official_open_data',
        'fonte_oficial' => $spec['institution'],
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
        'legal_disclaimer' => 'Cálculo determinístico informativo baseado nas séries mensais publicadas pelo BCB SGS. Não inclui juros moratórios, honorários ou multa contratual.',
        'cached' => $cached,
        'stale' => $stale,
        'warning' => $periodsUsed === 0 ? 'Nenhum ponto mensal divulgado encontrado dentro do intervalo informado; fator mantido em 1.0.' : null,
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ];
}

/**
 * Teaser HTTP 402 estático para /api/v1/monetary-correction.
 */
function grid402_teaser_monetary_correction(string $index = 'ipca'): array {
    return [
        'preview' => [
            'indice_suportado' => 'ipca, inpc, igpm, igpdi, selic, tr',
            'indice_solicitado' => strtolower(trim($index)) ?: 'ipca',
            'base_oficial' => 'Banco Central do Brasil (BCB SGS)',
            'metodologia' => 'Capitalização mensal composta',
        ],
        'locked_fields' => ['corrected_amount', 'adjustment_factor', 'total_variation_pct', 'periods', '_oracle_proof'],
    ];
}
