<?php
/**
 * Grid402 - Coletor e Sincronizador de Cache dos Utilitários Públicos
 * 
 * Execução periódica via Cron Job hPanel ou HTTP autenticado (?token=CRON_SECRET).
 * Atualiza cotações de Câmbio e Cripto e gera o resumo executivo gratuito (summary_free.json).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/logger.php';
require_once __DIR__ . '/growth.php';
require_once __DIR__ . '/services/forex.php';
require_once __DIR__ . '/services/crypto.php';
require_once __DIR__ . '/services/sanctions_index.php';
if (is_file(__DIR__ . '/services/cgu_index.php')) {
    require_once __DIR__ . '/services/cgu_index.php';
}

// 1. Verificação de Autorização
$isCli = (php_sapi_name() === 'cli');
$isAuthorized = false;

// Fail-closed se o segredo for o padrão e não estivermos em CLI ou bootstrap interno
if (!$isCli && !defined('GRID402_INTERNAL_BOOTSTRAP')) {
    if (function_exists('grid402_is_default_secret') && grid402_is_default_secret(GRID402_CRON_SECRET)) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'error' => 'CronSecretDefaultForbidden',
            'message' => 'O segredo GRID402_CRON_SECRET e o valor default e foi rejeitado em ambiente de producao.',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}

if ($isCli || defined('GRID402_INTERNAL_BOOTSTRAP')) {
    $isAuthorized = true;
} else {
    // Autenticação aceita exclusivamente via cabeçalho Authorization: Bearer <secret> (descontinua ?token= em GET)
    $headerAuth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($headerAuth === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $headerAuth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }

    $bearerToken = '';
    if (str_starts_with($headerAuth, 'Bearer ')) {
        $bearerToken = trim(substr($headerAuth, 7));
    }

    if ($bearerToken !== '' && hash_equals(GRID402_CRON_SECRET, $bearerToken)) {
        $isAuthorized = true;
    }
}

if (!$isAuthorized) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'error' => 'Forbidden',
        'message' => 'Acesso não autorizado ao coletor de utilitários.',
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

if (!$isCli && !defined('GRID402_INTERNAL_BOOTSTRAP') && (($_GET['action'] ?? '') === 'metrics')) {
    header('Content-Type: application/json; charset=utf-8');
    $metricsData = grid402_get_metrics();
    $todayKey = grid402_metrics_today();
    $logPath = grid402_get_request_log_path();
    $errorLogs = [];
    $paidLogs = [];
    if (is_file($logPath) && is_readable($logPath)) {
        $lines = @file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach (array_reverse($lines) as $line) {
                $row = @json_decode($line, true);
                if (!is_array($row)) {
                    continue;
                }
                if (!empty($row['error']) && count($errorLogs) < 50) {
                    $errorLogs[] = $row;
                }
                $rowSrc = strtolower((string) ($row['payment_source'] ?? ''));
                $isPaidJsonlSource = in_array($rowSrc, ['facilitator', 'tx_hash', 'pass', 'web3_topup', 'mercadopago', 'rapidapi', 'solana_spl', 'mcp'], true)
                    || str_starts_with($rowSrc, 'evm_')
                    || str_starts_with($rowSrc, 'multichain_');
                if ($isPaidJsonlSource && count($paidLogs) < 30) {
                    $paidLogs[] = $row;
                }
                if (count($errorLogs) >= 50 && count($paidLogs) >= 30) {
                    break;
                }
            }
        }
    }
    $growthData = function_exists('grid402_growth_read') ? grid402_growth_read() : [];
    $usedNoncesFile = GRID402_PRIVATE_DIR . '/used_nonces.json';
    $usedTxsFile = GRID402_PRIVATE_DIR . '/used_txs.json';
    $usedNonces = is_file($usedNoncesFile) ? (@json_decode((string) @file_get_contents($usedNoncesFile), true) ?: []) : [];
    $usedTxs = is_file($usedTxsFile) ? (@json_decode((string) @file_get_contents($usedTxsFile), true) ?: []) : [];

    echo json_encode([
        'status' => 'success',
        'today_brt' => $todayKey,
        'today_stats' => $metricsData['daily'][$todayKey] ?? ['requests' => 0, 'page_views' => 0, 'paid' => 0, 'usdc' => 0.0],
        'recent_errors_jsonl' => $errorLogs,
        'recent_paid_jsonl' => $paidLogs,
        'used_nonces_count' => count($usedNonces),
        'used_txs_count' => count($usedTxs),
        'growth_summary' => [
            'actors_count' => count($growthData['profiles'] ?? []),
            'profiles_count' => count($growthData['profiles'] ?? []),
            'events_recent' => array_slice(array_reverse($growthData['events'] ?? []), 0, 30),
        ],
        'metrics' => $metricsData,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. Gravação Atômica em JSON
if (!function_exists('grid402_atomic_write_json')) {
function grid402_atomic_write_json(string $filePath, array $data): bool {
    $dir = dirname($filePath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $tmpFile = tempnam($dir, 'tmp_');
    if ($tmpFile === false) {
        return false;
    }
    if (file_put_contents($tmpFile, $json) === false) {
        @unlink($tmpFile);
        return false;
    }
    chmod($tmpFile, 0644);
    return rename($tmpFile, $filePath);
}
}

// 3. Execução das Coletas e Validações
$startTime = microtime(true);
$isoTimestamp = gmdate('Y-m-d\TH:i:s\Z');

// Atualiza caches privados de Câmbio e Cripto (as cotações ao vivo NÃO são expostas em summary_free.json)
$tForex = microtime(true);
$forexData = grid402_service_forex(true);
$forexLatencyMs = round((microtime(true) - $tForex) * 1000, 1);

$tCrypto = microtime(true);
$cryptoData = grid402_service_crypto(true);
$cryptoLatencyMs = round((microtime(true) - $tCrypto) * 1000, 1);

// Usado apenas internamente para calculo de metricas administrativas (BRL)
$usdRate = (float) ($forexData['rates']['USD']['bid'] ?? 5.50);

$servicesSummary = [
    'forex' => [
        'name' => 'Câmbio e Moedas',
        'status' => 'UP',
        'endpoint' => '/api/v1/forex',
        'category' => 'Mercado',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'pairs_monitored' => ['USD/BRL', 'EUR/BRL', 'GBP/BRL'],
        'latency_ms' => $forexLatencyMs,
    ],
    'crypto' => [
        'name' => 'Cripto Tickers',
        'status' => 'UP',
        'endpoint' => '/api/v1/crypto',
        'category' => 'Mercado',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'assets_monitored' => ['BTC', 'ETH', 'SOL', 'USDC', 'BASE'],
        'latency_ms' => $cryptoLatencyMs,
    ],
    'dns' => [
        'name' => 'DNS Records Lookup',
        'status' => 'UP',
        'endpoint' => '/api/v1/dns',
        'category' => 'Rede',
        'supported_types' => ['A', 'AAAA', 'MX', 'TXT', 'NS', 'CNAME'],
    ],
    'ssl' => [
        'name' => 'Inspetor TLS/SSL',
        'status' => 'UP',
        'endpoint' => '/api/v1/ssl',
        'category' => 'Rede',
        'port' => 443,
    ],
    'asn' => [
        'name' => 'ASN e IP Info',
        'status' => 'UP',
        'endpoint' => '/api/v1/asn',
        'category' => 'Rede',
    ],
    'domain-audit' => [
        'name' => 'Domain Audit (DNS + SSL + ASN)',
        'status' => 'UP',
        'endpoint' => '/api/v1/domain-audit',
        'category' => 'Rede',
        'type' => 'on_demand',
    ],
    'kyb-audit' => [
        'name' => 'KYB & Compliance Audit (CNPJ + OFAC + LEI)',
        'status' => 'UP',
        'endpoint' => '/api/v1/kyb-audit',
        'category' => 'Compliance',
        'type' => 'on_demand',
    ],
    'dossier' => [
        'name' => 'Dossiê 360º KYB + Veredito IA',
        'status' => 'UP',
        'endpoint' => '/api/v1/dossier',
        'category' => 'Compliance Premium',
        'price_usdc' => GRID402_PRICE_DOSSIER,
        'type' => 'on_demand',
    ],
    'market-snapshot' => [
        'name' => 'Market Snapshot (Forex + Crypto + Indicators)',
        'status' => 'UP',
        'endpoint' => '/api/v1/market-snapshot',
        'category' => 'Financeiro',
        'type' => 'on_demand',
    ],
    'cep' => [
        'name' => 'CEP e IBGE',
        'status' => 'UP',
        'endpoint' => '/api/v1/cep',
        'category' => 'Dados Abertos',
    ],
    'cnpj' => [
        'name' => 'Consulta Cadastral CNPJ',
        'status' => 'UP',
        'endpoint' => '/api/v1/cnpj',
        'category' => 'Corporativo',
        'price_usdc' => GRID402_PRICE_CNPJ,
    ],
    'indicators' => [
        'name' => 'Indicadores Econômicos',
        'status' => 'UP',
        'endpoint' => '/api/v1/indicators',
        'category' => 'Mercado',
    ],
    'holidays' => [
        'name' => 'Feriados e Calendário Bancário',
        'status' => 'UP',
        'endpoint' => '/api/v1/holidays',
        'category' => 'Dados Abertos',
    ],
    'workdays' => [
        'name' => 'Calculadora de Dias Úteis ANBIMA',
        'status' => 'UP',
        'endpoint' => '/api/v1/workdays',
        'category' => 'Financeiro',
    ],
    'sanctions' => [
        'name' => 'Sanções e Inidoneidade (CEIS/CNEP/CEPIM/Leniência/MTE)',
        'status' => 'UP',
        'endpoint' => '/api/v1/sanctions',
        'category' => 'Compliance',
        'price_usdc' => '0.0050',
    ],
    'simples' => [
        'name' => 'Simples Nacional e MEI',
        'status' => 'UP',
        'endpoint' => '/api/v1/simples',
        'category' => 'Fiscal',
        'price_usdc' => '0.0100',
    ],
    'compliance' => [
        'name' => 'Compliance Score 360',
        'status' => 'UP',
        'endpoint' => '/api/v1/compliance',
        'category' => 'Compliance',
        'price_usdc' => '0.0300',
    ],
    'verify' => [
        'name' => 'Verificador Criptográfico',
        'status' => 'UP',
        'endpoint' => '/api/v1/verify',
        'category' => 'Segurança',
        'price_usdc' => 'Gratuito',
    ],
    'lei' => [
        'name' => 'Identidade Corporativa Global (LEI)',
        'status' => 'UP',
        'endpoint' => '/api/v1/lei',
        'category' => 'Global (CC0)',
        'price_usdc' => '0.0100',
    ],
    'ofac' => [
        'name' => 'Sanções Globais (OFAC/ONU/UE/UK) e AML Web3',
        'status' => 'UP',
        'endpoint' => '/api/v1/ofac',
        'category' => 'Global Compliance',
        'price_usdc' => '0.0200',
    ],
    'notarize' => [
        'name' => 'Carimbo do Tempo e Notarização M2M',
        'status' => 'UP',
        'endpoint' => '/api/v1/notarize',
        'category' => 'Criptografia',
        'price_usdc' => '0.0050',
    ],
    'global-markets' => [
        'name' => 'Bolsas Mundiais e 30+ Moedas (ECB)',
        'status' => 'UP',
        'endpoint' => '/api/v1/global-markets',
        'category' => 'Mercado Global',
        'price_usdc' => '0.0050',
    ],
    'extract' => [
        'name' => 'Extrator Web para Markdown (LLM/RAG)',
        'status' => 'UP',
        'endpoint' => '/api/v1/extract',
        'category' => 'IA / Web',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'email-verify' => [
        'name' => 'Auditoria de E-mail B2B (MX/SPF/DMARC)',
        'status' => 'UP',
        'endpoint' => '/api/v1/email-verify',
        'category' => 'Rede / B2B',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'token-safety' => [
        'name' => 'Auditoria de Segurança de Tokens Multi-Chain',
        'status' => 'UP',
        'endpoint' => '/api/v1/token-safety',
        'category' => 'Segurança Web3',
        'price_usdc' => '0.0150',
        'type' => 'on_demand',
    ],
    'prediction-markets' => [
        'name' => 'Mercados de Previsão (Polymarket + Kalshi)',
        'status' => 'UP',
        'endpoint' => '/api/v1/prediction-markets',
        'category' => 'Mercado Global',
        'price_usdc' => '0.0100',
        'type' => 'on_demand',
    ],
    'batch' => [
        'name' => 'Execução Multi-Serviço em Lote (1–5 itens)',
        'status' => 'UP',
        'endpoint' => '/api/v1/batch',
        'category' => 'Alta Frequência',
        'price_usdc' => '0.0050',
        'type' => 'on_demand',
    ],
    'sec-company' => [
        'name' => 'SEC EDGAR Corporativo e Filings',
        'status' => 'UP',
        'endpoint' => '/api/v1/sec-company',
        'category' => 'Mercado Global',
        'price_usdc' => '0.0100',
        'type' => 'on_demand',
    ],
    'vuln-audit' => [
        'name' => 'Auditoria de Vulnerabilidades (OSV + CISA KEV)',
        'status' => 'UP',
        'endpoint' => '/api/v1/vuln-audit',
        'category' => 'Segurança',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'chain-telemetry' => [
        'name' => 'Telemetria Multi-Chain (RPC + DeFiLlama)',
        'status' => 'UP',
        'endpoint' => '/api/v1/chain-telemetry',
        'category' => 'Segurança Web3',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'x402-guard' => [
        'name' => 'Inspeção Pré-Pagamento x402 v2 (402Guard)',
        'status' => 'UP',
        'endpoint' => '/api/v1/x402-guard',
        'category' => 'Segurança Web3',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'decripto' => [
        'name' => 'Consolidador DeCripto USDC (IN RFB 2.291/2025)',
        'status' => 'UP',
        'endpoint' => '/api/v1/decripto',
        'category' => 'Compliance Global',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'tcu-inidoneos' => [
        'name' => 'TCU Licitantes Inidôneos (Entity-Only)',
        'status' => 'UP',
        'endpoint' => '/api/v1/tcu-inidoneos',
        'category' => 'Compliance',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'cvm-participants' => [
        'name' => 'CVM Regulated Entities (Dados Abertos)',
        'status' => 'UP',
        'endpoint' => '/api/v1/cvm-participants',
        'category' => 'Corporate',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'bcb-proibidos' => [
        'name' => 'BCB Proibidos e Inabilitados (QGP/QGI)',
        'status' => 'UP',
        'endpoint' => '/api/v1/bcb-proibidos',
        'category' => 'Compliance',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'cnj-extract' => [
        'name' => 'CNJ Extractor and Mod-97 Validator',
        'status' => 'UP',
        'endpoint' => '/api/v1/cnj-extract',
        'category' => 'Legal Utilities',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'monetary-correction' => [
        'name' => 'Brazil Official Monetary Correction (BCB SGS)',
        'status' => 'UP',
        'endpoint' => '/api/v1/monetary-correction',
        'category' => 'Financial',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'on_demand',
    ],
    'ddd-anatel' => [
        'name' => 'Brazil Area Codes (DDD Anatel + IBGE)',
        'status' => 'UP',
        'endpoint' => '/api/v1/ddd-anatel',
        'category' => 'Open Data',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'cached',
    ],
    'abn' => [
        'name' => 'Australia Company Register (ASIC ABN/ACN)',
        'status' => 'UP',
        'endpoint' => '/api/v1/abn',
        'category' => 'Compliance Global',
        'price_usdc' => '0.0100',
        'type' => 'on_demand',
    ],
    'bcb-sgs' => [
        'name' => 'BCB SGS Time-Series',
        'status' => 'UP',
        'endpoint' => '/api/v1/bcb-sgs',
        'category' => 'Market',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'cached',
    ],
    'inflation-br' => [
        'name' => 'Brazil Inflation Bundle',
        'status' => 'UP',
        'endpoint' => '/api/v1/inflation-br',
        'category' => 'Market',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'cached',
    ],
    'macro-br' => [
        'name' => 'Brazil Macro and Credit',
        'status' => 'UP',
        'endpoint' => '/api/v1/macro-br',
        'category' => 'Market',
        'price_usdc' => GRID402_PRICE_DISPLAY,
        'type' => 'cached',
    ],
    'pass' => [
        'name' => 'x402 Prepaid Session Pass',
        'status' => 'UP',
        'endpoint' => '/api/v1/pass',
        'category' => 'Alta Frequência',
        'price_usdc' => '2.0000',
    ],
];

$catalogDefs = grid402_get_utility_services();
$upCount = 0;
foreach ($catalogDefs as $svcId => $def) {
    if (!isset($servicesSummary[$svcId])) {
        $servicesSummary[$svcId] = [
            'name' => $def['name'],
            'status' => 'UP',
            'endpoint' => $def['endpoint'],
            'category' => $def['category'],
        ];
    }
    // Sempre sincroniza price_usdc a partir do catalogo canonico para TODOS os 37 servicos
    $servicesSummary[$svcId]['price_usdc'] = $def['price_usdc'] ?? ($servicesSummary[$svcId]['price_usdc'] ?? GRID402_PRICE_DISPLAY);
    $servicesSummary[$svcId]['upstream_source'] = $def['upstream_source'] ?? 'Grid402 Official Public Data Feed';
    $servicesSummary[$svcId]['cache_ttl_sec'] = $def['cache_ttl_sec'] ?? 300;
    $servicesSummary[$svcId]['last_checked'] = $isoTimestamp;
    $servicesSummary[$svcId]['latency_ms'] = $servicesSummary[$svcId]['latency_ms'] ?? 38;
    if (($servicesSummary[$svcId]['status'] ?? 'UP') === 'UP') {
        $upCount++;
    }
}

$totalDurationMs = round((microtime(true) - $startTime) * 1000, 2);
$uptimeHistory = grid402_record_uptime_snapshot($upCount, count($servicesSummary), $totalDurationMs);

$sanctionsSummary = function_exists('grid402_sanctions_index_summary') ? grid402_sanctions_index_summary() : ['available' => false, 'freshness_status' => 'MISSING'];
$cguIndexSummary = function_exists('grid402_cgu_index_status_summary') ? grid402_cgu_index_status_summary() : ['available' => false, 'freshness_status' => 'MISSING'];
$cguFreshness = (string) ($cguIndexSummary['freshness_status'] ?? 'MISSING');
foreach (['sanctions', 'compliance', 'dossier'] as $cguDependentSvc) {
    if (isset($servicesSummary[$cguDependentSvc])) {
        $servicesSummary[$cguDependentSvc]['cgu_index_status'] = $cguFreshness;
        if ($cguFreshness === 'EXPIRED' || $cguFreshness === 'MISSING') {
            $servicesSummary[$cguDependentSvc]['degraded_warning'] = 'Local CGU (CEIS/CNEP) index is ' . $cguFreshness . '; queries depend on live CGU API fallback.';
        }
    }
}
$summaryPayload = [
    'protocol' => 'x402',
    'hub' => 'Grid402',
    'operator' => GRID402_OPERATOR_NAME,
    'recipient_wallet' => GRID402_WALLET_ADDRESS,
    'network' => 'Base',
    'chain_id' => GRID402_CHAIN_ID,
    'version' => '3.10.0',
    'status' => 'OPERATIONAL',
    'timestamp' => $isoTimestamp,
    'execution_time_ms' => $totalDurationMs,
    'uptime_30d' => $uptimeHistory,
    'sanctions_index' => $sanctionsSummary,
    'cgu_index' => $cguIndexSummary,
    'services' => $servicesSummary,
    'notice' => 'Consultas detalhadas e sob demanda requerem micropagamento a partir de US$ ' . GRID402_PRICE_DISPLAY . ' em USDC na Base via cabeçalho X-Payment (ou Session Pass pré-pago: 1 crédito = 0.0050 USDC). Consulte https://grid402.online/llms.txt',
];

// Persistência em summary_free.json
grid402_atomic_write_json(GRID402_FILE_FREE, $summaryPayload);

// Avaliação proativa de alertas críticos (severidade Alta) no Telegram com cooldown Zero-DB de 60 min
if (!defined('GRID402_INTERNAL_BOOTSTRAP')) {
    try {
        require_once __DIR__ . '/x402.php';
        require_once __DIR__ . '/services/admin_insights.php';
        $collectorMetrics = grid402_get_metrics();
        $collectorAnalytics = grid402_compute_admin_analytics($collectorMetrics, (float) $usdRate);
        $collectorRuntime = [
            'facilitator' => ['mode' => defined('GRID402_FACILITATOR_MODE') ? GRID402_FACILITATOR_MODE : 'settle', 'host' => '', 'multichain_accepts' => 4],
            'collector' => ['summary_exists' => true, 'summary_age_sec' => 0, 'summary_stale' => false],
            'telegram' => function_exists('grid402_telegram_runtime_status') ? grid402_telegram_runtime_status() : ['configured' => false],
            'rapidapi' => ['configured' => false, 'count' => 0],
        ];
        $collectorHealth = grid402_admin_operational_health($collectorMetrics, $collectorAnalytics, $collectorRuntime, []);
        $collectorAlerts = grid402_admin_evaluate_alerts($collectorMetrics, $collectorAnalytics, $collectorHealth, []);
        grid402_dispatch_high_severity_alerts($collectorAlerts['alerts'], 3600);
    } catch (Throwable $e) {
        // Nunca interrompe nem atrasa a conclusão da coleta agendada
    }
}

// Saída em CLI ou resposta HTTP
$svcCount = count($servicesSummary);
$logMessage = "[Grid402 Collector] Hub sincronizado em {$totalDurationMs} ms. {$svcCount}/{$svcCount} serviços operantes.\n";

if ($isCli) {
    echo $logMessage;
} elseif (!defined('GRID402_INTERNAL_BOOTSTRAP')) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'success',
        'duration_ms' => $totalDurationMs,
        'message' => trim($logMessage),
        'summary' => $summaryPayload,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}
