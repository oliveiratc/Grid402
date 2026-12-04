<?php
/**
 * Grid402 - Calendário Financeiro Mundial e Câmbio Global G10/BCE (/api/v1/global-markets)
 * Fontes:
 * 1. Algoritmo determinístico de calendários bancários e bolsas: US (NYSE/Fed), EU (TARGET2/BCE), UK (LSE), BR (B3/ANBIMA).
 * 2. Taxas de referência cambial do Banco Central Europeu (ECB Open Data / Frankfurter) para 30+ moedas.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';

/**
 * Calcula a data do Domingo de Páscoa para um dado ano (Algoritmo de Meeus/Jones/Butcher)
 */
function grid402_easter_sunday(int $year): DateTimeImmutable {
    $a = $year % 19;
    $b = intdiv($year, 100);
    $c = $year % 100;
    $d = intdiv($b, 4);
    $e = $b % 4;
    $f = intdiv($b + 8, 25);
    $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4);
    $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $month = intdiv($h + $l - 7 * $m + 114, 31);
    $day = (($h + $l - 7 * $m + 114) % 31) + 1;

    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day), new DateTimeZone('UTC'));
}

/**
 * Ajusta feriado fixo nos EUA (regra NYSE/Federal Reserve: sábado -> sexta anterior, domingo -> segunda seguinte)
 */
function grid402_us_observed_date(int $year, int $month, int $day): string {
    $dt = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day), new DateTimeZone('UTC'));
    $dow = (int) $dt->format('N'); // 1=Seg .. 7=Dom
    if ($dow === 6) {
        return $dt->modify('-1 day')->format('Y-m-d');
    }
    if ($dow === 7) {
        return $dt->modify('+1 day')->format('Y-m-d');
    }
    return $dt->format('Y-m-d');
}

/**
 * Retorna a enésima ocorrência de um dia da semana em um mês
 */
function grid402_nth_weekday_of_month(int $year, int $month, int $weekdayIso, int $nth): string {
    $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC'));
    $firstDow = (int) $first->format('N');
    $offset = ($weekdayIso - $firstDow + 7) % 7;
    $day = 1 + $offset + ($nth - 1) * 7;
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

/**
 * Retorna a última ocorrência de um dia da semana em um mês
 */
function grid402_last_weekday_of_month(int $year, int $month, int $weekdayIso): string {
    $last = (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC')))->modify('last day of this month');
    $lastDow = (int) $last->format('N');
    $offset = ($lastDow - $weekdayIso + 7) % 7;
    return $last->modify("-{$offset} days")->format('Y-m-d');
}

/**
 * Gera a lista determinística de feriados de mercado para o ano e centro financeiro selecionados
 */
function grid402_get_market_holidays(string $market, int $year): array {
    $market = strtoupper(trim($market));
    $easter = grid402_easter_sunday($year);
    $goodFriday = $easter->modify('-2 days')->format('Y-m-d');
    $easterMonday = $easter->modify('+1 day')->format('Y-m-d');

    if ($market === 'EU') {
        // BCE / TARGET2 Closing Days
        return [
            sprintf('%04d-01-01', $year) => "New Year's Day (TARGET2)",
            $goodFriday => 'Good Friday (TARGET2)',
            $easterMonday => 'Easter Monday (TARGET2)',
            sprintf('%04d-05-01', $year) => 'Labour Day (TARGET2)',
            sprintf('%04d-12-25', $year) => 'Christmas Day (TARGET2)',
            sprintf('%04d-12-26', $year) => 'Christmas Holiday / Boxing Day (TARGET2)',
        ];
    }

    if ($market === 'UK') {
        // London Stock Exchange (LSE) Bank Holidays principais
        return [
            grid402_us_observed_date($year, 1, 1) => "New Year's Day (UK Bank Holiday)",
            $goodFriday => 'Good Friday (LSE)',
            $easterMonday => 'Easter Monday (LSE)',
            grid402_nth_weekday_of_month($year, 5, 1, 1) => 'Early May Bank Holiday (LSE)',
            grid402_last_weekday_of_month($year, 5, 1) => 'Spring Bank Holiday (LSE)',
            grid402_last_weekday_of_month($year, 8, 1) => 'Summer Bank Holiday (LSE)',
            grid402_us_observed_date($year, 12, 25) => 'Christmas Day (LSE)',
            grid402_us_observed_date($year, 12, 26) => 'Boxing Day (LSE)',
        ];
    }

    if ($market === 'BR') {
        // Brasil (calculado de forma independente com base em leis federais)
        $carnivalMon = $easter->modify('-48 days')->format('Y-m-d');
        $carnivalTue = $easter->modify('-47 days')->format('Y-m-d');
        $corpusChristi = $easter->modify('+60 days')->format('Y-m-d');
        $holidaysBr = [
            sprintf('%04d-01-01', $year) => 'Confraternização Universal (BR)',
            $carnivalMon => 'Segunda-feira de Carnaval (BR Bancário)',
            $carnivalTue => 'Terça-feira de Carnaval (BR Bancário)',
            $goodFriday => 'Sexta-feira da Paixão (BR)',
            sprintf('%04d-04-21', $year) => 'Tiradentes (BR)',
            sprintf('%04d-05-01', $year) => 'Dia do Trabalho (BR)',
            $corpusChristi => 'Corpus Christi (BR Bancário)',
            sprintf('%04d-09-07', $year) => 'Independência do Brasil (BR)',
            sprintf('%04d-10-12', $year) => 'Nossa Senhora Aparecida (BR)',
            sprintf('%04d-11-02', $year) => 'Finados (BR)',
            sprintf('%04d-11-15', $year) => 'Proclamação da República (BR)',
        ];
        // Lei nº 14.759/2023 tornou o Dia da Consciência Negra feriado nacional a partir de 2024
        if ($year >= 2024) {
            $holidaysBr[sprintf('%04d-11-20', $year)] = 'Dia Nacional de Zumbi e da Consciência Negra (Lei 14.759/2023)';
        }
        $holidaysBr[sprintf('%04d-12-25', $year)] = 'Natal (BR)';
        return $holidaysBr;
    }

    // Default: US (NYSE / Federal Reserve)
    return [
        grid402_us_observed_date($year, 1, 1) => "New Year's Day (NYSE/Fed)",
        grid402_nth_weekday_of_month($year, 1, 1, 3) => 'Martin Luther King Jr. Day (NYSE/Fed)',
        grid402_nth_weekday_of_month($year, 2, 1, 3) => "Washington's Birthday / Presidents' Day (NYSE/Fed)",
        $goodFriday => 'Good Friday (NYSE)',
        grid402_last_weekday_of_month($year, 5, 1) => 'Memorial Day (NYSE/Fed)',
        grid402_us_observed_date($year, 6, 19) => 'Juneteenth National Independence Day (NYSE/Fed)',
        grid402_us_observed_date($year, 7, 4) => 'Independence Day (NYSE/Fed)',
        grid402_nth_weekday_of_month($year, 9, 1, 1) => 'Labor Day (NYSE/Fed)',
        grid402_nth_weekday_of_month($year, 11, 4, 4) => 'Thanksgiving Day (NYSE/Fed)',
        grid402_us_observed_date($year, 12, 25) => 'Christmas Day (NYSE/Fed)',
    ];
}

/**
 * Executa HTTP GET para feeds cambiais do BCE/Frankfurter com suporte a transporte mockado em testes.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_global_markets_http_get(string $url, int $timeoutSec = 4): array {
    $transport = $GLOBALS['grid402_global_markets_http_transport'] ?? null;
    if (is_callable($transport)) {
        return $transport($url, $timeoutSec);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_USERAGENT => 'Grid402-GlobalOracle/2.0 (+https://grid402.online)',
        CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
        CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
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
 * Obtém as taxas globais do Banco Central Europeu (Frankfurter / XML oficial BCE).
 * Zero valores sintéticos hardcoded: falha devolve apenas cache real marcado como stale ou null.
 */
function grid402_fetch_ecb_global_rates(string $base = 'USD'): ?array {
    $base = strtoupper(trim($base));
    if (!preg_match('/^[A-Z]{3}$/', $base)) {
        $base = 'USD';
    }

    $cacheFile = defined('GRID402_FILE_GLOBAL_MARKETS') ? GRID402_FILE_GLOBAL_MARKETS : (GRID402_PRIVATE_DIR . '/global_markets_cache.json');
    $cacheTtl = 900; // 15 minutos
    $cacheStore = [];
    $useOverride = is_callable($GLOBALS['grid402_global_markets_http_transport'] ?? null);

    if (!$useOverride && file_exists($cacheFile)) {
        $rawCache = @file_get_contents($cacheFile);
        $cacheStore = $rawCache ? (@json_decode($rawCache, true) ?: []) : [];
        if (
            isset($cacheStore[$base]['data'])
            && ((int) ($cacheStore[$base]['schema_version'] ?? 1)) >= 2
            && (time() - (int) ($cacheStore[$base]['cached_at'] ?? 0)) < $cacheTtl
        ) {
            return $cacheStore[$base]['data'];
        }
    }

    $ratesData = null;

    // 1. Primário: Frankfurter Open Data (ECB Reference Rates)
    $resp = grid402_global_markets_http_get('https://api.frankfurter.app/latest?from=' . rawurlencode($base), 3);
    if (!empty($resp['ok'])) {
        $json = @json_decode((string) $resp['body'], true);
        if (is_array($json) && !empty($json['rates'])) {
            $ratesData = [
                'base_currency' => (string) ($json['base'] ?? $base),
                'quote_date' => (string) ($json['date'] ?? gmdate('Y-m-d')),
                'rates' => $json['rates'],
                'stale' => false,
            ];
        }
    }

    // 2. Fallback oficial direto: XML diário do Banco Central Europeu (eurofxref-daily.xml)
    if ($ratesData === null) {
        $ecbResp = grid402_global_markets_http_get('https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml', 4);
        if (!empty($ecbResp['ok']) && function_exists('simplexml_load_string')) {
            $prevErr = libxml_use_internal_errors(true);
            $xml = @simplexml_load_string((string) $ecbResp['body'], 'SimpleXMLElement', LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($prevErr);
            if ($xml !== false) {
                $eurRates = ['EUR' => 1.0];
                $quoteDate = gmdate('Y-m-d');
                foreach ($xml->xpath('//*[local-name()="Cube"][@time]') ?: [] as $timeCube) {
                    $tAttr = trim((string) ($timeCube['time'] ?? ''));
                    if ($tAttr !== '') {
                        $quoteDate = $tAttr;
                    }
                    foreach ($timeCube->xpath('./*[local-name()="Cube"][@currency][@rate]') ?: [] as $cNode) {
                        $cur = strtoupper(trim((string) ($cNode['currency'] ?? '')));
                        $rate = (float) ($cNode['rate'] ?? 0);
                        if ($cur !== '' && $rate > 0.0) {
                            $eurRates[$cur] = $rate;
                        }
                    }
                }
                if (isset($eurRates[$base]) && $eurRates[$base] > 0.0) {
                    $basePerEur = $eurRates[$base];
                    $converted = [];
                    foreach ($eurRates as $cur => $val) {
                        if ($cur !== $base) {
                            $converted[$cur] = round($val / $basePerEur, 6);
                        }
                    }
                    if (!empty($converted)) {
                        $ratesData = [
                            'base_currency' => $base,
                            'quote_date' => $quoteDate,
                            'rates' => $converted,
                            'stale' => false,
                        ];
                    }
                }
            }
        }
    }

    // 3. Fallback apenas com cache real anterior marcado explicitamente como stale
    if ($ratesData === null) {
        if (!$useOverride && isset($cacheStore[$base]['data']) && ((int) ($cacheStore[$base]['schema_version'] ?? 1)) >= 2) {
            $staleData = $cacheStore[$base]['data'];
            $staleData['stale'] = true;
            return $staleData;
        }
        return null;
    }

    if (!$useOverride) {
        $cacheStore[$base] = [
            'schema_version' => 2,
            'cached_at' => time(),
            'data' => $ratesData,
        ];
        if (function_exists('grid402_atomic_write')) {
            grid402_atomic_write($cacheFile, $cacheStore);
        } else {
            @file_put_contents($cacheFile, json_encode($cacheStore, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
    }

    return $ratesData;
}

/**
 * Executa a consulta de Calendário Financeiro Mundial e Câmbio Global G10/BCE
 */
function grid402_service_global_markets(string $market = 'US', string $dateStr = '', string $baseCurrency = 'USD'): array {
    $market = strtoupper(trim($market));
    if (!in_array($market, ['US', 'EU', 'UK', 'BR'], true)) {
        $market = 'US';
    }

    $dateStr = trim($dateStr);
    if ($dateStr === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        $dateStr = gmdate('Y-m-d');
    }

    try {
        $dt = new DateTimeImmutable($dateStr, new DateTimeZone('UTC'));
    } catch (Exception $e) {
        $dt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $dateStr = $dt->format('Y-m-d');
    }

    $fxData = grid402_fetch_ecb_global_rates($baseCurrency);
    $isoNow = gmdate('Y-m-d\TH:i:s\Z');
    if ($fxData === null || empty($fxData['rates'])) {
        return [
            'success' => false,
            'service' => 'global-markets',
            'status' => 'DOWN',
            'error' => 'UpstreamUnavailable',
            'message' => 'ECB/Frankfurter reference FX rates are temporarily unavailable and no cached rates exist. No synthetic FX values generated and no fee charged.',
            'code' => 503,
            'timestamp' => $isoNow,
        ];
    }

    $year = (int) $dt->format('Y');
    $holidays = grid402_get_market_holidays($market, $year);
    $nextYearHolidays = grid402_get_market_holidays($market, $year + 1);
    $allHolidays = $holidays + $nextYearHolidays;

    $dow = (int) $dt->format('N');
    $isWeekend = ($dow >= 6);
    $holidayName = $allHolidays[$dateStr] ?? null;
    $isBusinessDay = (!$isWeekend && $holidayName === null);

    // Calcula o próximo dia útil bancário
    $cursor = $dt;
    for ($i = 0; $i < 15; $i++) {
        $cursor = $cursor->modify('+1 day');
        $cStr = $cursor->format('Y-m-d');
        $cDow = (int) $cursor->format('N');
        if ($cDow < 6 && !isset($allHolidays[$cStr])) {
            break;
        }
    }
    $nextBusinessDay = $cursor->format('Y-m-d');

    $marketNames = [
        'US' => 'United States (NYSE / Federal Reserve reference calendar)',
        'EU' => 'Eurozone (TARGET2 reference calendar)',
        'UK' => 'United Kingdom (London banking reference calendar)',
        'BR' => 'Brazil (National statutory banking calendar)',
    ];

    return [
        'success' => true,
        'service' => 'global-markets',
        'status' => 'UP',
        'market' => $market,
        'market_name' => $marketNames[$market],
        'date_checked' => $dateStr,
        'day_of_week' => $dt->format('l'),
        'is_business_day' => $isBusinessDay,
        'is_weekend' => $isWeekend,
        'is_holiday' => ($holidayName !== null),
        'holiday_name' => $holidayName,
        'next_business_day' => $nextBusinessDay,
        'fx_reference' => [
            'provider' => 'European Central Bank (ECB Reference Rates)',
            'base_currency' => $fxData['base_currency'],
            'quote_date' => $fxData['quote_date'],
            'currencies_count' => count($fxData['rates']),
            'rates' => $fxData['rates'],
            'stale' => !empty($fxData['stale']),
        ],
        'market_holidays_calendar' => $holidays,
        'source_category' => 'official_open_data',
        'legal_license' => 'Statutory Holiday Rules & European Central Bank (ECB) Reference Rates',
        'ecb_attribution' => 'Source: European Central Bank (ECB). Published free of charge; the ECB is not responsible for and does not endorse this service.',
        'trademark_disclaimer' => 'Independent calendar computation; not affiliated with or endorsed by NYSE, Federal Reserve, ECB, LSE, B3, ANBIMA, or Febraban.',
        'timestamp' => $isoNow,
        'response_timestamp' => $isoNow,
        'source' => 'ECB Reference Rates + Independent Statutory Exchange Calendar',
    ];
}

/**
 * Gera a prévia estrutural estática/mascarada (Teaser HTTP 402) para o endpoint Global Markets.
 * Não consulta o ECB/Frankfurter nem executa o cálculo real de pregão/feriado antes do pagamento.
 */
function grid402_preview_global_markets(string $market = 'US', string $dateStr = '', string $baseCurrency = 'USD'): array {
    $market = strtoupper(trim($market));
    if (!in_array($market, ['US', 'EU', 'UK', 'BR'], true)) {
        $market = 'US';
    }

    $dateStr = trim($dateStr);
    if ($dateStr === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        $dateStr = gmdate('Y-m-d');
    }

    $base = strtoupper(trim($baseCurrency));
    if (!preg_match('/^[A-Z]{3}$/', $base)) {
        $base = 'USD';
    }

    $marketNames = [
        'US' => 'United States (NYSE / Federal Reserve)',
        'EU' => 'Eurozone (ECB / TARGET2 Settlement)',
        'UK' => 'United Kingdom (London Stock Exchange / Bank of England)',
        'BR' => 'Brazil (B3 / ANBIMA Financial Calendar)',
    ];

    return [
        'market' => $market,
        'market_name' => $marketNames[$market],
        'date_checked' => $dateStr,
        'preview_mode' => 'static_schema_sample',
        'is_business_day' => '[LOCKED — unlock via x402 or Session Pass]',
        'fx_base' => $base,
        'currencies_available' => '30+ global ECB reference currencies',
        'sample_schema' => [
            'is_business_day' => true,
            'is_holiday' => false,
            'next_business_day' => 'YYYY-MM-DD',
            'fx_reference' => [
                'provider' => 'European Central Bank (ECB Open Data)',
                'base_currency' => 'USD',
                'rates' => ['EUR' => 0.92, 'GBP' => 0.79, 'BRL' => 5.42],
            ],
        ],
    ];
}
