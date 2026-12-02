<?php
/**
 * Grid402 // Serviço de Cotações de Câmbio (Forex)
 * Fonte oficial primária: Banco Central do Brasil (PTAX Olinda).
 * Zero valores sintéticos hardcoded: falha de upstream devolve apenas cache real anterior marcado (stale: true) ou HTTP 503.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';

/**
 * Executa requisição HTTP GET para fontes de câmbio com suporte a transporte injetável em testes.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_forex_http_get(string $url, int $timeoutSec = 4): array {
    $transport = $GLOBALS['grid402_forex_http_transport'] ?? null;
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
 * Consulta boletins oficiais BCB Olinda PTAX dos últimos 7 dias para uma moeda (USD, EUR, GBP).
 *
 * @return array<string, mixed>|null
 */
function grid402_forex_fetch_bcb_ptax_currency(string $currencyCode, string $currencyName): ?array {
    $tzBrt = new DateTimeZone('America/Sao_Paulo');
    $endDt = new DateTimeImmutable('now', $tzBrt);
    $startDt = $endDt->modify('-7 days');

    $dataInicial = $startDt->format('m-d-Y');
    $dataFinal = $endDt->format('m-d-Y');
    $amp = chr(38);
    $url = 'https://olinda.bcb.gov.br/olinda/servico/PTAX/versao/v1/odata/'
        . "CotacaoMoedaPeriodo(moeda=@moeda,dataInicial=@dataInicial,dataFinalCotacao=@dataFinalCotacao)"
        . "?@moeda='" . rawurlencode($currencyCode) . "'"
        . $amp . "@dataInicial='{$dataInicial}'"
        . $amp . "@dataFinalCotacao='{$dataFinal}'"
        . $amp . '$orderby=' . rawurlencode('dataHoraCotacao desc')
        . $amp . '$top=10'
        . $amp . '$format=json';

    $resp = grid402_forex_http_get($url, 4);
    if (empty($resp['ok'])) {
        return null;
    }

    $json = @json_decode((string) $resp['body'], true);
    $rows = is_array($json['value'] ?? null) ? $json['value'] : [];
    if (empty($rows)) {
        return null;
    }

    // Prioriza boletim de Fechamento PTAX, ou boletim mais recente disponível
    $selected = $rows[0];
    $previous = $rows[1] ?? null;
    foreach ($rows as $idx => $row) {
        if (!is_array($row)) {
            continue;
        }
        $tipo = strtolower((string) ($row['tipoBoletim'] ?? ''));
        if (str_contains($tipo, 'fechamento')) {
            $selected = $row;
            $previous = $rows[$idx + 1] ?? $previous;
            break;
        }
    }

    $bid = (float) ($selected['cotacaoCompra'] ?? 0);
    $ask = (float) ($selected['cotacaoVenda'] ?? $bid);
    if ($bid <= 0.0 && $ask <= 0.0) {
        return null;
    }

    $prevBid = is_array($previous) ? (float) ($previous['cotacaoCompra'] ?? 0) : 0.0;
    $pctChange = ($prevBid > 0.0) ? round((($bid - $prevBid) / $prevBid) * 100, 4) : 0.0;

    $rawQuoteTime = trim((string) ($selected['dataHoraCotacao'] ?? ''));
    $quoteIso = gmdate('Y-m-d\TH:i:s\Z');
    if ($rawQuoteTime !== '') {
        try {
            $qDt = new DateTimeImmutable($rawQuoteTime, $tzBrt);
            $quoteIso = $qDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        } catch (Throwable $e) {
            // Mantém UTC atual se data do boletim não puder ser convertida
        }
    }

    return [
        'code' => $currencyCode,
        'name' => $currencyName,
        'bid' => $bid,
        'ask' => $ask,
        'high' => max($bid, $ask),
        'low' => min($bid, $ask),
        'pctChange' => $pctChange,
        'boletim' => (string) ($selected['tipoBoletim'] ?? 'PTAX'),
        'quote_timestamp' => $quoteIso,
        'timestamp' => $quoteIso,
    ];
}

function grid402_service_forex(bool $forceRefresh = false): array {
    $cacheFile = GRID402_FILE_FOREX;
    $cacheTtl = 300; // 5 minutos de TTL
    $useOverride = is_callable($GLOBALS['grid402_forex_http_transport'] ?? null);

    if (!$forceRefresh && !$useOverride && file_exists($cacheFile)) {
        $mtime = filemtime($cacheFile);
        if ($mtime !== false && (time() - $mtime) < $cacheTtl) {
            $cached = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['rates']) && !empty($cached['rates']['USD']['bid'])) {
                $cached['cached'] = true;
                return $cached;
            }
        }
    }

    $isoNow = gmdate('Y-m-d\TH:i:s\Z');
    $currencies = [
        'USD' => 'Dólar Americano (PTAX BCB)',
        'EUR' => 'Euro (PTAX BCB)',
        'GBP' => 'Libra Esterlina (PTAX BCB)',
    ];

    $rates = [];
    foreach ($currencies as $code => $name) {
        $entry = grid402_forex_fetch_bcb_ptax_currency($code, $name);
        if (is_array($entry)) {
            $rates[$code] = $entry;
        }
    }

    $source = 'Banco Central do Brasil (PTAX Olinda)';
    $sourceCategory = 'official_open_data';

    if (empty($rates)) {
        if (!$useOverride && file_exists($cacheFile)) {
            $prev = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($prev) && isset($prev['rates']) && !empty($prev['rates'])) {
                $prev['cached'] = true;
                $prev['stale'] = true;
                $prev['stale_warning'] = 'BCB Olinda PTAX temporarily unavailable; serving last verified real cache.';
                return $prev;
            }
        }

        return [
            'success' => false,
            'service' => 'forex',
            'status' => 'DOWN',
            'error' => 'UpstreamUnavailable',
            'message' => 'Banco Central do Brasil (PTAX Olinda) is temporarily unavailable and no cached rates exist. No synthetic values generated and no fee charged.',
            'code' => 503,
            'timestamp' => $isoNow,
        ];
    }

    $payload = [
        'success' => true,
        'service' => 'forex',
        'status' => 'UP',
        'base' => 'BRL',
        'timestamp' => $isoNow,
        'response_timestamp' => $isoNow,
        'ttl_seconds' => $cacheTtl,
        'rates' => $rates,
        'source' => $source,
        'source_category' => $sourceCategory,
        'legal_license' => 'Dados Abertos Governamentais do Banco Central do Brasil (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
        'cached' => false,
        'stale' => false,
    ];

    if (!$useOverride) {
        if (function_exists('grid402_atomic_write')) {
            grid402_atomic_write($cacheFile, $payload);
        } else {
            @file_put_contents($cacheFile, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }

    return $payload;
}
