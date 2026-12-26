<?php
/**
 * Grid402 - Micro-serviço Composto de Snapshot de Mercado
 * Consolida Forex + Crypto + Indicadores Econômicos em uma única chamada paga via x402.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/forex.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/indicators.php';

function grid402_service_market_snapshot(): array {
    $forex = grid402_service_forex();
    $crypto = grid402_service_crypto();
    $indicators = grid402_service_indicators();

    $errors = [];
    foreach (['forex' => $forex, 'crypto' => $crypto, 'indicators' => $indicators] as $key => $res) {
        if ((isset($res['success']) && $res['success'] === false) || ((int) ($res['code'] ?? 200) >= 500)) {
            $errors[$key] = [
                'error' => (string) ($res['error'] ?? 'UpstreamUnavailable'),
                'message' => (string) ($res['message'] ?? 'Fonte indisponivel.'),
                'code' => (int) ($res['code'] ?? 503),
            ];
        }
    }

    if (count($errors) === 3) {
        return [
            'success' => false,
            'service' => 'market-snapshot',
            'status' => 'error',
            'error' => 'UpstreamUnavailable',
            'message' => 'Todas as fontes de mercado (forex, crypto e indicators) estao indisponiveis no momento. Nenhum debito foi mantido.',
            'sources_errors' => $errors,
            'code' => 503,
        ];
    }

    return [
        'success' => true,
        'service' => 'market-snapshot',
        'source_category' => 'hybrid_official_and_third_party',
        'partial_data' => !empty($errors),
        'snapshot' => [
            'forex' => $forex,
            'crypto' => $crypto,
            'indicators' => $indicators,
        ],
        'sources_errors' => $errors,
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ];
}
