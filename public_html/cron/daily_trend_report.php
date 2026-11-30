<?php
declare(strict_types=1);

/**
 * Grid402 // Rotina Diária de Fechamento de Tendências (CLI / Cron)
 *
 * Executa a consolidação de métricas do dia, grava em `private_data/trends_history.json`
 * e despacha alerta executivo no canal do Telegram configurado.
 *
 * Agendamento sugerido: 23:55 BRT (02:55 UTC)
 * Linha de crontab: 55 23 * * * php /caminho/public_html/cron/daily_trend_report.php >/dev/null 2>&1
 */

if (php_sapi_name() !== 'cli' && empty($_SERVER['GRID402_INTERNAL_CRON'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Acesso permitido apenas via CLI ou chamada interna protegida.']);
    exit(1);
}

require_once __DIR__ . '/../x402.php';
require_once __DIR__ . '/../services/x402scan.php';
require_once __DIR__ . '/../services/trend_analyzer.php';

$forced = in_array('--force', $argv ?? [], true);
$snapshot = grid402_generate_trend_snapshot(null, true);

echo "=== Grid402 Trend Snapshot ===\n";
echo "Data: " . $snapshot['date'] . "\n";
echo "Score: " . $snapshot['trend_score'] . "\n";
echo "Receita Hoje: US$ " . number_format($snapshot['revenue']['today_usdc'], 4) . " (R$ " . number_format($snapshot['revenue']['today_brl'], 2, ',', '.') . ")\n";
echo "Consultas Pagas: " . $snapshot['revenue']['paid_requests'] . " (Variação D-1: " . $snapshot['revenue']['comparison_d1_paid_pct'] . "%)\n";
echo "Visitantes Únicos (Umami): " . $snapshot['audience']['umami_visitors'] . " (Variação D-1: " . $snapshot['audience']['comparison_d1_visitors_pct'] . "%)\n";
echo "Saldo Multi-Chain: US$ " . number_format($snapshot['revenue']['wallets_balance_total_usdc'], 4) . "\n";

// Disparo no Telegram se configurado
$creds = function_exists('grid402_resolve_telegram_credentials') ? grid402_resolve_telegram_credentials() : [];
$token = $creds['token'] ?? '';
$chatId = $creds['chat_id'] ?? '';

if (!empty($token) && !empty($chatId)) {
    $msg = "📊 *Grid402 — Relatório Diário de Tendências*\n";
    $msg .= "📅 *Data:* " . $snapshot['date'] . "\n";
    $msg .= "🎯 *Tendência:* *" . $snapshot['trend_score'] . "*\n\n";
    $msg .= "💰 *Faturamento:* US$ " . number_format($snapshot['revenue']['today_usdc'], 4) . " (" . ($snapshot['revenue']['comparison_d1_revenue_pct'] >= 0 ? '+' : '') . $snapshot['revenue']['comparison_d1_revenue_pct'] . "%)\n";
    $msg .= "⚡ *Consultas Pagas:* " . $snapshot['revenue']['paid_requests'] . " pagas\n";
    $msg .= "🏦 *Saldo On-Chain Total:* US$ " . number_format($snapshot['revenue']['wallets_balance_total_usdc'], 4) . " (Base: US$ " . number_format($snapshot['revenue']['wallet_base_usdc'], 4) . " · Solana: US$ " . number_format($snapshot['revenue']['wallet_solana_usdc'], 4) . ")\n\n";
    $msg .= "👥 *Audiência Web (Umami):* " . $snapshot['audience']['umami_visitors'] . " visitantes (" . ($snapshot['audience']['comparison_d1_visitors_pct'] >= 0 ? '+' : '') . $snapshot['audience']['comparison_d1_visitors_pct'] . "%)\n";
    $msg .= "⏱️ *Tempo Médio:* " . gmdate("i\m s\s", $snapshot['audience']['umami_avg_time_sec']) . " · Rejeição: " . $snapshot['audience']['umami_bounce_rate_pct'] . "%\n";
    $msg .= "🌐 *x402scan (30d):* " . $snapshot['revenue']['x402scan_txs_d30'] . " txs · US$ " . number_format($snapshot['revenue']['x402scan_volume_d30_usdc'], 4) . "\n\n";
    $msg .= "🔗 [Abrir Cockpit Admin](https://grid402.online/admin)";

    $ch = @curl_init("https://api.telegram.org/bot{$token}/sendMessage");
    if ($ch) {
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'chat_id' => $chatId,
                'text' => $msg,
                'parse_mode' => 'Markdown',
                'disable_web_page_preview' => true
            ])
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        echo "Telegram Dispatch: " . ($httpCode === 200 ? "OK" : "HTTP $httpCode") . "\n";
    }
} else {
    echo "Telegram: credenciais não configuradas para despacho automático.\n";
}
echo "Concluído com sucesso.\n";
