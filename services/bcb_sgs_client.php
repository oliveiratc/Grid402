<?php
/**
 * Grid402 - Cliente Unificado para o Sistema Gerenciador de Series Temporais (BCB SGS)
 * Adapter Pattern: Driver Primario OData (pos-15/12/2026 via flag) + Driver Fallback Automatico REST.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';

/**
 * Retorna se o Driver OData do BCB SGS esta habilitado via configuracao/ambiente.
 */
function grid402_bcb_sgs_odata_enabled(): bool {
    $envVal = getenv('GRID402_BCB_SGS_ODATA_ENABLED');
    if ($envVal !== false && trim((string) $envVal) !== '') {
        return in_array(strtolower(trim((string) $envVal)), ['1', 'true', 'yes', 'on'], true);
    }

    $raw = defined('GRID402_BCB_SGS_ODATA_ENABLED')
        ? GRID402_BCB_SGS_ODATA_ENABLED
        : (function_exists('grid402_env') ? grid402_env('GRID402_BCB_SGS_ODATA_ENABLED', 'true') : 'true');

    if (is_bool($raw)) {
        return $raw;
    }

    return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
}

/**
 * Executa HTTP GET com suporte a transporte mockado para testes offline.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_bcb_sgs_http_get(string $url, int $timeoutSec = 4): array {
    $transport = $GLOBALS['grid402_bcb_sgs_http_transport'] ?? ($GLOBALS['grid402_indicators_http_transport'] ?? null);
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
 * Executa multiplas requisicoes HTTP GET em paralelo via curl_multi (ou mock sequencial em testes).
 *
 * @param array<string, string> $urlsByKey
 * @return array<string, array{ok:bool,status:int,body:string,error:?string}>
 */
function grid402_bcb_sgs_http_get_multi(array $urlsByKey, int $timeoutSec = 4): array {
    if (empty($urlsByKey)) {
        return [];
    }

    $transport = $GLOBALS['grid402_bcb_sgs_http_transport'] ?? ($GLOBALS['grid402_indicators_http_transport'] ?? null);
    if (is_callable($transport)) {
        $results = [];
        foreach ($urlsByKey as $key => $url) {
            $results[$key] = $transport($url, $timeoutSec);
        }
        return $results;
    }

    $mh = curl_multi_init();
    $handles = [];
    $sslVerify = defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true;

    foreach ($urlsByKey as $key => $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_USERAGENT => 'Grid402-OpenData/2.0 (+https://grid402.online)',
            CURLOPT_SSL_VERIFYPEER => $sslVerify,
            CURLOPT_SSL_VERIFYHOST => $sslVerify ? 2 : 0,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $handles[$key] = $ch;
        curl_multi_add_handle($mh, $ch);
    }

    $running = null;
    do {
        $mrc = curl_multi_exec($mh, $running);
        if ($running > 0) {
            curl_multi_select($mh, 0.2);
        }
    } while ($running > 0 && $mrc === CURLM_OK);

    $results = [];
    foreach ($handles as $key => $ch) {
        $raw = curl_multi_getcontent($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        $results[$key] = [
            'ok' => ($httpCode === 200 && is_string($raw) && $raw !== ''),
            'status' => $httpCode,
            'body' => is_string($raw) ? $raw : '',
            'error' => $err !== '' ? $err : ($httpCode !== 200 ? "HTTP {$httpCode}" : null),
        ];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);

    return $results;
}

/**
 * Converte data DD/MM/YYYY ou YYYY-MM-DD[T...] para YYYY-MM-DD.
 */
function grid402_bcb_sgs_normalize_date(string $rawDate): string {
    $trimmed = trim($rawDate);
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $trimmed, $m)) {
        return "{$m[3]}-{$m[2]}-{$m[1]}";
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $trimmed, $m)) {
        return $m[1];
    }
    return $trimmed;
}

/**
 * Normaliza resposta JSON do BCB SGS (REST array direto ou envelope OData {"value":[...]}).
 *
 * @return array<int, array{date:string,raw_date:string,value:float}>|null
 */
function grid402_bcb_sgs_parse_points(string $rawBody): ?array {
    $decoded = @json_decode($rawBody, true);
    if (!is_array($decoded)) {
        return null;
    }

    $rows = $decoded;
    if (isset($decoded['value']) && is_array($decoded['value'])) {
        $rows = $decoded['value'];
    }
    if (!is_array($rows) || empty($rows)) {
        return null;
    }

    $points = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $rawVal = $row['valor'] ?? ($row['Valor'] ?? ($row['value'] ?? null));
        if ($rawVal === null) {
            continue;
        }
        $valStr = str_replace(',', '.', trim((string) $rawVal));
        if (!is_numeric($valStr)) {
            continue;
        }
        $rawDate = (string) ($row['data'] ?? ($row['Data'] ?? ($row['date'] ?? '')));
        $isoDate = grid402_bcb_sgs_normalize_date($rawDate);

        $points[] = [
            'date' => $isoDate,
            'raw_date' => $rawDate !== '' ? $rawDate : $isoDate,
            'value' => (float) $valStr,
        ];
    }

    if (empty($points)) {
        return null;
    }

    usort($points, static function (array $a, array $b): int {
        return strcmp($a['date'], $b['date']);
    });

    return $points;
}

/**
 * Constroi URL para o Driver Primario OData do BCB SGS.
 *
 * @param array{mode?:string,last?:int,start?:string,end?:string} $opts
 */
function grid402_bcb_sgs_build_odata_url(int $seriesId, array $opts = []): string {
    $envBase = getenv('GRID402_BCB_SGS_ODATA_BASE_URL');
    if ($envBase !== false && trim((string) $envBase) !== '') {
        $baseUrl = rtrim(trim((string) $envBase), '/');
    } else {
        $baseUrl = rtrim((string) (defined('GRID402_BCB_SGS_ODATA_BASE_URL')
            ? GRID402_BCB_SGS_ODATA_BASE_URL
            : (function_exists('grid402_env') ? grid402_env('GRID402_BCB_SGS_ODATA_BASE_URL', 'https://www3.bcb.gov.br/sgspub/rest/odata') : 'https://www3.bcb.gov.br/sgspub/rest/odata')), '/');
    }

    $envTemplate = getenv('GRID402_BCB_SGS_ODATA_PATH_TEMPLATE');
    if ($envTemplate !== false && trim((string) $envTemplate) !== '') {
        $template = trim((string) $envTemplate);
    } else {
        $template = (string) (defined('GRID402_BCB_SGS_ODATA_PATH_TEMPLATE')
            ? GRID402_BCB_SGS_ODATA_PATH_TEMPLATE
            : (function_exists('grid402_env') ? grid402_env('GRID402_BCB_SGS_ODATA_PATH_TEMPLATE', '/Valores') : '/Valores'));
    }

    $hasSeriesPlaceholder = str_contains($template, '{series}');
    $path = $hasSeriesPlaceholder ? str_replace('{series}', (string) $seriesId, $template) : $template;
    if ($path !== '' && $path[0] !== '/') {
        $path = '/' . $path;
    }

    $filters = [];
    if (!$hasSeriesPlaceholder) {
        $filters[] = "CodigoSerie eq {$seriesId}";
    }

    $orderby = rawurlencode('Data desc');
    $mode = (string) ($opts['mode'] ?? 'last');
    if ($mode === 'range' && !empty($opts['start']) && !empty($opts['end'])) {
        $filters[] = "Data ge {$opts['start']}";
        $filters[] = "Data le {$opts['end']}";
        $filterParam = rawurlencode(implode(' and ', $filters));
        return "{$baseUrl}{$path}?\$filter={$filterParam}&\$orderby={$orderby}&\$top=121&\$format=json";
    }

    $last = max(1, min(120, (int) ($opts['last'] ?? 12)));
    if (!empty($filters)) {
        $filterParam = rawurlencode(implode(' and ', $filters));
        return "{$baseUrl}{$path}?\$filter={$filterParam}&\$orderby={$orderby}&\$top={$last}&\$format=json";
    }

    return "{$baseUrl}{$path}?\$orderby={$orderby}&\$top={$last}&\$format=json";
}

/**
 * Constroi URL para o Driver Fallback REST oficial do BCB SGS (api.bcb.gov.br).
 *
 * @param array{mode?:string,last?:int,start?:string,end?:string} $opts
 */
function grid402_bcb_sgs_build_rest_url(int $seriesId, array $opts = []): string {
    $mode = (string) ($opts['mode'] ?? 'last');
    if ($mode === 'range' && !empty($opts['start']) && !empty($opts['end'])) {
        $startBr = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $opts['start'], $ms)
            ? "{$ms[3]}/{$ms[2]}/{$ms[1]}"
            : (string) $opts['start'];
        $endBr = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $opts['end'], $me)
            ? "{$me[3]}/{$me[2]}/{$me[1]}"
            : (string) $opts['end'];
        return "https://api.bcb.gov.br/dados/serie/bcdata.sgs.{$seriesId}/dados?formato=json&dataInicial={$startBr}&dataFinal={$endBr}";
    }

    $last = max(1, min(120, (int) ($opts['last'] ?? 12)));
    return "https://api.bcb.gov.br/dados/serie/bcdata.sgs.{$seriesId}/dados/ultimos/{$last}?formato=json";
}

/**
 * Busca uma serie no BCB SGS tentando OData (quando habilitado) com fallback automatico para REST.
 *
 * @param array{mode?:string,last?:int,start?:string,end?:string} $opts
 * @return array{ok:bool,driver:?string,points:array<int,array{date:string,raw_date:string,value:float}>,error:?string}
 */
function grid402_bcb_sgs_fetch_series(int $seriesId, array $opts = ['mode' => 'last', 'last' => 12]): array {
    $lastError = null;

    if (grid402_bcb_sgs_odata_enabled()) {
        $odataUrl = grid402_bcb_sgs_build_odata_url($seriesId, $opts);
        $resp = grid402_bcb_sgs_http_get($odataUrl, 4);
        if (!empty($resp['ok'])) {
            $points = grid402_bcb_sgs_parse_points((string) $resp['body']);
            if ($points !== null) {
                return [
                    'ok' => true,
                    'driver' => 'odata',
                    'points' => $points,
                    'error' => null,
                ];
            }
            $lastError = 'OData returned empty or invalid payload';
        } else {
            $lastError = (string) ($resp['error'] ?? 'OData request failed');
        }
    }

    $restUrl = grid402_bcb_sgs_build_rest_url($seriesId, $opts);
    $restResp = grid402_bcb_sgs_http_get($restUrl, 4);
    if (!empty($restResp['ok'])) {
        $points = grid402_bcb_sgs_parse_points((string) $restResp['body']);
        if ($points !== null) {
            return [
                'ok' => true,
                'driver' => 'rest',
                'points' => $points,
                'error' => null,
            ];
        }
        $lastError = 'REST returned empty or invalid payload';
    } else {
        $lastError = (string) ($restResp['error'] ?? 'REST request failed');
    }

    return [
        'ok' => false,
        'driver' => null,
        'points' => [],
        'error' => $lastError ?? 'BCB SGS upstream unavailable',
    ];
}

/**
 * Busca lote de series em paralelo (OData quando habilitado + fallback REST automatico).
 *
 * @param array<string, array{series:int,last?:int,mode?:string,start?:string,end?:string}> $seriesSpecMap
 * @return array<string, array{ok:bool,driver:?string,points:array<int,array{date:string,raw_date:string,value:float}>,error:?string}>
 */
function grid402_bcb_sgs_fetch_batch(array $seriesSpecMap): array {
    if (empty($seriesSpecMap)) {
        return [];
    }

    $odataEnabled = grid402_bcb_sgs_odata_enabled();
    $primaryUrls = [];
    foreach ($seriesSpecMap as $key => $spec) {
        $seriesId = (int) $spec['series'];
        $opts = [
            'mode' => (string) ($spec['mode'] ?? 'last'),
            'last' => (int) ($spec['last'] ?? 12),
            'start' => $spec['start'] ?? null,
            'end' => $spec['end'] ?? null,
        ];
        $primaryUrls[$key] = $odataEnabled
            ? grid402_bcb_sgs_build_odata_url($seriesId, $opts)
            : grid402_bcb_sgs_build_rest_url($seriesId, $opts);
    }

    $primaryResponses = grid402_bcb_sgs_http_get_multi($primaryUrls, 4);
    $results = [];
    $fallbackUrls = [];

    foreach ($seriesSpecMap as $key => $spec) {
        $resp = $primaryResponses[$key] ?? ['ok' => false, 'body' => '', 'error' => 'No response'];
        if (!empty($resp['ok'])) {
            $points = grid402_bcb_sgs_parse_points((string) $resp['body']);
            if ($points !== null) {
                $results[$key] = [
                    'ok' => true,
                    'driver' => $odataEnabled ? 'odata' : 'rest',
                    'points' => $points,
                    'error' => null,
                ];
                continue;
            }
        }

        if ($odataEnabled) {
            $opts = [
                'mode' => (string) ($spec['mode'] ?? 'last'),
                'last' => (int) ($spec['last'] ?? 12),
                'start' => $spec['start'] ?? null,
                'end' => $spec['end'] ?? null,
            ];
            $fallbackUrls[$key] = grid402_bcb_sgs_build_rest_url((int) $spec['series'], $opts);
        } else {
            $results[$key] = [
                'ok' => false,
                'driver' => null,
                'points' => [],
                'error' => (string) ($resp['error'] ?? 'REST batch request failed'),
            ];
        }
    }

    if (!empty($fallbackUrls)) {
        $fallbackResponses = grid402_bcb_sgs_http_get_multi($fallbackUrls, 4);
        foreach ($fallbackUrls as $key => $url) {
            $resp = $fallbackResponses[$key] ?? ['ok' => false, 'body' => '', 'error' => 'No response'];
            if (!empty($resp['ok'])) {
                $points = grid402_bcb_sgs_parse_points((string) $resp['body']);
                if ($points !== null) {
                    $results[$key] = [
                        'ok' => true,
                        'driver' => 'rest',
                        'points' => $points,
                        'error' => null,
                    ];
                    continue;
                }
            }
            $results[$key] = [
                'ok' => false,
                'driver' => null,
                'points' => [],
                'error' => (string) ($resp['error'] ?? 'OData and REST fallback failed'),
            ];
        }
    }

    return $results;
}
