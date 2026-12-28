<?php
/**
 * Grid402 // Serviço de Consolidação DeCripto (IN RFB nº 2.291/2025)
 * Consolida movimentações USDC (Base, Polygon, Arbitrum e Solana) em um período YYYY-MM,
 * converte para BRL via PTAX oficial do Banco Central do Brasil (com fallback),
 * verifica o teto mensal de R$ 35.000 e gera exportação CSV/TXT para conferência no e-CAC.
 * Arquitetura 100% stateless (Zero-DB).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';

const GRID402_DECRIPTO_THRESHOLD_BRL = 35000.0;
const GRID402_DECRIPTO_SUPPORTED_NETWORKS = ['base', 'polygon', 'arbitrum', 'solana'];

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
    if (isset($memoryCache[$dateYmd])) {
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

    // Fallback: cotação de mercado (AwesomeAPI)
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

    throw new RuntimeException("Falha ao obter cotação USD/BRL (BCB PTAX e fallback indisponíveis) para {$dateYmd}.");
}

/**
 * Consulta transferências USDC de uma carteira em uma rede no período YYYY-MM.
 * Suporta provedor injetável em testes via $GLOBALS['grid402_decripto_transfers_provider'].
 *
 * @return array<int,array{tx_hash:string,timestamp:string,network:string,from:string,to:string,amount_usdc:float}>
 */
function grid402_decripto_fetch_usdc_transfers(string $wallet, string $network, string $period): array {
    $provider = $GLOBALS['grid402_decripto_transfers_provider'] ?? null;
    if (is_callable($provider)) {
        return $provider($wallet, $network, $period);
    }

    $tzBrt = new DateTimeZone('America/Sao_Paulo');
    $startDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', "{$period}-01 00:00:00", $tzBrt);
    if (!$startDt) {
        return [];
    }
    $endDt = $startDt->modify('first day of next month');
    $startTs = $startDt->getTimestamp();
    $endTs = $endDt->getTimestamp();

    // Contratos oficiais USDC por rede EVM
    $evmContracts = [
        'base' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'polygon' => '0x3c499c542cEF5E3811e1192ce70d8cC03d5c3359',
        'arbitrum' => '0xaf88d065e77c8cC2239327C5EDb3A432268e5831',
    ];
    $blockscoutBases = [
        'base' => 'https://base.blockscout.com/api',
        'polygon' => 'https://polygon.blockscout.com/api',
        'arbitrum' => 'https://arbitrum.blockscout.com/api',
    ];

    if (isset($evmContracts[$network], $blockscoutBases[$network])) {
        $amp = chr(38);
        $url = $blockscoutBases[$network]
            . "?module=account{$amp}action=tokentx"
            . "{$amp}contractaddress=" . urlencode($evmContracts[$network])
            . "{$amp}address=" . urlencode($wallet)
            . "{$amp}sort=asc";

        $res = grid402_decripto_http_get($url, 6);
        if (!$res['ok']) {
            return [];
        }
        $decoded = json_decode($res['body'], true);
        $items = $decoded['result'] ?? [];
        if (!is_array($items)) {
            return [];
        }

        $transfers = [];
        foreach ($items as $item) {
            $ts = (int) ($item['timeStamp'] ?? 0);
            if ($ts < $startTs || $ts >= $endTs) {
                continue;
            }
            $decimals = (int) ($item['tokenDecimal'] ?? 6);
            $rawVal = (float) ($item['value'] ?? 0);
            $amount = $rawVal / (10 ** $decimals);
            if ($amount <= 0) {
                continue;
            }
            $transfers[] = [
                'tx_hash' => (string) ($item['hash'] ?? ''),
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $ts),
                'network' => $network,
                'from' => strtolower((string) ($item['from'] ?? '')),
                'to' => strtolower((string) ($item['to'] ?? '')),
                'amount_usdc' => round($amount, 6),
            ];
        }
        return $transfers;
    }

    // Solana: consulta assinaturas recentes via JSON-RPC e extrai variações de saldo SPL USDC
    if ($network === 'solana') {
        $rpcUrl = (string) (getenv('GRID402_SOLANA_RPC_URL') ?: 'https://api.mainnet-beta.solana.com');
        $usdcMint = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';
        $sigRes = grid402_decripto_http_post_json($rpcUrl, [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'getSignaturesForAddress',
            'params' => [$wallet, ['limit' => 50]],
        ]);
        if (!$sigRes['ok']) {
            return [];
        }
        $sigDecoded = json_decode($sigRes['body'], true);
        $sigs = $sigDecoded['result'] ?? [];
        if (!is_array($sigs)) {
            return [];
        }

        $transfers = [];
        foreach ($sigs as $sigInfo) {
            $blockTime = (int) ($sigInfo['blockTime'] ?? 0);
            if ($blockTime < $startTs || $blockTime >= $endTs || !empty($sigInfo['err'])) {
                continue;
            }
            $signature = (string) ($sigInfo['signature'] ?? '');
            if ($signature === '') {
                continue;
            }
            $txRes = grid402_decripto_http_post_json($rpcUrl, [
                'jsonrpc' => '2.0',
                'id' => 2,
                'method' => 'getTransaction',
                'params' => [$signature, ['encoding' => 'jsonParsed', 'maxSupportedTransactionVersion' => 0]],
            ]);
            if (!$txRes['ok']) {
                continue;
            }
            $txDecoded = json_decode($txRes['body'], true);
            $meta = $txDecoded['result']['meta'] ?? null;
            if (!is_array($meta)) {
                continue;
            }

            $preMap = [];
            foreach (($meta['preTokenBalances'] ?? []) as $tb) {
                if (($tb['mint'] ?? '') === $usdcMint && ($tb['owner'] ?? '') === $wallet) {
                    $preMap[(int) ($tb['accountIndex'] ?? -1)] = (float) ($tb['uiTokenAmount']['uiAmount'] ?? 0);
                }
            }
            $delta = 0.0;
            foreach (($meta['postTokenBalances'] ?? []) as $tb) {
                if (($tb['mint'] ?? '') === $usdcMint && ($tb['owner'] ?? '') === $wallet) {
                    $idx = (int) ($tb['accountIndex'] ?? -1);
                    $postVal = (float) ($tb['uiTokenAmount']['uiAmount'] ?? 0);
                    $preVal = $preMap[$idx] ?? 0.0;
                    $delta += ($postVal - $preVal);
                }
            }
            $absAmount = round(abs($delta), 6);
            if ($absAmount <= 0) {
                continue;
            }

            $transfers[] = [
                'tx_hash' => $signature,
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $blockTime),
                'network' => 'solana',
                'from' => $delta >= 0 ? 'solana_counterparty' : $wallet,
                'to' => $delta >= 0 ? $wallet : 'solana_counterparty',
                'amount_usdc' => $absAmount,
            ];
        }
        return $transfers;
    }

    return [];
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
 * Executa a consolidação DeCripto completa de forma stateless (Zero-DB).
 *
 * @return array{ok:bool,status:int,error?:string,data?:array<string,mixed>}
 */
function grid402_decripto_consolidate(array $input): array {
    $validation = grid402_decripto_validate_input($input);
    if (!$validation['ok']) {
        return [
            'ok' => false,
            'status' => 400,
            'error' => $validation['error'],
        ];
    }

    $params = $validation['data'];
    $wallets = $params['wallets'];
    $walletTypes = $params['wallet_types'];
    $period = $params['period'];
    $profile = $params['profile'];
    $networks = $params['networks'];

    $seenTx = [];
    $rawOperations = [];

    foreach ($wallets as $wallet) {
        $wType = $walletTypes[$wallet];
        foreach ($networks as $network) {
            if ($wType === 'evm' && $network === 'solana') {
                continue;
            }
            if ($wType === 'solana' && $network !== 'solana') {
                continue;
            }
            $transfers = grid402_decripto_fetch_usdc_transfers($wallet, $network, $period);
            foreach ($transfers as $tx) {
                $dedupeKey = $network . ':' . ($tx['tx_hash'] ?? '');
                if (isset($seenTx[$dedupeKey])) {
                    continue;
                }
                $seenTx[$dedupeKey] = true;
                $rawOperations[] = $tx;
            }
        }
    }

    $walletSet = array_flip($wallets);
    $operations = [];
    $totalUsd = 0.0;
    $totalBrl = 0.0;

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
        $ptax = grid402_decripto_fetch_ptax_for_date($dateYmd);
        $amountUsd = (float) $tx['amount_usdc'];
        $amountBrl = round($amountUsd * $ptax['rate'], 2);

        $totalUsd += $amountUsd;
        $totalBrl += $amountBrl;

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

    return [
        'ok' => true,
        'status' => 200,
        'data' => [
            'normative_reference' => 'IN RFB 2.291/2025 (DeCripto)',
            'period' => $period,
            'profile' => $profile,
            'wallets' => $wallets,
            'networks' => $networks,
            'summary' => [
                'operation_count' => count($operations),
                'total_usd' => $totalUsd,
                'total_brl' => $totalBrl,
                'threshold_brl' => GRID402_DECRIPTO_THRESHOLD_BRL,
                'requires_decripto_report' => ($totalBrl > GRID402_DECRIPTO_THRESHOLD_BRL),
            ],
            'operations' => $operations,
            'csv_export' => grid402_decripto_build_csv($operations),
        ],
    ];
}
