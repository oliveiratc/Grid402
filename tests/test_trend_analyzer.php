<?php
declare(strict_types=1);

/**
 * Grid402 // Testes Automatizados da Rotina Diária de Tendências
 */

$trendTestTmpDir = sys_get_temp_dir() . '/grid402_trend_test_' . bin2hex(random_bytes(4));
@mkdir($trendTestTmpDir, 0777, true);

define('GRID402_PRIVATE_DIR', $trendTestTmpDir);
define('GRID402_TRENDS_HISTORY_FILE', $trendTestTmpDir . '/trends_history.json');

require_once __DIR__ . '/../public_html/services/trend_analyzer.php';

function ta_assert(bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$msg}\n");
        exit(1);
    }
    echo "[PASS] {$msg}\n";
}

function test_trend_analyzer_suite(string $tmpDir): void {
    echo "=== Iniciando Testes de Trend Analyzer (Isolados em {$tmpDir}) ===\n";

    // 1. Leitura de histórico vazio
    $history = grid402_read_trends_history();
    ta_assert(is_array($history) && isset($history['days']) && empty($history['days']), "Histórico inicial isolado deve estar vazio");

    // 2. Sem metrics.json e sem Umami: zeros honestos (nenhum valor hardcoded)
    $emptySnap = grid402_generate_trend_snapshot('2026-12-01', true);
    ta_assert(
        $emptySnap['revenue']['today_usdc'] === 0.0
        && $emptySnap['revenue']['paid_requests'] === 0
        && $emptySnap['revenue']['wallets_balance_total_usdc'] === 0.0
        && $emptySnap['audience']['umami_visitors'] === 0
        && $emptySnap['trend_score'] === 'ESTAVEL',
        "Sem arquivos de métricas, gera zeros honestos sem valores hardcoded"
    );

    // 3. Fixtures reais de metrics.json, wallet_balance_cache.json e forex_cache.json
    file_put_contents($tmpDir . '/metrics.json', json_encode([
        'total_requests' => 100114,
        'status_counts' => ['402' => 450],
        'daily' => [
            '2026-12-01' => [
                'requests' => 13205,
                'page_views' => 306,
                'paid' => 3,
                'usdc' => 0.0,
            ],
            '2026-12-02' => [
                'requests' => 11424,
                'page_views' => 232,
                'paid' => 4,
                'usdc' => 0.01,
            ],
        ],
    ]));

    file_put_contents($tmpDir . '/wallet_balance_cache.json', json_encode([
        'cached_at' => time(),
        'total_usdc_balance' => 6.5959,
        'usdc_balance' => 4.755,
        'chains' => [
            'base' => ['usdc_balance' => 4.755],
            'solana' => ['usdc_balance' => 1.8209],
        ],
    ]));

    file_put_contents($tmpDir . '/forex_cache.json', json_encode([
        'rates' => [
            'USD' => ['bid' => 5.50],
        ],
    ]));

    // Limpa snapshot anterior de 2026-12-01 para testar sync retroativo
    @unlink($tmpDir . '/trends_history.json');

    // Mock de API Umami
    $GLOBALS['grid402_umami_api_override'] = function (string $date): array {
        return [
            'status' => 'live',
            'visitors' => 20,
            'visits' => 35,
            'pageviews' => 60,
            'bounce_rate' => 50.0,
            'avg_time_sec' => 300,
            'funnel' => ['orders_created' => 5, 'orders_approved' => 1],
            'top_pages' => [],
            'top_countries' => [],
            'utm' => null,
        ];
    };

    $snapshot = grid402_generate_trend_snapshot('2026-12-02', true);
    ta_assert($snapshot['date'] === '2026-12-02', "Data do snapshot deve ser 2026-12-02");
    ta_assert($snapshot['audience']['umami_visitors'] === 20, "Visitantes mockados devem ser 20");
    ta_assert($snapshot['audience']['human_page_views'] === 232, "Page views HTML do dia devem vir de metrics.json (232)");
    ta_assert($snapshot['revenue']['paid_requests'] === 4, "Consultas pagas devem vir de metrics.json['daily'] (4, nunca 10)");
    ta_assert(abs($snapshot['revenue']['today_usdc'] - 0.01) < 0.0001, "Receita USDC deve vir de metrics.json['daily'] (0.01, nunca 0.1550)");
    ta_assert(abs($snapshot['revenue']['today_brl'] - 0.06) < 0.01, "Receita BRL calculada com forex_cache (0.06)");
    ta_assert(abs($snapshot['revenue']['wallets_balance_total_usdc'] - 6.5959) < 0.0001, "Saldo total deve vir do cache real (6.5959, nunca 6.7509)");
    ta_assert(!str_contains($snapshot['summary_headline'], '+-'), "Summary headline não deve conter '+-'");

    // 4. Fallback sem mock de Umami (retorna zeros honestos de Umami mas mantém métricas reais do servidor)
    unset($GLOBALS['grid402_umami_api_override']);
    $fallbackSnapshot = grid402_generate_trend_snapshot('2026-12-01', true);
    ta_assert(
        $fallbackSnapshot['audience']['umami_visitors'] === 0
        && $fallbackSnapshot['audience']['human_page_views'] === 306
        && $fallbackSnapshot['revenue']['paid_requests'] === 3
        && $fallbackSnapshot['revenue']['today_usdc'] === 0.0,
        "Fallback sem Umami mantém dados reais de metrics.json e zera visitantes Umami"
    );

    // 5. Preenchimento retroativo de dias faltantes via grid402_sync_missing_trend_days
    @unlink($tmpDir . '/trends_history.json');
    $tz = new DateTimeZone('America/Sao_Paulo');
    $todayKey = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
    $yesterdayKey = (new DateTimeImmutable('now', $tz))->modify('-1 day')->format('Y-m-d');
    $metricsWithToday = json_decode((string) file_get_contents($tmpDir . '/metrics.json'), true);
    $metricsWithToday['daily'][$yesterdayKey] = ['requests' => 50, 'page_views' => 12, 'paid' => 2, 'usdc' => 0.005];
    $metricsWithToday['daily'][$todayKey] = ['requests' => 80, 'page_views' => 20, 'paid' => 3, 'usdc' => 0.015];
    file_put_contents($tmpDir . '/metrics.json', json_encode($metricsWithToday));

    $syncedToday = grid402_sync_missing_trend_days(7);
    $syncedHistory = grid402_read_trends_history();
    ta_assert(
        isset($syncedHistory['days'][$yesterdayKey])
        && isset($syncedHistory['days'][$todayKey])
        && $syncedToday['revenue']['paid_requests'] === 3,
        "grid402_sync_missing_trend_days preenche ontem faltante e atualiza hoje"
    );

    // 6. Garante ausência de strings hardcoded antigas na UI de tendências
    $cockpitPhp = (string) file_get_contents(__DIR__ . '/../public_html/includes/admin_cockpit_view.php');
    ta_assert(
        !str_contains($cockpitPhp, 'post2_n8n')
        && !str_contains($cockpitPhp, '16.67%')
        && !str_contains($cockpitPhp, '0.1550')
        && !str_contains($cockpitPhp, '6.7509'),
        "admin_cockpit_view.php não contém mais valores hardcoded antigos"
    );

    // 7. Montagem de URL Umami Cloud v1 vs self-hosted
    $uCloud = grid402_umami_build_stats_url('https://cloud.umami.is', 'web-123', 1000, 2000);
    $uApiV1 = grid402_umami_build_stats_url('https://api.umami.is/v1', 'web-123', 1000, 2000);
    $uEmpty = grid402_umami_build_stats_url('', 'web-123', 1000, 2000);
    $uSelf = grid402_umami_build_stats_url('https://umami.selfhosted.example', 'web-123', 1000, 2000);
    ta_assert(
        $uCloud === 'https://api.umami.is/v1/websites/web-123/stats?startAt=1000&endAt=2000'
        && $uApiV1 === 'https://api.umami.is/v1/websites/web-123/stats?startAt=1000&endAt=2000'
        && $uEmpty === 'https://api.umami.is/v1/websites/web-123/stats?startAt=1000&endAt=2000'
        && $uSelf === 'https://umami.selfhosted.example/api/websites/web-123/stats?startAt=1000&endAt=2000',
        "grid402_umami_build_stats_url resolve corretamente Umami Cloud v1 e self-hosted"
    );

    // 8. Parsing de payload Umami (formato Cloud escalar e formato objeto {value: N})
    $parsedScalar = grid402_umami_parse_stats_payload([
        'visitors' => 25,
        'visits' => 40,
        'pageviews' => 90,
        'bounces' => 10,
        'totaltime' => 2400,
    ]);
    $parsedObj = grid402_umami_parse_stats_payload([
        'visitors' => ['value' => 12],
        'visits' => ['value' => 20],
        'pageviews' => ['value' => 50],
        'bounces' => ['value' => 5],
        'totaltime' => ['value' => 600],
    ]);
    ta_assert(
        $parsedScalar['visitors'] === 25
        && $parsedScalar['visits'] === 40
        && $parsedScalar['pageviews'] === 90
        && $parsedScalar['bounce_rate'] === 25.0
        && $parsedScalar['avg_time_sec'] === 60
        && $parsedObj['visitors'] === 12
        && $parsedObj['bounce_rate'] === 25.0
        && $parsedObj['avg_time_sec'] === 30,
        "grid402_umami_parse_stats_payload suporta formatos Cloud v2 escalar e objeto {value}"
    );

    echo "=== Todos os testes de Trend Analyzer passaram! ===\n";
}

try {
    test_trend_analyzer_suite($trendTestTmpDir);
} finally {
    foreach (glob($trendTestTmpDir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($trendTestTmpDir);
}
