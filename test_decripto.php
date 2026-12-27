<?php
/**
 * Testes automatizados para o módulo DeCripto (openspec/changes/decripto-consolidate)
 */

declare(strict_types=1);

require_once __DIR__ . '/public_html/services/decripto.php';

function assert_true(bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
}

// 1. Validação de entrada
$resInvalidWallet = grid402_decripto_consolidate(['wallets' => [], 'period' => '2026-12']);
assert_true($resInvalidWallet['ok'] === false && $resInvalidWallet['status'] === 400, 'Wallets vazio deve retornar 400');

$resInvalidPeriod = grid402_decripto_consolidate(['wallets' => ['0x1111111111111111111111111111111111111111'], 'period' => '12-2026']);
assert_true($resInvalidPeriod['ok'] === false && $resInvalidPeriod['status'] === 400, 'Periodo invalido deve retornar 400');

// 2. Mock de PTAX BCB + fallback AwesomeAPI
$GLOBALS['grid402_decripto_http_transport'] = function (string $url): array {
    if (str_contains($url, 'olinda.bcb.gov.br')) {
        // Simula falha do BCB para data 2026-12-20 (fallback)
        if (str_contains($url, '12-20-2026')) {
            return ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'Timeout'];
        }
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode([
                'value' => [
                    ['cotacaoVenda' => 5.50, 'dataHoraCotacao' => '2026-12-15 13:00:00.000'],
                ],
            ]),
            'error' => null,
        ];
    }
    if (str_contains($url, 'awesomeapi.com.br')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['USDBRL' => ['bid' => '5.60']]),
            'error' => null,
        ];
    }
    return ['ok' => false, 'status' => 404, 'body' => '', 'error' => 'Not found'];
};

// 3. Mock de transferências USDC (abaixo de R$ 35.000)
$wEvm = '0x1111111111111111111111111111111111111111';
$wSol = '9xQeWvG816bUx9EPjHmaT23yvVM2ZWbrrpZb9PusVFin';

$GLOBALS['grid402_decripto_transfers_provider'] = function (string $wallet, string $network, string $period) use ($wEvm, $wSol): array {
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
                'to' => '7xQeWvG816bUx9EPjHmaT23yvVM2ZWbrrpZb9PusVFin',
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
assert_true($resUnder['data']['summary']['operation_count'] === 2, 'Deve ter 2 operacoes');
assert_true($resUnder['data']['summary']['total_usd'] === 1500.0, 'Total USD deve ser 1500.0');
assert_true($resUnder['data']['summary']['total_brl'] === 8300.0, 'Total BRL deve ser 8300.0 (1000*5.50 + 500*5.60)');
assert_true($resUnder['data']['summary']['requires_decripto_report'] === false, 'Abaixo de 35k nao exige reporte');
assert_true(str_contains($resUnder['data']['csv_export'], '0xabc1'), 'CSV deve conter tx 0xabc1');
assert_true(str_contains($resUnder['data']['csv_export'], 'market_fallback_awesomeapi'), 'CSV deve registrar fallback');

// 4. Acima de R$ 35.000
$GLOBALS['grid402_decripto_transfers_provider'] = function (string $wallet, string $network, string $period) use ($wEvm): array {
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

echo "ALL DECRIPTO TESTS PASSED (4/4)\n";
