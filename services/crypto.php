<?php
/**
 * Grid402 - Micro-serviço de Criptoativos (Crypto Tickers)
 * Cotações spot de BTC, ETH, SOL e USDC via fonte de mercado terceira (Binance Public Spot API).
 * Zero valores sintéticos hardcoded: falha devolve apenas cache real anterior (stale: true) ou HTTP 503.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';

/**
 * Executa HTTP GET para o feed de criptoativos com suporte a transporte mockado em testes.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_crypto_http_get(string $url, int $timeoutSec = 4): array {
    $transport = $GLOBALS['grid402_crypto_http_transport'] ?? null;
    if (is_callable($transport)) {
        return $transport($url, $timeoutSec);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_USERAGENT => 'Grid402-Crypto/2.0 (+https://grid402.online)',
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

function grid402_service_crypto(bool $forceRefresh = false): array {
    $cacheFile = GRID402_FILE_CRYPTO;
    $cacheTtl = 120; // 120 segundos
    $useOverride = is_callable($GLOBALS['grid402_crypto_http_transport'] ?? null);

    if (!$forceRefresh && !$useOverride && file_exists($cacheFile)) {
        $mtime = filemtime($cacheFile);
        if ($mtime !== false && (time() - $mtime) < $cacheTtl) {
            $cached = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['tickers']) && ((int) ($cached['schema_version'] ?? 1)) >= 2) {
                $cached['cached'] = true;
                return $cached;
            }
        }
    }

    $pricesUsd = [];
    $resp = grid402_crypto_http_get('https://api.binance.com/api/v3/ticker/price', 4);
    if (!empty($resp['ok'])) {
        $items = @json_decode((string) $resp['body'], true);
        if (is_array($items)) {
            foreach ($items as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $sym = (string) ($it['symbol'] ?? '');
                $price = isset($it['price']) && is_numeric($it['price']) ? (float) $it['price'] : 0.0;
                if ($price <= 0.0) {
                    continue;
                }
                if ($sym === 'BTCUSDT') {
                    $pricesUsd['BTC'] = $price;
                } elseif ($sym === 'ETHUSDT') {
                    $pricesUsd['ETH'] = $price;
                } elseif ($sym === 'SOLUSDT') {
                    $pricesUsd['SOL'] = $price;
                }
            }
        }
    }

    $isoNow = gmdate('Y-m-d\TH:i:s\Z');

    if (empty($pricesUsd['BTC']) || empty($pricesUsd['ETH']) || empty($pricesUsd['SOL'])) {
        if (!$useOverride && file_exists($cacheFile)) {
            $stale = @json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($stale) && isset($stale['tickers']) && ((int) ($stale['schema_version'] ?? 1)) >= 2) {
                $stale['cached'] = true;
                $stale['stale'] = true;
                $stale['stale_warning'] = 'Third-party crypto ticker feed temporarily unavailable; serving last verified real cache.';
                return $stale;
            }
        }

        return [
            'success' => false,
            'service' => 'crypto',
            'status' => 'DOWN',
            'error' => 'UpstreamUnavailable',
            'message' => 'Third-party crypto spot feed (Binance) is temporarily unavailable and no cached data exists. No synthetic prices generated and no fee charged.',
            'code' => 503,
            'timestamp' => $isoNow,
        ];
    }

    $tickers = [
        'BTC' => [
            'symbol' => 'BTC',
            'name' => 'Bitcoin',
            'price_usd' => $pricesUsd['BTC'],
            'timestamp' => $isoNow,
        ],
        'ETH' => [
            'symbol' => 'ETH',
            'name' => 'Ethereum',
            'price_usd' => $pricesUsd['ETH'],
            'timestamp' => $isoNow,
        ],
        'SOL' => [
            'symbol' => 'SOL',
            'name' => 'Solana',
            'price_usd' => $pricesUsd['SOL'],
            'timestamp' => $isoNow,
        ],
        'USDC' => [
            'symbol' => 'USDC',
            'name' => 'USD Coin (Reference Peg)',
            'price_usd' => 1.0000,
            'network' => 'Base Mainnet (EVM 8453)',
            'token_contract' => GRID402_USDC_CONTRACT,
            'timestamp' => $isoNow,
        ],
    ];

    $payload = [
        'success' => true,
        'schema_version' => 2,
        'service' => 'crypto',
        'status' => 'UP',
        'network' => 'Base',
        'chain_id' => GRID402_CHAIN_ID,
        'timestamp' => $isoNow,
        'ttl_seconds' => $cacheTtl,
        'tickers' => $tickers,
        'source' => 'Binance Public Spot API (Third-Party Market Feed)',
        'source_category' => 'third_party_api',
        'legal_license' => 'Third-Party Market Feed (Binance Public API Terms) — Non-affiliative factual spot prices; provided AS-IS for informational purposes.',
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
