<?php
/**
 * Grid402 // Serviço de Consolidação DeCripto (IN RFB nº 2.291/2025)
 * Consolida movimentações USDC (Base, Polygon, Arbitrum e Solana) em um período YYYY-MM,
 * converte para BRL via PTAX oficial do Banco Central do Brasil (com fallback),
 * verifica o teto mensal de R$ 35.000 e gera exportação CSV/TXT para conferência no e-CAC.
 * Arquitetura 100% stateless (Zero-DB), com reporte explícito de cobertura/falhas por rede.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';

const GRID402_DECRIPTO_THRESHOLD_BRL = 35000.0;
const GRID402_DECRIPTO_SUPPORTED_NETWORKS = ['base', 'polygon', 'arbitrum', 'solana'];
const GRID402_DECRIPTO_SOLANA_USDC_MINT = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';
const GRID402_DECRIPTO_SOLANA_PAGE_LIMIT = 1000;
const GRID402_DECRIPTO_SOLANA_MAX_SIGNATURES = 2000;
const GRID402_DECRIPTO_SOLANA_MAX_TX_DETAILS = 250;
const GRID402_DECRIPTO_EVM_PAGE_LIMIT = 1000;
const GRID402_DECRIPTO_EVM_MAX_PAGES = 5;
const GRID402_DECRIPTO_TIME_BUDGET_SEC = 18;

/**
 * Executa requisição HTTP GET com suporte a transporte injetável em testes.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_decripto_http_get(string $url, int $timeoutSec = 5): array {
    $transport = $GLOBALS['grid402_decripto_http_transport'] ?? null;
    if (is_callable($transport)) {
        return $transport($url, $timeoutSec);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'Grid402-DeCripto/1.0 (+https://grid402.online)',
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
 * Executa requisição HTTP POST JSON (para JSON-RPC Solana) com suporte a transporte injetável em testes.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_decripto_http_post_json(string $url, array $payload, int $timeoutSec = 6): array {
    $transport = $GLOBALS['grid402_decripto_http_transport'] ?? null;
    if (is_callable($transport)) {
        return $transport($url, $timeoutSec, $payload);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'Grid402-DeCripto/1.0 (+https://grid402.online)',
        CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
        CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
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
 * Resolve a lista ordenada de endpoints JSON-RPC Solana com failover.
 * Respeita tanto a constante carregada via .env (config.php) quanto variáveis de ambiente em runtime.
 *
 * @param array<int,string>|null $overrideRpcs
 * @return array<int,string>
 */
function grid402_decripto_get_solana_rpcs(?array $overrideRpcs = null): array {
    if (is_array($overrideRpcs) && count($overrideRpcs) > 0) {
        $clean = [];
        foreach ($overrideRpcs as $u) {
            $uTrim = trim((string) $u);
            if ($uTrim !== '') {
                $clean[] = $uTrim;
            }
        }
        if (count($clean) > 0) {
            return array_values(array_unique($clean));
        }
    }

    $candidates = [];
    $addCandidate = static function (string $val) use (&$candidates): void {
        $trimmed = trim($val);
        if ($trimmed !== '' && (str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'http://'))) {
            $candidates[] = $trimmed;
        }
    };

    if (defined('GRID402_SOLANA_RPC_URL')) {
        $addCandidate((string) GRID402_SOLANA_RPC_URL);
    }
    $envPrimary = getenv('GRID402_SOLANA_RPC_URL');
    if (is_string($envPrimary)) {
        $addCandidate($envPrimary);
    }
    $envAlt = function_exists('grid402_env') ? (string) grid402_env('GRID402_RPC_SOLANA', '') : (string) (getenv('GRID402_RPC_SOLANA') ?: '');
    $addCandidate($envAlt);

    $candidates[] = 'https://solana-rpc.publicnode.com';
    $candidates[] = 'https://api.mainnet-beta.solana.com';

    return array_values(array_unique($candidates));
}

/**
 * Executa uma chamada JSON-RPC Solana com failover entre RPCs e detecção de erro mesmo em HTTP 200.
 *
 * @param array<int,mixed> $params
 * @param array<int,string> $rpcs
 * @return array{ok:bool,result?:mixed,rpc?:string,error?:string,status?:int,rate_limited?:bool}
 */
function grid402_decripto_solana_rpc_call(string $method, array $params, array $rpcs, int $timeoutSec = 6): array {
    $lastError = 'NoSolanaRpcConfigured';
    $lastStatus = 0;
    $rateLimited = false;

    foreach ($rpcs as $rpcUrl) {
        $res = grid402_decripto_http_post_json($rpcUrl, [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => $params,
        ], $timeoutSec);

        $status = (int) ($res['status'] ?? 0);
        if ($status === 429) {
            $rateLimited = true;
            $lastStatus = 429;
            $lastError = "Solana RPC rate limited (HTTP 429) em {$rpcUrl}";
            continue;
        }

        if (empty($res['ok'])) {
            $lastStatus = $status;
            $lastError = (string) ($res['error'] ?? "HTTP {$status}") . " em {$rpcUrl}";
            continue;
        }

        $decoded = json_decode((string) $res['body'], true);
        if (!is_array($decoded)) {
            $lastStatus = $status;
            $lastError = "Resposta JSON invalida de {$rpcUrl}";
            continue;
        }

        if (isset($decoded['error'])) {
            $errObj = $decoded['error'];
            $errCode = is_array($errObj) ? (int) ($errObj['code'] ?? 0) : 0;
            $errMsg = is_array($errObj) ? (string) ($errObj['message'] ?? 'JSON-RPC error') : (string) $errObj;
            if ($errCode === -32005 || $errCode === 429 || stripos($errMsg, 'too many requests') !== false || stripos($errMsg, 'rate limit') !== false) {
                $rateLimited = true;
            }
            $lastStatus = $status;
            $lastError = "JSON-RPC error {$errCode}: {$errMsg} em {$rpcUrl}";
            continue;
        }

        if (!array_key_exists('result', $decoded)) {
            $lastStatus = $status;
            $lastError = "Campo result ausente na resposta JSON-RPC de {$rpcUrl}";
            continue;
        }

        return [
            'ok' => true,
            'result' => $decoded['result'],
            'rpc' => $rpcUrl,
        ];
    }

    return [
        'ok' => false,
        'error' => $lastError,
        'status' => $lastStatus,
        'rate_limited' => $rateLimited,
    ];
}

/**
 * Verifica se um endereço é EVM (0x...) ou Solana (base58 32-44 chars).
 */
function grid402_decripto_detect_wallet_type(string $wallet): ?string {
    $w = trim($wallet);
    if (preg_match('/^0x[a-fA-F0-9]{40}$/', $w) === 1) {
        return 'evm';
    }
    if (preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $w) === 1) {
        return 'solana';
    }
    return null;
}

/**
 * Valida e normaliza os parâmetros de entrada do consolidador DeCripto.
 *
 * @return array{ok:bool,error?:string,data?:array{wallets:array<int,string>,wallet_types:array<string,string>,period:string,profile:string,networks:array<int,string>}}
 */
function grid402_decripto_validate_input(array $input): array {
    $walletsRaw = $input['wallets'] ?? [];
    if (is_string($walletsRaw)) {
        $walletsRaw = array_filter(array_map('trim', explode(',', $walletsRaw)));
    }
    if (!is_array($walletsRaw) || count($walletsRaw) === 0) {
        return ['ok' => false, 'error' => 'Campo "wallets" é obrigatório e deve conter ao menos um endereço EVM ou Solana.'];
    }

    $wallets = [];
    $walletTypes = [];
    foreach ($walletsRaw as $w) {
        if (!is_string($w)) {
            return ['ok' => false, 'error' => 'Todos os itens de "wallets" devem ser strings.'];
        }
        $trimmed = trim($w);
        $type = grid402_decripto_detect_wallet_type($trimmed);
        if ($type === null) {
            return ['ok' => false, 'error' => "Endereço de carteira inválido: {$trimmed}"];
        }
        $normalized = $type === 'evm' ? strtolower($trimmed) : $trimmed;
        if (!isset($walletTypes[$normalized])) {
            $wallets[] = $normalized;
            $walletTypes[$normalized] = $type;
        }
    }

    $period = trim((string) ($input['period'] ?? ''));
    if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period) !== 1) {
        return ['ok' => false, 'error' => 'Campo "period" é obrigatório no formato YYYY-MM.'];
    }

    $profile = strtoupper(trim((string) ($input['profile'] ?? 'PF')));
    if (!in_array($profile, ['PF', 'PJ'], true)) {
        return ['ok' => false, 'error' => 'Campo "profile" deve ser "PF" ou "PJ".'];
    }

    $networksRaw = $input['networks'] ?? GRID402_DECRIPTO_SUPPORTED_NETWORKS;
    if (is_string($networksRaw)) {
        $networksRaw = array_filter(array_map('trim', explode(',', $networksRaw)));
    }
    if (!is_array($networksRaw) || count($networksRaw) === 0) {
        return ['ok' => false, 'error' => 'Campo "networks" deve conter ao menos uma rede suportada.'];
    }

    $networks = [];
    foreach ($networksRaw as $net) {
        $n = strtolower(trim((string) $net));
        if (!in_array($n, GRID402_DECRIPTO_SUPPORTED_NETWORKS, true)) {
            return ['ok' => false, 'error' => "Rede não suportada: {$n}. Use base, polygon, arbitrum ou solana."];
        }
        if (!in_array($n, $networks, true)) {
            $networks[] = $n;
        }
    }

    return [
        'ok' => true,
        'data' => [
            'wallets' => $wallets,
            'wallet_types' => $walletTypes,
            'period' => $period,
            'profile' => $profile,
            'networks' => $networks,
        ],
    ];
}

/**
 * Obtém a cotação USD/BRL (PTAX BCB) para uma data YYYY-MM-DD, com fallback para mercado.
 *
 * @return array{rate:float,source:string,date:string}
 */
function grid402_decripto_fetch_ptax_for_date(string $dateYmd): array {
    static $memoryCache = [];
    $hasMockTransport = is_callable($GLOBALS['grid402_decripto_http_transport'] ?? null);
    if (!$hasMockTransport && isset($memoryCache[$dateYmd])) {
        return $memoryCache[$dateYmd];
    }

    $tzBrt = new DateTimeZone('America/Sao_Paulo');
    $endDt = DateTimeImmutable::createFromFormat('Y-m-d', $dateYmd, $tzBrt) ?: new DateTimeImmutable('now', $tzBrt);
    $startDt = $endDt->modify('-7 days');

    $dataInicial = $startDt->format('m-d-Y');
    $dataFinal = $endDt->format('m-d-Y');
    $amp = chr(38);
    $bcbUrl = 'https://olinda.bcb.gov.br/olinda/servico/PTAX/versao/v1/odata/'
        . "CotacaoMoedaPeriodo(moeda=@moeda,dataInicial=@dataInicial,dataFinalCotacao=@dataFinalCotacao)"
        . "?@moeda='USD'{$amp}@dataInicial='{$dataInicial}'{$amp}@dataFinalCotacao='{$dataFinal}'{$amp}\$format=json";

    $res = grid402_decripto_http_get($bcbUrl, 4);
    if ($res['ok']) {
        $decoded = json_decode($res['body'], true);
        $values = $decoded['value'] ?? [];
        if (is_array($values) && count($values) > 0) {
            $last = end($values);
            $rate = (float) ($last['cotacaoVenda'] ?? $last['cotacaoCompra'] ?? 0);
            if ($rate > 0) {
                $result = [
                    'rate' => round($rate, 4),
                    'source' => 'bcb_ptax',
                    'date' => substr((string) ($last['dataHoraCotacao'] ?? $dateYmd), 0, 10),
                ];
                $memoryCache[$dateYmd] = $result;
                return $result;
            }
        }
    }

    // Fallback 1: cotação histórica oficial ECB por data (Frankfurter v1)
    $amp = chr(38);
    $frankUrl = 'https://api.frankfurter.dev/v1/' . rawurlencode($dateYmd) . "?base=USD{$amp}symbols=BRL";
    $frRes = grid402_decripto_http_get($frankUrl, 4);
    if ($frRes['ok']) {
        $frDecoded = json_decode($frRes['body'], true);
        $rate = (float) ($frDecoded['rates']['BRL'] ?? 0);
        if ($rate > 0) {
            $result = [
                'rate' => round($rate, 4),
                'source' => 'market_fallback_frankfurter_ecb',
                'date' => (string) ($frDecoded['date'] ?? $dateYmd),
            ];
            $memoryCache[$dateYmd] = $result;
            return $result;
        }
    }

    // Fallback 2: cotação de mercado (AwesomeAPI)
    $fallbackUrl = 'https://economia.awesomeapi.com.br/json/last/USD-BRL';
    $fbRes = grid402_decripto_http_get($fallbackUrl, 4);
    if ($fbRes['ok']) {
        $fbDecoded = json_decode($fbRes['body'], true);
        $rate = (float) ($fbDecoded['USDBRL']['bid'] ?? 0);
        if ($rate > 0) {
            $result = [
                'rate' => round($rate, 4),
                'source' => 'market_fallback_awesomeapi',
                'date' => $dateYmd,
            ];
            $memoryCache[$dateYmd] = $result;
            return $result;
        }
    }

    // Fallback 3: ExchangeRate-API pública (última referência USD/BRL)
    $erUrl = 'https://open.er-api.com/v6/latest/USD';
    $erRes = grid402_decripto_http_get($erUrl, 4);
    if ($erRes['ok']) {
        $erDecoded = json_decode($erRes['body'], true);
        $rate = (float) ($erDecoded['rates']['BRL'] ?? 0);
        if ($rate > 0) {
            $result = [
                'rate' => round($rate, 4),
                'source' => 'market_fallback_open_er_api',
                'date' => $dateYmd,
            ];
            $memoryCache[$dateYmd] = $result;
            return $result;
        }
    }

    throw new RuntimeException("Falha ao obter cotação USD/BRL (BCB PTAX e fallbacks indisponíveis) para {$dateYmd}.");
}

/**
 * Converte uiTokenAmount SPL em unidades inteiras brutas (raw), evitando perda de precisão float.
 *
 * @param array<string,mixed> $uiTokenAmount
 */
function grid402_decripto_parse_spl_raw_amount(array $uiTokenAmount, int $defaultDecimals = 6): int {
    $rawStr = (string) ($uiTokenAmount['amount'] ?? '');
    if ($rawStr !== '' && ctype_digit($rawStr)) {
        return (int) $rawStr;
    }

    $decimals = isset($uiTokenAmount['decimals']) ? (int) $uiTokenAmount['decimals'] : $defaultDecimals;
    $strVal = (string) ($uiTokenAmount['uiAmountString'] ?? '');
    if ($strVal !== '' && is_numeric($strVal)) {
        return (int) round(((float) $strVal) * (10 ** $decimals));
    }

    $uiVal = $uiTokenAmount['uiAmount'] ?? null;
    if (is_numeric($uiVal)) {
        return (int) round(((float) $uiVal) * (10 ** $decimals));
    }

    return 0;
}

/**
 * Tenta resolver os owners reais de origem/destino de uma transferência SPL USDC a partir das instruções jsonParsed.
 *
 * @param array<string,mixed> $txResult
 * @param array<int,string> $accountKeys
 * @param array<string,string> $tokenAccountOwnerMap
 * @return array{from:?string,to:?string}
 */
function grid402_decripto_extract_solana_counterparty(
    array $txResult,
    string $wallet,
    string $usdcMint,
    int $deltaRaw,
    array $tokenAccountOwnerMap
): array {
    $instructions = [];
    $topLevel = $txResult['transaction']['message']['instructions'] ?? [];
    if (is_array($topLevel)) {
        foreach ($topLevel as $ix) {
            if (is_array($ix)) {
                $instructions[] = $ix;
            }
        }
    }
    $innerGroups = $txResult['meta']['innerInstructions'] ?? [];
    if (is_array($innerGroups)) {
        foreach ($innerGroups as $grp) {
            foreach (($grp['instructions'] ?? []) as $ix) {
                if (is_array($ix)) {
                    $instructions[] = $ix;
                }
            }
        }
    }

    $absDelta = abs($deltaRaw);
    $matches = [];
    foreach ($instructions as $ix) {
        $program = strtolower((string) ($ix['program'] ?? ''));
        if ($program !== 'spl-token' && $program !== 'spl-token-2022') {
            continue;
        }
        $parsed = $ix['parsed'] ?? null;
        if (!is_array($parsed)) {
            continue;
        }
        $type = (string) ($parsed['type'] ?? '');
        if ($type !== 'transfer' && $type !== 'transferChecked') {
            continue;
        }
        $info = $parsed['info'] ?? null;
        if (!is_array($info)) {
            continue;
        }
        if ($type === 'transferChecked' && (string) ($info['mint'] ?? '') !== $usdcMint) {
            continue;
        }

        $srcAcc = (string) ($info['source'] ?? '');
        $dstAcc = (string) ($info['destination'] ?? '');
        $srcOwner = $tokenAccountOwnerMap[$srcAcc] ?? (string) ($info['authority'] ?? '');
        $dstOwner = $tokenAccountOwnerMap[$dstAcc] ?? '';

        if ($type === 'transfer' && !isset($tokenAccountOwnerMap[$srcAcc]) && !isset($tokenAccountOwnerMap[$dstAcc])) {
            continue;
        }

        $ixRaw = 0;
        if (isset($info['tokenAmount']) && is_array($info['tokenAmount'])) {
            $ixRaw = grid402_decripto_parse_spl_raw_amount($info['tokenAmount']);
        } elseif (isset($info['amount']) && is_string($info['amount']) && ctype_digit($info['amount'])) {
            $ixRaw = (int) $info['amount'];
        }
        if ($ixRaw !== $absDelta) {
            continue;
        }

        if ($deltaRaw > 0 && $dstOwner === $wallet && $srcOwner !== '' && $srcOwner !== $wallet) {
            $matches[] = ['from' => $srcOwner, 'to' => $wallet];
        } elseif ($deltaRaw < 0 && $srcOwner === $wallet && $dstOwner !== '' && $dstOwner !== $wallet) {
            $matches[] = ['from' => $wallet, 'to' => $dstOwner];
        }
    }

    if (count($matches) === 1) {
        return $matches[0];
    }

    return ['from' => null, 'to' => null];
}

/**
 * Monta mapa tokenAccount -> owner usando accountKeys e pre/postTokenBalances.
 *
 * @param array<string,mixed> $txResult
 * @return array<string,string>
 */
function grid402_decripto_build_solana_token_owner_map(array $txResult, string $usdcMint): array {
    $accountKeys = [];
    $rawKeys = $txResult['transaction']['message']['accountKeys'] ?? [];
    if (is_array($rawKeys)) {
        foreach ($rawKeys as $entry) {
            if (is_string($entry)) {
                $accountKeys[] = $entry;
            } elseif (is_array($entry) && isset($entry['pubkey'])) {
                $accountKeys[] = (string) $entry['pubkey'];
            }
        }
    }
    $loaded = $txResult['meta']['loadedAddresses'] ?? null;
    if (is_array($loaded)) {
        foreach (($loaded['writable'] ?? []) as $addr) {
            if (is_string($addr)) {
                $accountKeys[] = $addr;
            }
        }
        foreach (($loaded['readonly'] ?? []) as $addr) {
            if (is_string($addr)) {
                $accountKeys[] = $addr;
            }
        }
    }

    $map = [];
    $meta = $txResult['meta'] ?? [];
    foreach (['preTokenBalances', 'postTokenBalances'] as $field) {
        foreach (($meta[$field] ?? []) as $tb) {
            if (!is_array($tb) || (string) ($tb['mint'] ?? '') !== $usdcMint) {
                continue;
            }
            $idx = isset($tb['accountIndex']) ? (int) $tb['accountIndex'] : -1;
            $owner = (string) ($tb['owner'] ?? '');
            if ($idx >= 0 && isset($accountKeys[$idx]) && $owner !== '') {
                $map[$accountKeys[$idx]] = $owner;
            }
        }
    }
    return $map;
}

/**
 * Lê chave de API opcional de $options, constante carregada via .env (config.php) ou getenv().
 *
 * @param array<string,mixed> $options
 */
function grid402_decripto_get_evm_api_key(string $constName, array $options, string $optKey): string {
    if (isset($options[$optKey]) && is_string($options[$optKey])) {
        return trim($options[$optKey]);
    }
    if (defined($constName)) {
        $val = trim((string) constant($constName));
        if ($val !== '') {
            return $val;
        }
    }
    $envVal = getenv($constName);
    return is_string($envVal) ? trim($envVal) : '';
}

/**
 * Converte string hexadecimal (0x...) ou decimal em float de unidades de token com precisão de 6 casas.
 */
function grid402_decripto_parse_evm_raw_amount(string $rawValue, int $decimals = 6): float {
    $v = trim($rawValue);
    if ($v === '') {
        return 0.0;
    }
    if (str_starts_with(strtolower($v), '0x')) {
        $hex = substr($v, 2);
        if ($hex === '' || !ctype_xdigit($hex)) {
            return 0.0;
        }
        $num = (float) hexdec($hex);
    } elseif (is_numeric($v)) {
        $num = (float) $v;
    } else {
        return 0.0;
    }
    $dec = max(0, min(18, $decimals));
    return $num / (10 ** $dec);
}

/**
 * Coleta transferências USDC EVM via Alchemy Transfers API (alchemy_getAssetTransfers).
 *
 * @param array<string,mixed> $baseResult
 * @param array<string,mixed> $options
 * @return array<string,mixed>
 */
function grid402_decripto_fetch_evm_alchemy(
    array $baseResult,
    string $wallet,
    string $network,
    int $startTs,
    int $endTs,
    string $period,
    string $contract,
    string $apiKey,
    array $options,
    float $deadlineTs
): array {
    $hosts = [
        'base' => 'https://base-mainnet.g.alchemy.com/v2/',
        'polygon' => 'https://polygon-mainnet.g.alchemy.com/v2/',
        'arbitrum' => 'https://arb-mainnet.g.alchemy.com/v2/',
    ];
    if (!isset($hosts[$network])) {
        $baseResult['status'] = 'unavailable';
        $baseResult['error'] = "Rede EVM não suportada pela Alchemy: {$network}";
        return $baseResult;
    }

    $rpcUrl = $hosts[$network] . rawurlencode($apiKey);
    $publicLabel = $hosts[$network] . '***';
    $maxPages = max(1, (int) ($options['evm_max_pages'] ?? GRID402_DECRIPTO_EVM_MAX_PAGES));
    $transfers = [];
    $seen = [];
    $pagesFetched = 0;
    $truncated = false;
    $partialErr = null;
    $anyDirectionOk = false;

    foreach (['fromAddress', 'toAddress'] as $directionKey) {
        $pageKey = null;
        $dirOk = false;

        for ($page = 1; $page <= $maxPages; $page++) {
            if (microtime(true) >= $deadlineTs) {
                $truncated = true;
                $baseResult['warnings'][] = "Orçamento de tempo excedido ao consultar Alchemy ({$network}).";
                break 2;
            }

            $filter = [
                'fromBlock' => '0x0',
                'toBlock' => 'latest',
                $directionKey => $wallet,
                'contractAddresses' => [$contract],
                'category' => ['erc20'],
                'withMetadata' => true,
                'order' => 'desc',
                'maxCount' => '0x3e8',
            ];
            if ($pageKey !== null && $pageKey !== '') {
                $filter['pageKey'] = $pageKey;
            }

            $res = grid402_decripto_http_post_json($rpcUrl, [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'alchemy_getAssetTransfers',
                'params' => [$filter],
            ], 8);
            $pagesFetched++;

            if (empty($res['ok'])) {
                $rawErr = str_replace([$apiKey, rawurlencode($apiKey)], '***', (string) ($res['error'] ?? ('HTTP ' . (int) ($res['status'] ?? 0))));
                $errMsg = "Falha na Alchemy ({$network}, {$directionKey}): {$rawErr}";
                $baseResult['warnings'][] = $errMsg;
                if (!$anyDirectionOk && !$dirOk) {
                    $partialErr = $errMsg;
                } else {
                    $partialErr = $partialErr ?? $errMsg;
                }
                break;
            }

            $decoded = json_decode((string) $res['body'], true);
            if (!is_array($decoded) || isset($decoded['error']) || !is_array($decoded['result'] ?? null)) {
                $errDetail = is_array($decoded['error'] ?? null)
                    ? (string) ($decoded['error']['message'] ?? 'JSON-RPC error')
                    : 'resposta JSON-RPC inválida';
                $errMsg = "Erro na Alchemy ({$network}, {$directionKey}): {$errDetail}";
                $baseResult['warnings'][] = $errMsg;
                $partialErr = $partialErr ?? $errMsg;
                break;
            }

            $dirOk = true;
            $anyDirectionOk = true;
            $items = is_array($decoded['result']['transfers'] ?? null) ? $decoded['result']['transfers'] : [];
            $reachedBeforePeriod = false;

            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $tsIso = (string) ($item['metadata']['blockTimestamp'] ?? '');
                $ts = $tsIso !== '' ? strtotime($tsIso) : false;
                if ($ts === false) {
                    $partialErr = $partialErr ?? "Transferência Alchemy ({$network}) sem metadata.blockTimestamp.";
                    $baseResult['warnings'][] = $partialErr;
                    continue;
                }
                if ($ts < $startTs) {
                    $reachedBeforePeriod = true;
                    break;
                }
                if ($ts >= $endTs) {
                    continue;
                }

                $rawContract = is_array($item['rawContract'] ?? null) ? $item['rawContract'] : [];
                $decRaw = (string) ($rawContract['decimal'] ?? '0x6');
                $decimals = str_starts_with(strtolower($decRaw), '0x') ? (int) hexdec(substr($decRaw, 2)) : (int) $decRaw;
                if ($decimals <= 0 && isset($rawContract['decimal']) && (string) $rawContract['decimal'] !== '0') {
                    $decimals = 6;
                }
                $amount = 0.0;
                if (isset($rawContract['value']) && is_string($rawContract['value']) && $rawContract['value'] !== '') {
                    $amount = grid402_decripto_parse_evm_raw_amount($rawContract['value'], $decimals);
                } elseif (isset($item['value']) && is_numeric($item['value'])) {
                    $amount = (float) $item['value'];
                }
                $amountRounded = round($amount, 6);
                if ($amountRounded <= 0) {
                    continue;
                }

                $hash = (string) ($item['hash'] ?? '');
                $fromAddr = strtolower((string) ($item['from'] ?? ''));
                $toAddr = strtolower((string) ($item['to'] ?? ''));
                $logIndex = '';
                $uniqueId = (string) ($item['uniqueId'] ?? '');
                if ($uniqueId !== '' && preg_match('/:log:(\d+)/', $uniqueId, $lm) === 1) {
                    $logIndex = $lm[1];
                }
                $dedupe = $logIndex !== '' ? "{$hash}:{$logIndex}:{$fromAddr}:{$toAddr}" : "{$hash}:{$fromAddr}:{$toAddr}:" . number_format($amountRounded, 6, '.', '');
                if (isset($seen[$dedupe])) {
                    continue;
                }
                $seen[$dedupe] = true;

                $entry = [
                    'tx_hash' => $hash,
                    'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $ts),
                    'network' => $network,
                    'from' => $fromAddr,
                    'to' => $toAddr,
                    'amount_usdc' => $amountRounded,
                ];
                if ($logIndex !== '') {
                    $entry['log_index'] = $logIndex;
                }
                $transfers[] = $entry;
            }

            $nextKey = $decoded['result']['pageKey'] ?? null;
            if ($reachedBeforePeriod || !is_string($nextKey) || $nextKey === '') {
                break;
            }
            if ($page === $maxPages) {
                $truncated = true;
                $baseResult['warnings'][] = "Limite de {$maxPages} páginas atingido na Alchemy ({$network}, {$directionKey}) antes de cobrir todo o período {$period}.";
                break;
            }
            $pageKey = $nextKey;
        }
    }

    $baseResult['pages_fetched'] = $pagesFetched;
    $baseResult['rpc_used'] = $publicLabel;
    if (!$anyDirectionOk) {
        $baseResult['status'] = 'unavailable';
        $baseResult['error'] = $partialErr ?? "Alchemy indisponível para {$network}.";
        return $baseResult;
    }

    $baseResult['transfers'] = $transfers;
    $baseResult['truncated'] = $truncated;
    $baseResult['error'] = $partialErr;
    $baseResult['status'] = ($truncated || $partialErr !== null) ? 'partial' : 'complete';
    return $baseResult;
}

/**
 * Coleta transferências USDC EVM via API oficial unificada Blockscout v2 (api.blockscout.com/{chainId}).
 *
 * @param array<string,mixed> $baseResult
 * @param array<string,mixed> $options
 * @return array<string,mixed>
 */
function grid402_decripto_fetch_evm_blockscout_v2(
    array $baseResult,
    string $wallet,
    string $network,
    int $chainId,
    int $startTs,
    int $endTs,
    string $period,
    string $contract,
    string $apiKey,
    array $options,
    float $deadlineTs
): array {
    $maxPages = max(1, (int) ($options['evm_max_pages'] ?? GRID402_DECRIPTO_EVM_MAX_PAGES));
    $amp = chr(38);
    $publicLabel = "https://api.blockscout.com/{$chainId}/api/v2";
    $endpoint = "{$publicLabel}/addresses/" . rawurlencode($wallet) . '/token-transfers';
    $nextParams = null;
    $transfers = [];
    $pagesFetched = 0;
    $truncated = false;
    $partialErr = null;

    for ($page = 1; $page <= $maxPages; $page++) {
        if (microtime(true) >= $deadlineTs) {
            $truncated = true;
            $baseResult['warnings'][] = "Orçamento de tempo excedido ao paginar Blockscout v2 ({$network}).";
            break;
        }

        $query = [
            'type' => 'ERC-20',
            'token' => $contract,
            'apikey' => $apiKey,
        ];
        if (is_array($nextParams)) {
            foreach ($nextParams as $k => $v) {
                if (is_scalar($v)) {
                    $query[(string) $k] = (string) $v;
                }
            }
        }
        $url = $endpoint . '?' . http_build_query($query, '', $amp);
        $res = grid402_decripto_http_get($url, 8);
        $pagesFetched++;

        if (empty($res['ok'])) {
            $httpStatus = (int) ($res['status'] ?? 0);
            $rawErr = str_replace([$apiKey, rawurlencode($apiKey)], '***', (string) ($res['error'] ?? ('HTTP ' . $httpStatus)));
            if ($httpStatus === 402) {
                $errMsg = "Plano atual do Blockscout não inclui {$network} (chainId {$chainId}, HTTP 402); configure GRID402_ALCHEMY_API_KEY (30M CUs/mês grátis) para Base/Polygon/Arbitrum.";
            } else {
                $errMsg = "Falha na Blockscout API v2 ({$network}): {$rawErr}";
            }
            if ($page === 1) {
                $baseResult['status'] = 'unavailable';
                $baseResult['pages_fetched'] = $pagesFetched;
                $baseResult['rpc_used'] = $publicLabel;
                $baseResult['error'] = $errMsg;
                $baseResult['warnings'][] = $errMsg;
                return $baseResult;
            }
            $partialErr = $errMsg;
            $baseResult['warnings'][] = $errMsg;
            break;
        }

        $decoded = json_decode((string) $res['body'], true);
        if (!is_array($decoded) || !is_array($decoded['items'] ?? null)) {
            $errMsg = "Resposta JSON inválida da Blockscout API v2 ({$network}).";
            if ($page === 1) {
                $baseResult['status'] = 'unavailable';
                $baseResult['pages_fetched'] = $pagesFetched;
                $baseResult['rpc_used'] = $publicLabel;
                $baseResult['error'] = $errMsg;
                $baseResult['warnings'][] = $errMsg;
                return $baseResult;
            }
            $partialErr = $errMsg;
            $baseResult['warnings'][] = $errMsg;
            break;
        }

        $items = $decoded['items'];
        $reachedBeforePeriod = false;
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $tsIso = (string) ($item['timestamp'] ?? '');
            $ts = $tsIso !== '' ? strtotime($tsIso) : false;
            if ($ts === false) {
                $partialErr = $partialErr ?? "Item Blockscout v2 ({$network}) sem timestamp válido.";
                $baseResult['warnings'][] = $partialErr;
                continue;
            }
            if ($ts < $startTs) {
                $reachedBeforePeriod = true;
                break;
            }
            if ($ts >= $endTs) {
                continue;
            }

            $total = is_array($item['total'] ?? null) ? $item['total'] : [];
            $decimals = isset($total['decimals']) && is_numeric($total['decimals']) ? (int) $total['decimals'] : 6;
            $amount = round(grid402_decripto_parse_evm_raw_amount((string) ($total['value'] ?? '0'), $decimals), 6);
            if ($amount <= 0) {
                continue;
            }

            $fromHash = is_array($item['from'] ?? null) ? (string) ($item['from']['hash'] ?? '') : '';
            $toHash = is_array($item['to'] ?? null) ? (string) ($item['to']['hash'] ?? '') : '';
            $entry = [
                'tx_hash' => (string) ($item['transaction_hash'] ?? $item['tx_hash'] ?? ''),
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $ts),
                'network' => $network,
                'from' => strtolower($fromHash),
                'to' => strtolower($toHash),
                'amount_usdc' => $amount,
            ];
            if (isset($item['log_index']) && $item['log_index'] !== '') {
                $entry['log_index'] = (string) $item['log_index'];
            }
            $transfers[] = $entry;
        }

        $nextParams = $decoded['next_page_params'] ?? null;
        if ($reachedBeforePeriod || !is_array($nextParams) || count($nextParams) === 0 || count($items) === 0) {
            break;
        }
        if ($page === $maxPages) {
            $truncated = true;
            $baseResult['warnings'][] = "Limite de {$maxPages} páginas atingido na Blockscout API v2 ({$network}) antes de cobrir todo o período {$period}.";
        }
    }

    $baseResult['transfers'] = $transfers;
    $baseResult['pages_fetched'] = $pagesFetched;
    $baseResult['truncated'] = $truncated;
    $baseResult['rpc_used'] = $publicLabel;
    $baseResult['status'] = ($truncated || $partialErr !== null) ? 'partial' : 'complete';
    $baseResult['error'] = $partialErr;
    return $baseResult;
}

/**
 * Coleta transferências USDC EVM via endpoint compatível Etherscan v1/v2 (Etherscan API v2 ou Blockscout v1).
 *
 * @param array<string,mixed> $baseResult
 * @param array<string,string> $extraQuery
 * @param array<string,mixed> $options
 * @return array<string,mixed>
 */
function grid402_decripto_fetch_evm_etherscan_compatible(
    array $baseResult,
    string $wallet,
    string $network,
    string $baseUrl,
    array $extraQuery,
    int $startTs,
    int $endTs,
    string $period,
    string $contract,
    array $options,
    float $deadlineTs,
    string $providerLabel,
    bool $isPublicBlockscout = false
): array {
    $pageLimit = max(1, (int) ($options['evm_page_limit'] ?? GRID402_DECRIPTO_EVM_PAGE_LIMIT));
    $maxPages = max(1, (int) ($options['evm_max_pages'] ?? GRID402_DECRIPTO_EVM_MAX_PAGES));
    $amp = chr(38);
    $transfers = [];
    $pagesFetched = 0;
    $truncated = false;
    $partialErr = null;

    for ($page = 1; $page <= $maxPages; $page++) {
        if (microtime(true) >= $deadlineTs) {
            $truncated = true;
            $baseResult['warnings'][] = "Orçamento de tempo excedido ao paginar {$network} ({$wallet}).";
            break;
        }

        $query = array_merge($extraQuery, [
            'module' => 'account',
            'action' => 'tokentx',
            'contractaddress' => $contract,
            'address' => $wallet,
            'page' => (string) $page,
            'offset' => (string) $pageLimit,
            'sort' => 'asc',
        ]);
        $url = $baseUrl . '?' . http_build_query($query, '', $amp);

        $res = grid402_decripto_http_get($url, 6);
        $pagesFetched++;
        if (empty($res['ok'])) {
            $httpStatus = (int) ($res['status'] ?? 0);
            $errMsg = (string) ($res['error'] ?? ('HTTP ' . $httpStatus));
            if (isset($extraQuery['apikey']) && $extraQuery['apikey'] !== '') {
                $errMsg = str_replace([$extraQuery['apikey'], rawurlencode($extraQuery['apikey'])], '***', $errMsg);
            }
            if ($isPublicBlockscout && $httpStatus === 403) {
                $errMsg = "HTTP 403 (WAF/bloqueio no explorer público). Configure GRID402_BLOCKSCOUT_API_KEY (gratuito em dev.blockscout.com), GRID402_ALCHEMY_API_KEY ou GRID402_ETHERSCAN_API_KEY no .env.";
            }
            if ($page === 1) {
                $baseResult['status'] = 'unavailable';
                $baseResult['pages_fetched'] = $pagesFetched;
                $baseResult['rpc_used'] = $providerLabel;
                $baseResult['error'] = "Falha na fonte EVM ({$network}): {$errMsg}";
                $baseResult['warnings'][] = $baseResult['error'];
                return $baseResult;
            }
            $partialErr = "Paginação EVM ({$network}) interrompida na página {$page}: {$errMsg}";
            $baseResult['warnings'][] = $partialErr;
            break;
        }

        $decoded = json_decode((string) $res['body'], true);
        if (!is_array($decoded)) {
            $errMsg = "Resposta JSON inválida da fonte EVM ({$network}).";
            if ($page === 1) {
                $baseResult['status'] = 'unavailable';
                $baseResult['pages_fetched'] = $pagesFetched;
                $baseResult['rpc_used'] = $providerLabel;
                $baseResult['error'] = $errMsg;
                $baseResult['warnings'][] = $errMsg;
                return $baseResult;
            }
            $partialErr = $errMsg;
            $baseResult['warnings'][] = $errMsg;
            break;
        }

        $items = $decoded['result'] ?? null;
        $apiStatus = (string) ($decoded['status'] ?? '');
        $apiMessage = (string) ($decoded['message'] ?? '');

        if (!is_array($items)) {
            $isEmptyNoTx = ($apiStatus === '0' && stripos($apiMessage, 'no transactions') !== false);
            if ($isEmptyNoTx) {
                break;
            }
            $detail = is_string($items) && $items !== '' ? $items : $apiMessage;
            $errMsg = "Erro retornado pela fonte EVM ({$network}): " . ($detail !== '' ? $detail : 'resposta inesperada');
            if ($page === 1) {
                $baseResult['status'] = 'unavailable';
                $baseResult['pages_fetched'] = $pagesFetched;
                $baseResult['rpc_used'] = $providerLabel;
                $baseResult['error'] = $errMsg;
                $baseResult['warnings'][] = $errMsg;
                return $baseResult;
            }
            $partialErr = $errMsg;
            $baseResult['warnings'][] = $errMsg;
            break;
        }

        if (count($items) === 0) {
            break;
        }

        $lastTsInPage = 0;
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $ts = (int) ($item['timeStamp'] ?? 0);
            if ($ts > $lastTsInPage) {
                $lastTsInPage = $ts;
            }
            if ($ts < $startTs || $ts >= $endTs) {
                continue;
            }
            $decimals = (int) ($item['tokenDecimal'] ?? 6);
            $amount = round(grid402_decripto_parse_evm_raw_amount((string) ($item['value'] ?? '0'), $decimals), 6);
            if ($amount <= 0) {
                continue;
            }
            $entry = [
                'tx_hash' => (string) ($item['hash'] ?? ''),
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $ts),
                'network' => $network,
                'from' => strtolower((string) ($item['from'] ?? '')),
                'to' => strtolower((string) ($item['to'] ?? '')),
                'amount_usdc' => $amount,
            ];
            if (isset($item['logIndex']) && $item['logIndex'] !== '') {
                $entry['log_index'] = (string) $item['logIndex'];
            }
            $transfers[] = $entry;
        }

        if (count($items) < $pageLimit || ($lastTsInPage > 0 && $lastTsInPage >= $endTs)) {
            break;
        }

        if ($page === $maxPages) {
            $truncated = true;
            $baseResult['warnings'][] = "Limite de {$maxPages} páginas ({$pageLimit} registros/página) atingido em {$network} antes de cobrir o fim de {$period}.";
        }
    }

    $baseResult['transfers'] = $transfers;
    $baseResult['pages_fetched'] = $pagesFetched;
    $baseResult['truncated'] = $truncated;
    $baseResult['rpc_used'] = $providerLabel;
    $baseResult['status'] = ($truncated || $partialErr !== null) ? 'partial' : 'complete';
    $baseResult['error'] = $partialErr;
    return $baseResult;
}

/**
 * Consulta transferências USDC com status explícito de cobertura/falha por carteira e rede.
 * Suporta provedor injetável em testes via $GLOBALS['grid402_decripto_transfers_provider'].
 *
 * @param array<string,mixed> $options
 * @return array{
 *   status:string,
 *   network:string,
 *   wallet:string,
 *   transfers:array<int,array<string,mixed>>,
 *   signatures_scanned:int,
 *   transactions_fetched:int,
 *   failed_transactions:int,
 *   pages_fetched:int,
 *   truncated:bool,
 *   token_accounts_checked:int,
 *   rpc_used:?string,
 *   error:?string,
 *   warnings:array<int,string>
 * }
 */
function grid402_decripto_fetch_usdc_transfers_detailed(
    string $wallet,
    string $network,
    string $period,
    array $options = []
): array {
    $baseResult = [
        'status' => 'complete',
        'network' => $network,
        'wallet' => $wallet,
        'transfers' => [],
        'signatures_scanned' => 0,
        'transactions_fetched' => 0,
        'failed_transactions' => 0,
        'pages_fetched' => 0,
        'truncated' => false,
        'token_accounts_checked' => 0,
        'rpc_used' => null,
        'error' => null,
        'warnings' => [],
    ];

    $provider = $GLOBALS['grid402_decripto_transfers_provider'] ?? null;
    if (is_callable($provider)) {
        $provided = $provider($wallet, $network, $period);
        if (is_array($provided) && isset($provided['status']) && is_string($provided['status'])) {
            return array_merge($baseResult, $provided, [
                'network' => $network,
                'wallet' => $wallet,
                'transfers' => is_array($provided['transfers'] ?? null) ? $provided['transfers'] : [],
                'warnings' => is_array($provided['warnings'] ?? null) ? $provided['warnings'] : [],
            ]);
        }
        $baseResult['transfers'] = is_array($provided) ? $provided : [];
        return $baseResult;
    }

    $tzBrt = new DateTimeZone('America/Sao_Paulo');
    $startDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', "{$period}-01 00:00:00", $tzBrt);
    if (!$startDt) {
        $baseResult['status'] = 'unavailable';
        $baseResult['error'] = "Período inválido para coleta: {$period}";
        return $baseResult;
    }
    $endDt = $startDt->modify('first day of next month');
    $startTs = $startDt->getTimestamp();
    $endTs = $endDt->getTimestamp();
    $deadlineTs = isset($options['deadline_ts']) ? (float) $options['deadline_ts'] : (microtime(true) + GRID402_DECRIPTO_TIME_BUDGET_SEC);

    // Contratos oficiais USDC e metadados por rede EVM
    $evmMeta = [
        'base' => [
            'contract' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
            'chain_id' => 8453,
            'blockscout_v1' => 'https://base.blockscout.com/api',
        ],
        'polygon' => [
            'contract' => '0x3c499c542cEF5E3811e1192ce70d8cC03d5c3359',
            'chain_id' => 137,
            'blockscout_v1' => 'https://polygon.blockscout.com/api',
        ],
        'arbitrum' => [
            'contract' => '0xaf88d065e77c8cC2239327C5EDb3A432268e5831',
            'chain_id' => 42161,
            'blockscout_v1' => 'https://arbitrum.blockscout.com/api',
        ],
    ];

    if (isset($evmMeta[$network])) {
        $contract = $evmMeta[$network]['contract'];
        $chainId = (int) $evmMeta[$network]['chain_id'];
        $blockscoutV1 = $evmMeta[$network]['blockscout_v1'];

        $alchemyKey = grid402_decripto_get_evm_api_key('GRID402_ALCHEMY_API_KEY', $options, 'alchemy_api_key');
        $blockscoutKey = grid402_decripto_get_evm_api_key('GRID402_BLOCKSCOUT_API_KEY', $options, 'blockscout_api_key');
        $etherscanKey = grid402_decripto_get_evm_api_key('GRID402_ETHERSCAN_API_KEY', $options, 'etherscan_api_key');

        $attempts = [];
        if ($alchemyKey !== '') {
            $attempts[] = static fn (array $seed): array => grid402_decripto_fetch_evm_alchemy(
                $seed, $wallet, $network, $startTs, $endTs, $period, $contract, $alchemyKey, $options, $deadlineTs
            );
        }
        if ($blockscoutKey !== '') {
            $attempts[] = static fn (array $seed): array => grid402_decripto_fetch_evm_blockscout_v2(
                $seed, $wallet, $network, $chainId, $startTs, $endTs, $period, $contract, $blockscoutKey, $options, $deadlineTs
            );
        }
        if ($etherscanKey !== '') {
            $attempts[] = static fn (array $seed): array => grid402_decripto_fetch_evm_etherscan_compatible(
                $seed,
                $wallet,
                $network,
                'https://api.etherscan.io/v2/api',
                ['chainid' => (string) $chainId, 'apikey' => $etherscanKey],
                $startTs,
                $endTs,
                $period,
                $contract,
                $options,
                $deadlineTs,
                "https://api.etherscan.io/v2/api?chainid={$chainId}",
                false
            );
        }
        // Fallback público sem chave (UA honesto; nunca mascara HTTP 403 como vazio)
        $attempts[] = static fn (array $seed): array => grid402_decripto_fetch_evm_etherscan_compatible(
            $seed,
            $wallet,
            $network,
            $blockscoutV1,
            [],
            $startTs,
            $endTs,
            $period,
            $contract,
            $options,
            $deadlineTs,
            $blockscoutV1,
            true
        );

        $accumWarnings = [];
        $lastAttempt = $baseResult;
        foreach ($attempts as $runner) {
            $res = $runner($baseResult);
            if (($res['status'] ?? 'unavailable') !== 'unavailable') {
                if (count($accumWarnings) > 0) {
                    $res['warnings'] = array_values(array_unique(array_merge($accumWarnings, $res['warnings'] ?? [])));
                }
                return $res;
            }
            $lastAttempt = $res;
            foreach (($res['warnings'] ?? []) as $w) {
                if (is_string($w) && $w !== '') {
                    $accumWarnings[] = $w;
                }
            }
        }

        $lastAttempt['warnings'] = array_values(array_unique($accumWarnings));
        return $lastAttempt;
    }

    // Solana: descobre ATAs SPL USDC, pagina getSignaturesForAddress com cursor `before` e audita erros RPC/truncamento
    if ($network === 'solana') {
        $rpcs = grid402_decripto_get_solana_rpcs(isset($options['solana_rpcs']) && is_array($options['solana_rpcs']) ? $options['solana_rpcs'] : null);
        $usdcMint = GRID402_DECRIPTO_SOLANA_USDC_MINT;
        $pageLimit = min(1000, max(1, (int) ($options['solana_page_limit'] ?? GRID402_DECRIPTO_SOLANA_PAGE_LIMIT)));
        $maxSignatures = max(1, (int) ($options['solana_max_signatures'] ?? GRID402_DECRIPTO_SOLANA_MAX_SIGNATURES));
        $maxTxDetails = max(1, (int) ($options['solana_max_tx_details'] ?? GRID402_DECRIPTO_SOLANA_MAX_TX_DETAILS));

        // 1. Descobre contas SPL USDC (ATAs) da carteira para capturar também recebimentos onde o owner não é signer
        $atasRes = grid402_decripto_solana_rpc_call(
            'getTokenAccountsByOwner',
            [$wallet, ['mint' => $usdcMint], ['encoding' => 'jsonParsed']],
            $rpcs,
            6
        );
        if (empty($atasRes['ok']) || !is_array($atasRes['result'] ?? null)) {
            $errMsg = (string) ($atasRes['error'] ?? 'Falha ao consultar contas SPL USDC na Solana.');
            $baseResult['status'] = 'unavailable';
            $baseResult['error'] = $errMsg;
            $baseResult['warnings'][] = "Solana indisponível para {$wallet}: {$errMsg}";
            return $baseResult;
        }

        $baseResult['rpc_used'] = (string) ($atasRes['rpc'] ?? '');
        $ataValues = $atasRes['result']['value'] ?? [];
        $scanAddresses = [];
        if (is_array($ataValues)) {
            foreach ($ataValues as $ataItem) {
                $pubkey = is_array($ataItem) ? trim((string) ($ataItem['pubkey'] ?? '')) : '';
                if ($pubkey !== '' && !in_array($pubkey, $scanAddresses, true)) {
                    $scanAddresses[] = $pubkey;
                }
            }
        }
        $baseResult['token_accounts_checked'] = count($scanAddresses);

        if (count($scanAddresses) > 0) {
            $baseResult['warnings'][] = 'Cobertura Solana baseada em contas SPL USDC ativas (ATAs); contas encerradas antes da consulta podem exigir indexador histórico.';
        } else {
            // Fallback transparente: varre o endereço principal caso não haja ATA ativa no momento
            $scanAddresses[] = $wallet;
            $baseResult['warnings'][] = 'Nenhuma ATA SPL USDC ativa encontrada no momento; realizada verificação no endereço principal Solana.';
        }

        // 2. Paginação com cursor `before` até sair da janela do período ou atingir limite explícito
        $candidateSigs = [];
        $signaturesScanned = 0;
        $pagesFetched = 0;
        $truncated = false;
        $partialErr = null;
        $anySigPageSucceeded = false;

        foreach ($scanAddresses as $scanAddr) {
            $before = null;
            $reachedBeforePeriod = false;

            while (true) {
                if (microtime(true) >= $deadlineTs) {
                    $truncated = true;
                    $baseResult['warnings'][] = "Orçamento de tempo excedido durante paginação Solana para {$wallet}.";
                    break 2;
                }
                if ($signaturesScanned >= $maxSignatures) {
                    $truncated = true;
                    $baseResult['warnings'][] = "Limite de {$maxSignatures} assinaturas Solana atingido antes de cobrir todo o período {$period}.";
                    break 2;
                }

                $remainingBudget = $maxSignatures - $signaturesScanned;
                $fetchLimit = min($pageLimit, max(1, $remainingBudget));
                $rpcParams = ['limit' => $fetchLimit];
                if ($before !== null && $before !== '') {
                    $rpcParams['before'] = $before;
                }

                $sigRes = grid402_decripto_solana_rpc_call(
                    'getSignaturesForAddress',
                    [$scanAddr, $rpcParams],
                    $rpcs,
                    6
                );
                $pagesFetched++;

                if (empty($sigRes['ok']) || !is_array($sigRes['result'] ?? null)) {
                    $errMsg = (string) ($sigRes['error'] ?? 'Falha em getSignaturesForAddress.');
                    if (!$anySigPageSucceeded && count($candidateSigs) === 0) {
                        $baseResult['status'] = 'unavailable';
                        $baseResult['pages_fetched'] = $pagesFetched;
                        $baseResult['signatures_scanned'] = $signaturesScanned;
                        $baseResult['error'] = $errMsg;
                        $baseResult['warnings'][] = "Solana indisponível para {$wallet}: {$errMsg}";
                        return $baseResult;
                    }
                    $partialErr = "Paginação Solana interrompida: {$errMsg}";
                    $baseResult['warnings'][] = $partialErr;
                    break;
                }

                $anySigPageSucceeded = true;
                $baseResult['rpc_used'] = (string) ($sigRes['rpc'] ?? $baseResult['rpc_used']);
                $sigs = $sigRes['result'];
                if (count($sigs) === 0) {
                    break;
                }

                $lastSig = '';
                foreach ($sigs as $sigInfo) {
                    if (!is_array($sigInfo)) {
                        continue;
                    }
                    $signaturesScanned++;
                    $signature = (string) ($sigInfo['signature'] ?? '');
                    if ($signature !== '') {
                        $lastSig = $signature;
                    }
                    $blockTime = isset($sigInfo['blockTime']) && is_numeric($sigInfo['blockTime']) ? (int) $sigInfo['blockTime'] : 0;
                    if ($blockTime > 0 && $blockTime < $startTs) {
                        $reachedBeforePeriod = true;
                        break;
                    }
                    if ($blockTime === 0) {
                        $partialErr = $partialErr ?? 'Assinatura Solana retornada sem blockTime; verificação temporal parcial.';
                        $baseResult['warnings'][] = "Assinatura Solana sem blockTime ignorada com alerta: {$signature}";
                        continue;
                    }
                    if ($blockTime >= $endTs || !empty($sigInfo['err'])) {
                        continue;
                    }
                    if ($signature !== '' && !isset($candidateSigs[$signature])) {
                        $candidateSigs[$signature] = $blockTime;
                    }
                }

                if ($reachedBeforePeriod || count($sigs) < $fetchLimit) {
                    break;
                }
                if ($lastSig === '' || $lastSig === $before) {
                    $partialErr = $partialErr ?? 'Cursor de paginação Solana não avançou; coleta interrompida como parcial.';
                    $baseResult['warnings'][] = $partialErr;
                    break;
                }
                if ($signaturesScanned >= $maxSignatures) {
                    $truncated = true;
                    $baseResult['warnings'][] = "Limite de {$maxSignatures} assinaturas Solana atingido antes de cobrir todo o período {$period}.";
                    break 2;
                }
                $before = $lastSig;
            }
        }

        // 3. Busca detalhes apenas das assinaturas dentro do período, com teto e contagem explícita de falhas
        $transfers = [];
        $txFetched = 0;
        $failedTxs = 0;

        foreach ($candidateSigs as $signature => $blockTime) {
            if ($txFetched >= $maxTxDetails) {
                $truncated = true;
                $skipped = count($candidateSigs) - $txFetched;
                $baseResult['warnings'][] = "Limite de {$maxTxDetails} transações detalhadas Solana atingido ({$skipped} assinaturas do período não verificadas).";
                break;
            }
            if (microtime(true) >= $deadlineTs) {
                $truncated = true;
                $skipped = count($candidateSigs) - $txFetched;
                $baseResult['warnings'][] = "Orçamento de tempo excedido ao detalhar transações Solana ({$skipped} assinaturas restantes).";
                break;
            }

            $txFetched++;
            $txRes = grid402_decripto_solana_rpc_call(
                'getTransaction',
                [$signature, ['encoding' => 'jsonParsed', 'maxSupportedTransactionVersion' => 0]],
                $rpcs,
                6
            );
            if (empty($txRes['ok'])) {
                $failedTxs++;
                $baseResult['warnings'][] = "Falha ao obter transação Solana {$signature}: " . (string) ($txRes['error'] ?? 'erro desconhecido');
                continue;
            }

            $txResult = $txRes['result'] ?? null;
            $meta = is_array($txResult) ? ($txResult['meta'] ?? null) : null;
            if (!is_array($txResult) || !is_array($meta)) {
                $failedTxs++;
                $baseResult['warnings'][] = "Transação Solana {$signature} indisponível ou sem metadados no RPC.";
                continue;
            }

            $usdcDecimals = 6;
            $preMap = [];
            foreach (($meta['preTokenBalances'] ?? []) as $tb) {
                if (is_array($tb) && ($tb['mint'] ?? '') === $usdcMint && ($tb['owner'] ?? '') === $wallet) {
                    $idx = (int) ($tb['accountIndex'] ?? -1);
                    $uiAmount = is_array($tb['uiTokenAmount'] ?? null) ? $tb['uiTokenAmount'] : [];
                    if (isset($uiAmount['decimals']) && is_numeric($uiAmount['decimals'])) {
                        $usdcDecimals = max(0, (int) $uiAmount['decimals']);
                    }
                    $preMap[$idx] = grid402_decripto_parse_spl_raw_amount($uiAmount, $usdcDecimals);
                }
            }
            $seenIdx = [];
            $deltaRaw = 0;
            foreach (($meta['postTokenBalances'] ?? []) as $tb) {
                if (is_array($tb) && ($tb['mint'] ?? '') === $usdcMint && ($tb['owner'] ?? '') === $wallet) {
                    $idx = (int) ($tb['accountIndex'] ?? -1);
                    $seenIdx[$idx] = true;
                    $uiAmount = is_array($tb['uiTokenAmount'] ?? null) ? $tb['uiTokenAmount'] : [];
                    if (isset($uiAmount['decimals']) && is_numeric($uiAmount['decimals'])) {
                        $usdcDecimals = max(0, (int) $uiAmount['decimals']);
                    }
                    $postRaw = grid402_decripto_parse_spl_raw_amount($uiAmount, $usdcDecimals);
                    $preRaw = $preMap[$idx] ?? 0;
                    $deltaRaw += ($postRaw - $preRaw);
                }
            }
            // Inclui eventuais contas fechadas presentes apenas em preTokenBalances
            foreach ($preMap as $idx => $preRaw) {
                if (!isset($seenIdx[$idx])) {
                    $deltaRaw -= $preRaw;
                }
            }

            if ($deltaRaw === 0) {
                continue;
            }
            $absAmount = round(abs($deltaRaw) / (10 ** $usdcDecimals), 6);
            if ($absAmount <= 0) {
                continue;
            }

            $ownerMap = grid402_decripto_build_solana_token_owner_map($txResult, $usdcMint);
            $counterparty = grid402_decripto_extract_solana_counterparty($txResult, $wallet, $usdcMint, $deltaRaw, $ownerMap);

            $fromAddr = $deltaRaw >= 0
                ? ($counterparty['from'] ?? 'solana_counterparty')
                : $wallet;
            $toAddr = $deltaRaw >= 0
                ? $wallet
                : ($counterparty['to'] ?? 'solana_counterparty');

            $transfers[] = [
                'tx_hash' => $signature,
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $blockTime),
                'network' => 'solana',
                'from' => $fromAddr,
                'to' => $toAddr,
                'amount_usdc' => $absAmount,
            ];
        }

        $baseResult['transfers'] = $transfers;
        $baseResult['signatures_scanned'] = $signaturesScanned;
        $baseResult['transactions_fetched'] = $txFetched;
        $baseResult['failed_transactions'] = $failedTxs;
        $baseResult['pages_fetched'] = $pagesFetched;
        $baseResult['truncated'] = $truncated;
        $baseResult['warnings'] = array_values(array_unique($baseResult['warnings']));
        $baseResult['status'] = ($truncated || $failedTxs > 0 || $partialErr !== null) ? 'partial' : 'complete';
        $baseResult['error'] = $partialErr;
        return $baseResult;
    }

    $baseResult['status'] = 'unavailable';
    $baseResult['error'] = "Rede não suportada: {$network}";
    return $baseResult;
}

/**
 * Wrapper retrocompatível que retorna apenas a lista de transferências USDC.
 *
 * @return array<int,array{tx_hash:string,timestamp:string,network:string,from:string,to:string,amount_usdc:float}>
 */
function grid402_decripto_fetch_usdc_transfers(string $wallet, string $network, string $period): array {
    $detailed = grid402_decripto_fetch_usdc_transfers_detailed($wallet, $network, $period);
    return $detailed['transfers'];
}

/**
 * Gera exportação CSV compatível com conferência no e-CAC.
 *
 * @param array<int,array<string,mixed>> $operations
 */
function grid402_decripto_build_csv(array $operations): string {
    $lines = ['data_hora;rede;tipo;tx_hash;origem;destino;valor_usdc;cotacao_usd_brl;fonte_cotacao;valor_brl'];
    foreach ($operations as $op) {
        $lines[] = implode(';', [
            (string) $op['timestamp'],
            (string) $op['network'],
            (string) $op['classification'],
            (string) $op['tx_hash'],
            (string) $op['from'],
            (string) $op['to'],
            number_format((float) $op['amount_usdc'], 6, '.', ''),
            number_format((float) $op['usd_brl_rate'], 4, '.', ''),
            (string) $op['rate_source'],
            number_format((float) $op['amount_brl'], 2, '.', ''),
        ]);
    }
    return implode("\n", $lines);
}

/**
 * Combina dois status de cobertura segundo a severidade: complete < partial < unavailable.
 */
function grid402_decripto_merge_coverage_status(string $current, string $next): string {
    $rank = ['complete' => 0, 'partial' => 1, 'unavailable' => 2];
    $c = $rank[$current] ?? 2;
    $n = $rank[$next] ?? 2;
    if ($c === 0 && $n === 0) {
        return 'complete';
    }
    if ($c === 2 && $n === 2) {
        return 'unavailable';
    }
    return 'partial';
}

/**
 * Executa a consolidação DeCripto completa de forma stateless (Zero-DB).
 *
 * @param array<string,mixed> $options
 * @return array{ok:bool,status:int,error?:string,network_status?:array<string,mixed>,warnings?:array<int,string>,data?:array<string,mixed>}
 */
function grid402_decripto_consolidate(array $input, array $options = []): array {
    $validation = grid402_decripto_validate_input($input);
    if (!$validation['ok']) {
        return [
            'ok' => false,
            'status' => 400,
            'code' => 400,
            'error' => $validation['error'],
        ];
    }

    $params = $validation['data'];
    $wallets = $params['wallets'];
    $walletTypes = $params['wallet_types'];
    $period = $params['period'];
    $profile = $params['profile'];
    $networks = $params['networks'];
    $deadlineTs = isset($options['deadline_ts']) ? (float) $options['deadline_ts'] : (microtime(true) + GRID402_DECRIPTO_TIME_BUDGET_SEC);
    $options['deadline_ts'] = $deadlineTs;

    $seenTx = [];
    $rawOperations = [];
    $warnings = [];
    $networkStatus = [];
    $totalChecks = 0;
    $unavailableChecks = 0;
    $completeChecks = 0;

    foreach ($wallets as $wallet) {
        $wType = $walletTypes[$wallet];
        foreach ($networks as $network) {
            if ($wType === 'evm' && $network === 'solana') {
                continue;
            }
            if ($wType === 'solana' && $network !== 'solana') {
                continue;
            }

            $totalChecks++;
            $fetch = grid402_decripto_fetch_usdc_transfers_detailed($wallet, $network, $period, $options);
            $checkStatus = (string) ($fetch['status'] ?? 'unavailable');

            if ($checkStatus === 'unavailable') {
                $unavailableChecks++;
            } elseif ($checkStatus === 'complete') {
                $completeChecks++;
            }

            if (!isset($networkStatus[$network])) {
                $networkStatus[$network] = [
                    'status' => $checkStatus,
                    'signatures_scanned' => 0,
                    'transactions_fetched' => 0,
                    'failed_transactions' => 0,
                    'pages_fetched' => 0,
                    'truncated' => false,
                    'wallets_checked' => 0,
                    'error' => null,
                ];
            } else {
                $networkStatus[$network]['status'] = grid402_decripto_merge_coverage_status(
                    (string) $networkStatus[$network]['status'],
                    $checkStatus
                );
            }

            $networkStatus[$network]['signatures_scanned'] += (int) ($fetch['signatures_scanned'] ?? 0);
            $networkStatus[$network]['transactions_fetched'] += (int) ($fetch['transactions_fetched'] ?? 0);
            $networkStatus[$network]['failed_transactions'] += (int) ($fetch['failed_transactions'] ?? 0);
            $networkStatus[$network]['pages_fetched'] += (int) ($fetch['pages_fetched'] ?? 0);
            $networkStatus[$network]['truncated'] = $networkStatus[$network]['truncated'] || !empty($fetch['truncated']);
            $networkStatus[$network]['wallets_checked']++;
            if (!empty($fetch['error']) && $networkStatus[$network]['error'] === null) {
                $networkStatus[$network]['error'] = (string) $fetch['error'];
            }

            foreach (($fetch['warnings'] ?? []) as $w) {
                if (is_string($w) && $w !== '') {
                    $warnings[] = $w;
                }
            }

            foreach (($fetch['transfers'] ?? []) as $tx) {
                $txHash = (string) ($tx['tx_hash'] ?? '');
                $txFromRaw = (string) ($tx['from'] ?? '');
                $txToRaw = (string) ($tx['to'] ?? '');
                $txFrom = isset($walletTypes[strtolower($txFromRaw)]) && $walletTypes[strtolower($txFromRaw)] === 'evm'
                    ? strtolower($txFromRaw)
                    : $txFromRaw;
                $txTo = isset($walletTypes[strtolower($txToRaw)]) && $walletTypes[strtolower($txToRaw)] === 'evm'
                    ? strtolower($txToRaw)
                    : $txToRaw;
                $txAmt = number_format((float) ($tx['amount_usdc'] ?? 0), 6, '.', '');
                $logIdx = isset($tx['log_index']) ? (string) $tx['log_index'] : '';
                $dedupeKey = $logIdx !== ''
                    ? "{$network}:{$txHash}:{$logIdx}:{$txFrom}:{$txTo}:{$txAmt}"
                    : "{$network}:{$txHash}:{$txFrom}:{$txTo}:{$txAmt}";
                if (isset($seenTx[$dedupeKey])) {
                    continue;
                }
                $seenTx[$dedupeKey] = true;
                $rawOperations[] = $tx;
            }
        }
    }

    if ($totalChecks === 0) {
        return [
            'ok' => false,
            'status' => 400,
            'code' => 400,
            'error' => 'Nenhuma combinação válida entre os endereços de carteira e as redes informadas.',
        ];
    }

    if ($unavailableChecks === $totalChecks) {
        return [
            'ok' => false,
            'status' => 503,
            'code' => 503,
            'error' => 'Todas as fontes on-chain consultadas estão indisponíveis no momento; não é possível confirmar ausência de movimentações.',
            'network_status' => $networkStatus,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    $walletSet = array_flip($wallets);
    $operations = [];
    $totalUsd = 0.0;
    $totalBrl = 0.0;
    $selfTransferBrl = 0.0;
    $externalBrl = 0.0;

    foreach ($rawOperations as $tx) {
        $from = isset($walletTypes[strtolower((string) $tx['from'])]) ? strtolower((string) $tx['from']) : (string) $tx['from'];
        $to = isset($walletTypes[strtolower((string) $tx['to'])]) ? strtolower((string) $tx['to']) : (string) $tx['to'];

        $fromOwned = isset($walletSet[$from]);
        $toOwned = isset($walletSet[$to]);

        if ($fromOwned && $toOwned) {
            $classification = 'SELF_TRANSFER';
        } elseif ($toOwned) {
            $classification = 'IN';
        } else {
            $classification = 'OUT';
        }

        $dateYmd = substr((string) $tx['timestamp'], 0, 10);
        try {
            $ptax = grid402_decripto_fetch_ptax_for_date($dateYmd);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => 503,
                'code' => 503,
                'error' => $e->getMessage(),
                'network_status' => $networkStatus,
                'warnings' => array_values(array_unique($warnings)),
            ];
        }

        $amountUsd = (float) $tx['amount_usdc'];
        $amountBrl = round($amountUsd * $ptax['rate'], 2);

        $totalUsd += $amountUsd;
        $totalBrl += $amountBrl;
        if ($classification === 'SELF_TRANSFER') {
            $selfTransferBrl += $amountBrl;
        } else {
            $externalBrl += $amountBrl;
        }

        $operations[] = [
            'tx_hash' => (string) $tx['tx_hash'],
            'timestamp' => (string) $tx['timestamp'],
            'network' => (string) $tx['network'],
            'classification' => $classification,
            'from' => $from,
            'to' => $to,
            'amount_usdc' => round($amountUsd, 6),
            'usd_brl_rate' => $ptax['rate'],
            'rate_source' => $ptax['source'],
            'amount_brl' => $amountBrl,
        ];
    }

    $totalUsd = round($totalUsd, 6);
    $totalBrl = round($totalBrl, 2);
    $selfTransferBrl = round($selfTransferBrl, 2);
    $externalBrl = round($externalBrl, 2);

    $isComplete = ($completeChecks === $totalChecks);
    $coverageStatus = $isComplete ? 'complete' : 'partial';

    $nonPtaxSources = [];
    foreach ($operations as $opItem) {
        $src = (string) ($opItem['rate_source'] ?? '');
        if ($src !== '' && $src !== 'bcb_ptax') {
            $nonPtaxSources[$src] = true;
        }
    }
    if (count($nonPtaxSources) > 0) {
        $warnings[] = 'BCB PTAX indisponível para parte das datas; utilizada cotação alternativa (' . implode(', ', array_keys($nonPtaxSources)) . ') conforme registrado em operations[].rate_source.';
    }

    if ($selfTransferBrl > 0) {
        $warnings[] = 'Transferências SELF_TRANSFER estão incluídas em total_brl e discriminadas em summary.self_transfer_total_brl / summary.external_total_brl.';
    }

    // Nunca afirma dispensa (false) quando a coleta estiver truncada ou alguma fonte estiver indisponível
    $requiresReport = ($totalBrl > GRID402_DECRIPTO_THRESHOLD_BRL)
        ? true
        : ($isComplete ? false : null);

    return [
        'ok' => true,
        'status' => 200,
        'data' => [
            'normative_reference' => 'IN RFB 2.291/2025 (DeCripto)',
            'period' => $period,
            'profile' => $profile,
            'wallets' => $wallets,
            'networks' => $networks,
            'coverage_status' => $coverageStatus,
            'network_status' => $networkStatus,
            'warnings' => array_values(array_unique($warnings)),
            'summary' => [
                'operation_count' => count($operations),
                'total_usd' => $totalUsd,
                'total_brl' => $totalBrl,
                'external_total_brl' => $externalBrl,
                'self_transfer_total_brl' => $selfTransferBrl,
                'threshold_brl' => GRID402_DECRIPTO_THRESHOLD_BRL,
                'is_complete' => $isComplete,
                'coverage_status' => $coverageStatus,
                'requires_decripto_report' => $requiresReport,
            ],
            'operations' => $operations,
            'csv_export' => grid402_decripto_build_csv($operations),
        ],
    ];
}
