<?php
/**
 * Grid402 // Painel Administrativo de Monitoramento e Faturamento em Tempo Real
 * 
 * Protegido por autenticação segura de sessão com Bcrypt e Zero-DB.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/logger.php';
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/growth.php';
require_once __DIR__ . '/facilitator.php';
require_once __DIR__ . '/x402.php';
if (is_file(__DIR__ . '/services/geoip.php')) {
    require_once __DIR__ . '/services/geoip.php';
}
require_once __DIR__ . '/services/forex.php';
require_once __DIR__ . '/services/mercadopago.php';
require_once __DIR__ . '/services/sanctions_index.php';
require_once __DIR__ . '/services/admin_insights.php';
if (is_file(__DIR__ . '/services/x402scan.php')) {
    require_once __DIR__ . '/services/x402scan.php';
}
if (is_file(__DIR__ . '/services/trend_analyzer.php')) {
    require_once __DIR__ . '/services/trend_analyzer.php';
}
if (is_file(__DIR__ . '/services/backup_manager.php')) {
    require_once __DIR__ . '/services/backup_manager.php';
}
if (is_file(__DIR__ . '/services/mp_subscriptions.php')) {
    require_once __DIR__ . '/services/mp_subscriptions.php';
}
if (is_file(__DIR__ . '/services/mcp_metrics.php')) {
    require_once __DIR__ . '/services/mcp_metrics.php';
}
require_once __DIR__ . '/includes/admin_auth_guard.php';

/**
 * Retorna snapshot seguro (sem segredos) do estado do facilitador x402, coletor, sanções e Telegram.
 */
function grid402_admin_runtime_status(): array {
    $facMode = defined('GRID402_FACILITATOR_MODE') ? (string) GRID402_FACILITATOR_MODE : 'settle';
    $facUrl = defined('GRID402_FACILITATOR_URL') ? (string) GRID402_FACILITATOR_URL : '';
    $facHost = $facUrl !== '' ? (string) (parse_url($facUrl, PHP_URL_HOST) ?: '') : '';
    $authMode = function_exists('grid402_facilitator_auth_mode') ? grid402_facilitator_auth_mode() : 'public';
    $x402Network = defined('GRID402_X402_NETWORK') ? (string) GRID402_X402_NETWORK : 'base';
    $cdpConfigured = function_exists('grid402_cdp_credentials_configured') && grid402_cdp_credentials_configured();
    $solanaEnabled = function_exists('grid402_is_solana_x402_enabled') && grid402_is_solana_x402_enabled();
    $sodiumAvailable = function_exists('sodium_crypto_sign_detached');
    $activeMap = function_exists('grid402_facilitator_active_map') ? grid402_facilitator_active_map() : [];
    $primaryNet = ($x402Network === 'base-sepolia') ? 'eip155:84532' : 'eip155:8453';
    $primaryBase = (string) ($activeMap[$primaryNet]['primary'] ?? ($cdpConfigured ? 'cdp' : 'payai'));
    $primaryUrl = (string) ($activeMap[$primaryNet]['url'] ?? $facUrl);
    $primaryHost = $primaryUrl !== '' ? (string) (parse_url($primaryUrl, PHP_URL_HOST) ?: $facHost) : $facHost;
    $fallbackUrl = (string) ($activeMap[$primaryNet]['fallback_url'] ?? '');
    $fallbackHost = $fallbackUrl !== '' ? (string) (parse_url($fallbackUrl, PHP_URL_HOST) ?: '') : '';

    $summaryFile = defined('GRID402_FILE_FREE') ? GRID402_FILE_FREE : '';
    $summaryExists = ($summaryFile !== '' && file_exists($summaryFile));
    $summaryMtime = $summaryExists ? (int) @filemtime($summaryFile) : 0;
    $summaryAgeSec = ($summaryExists && $summaryMtime > 0) ? max(0, time() - $summaryMtime) : null;

    $tg = function_exists('grid402_telegram_runtime_status')
        ? grid402_telegram_runtime_status()
        : ['configured' => false, 'disabled' => false, 'token_configured' => false, 'chat_id_configured' => false, 'last_status' => null];

    $rapid = function_exists('grid402_rapidapi_runtime_status')
        ? grid402_rapidapi_runtime_status()
        : [
            'configured' => defined('GRID402_RAPIDAPI_PROXY_SECRET') && strlen((string) GRID402_RAPIDAPI_PROXY_SECRET) >= 16,
            'source' => 'env',
        ];
    $multiChainCount = function_exists('grid402_build_accepts')
        ? count(grid402_build_accepts(defined('GRID402_USDC_REQUIRED_RAW') ? (int) GRID402_USDC_REQUIRED_RAW : 5000))
        : 1;
    $mpToken = function_exists('grid402_mp_access_token') ? grid402_mp_access_token() : '';
    $mpSandbox = function_exists('grid402_mp_is_sandbox') ? grid402_mp_is_sandbox() : false;
    $sanctionsStatus = function_exists('grid402_sanctions_index_summary')
        ? grid402_sanctions_index_summary()
        : ['available' => false, 'freshness_status' => 'UNAVAILABLE', 'total_entities' => 0, 'total_addresses' => 0, 'age_hours' => null];

    return [
        'facilitator' => [
            'mode' => $facMode,
            'auth_mode' => $authMode,
            'host' => $primaryHost !== '' ? $primaryHost : $facHost,
            'primary_base' => $primaryBase,
            'fallback_host' => $fallbackHost,
            'cdp_configured' => $cdpConfigured,
            'solana_enabled' => $solanaEnabled,
            'sodium_available' => $sodiumAvailable,
            'network' => $x402Network,
            'multichain_accepts' => $multiChainCount,
            'active_map' => $activeMap,
        ],
        'collector' => [
            'summary_exists' => $summaryExists,
            'summary_age_sec' => $summaryAgeSec,
            'summary_stale' => ($summaryAgeSec === null || $summaryAgeSec > 600),
        ],
        'sanctions_index' => $sanctionsStatus,
        'telegram' => $tg,
        'rapidapi' => $rapid,
        'mercadopago' => [
            'configured' => ($mpToken !== ''),
            'sandbox' => $mpSandbox,
        ],
    ];
}

/**
 * Formata um timestamp ISO-8601 UTC exibindo o horario de Brasilia (BRT, America/Sao_Paulo)
 * como linha principal e o horario UTC original como referencia secundaria.
 *
 * @return array{brt: string, utc: string}
 */
function grid402_admin_format_brt_utc(string $isoUtc, bool $timeOnly = false): array {
    $trimmed = trim($isoUtc);
    if ($trimmed === '') {
        return ['brt' => '-', 'utc' => ''];
    }
    try {
        $dtUtc = new DateTimeImmutable($trimmed, new DateTimeZone('UTC'));
        $dtBrt = $dtUtc->setTimezone(new DateTimeZone('America/Sao_Paulo'));
        if ($timeOnly) {
            return [
                'brt' => $dtBrt->format('H:i:s') . ' BRT',
                'utc' => $dtUtc->format('H:i:s') . ' UTC',
            ];
        }
        return [
            'brt' => $dtBrt->format('d/m H:i:s') . ' BRT',
            'utc' => $trimmed,
        ];
    } catch (Throwable $e) {
        return [
            'brt' => $timeOnly ? substr($trimmed, 11, 8) : $trimmed,
            'utc' => '',
        ];
    }
}

/**
 * Consulta os saldos on-chain em USDC (Base, Polygon, Arbitrum e Solana + status ATA USDC)
 * e ETH (Base) da carteira oficial com cache de 60s em GRID402_PRIVATE_DIR.
 */
function grid402_get_oracle_wallet_balances(bool $forceRefresh = false): array {
    $privateDir = defined('GRID402_PRIVATE_DIR') ? rtrim((string) GRID402_PRIVATE_DIR, '/\\') : (__DIR__ . '/private_data');
    $cacheFile = $privateDir . '/wallet_balance_cache.json';
    $now = time();
    $cacheTtl = 60; // 60 segundos de cache

    if (!$forceRefresh && file_exists($cacheFile)) {
        $cacheRaw = @file_get_contents($cacheFile);
        $cached = $cacheRaw ? @json_decode($cacheRaw, true) : null;
        if (is_array($cached) && isset($cached['cached_at']) && ($now - (int)$cached['cached_at']) < $cacheTtl) {
            return $cached;
        }
    }

    $oracleAddress = defined('GRID402_WALLET_ADDRESS') ? (string) GRID402_WALLET_ADDRESS : '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90';
    $usdcContract = defined('GRID402_USDC_CONTRACT') ? (string) GRID402_USDC_CONTRACT : '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913';
    $solAddress = defined('GRID402_SOLANA_WALLET_ADDRESS') ? trim((string) GRID402_SOLANA_WALLET_ADDRESS) : 'CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C';
    $solUsdcMint = defined('GRID402_SOLANA_USDC_MINT') ? trim((string) GRID402_SOLANA_USDC_MINT) : 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';

    // Base Mainnet: publicnode como primario (evita base.llamarpc.com 525 e mainnet.base.org 429)
    $baseRpcUrls = [
        'https://base-rpc.publicnode.com',
        'https://1rpc.io/base',
    ];
    $customBaseRpc = defined('GRID402_BASE_RPC_URL') ? trim((string) GRID402_BASE_RPC_URL) : '';
    if ($customBaseRpc !== '' && str_starts_with($customBaseRpc, 'https://') && !str_contains($customBaseRpc, 'llamarpc.com')) {
        if ($customBaseRpc !== 'https://mainnet.base.org') {
            array_unshift($baseRpcUrls, $customBaseRpc);
        } else {
            $baseRpcUrls[] = $customBaseRpc;
        }
        $baseRpcUrls = array_values(array_unique($baseRpcUrls));
    }

    $polygonRpcUrls = [
        'https://polygon-bor-rpc.publicnode.com',
        'https://1rpc.io/matic',
    ];
    $arbitrumRpcUrls = [
        'https://arbitrum-one-rpc.publicnode.com',
        'https://arb1.arbitrum.io/rpc',
        'https://1rpc.io/arb',
    ];
    $solanaRpcUrls = [
        'https://solana-rpc.publicnode.com',
        'https://api.mainnet-beta.solana.com',
    ];
    $customSolRpc = defined('GRID402_SOLANA_RPC_URL') ? trim((string) GRID402_SOLANA_RPC_URL) : '';
    if ($customSolRpc !== '' && str_starts_with($customSolRpc, 'https://')) {
        array_unshift($solanaRpcUrls, $customSolRpc);
        $solanaRpcUrls = array_values(array_unique($solanaRpcUrls));
    }

    // Helper interno para executar lote JSON-RPC em paralelo via curl_multi (reduz latencia cold de ~12s para ~1s)
    $execRpcBatch = static function (array $jobs, int $timeoutSec = 2): array {
        $results = [];
        foreach ($jobs as $k => $_job) {
            $results[$k] = null;
        }
        if (empty($jobs)) {
            return $results;
        }

        $runRound = static function (array $roundJobs) use ($timeoutSec): array {
            $roundOut = [];
            if (!function_exists('curl_multi_init')) {
                foreach ($roundJobs as $k => $item) {
                    $ch = curl_init($item['url']);
                    curl_setopt_array($ch, [
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => $item['payload'],
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                        CURLOPT_TIMEOUT => $timeoutSec,
                        CURLOPT_CONNECTTIMEOUT => min(2, $timeoutSec),
                        CURLOPT_USERAGENT => 'Grid402-Admin-Probe/2.1',
                        CURLOPT_SSL_VERIFYPEER => true,
                        CURLOPT_SSL_VERIFYHOST => 2,
                    ]);
                    $response = curl_exec($ch);
                    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($httpCode === 200 && is_string($response)) {
                        $json = @json_decode($response, true);
                        if (is_array($json) && array_key_exists('result', $json) && !isset($json['error'])) {
                            $roundOut[$k] = $json['result'];
                        }
                    }
                }
                return $roundOut;
            }

            $mh = curl_multi_init();
            $handles = [];
            foreach ($roundJobs as $k => $item) {
                $ch = curl_init($item['url']);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $item['payload'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                    CURLOPT_TIMEOUT_MS => 1800,
                    CURLOPT_CONNECTTIMEOUT_MS => 1000,
                    CURLOPT_USERAGENT => 'Grid402-Admin-Probe/2.1',
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$k] = $ch;
            }

            $running = null;
            do {
                $status = curl_multi_exec($mh, $running);
                if ($running && $status === CURLM_OK) {
                    curl_multi_select($mh, 0.2);
                }
            } while ($running && $status === CURLM_OK);

            foreach ($handles as $k => $ch) {
                $response = curl_multi_getcontent($ch);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
                if ($httpCode === 200 && is_string($response)) {
                    $json = @json_decode($response, true);
                    if (is_array($json) && array_key_exists('result', $json) && !isset($json['error'])) {
                        $roundOut[$k] = $json['result'];
                    }
                }
            }
            curl_multi_close($mh);
            return $roundOut;
        };

        $maxUrls = 0;
        $payloads = [];
        foreach ($jobs as $k => $job) {
            $maxUrls = max($maxUrls, count($job['urls']));
            $payloads[$k] = json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => $job['method'],
                'params' => $job['params'],
            ]);
        }

        // Rodada 0 = RPC primario em paralelo; ate 1 rodada de fallback para jobs que falharam
        $maxAttempts = min(2, $maxUrls);
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $roundJobs = [];
            foreach ($jobs as $k => $job) {
                if ($results[$k] !== null) {
                    continue;
                }
                if (isset($job['urls'][$attempt])) {
                    $roundJobs[$k] = [
                        'url' => $job['urls'][$attempt],
                        'payload' => $payloads[$k],
                    ];
                }
            }
            if (empty($roundJobs)) {
                break;
            }
            $roundRes = $runRound($roundJobs);
            foreach ($roundRes as $k => $val) {
                $results[$k] = $val;
            }
        }

        return $results;
    };

    $cleanAddr = str_starts_with(strtolower($oracleAddress), '0x') ? substr($oracleAddress, 2) : $oracleAddress;
    $erc20BalanceCallData = '0x70a08231' . str_pad($cleanAddr, 64, '0', STR_PAD_LEFT);

    $parseEvmHexUsdc = static function (mixed $res): ?float {
        if (is_string($res) && str_starts_with($res, '0x')) {
            $hexVal = ltrim(substr($res, 2), '0');
            $rawInt = ($hexVal === '') ? 0 : hexdec($hexVal);
            return $rawInt / 1000000.0;
        }
        return null;
    };

    $usdcBalance = 0.0;
    $ethBalance = 0.0;
    $baseRpcOk = false;
    $polygonUsdc = 0.0;
    $polygonRpcOk = false;
    $arbitrumUsdc = 0.0;
    $arbitrumRpcOk = false;
    $solanaUsdc = 0.0;
    $solanaSol = 0.0;
    $solanaAtaInitialized = null;
    $solanaAtaCount = 0;
    $solanaRpcOk = false;

    try {
        $rpcJobs = [
            'base_usdc' => [
                'urls' => $baseRpcUrls,
                'method' => 'eth_call',
                'params' => [['to' => $usdcContract, 'data' => $erc20BalanceCallData], 'latest'],
            ],
            'base_eth' => [
                'urls' => $baseRpcUrls,
                'method' => 'eth_getBalance',
                'params' => [$oracleAddress, 'latest'],
            ],
            'poly_usdc_native' => [
                'urls' => $polygonRpcUrls,
                'method' => 'eth_call',
                'params' => [['to' => '0x3c499c542cef5e3811e1192ce70d8cc03d5c3359', 'data' => $erc20BalanceCallData], 'latest'],
            ],
            'poly_usdc_e' => [
                'urls' => $polygonRpcUrls,
                'method' => 'eth_call',
                'params' => [['to' => '0x2791bca1f2de4661ed88a30c99a7a9449aa84174', 'data' => $erc20BalanceCallData], 'latest'],
            ],
            'arb_usdc_native' => [
                'urls' => $arbitrumRpcUrls,
                'method' => 'eth_call',
                'params' => [['to' => '0xaf88d065e77c8cc2239327c5edb3a432268e5831', 'data' => $erc20BalanceCallData], 'latest'],
            ],
            'arb_usdc_e' => [
                'urls' => $arbitrumRpcUrls,
                'method' => 'eth_call',
                'params' => [['to' => '0xff970a61a04b1ca14834a43f5de4533ebddb5cc8', 'data' => $erc20BalanceCallData], 'latest'],
            ],
        ];
        if ($solAddress !== '' && $solUsdcMint !== '') {
            $rpcJobs['sol_tokens'] = [
                'urls' => $solanaRpcUrls,
                'method' => 'getTokenAccountsByOwner',
                'params' => [
                    $solAddress,
                    ['mint' => $solUsdcMint],
                    ['encoding' => 'jsonParsed'],
                ],
            ];
            $rpcJobs['sol_balance'] = [
                'urls' => $solanaRpcUrls,
                'method' => 'getBalance',
                'params' => [$solAddress],
            ];
        }

        $rpcOut = $execRpcBatch($rpcJobs, 2);

        // 1. Base Mainnet: USDC + ETH
        $baseUsdcVal = $parseEvmHexUsdc($rpcOut['base_usdc'] ?? null);
        if ($baseUsdcVal !== null) {
            $usdcBalance = round($baseUsdcVal, 4);
            $baseRpcOk = true;
        }
        $resEth = $rpcOut['base_eth'] ?? null;
        if (is_string($resEth) && str_starts_with($resEth, '0x')) {
            $hexEth = ltrim(substr($resEth, 2), '0');
            $rawEth = ($hexEth === '') ? 0 : hexdec($hexEth);
            $ethBalance = round($rawEth / 1e18, 5);
            $baseRpcOk = true;
        }

        // 2. Polygon PoS: USDC Native + USDC.e
        $polySum = 0.0;
        foreach (['poly_usdc_native', 'poly_usdc_e'] as $pk) {
            $pv = $parseEvmHexUsdc($rpcOut[$pk] ?? null);
            if ($pv !== null) {
                $polySum += $pv;
                $polygonRpcOk = true;
            }
        }
        $polygonUsdc = round($polySum, 4);

        // 3. Arbitrum One: USDC Native + USDC.e
        $arbSum = 0.0;
        foreach (['arb_usdc_native', 'arb_usdc_e'] as $ak) {
            $av = $parseEvmHexUsdc($rpcOut[$ak] ?? null);
            if ($av !== null) {
                $arbSum += $av;
                $arbitrumRpcOk = true;
            }
        }
        $arbitrumUsdc = round($arbSum, 4);

        // 4. Solana Mainnet: SPL USDC (ATA status + balance) + SOL balance
        if ($solAddress !== '' && $solUsdcMint !== '') {
            $solTokens = $rpcOut['sol_tokens'] ?? null;
            if (is_array($solTokens) && isset($solTokens['value']) && is_array($solTokens['value'])) {
                $solanaRpcOk = true;
                $solanaAtaCount = count($solTokens['value']);
                $solanaAtaInitialized = ($solanaAtaCount > 0);
                $sumSolUsdc = 0.0;
                foreach ($solTokens['value'] as $acct) {
                    $tokenAmt = $acct['account']['data']['parsed']['info']['tokenAmount'] ?? null;
                    if (is_array($tokenAmt)) {
                        if (isset($tokenAmt['uiAmount']) && is_numeric($tokenAmt['uiAmount'])) {
                            $sumSolUsdc += (float) $tokenAmt['uiAmount'];
                        } elseif (isset($tokenAmt['amount']) && is_numeric($tokenAmt['amount'])) {
                            $sumSolUsdc += ((float) $tokenAmt['amount']) / 1000000.0;
                        }
                    }
                }
                $solanaUsdc = round($sumSolUsdc, 4);
            }

            $solBal = $rpcOut['sol_balance'] ?? null;
            if (is_array($solBal) && isset($solBal['value']) && is_numeric($solBal['value'])) {
                $solanaSol = round(((float) $solBal['value']) / 1e9, 6);
                $solanaRpcOk = true;
            }
        }
    } catch (\Throwable $e) {
        if (file_exists($cacheFile)) {
            $cacheRaw = @file_get_contents($cacheFile);
            $cached = $cacheRaw ? @json_decode($cacheRaw, true) : null;
            if (is_array($cached)) {
                return $cached;
            }
        }
    }

    $totalUsdcBalance = round($usdcBalance + $polygonUsdc + $arbitrumUsdc + $solanaUsdc, 4);
    $result = [
        'oracle_address' => $oracleAddress,
        'solana_address' => $solAddress,
        'usdc_balance' => $usdcBalance,
        'total_usdc_balance' => $totalUsdcBalance,
        'eth_balance' => $ethBalance,
        'network' => 'Base Mainnet',
        'chain_id' => 8453,
        'chains' => [
            'base' => [
                'network' => 'Base Mainnet',
                'chain_id' => 8453,
                'usdc_balance' => $usdcBalance,
                'native_balance' => $ethBalance,
                'native_symbol' => 'ETH',
                'rpc_ok' => $baseRpcOk,
            ],
            'polygon' => [
                'network' => 'Polygon PoS',
                'chain_id' => 137,
                'usdc_balance' => $polygonUsdc,
                'rpc_ok' => $polygonRpcOk,
            ],
            'arbitrum' => [
                'network' => 'Arbitrum One',
                'chain_id' => 42161,
                'usdc_balance' => $arbitrumUsdc,
                'rpc_ok' => $arbitrumRpcOk,
            ],
            'solana' => [
                'network' => 'Solana Mainnet',
                'address' => $solAddress,
                'usdc_balance' => $solanaUsdc,
                'sol_balance' => $solanaSol,
                'ata_initialized' => $solanaAtaInitialized,
                'ata_count' => $solanaAtaCount,
                'rpc_ok' => $solanaRpcOk,
            ],
        ],
        'cached_at' => $now,
        'rpc_operational' => $baseRpcOk,
    ];

    if (function_exists('grid402_atomic_write')) {
        grid402_atomic_write($cacheFile, $result);
    } else {
        $dir = dirname($cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($cacheFile, (string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    return $result;
}

/**
 * Consolida o funil real de checkout BRL (mp_orders.json), assinaturas/MRR
 * (mp_subscriptions.json) e comparativo de canais x402 vs. Session Pass (metrics.json),
 * excluindo registros sandbox e sem valores fictícios.
 *
 * @param array<string, mixed>|null $metrics
 * @param string|null $privateDir
 * @param int|null $nowTs
 * @return array<string, mixed>
 */
function grid402_admin_collect_billing_overview(?array $metrics = null, ?string $privateDir = null, ?int $nowTs = null, bool $legacy = false): array {
    if (!function_exists('grid402_read_billing_funnel_metrics')) {
        $trendFile = __DIR__ . '/services/trend_analyzer.php';
        if (is_file($trendFile)) {
            require_once $trendFile;
        }
    }

    $funnel = function_exists('grid402_read_billing_funnel_metrics')
        ? grid402_read_billing_funnel_metrics($privateDir, $nowTs, legacy: $legacy)
        : [
            'source' => 'unavailable',
            'orders_created' => 0,
            'orders_approved' => 0,
            'orders_pending' => 0,
            'orders_pending_expired' => 0,
            'orders_expired' => 0,
            'orders_approved_today' => 0,
            'approved_revenue_brl' => 0.0,
            'approved_revenue_today_brl' => 0.0,
            'last_approved_at' => null,
            'last_approved_at_brt' => null,
            'conversion_rate_pct' => 0.0,
            'subscriptions_total' => 0,
            'subscriptions_active' => 0,
            'mrr_brl' => 0.0,
            'stripe_usd' => [
                'source' => 'unavailable',
                'orders_total' => 0,
                'orders_approved' => 0,
                'orders_pending' => 0,
                'orders_pending_expired' => 0,
                'orders_expired' => 0,
                'conversion_rate' => 0.0,
                'revenue_usd' => 0.0,
                'subscriptions_total' => 0,
                'active_subscriptions' => 0,
                'mrr_usd' => 0.0,
            ],
        ];

    if ($metrics === null) {
        if ($privateDir !== null) {
            $metricsFile = rtrim($privateDir, '/\\') . '/metrics.json';
            $rawMetrics = is_file($metricsFile) ? @file_get_contents($metricsFile) : false;
            $decodedMetrics = is_string($rawMetrics) ? @json_decode($rawMetrics, true) : null;
            $metrics = is_array($decodedMetrics) ? $decodedMetrics : null;
        } else {
            $metrics = grid402_read_metrics_snapshot();
        }
    }

    $paymentSources = is_array($metrics['payment_sources'] ?? null) ? $metrics['payment_sources'] : [];

    $x402Calls = 0;
    foreach ($paymentSources as $srcKey => $srcCount) {
        $key = strtolower(trim((string) $srcKey));
        $count = max(0, (int) $srcCount);
        if (
            in_array($key, ['facilitator', 'solana_spl', 'tx_hash'], true)
            || str_starts_with($key, 'evm_')
            || str_starts_with($key, 'multichain_')
        ) {
            $x402Calls += $count;
        }
    }

    $sessionPassCalls = max(0, (int) ($paymentSources['pass'] ?? 0));
    $sessionPassPurchases = max(0, (int) ($paymentSources['mercadopago'] ?? 0))
        + max(0, (int) ($paymentSources['stripe'] ?? 0))
        + max(0, (int) ($paymentSources['stripe_usd'] ?? 0))
        + max(0, (int) ($paymentSources['web3_topup'] ?? 0));
    $sessionPassVolume = $sessionPassCalls + $sessionPassPurchases;
    $totalChannelVolume = $x402Calls + $sessionPassVolume;

    $x402SharePct = $totalChannelVolume > 0 ? round(($x402Calls / $totalChannelVolume) * 100, 1) : 0.0;
    $sessionPassSharePct = $totalChannelVolume > 0 ? round(($sessionPassVolume / $totalChannelVolume) * 100, 1) : 0.0;

    $serviceRevUsdc = is_array($metrics['service_revenue_usdc'] ?? null) ? $metrics['service_revenue_usdc'] : [];
    $sessionPassRevUsdc = round(
        max(0.0, (float) ($serviceRevUsdc['pass'] ?? 0.0))
        + max(0.0, (float) ($serviceRevUsdc['pass-emitir'] ?? 0.0)),
        4
    );
    $totalRevUsdc = max(0.0, (float) ($metrics['total_revenue_usdc'] ?? 0.0));
    $x402RevUsdc = round(max(0.0, $totalRevUsdc - $sessionPassRevUsdc), 4);

    $ordersCreated = max(0, (int) ($funnel['orders_created'] ?? 0));
    $ordersApproved = max(0, (int) ($funnel['orders_approved'] ?? 0));
    $ordersPending = max(0, (int) ($funnel['orders_pending'] ?? 0));
    $ordersPendingExpired = max(0, (int) ($funnel['orders_pending_expired'] ?? 0));
    $ordersExpired = max(0, (int) ($funnel['orders_expired'] ?? 0));
    $ordersApprovedToday = $legacy ? max(0, (int) ($funnel['orders_approved_today'] ?? 0)) : ($funnel['orders_approved_today'] ?? null);
    $approvedRevenueBrl = round(max(0.0, (float) ($funnel['approved_revenue_brl'] ?? 0.0)), 2);
    $approvedRevenueTodayBrl = $legacy ? round(max(0.0, (float) ($funnel['approved_revenue_today_brl'] ?? 0.0)), 2) : ($funnel['approved_revenue_today_brl'] ?? null);
    $lastApprovedAt = isset($funnel['last_approved_at']) && $funnel['last_approved_at'] !== null
        ? (int) $funnel['last_approved_at']
        : null;
    $lastApprovedAtBrt = isset($funnel['last_approved_at_brt']) && is_string($funnel['last_approved_at_brt']) && $funnel['last_approved_at_brt'] !== ''
        ? $funnel['last_approved_at_brt']
        : null;
    $conversionRatePct = $ordersCreated > 0
        ? round(($ordersApproved / $ordersCreated) * 100, 1)
        : 0.0;
    $subsTotal = max(0, (int) ($funnel['subscriptions_total'] ?? 0));
    $subsActive = max(0, (int) ($funnel['subscriptions_active'] ?? 0));
    $mrrBrl = round(max(0.0, (float) ($funnel['mrr_brl'] ?? 0.0)), 2);
    $ordersBySource = is_array($funnel['orders_by_source'] ?? null) ? $funnel['orders_by_source'] : [];
    $recent7dRaw = is_array($funnel['recent_7d'] ?? null) ? $funnel['recent_7d'] : [];
    $recent7dCreated = max(0, (int) ($recent7dRaw['created'] ?? 0));
    $recent7dApproved = max(0, (int) ($recent7dRaw['approved'] ?? 0));
    $recent7dPending = max(0, (int) ($recent7dRaw['pending'] ?? 0));
    $recent7dExpired = max(0, (int) ($recent7dRaw['expired'] ?? 0));
    $recent7dRevBrl = round(max(0.0, (float) ($recent7dRaw['approved_revenue_brl'] ?? 0.0)), 2);
    $recent7dConvPct = $recent7dCreated > 0 ? round(($recent7dApproved / $recent7dCreated) * 100, 1) : 0.0;

    $stripeFunnel = is_array($funnel['stripe_usd'] ?? null) ? $funnel['stripe_usd'] : [];
    $stripeOrdersTotal = max(0, (int) ($stripeFunnel['orders_total'] ?? 0));
    $stripeOrdersApproved = max(0, (int) ($stripeFunnel['orders_approved'] ?? 0));
    $stripeOrdersPending = max(0, (int) ($stripeFunnel['orders_pending'] ?? 0));
    $stripeOrdersPendingExpired = max(0, (int) ($stripeFunnel['orders_pending_expired'] ?? 0));
    $stripeOrdersExpired = max(0, (int) ($stripeFunnel['orders_expired'] ?? 0));
    $stripeConversionRate = $stripeOrdersTotal > 0
        ? round(($stripeOrdersApproved / $stripeOrdersTotal) * 100, 1)
        : 0.0;
    $stripeRevenueUsd = round(max(0.0, (float) ($stripeFunnel['revenue_usd'] ?? 0.0)), 2);
    $stripeSubsTotal = max(0, (int) ($stripeFunnel['subscriptions_total'] ?? $stripeFunnel['active_subscriptions'] ?? 0));
    $stripeActiveSubs = max(0, (int) ($stripeFunnel['active_subscriptions'] ?? 0));
    $stripeMrrUsd = round(max(0.0, (float) ($stripeFunnel['mrr_usd'] ?? 0.0)), 2);
    $stripeSource = (string) ($stripeFunnel['source'] ?? 'unavailable');

    $brlAvailable = $funnel['brl_orders_available'] ?? false;
    $stripeAvailable = $stripeSource === 'real_orders';
    $brlSubsAvailable = $funnel['brl_subscriptions_available'] ?? false;
    $stripeSubsAvailable = $funnel['stripe_subscriptions_available'] ?? false;

    $isEmpty = (
        $ordersCreated === 0
        && $subsTotal === 0
        && $stripeOrdersTotal === 0
        && $stripeSubsTotal === 0
        && $stripeActiveSubs === 0
        && $totalChannelVolume === 0
    );

    return [
        'source' => (string) ($funnel['source'] ?? 'unavailable'),
        'is_empty' => $isEmpty,
        ...($legacy ? [] : [
            'brl_orders_available' => $brlAvailable,
            'today_approvals_partial' => $funnel['today_approvals_partial'] ?? false,
            'brl_subscriptions_available' => $brlSubsAvailable,
            'stripe_subscriptions_available' => $stripeSubsAvailable,
            'brl_creation_cohort_available' => $funnel['brl_creation_cohort_available'] ?? false,
            'cutoff_brt' => $funnel['cutoff_brt'] ?? 'N/D',
            'confirmed_usdc' => null,
            'telemetry_available' => $metrics !== null,
        ]),
        'orders_created' => $ordersCreated,
        'orders_approved' => $ordersApproved,
        'orders_pending' => $ordersPending,
        'orders_pending_expired' => $ordersPendingExpired,
        'orders_expired' => $ordersExpired,
        'orders_approved_today' => $ordersApprovedToday,
        'approved_revenue_brl' => $legacy || $brlAvailable ? $approvedRevenueBrl : null,
        'approved_revenue_today_brl' => $approvedRevenueTodayBrl,
        'last_approved_at' => $lastApprovedAt,
        'last_approved_at_brt' => $lastApprovedAtBrt,
        'conversion_rate_pct' => $conversionRatePct,
        'orders_by_source' => $ordersBySource,
        'recent_7d' => [
            'created' => $recent7dCreated,
            'approved' => $recent7dApproved,
            'pending' => $recent7dPending,
            'expired' => $recent7dExpired,
            'approved_revenue_brl' => $recent7dRevBrl,
            'conversion_rate_pct' => $recent7dConvPct,
        ],
        'subscriptions_total' => $subsTotal,
        'subscriptions_active' => $subsActive,
        'mrr_brl' => $mrrBrl,
        'stripe_usd' => [
            'source' => $stripeSource,
            'orders_total' => $stripeOrdersTotal,
            'orders_approved' => $stripeOrdersApproved,
            'orders_pending' => $stripeOrdersPending,
            'orders_pending_expired' => $stripeOrdersPendingExpired,
            'orders_expired' => $stripeOrdersExpired,
            'conversion_rate' => $stripeConversionRate,
            'revenue_usd' => $legacy || $stripeAvailable ? $stripeRevenueUsd : null,
            'subscriptions_total' => $stripeSubsTotal,
            'active_subscriptions' => $stripeActiveSubs,
            'mrr_usd' => $stripeMrrUsd,
        ],
        'channels' => [
            'x402' => [
                'calls' => $x402Calls,
                'share_pct' => $x402SharePct,
                'revenue_usdc' => $legacy ? $x402RevUsdc : null,
            ],
            'session_pass' => [
                'calls' => $sessionPassCalls,
                'purchases' => $sessionPassPurchases,
                'volume' => $sessionPassVolume,
                'share_pct' => $sessionPassSharePct,
                'revenue_usdc' => $legacy ? $sessionPassRevUsdc : null,
                'revenue_brl' => $legacy || $brlAvailable ? $approvedRevenueBrl : null,
                'revenue_usd' => $legacy || $stripeAvailable ? $stripeRevenueUsd : null,
            ],
            'total_volume' => $totalChannelVolume,
        ],
        'formatted' => [
            'conversion_rate' => $legacy || ($brlAvailable && $ordersCreated > 0) ? number_format($conversionRatePct, 1, ',', '.') . '%' : 'N/D',
            'approved_revenue_brl' => $legacy || ($brlAvailable) ? 'R$ ' . number_format($approvedRevenueBrl, 2, ',', '.') : 'N/D',
            'approved_revenue_today_brl' => $approvedRevenueTodayBrl !== null ? 'R$ ' . number_format($approvedRevenueTodayBrl, 2, ',', '.') : 'N/D',
            'last_approved_at_brt' => $lastApprovedAtBrt !== null ? ($lastApprovedAtBrt . ' BRT') : ($legacy ? '—' : 'N/D'),
            'mrr_brl' => $legacy || ($brlSubsAvailable) ? 'R$ ' . number_format($mrrBrl, 2, ',', '.') : 'N/D',
            'stripe_conversion_rate' => $legacy || ($stripeAvailable && $stripeOrdersTotal > 0) ? number_format($stripeConversionRate, 1, ',', '.') . '%' : 'N/D',
            'stripe_revenue_usd' => $legacy || ($stripeAvailable) ? '$ ' . number_format($stripeRevenueUsd, 2, '.', ',') : 'N/D',
            'stripe_mrr_usd' => $legacy || ($stripeSubsAvailable) ? '$ ' . number_format($stripeMrrUsd, 2, '.', ',') : 'N/D',
            ...($legacy ? [
                'x402_revenue_usdc' => 'US$ ' . number_format($x402RevUsdc, 4, ',', '.'),
                'session_pass_revenue_usdc' => 'US$ ' . number_format($sessionPassRevUsdc, 4, ',', '.'),
            ] : []),
            'x402_share' => number_format($x402SharePct, 1, ',', '.') . '%',
            'session_pass_share' => number_format($sessionPassSharePct, 1, ',', '.') . '%',
        ],
    ];
}

/**
 * Renderiza a seção dedicada "Funil de Checkout BRL/USD, MRR & Canais" para o /admin.
 *
 * @param array<string, mixed> $overview
 * @return string
 */
function grid402_admin_render_billing_funnel_section(array $overview, string $passPixHtml = ''): string {
    $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $count = static fn(?int $value, bool $available = true): string => $available && $value !== null
        ? number_format($value, 0, ',', '.') : 'N/D';
    $fmt = $overview['formatted'];
    $brl = $overview['brl_orders_available'];
    $brlSubs = $overview['brl_subscriptions_available'];
    $stripe = $overview['stripe_usd'];
    $usd = $stripe['source'] === 'real_orders';
    $usdSubs = $overview['stripe_subscriptions_available'];

    $pendingSubHtml = 'Pendentes ativos: <strong id="funnel-orders-pending">' . $count($overview['orders_pending'], $brl)
        . '</strong> · Pendentes acima de 24h: ' . $count($overview['orders_pending_expired'], $brl)
        . ' · Expirados/cancelados registrados: ' . $count($overview['orders_expired'] - $overview['orders_pending_expired'], $brl);
    $stripePendingSubHtml = 'Pendentes ativos: ' . $count($stripe['orders_pending'], $usd)
        . ' · Pendentes acima de 24h: ' . $count($stripe['orders_pending_expired'], $usd)
        . ' · Expirados/cancelados/falhos registrados: ' . $count($stripe['orders_expired'] - $stripe['orders_pending_expired'], $usd);
    $todayPartial = !empty($overview['today_approvals_partial']);
    $todayLabel = $todayPartial
        ? 'Aprovações de hoje com data comprovada (parcial, 00h até o corte)'
        : 'Aprovações de hoje (00h até o corte)';
    $todayLastHtml = $todayLabel . ': <strong id="funnel-approved-today">'
        . $count($overview['orders_approved_today']) . '</strong> (' . $e($fmt['approved_revenue_today_brl']) . ')';
    if ($todayPartial) {
        $todayLastHtml .= ' · O subtotal exclui aprovações sem data confirmada.';
    }
    if ($overview['orders_approved'] > 0) {
        $todayLastHtml .= ' · Última aprovação: ' . $e($fmt['last_approved_at_brt']);
    }

    $recent7d = $overview['recent_7d'];
    $r7Text = 'N/D';
    if ($overview['brl_creation_cohort_available']) {
        $rate = $recent7d['created'] > 0 ? number_format($recent7d['conversion_rate_pct'], 1, ',', '.') . '%' : 'N/D';
        $r7Text = $count($recent7d['approved']) . ' aprovados / ' . $count($recent7d['created'])
            . ' gerados (' . $rate . ' · R$ ' . number_format($recent7d['approved_revenue_brl'], 2, ',', '.') . ')';
    }

    $ordersBySource = is_array($overview['orders_by_source'] ?? null) ? $overview['orders_by_source'] : [];
    $sourceChips = [];
    foreach ($ordersBySource as $srcName => $srcStats) {
        if (!is_array($srcStats)) {
            continue;
        }
        $sc = max(0, (int) ($srcStats['created'] ?? 0));
        $sa = max(0, (int) ($srcStats['approved'] ?? 0));
        if ($sc <= 0) {
            continue;
        }
        $sourceChips[] = '<span style="display:inline-flex;align-items:center;gap:0.3rem;padding:0.16rem 0.55rem;border-radius:999px;background:rgba(15,23,42,0.75);border:1px solid var(--border);font-size:0.76rem;color:#CBD5E1;">'
            . '<code>' . $e((string) $srcName) . '</code>: <strong>' . number_format($sa, 0, ',', '.') . '/' . number_format($sc, 0, ',', '.') . '</strong></span>';
    }
    $sourcesHtml = !empty($sourceChips)
        ? implode(' ', $sourceChips)
        : '<span style="color:var(--muted);font-size:0.78rem;">' . ($brl ? 'sem ordens registradas' : 'N/D') . '</span>';
    $brlCroBreakdownHtml = '<div id="funnel-brl-cro-breakdown" style="margin-top:0.75rem;padding:0.65rem 0.85rem;border-radius:8px;background:rgba(6,11,25,0.55);border:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;gap:0.75rem;flex-wrap:wrap;font-size:0.8rem;">'
        . '<div><span style="color:var(--muted);">Coorte criada nas últimas 168 h · status no corte:</span> <strong id="funnel-recent-7d" style="color:#E2E8F0;">' . $e($r7Text) . '</strong></div>'
        . '<div style="display:flex;align-items:center;gap:0.4rem;flex-wrap:wrap;"><span style="color:var(--muted);">Por origem:</span> <span id="funnel-orders-by-source" style="display:inline-flex;align-items:center;gap:0.4rem;flex-wrap:wrap;">' . $sourcesHtml . '</span></div>'
        . '</div>';

    return '<section id="billing-funnel-mrr-panel" class="panel" aria-labelledby="billing-funnel-title">'
        . '<div class="panel-title">'
        . '<span id="billing-funnel-title">Checkout e assinaturas (Acumulado Histórico)</span>'
        . '<span class="panel-subtitle">Mercado Pago · mp_orders.json e mp_subscriptions.json · Sem sandbox · Corte ' . $e($overview['cutoff_brt']) . ' (horário de Brasília)</span>'
        . '</div>'
        . '<div class="kpi-grid">'
        . '<div class="kpi-card">'
        . '<div class="kpi-title">Pedidos BRL registrados</div>'
        . '<div class="kpi-value" id="funnel-orders-created">' . $count($overview['orders_created'], $brl) . '</div>'
        . '<div class="kpi-sub" id="funnel-pending-sub">' . $pendingSubHtml . '</div>'
        . '</div>'
        . '<div class="kpi-card">'
        . '<div class="kpi-title">Pedidos BRL aprovados (Mercado Pago)</div>'
        . '<div class="kpi-value" id="funnel-orders-approved" style="color: #34D399;">' . $count($overview['orders_approved'], $brl) . '</div>'
        . '<div class="kpi-sub">BRL aprovado: <strong id="funnel-approved-brl">' . $e($fmt['approved_revenue_brl']) . '</strong></div>'
        . '<div class="kpi-sub" id="funnel-last-approved">' . $todayLastHtml . '</div>'
        . '</div>'
        . '<div class="kpi-card">'
        . '<div class="kpi-title">Proporção de pedidos BRL aprovados</div>'
        . '<div class="kpi-value" id="funnel-conversion-rate" style="color: #00F0FF;">' . $e($fmt['conversion_rate']) . '</div>'
        . '<div class="kpi-sub" id="funnel-conversion-sub">' . $count($overview['orders_approved'], $brl) . ' / ' . $count($overview['orders_created'], $brl) . ' ordens aprovadas</div>'
        . '</div>'
        . '<div class="kpi-card">'
        . '<div class="kpi-title">Assinaturas Ativas</div>'
        . '<div class="kpi-value" id="funnel-subs-active">' . $count($overview['subscriptions_active'], $brlSubs) . '</div>'
        . '<div class="kpi-sub" id="funnel-subs-total">Total registradas: ' . $count($overview['subscriptions_total'], $brlSubs) . '</div>'
        . '</div>'
        . '<div class="kpi-card">'
        . '<div class="kpi-title">MRR (BRL)</div>'
        . '<div class="kpi-value" id="funnel-mrr-brl" style="color: #34D399;">' . $e($fmt['mrr_brl']) . '</div>'
        . '<div class="kpi-sub">Receita recorrente mensal ativa</div>'
        . '</div>'
        . '</div>'
        . $brlCroBreakdownHtml
        . '<div style="border-top: 1px solid var(--border); padding-top: 0.9rem; margin-top: 0.9rem;">'
        . '<div class="panel-title" style="font-size: 0.9rem; margin-bottom: 0.65rem;">'
        . '<span>Stripe Checkout USD (Cartão Internacional / Apple Pay)</span>'
        . '<span class="panel-subtitle">stripe_orders.json e stripe_subscriptions.json · Acumulado até o corte · Sem sandbox</span>'
        . '</div>'
        . '<div class="kpi-grid">'
        . '<div class="kpi-card">'
        . '<div class="kpi-title">Checkouts USD</div>'
        . '<div class="kpi-value" id="funnel-usd-orders-total">' . $count($stripe['orders_total'], $usd) . '</div>'
        . '<div class="kpi-sub" id="funnel-usd-pending-sub">' . $stripePendingSubHtml . '</div>'
        . '</div>'
        . '<div class="kpi-card">'
        . '<div class="kpi-title">Proporção de pedidos USD aprovados</div>'
        . '<div class="kpi-value" id="funnel-usd-conversion-rate" style="color: #00F0FF;">' . $e($fmt['stripe_conversion_rate']) . '</div>'
        . '<div class="kpi-sub" id="funnel-usd-approved-sub"><strong id="funnel-usd-orders-approved">' . $count($stripe['orders_approved'], $usd) . '</strong> (' . $count($stripe['orders_approved'], $usd) . ' / ' . $count($stripe['orders_total'], $usd) . ') · USD aprovado: <strong id="funnel-usd-revenue">' . $e($fmt['stripe_revenue_usd']) . '</strong></div>'
        . '</div>'
        . '<div class="kpi-card">'
        . '<div class="kpi-title">Assinaturas USD Ativas</div>'
        . '<div class="kpi-value" id="funnel-usd-subs-active">' . $count($stripe['active_subscriptions'], $usdSubs) . '</div>'
        . '<div class="kpi-sub" id="funnel-usd-subs-total">Total registradas: ' . $count($stripe['subscriptions_total'], $usdSubs) . '</div>'
        . '</div>'
        . '<div class="kpi-card">'
        . '<div class="kpi-title">MRR (USD)</div>'
        . '<div class="kpi-value" id="funnel-usd-mrr" style="color: #34D399;">' . $e($fmt['stripe_mrr_usd']) . '</div>'
        . '<div class="kpi-sub">Receita recorrente mensal Stripe USD</div>'
        . '</div>'
        . '</div>'
        . '</div>'
        . '<div class="panel-subtitle">Registros por canal (acumulado legado · inclui consumo histórico sem classificação): x402 (On-Chain / Avulso) '
        . $count($overview['channels']['x402']['calls'], $overview['telemetry_available'])
        . ' · Session Pass (Créditos/BRL) '
        . $count($overview['channels']['session_pass']['purchases'], $overview['telemetry_available']) . ' compras/recargas e '
        . $count($overview['channels']['session_pass']['calls'], $overview['telemetry_available']) . ' operações de consumo</div>'
        . '<div class="panel-subtitle">USDC comercial confirmado (acumulado): <strong>N/D</strong> · Fonte comercial deduplicada indisponível</div>'
        . $passPixHtml
        . '</section>';
}

/** Renderização compartilhada pelo HTML inicial e pelo polling autenticado. */
function grid402_admin_render_pass_pix_funnel(array $funnel): string {
    $html = '<section class="panel" id="pass-pix-cohorts" aria-label="Funil Pix de /pass">'
        . '<div class="panel-title"><span>Funil Pix de /pass</span>'
        . '<span class="panel-subtitle">Últimos 7 dias por data de criação · Horário de Brasília</span></div>'
        . '<p class="panel-subtitle">Cobertura desde ' . ($funnel['coverage_brt'] ?? 'N/D') . '. '
        . 'Sem observação de QR, a visibilidade é desconhecida.</p>'
        . '<div class="table-wrap"><table><thead><tr><th>Criação</th><th>Janela no corte</th>'
        . '<th>Pix gerados</th><th>QR com visibilidade registrada</th><th>Pagamentos confirmados</th></tr></thead><tbody>';
    $windows = ['open' => 'Ainda no prazo', 'closed' => 'Encerrada', 'unknown' => 'Prazo N/D'];
    foreach ($funnel['days'] as $day => $groups) {
        $label = substr($day, 8, 2) . '/' . substr($day, 5, 2);
        if ($groups === null) {
            $html .= '<tr><td>' . $label . '</td><td>Sem cobertura</td><td>N/D</td><td>N/D</td><td>N/D</td></tr>';
            continue;
        }
        if ($day === $funnel['partial_day']) {
            $label .= ' · Cobertura parcial desde ' . $funnel['partial_from'];
        }
        foreach ($groups as $window => $counts) {
            $html .= '<tr><td>' . $label . '</td><td>' . $windows[$window] . '</td><td>' . $counts['generated']
                . '</td><td>' . ($counts['qr_visible'] ?? 'N/D') . '</td><td>' . $counts['approved'] . '</td></tr>';
        }
    }
    $html .= '</tbody></table></div>'
        . '<div class="panel-subtitle">Classificação do ambiente desde ' . ($funnel['v2_coverage_brt'] ?? 'N/D')
        . ' · Pedidos anteriores preservados na tabela acima.</div>'
        . '<div class="table-wrap"><table><thead><tr><th>Criação</th><th>Pix com ambiente live confirmado</th>'
        . '<th>Ambiente não classificado</th></tr></thead><tbody>';
    foreach ($funnel['v2_days'] ?? [] as $day => $counts) {
        $label = substr($day, 8, 2) . '/' . substr($day, 5, 2);
        if ($counts === null) {
            $html .= '<tr><td>' . $label . '</td><td>N/D</td><td>N/D</td></tr>';
            continue;
        }
        if ($day === ($funnel['v2_partial_day'] ?? null)) {
            $label .= ' · Parcial desde ' . $funnel['v2_partial_from'];
        }
        $html .= '<tr><td>' . $label . '</td><td>' . $counts['confirmed']
            . '</td><td>' . $counts['unclassified'] . '</td></tr>';
    }
    return $html . '</tbody></table></div></section>';
}

/** O cockpit precisa distinguir contadores ausentes de zeros antes da normalização compartilhada. */
function grid402_admin_read_raw_metrics(): ?array {
    $content = @file_get_contents(GRID402_FILE_METRICS);
    $data = is_string($content) ? json_decode($content, true) : null;
    return is_array($data) ? $data : null;
}

function grid402_admin_cockpit_metrics_v1(?array $raw, ?array $metrics, array $growth, float $rate, int $cutoff, array $passes = []): array {
    $period = grid402_admin_today_vs_yesterday($metrics, $growth, $rate, $cutoff);
    $billing = grid402_admin_collect_billing_overview($metrics, null, $cutoff);
    $passPix = grid402_trend_pass_pix_funnel(grid402_mp_orders_file(), $cutoff);
    return [
        'today_vs_yesterday' => $period,
        'billing_funnel' => $billing,
        'pass_pix_funnel' => $passPix,
        'billing_funnel_html' => grid402_admin_render_billing_funnel_section($billing, grid402_admin_render_pass_pix_funnel($passPix)),
        'revenue_labels' => grid402_admin_revenue_labels($raw, $period, $billing),
        'pass_activity' => grid402_admin_pass_activity($raw, $passes, $cutoff),
    ];
}

if (defined('GRID402_ADMIN_LIBRARY_ONLY') && GRID402_ADMIN_LIBRARY_ONLY) {
    return;
}

// 1. Configuração estrita de sessão segura (HttpOnly, SameSite=Lax, Fingerprint IP/UA e Idle Timeout)
grid402_admin_session_start();

// 1.1. Cabeçalhos de segurança (anti-clickjacking, MIME sniffing, referrer)
if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

$authFile = GRID402_FILE_ADMIN_AUTH;
$hasSetup = file_exists($authFile);
$action = (string) ($_GET['action'] ?? '');
$apiParam = (string) ($_GET['api'] ?? '');
$errorMsg = '';
$successMsg = '';

$isBackgroundPoll = ($apiParam === 'stats' || $apiParam === 'growth');
$touchSessionActivity = !$isBackgroundPoll || ((string) ($_GET['touch'] ?? '') === '1');
$sessionVerification = grid402_verify_active_admin_session($touchSessionActivity);
$isLoggedIn = (bool) $sessionVerification['valid'];

if (!$isLoggedIn && ($sessionVerification['reason'] === 'idle_timeout' || (string) ($_GET['expired'] ?? '') === 'idle_timeout')) {
    $errorMsg = 'Sua sessão expirou por inatividade. Faça login novamente.';
} elseif (!$isLoggedIn && ($sessionVerification['reason'] === 'fingerprint_mismatch' || (string) ($_GET['expired'] ?? '') === 'fingerprint_mismatch')) {
    $errorMsg = 'Sessão encerrada por mudança de rede ou navegador. Autentique-se novamente.';
}

if ($action === 'cancel_2fa') {
    unset($_SESSION['admin_2fa_pending']);
    header('Location: /admin');
    exit;
}

if ($action === 'cancel_recovery') {
    unset($_SESSION['admin_recovery_pending']);
    header('Location: /admin');
    exit;
}

// 2. Ações de Logout e Reset de Segurança
if ($action === 'logout') {
    grid402_set_admin_auth_marker_cookie(false);
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    header('Location: /admin');
    exit;
}

if ($action === 'reset') {
    if (function_exists('grid402_is_default_secret') and grid402_is_default_secret()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'error' => 'InsecureResetBlocked',
            'message' => 'O reset administrativo foi bloqueado. Defina uma chave forte para GRID402_CRON_SECRET nas variaveis de ambiente antes de usar esta operacao.'
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $providedSecret = (string)($_GET['secret'] ?? '');
    $isConfirmed = (isset($_GET['confirm']) and $_GET['confirm'] === 'true');

    if ($providedSecret !== '' and hash_equals(GRID402_CRON_SECRET, $providedSecret) and $isConfirmed) {
        if (file_exists($authFile)) {
            @unlink($authFile);
        }
        $_SESSION = [];
        session_destroy();
        header('Location: /admin?reset=done');
        exit;
    }

    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'error' => 'Forbidden',
        'message' => 'Segredo de reset incorreto ou confirmacao ausente (exija confirm=true).'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// 2.1. Controle Anti-CSRF
if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['admin_csrf_token'];

function grid402_validate_csrf(?string $token): bool {
    $sessionToken = (string)($_SESSION['admin_csrf_token'] ?? '');
    if ($sessionToken === '' or empty($token)) {
        return false;
    }
    return hash_equals($sessionToken, (string)$token);
}

/**
 * Controle de Forca Bruta de Login (Zero-DB)
 * Trava o IP por 15 minutos (900s) apos 5 falhas consecutivas
 */
function grid402_get_login_rate_file(): string {
    $dir = defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : (__DIR__ . '/private_data');
    return $dir . '/admin_login_rate.json';
}

function grid402_check_login_rate(string $ip): array {
    $file = grid402_get_login_rate_file();
    $maxAttempts = 5;
    $lockoutSeconds = 900;
    $now = time();

    if (!file_exists($file)) {
        return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    $raw = @file_get_contents($file);
    $data = $raw ? (@json_decode($raw, true) ?: []) : [];
    $entry = $data[$ip] ?? null;

    if (!$entry) {
        return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    $firstFail = (int)($entry['first_fail'] ?? $now);
    $attempts = (int)($entry['attempts'] ?? 0);
    $elapsed = $now - $firstFail;

    if ($elapsed >= $lockoutSeconds) {
        return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    if ($attempts >= $maxAttempts) {
        $retryAfter = max(1, $lockoutSeconds - $elapsed);
        return [
            'allowed' => false,
            'remaining' => 0,
            'retry_after' => $retryAfter,
            'attempts' => $attempts,
        ];
    }

    return [
        'allowed' => true,
        'remaining' => max(0, $maxAttempts - $attempts),
        'retry_after' => 0,
        'attempts' => $attempts,
    ];
}

function grid402_record_login_failure(string $ip): void {
    $file = grid402_get_login_rate_file();
    $lockoutSeconds = 900;
    $now = time();

    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $fp = fopen($file, 'c+');
    if (!$fp) {
        return;
    }

    if (flock($fp, LOCK_EX)) {
        $data = grid402_read_locked_json($fp, []);

        $cleaned = [];
        foreach ($data as $kIp => $v) {
            $t = (int)($v['first_fail'] ?? 0);
            if (($now - $t) < $lockoutSeconds) {
                $cleaned[$kIp] = $v;
            }
        }

        $entry = $cleaned[$ip] ?? ['attempts' => 0, 'first_fail' => $now];
        if (($now - (int)$entry['first_fail']) >= $lockoutSeconds) {
            $entry = ['attempts' => 0, 'first_fail' => $now];
        }

        $entry['attempts'] = ((int)$entry['attempts']) + 1;
        $entry['last_fail'] = $now;
        $cleaned[$ip] = $entry;

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) json_encode($cleaned, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

function grid402_reset_login_rate(string $ip): void {
    $file = grid402_get_login_rate_file();
    if (!file_exists($file)) {
        return;
    }
    $fp = fopen($file, 'c+');
    if (!$fp) {
        return;
    }
    if (flock($fp, LOCK_EX)) {
        $data = grid402_read_locked_json($fp, []);
        if (isset($data[$ip])) {
            unset($data[$ip]);
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($fp);
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

/**
 * Controle de Força Bruta para Recuperação de Senha via Telegram (Zero-DB)
 * Limite de 3 envios por janela de 10 minutos (600s) por IP.
 */
function grid402_get_recovery_rate_file(): string {
    $dir = defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : (__DIR__ . '/private_data');
    return $dir . '/admin_recovery_rate.json';
}

function grid402_check_recovery_rate(string $ip): array {
    $file = grid402_get_recovery_rate_file();
    $maxAttempts = 3;
    $lockoutSeconds = 600;
    $now = time();

    if (!file_exists($file)) {
        return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    $raw = @file_get_contents($file);
    $data = $raw ? (@json_decode($raw, true) ?: []) : [];
    $entry = $data[$ip] ?? null;

    if (!$entry) {
        return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    $firstFail = (int)($entry['first_attempt'] ?? $now);
    $attempts = (int)($entry['attempts'] ?? 0);
    $elapsed = $now - $firstFail;

    if ($elapsed >= $lockoutSeconds) {
        return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    if ($attempts >= $maxAttempts) {
        $retryAfter = max(1, $lockoutSeconds - $elapsed);
        return [
            'allowed' => false,
            'remaining' => 0,
            'retry_after' => $retryAfter,
            'attempts' => $attempts,
        ];
    }

    return [
        'allowed' => true,
        'remaining' => max(0, $maxAttempts - $attempts),
        'retry_after' => 0,
        'attempts' => $attempts,
    ];
}

function grid402_record_recovery_attempt(string $ip): void {
    $file = grid402_get_recovery_rate_file();
    $lockoutSeconds = 600;
    $now = time();

    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $fp = fopen($file, 'c+');
    if (!$fp) {
        return;
    }

    if (flock($fp, LOCK_EX)) {
        $data = grid402_read_locked_json($fp, []);

        $cleaned = [];
        foreach ($data as $kIp => $v) {
            $t = (int)($v['first_attempt'] ?? 0);
            if (($now - $t) < $lockoutSeconds) {
                $cleaned[$kIp] = $v;
            }
        }

        $entry = $cleaned[$ip] ?? ['attempts' => 0, 'first_attempt' => $now];
        if (($now - (int)$entry['first_attempt']) >= $lockoutSeconds) {
            $entry = ['attempts' => 0, 'first_attempt' => $now];
        }

        $entry['attempts'] = ((int)$entry['attempts']) + 1;
        $entry['last_attempt'] = $now;
        $cleaned[$ip] = $entry;

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) json_encode($cleaned, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

// 3. Processamento de POST (Setup, Login ou Alteracao de Senha)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

    // 3.0a. Disparo de teste Telegram autenticado (diagnostico sem segredos)
    if ($action === 'test_telegram') {
        header('Content-Type: application/json; charset=utf-8');
        if (!$isLoggedIn) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Sessao administrativa expirada ou nao autenticada.']);
            exit;
        }
        if (!grid402_validate_csrf($submittedCsrf)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Token CSRF de seguranca ausente ou invalido.']);
            exit;
        }
        $adminTestCountry = function_exists('grid402_resolve_client_country')
            ? grid402_resolve_client_country(null, true)
            : null;
        $sent = grid402_notify_telegram_purchase('cnpj', 0.0100, '0x' . str_repeat('a', 64), true, 'base', $adminTestCountry);
        $tgStatus = grid402_telegram_runtime_status();
        $errDetail = (string) ($tgStatus['last_status']['error'] ?? '');
        echo json_encode([
            'success' => $sent,
            'telegram_status' => $tgStatus,
            'message' => $sent
                ? 'Alerta de teste enviado para o Telegram!'
                : ('Falha no envio' . ($errDetail !== '' ? ': ' . $errDetail : '. Verifique GRID402_TELEGRAM_BOT_TOKEN e GRID402_TELEGRAM_CHAT_ID no .env deste servidor.')),
        ]);
        exit;
    }

    // 3.0a2. Sincronizacao manual autenticada do indice de sancoes (5 blocos: OFAC, ONU, UE, UK, DFAT)
    $emitSanctionsSyncResult = static function (array $syncRes, ?int $dfatEntitiesImported = null): void {
        $summary = grid402_sanctions_index_summary();
        if (is_file(GRID402_FILE_FREE)) {
            $freePayload = json_decode((string) @file_get_contents(GRID402_FILE_FREE), true);
            if (is_array($freePayload)) {
                $freePayload['sanctions_index'] = $summary;
                grid402_atomic_write(GRID402_FILE_FREE, $freePayload);
            }
        }
        $manifest = is_array($syncRes['manifest'] ?? null) ? $syncRes['manifest'] : [];
        $dfatStatus = (string) ($syncRes['dfat_sync_status'] ?? 'unknown');
        $degradedSources = is_array($syncRes['degraded_sources'] ?? null) ? $syncRes['degraded_sources'] : [];
        $totalEntities = (int) ($manifest['total_entities'] ?? ($summary['total_entities'] ?? 0));
        $totalAddresses = (int) ($manifest['total_addresses'] ?? ($summary['total_addresses'] ?? 0));
        $listsCounts = is_array($summary['lists_counts'] ?? null) ? $summary['lists_counts'] : [];
        $degradedLabels = [];
        foreach ($degradedSources as $srcKey => $srcReason) {
            $label = match ($srcKey) {
                'ofac_sdn' => 'OFAC SDN',
                'un_consolidated' => 'ONU',
                'eu_fsfi' => 'EU FSFi',
                'uk_ofsi' => 'UK OFSI',
                default => (string) $srcKey,
            };
            $shortReason = (string) (preg_replace('/^Upstream indisponivel para https?:\/\/\S+:\s*/i', '', (string) $srcReason) ?? $srcReason);
            $shortReason = (string) (preg_replace('/https?:\/\/\S+/i', '[upstream]', $shortReason) ?? $shortReason);
            $degradedLabels[] = $label . ': ' . trim($shortReason);
        }
        $baseMessage = $dfatEntitiesImported !== null
            ? "XLSX DFAT importado ({$dfatEntitiesImported} entidades) e índice consolidado ({$totalEntities} ent. · {$totalAddresses} wallets)."
            : "Índice sincronizado com sucesso ({$totalEntities} ent. · {$totalAddresses} wallets · DFAT: {$dfatStatus}).";
        if (!empty($degradedLabels)) {
            $baseMessage .= ' Aviso: cache anterior preservado para fonte(s) indisponível(is) — ' . implode('; ', $degradedLabels);
        }
        $payload = [
            'success' => true,
            'synced_at' => (string) ($manifest['synced_at'] ?? ($summary['last_synced_at'] ?? gmdate('c'))),
            'dfat_sync_status' => $dfatStatus,
            'degraded_sources' => $degradedSources,
            'total_entities' => $totalEntities,
            'total_addresses' => $totalAddresses,
            'lists_counts' => $listsCounts,
            'sanctions_index' => $summary,
            'message' => $baseMessage,
        ];
        if ($dfatEntitiesImported !== null) {
            $payload['dfat_entities_imported'] = $dfatEntitiesImported;
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    };

    if ($action === 'sync_sanctions') {
        header('Content-Type: application/json; charset=utf-8');
        if (!$isLoggedIn) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Sessao administrativa expirada ou nao autenticada.']);
            exit;
        }
        if (!grid402_validate_csrf($submittedCsrf)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Token CSRF de seguranca ausente ou invalido.']);
            exit;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        ignore_user_abort(true);
        @set_time_limit(360);
        require_once __DIR__ . '/sync_sanctions.php';
        $testFromDir = (defined('GRID402_TESTING') && GRID402_TESTING === true)
            ? trim((string) getenv('GRID402_TEST_SANCTIONS_FROM_DIR'))
            : '';
        try {
            $syncRes = grid402_run_sanctions_sync($testFromDir !== '' ? $testFromDir : null);
            $emitSanctionsSyncResult($syncRes);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => 'Falha ao sincronizar sanções: ' . $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    // 3.0a3. Importacao autenticada do XLSX oficial da DFAT (Entity-Only)
    if ($action === 'upload_dfat_xlsx') {
        header('Content-Type: application/json; charset=utf-8');
        if (!$isLoggedIn) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Sessao administrativa expirada ou nao autenticada.']);
            exit;
        }
        if (!grid402_validate_csrf($submittedCsrf)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Token CSRF de seguranca ausente ou invalido.']);
            exit;
        }
        $fileInfo = $_FILES['dfat_xlsx'] ?? null;
        if (!is_array($fileInfo) || (int) ($fileInfo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Envie um arquivo .xlsx valido no campo dfat_xlsx.']);
            exit;
        }
        $origName = (string) ($fileInfo['name'] ?? '');
        $tmpPath = (string) ($fileInfo['tmp_name'] ?? '');
        $fileSize = (int) ($fileInfo['size'] ?? 0);
        if (!str_ends_with(strtolower($origName), '.xlsx') || $fileSize < 100 || $fileSize > 15 * 1024 * 1024 || !is_file($tmpPath)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Arquivo invalido. Aceito apenas .xlsx entre 100 bytes e 15 MB.']);
            exit;
        }
        $magic = @file_get_contents($tmpPath, false, null, 0, 4);
        if ($magic !== "PK\x03\x04") {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Cabecalho ZIP/XLSX invalido. Baixe o .xlsx oficial em dfat.gov.au.']);
            exit;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        ignore_user_abort(true);
        @set_time_limit(360);
        require_once __DIR__ . '/sync_sanctions.php';
        try {
            $parsedCheck = grid402_sanctions_parse_au_dfat($tmpPath);
            $dfatCount = count($parsedCheck['records'] ?? []);
            if ($dfatCount <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Planilha DFAT sem registros Entity validos.']);
                exit;
            }
            $lastGoodDir = dirname(grid402_sanctions_index_dir());
            if (!is_dir($lastGoodDir)) {
                @mkdir($lastGoodDir, 0700, true);
            }
            $destPath = $lastGoodDir . '/au_dfat_last_good.xlsx';
            $tmpDest = $destPath . '.tmp.' . bin2hex(random_bytes(4));
            if (!@copy($tmpPath, $tmpDest) || !@rename($tmpDest, $destPath)) {
                @unlink($tmpDest);
                throw new RuntimeException('Nao foi possivel persistir au_dfat_last_good.xlsx.');
            }
            @chmod($destPath, 0600);
            $testFromDir = (defined('GRID402_TESTING') && GRID402_TESTING === true)
                ? trim((string) getenv('GRID402_TEST_SANCTIONS_FROM_DIR'))
                : '';
            $syncRes = grid402_run_sanctions_sync($testFromDir !== '' ? $testFromDir : null, null, null, true);
            $emitSanctionsSyncResult($syncRes, $dfatCount);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => 'Falha ao processar XLSX da DFAT: ' . $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    // 3.0a4. Emissao autenticada de Partner / Test Session Pass com Spend Controls travados
    if ($action === 'issue_partner_pass') {
        header('Content-Type: application/json; charset=utf-8');
        if (!$isLoggedIn) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Sessao administrativa expirada ou nao autenticada.']);
            exit;
        }
        if (!grid402_validate_csrf($submittedCsrf)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Token CSRF de seguranca ausente ou invalido.']);
            exit;
        }

        $rawLabel = trim((string) ($_POST['partner_label'] ?? 'partner-test'));
        $partnerLabel = trim((string) (preg_replace('/[^a-zA-Z0-9 _.-]+/', '', $rawLabel) ?? ''));
        if ($partnerLabel === '') {
            $partnerLabel = 'partner-test';
        }
        $partnerLabel = substr($partnerLabel, 0, 40);

        $creditsRaw = trim((string) ($_POST['credits'] ?? '100'));
        $credits = ($creditsRaw !== '' && preg_match('/^\d+$/', $creditsRaw) === 1) ? (int) $creditsRaw : -1;
        if ($credits < 1 || $credits > 500) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Informe credits entre 1 e 500.']);
            exit;
        }

        $dailyRaw = trim((string) ($_POST['daily_limit'] ?? '25'));
        $dailyLimit = ($dailyRaw !== '' && preg_match('/^\d+$/', $dailyRaw) === 1) ? (int) $dailyRaw : -1;
        if ($dailyLimit < 0 || $dailyLimit > 500) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Informe daily_limit entre 0 e 500.']);
            exit;
        }
        $effectiveDailyLimit = ($dailyLimit === 0) ? $credits : min($dailyLimit, $credits);

        $daysRaw = trim((string) ($_POST['validity_days'] ?? '30'));
        $validityDays = ($daysRaw !== '' && preg_match('/^\d+$/', $daysRaw) === 1) ? (int) $daysRaw : -1;
        if ($validityDays < 1 || $validityDays > 90) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Informe validity_days entre 1 e 90.']);
            exit;
        }

        $allowedRaw = trim((string) ($_POST['allowed_endpoints'] ?? ''));
        $cleanEndpoints = [];
        if ($allowedRaw !== '') {
            $catalogKeys = array_keys(grid402_get_utility_services());
            $partsEp = preg_split('/[\s,;]+/', strtolower($allowedRaw)) ?: [];
            foreach ($partsEp as $ep) {
                $epClean = trim($ep);
                if ($epClean === '') {
                    continue;
                }
                if ($epClean === 'pass' || !in_array($epClean, $catalogKeys, true)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => "Endpoint nao suportado em allowed_endpoints: '{$epClean}'."]);
                    exit;
                }
                $cleanEndpoints[] = $epClean;
            }
            $cleanEndpoints = array_values(array_unique($cleanEndpoints));
        }

        require_once __DIR__ . '/services/pass.php';
        try {
            $refTx = 'partner_test_' . gmdate('YmdHis') . '_' . bin2hex(random_bytes(4));
            $issued = grid402_issue_session_pass($refTx, max(5000, $credits * 5000), false);
            $passToken = (string) ($issued['pass_token'] ?? '');
            $tokenParts = explode('_', $passToken);
            $passId = $tokenParts[2] ?? '';
            if ($passToken === '' || $passId === '') {
                throw new RuntimeException('Falha ao gerar token de Partner Test Pass.');
            }

            $nowEpoch = time();
            $expiresEpoch = $nowEpoch + ($validityDays * 86400);
            $expiresIso = gmdate('Y-m-d\TH:i:s\Z', $expiresEpoch);
            $passesFile = defined('GRID402_FILE_PASSES') ? GRID402_FILE_PASSES : (GRID402_PRIVATE_DIR . '/session_passes.json');
            $fp = @fopen($passesFile, 'c+');
            if (!$fp || !flock($fp, LOCK_EX)) {
                if ($fp) {
                    fclose($fp);
                }
                throw new RuntimeException('Falha ao travar session_passes.json para finalizar Partner Test Pass.');
            }
            try {
                rewind($fp);
                $rawStore = (string) stream_get_contents($fp);
                $store = $rawStore !== '' ? (json_decode($rawStore, true) ?: []) : [];
                if (!isset($store[$passId]) || !is_array($store[$passId])) {
                    throw new RuntimeException('Registro do Session Pass emitido nao encontrado.');
                }
                $store[$passId]['tier'] = 'promo_partner_test';
                $store[$passId]['usdc_deposited'] = '0.0000 (Partner Test: ' . $partnerLabel . ')';
                $store[$passId]['credits_total'] = $credits;
                $store[$passId]['credits_remaining'] = $credits;
                $store[$passId]['credit_scale'] = 'v2_5000';
                $store[$passId]['expires_epoch'] = $expiresEpoch;
                $store[$passId]['expires_at'] = $expiresIso;
                $store[$passId]['daily_credit_limit'] = $effectiveDailyLimit;
                $store[$passId]['allowed_endpoints'] = $cleanEndpoints;
                $store[$passId]['locked_limits'] = true;
                $store[$passId]['promo_code'] = 'PARTNER_TEST';
                $store[$passId]['promo_partner'] = $partnerLabel;
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, (string) json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                fflush($fp);
            } finally {
                flock($fp, LOCK_UN);
                fclose($fp);
            }

            echo json_encode([
                'success' => true,
                'pass_token' => $passToken,
                'pass_id' => $passId,
                'partner_label' => $partnerLabel,
                'tier' => 'promo_partner_test',
                'credits_total' => $credits,
                'daily_credit_limit' => $effectiveDailyLimit,
                'validity_days' => $validityDays,
                'expires_at' => $expiresIso,
                'allowed_endpoints' => $cleanEndpoints,
                'locked_limits' => true,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => 'Falha ao emitir Partner Test Pass: ' . $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
    if ($action === 'save_telegram_config') {
        header('Content-Type: application/json; charset=utf-8');
        if (!$isLoggedIn) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Sessao administrativa expirada ou nao autenticada.']);
            exit;
        }
        if (!grid402_validate_csrf($submittedCsrf)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Token CSRF de seguranca ausente ou invalido.']);
            exit;
        }

        $inputToken = trim((string)($_POST['bot_token'] ?? ''));
        $inputChat = trim((string)($_POST['chat_id'] ?? ''));
        $existingCreds = grid402_resolve_telegram_credentials();

        if ($inputToken === '' && $existingCreds['token'] !== '') {
            $inputToken = $existingCreds['token'];
        }
        if ($inputChat === '' && $existingCreds['chat_id'] !== '') {
            $inputChat = $existingCreds['chat_id'];
        }

        if (preg_match('/^\d{6,15}:[A-Za-z0-9_-]{20,80}$/', $inputToken) !== 1) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Formato de Bot Token invalido. Exemplo esperado: 123456789:AAH...']);
            exit;
        }
        if (preg_match('/^(-?\d{5,20}|@[A-Za-z0-9_]{4,64})$/', $inputChat) !== 1) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Formato de Chat ID invalido. Exemplo esperado: 123456789 ou -100123456789.']);
            exit;
        }

        if (!grid402_save_telegram_config($inputToken, $inputChat)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Nao foi possivel gravar private_data/telegram_config.json no servidor.']);
            exit;
        }

        $skipTest = ((string)($_POST['skip_test'] ?? '') === '1');
        $adminSaveCountry = function_exists('grid402_resolve_client_country')
            ? grid402_resolve_client_country(null, true)
            : null;
        $sent = $skipTest ? false : grid402_notify_telegram_purchase('cnpj', 0.0100, '0x' . str_repeat('a', 64), true, 'base', $adminSaveCountry);
        $tgStatus = grid402_telegram_runtime_status();
        $errDetail = (string) ($tgStatus['last_status']['error'] ?? '');

        echo json_encode([
            'success' => true,
            'test_sent' => $sent,
            'telegram_status' => $tgStatus,
            'message' => $sent
                ? 'Credenciais salvas e alerta de teste entregue no Telegram!'
                : ($skipTest ? 'Credenciais do Telegram salvas com sucesso!' : ('Credenciais salvas, mas o teste falhou' . ($errDetail !== '' ? ': ' . $errDetail : '.'))),
        ]);
        exit;
    }

    // 3.0c. Configuracao persistente do RapidAPI Proxy Secret (salvo em storage/rapidapi_config.json)
    if ($action === 'reset_promo_claims' || ((string) ($_POST['action'] ?? '') === 'reset_promo_claims')) {
        header('Content-Type: application/json; charset=utf-8');
        if (!$isLoggedIn) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Sessao administrativa expirada ou nao autenticada.']);
            exit;
        }
        if (!grid402_validate_csrf($submittedCsrf)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Token CSRF de seguranca ausente ou invalido.']);
            exit;
        }
        require_once __DIR__ . '/services/promo_pass.php';
        $promoCode = trim((string) ($_POST['code'] ?? 'MCPTRY50'));
        $res = grid402_promo_reset_campaign($promoCode);
        http_response_code((int) ($res['code'] ?? 200));
        echo json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save_rapidapi_config') {
        header('Content-Type: application/json; charset=utf-8');
        if (!$isLoggedIn) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Sessao administrativa expirada ou nao autenticada.']);
            exit;
        }
        if (!grid402_validate_csrf($submittedCsrf)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Token CSRF de seguranca ausente ou invalido.']);
            exit;
        }

        $isClear = ((string) ($_POST['clear'] ?? '') === '1');
        if ($isClear) {
            if (!grid402_save_rapidapi_config('')) {
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Nao foi possivel remover rapidapi_config.json no servidor.']);
                exit;
            }
            $rapidStatus = grid402_rapidapi_runtime_status();
            $msg = ($rapidStatus['source'] === 'env')
                ? 'Arquivo rapidapi_config.json removido (observacao: GRID402_RAPIDAPI_PROXY_SECRET no .env continua ativo).'
                : 'Configuracao salva no painel removida. RapidAPI Bridge desativado.';
            echo json_encode([
                'success' => true,
                'rapidapi_status' => $rapidStatus,
                'message' => $msg,
            ]);
            exit;
        }

        $rawInput = trim((string) ($_POST['proxy_secret'] ?? ''));
        $tokens = preg_split('/[\r\n,;]+/', $rawInput, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($tokens) || empty($tokens) || count($tokens) > 10) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Informe de 1 a 10 segredos X-RapidAPI-Proxy-Secret separados por virgula.']);
            exit;
        }
        $validList = [];
        foreach ($tokens as $tok) {
            $cleanTok = trim($tok);
            if (preg_match('/^\S{16,256}$/', $cleanTok) !== 1) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Formato invalido. Cada X-RapidAPI-Proxy-Secret deve ter de 16 a 256 caracteres sem espacos.']);
                exit;
            }
            $validList[] = $cleanTok;
        }
        $serializedSecrets = implode(',', array_values(array_unique($validList)));

        if (!grid402_save_rapidapi_config($serializedSecrets)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Nao foi possivel gravar rapidapi_config.json no servidor.']);
            exit;
        }

        $rapidStatus = grid402_rapidapi_runtime_status();
        $rapidCount = (int) ($rapidStatus['count'] ?? 0);
        if ($rapidStatus['source'] === 'mixed') {
            $msg = "RapidAPI Bridge ativo com {$rapidCount} segredos (.env + painel persistente)!";
        } elseif ($rapidStatus['source'] === 'env') {
            $msg = 'Segredos salvos em rapidapi_config.json em conjunto com GRID402_RAPIDAPI_PROXY_SECRET do .env.';
        } else {
            $msg = ($rapidCount > 1)
                ? "RapidAPI Bridge ativado com {$rapidCount} segredos (salvo em storage persistente)!"
                : 'RapidAPI Bridge ativado com sucesso (salvo em storage persistente)!';
        }
        echo json_encode([
            'success' => true,
            'rapidapi_status' => $rapidStatus,
            'message' => $msg,
        ]);
        exit;
    }

    // 3.0. Alteracao de Senha / Usuario / 2FA Autenticada
    if ($action === 'change_password') {
        $isJsonReq = ((isset($_GET['format']) and $_GET['format'] === 'json') or
                      (str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')));

        if (!$isLoggedIn) {
            http_response_code(401);
            if ($isJsonReq) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'Sessao administrativa expirada ou nao autenticada.']);
            } else {
                header('Location: /admin');
            }
            exit;
        }

        if (!grid402_validate_csrf($submittedCsrf)) {
            http_response_code(403);
            if ($isJsonReq) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'Token CSRF de seguranca ausente ou invalido. Recarregue a pagina.']);
            } else {
                $errorMsg = 'Token CSRF de seguranca invalido ou expirado.';
            }
            exit;
        }

        $currPass = (string) ($_POST['current_password'] ?? '');
        $newPass = (string) ($_POST['new_password'] ?? '');
        $newPassConfirm = (string) ($_POST['new_password_confirm'] ?? '');
        $newUsername = trim((string) ($_POST['new_username'] ?? ''));
        $hasTwoFactorField = array_key_exists('two_factor_telegram', $_POST);
        $twoFactorEnabled = $hasTwoFactorField ? ((string) $_POST['two_factor_telegram'] === '1') : null;

        $authContent = @file_get_contents($authFile);
        $authData = $authContent ? @json_decode($authContent, true) : null;

        $pErr = '';
        if (!$authData or !password_verify($currPass, (string)($authData['password_hash'] ?? ''))) {
            $pErr = 'A senha atual informada esta incorreta.';
        } elseif ($newUsername !== '' and strlen($newUsername) < 3) {
            $pErr = 'O nome de usuario deve ter no minimo 3 caracteres.';
        } elseif ($newPass !== '' or $newPassConfirm !== '' or (!$hasTwoFactorField and $newUsername === '')) {
            if (strlen($newPass) < 8) {
                $pErr = 'A nova senha deve ter no minimo 8 caracteres.';
            } elseif ($newPass !== $newPassConfirm) {
                $pErr = 'A nova senha e a confirmacao nao coincidem.';
            }
        }

        if ($pErr !== '') {
            if ($isJsonReq) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => $pErr]);
                exit;
            } else {
                $errorMsg = $pErr;
            }
        } else {
            if ($newPass !== '') {
                $authData['password_hash'] = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => 11]);
            }
            if ($newUsername !== '') {
                $authData['username'] = $newUsername;
                $_SESSION['admin_user'] = $newUsername;
            }
            if ($twoFactorEnabled !== null) {
                $authData['two_factor_telegram'] = $twoFactorEnabled;
            }
            $authData['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
            grid402_atomic_write($authFile, $authData);

            if ($isJsonReq) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => true,
                    'message' => 'Credenciais e configuracoes de seguranca atualizadas com sucesso!',
                    'username' => (string) ($authData['username'] ?? ''),
                    'two_factor_telegram' => (bool) ($authData['two_factor_telegram'] ?? true),
                ]);
                exit;
            } else {
                $successMsg = 'Senha alterada com sucesso!';
            }
        }
    } elseif ($action === 'verify_2fa' || isset($_POST['otp_code'])) {
        // 3.0c. Verificacao do Codigo 2FA enviado via Telegram
        $clientIp = function_exists('grid402_get_trusted_client_ip') ? grid402_get_trusted_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $pending = $_SESSION['admin_2fa_pending'] ?? null;

        if (!grid402_validate_csrf($submittedCsrf)) {
            $errorMsg = 'Token CSRF de seguranca invalido ou expirado. Recarregue a pagina.';
        } elseif (!is_array($pending)) {
            $errorMsg = 'Nenhum desafio 2FA ativo na sessao. Faca login novamente.';
        } elseif (!hash_equals((string)($pending['fingerprint'] ?? ''), grid402_admin_session_fingerprint())) {
            unset($_SESSION['admin_2fa_pending']);
            $errorMsg = 'Desafio 2FA invalidado por mudanca de rede ou navegador. Faca login novamente.';
        } elseif (time() > (int)($pending['expires_at'] ?? 0)) {
            unset($_SESSION['admin_2fa_pending']);
            $errorMsg = 'O código 2FA expirou (validade de 5 minutos). Faça login novamente.';
        } else {
            $_SESSION['admin_2fa_pending']['attempts'] = ((int)($pending['attempts'] ?? 0)) + 1;
            $attempts = (int) $_SESSION['admin_2fa_pending']['attempts'];
            $otpInput = preg_replace('/\D/', '', (string)($_POST['otp_code'] ?? ''));
            $expectedHash = (string)($pending['code_hash'] ?? '');
            $actualHash = hash_hmac('sha256', (string) $otpInput, $csrfToken);

            if ($otpInput !== '' && strlen((string) $otpInput) === 6 && hash_equals($expectedHash, $actualHash)) {
                $authContent = @file_get_contents($authFile);
                $authData = $authContent ? @json_decode($authContent, true) : null;
                $verifiedUser = (string)($pending['username'] ?? ($authData['username'] ?? 'admin'));

                if (is_array($authData)) {
                    $authData['last_login'] = gmdate('Y-m-d\TH:i:s\Z');
                    $authData['login_count'] = ((int)($authData['login_count'] ?? 0)) + 1;
                    grid402_atomic_write($authFile, $authData);
                }

                grid402_reset_login_rate($clientIp);
                grid402_establish_admin_session($verifiedUser);
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }
                header('Location: /admin');
                exit;
            } else {
                usleep(250000);
                if ($attempts >= 5) {
                    unset($_SESSION['admin_2fa_pending']);
                    grid402_record_login_failure($clientIp);
                    $errorMsg = 'Limite de 5 tentativas para o código 2FA excedido. Faça login novamente.';
                } else {
                    $rem2fa = 5 - $attempts;
                    $errorMsg = "Código 2FA incorreto. ({$rem2fa} tentativa(s) restante(s)).";
                }
            }
        }
    } elseif ($action === 'resend_2fa') {
        // 3.0d. Reenvio do Codigo 2FA via Telegram
        $clientIp = function_exists('grid402_get_trusted_client_ip') ? grid402_get_trusted_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $pending = $_SESSION['admin_2fa_pending'] ?? null;

        if (!grid402_validate_csrf($submittedCsrf)) {
            $errorMsg = 'Token CSRF de seguranca invalido ou expirado.';
        } elseif (!is_array($pending)) {
            $errorMsg = 'Nenhum desafio 2FA ativo. Faca login novamente.';
        } elseif ((time() - (int)($pending['sent_at'] ?? 0)) < 15) {
            $waitSec = max(1, 15 - (time() - (int)($pending['sent_at'] ?? 0)));
            $errorMsg = "Aguarde {$waitSec}s antes de solicitar um novo código.";
        } else {
            $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $maskedIp = function_exists('grid402_mask_ip') ? grid402_mask_ip($clientIp) : $clientIp;
            if (grid402_send_telegram_admin_otp((string)($pending['username'] ?? 'admin'), $otpCode, $maskedIp)) {
                $_SESSION['admin_2fa_pending']['code_hash'] = hash_hmac('sha256', $otpCode, $csrfToken);
                $_SESSION['admin_2fa_pending']['expires_at'] = time() + 300;
                $_SESSION['admin_2fa_pending']['attempts'] = 0;
                $_SESSION['admin_2fa_pending']['sent_at'] = time();
                $successMsg = 'Novo código de 6 dígitos enviado para o seu Telegram.';
            } else {
                $errorMsg = 'Falha ao reenviar código pelo Telegram.';
            }
        }
    } elseif ($action === 'forgot_password') {
        // 3.0e. Solicitação de Envio de Código de Recuperação via Telegram
        $clientIp = function_exists('grid402_get_trusted_client_ip') ? grid402_get_trusted_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $tgStatus = function_exists('grid402_telegram_runtime_status') ? grid402_telegram_runtime_status() : ['configured' => false];

        $isTestCapture = ((string) grid402_env('GRID402_TEST_OTP_CAPTURE', '') === '1' && in_array($clientIp, ['127.0.0.1', '::1'], true));

        if (!grid402_validate_csrf($submittedCsrf)) {
            $errorMsg = 'Token CSRF de segurança inválido ou expirado. Recarregue a página.';
        } elseif (!$hasSetup) {
            $errorMsg = 'Nenhuma credencial configurada no sistema. Crie as credenciais no primeiro acesso.';
        } elseif (empty($tgStatus['configured']) && !$isTestCapture) {
            $errorMsg = 'Recuperação via Telegram indisponível: o bot @GRIG402BOT não está configurado neste servidor.';
        } else {
            $lastSent = (int)($_SESSION['admin_recovery_pending']['sent_at'] ?? 0);
            if ($lastSent > 0 && (time() - $lastSent) < 30) {
                $waitSec = max(1, 30 - (time() - $lastSent));
                $errorMsg = "Um código de recuperação já foi enviado recentemente. Aguarde {$waitSec}s para novo envio.";
            } else {
                $rateCheck = grid402_check_recovery_rate($clientIp);
                if (!$rateCheck['allowed']) {
                    $waitMinutes = max(1, (int) ceil(($rateCheck['retry_after'] ?? 600) / 60));
                    $errorMsg = "Muitas tentativas de recuperação. Acesso temporariamente bloqueado por {$waitMinutes} minuto(s).";
                } else {
                    $authRaw = @file_get_contents($authFile);
                    $authData = $authRaw ? @json_decode($authRaw, true) : null;
                    $targetUser = (string)($authData['username'] ?? 'admin');
                    $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $maskedIp = function_exists('grid402_mask_ip') ? grid402_mask_ip($clientIp) : $clientIp;

                    if (grid402_send_telegram_admin_recovery_otp($targetUser, $otpCode, $maskedIp)) {
                        grid402_record_recovery_attempt($clientIp);
                        $_SESSION['admin_recovery_pending'] = [
                            'username' => $targetUser,
                            'code_hash' => hash_hmac('sha256', $otpCode, $csrfToken),
                            'expires_at' => time() + 600, // 10 minutos
                            'attempts' => 0,
                            'sent_at' => time(),
                            'fingerprint' => grid402_admin_session_fingerprint(),
                        ];
                        $successMsg = 'Código de segurança de 6 dígitos enviado para o seu Telegram (@GRIG402BOT)!';
                    } else {
                        $errorMsg = 'Falha ao despachar mensagem pelo Telegram. Verifique se o bot está ativo.';
                    }
                }
            }
        }
    } elseif ($action === 'resend_recovery') {
        // 3.0f. Reenvio de Código de Recuperação via Telegram
        $clientIp = function_exists('grid402_get_trusted_client_ip') ? grid402_get_trusted_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $pending = $_SESSION['admin_recovery_pending'] ?? null;

        if (!grid402_validate_csrf($submittedCsrf)) {
            $errorMsg = 'Token CSRF de segurança inválido ou expirado. Recarregue a página.';
        } elseif (!is_array($pending)) {
            $errorMsg = 'Nenhuma solicitação de recuperação ativa. Clique em "Esqueci minha senha" novamente.';
        } elseif ((time() - (int)($pending['sent_at'] ?? 0)) < 30) {
            $waitSec = max(1, 30 - (time() - (int)($pending['sent_at'] ?? 0)));
            $errorMsg = "Aguarde {$waitSec}s antes de solicitar um novo código.";
        } else {
            $rateCheck = grid402_check_recovery_rate($clientIp);
            if (!$rateCheck['allowed']) {
                $waitMinutes = max(1, (int) ceil(($rateCheck['retry_after'] ?? 600) / 60));
                $errorMsg = "Limite de solicitações excedido. Aguarde {$waitMinutes} minuto(s).";
            } else {
                $targetUser = (string)($pending['username'] ?? 'admin');
                $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $maskedIp = function_exists('grid402_mask_ip') ? grid402_mask_ip($clientIp) : $clientIp;

                if (grid402_send_telegram_admin_recovery_otp($targetUser, $otpCode, $maskedIp)) {
                    grid402_record_recovery_attempt($clientIp);
                    $_SESSION['admin_recovery_pending']['code_hash'] = hash_hmac('sha256', $otpCode, $csrfToken);
                    $_SESSION['admin_recovery_pending']['expires_at'] = time() + 600;
                    $_SESSION['admin_recovery_pending']['attempts'] = 0;
                    $_SESSION['admin_recovery_pending']['sent_at'] = time();
                    $successMsg = 'Novo código de recuperação de 6 dígitos enviado para o seu Telegram.';
                } else {
                    $errorMsg = 'Falha ao reenviar código pelo Telegram.';
                }
            }
        }
    } elseif ($action === 'confirm_recovery' || isset($_POST['recovery_otp'])) {
        // 3.0g. Validação do Código e Redefinição de Senha
        $clientIp = function_exists('grid402_get_trusted_client_ip') ? grid402_get_trusted_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $pending = $_SESSION['admin_recovery_pending'] ?? null;

        if (!grid402_validate_csrf($submittedCsrf)) {
            $errorMsg = 'Token CSRF de segurança inválido ou expirado. Recarregue a página.';
        } elseif (!is_array($pending)) {
            $errorMsg = 'Nenhuma solicitação de recuperação ativa. Inicie a recuperação novamente.';
        } elseif (!hash_equals((string)($pending['fingerprint'] ?? ''), grid402_admin_session_fingerprint())) {
            unset($_SESSION['admin_recovery_pending']);
            $errorMsg = 'Solicitação invalidada por mudança de rede ou navegador. Inicie novamente.';
        } elseif (time() > (int)($pending['expires_at'] ?? 0)) {
            unset($_SESSION['admin_recovery_pending']);
            $errorMsg = 'O código de recuperação expirou (validade de 10 minutos). Solicite um novo código.';
        } else {
            $_SESSION['admin_recovery_pending']['attempts'] = ((int)($pending['attempts'] ?? 0)) + 1;
            $attempts = (int) $_SESSION['admin_recovery_pending']['attempts'];
            $otpInput = preg_replace('/\D/', '', (string)($_POST['recovery_otp'] ?? ''));
            $expectedHash = (string)($pending['code_hash'] ?? '');
            $actualHash = hash_hmac('sha256', (string) $otpInput, $csrfToken);

            if ($otpInput !== '' && strlen((string) $otpInput) === 6 && hash_equals($expectedHash, $actualHash)) {
                $newPass = (string)($_POST['new_password'] ?? '');
                $newPassConfirm = (string)($_POST['new_password_confirm'] ?? '');

                if (strlen($newPass) < 8) {
                    $errorMsg = 'A nova senha deve ter pelo menos 8 caracteres.';
                } elseif ($newPass !== $newPassConfirm) {
                    $errorMsg = 'As novas senhas digitadas não coincidem.';
                } else {
                    $authContent = @file_get_contents($authFile);
                    $authData = $authContent ? @json_decode($authContent, true) : null;
                    if (!is_array($authData)) {
                        $authData = [
                            'username' => (string)($pending['username'] ?? 'admin'),
                            'two_factor_telegram' => true,
                            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
                        ];
                    }
                    $authData['password_hash'] = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => 11]);
                    $authData['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
                    $authData['last_login'] = gmdate('Y-m-d\TH:i:s\Z');
                    $authData['login_count'] = ((int)($authData['login_count'] ?? 0)) + 1;
                    grid402_atomic_write($authFile, $authData);

                    $targetUser = (string)($authData['username'] ?? ($pending['username'] ?? 'admin'));
                    $maskedIp = function_exists('grid402_mask_ip') ? grid402_mask_ip($clientIp) : $clientIp;
                    grid402_reset_login_rate($clientIp);
                    grid402_notify_telegram_admin_password_reset($targetUser, $maskedIp);

                    unset($_SESSION['admin_recovery_pending']);
                    grid402_establish_admin_session($targetUser);
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    header('Location: /admin?recovery=done');
                    exit;
                }
            } else {
                usleep(250000);
                if ($attempts >= 5) {
                    unset($_SESSION['admin_recovery_pending']);
                    grid402_record_login_failure($clientIp);
                    $errorMsg = 'Limite de 5 tentativas de código excedido. Solicite um novo código.';
                } else {
                    $rem = 5 - $attempts;
                    $errorMsg = "Código de recuperação incorreto. ({$rem} tentativa(s) restante(s)).";
                }
            }
        }
    } elseif (!$hasSetup) {
        if (!grid402_validate_csrf($submittedCsrf)) {
            $errorMsg = 'Token CSRF de seguranca invalido ou expirado. Recarregue a pagina.';
        } else {
            // 3.1. Setup de Primeiro Acesso
            $user = trim((string) ($_POST['username'] ?? ''));
            $pass = (string) ($_POST['password'] ?? '');
            $passConfirm = (string) ($_POST['password_confirm'] ?? '');

            if (strlen($user) < 3) {
                $errorMsg = 'O nome de usuário deve ter pelo menos 3 caracteres.';
            } elseif (strlen($pass) < 8) {
                $errorMsg = 'A senha deve ter pelo menos 8 caracteres.';
            } elseif ($pass !== $passConfirm) {
                $errorMsg = 'As senhas informadas não coincidem.';
            } else {
                $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 11]);
                $authData = [
                    'username' => $user,
                    'password_hash' => $hash,
                    'two_factor_telegram' => true,
                    'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
                    'last_login' => gmdate('Y-m-d\TH:i:s\Z'),
                    'login_count' => 1,
                ];
                $saved = grid402_atomic_write($authFile, $authData);

                if (!$saved or !file_exists($authFile)) {
                    $errorMsg = 'Erro crítico: não foi possível gravar as credenciais no disco. Verifique permissões do diretório de armazenamento.';
                } else {
                    grid402_establish_admin_session($user);
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    header('Location: /admin?setup=success');
                    exit;
                }
            }
        }
    } else {
        // 3.2. Login Normal com Protecao Anti-Brute-Force + 2FA Telegram
        $clientIp = function_exists('grid402_get_trusted_client_ip') ? grid402_get_trusted_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $rateCheck = grid402_check_login_rate($clientIp);

        if (!$rateCheck['allowed']) {
            http_response_code(429);
            $waitMinutes = max(1, (int) ceil(($rateCheck['retry_after'] ?? 900) / 60));
            $errorMsg = "Muitas tentativas incorretas. Acesso bloqueado por seguranca por {$waitMinutes} minuto(s).";
        } elseif (!grid402_validate_csrf($submittedCsrf)) {
            $errorMsg = 'Token CSRF de seguranca invalido ou expirado. Recarregue a pagina.';
        } else {
            $user = trim((string) ($_POST['username'] ?? ''));
            $pass = (string) ($_POST['password'] ?? '');

            $authContent = @file_get_contents($authFile);
            $authData = $authContent ? @json_decode($authContent, true) : null;

            if ($authData and $user === ($authData['username'] ?? '') and password_verify($pass, (string)($authData['password_hash'] ?? ''))) {
                if (grid402_is_telegram_2fa_required($authData)) {
                    $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $maskedIp = function_exists('grid402_mask_ip') ? grid402_mask_ip($clientIp) : $clientIp;
                    $sentOtp = grid402_send_telegram_admin_otp((string) $authData['username'], $otpCode, $maskedIp);

                    if ($sentOtp) {
                        $_SESSION['admin_2fa_pending'] = [
                            'username' => (string) $authData['username'],
                            'code_hash' => hash_hmac('sha256', $otpCode, $csrfToken),
                            'expires_at' => time() + 300,
                            'attempts' => 0,
                            'sent_at' => time(),
                            'fingerprint' => grid402_admin_session_fingerprint(),
                        ];
                    } else {
                        $errorMsg = 'Não foi possível enviar o código 2FA para o Telegram. Verifique a conectividade do bot.';
                    }
                } else {
                    grid402_reset_login_rate($clientIp);
                    grid402_establish_admin_session((string) $authData['username']);

                    $authData['last_login'] = gmdate('Y-m-d\TH:i:s\Z');
                    $authData['login_count'] = ((int)($authData['login_count'] ?? 0)) + 1;
                    grid402_atomic_write($authFile, $authData);

                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    header('Location: /admin');
                    exit;
                }
            } else {
                grid402_record_login_failure($clientIp);
                usleep(350000); // Delay defensivo anti-bruteforce
                $rem = max(0, ($rateCheck['remaining'] ?? 5) - 1);
                $errorMsg = ($rem > 0)
                    ? "Usuário ou senha incorretos. ({$rem} tentativa(s) restante(s) antes do bloqueio)."
                    : "Usuário ou senha incorretos. Acesso bloqueado por segurança por 15 minutos.";
            }
        }
    }
}

// 4. Endpoints de API JSON e Exportacao CSV
// Mapas canonicos de origem de pagamento e categoria de falha (usados no CSV, no JSON e no painel)
$paymentSourceLabels = [
    'facilitator' => 'Facilitador x402 (settle)',
    'pass' => 'Session pass',
    'web3_topup' => 'Web3 Top-Up (Pass)',
    'mercadopago' => 'Pix / Cartão (Mercado Pago)',
    'rapidapi' => 'RapidAPI Hub',
    'mcp' => 'MCP Server (/mcp e stdio)',
    'mcp_sandbox' => 'MCP Auto-Trial (1/dia)',
    'solana_spl' => 'Solana SPL (USDC)',
    'evm_base' => 'Base EVM (On-Chain)',
    'evm_polygon' => 'Polygon EVM (On-Chain)',
    'evm_arbitrum' => 'Arbitrum EVM (On-Chain)',
    'evm_optimism' => 'Optimism EVM (On-Chain)',
    'evm_ethereum' => 'Ethereum EVM (On-Chain)',
    'tx_hash' => 'TX hash (legado)',
    'promo_pass' => 'Session Pass de promoção',
    'qa_pass' => 'Session Pass de QA',
    'unclassified_pass' => 'Session Pass sem classificação',
    'facilitator_verify_only' => 'Facilitador (verify only)',
    'sandbox' => 'Sandbox',
    'unknown' => 'Não identificada',
];
$failureCategoryLabels = [
    'invalid_proof' => 'Prova inválida',
    'payment_rejected' => 'Pagamento rejeitado',
    'authorization_expired' => 'Autorização expirada',
    'replay' => 'Replay (já usado)',
    'facilitator_unavailable' => 'Facilitador indisponível',
    'facilitator_disabled' => 'Facilitador desativado',
    'mercadopago_gateway_error' => 'Falha gateway Mercado Pago',
    'sandbox_rate_limited' => 'Cota sandbox atingida (429)',
    'compliance_probe' => 'Probes de conformidade (x402lint/preflight)',
    'unknown' => 'Outros',
];
$paymentSourceKeys = array_keys($paymentSourceLabels);
$failureCategoryKeys = array_keys($failureCategoryLabels);

/**
 * Calcula indicadores operacionais recentes (Hoje vs. Ontem + janela de 1h/6h/24h nos recent_events).
 */
function grid402_admin_recent_pulse(array $metrics): array {
    $tz = new DateTimeZone('America/Sao_Paulo');
    $todayDt = new DateTimeImmutable('now', $tz);
    $todayKey = $todayDt->format('Y-m-d');
    $yesterdayKey = $todayDt->modify('-1 day')->format('Y-m-d');

    $daily = is_array($metrics['daily'] ?? null) ? $metrics['daily'] : [];
    $todayRow = is_array($daily[$todayKey] ?? null) ? $daily[$todayKey] : [];
    $yesterdayRow = is_array($daily[$yesterdayKey] ?? null) ? $daily[$yesterdayKey] : [];

    $events = is_array($metrics['recent_events'] ?? null) ? $metrics['recent_events'] : [];
    $nowTs = time();
    $last1h = 0;
    $last6h = 0;
    $last24h = 0;
    $challengeClean = 0;
    $paymentFailures = 0;
    $sandboxCount = 0;
    $freeCount = 0;
    $paidCount = 0;
    $errorNon402Count = 0;
    $recentServices = [];

    foreach ($events as $ev) {
        if (!is_array($ev)) {
            continue;
        }
        $tsStr = (string) ($ev['timestamp'] ?? '');
        $evTs = $tsStr !== '' ? strtotime($tsStr) : false;
        if ($evTs !== false) {
            $age = $nowTs - (int) $evTs;
            if ($age <= 3600) {
                $last1h++;
            }
            if ($age <= 21600) {
                $last6h++;
            }
            if ($age <= 86400) {
                $last24h++;
            }
        }

        $status = (int) ($ev['status'] ?? 200);
        $type = (string) ($ev['type'] ?? '');
        $failureCat = $ev['failure_category'] ?? null;
        $svc = (string) ($ev['service'] ?? 'unknown');
        if ($svc !== '') {
            $recentServices[$svc] = ((int) ($recentServices[$svc] ?? 0)) + 1;
        }

        if ($type === 'paid' || !empty($ev['is_paid'])) {
            $paidCount++;
        } elseif ($type === 'sandbox') {
            $sandboxCount++;
        } elseif ($status === 402) {
            if (!empty($failureCat)) {
                $paymentFailures++;
            } else {
                $challengeClean++;
            }
        } elseif ($status >= 400) {
            $errorNon402Count++;
            if (!empty($failureCat)) {
                $paymentFailures++;
            }
        } else {
            $freeCount++;
        }
    }

    arsort($recentServices);
    $topRecentServices = [];
    foreach (array_slice($recentServices, 0, 6, true) as $svcName => $cnt) {
        $topRecentServices[] = ['service' => (string) $svcName, 'count' => (int) $cnt];
    }

    return [
        'today_date' => $todayDt->format('d/m'),
        'yesterday_date' => $todayDt->modify('-1 day')->format('d/m'),
        'today_requests' => (int) ($todayRow['requests'] ?? 0),
        'today_page_views' => (int) ($todayRow['page_views'] ?? 0),
        'today_paid' => (int) ($todayRow['paid'] ?? 0),
        'yesterday_requests' => (int) ($yesterdayRow['requests'] ?? 0),
        'yesterday_page_views' => (int) ($yesterdayRow['page_views'] ?? 0),
        'yesterday_paid' => (int) ($yesterdayRow['paid'] ?? 0),
        'buffer_total' => count($events),
        'last_1h_count' => $last1h,
        'last_6h_count' => $last6h,
        'last_24h_count' => $last24h,
        'challenge_402_clean' => $challengeClean,
        'payment_failures' => $paymentFailures,
        'sandbox_count' => $sandboxCount,
        'free_count' => $freeCount,
        'paid_count' => $paidCount,
        'error_non_402_count' => $errorNon402Count,
        'top_recent_services' => $topRecentServices,
    ];
}

// 4.1. Endpoint de Exportacao Financeira CSV (/admin?api=export_csv)
if ($apiParam === 'export_csv') {
    if (!$isLoggedIn) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Unauthorized', 'message' => 'Sessão administrativa expirada ou inválida.'], JSON_PRETTY_PRINT);
        exit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $metrics = grid402_get_metrics();
    $forex = grid402_service_forex();
    $usdRate = (float)($forex['rates']['USD']['bid'] ?? 5.50);
    $csvScope = strtolower(trim((string) ($_GET['scope'] ?? 'recent')));
    $events = $metrics['recent_events'] ?? [];

    if ($csvScope === 'paid') {
        // Exportacao historica de todas as transacoes pagas a partir do requests.jsonl (+ rotacionado .1)
        $paidSourcesList = ['facilitator', 'tx_hash', 'pass', 'web3_topup', 'mercadopago', 'rapidapi', 'solana_spl', 'mcp'];
        $historicalPaid = [];
        $logPath = function_exists('grid402_get_request_log_path') ? grid402_get_request_log_path() : (GRID402_PRIVATE_DIR . '/requests.jsonl');
        $priceMap = [
            'pass' => 2.0000, 'pass-emitir' => 2.0000,
            'dossier' => 0.0500, 'compliance' => 0.0300, 'kyb-audit' => 0.0250, 'ofac' => 0.0200, 'lei' => 0.0100,
            'cnpj' => 0.0050, 'domain-audit' => 0.0150, 'market-snapshot' => 0.0150, 'token-safety' => 0.0150,
            'prediction-markets' => 0.0100, 'sec-company' => 0.0100, 'abn' => 0.0100, 'vuln-audit' => 0.0050, 'chain-telemetry' => 0.0050,
            'x402-guard' => 0.0050, 'decripto' => 0.0050, 'batch' => 0.0050, 'sanctions' => 0.0050,
            'tcu-inidoneos' => 0.0050, 'cvm-participants' => 0.0050, 'bcb-proibidos' => 0.0050,
            'cnj-extract' => 0.0050, 'monetary-correction' => 0.0050, 'ddd-anatel' => 0.0050,
            'simples' => 0.0100, 'extract' => 0.0050, 'email-verify' => 0.0050,
            'notarize' => 0.0050, 'forex' => 0.0050, 'crypto' => 0.0050, 'indicators' => 0.0050, 'bcb-sgs' => 0.0050,
            'inflation-br' => 0.0050, 'macro-br' => 0.0050, 'holidays' => 0.0050,
            'workdays' => 0.0050, 'global-markets' => 0.0050, 'dns' => 0.0050, 'ssl' => 0.0050, 'asn' => 0.0050, 'cep' => 0.0050,
        ];
        if (function_exists('grid402_get_utility_services')) {
            foreach (grid402_get_utility_services() as $svcKey => $svcMeta) {
                if ($svcKey === 'pass' || !isset($svcMeta['price_usdc']) || !is_numeric($svcMeta['price_usdc'])) {
                    continue;
                }
                $priceMap[$svcKey] = (float) $svcMeta['price_usdc'];
            }
        }
        foreach ([$logPath, $logPath . '.1'] as $candidateLog) {
            if (!is_file($candidateLog) || !is_readable($candidateLog)) {
                continue;
            }
            $lines = @file($candidateLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!is_array($lines)) {
                continue;
            }
            foreach (array_reverse($lines) as $ln) {
                $row = @json_decode($ln, true);
                if (!is_array($row)) continue;
                $src = strtolower((string) ($row['payment_source'] ?? ''));
                if ((int) ($row['status'] ?? 0) !== 200) continue;
                if (in_array($row['query_activity_class'] ?? null, ['qa', 'promotion', 'unknown', 'replay'], true)) continue;
                if (!in_array($src, $paidSourcesList, true) && !str_starts_with($src, 'evm_') && !str_starts_with($src, 'multichain_')) continue;
                $svc = strtolower((string) ($row['service'] ?? ''));
                $isZeroRec = in_array($src, ['pass', 'rapidapi'], true);
                $hasExplicitPrice = isset($row['price_usdc']) && is_numeric($row['price_usdc']);
                if ($hasExplicitPrice) {
                    $resolvedPrice = (float) $row['price_usdc'];
                } elseif ($isZeroRec) {
                    $resolvedPrice = 0.0;
                } else {
                    $resolvedPrice = (float) ($priceMap[$svc] ?? 0.0050);
                }
                $historicalPaid[] = [
                    'timestamp' => (string) ($row['ts'] ?? ''),
                    'service' => $svc,
                    'status' => 200,
                    'type' => 'paid',
                    'is_paid' => true,
                    'price_usdc' => $resolvedPrice,
                    'tx_hash' => (string) ($row['request_id'] ?? ''),
                    'payment_source' => $src,
                    'failure_category' => '',
                    'settlement_tx' => '',
                    'ip_masked' => (string) ($row['ip_hmac'] ?? ''),
                    'country_code' => (string) ($row['country_code'] ?? ''),
                ];
            }
        }
        $events = $historicalPaid;
    }

    $filename = ($csvScope === 'paid' ? 'grid402_pagas_historico_' : 'grid402_telemetria_') . grid402_metrics_today() . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-LiteSpeed-Cache-Control: no-cache');

    // UTF-8 BOM para abertura correta no Microsoft Excel
    echo "\xEF\xBB\xBF";

    $output = fopen('php://output', 'w');
    if ($output) {
        fputcsv($output, [
            'Horario UTC',
            'Servico',
            'Status HTTP',
            'Tipo',
            'Valor USDC',
            'Cotacao PTAX BRL',
            'Valor BRL Estimado',
            'Hash BaseScan',
            'Origem do Pagamento',
            'Falha',
            'Hash Liquidacao',
            'IP Mascarado',
            'Pais'
        ], ';');

        foreach ($events as $ev) {
            $priceUsdc = (float)($ev['price_usdc'] ?? 0.0);
            $priceBrl = round($priceUsdc * $usdRate, 4);
            $evType = $ev['type'] ?? ($ev['is_paid'] ? 'paid' : 'free');

            fputcsv($output, [
                $ev['timestamp'] ?? '',
                $ev['service'] ?? '',
                $ev['status'] ?? 200,
                $evType,
                number_format($priceUsdc, 4, '.', ''),
                number_format($usdRate, 4, '.', ''),
                number_format($priceBrl, 2, ',', '.'),
                $ev['tx_hash'] ?? '',
                $ev['payment_source'] ?? '',
                $ev['failure_category'] ?? '',
                $ev['settlement_tx'] ?? '',
                $ev['ip_masked'] ?? '',
                $ev['country_code'] ?? ''
            ], ';');
        }

        fclose($output);
    }
    exit;
}

// 4.2. Endpoint Growth Engine (/admin?api=growth)
if ($apiParam === 'growth') {
    if (!$isLoggedIn) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Unauthorized', 'message' => 'Sessão administrativa expirada ou inválida.'], JSON_PRETTY_PRINT);
        exit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-LiteSpeed-Cache-Control: no-cache');
    echo json_encode(grid402_growth_admin_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// 4.2. Endpoint de Disparo sob Demanda do Relatório de Tendências (/admin?api=generate_trend_report)
if ($apiParam === 'generate_trend_report') {
    if (!$isLoggedIn) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Unauthorized', 'message' => 'Sessão administrativa expirada ou inválida.'], JSON_PRETTY_PRINT);
        exit;
    }
    require_once __DIR__ . '/services/trend_analyzer.php';
    $snapshot = function_exists('grid402_sync_missing_trend_days')
        ? grid402_sync_missing_trend_days(7)
        : grid402_generate_trend_snapshot(null, true);
    $trendsHistory = function_exists('grid402_read_trends_history')
        ? grid402_read_trends_history()
        : null;
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    echo json_encode([
        'status' => 'success',
        'snapshot' => $snapshot,
        'trends' => $trendsHistory,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// 4.3. Endpoint de Polling JSON (/admin?api=stats)
if ($apiParam === 'stats') {
    if (!$isLoggedIn) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Unauthorized', 'message' => 'Sessão administrativa expirada ou inválida.'], JSON_PRETTY_PRINT);
        exit;
    }
    // Libera o lock exclusivo do arquivo de sessão antes de ler métricas/upstreams
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $forceRefresh = (($_GET['refresh'] ?? '') === '1');
    $rawMetricsSnapshot = grid402_admin_read_raw_metrics();
    $metricsSnapshot = $rawMetricsSnapshot === null ? null : grid402_normalize_metrics($rawMetricsSnapshot);
    $metrics = $metricsSnapshot ?? grid402_default_metrics();
    $forex = grid402_service_forex(false);
    $usdRate = (float)($forex['rates']['USD']['bid'] ?? 5.50);
    $wallet = grid402_get_oracle_wallet_balances($forceRefresh);
    $oracleConfigured = defined('GRID402_ORACLE_PRIVATE_KEY') && !empty(GRID402_ORACLE_PRIVATE_KEY);
    $cutoff = time();
    $analytics = grid402_compute_admin_analytics($metrics, $usdRate, $cutoff);
    $runtimeStatus = grid402_admin_runtime_status();
    $growthMetrics = function_exists('grid402_growth_metrics') ? grid402_growth_metrics() : [];
    $cockpitMetrics = grid402_admin_cockpit_metrics_v1($rawMetricsSnapshot, $metricsSnapshot, $growthMetrics, $usdRate, $cutoff, $analytics['passes_stats']);
    $operationalHealth = grid402_admin_operational_health($metrics, $analytics, $runtimeStatus, $wallet);
    $alertsBundle = grid402_admin_evaluate_alerts($metrics, $analytics, $operationalHealth, $wallet);
    $x402scanStats = function_exists('grid402_get_x402scan_stats')
        ? grid402_get_x402scan_stats($forceRefresh)
        : null;
    try {
        grid402_dispatch_high_severity_alerts($alertsBundle['alerts'], 3600);
    } catch (Throwable $e) {
        // Falha de rede no Telegram nunca interrompe o polling do painel
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-LiteSpeed-Cache-Control: no-cache');

    $revenueUsdc = (float)($metrics['total_revenue_usdc'] ?? 0.0);
    $today = grid402_metrics_today();
    $todayUsdc = (float)($metrics['daily'][$today]['usdc'] ?? 0.0);
    $totalPageViews = (int)($metrics['total_page_views'] ?? 0);
    $todayPageViews = (int)($metrics['daily'][$today]['page_views'] ?? 0);
    $pageViewsByRoute = function_exists('grid402_get_page_views_by_route_summary')
        ? grid402_get_page_views_by_route_summary($metrics, $today)
        : [];

    $paymentSources = [];
    $rawSources = is_array($metrics['payment_sources'] ?? null) ? $metrics['payment_sources'] : [];
    foreach ($paymentSourceKeys as $key) {
        $paymentSources[$key] = (int)($rawSources[$key] ?? 0);
    }
    foreach ($rawSources as $extraKey => $extraVal) {
        $extraKeyStr = (string) $extraKey;
        if (!array_key_exists($extraKeyStr, $paymentSources) && (int) $extraVal > 0) {
            $paymentSources[$extraKeyStr] = (int) $extraVal;
            if (!isset($paymentSourceLabels[$extraKeyStr])) {
                $paymentSourceLabels[$extraKeyStr] = $extraKeyStr;
            }
        }
    }

    $failureCategories = [];
    $rawFailures = is_array($metrics['failure_categories'] ?? null) ? $metrics['failure_categories'] : [];
    foreach ($failureCategoryKeys as $key) {
        $failureCategories[$key] = (int)($rawFailures[$key] ?? 0);
    }

    echo json_encode([
        'status' => 'success',
        'server_time' => gmdate('Y-m-d\TH:i:s\Z'),
        'total_requests' => (int)($metrics['total_requests'] ?? 0),
        'real_api_requests' => (int)($analytics['real_api_requests'] ?? 0),
        'total_crawler_requests' => (int)($metrics['total_crawler_requests'] ?? 0),
        'total_page_views' => $totalPageViews,
        'today_page_views' => $todayPageViews,
        'page_views_by_route' => $pageViewsByRoute,
        'total_bot_views' => (int)($metrics['total_bot_views'] ?? 0),
        'total_paid_requests' => (int)($metrics['total_paid_requests'] ?? 0),
        'total_sandbox_requests' => (int)($metrics['total_sandbox_requests'] ?? 0),
        'total_revenue_usdc' => $revenueUsdc,
        'total_revenue_brl' => round($revenueUsdc * $usdRate, 2),
        'today_revenue_usdc' => $todayUsdc,
        'today_revenue_brl' => round($todayUsdc * $usdRate, 2),
        'arpu_usdc' => $analytics['arpu_usdc'],
        'arpu_brl' => $analytics['arpu_brl'],
        'technical_success_rate' => $analytics['technical_success_rate'],
        'http_200_count' => $analytics['http_200_count'] ?? 0,
        'http_200_rate' => $analytics['http_200_rate'] ?? 100.0,
        'error_5xx_count' => $analytics['error_5xx_count'] ?? 0,
        'latency_p50_ms' => $analytics['latency_p50_ms'] ?? 0.0,
        'latency_p95_ms' => $analytics['latency_p95_ms'] ?? 0.0,
        'latency_samples_count' => $analytics['latency_samples_count'] ?? 0,
        'sandbox_rate' => $analytics['sandbox_rate'],
        'usd_rate' => $usdRate,
        'wallet_balances' => $wallet,
        'passes_stats' => $analytics['passes_stats'] ?? [],
        'facilitator_status' => $runtimeStatus['facilitator'],
        'collector_status' => $runtimeStatus['collector'],
        'sanctions_index_status' => $runtimeStatus['sanctions_index'] ?? null,
        'telegram_status' => $runtimeStatus['telegram'],
        'rapidapi_status' => $runtimeStatus['rapidapi'],
        'mercadopago_status' => $runtimeStatus['mercadopago'],
        'oracle_configured' => $oracleConfigured,
        'status_counts' => $metrics['status_counts'] ?? [],
        'service_counts' => $metrics['service_counts'] ?? [],
        'service_paid_counts' => $metrics['service_paid_counts'] ?? [],
        'service_revenue_usdc' => $metrics['service_revenue_usdc'] ?? [],
        'payment_sources' => $paymentSources,
        'failure_categories' => $failureCategories,
        'payment_source_labels' => $paymentSourceLabels,
        'failure_category_labels' => $failureCategoryLabels,
        'daily_history_14d' => $analytics['daily_history_14d'] ?? [],
        'top_consumers' => $analytics['top_consumers'] ?? [],
        'service_revenue' => $analytics['service_revenue'] ?? [],
        'country_revenue' => $analytics['country_revenue'] ?? [],
        'recent_pulse' => grid402_admin_recent_pulse($metrics),
        'recent_events' => array_map(static fn(array $event): array =>
            ['display_type' => grid402_admin_event_activity_type($event)] + $event,
            $metrics['recent_events'] ?? []),
        'recent_payment_failures' => ($pfListStats = (function_exists('grid402_read_recent_payment_failures') ? grid402_read_recent_payment_failures(50) : [])),
        'payment_failures_summary' => function_exists('grid402_summarize_payment_failures')
            ? grid402_summarize_payment_failures($pfListStats)
            : ['total' => count($pfListStats), 'payer_failure' => count($pfListStats), 'compliance_probe' => 0],
        'today_vs_yesterday' => grid402_admin_today_vs_yesterday($metrics, $growthMetrics, $usdRate, $cutoff, legacy: true),
        'operational_health' => $operationalHealth,
        'alerts' => $alertsBundle['alerts'],
        'alerts_summary' => $alertsBundle['summary'],
        'paid_requests_per_service' => $growthMetrics['paid_requests_per_service'] ?? [],
        'growth_metrics' => $growthMetrics,
        'x402scan' => $x402scanStats,
        'mcp_funnel' => function_exists('grid402_get_mcp_funnel_summary') ? grid402_get_mcp_funnel_summary() : null,
        'trends' => (function_exists('grid402_read_trends_history') ? grid402_read_trends_history() : null),
        'backup' => (function_exists('grid402_get_backup_health') ? grid402_get_backup_health(null, null, true) : null),
        'subscriptions' => (function_exists('grid402_mp_sub_admin_stats') ? grid402_mp_sub_admin_stats() : null),
        'billing_funnel' => grid402_admin_collect_billing_overview($metrics, null, $cutoff, legacy: true),
        'cockpit_metrics_v1' => $cockpitMetrics,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Se não estiver logado, exibe tela de login ou setup
if (!$isLoggedIn) {
    ?>
    <!DOCTYPE html>
    <html lang="pt-BR">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
        <title>Grid402 // Acesso Administrativo</title>
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head(['private' => true]); ?>
        <!-- Tipografia system font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
        <style>
            :root {
                --bg: #060B19;
                --surface: #0B132B;
                --border: #1E2C4F;
                --text-main: #F8FAFC;
                --text-muted: #94A3B8;
                --primary: #0052FF;
                --accent: #00F0FF;
                --danger: #EF4444;
                --font-heading: 'Space Grotesk', system-ui, sans-serif;
                --font-sans: 'Inter', system-ui, sans-serif;
                --font-mono: 'JetBrains Mono', monospace;
            }
            * { box-sizing: border-box; margin: 0; padding: 0; }
            body {
                background-color: var(--bg);
                color: var(--text-main);
                font-family: var(--font-sans);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 1.5rem;
            }
            .card {
                background: var(--surface);
                border: 1px solid var(--border);
                border-radius: 12px;
                width: 100%;
                max-width: 420px;
                padding: 2.5rem;
                box-shadow: 0 20px 40px rgba(0,0,0,0.4);
            }
            .brand {
                display: flex;
                align-items: center;
                gap: 0.85rem;
                margin-bottom: 2rem;
            }
            .brand-badge {
                background: linear-gradient(135deg, #00F0FF, #0052FF);
                color: #FFFFFF;
                font-family: var(--font-mono);
                font-weight: 800;
                font-size: 0.8rem;
                padding: 0.35rem 0.65rem;
                border-radius: 6px;
            }
            .brand-name { font-family: var(--font-heading); font-size: 1.35rem; font-weight: 700; letter-spacing: -0.5px; }
            h1 { font-family: var(--font-heading); font-size: 1.25rem; font-weight: 700; margin-bottom: 0.5rem; letter-spacing: -0.5px; }
            p.sub { font-size: 0.85rem; color: var(--text-muted); margin-bottom: 1.75rem; }
            .form-group { margin-bottom: 1.25rem; }
            label { display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 0.4rem; }
            input[type="text"], input[type="password"] {
                width: 100%;
                background: #060B19;
                border: 1px solid var(--border);
                border-radius: 6px;
                padding: 0.75rem 1rem;
                color: var(--text-main);
                font-size: 0.95rem;
                font-family: var(--font-sans);
            }
            input:focus { outline: none; border-color: var(--accent); }
            .btn {
                width: 100%;
                background: var(--primary);
                color: #FFFFFF;
                font-family: var(--font-heading);
                font-weight: 700;
                font-size: 0.95rem;
                padding: 0.75rem;
                border: none;
                border-radius: 6px;
                cursor: pointer;
                transition: opacity 0.2s;
                margin-top: 0.5rem;
            }
            .btn:hover { opacity: 0.9; }
            .alert-error {
                background: rgba(239, 68, 68, 0.15);
                border: 1px solid var(--danger);
                color: #FCA5A5;
                padding: 0.75rem 1rem;
                border-radius: 6px;
                font-size: 0.85rem;
                margin-bottom: 1.5rem;
            }
            .alert-info {
                background: rgba(0, 240, 255, 0.12);
                border: 1px solid var(--accent);
                color: #BAE6FD;
                padding: 0.75rem 1rem;
                border-radius: 6px;
                font-size: 0.85rem;
                margin-bottom: 1.5rem;
            }
            .back-link {
                display: block;
                text-align: center;
                margin-top: 1.75rem;
                font-size: 0.85rem;
                color: var(--text-muted);
                text-decoration: none;
            }
            .back-link:hover { color: var(--accent); }
        </style>
    </head>
    <body>
        <div class="card">
            <div class="brand">
                <img src="/assets/logo-icon-transparent.png" alt="Grid402" width="36" height="36">
                <div>
                    <div class="brand-name">Grid<span style="color: var(--accent);">402</span></div>
                    <div style="font-size: 0.78rem; color: var(--text-muted);">Acesso Administrativo</div>
                </div>
            </div>

            <?php
            $pendingRecovery = is_array($_SESSION['admin_recovery_pending'] ?? null) ? $_SESSION['admin_recovery_pending'] : null;
            $pending2fa = is_array($_SESSION['admin_2fa_pending'] ?? null) ? $_SESSION['admin_2fa_pending'] : null;
            $isForgotPasswordPrompt = (!$pendingRecovery && !$pending2fa && $hasSetup && $action === 'forgot_password');
            ?>
            <?php if ($pendingRecovery): ?>
                <h1>Recuperar Acesso</h1>
                <p class="sub">Enviamos um código de segurança de 6 dígitos para o seu Telegram (@GRIG402BOT). Digite o código e cadastre sua nova senha.</p>
            <?php elseif ($isForgotPasswordPrompt): ?>
                <h1>Recuperação via Telegram</h1>
                <p class="sub">Um código de autenticação único de 6 dígitos será despachado imediatamente para o bot oficial (@GRIG402BOT).</p>
            <?php elseif ($pending2fa): ?>
                <h1>Verificação 2FA (Telegram)</h1>
                <p class="sub">Enviamos um código de 6 dígitos para o seu Telegram oficial (válido por 5 minutos).</p>
            <?php elseif (!$hasSetup): ?>
                <h1>Configurar Acesso</h1>
                <p class="sub">Primeiro acesso detectado. Crie as credenciais mestras do operador.</p>
                <div class="alert-info">🔒 Estas credenciais serão salvas com criptografia forte e protegerão os dados financeiros e métricas de uso.</div>
            <?php else: ?>
                <h1>Autenticação Restrita</h1>
                <p class="sub">Informe suas credenciais para visualizar métricas e faturamento.</p>
            <?php endif; ?>

            <?php if ($errorMsg): ?>
                <div class="alert-error"><?php echo htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if ($successMsg): ?>
                <div class="alert-info"><?php echo htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if ($pendingRecovery): ?>
                <form id="admin-recovery-form" method="POST" action="/admin?action=confirm_recovery">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label for="recovery_otp">Código de Recuperação (Telegram)</label>
                        <input type="text" id="recovery_otp" name="recovery_otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required autocomplete="one-time-code" autofocus style="font-family: var(--font-mono); font-size: 1.35rem; letter-spacing: 0.35rem; text-align: center;">
                    </div>
                    <div class="form-group">
                        <label for="new_password">Nova Senha</label>
                        <input type="password" id="new_password" name="new_password" required autocomplete="new-password" minlength="8" placeholder="Mínimo 8 caracteres">
                    </div>
                    <div class="form-group">
                        <label for="new_password_confirm">Confirme a Nova Senha</label>
                        <input type="password" id="new_password_confirm" name="new_password_confirm" required autocomplete="new-password" minlength="8" placeholder="Repita a nova senha">
                    </div>
                    <button type="submit" class="btn">Redefinir Senha e Entrar</button>
                </form>
                <form method="POST" action="/admin?action=resend_recovery" style="margin-top: 0.75rem;">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" class="btn" style="background: transparent; border: 1px solid var(--border); color: var(--text-muted); font-size: 0.85rem; padding: 0.55rem;">Reenviar código no Telegram</button>
                </form>
                <a href="/admin?action=cancel_recovery" class="back-link" style="margin-top: 1rem;">← Cancelar e voltar ao login</a>
            <?php elseif ($isForgotPasswordPrompt): ?>
                <form method="POST" action="/admin?action=forgot_password">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" class="btn">Despachar Código para o Telegram</button>
                </form>
                <a href="/admin" class="back-link" style="margin-top: 1rem;">← Voltar para o login</a>
            <?php elseif ($pending2fa): ?>
                <form id="admin-2fa-form" method="POST" action="/admin?action=verify_2fa">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label for="otp_code">Código OTP de 6 dígitos</label>
                        <input type="text" id="otp_code" name="otp_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required autocomplete="one-time-code" autofocus style="font-family: var(--font-mono); font-size: 1.35rem; letter-spacing: 0.35rem; text-align: center;">
                    </div>
                    <button type="submit" class="btn">Verificar e Entrar</button>
                </form>
                <form method="POST" action="/admin?action=resend_2fa" style="margin-top: 0.75rem;">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" class="btn" style="background: transparent; border: 1px solid var(--border); color: var(--text-muted); font-size: 0.85rem; padding: 0.55rem;">Reenviar código no Telegram</button>
                </form>
                <a href="/admin?action=cancel_2fa" class="back-link" style="margin-top: 1rem;">← Cancelar e voltar ao login</a>
            <?php else: ?>
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/admin', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label for="username">Usuário Administrador</label>
                        <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($user ?? '', ENT_QUOTES, 'UTF-8'); ?>" required autocomplete="username" autofocus>
                    </div>
                    <div class="form-group">
                        <label for="password">Senha</label>
                        <input type="password" id="password" name="password" required autocomplete="<?php echo $hasSetup ? 'current-password' : 'new-password'; ?>" minlength="8">
                    </div>
                    <?php if (!$hasSetup): ?>
                        <div class="form-group">
                            <label for="password_confirm">Confirme a Senha</label>
                            <input type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password" minlength="8">
                        </div>
                    <?php endif; ?>
                    <button type="submit" class="btn"><?php echo $hasSetup ? 'Entrar no Painel' : 'Salvar e Acessar'; ?></button>
                </form>
                <?php if ($hasSetup): ?>
                    <form method="POST" action="/admin?action=forgot_password" style="margin-top: 1.25rem; text-align: center;">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" style="background: none; border: none; color: var(--accent); font-size: 0.85rem; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 0.35rem; padding: 0.25rem 0.5rem; text-decoration: none;">
                            <span>🔑</span> Esqueci minha senha (recuperar via Telegram)
                        </button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <a href="/" class="back-link">← Voltar para o portal público</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// 5. Visualização do Dashboard Autenticado
$currentAuthRaw = @file_get_contents($authFile);
$currentAuthData = $currentAuthRaw ? (@json_decode($currentAuthRaw, true) ?: []) : [];
$currentAdminUser = (string)($_SESSION['admin_user'] ?? ($currentAuthData['username'] ?? 'admin'));
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
if (!headers_sent()) {
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-LiteSpeed-Cache-Control: no-cache');
}
$twoFactorEnabled = array_key_exists('two_factor_telegram', $currentAuthData) ? (bool)$currentAuthData['two_factor_telegram'] : true;
$twoFactorActive = grid402_is_telegram_2fa_required($currentAuthData);

$rawMetricsSnapshot = grid402_admin_read_raw_metrics();
$metricsSnapshot = $rawMetricsSnapshot === null ? null : grid402_normalize_metrics($rawMetricsSnapshot);
$metrics = $metricsSnapshot ?? grid402_default_metrics();
foreach (is_array($metrics['payment_sources'] ?? null) ? $metrics['payment_sources'] : [] as $extraSrcKey => $extraSrcVal) {
    $extraSrcKeyStr = (string) $extraSrcKey;
    if (!isset($paymentSourceLabels[$extraSrcKeyStr]) && (int) $extraSrcVal > 0) {
        $paymentSourceLabels[$extraSrcKeyStr] = $extraSrcKeyStr;
    }
}
$forex = grid402_service_forex();
$usdRate = (float)($forex['rates']['USD']['bid'] ?? 5.50);
$wallet = grid402_get_oracle_wallet_balances();
$oracleConfigured = defined('GRID402_ORACLE_PRIVATE_KEY') && !empty(GRID402_ORACLE_PRIVATE_KEY);
$cutoff = time();
$analytics = grid402_compute_admin_analytics($metrics, $usdRate, $cutoff);
$runtimeStatus = grid402_admin_runtime_status();
$facStatus = $runtimeStatus['facilitator'];
$colStatus = $runtimeStatus['collector'];
$tgStatus = $runtimeStatus['telegram'];
$rapidStatus = $runtimeStatus['rapidapi'];


$today = grid402_metrics_today();

$technicalSuccessRate = $analytics['technical_success_rate'];
$latencyP95Ms = (float) ($analytics['latency_p95_ms'] ?? 0.0);
$passesStats = $analytics['passes_stats'] ?? ['active_passes' => 0, 'remaining_credits' => 0];
$dailyHistory14d = $analytics['daily_history_14d'] ?? [];
$topConsumers = $analytics['top_consumers'] ?? [];
$serviceRevenue = $analytics['service_revenue'] ?? [];
$countryRevenue = $analytics['country_revenue'] ?? [];
$recentPulse = grid402_admin_recent_pulse($metrics);
$recentPaymentFailures = function_exists('grid402_read_recent_payment_failures') ? grid402_read_recent_payment_failures(50) : [];
$paymentFailuresSummary = function_exists('grid402_summarize_payment_failures')
    ? grid402_summarize_payment_failures($recentPaymentFailures)
    : ['total' => count($recentPaymentFailures), 'payer_failure' => count($recentPaymentFailures), 'compliance_probe' => 0];

$totalPageViews = (int)($metrics['total_page_views'] ?? 0);
$todayPageViews = (int)($metrics['daily'][$today]['page_views'] ?? 0);
$pageViewsByRoute = function_exists('grid402_get_page_views_by_route_summary')
    ? grid402_get_page_views_by_route_summary($metrics, $today)
    : [];

$totalReqs = (int)($metrics['total_requests'] ?? 0);
$growthMetrics = function_exists('grid402_growth_metrics') ? grid402_growth_metrics() : [];
$cockpitMetrics = grid402_admin_cockpit_metrics_v1($rawMetricsSnapshot, $metricsSnapshot, $growthMetrics, $usdRate, $cutoff, $passesStats);
$todayVsYesterday = $cockpitMetrics['today_vs_yesterday'];
$operationalHealth = grid402_admin_operational_health($metrics, $analytics, $runtimeStatus, $wallet);
$alertsBundle = grid402_admin_evaluate_alerts($metrics, $analytics, $operationalHealth, $wallet);
$x402scanStats = function_exists('grid402_get_x402scan_stats')
    ? grid402_get_x402scan_stats(false)
    : null;
$mcpFunnel = function_exists('grid402_get_mcp_funnel_summary')
    ? grid402_get_mcp_funnel_summary()
    : [
        'available' => false,
        'updated_at' => null,
        'auto_trial_daily_limit' => 0,
        'today' => ['initialize' => 0, 'tools_list' => 0, 'free_calls' => 0, 'paid_calls_ok' => 0, 'challenges_402' => 0, 'sandbox_calls' => 0, 'payment_failures' => 0, 'conversion_rate_pct' => 0.0, 'discovery_to_call_pct' => 0.0],
        'last_7d' => ['initialize' => 0, 'tools_list' => 0, 'free_calls' => 0, 'paid_calls_ok' => 0, 'challenges_402' => 0, 'sandbox_calls' => 0, 'payment_failures' => 0, 'conversion_rate_pct' => 0.0, 'discovery_to_call_pct' => 0.0],
        'total' => ['initialize' => 0, 'tools_list' => 0, 'free_calls' => 0, 'paid_calls_ok' => 0, 'challenges_402' => 0, 'sandbox_calls' => 0, 'payment_failures' => 0, 'conversion_rate_pct' => 0.0, 'discovery_to_call_pct' => 0.0],
        'top_tools' => [],
        'failure_categories' => ['total' => [], 'last_7d' => []],
        'failure_category_labels' => [],
    ];
$backupHealth = function_exists('grid402_get_backup_health')
    ? grid402_get_backup_health(null, null, false)
    : null;
$subscriptionStats = function_exists('grid402_mp_sub_admin_stats')
    ? grid402_mp_sub_admin_stats()
    : null;
$billingFunnelHtml = $cockpitMetrics['billing_funnel_html'];
require_once __DIR__ . '/services/admin_pix_issuance.php';
$billingFunnelHtml .= grid402_admin_render_pix_issuance(grid402_admin_pix_issuance_rows(
    grid402_mp_orders_file(),
    defined('GRID402_FILE_PASSES') ? GRID402_FILE_PASSES : GRID402_PRIVATE_DIR . '/session_passes.json'
));
$revenueLabels = $cockpitMetrics['revenue_labels'];

ob_start();
require __DIR__ . '/includes/admin_cockpit_view.php';
$cockpitHtml = (string) ob_get_clean();
$injectAnchor = '<!-- Indicador Compacto x402scan (30d) -->';
if ($billingFunnelHtml !== '' && str_contains($cockpitHtml, $injectAnchor)) {
    $cockpitHtml = str_replace($injectAnchor, $billingFunnelHtml . "\n\n            " . $injectAnchor, $cockpitHtml);
} elseif ($billingFunnelHtml !== '' && str_contains($cockpitHtml, '</section>')) {
    $pos = strpos($cockpitHtml, '</section>');
    if ($pos !== false) {
        $cockpitHtml = substr_replace($cockpitHtml, $billingFunnelHtml . "\n</section>", $pos, strlen('</section>'));
    }
}
$cockpitHtml = (string) preg_replace('/^[ \t]+/m', '', $cockpitHtml);
if (!headers_sent() && !ini_get('zlib.output_compression')) {
    header('Content-Length: ' . strlen($cockpitHtml));
}
echo $cockpitHtml;
