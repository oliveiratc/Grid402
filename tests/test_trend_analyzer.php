<?php
declare(strict_types=1);

/**
 * Grid402 // Testes Automatizados da Rotina Diária de Tendências
 */

require_once __DIR__ . '/../public_html/services/trend_analyzer.php';

function test_trend_analyzer_suite(): void {
    echo "=== Iniciando Testes de Trend Analyzer ===\n";

    // 1. Leitura de histórico
    $history = grid402_read_trends_history();
    assert(is_array($history), "Histórico deve ser array");
    assert(isset($history['days']), "Histórico deve conter chave 'days'");
    echo "[PASS] Leitura de histórico\n";

    // 2. Mock de API Umami
    $GLOBALS['grid402_umami_api_override'] = function(string $date) {
        return [
            'status' => 'mocked',
            'visitors' => 20,
            'visits' => 35,
            'pageviews' => 60,
            'bounce_rate' => 50.0,
            'avg_time_sec' => 300,
            'funnel' => ['home' => 30, 'catalog_or_pass' => 5, 'converted' => 2],
            'top_pages' => [],
            'top_countries' => [],
            'utm' => ['source' => 'test', 'campaign' => 'mock', 'views' => 5]
        ];
    };

    $snapshot = grid402_generate_trend_snapshot('2026-11-30', true);
    assert($snapshot['date'] === '2026-11-30', "Data do snapshot deve ser 2026-11-30");
    assert($snapshot['audience']['umami_visitors'] === 20, "Visitantes mockados devem ser 20");
    assert($snapshot['revenue']['paid_requests'] === 10, "Consultas pagas devem ser registradas");
    assert($snapshot['trend_score'] === 'ALTA' || $snapshot['trend_score'] === 'ESTAVEL', "Trend score deve ser válido");
    echo "[PASS] Geração de snapshot com mock de Umami\n";

    // 3. Fallback sem mock
    unset($GLOBALS['grid402_umami_api_override']);
    $fallbackSnapshot = grid402_generate_trend_snapshot('2026-11-29', false);
    assert(isset($fallbackSnapshot['audience']['umami_visitors']), "Fallback deve fornecer visitantes");
    echo "[PASS] Resiliência e Fallback gracioso\n";

    echo "=== Todos os testes de Trend Analyzer passaram! ===\n";
}

test_trend_analyzer_suite();
