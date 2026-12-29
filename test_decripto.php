<?php
/**
 * Testes automatizados para o módulo DeCripto (cobertura, paginação Solana/EVM, fail-closed e roteamento)
 */

declare(strict_types=1);

require_once __DIR__ . '/public_html/services/decripto.php';

$passed = 0;

function assert_true(bool $cond, string $msg): void {
    global $passed;
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    $passed++;
}

$wEvm = '0x1111111111111111111111111111111111111111';
$wSol = '9xQeWvG816bUx9EPjHmaT23yvVM2ZWbrrpZb9PusVFin';
$wSol2 = '7xQeWvG816bUx9EPjHmaT23yvVM2ZWbrrpZb9PusVFin';
$solAta = '5xQeWvG816bUx9EPjHmaT23yvVM2ZWbrrpZb9PusVFin';
$solAta2 = '6xQeWvG816bUx9EPjHmaT23yvVM2ZWbrrpZb9PusVFin';
$usdcMint = GRID402_DECRIPTO_SOLANA_USDC_MINT;

$makePtaxTransport = static function (float $bcbRate = 5.50, float $fbRate = 5.60, bool $failBoth = false): callable {
    return static function (string $url) use ($bcbRate, $fbRate, $failBoth): array {
        if (str_contains($url, 'olinda.bcb.gov.br')) {
            if ($failBoth || str_contains($url, '12-20-2026')) {
                return ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'Timeout'];
            }
            return [
                'ok' => true,
                'status' => 200,
                'body' => json_encode([
                    'value' => [
                        ['cotacaoVenda' => $bcbRate, 'dataHoraCotacao' => '2026-12-15 13:00:00.000'],
                    ],
                ]),
                'error' => null,
            ];
        }
        if (str_contains($url, 'awesomeapi.com.br')) {
            if ($failBoth) {
                return ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'Down'];
            }
            return [
                'ok' => true,
                'status' => 200,
                'body' => json_encode(['USDBRL' => ['bid' => (string) $fbRate]]),
                'error' => null,
            ];
        }
        return ['ok' => false, 'status' => 404, 'body' => '', 'error' => 'Not found'];
    };
};

// 1. Validação de entrada
$resInvalidWallet = grid402_decripto_consolidate(['wallets' => [], 'period' => '2026-12']);
assert_true($resInvalidWallet['ok'] === false && $resInvalidWallet['status'] === 400 && $resInvalidWallet['code'] === 400, 'Wallets vazio deve retornar 400 com code=400');

$resInvalidPeriod = grid402_decripto_consolidate(['wallets' => [$wEvm], 'period' => '12-2026']);
assert_true($resInvalidPeriod['ok'] === false && $resInvalidPeriod['status'] === 400 && $resInvalidPeriod['code'] === 400, 'Periodo invalido deve retornar 400 com code=400');

// 2. Consolidação básica via provider mockado (abaixo de R$ 35.000)
$GLOBALS['grid402_decripto_http_transport'] = $makePtaxTransport();
$GLOBALS['grid402_decripto_transfers_provider'] = static function (string $wallet, string $network, string $period) use ($wEvm, $wSol, $wSol2): array {
    if ($wallet === strtolower($wEvm) && $network === 'base') {
        return [
            [
                'tx_hash' => '0xabc1',
                'timestamp' => '2026-12-15T10:00:00Z',
                'network' => 'base',
                'from' => '0x2222222222222222222222222222222222222222',
                'to' => $wEvm,
                'amount_usdc' => 1000.0,
            ],
        ];
    }
    if ($wallet === $wSol && $network === 'solana') {
        return [
            [
                'tx_hash' => 'soltx1',
                'timestamp' => '2026-12-20T14:00:00Z',
                'network' => 'solana',
                'from' => $wSol,
                'to' => $wSol2,
                'amount_usdc' => 500.0,
            ],
        ];
    }
    return [];
};

$resUnder = grid402_decripto_consolidate([
    'wallets' => [$wEvm, $wSol],
    'period' => '2026-12',
    'profile' => 'PF',
]);
assert_true($resUnder['ok'] === true && $resUnder['status'] === 200, 'Consolidacao deve retornar 200');
assert_true($resUnder['data']['coverage_status'] === 'complete', 'Cobertura deve ser complete');
assert_true($resUnder['data']['summary']['is_complete'] === true, 'summary.is_complete deve ser true');
assert_true($resUnder['data']['summary']['operation_count'] === 2, 'Deve ter 2 operacoes');
assert_true($resUnder['data']['summary']['total_usd'] === 1500.0, 'Total USD deve ser 1500.0');
assert_true($resUnder['data']['summary']['total_brl'] === 8300.0, 'Total BRL deve ser 8300.0 (1000*5.50 + 500*5.60)');
assert_true($resUnder['data']['summary']['requires_decripto_report'] === false, 'Abaixo de 35k com coleta completa nao exige reporte');
assert_true(str_contains($resUnder['data']['csv_export'], '0xabc1'), 'CSV deve conter tx 0xabc1');
assert_true(str_contains($resUnder['data']['csv_export'], 'market_fallback_awesomeapi'), 'CSV deve registrar fallback');

// 3. Acima de R$ 35.000
$GLOBALS['grid402_decripto_transfers_provider'] = static function (string $wallet, string $network, string $period) use ($wEvm): array {
    if ($wallet === strtolower($wEvm) && $network === 'base') {
        return [
            [
                'tx_hash' => '0xhigh1',
                'timestamp' => '2026-12-15T10:00:00Z',
                'network' => 'base',
                'from' => '0x2222222222222222222222222222222222222222',
                'to' => $wEvm,
                'amount_usdc' => 7000.0,
            ],
        ];
    }
    return [];
};

$resOver = grid402_decripto_consolidate([
    'wallets' => [$wEvm],
    'period' => '2026-12',
    'profile' => 'PJ',
]);
assert_true($resOver['ok'] === true, 'Consolidacao acima de 35k deve retornar ok');
assert_true($resOver['data']['summary']['total_brl'] === 38500.0, 'Total BRL deve ser 38500.0');
assert_true($resOver['data']['summary']['requires_decripto_report'] === true, 'Acima de 35k deve exigir reporte');

// 4. PTAX + fallback totalmente indisponíveis -> erro estruturado 503 sem exceção
$GLOBALS['grid402_decripto_http_transport'] = $makePtaxTransport(5.50, 5.60, true);
$resPtaxFail = grid402_decripto_consolidate([
    'wallets' => [$wEvm],
    'period' => '2026-12',
    'networks' => ['base'],
]);
assert_true($resPtaxFail['ok'] === false && $resPtaxFail['status'] === 503 && $resPtaxFail['code'] === 503, 'Falha total de PTAX deve retornar 503 estruturado');

// 4b. Fallback histórico ECB (Frankfurter v1) quando BCB PTAX retorna 403
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url): array {
    if (str_contains($url, 'olinda.bcb.gov.br')) {
        return ['ok' => false, 'status' => 403, 'body' => 'WAF', 'error' => 'HTTP 403'];
    }
    if (str_contains($url, 'api.frankfurter.dev/v1/2026-12-15')) {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['base' => 'USD', 'date' => '2026-12-15', 'rates' => ['BRL' => 5.7373]]), 'error' => null];
    }
    return ['ok' => false, 'status' => 429, 'body' => '', 'error' => 'HTTP 429'];
};
$resFrank = grid402_decripto_consolidate(['wallets' => [$wEvm], 'period' => '2026-12', 'networks' => ['base']]);
assert_true($resFrank['ok'] === true && $resFrank['data']['operations'][0]['rate_source'] === 'market_fallback_frankfurter_ecb', 'Deve usar Frankfurter ECB quando BCB retorna 403');
assert_true($resFrank['data']['operations'][0]['usd_brl_rate'] === 5.7373, 'Deve aplicar cotacao historica exata do Frankfurter');
assert_true(str_contains(implode(' ', $resFrank['data']['warnings']), 'market_fallback_frankfurter_ecb'), 'Deve emitir warning explicito quando nao usar BCB PTAX');

// 4c. Blockscout v2 HTTP 402 -> mensagem clara indicando plano e GRID402_ALCHEMY_API_KEY
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url): array {
    return ['ok' => false, 'status' => 402, 'body' => '{"error":"Featured chain 8453 requires Builder"}', 'error' => 'HTTP 402'];
};
unset($GLOBALS['grid402_decripto_transfers_provider']);
$resBs402 = grid402_decripto_consolidate(
    ['wallets' => [$wEvm], 'period' => '2026-12', 'networks' => ['base']],
    ['blockscout_api_key' => 'proapi_dummy_key_123456']
);
assert_true($resBs402['ok'] === false && $resBs402['status'] === 503, 'Blockscout v2 HTTP 402 deve retornar 503');
assert_true(str_contains(implode(' ', $resBs402['warnings']), 'GRID402_ALCHEMY_API_KEY'), 'HTTP 402 deve sugerir GRID402_ALCHEMY_API_KEY');
assert_true(!str_contains(json_encode($resBs402), 'proapi_dummy_key_123456'), 'Chave dummy Blockscout nunca pode vazar');

// A partir daqui, exercita os coletores REAIS (Solana JSON-RPC e Blockscout EVM)
unset($GLOBALS['grid402_decripto_transfers_provider']);

// 5. Solana: todas as fontes RPC indisponíveis (HTTP 503) -> 503 (nunca 0 movimentações)
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url, int $timeout = 6, ?array $payload = null): array {
    return ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'RPC unavailable'];
};
$resSolDown = grid402_decripto_consolidate(
    ['wallets' => [$wSol], 'period' => '2026-12', 'networks' => ['solana']],
    ['solana_rpcs' => ['https://rpc-a.test', 'https://rpc-b.test']]
);
assert_true($resSolDown['ok'] === false && $resSolDown['status'] === 503 && $resSolDown['code'] === 503, 'Solana 503 deve retornar erro 503 e nunca 0 ops');
assert_true(($resSolDown['network_status']['solana']['status'] ?? '') === 'unavailable', 'network_status.solana deve ser unavailable');

// 6. Solana: HTTP 200 com JSON-RPC error (-32005 rate limit) no RPC 1 -> failover automático para RPC 2; zero real -> complete
$rpcCalls = [];
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url, int $timeout = 6, ?array $payload = null) use (&$rpcCalls, $solAta): array {
    $method = (string) ($payload['method'] ?? '');
    $rpcCalls[] = [$url, $method];
    if ($url === 'https://rpc-rate-limited.test') {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'error' => ['code' => -32005, 'message' => 'Too many requests']]),
            'error' => null,
        ];
    }
    if ($method === 'getTokenAccountsByOwner') {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['value' => [['pubkey' => $solAta]]]]),
            'error' => null,
        ];
    }
    if ($method === 'getSignaturesForAddress') {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => []]),
            'error' => null,
        ];
    }
    return ['ok' => false, 'status' => 500, 'body' => '', 'error' => 'unexpected'];
};
$resSolEmptyOk = grid402_decripto_consolidate(
    ['wallets' => [$wSol], 'period' => '2026-12', 'networks' => ['solana']],
    ['solana_rpcs' => ['https://rpc-rate-limited.test', 'https://rpc-ok.test']]
);
assert_true($resSolEmptyOk['ok'] === true && $resSolEmptyOk['data']['coverage_status'] === 'complete', 'Failover JSON-RPC error deve concluir com complete');
assert_true($resSolEmptyOk['data']['summary']['operation_count'] === 0 && $resSolEmptyOk['data']['summary']['requires_decripto_report'] === false, 'Zero real saudavel deve retornar complete e false');
assert_true($rpcCalls[0][0] === 'https://rpc-rate-limited.test' && $rpcCalls[1][0] === 'https://rpc-ok.test', 'Deve tentar RPC 1 e fazer failover para RPC 2');

// 7. Solana: HTTP 200 com JSON-RPC error em todos os RPCs -> unavailable (503)
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url, int $timeout = 6, ?array $payload = null): array {
    return [
        'ok' => true,
        'status' => 200,
        'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'error' => ['code' => -32005, 'message' => 'Rate limit exceeded']]),
        'error' => null,
    ];
};
$resSolJsonRpcErr = grid402_decripto_consolidate(
    ['wallets' => [$wSol], 'period' => '2026-12', 'networks' => ['solana']],
    ['solana_rpcs' => ['https://rpc-1.test', 'https://rpc-2.test']]
);
assert_true($resSolJsonRpcErr['ok'] === false && $resSolJsonRpcErr['status'] === 503, 'JSON-RPC error em todos os RPCs deve retornar 503');

// 8. Solana: paginação real >50 assinaturas via cursor `before`, ATA resolvida, amount inteiro e contraparte SELF_TRANSFER
$tzBrt = new DateTimeZone('America/Sao_Paulo');
$inPeriodTs = (new DateTimeImmutable('2026-12-15 12:00:00', $tzBrt))->getTimestamp();
$beforePeriodTs = (new DateTimeImmutable('2026-11-28 12:00:00', $tzBrt))->getTimestamp();
$afterPeriodTs = (new DateTimeImmutable('2027-01-05 12:00:00', $tzBrt))->getTimestamp();

// Página 1: 50 assinaturas mais recentes (após o mês)
$page1Sigs = [];
for ($i = 1; $i <= 50; $i++) {
    $page1Sigs[] = ['signature' => "sig_after_{$i}", 'blockTime' => $afterPeriodTs + (60 - $i), 'err' => null];
}
// Página 2: 2 assinaturas dentro do mês + 1 antes do mês (para encerrar paginação)
$page2Sigs = [
    ['signature' => 'sig_in_period_tx', 'blockTime' => $inPeriodTs, 'err' => null],
    ['signature' => 'sig_failed_onchain', 'blockTime' => $inPeriodTs - 60, 'err' => ['InstructionError' => [0, 'Custom']]],
    ['signature' => 'sig_prev_month', 'blockTime' => $beforePeriodTs, 'err' => null],
];
$seenCursors = [];
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url, int $timeout = 6, ?array $payload = null) use (
    &$seenCursors, $makePtaxTransport, $wSol, $wSol2, $solAta, $solAta2, $usdcMint, $page1Sigs, $page2Sigs
): array {
    if (!is_array($payload)) {
        return $makePtaxTransport()($url);
    }
    $method = (string) ($payload['method'] ?? '');
    $params = $payload['params'] ?? [];
    if ($method === 'getTokenAccountsByOwner') {
        $owner = $params[0] ?? '';
        $ata = $owner === $wSol ? $solAta : $solAta2;
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['value' => [['pubkey' => $ata]]]]), 'error' => null];
    }
    if ($method === 'getSignaturesForAddress') {
        $addr = $params[0] ?? '';
        $opts = $params[1] ?? [];
        $before = $opts['before'] ?? null;
        $seenCursors[] = [$addr, $before];
        if ($before === null) {
            return ['ok' => true, 'status' => 200, 'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => $page1Sigs]), 'error' => null];
        }
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => $page2Sigs]), 'error' => null];
    }
    if ($method === 'getTransaction') {
        $txResult = [
            'transaction' => [
                'message' => [
                    'accountKeys' => [$wSol, $solAta, $solAta2],
                    'instructions' => [
                        [
                            'program' => 'spl-token',
                            'parsed' => [
                                'type' => 'transferChecked',
                                'info' => [
                                    'source' => $solAta,
                                    'destination' => $solAta2,
                                    'authority' => $wSol,
                                    'mint' => $usdcMint,
                                    'tokenAmount' => ['amount' => '123456789', 'decimals' => 6, 'uiAmount' => null],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'meta' => [
                'preTokenBalances' => [
                    ['accountIndex' => 1, 'mint' => $usdcMint, 'owner' => $wSol, 'uiTokenAmount' => ['amount' => '200000000', 'decimals' => 6, 'uiAmount' => null]],
                    ['accountIndex' => 2, 'mint' => $usdcMint, 'owner' => $wSol2, 'uiTokenAmount' => ['amount' => '0', 'decimals' => 6, 'uiAmount' => null]],
                ],
                'postTokenBalances' => [
                    ['accountIndex' => 1, 'mint' => $usdcMint, 'owner' => $wSol, 'uiTokenAmount' => ['amount' => '76543211', 'decimals' => 6, 'uiAmount' => null]],
                    ['accountIndex' => 2, 'mint' => $usdcMint, 'owner' => $wSol2, 'uiTokenAmount' => ['amount' => '123456789', 'decimals' => 6, 'uiAmount' => null]],
                ],
            ],
        ];
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => $txResult]), 'error' => null];
    }
    return ['ok' => false, 'status' => 404, 'body' => '', 'error' => 'unknown'];
};

$resSolPag = grid402_decripto_consolidate(
    ['wallets' => [$wSol, $wSol2], 'period' => '2026-12', 'networks' => ['solana']],
    ['solana_rpcs' => ['https://rpc-ok.test'], 'solana_page_limit' => 50, 'solana_max_signatures' => 200]
);
assert_true($resSolPag['ok'] === true && $resSolPag['data']['coverage_status'] === 'complete', 'Paginacao >50 deve concluir como complete');
assert_true($resSolPag['data']['summary']['operation_count'] === 1, 'Transferencia entre duas ATAs proprias deve deduplicar em 1 SELF_TRANSFER');
assert_true($resSolPag['data']['operations'][0]['classification'] === 'SELF_TRANSFER', 'Deve detectar SELF_TRANSFER via instrucao jsonParsed');
assert_true($resSolPag['data']['operations'][0]['amount_usdc'] === 123.456789, 'Deve usar amount inteiro mesmo com uiAmount=null');
assert_true($resSolPag['data']['summary']['self_transfer_total_brl'] === 679.01, 'Deve discriminar self_transfer_total_brl (123.456789*5.50=679.01)');
assert_true($resSolPag['data']['summary']['external_total_brl'] === 0.0, 'external_total_brl deve ser 0.0 para SELF_TRANSFER');
assert_true($resSolPag['data']['network_status']['solana']['pages_fetched'] === 4, 'Deve ter buscado 2 paginas por ATA (total 4)');
assert_true($seenCursors[0][0] === $solAta && $seenCursors[1][1] === 'sig_after_50', 'Deve consultar a ATA e paginar usando cursor before');

// 9. Solana: truncamento explícito (max_signatures atingido antes de sair do mês) -> partial e requires_decripto_report=null
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url, int $timeout = 6, ?array $payload = null) use ($solAta, $page1Sigs): array {
    $method = (string) ($payload['method'] ?? '');
    if ($method === 'getTokenAccountsByOwner') {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['value' => [['pubkey' => $solAta]]]]), 'error' => null];
    }
    if ($method === 'getSignaturesForAddress') {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => $page1Sigs]), 'error' => null];
    }
    return ['ok' => false, 'status' => 500, 'body' => '', 'error' => 'unexpected'];
};
$resSolTrunc = grid402_decripto_consolidate(
    ['wallets' => [$wSol], 'period' => '2026-12', 'networks' => ['solana']],
    ['solana_rpcs' => ['https://rpc-ok.test'], 'solana_page_limit' => 50, 'solana_max_signatures' => 50]
);
assert_true($resSolTrunc['ok'] === true && $resSolTrunc['data']['coverage_status'] === 'partial', 'Truncamento deve marcar coverage_status=partial');
assert_true($resSolTrunc['data']['network_status']['solana']['truncated'] === true, 'network_status.solana.truncated deve ser true');
assert_true($resSolTrunc['data']['summary']['is_complete'] === false, 'summary.is_complete deve ser false quando truncado');
assert_true($resSolTrunc['data']['summary']['requires_decripto_report'] === null, 'Nunca deve retornar false quando truncado e <= 35000');

// 10. Solana: falha em getTransaction -> partial, failed_transactions=1, requires_decripto_report=null
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url, int $timeout = 6, ?array $payload = null) use ($solAta, $inPeriodTs): array {
    $method = (string) ($payload['method'] ?? '');
    if ($method === 'getTokenAccountsByOwner') {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['value' => [['pubkey' => $solAta]]]]), 'error' => null];
    }
    if ($method === 'getSignaturesForAddress') {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => [['signature' => 'sig_missing_tx', 'blockTime' => $inPeriodTs, 'err' => null]]]), 'error' => null];
    }
    if ($method === 'getTransaction') {
        return ['ok' => false, 'status' => 429, 'body' => '', 'error' => 'Rate limit'];
    }
    return ['ok' => false, 'status' => 500, 'body' => '', 'error' => 'unexpected'];
};
$resSolTxFail = grid402_decripto_consolidate(
    ['wallets' => [$wSol], 'period' => '2026-12', 'networks' => ['solana']],
    ['solana_rpcs' => ['https://rpc-ok.test']]
);
assert_true($resSolTxFail['ok'] === true && $resSolTxFail['data']['coverage_status'] === 'partial', 'Falha em getTransaction deve marcar partial');
assert_true($resSolTxFail['data']['network_status']['solana']['failed_transactions'] === 1, 'Deve contabilizar failed_transactions=1');
assert_true($resSolTxFail['data']['summary']['requires_decripto_report'] === null, 'Falha em getTransaction nao pode retornar requires_decripto_report=false');

// 11. EVM (Blockscout): erro de rate limit com HTTP 200 -> 503; No transactions found -> complete/0; múltiplas pernas com logIndex preservadas
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url): array {
    return ['ok' => true, 'status' => 200, 'body' => json_encode(['status' => '0', 'message' => 'NOTOK', 'result' => 'Max rate limit reached']), 'error' => null];
};
$resEvmRateLimit = grid402_decripto_consolidate(['wallets' => [$wEvm], 'period' => '2026-12', 'networks' => ['base']]);
assert_true($resEvmRateLimit['ok'] === false && $resEvmRateLimit['status'] === 503, 'Blockscout rate limit deve retornar 503 e nao []');

$GLOBALS['grid402_decripto_http_transport'] = static function (string $url): array {
    return ['ok' => true, 'status' => 200, 'body' => json_encode(['status' => '0', 'message' => 'No transactions found', 'result' => []]), 'error' => null];
};
$resEvmEmpty = grid402_decripto_consolidate(['wallets' => [$wEvm], 'period' => '2026-12', 'networks' => ['base']]);
assert_true($resEvmEmpty['ok'] === true && $resEvmEmpty['data']['coverage_status'] === 'complete' && $resEvmEmpty['data']['summary']['requires_decripto_report'] === false, 'Blockscout No transactions found deve ser complete e false');

$GLOBALS['grid402_decripto_http_transport'] = static function (string $url) use ($makePtaxTransport, $wEvm, $inPeriodTs): array {
    if (str_contains($url, 'blockscout.com')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode([
                'status' => '1',
                'message' => 'OK',
                'result' => [
                    ['hash' => '0xsame', 'logIndex' => '1', 'timeStamp' => (string) $inPeriodTs, 'from' => '0x2222222222222222222222222222222222222222', 'to' => $wEvm, 'value' => '100000000', 'tokenDecimal' => '6'],
                    ['hash' => '0xsame', 'logIndex' => '2', 'timeStamp' => (string) $inPeriodTs, 'from' => '0x3333333333333333333333333333333333333333', 'to' => $wEvm, 'value' => '200000000', 'tokenDecimal' => '6'],
                ],
            ]),
            'error' => null,
        ];
    }
    return $makePtaxTransport()($url);
};
$resEvmMulti = grid402_decripto_consolidate(['wallets' => [$wEvm], 'period' => '2026-12', 'networks' => ['base']]);
assert_true($resEvmMulti['ok'] === true && $resEvmMulti['data']['summary']['operation_count'] === 2 && $resEvmMulti['data']['summary']['total_usd'] === 300.0, 'Duas pernas USDC na mesma tx EVM devem ser preservadas');

// 12. Cobertura parcial com 1 rede saudável e 1 indisponível -> HTTP 200 partial + requires_decripto_report=null
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url, int $timeout = 6, ?array $payload = null) use ($makePtaxTransport, $wEvm, $inPeriodTs): array {
    if (is_array($payload)) {
        return ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'Solana down'];
    }
    if (str_contains($url, 'blockscout.com')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode([
                'status' => '1',
                'message' => 'OK',
                'result' => [
                    ['hash' => '0xok1', 'logIndex' => '0', 'timeStamp' => (string) $inPeriodTs, 'from' => '0x2222222222222222222222222222222222222222', 'to' => $wEvm, 'value' => '1000000000', 'tokenDecimal' => '6'],
                ],
            ]),
            'error' => null,
        ];
    }
    return $makePtaxTransport()($url);
};
$resMixed = grid402_decripto_consolidate(
    ['wallets' => [$wEvm, $wSol], 'period' => '2026-12', 'networks' => ['base', 'solana']],
    ['solana_rpcs' => ['https://rpc-down.test']]
);
assert_true($resMixed['ok'] === true && $resMixed['data']['coverage_status'] === 'partial', 'Mistura Base ok + Solana down deve retornar partial');
assert_true($resMixed['data']['network_status']['base']['status'] === 'complete', 'Base deve seguir complete');
assert_true($resMixed['data']['network_status']['solana']['status'] === 'unavailable', 'Solana deve aparecer unavailable');
assert_true($resMixed['data']['summary']['requires_decripto_report'] === null, 'Mistura com rede indisponivel <= 35k nao pode afirmar false');

// 13. Novos provedores EVM oficiais: Alchemy, Blockscout v2 (api.blockscout.com), Etherscan v2 e erro 403 acionável sem vazamento de chave
$alchemyKey = 'test_alchemy_secret_key_999';
$alchemyDirections = [];
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url, int $timeout = 8, ?array $payload = null) use (
    &$alchemyDirections, $makePtaxTransport, $wEvm, $alchemyKey
): array {
    if (!is_array($payload)) {
        return $makePtaxTransport()($url);
    }
    assert_true(str_contains($url, 'base-mainnet.g.alchemy.com/v2/' . $alchemyKey), 'Alchemy deve usar endpoint base-mainnet');
    $filter = $payload['params'][0] ?? [];
    if (isset($filter['fromAddress'])) {
        $alchemyDirections[] = 'from:' . ($filter['pageKey'] ?? 'p1');
        if (!isset($filter['pageKey'])) {
            return [
                'ok' => true,
                'status' => 200,
                'body' => json_encode([
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'result' => [
                        'pageKey' => 'pk2',
                        'transfers' => [
                            [
                                'hash' => '0xalch1',
                                'uniqueId' => '0xalch1:log:5',
                                'from' => $wEvm,
                                'to' => '0x2222222222222222222222222222222222222222',
                                'rawContract' => ['value' => '0x5f5e100', 'decimal' => '0x6'],
                                'metadata' => ['blockTimestamp' => '2026-12-15T12:00:00.000Z'],
                            ],
                        ],
                    ],
                ]),
                'error' => null,
            ];
        }
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => [
                    'transfers' => [
                        [
                            'hash' => '0xalch_old',
                            'uniqueId' => '0xalch_old:log:1',
                            'from' => $wEvm,
                            'to' => '0x2222222222222222222222222222222222222222',
                            'rawContract' => ['value' => '0x5f5e100', 'decimal' => '0x6'],
                            'metadata' => ['blockTimestamp' => '2026-11-15T12:00:00.000Z'],
                        ],
                    ],
                ],
            ]),
            'error' => null,
        ];
    }
    $alchemyDirections[] = 'to';
    return [
        'ok' => true,
        'status' => 200,
        'body' => json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'result' => [
                'transfers' => [
                    [
                        'hash' => '0xalch2',
                        'uniqueId' => '0xalch2:log:7',
                        'from' => '0x3333333333333333333333333333333333333333',
                        'to' => $wEvm,
                        'rawContract' => ['value' => '0xbebc200', 'decimal' => '0x6'],
                        'metadata' => ['blockTimestamp' => '2026-12-15T15:00:00.000Z'],
                    ],
                ],
            ],
        ]),
        'error' => null,
    ];
};
$resAlchemy = grid402_decripto_consolidate(
    ['wallets' => [$wEvm], 'period' => '2026-12', 'networks' => ['base']],
    ['alchemy_api_key' => $alchemyKey]
);
assert_true($resAlchemy['ok'] === true && $resAlchemy['data']['coverage_status'] === 'complete', 'Alchemy deve concluir como complete');
assert_true($resAlchemy['data']['summary']['operation_count'] === 2 && $resAlchemy['data']['summary']['total_usd'] === 300.0, 'Alchemy deve somar 100 + 200 USDC e ignorar tx de novembro');
assert_true(!str_contains(json_encode($resAlchemy), $alchemyKey), 'Chave Alchemy nunca pode vazar na resposta');
assert_true($alchemyDirections === ['from:p1', 'from:pk2', 'to'], 'Alchemy deve paginar via pageKey e consultar ambas direcoes');

// Blockscout API v2 oficial (api.blockscout.com/{chainId}) com fallback quando Alchemy falha
$bsKey = 'test_bs_key_777';
$seenBsPages = 0;
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url, int $timeout = 8, ?array $payload = null) use (
    &$seenBsPages, $makePtaxTransport, $wEvm, $bsKey, $alchemyKey
): array {
    if (str_contains($url, 'alchemy.com')) {
        return ['ok' => false, 'status' => 503, 'body' => '', 'error' => "Down {$alchemyKey}"];
    }
    if (str_contains($url, 'api.blockscout.com/8453/api/v2/addresses/')) {
        $seenBsPages++;
        assert_true(str_contains($url, 'apikey=' . $bsKey), 'Blockscout v2 deve enviar apikey oficial');
        if ($seenBsPages === 1) {
            return [
                'ok' => true,
                'status' => 200,
                'body' => json_encode([
                    'items' => [
                        [
                            'transaction_hash' => '0xbsv2_1',
                            'log_index' => '3',
                            'timestamp' => '2026-12-15T14:00:00.000000Z',
                            'from' => ['hash' => '0x2222222222222222222222222222222222222222'],
                            'to' => ['hash' => $wEvm],
                            'total' => ['value' => '50000000', 'decimals' => '6'],
                        ],
                    ],
                    'next_page_params' => ['block_number' => 100, 'index' => 1],
                ]),
                'error' => null,
            ];
        }
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode([
                'items' => [
                    [
                        'transaction_hash' => '0xbsv2_old',
                        'log_index' => '1',
                        'timestamp' => '2026-11-20T14:00:00.000000Z',
                        'from' => ['hash' => '0x2222222222222222222222222222222222222222'],
                        'to' => ['hash' => $wEvm],
                        'total' => ['value' => '90000000', 'decimals' => '6'],
                    ],
                ],
                'next_page_params' => ['block_number' => 50, 'index' => 0],
            ]),
            'error' => null,
        ];
    }
    return $makePtaxTransport()($url);
};
$resBsFallback = grid402_decripto_consolidate(
    ['wallets' => [$wEvm], 'period' => '2026-12', 'networks' => ['base']],
    ['alchemy_api_key' => $alchemyKey, 'blockscout_api_key' => $bsKey]
);
assert_true($resBsFallback['ok'] === true && $resBsFallback['data']['coverage_status'] === 'complete', 'Fallback Alchemy -> Blockscout v2 deve concluir como complete');
assert_true($resBsFallback['data']['summary']['total_usd'] === 50.0, 'Blockscout v2 deve capturar 50 USDC do mes e parar antes de novembro');
assert_true($seenBsPages === 2, 'Blockscout v2 deve paginar via next_page_params');
assert_true(!str_contains(json_encode($resBsFallback), $alchemyKey) && !str_contains(json_encode($resBsFallback), $bsKey), 'Chaves nunca podem vazar nos warnings/resposta');

// Etherscan v2 oficial com apikey
$esKey = 'test_es_key_555';
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url) use ($makePtaxTransport, $wEvm, $inPeriodTs, $esKey): array {
    if (str_contains($url, 'api.etherscan.io/v2/api')) {
        assert_true(str_contains($url, 'chainid=8453') && str_contains($url, 'apikey=' . $esKey), 'Etherscan v2 deve enviar chainid e apikey');
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode([
                'status' => '1',
                'message' => 'OK',
                'result' => [
                    ['hash' => '0xes1', 'logIndex' => '0', 'timeStamp' => (string) $inPeriodTs, 'from' => '0x2222222222222222222222222222222222222222', 'to' => $wEvm, 'value' => '25000000', 'tokenDecimal' => '6'],
                ],
            ]),
            'error' => null,
        ];
    }
    return $makePtaxTransport()($url);
};
$resEs = grid402_decripto_consolidate(
    ['wallets' => [$wEvm], 'period' => '2026-12', 'networks' => ['base']],
    ['etherscan_api_key' => $esKey]
);
assert_true($resEs['ok'] === true && $resEs['data']['summary']['total_usd'] === 25.0, 'Etherscan v2 deve retornar 25 USDC');

// Blockscout público HTTP 403 -> mensagem acionável citando chaves suportadas
$GLOBALS['grid402_decripto_http_transport'] = static function (string $url): array {
    return ['ok' => false, 'status' => 403, 'body' => 'Just a moment...', 'error' => 'HTTP 403'];
};
$resBs403 = grid402_decripto_consolidate(
    ['wallets' => [$wEvm], 'period' => '2026-12', 'networks' => ['base']],
    ['alchemy_api_key' => '', 'blockscout_api_key' => '', 'etherscan_api_key' => '']
);
assert_true($resBs403['ok'] === false && $resBs403['status'] === 503, 'Blockscout publico 403 deve retornar 503');
assert_true(str_contains((string) ($resBs403['network_status']['base']['error'] ?? ''), 'GRID402_BLOCKSCOUT_API_KEY'), 'Erro 403 deve instruir configuracao de chave oficial');

// 14. Verificação estática de wiring em index.php, mcp.php, mcp/index.mjs e mcp/tools.mjs
$indexPhp = (string) file_get_contents(__DIR__ . '/public_html/index.php');
assert_true(substr_count($indexPhp, "'code' => (int) (\$res['code'] ?? \$res['status'])") === 2, 'index.php deve propagar code em decripto (dispatch + switch)');

$mcpPhp = (string) file_get_contents(__DIR__ . '/public_html/mcp.php');
assert_true(str_contains($mcpPhp, "'grid402_decripto_consolidate' => ['decripto', null, 5000]"), 'mcp.php deve registrar grid402_decripto_consolidate em $map');
assert_true(str_contains($mcpPhp, "'decripto' => (static function"), 'mcp.php deve despachar decripto no match');

$mcpIndex = (string) file_get_contents(__DIR__ . '/mcp/index.mjs');
assert_true(str_contains($mcpIndex, "case 'grid402_decripto_consolidate':"), 'mcp/index.mjs deve mapear grid402_decripto_consolidate');

$mcpTools = (string) file_get_contents(__DIR__ . '/mcp/tools.mjs');
assert_true(str_contains($mcpTools, "case 'decripto':") && str_contains($mcpTools, 'isDecriptoPost'), 'mcp/tools.mjs deve enviar POST JSON para /api/v1/decripto');

echo "ALL DECRIPTO TESTS PASSED ({$passed} assertions)\n";
