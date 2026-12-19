<?php
declare(strict_types=1);

/**
 * Grid402 // Rotina Diária de Fechamento de Tendências (CLI / Cron / HTTP Bearer)
 *
 * Executa a consolidação de métricas do dia (e preenche dias recentes faltantes),
 * grava em `private_data/trends_history.json` e despacha alerta executivo no Telegram.
 *
 * Agendamento sugerido: 23:55 BRT (02:55 UTC)
 * Linha de crontab: 55 2 * * * /usr/bin/php /home/u637629962/domains/grid402.online/public_html/cron/daily_trend_report.php >/dev/null 2>&1
 */

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../x402.php';
require_once __DIR__ . '/../services/x402scan.php';
require_once __DIR__ . '/../services/trend_analyzer.php';

$isCli = (php_sapi_name() === 'cli');
$isInternal = !empty($_SERVER['GRID402_INTERNAL_CRON']);
$isAuthorized = false;

if (!$isCli && !$isInternal) {
    if (function_exists('grid402_is_default_secret') && grid402_is_default_secret()) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'error' => 'CronSecretDefaultForbidden',
            'message' => 'O segredo GRID402_CRON_SECRET e o valor default e foi rejeitado em ambiente de producao.',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit(1);
    }

    $headerAuth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($headerAuth === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $headerAuth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }

    $bearerToken = '';
    if (str_starts_with($headerAuth, 'Bearer ')) {
        $bearerToken = trim(substr($headerAuth, 7));
    }

    if ($bearerToken !== '' && defined('GRID402_CRON_SECRET') && hash_equals(GRID402_CRON_SECRET, $bearerToken)) {
        $isAuthorized = true;
    }
} else {
    $isAuthorized = true;
}

if (!$isAuthorized) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'error' => 'Forbidden',
        'message' => 'Acesso permitido apenas via CLI ou HTTP com Bearer GRID402_CRON_SECRET.',
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit(1);
}

$snapshot = function_exists('grid402_sync_missing_trend_days')
    ? grid402_sync_missing_trend_days(7)
    : grid402_generate_trend_snapshot(null, true);

// Disparo no Telegram se configurado
$creds = function_exists('grid402_resolve_telegram_credentials') ? grid402_resolve_telegram_credentials() : [];
$token = trim((string) ($creds['token'] ?? ''));
$chatId = trim((string) ($creds['chat_id'] ?? ''));
$telegramDispatched = false;
$telegramHttpCode = 0;

if ($token !== '' && $chatId !== '' && (string) grid402_env('GRID402_DISABLE_TELEGRAM', '') !== '1') {
    $revD1 = (float) ($snapshot['revenue']['comparison_d1_revenue_pct'] ?? 0.0);
    $visD1 = (float) ($snapshot['audience']['comparison_d1_visitors_pct'] ?? 0.0);
    $revSign = $revD1 >= 0.0 ? '+' : '';
    $visSign = $visD1 >= 0.0 ? '+' : '';

    $msg = "📊 *Grid402 — Relatório Diário de Tendências*\n";
    $msg .= "📅 *Data:* " . $snapshot['date'] . "\n";
    $msg .= "🎯 *Tendência:* *" . $snapshot['trend_score'] . "*\n\n";
    $msg .= "💰 *Faturamento:* US$ " . number_format((float) $snapshot['revenue']['today_usdc'], 4) . " (" . $revSign . number_format($revD1, 1) . "%)\n";
    $msg .= "⚡ *Consultas Pagas:* " . (int) $snapshot['revenue']['paid_requests'] . " pagas\n";
    $msg .= "🏦 *Saldo On-Chain Total:* US$ " . number_format((float) $snapshot['revenue']['wallets_balance_total_usdc'], 4) . " (Base: US$ " . number_format((float) $snapshot['revenue']['wallet_base_usdc'], 4) . " · Solana: US$ " . number_format((float) $snapshot['revenue']['wallet_solana_usdc'], 4) . ")\n\n";
    $umamiLive = (($snapshot['audience']['umami_status'] ?? '') === 'live');
    $humanViews = (int) ($snapshot['audience']['human_page_views'] ?? 0);
    if ($umamiLive) {
        $msg .= "👥 *Audiência Web (Umami):* " . (int) $snapshot['audience']['umami_visitors'] . " visitantes (" . $visSign . number_format($visD1, 1) . "%) · " . $humanViews . " views HTML\n";
        $msg .= "⏱️ *Tempo Médio:* " . gmdate("i\m s\s", (int) ($snapshot['audience']['umami_avg_time_sec'] ?? 0)) . " · Rejeição: " . (float) ($snapshot['audience']['umami_bounce_rate_pct'] ?? 0.0) . "%\n";
    } else {
        $msg .= "👥 *Audiência Web:* " . $humanViews . " views HTML (" . $visSign . number_format($visD1, 1) . "%)\n";
    }
    $msg .= "🌐 *x402scan (30d):* " . (int) $snapshot['revenue']['x402scan_txs_d30'] . " txs · US$ " . number_format((float) $snapshot['revenue']['x402scan_volume_d30_usdc'], 4) . "\n\n";
    $msg .= "🔗 [Abrir Cockpit Admin](https://grid402.online/admin)";

    $ch = @curl_init("https://api.telegram.org/bot{$token}/sendMessage");
    if ($ch) {
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => (string) json_encode([
                'chat_id' => $chatId,
                'text' => $msg,
                'parse_mode' => 'Markdown',
                'disable_web_page_preview' => true
            ])
        ]);
        curl_exec($ch);
        $telegramHttpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $telegramDispatched = ($telegramHttpCode === 200);
    }
}

if (!$isCli && !$isInternal) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    echo json_encode([
        'status' => 'ok',
        'snapshot' => $snapshot,
        'telegram_dispatched' => $telegramDispatched,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit(0);
}

echo "=== Grid402 Trend Snapshot ===\n";
echo "Data: " . $snapshot['date'] . "\n";
echo "Score: " . $snapshot['trend_score'] . "\n";
echo "Receita Hoje: US$ " . number_format((float) $snapshot['revenue']['today_usdc'], 4) . " (R$ " . number_format((float) $snapshot['revenue']['today_brl'], 2, ',', '.') . ")\n";
echo "Consultas Pagas: " . (int) $snapshot['revenue']['paid_requests'] . " (Variação D-1: " . $snapshot['revenue']['comparison_d1_paid_pct'] . "%)\n";
echo "Visitantes Únicos (Umami): " . (int) $snapshot['audience']['umami_visitors'] . " (Variação D-1: " . $snapshot['audience']['comparison_d1_visitors_pct'] . "%)\n";
echo "Saldo Multi-Chain: US$ " . number_format((float) $snapshot['revenue']['wallets_balance_total_usdc'], 4) . "\n";
if ($token !== '' && $chatId !== '') {
    echo "Telegram Dispatch: " . ($telegramDispatched ? "OK" : "HTTP {$telegramHttpCode}") . "\n";
} else {
    echo "Telegram: credenciais não configuradas para despacho automático.\n";
}
echo "Concluído com sucesso.\n";
