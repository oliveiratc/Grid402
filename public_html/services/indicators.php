<?php
/**
 * Grid402 - Micro-servico de Indicadores Economicos Oficiais (BCB SGS e IBGE)
 * Taxa Selic, CDI e IPCA obtidos primariamente via API oficial BCB SGS (series 432, 1178, 4389 e 433)
 * com fallback BrasilAPI. Zero valores sinteticos hardcoded.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';

/**
 * Executa HTTP GET com suporte a transporte mockado para testes offline.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_indicators_http_get(string $url, int $timeoutSec = 4): array {
    $transport = $GLOBALS['grid402_indicators_http_transport'] ?? null;
    if (is_callable($transport)) {
        return $transport($url, $timeoutSec);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_USERAGENT => 'Grid402-OpenData/2.0 (+https://grid402.online)',
        CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
        CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        'ok' => ($httpCode === 200 && is_string($raw) && $raw !== ''),
        'status' => $httpCode,
        'body' => is_string($raw) ? $raw : '',
        'error' => $err !== '' ? $err : ($httpCode !== 200 ? "HTTP {$httpCode}" : null),
    ];
}

/**
 * Busca serie historica oficial no BCB SGS (bcdata.sgs.<serie>).
 *
 * @return array<int, array{data:string,valor:float}>|null
 */
function grid402_indicators_fetch_bcb_sgs_series(int $seriesId, int $lastCount = 1): ?array {
    $count = max(1, min(12, $lastCount));
    $url = "https://api.bcb.gov.br/dados/serie/bcdata.sgs.{$seriesId}/dados/ultimos/{$count}?formato=json";
    $resp = grid402_indicators_http_get($url, 4);
    if (empty($resp['ok'])) {
        return null;
    }

    $decoded = @json_decode((string) $resp['body'], true);
    if (!is_array($decoded) || empty($decoded)) {
        return null;
    }

    $points = [];
    foreach ($decoded as $row) {
        if (!is_array($row) || !isset($row['valor'])) {
            continue;
        }
        $valStr = str_replace(',', '.', trim((string) $row['valor']));
        if (!is_numeric($valStr)) {
            continue;
        }
        $points[] = [
            'data' => (string) ($row['data'] ?? ''),
            'valor' => (float) $valStr,
        ];
    }

    return !empty($points) ? $points : null;
}

function grid402_service_indicators(bool $forceRefresh = false): array {
    $cacheFile = defined('GRID402_FILE_INDICATORS') ? GRID402_FILE_INDICATORS : __DIR__ . '/../private_data/indicators_cache.json';
    $cacheTtl = 3600; // 1 hora
    $useOverride = is_callable($GLOBALS['grid402_indicators_http_transport'] ?? null);

    if (!$forceRefresh && !$useOverride && file_exists($cacheFile)) {
        $mtime = filemtime($cacheFile);
        if ($mtime !== false && (time() - $mtime) < $cacheTtl) {
            $cached = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['indicators']) && ((int) ($cached['schema_version'] ?? 1)) >= 2) {
                $cached['cached'] = true;
                return $cached;
            }
        }
    }

    $isoNow = gmdate('Y-m-d\TH:i:s\Z');
    $selicTarget = null;
    $selicDaily = null;
    $cdiAnnual = null;
    $ipcaMonthly = null;
    $ipca12m = null;
    $refDate = null;
    $ipcaRefMonth = null;
    $sourceLabel = 'Banco Central do Brasil (SGS) e IBGE';

    // 1. Tentativa primaria oficial: BCB SGS (432 Selic meta, 1178 Selic efetiva, 4389 CDI anual, 433 IPCA mensal 12m)
    $s432 = grid402_indicators_fetch_bcb_sgs_series(432, 1);
    $s1178 = grid402_indicators_fetch_bcb_sgs_series(1178, 1);
    $s4389 = grid402_indicators_fetch_bcb_sgs_series(4389, 1);
    $s433 = grid402_indicators_fetch_bcb_sgs_series(433, 12);

    if ($s432 !== null) {
        $last = end($s432);
        $selicTarget = $last['valor'];
        if (!empty($last['data']) && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $last['data'], $m)) {
            $refDate = "{$m[3]}-{$m[2]}-{$m[1]}";
        }
    }
    if ($s1178 !== null) {
        $last = end($s1178);
        $selicDaily = $last['valor'];
    }
    if ($s4389 !== null) {
        $last = end($s4389);
        $cdiAnnual = $last['valor'];
    }
    if ($s433 !== null) {
        $last = end($s433);
        $ipcaMonthly = $last['valor'];
        if (!empty($last['data']) && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $last['data'], $m)) {
            $ipcaRefMonth = "{$m[3]}-{$m[2]}";
        }
        $factor = 1.0;
        foreach ($s433 as $pt) {
            $factor *= (1.0 + ($pt['valor'] / 100.0));
        }
        $ipca12m = round(($factor - 1.0) * 100.0, 2);
    }

    // 2. Fallback secundario: BrasilAPI apenas para campos ainda faltantes
    if ($selicTarget === null || $cdiAnnual === null || $ipca12m === null) {
        $brResp = grid402_indicators_http_get('https://brasilapi.com.br/api/taxas/v1', 4);
        if (!empty($brResp['ok'])) {
            $brData = @json_decode((string) $brResp['body'], true);
            if (is_array($brData)) {
                $usedFallback = false;
                foreach ($brData as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $name = strtoupper((string) ($item['nome'] ?? ''));
                    $val = (float) ($item['valor'] ?? 0);
                    if ($name === 'SELIC' && $val > 0 && $selicTarget === null) {
                        $selicTarget = $val;
                        $usedFallback = true;
                    } elseif ($name === 'CDI' && $val > 0 && $cdiAnnual === null) {
                        $cdiAnnual = $val;
                        $selicDaily = $selicDaily ?? $val;
                        $usedFallback = true;
                    } elseif ($name === 'IPCA' && $val > 0 && $ipca12m === null) {
                        $ipca12m = $val;
                        $usedFallback = true;
                    }
                }
                if ($usedFallback && $s432 === null && $s4389 === null) {
                    $sourceLabel = 'Banco Central do Brasil / IBGE (via BrasilAPI fallback)';
                }
            }
        }
    }

    $hasValidRates = ($selicTarget !== null && $cdiAnnual !== null && $ipca12m !== null);

    if (!$hasValidRates) {
        if (!$useOverride && file_exists($cacheFile)) {
            $stale = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($stale) && isset($stale['indicators']) && ((int) ($stale['schema_version'] ?? 1)) >= 2) {
                $stale['cached'] = true;
                $stale['stale'] = true;
                $stale['stale_warning'] = 'BCB SGS / BrasilAPI temporarily unavailable; serving last verified real cache.';
                return $stale;
            }
        }

        return [
            'success' => false,
            'status' => 'DOWN',
            'service' => 'indicators',
            'error' => 'UpstreamUnavailable',
            'message' => 'BCB SGS and BrasilAPI economic indicators feeds are temporarily unavailable and no cached data exists. No synthetic rates generated and no fee charged.',
            'code' => 503,
            'timestamp' => $isoNow,
        ];
    }

    $selicDailyVal = $selicDaily ?? $cdiAnnual;
    $cdiDaily = round(((pow((1 + ($cdiAnnual / 100)), 1 / 252) - 1) * 100), 4);

    $result = [
        'success' => true,
        'schema_version' => 2,
        'status' => 'success',
        'service' => 'indicators',
        'timestamp' => $isoNow,
        'indicators' => [
            'selic_target' => $selicTarget,
            'selic_daily' => $selicDailyVal,
            'cdi_annual' => $cdiAnnual,
            'cdi_daily' => $cdiDaily,
            'ipca_12m' => $ipca12m,
            'ipca_monthly' => $ipcaMonthly,
            'reference_date' => $refDate ?? gmdate('Y-m-d'),
            'ipca_reference_month' => $ipcaRefMonth ?? gmdate('Y-m', strtotime('-1 month')),
        ],
        'source' => $sourceLabel,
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
 * Gera amostra estrutural estatica/mascarada (teaser) no HTTP 402 para o servico de Indicadores.
 * Nao consulta BCB/BrasilAPI nem entrega a Selic/CDI/IPCA reais antes do pagamento.
 */
function grid402_teaser_indicators(): array {
    return [
        'source' => 'Banco Central do Brasil (SGS) e IBGE',
        'preview_mode' => 'static_schema_sample',
        'indicators_available' => ['selic_target', 'selic_daily', 'cdi_annual', 'cdi_daily', 'ipca_12m', 'ipca_monthly'],
        'selic_target' => '[LOCKED — unlock via x402 or Session Pass]',
        'reference_date' => gmdate('Y-m-d'),
        'sample_schema' => [
            'selic_target' => 10.50,
            'selic_daily' => 10.40,
            'cdi_annual' => 10.40,
            'cdi_daily' => 0.0393,
            'ipca_12m' => 4.25,
            'ipca_monthly' => 0.35,
        ],
        'locked_fields' => [
            'selic_target',
            'selic_daily',
            'cdi_annual',
            'cdi_daily',
            'ipca_12m',
            'ipca_monthly',
            '_oracle_proof',
        ],
    ];
}
