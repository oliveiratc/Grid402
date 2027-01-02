<?php
/**
 * Grid402 // View do Cockpit Executivo Administrativo (5 Abas UX + Chart.js v4)
 *
 * Incluido exclusivamente por public_html/admin.php após validação de sessão e CSRF.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    http_response_code(403);
    exit('Acesso direto proibido.');
}

$tvsy = is_array($todayVsYesterday ?? null) ? $todayVsYesterday : [];
$tvsyMetrics = is_array($tvsy['metrics'] ?? null) ? $tvsy['metrics'] : [];
$opHealth = is_array($operationalHealth ?? null) ? $operationalHealth : [];
$alertsList = is_array($alertsBundle['alerts'] ?? null) ? $alertsBundle['alerts'] : [];
$alertsSummary = is_array($alertsBundle['summary'] ?? null) ? $alertsBundle['summary'] : ['high' => 0, 'medium' => 0, 'low' => 0, 'total' => 0];
$serviceRevenueUsdcMap = is_array($metrics['service_revenue_usdc'] ?? null)
    ? $metrics['service_revenue_usdc']
    : (is_array($analytics['service_revenue_usdc'] ?? null) ? $analytics['service_revenue_usdc'] : []);
$totalBotViews = (int) ($metrics['total_bot_views'] ?? ($analytics['total_bot_views'] ?? 0));
$totalChallenges402 = (int) ($metrics['status_counts']['402'] ?? ($analytics['challenge_402_count'] ?? 0));
$countryRevenueList = is_array($countryRevenue ?? null)
    ? $countryRevenue
    : (is_array($analytics['country_revenue'] ?? null) ? $analytics['country_revenue'] : []);

$rapidCount = (int) ($rapidStatus['count'] ?? 0);
$rapidOk = !empty($rapidStatus['configured']);
$tgOk = !empty($tgStatus['configured']);
$tgLast = is_array($tgStatus['last_status'] ?? null) ? $tgStatus['last_status'] : null;
$tgLabel = $tgOk ? 'configurado' : (!empty($tgStatus['disabled']) ? 'desabilitado' : 'não configurado (.env)');
$tgColor = $tgOk ? (($tgLast && empty($tgLast['ok'])) ? '#F59E0B' : '#10B981') : '#EF4444';
$tgSuffix = '';
if ($tgLast) {
    $tgSuffix = !empty($tgLast['ok'])
        ? ' · último HTTP 200'
        : ' · erro: ' . (string) ($tgLast['error'] ?: ('HTTP ' . ($tgLast['http_code'] ?? 0)));
}

$servicesUp = (int) ($opHealth['services_up'] ?? 0);
$canonicalUtilityServices = function_exists('grid402_get_utility_services') ? grid402_get_utility_services() : [];
$servicesTotal = (int) ($opHealth['services_total'] ?? max(1, count($canonicalUtilityServices)));
$uptime30dPct = (float) ($opHealth['uptime_30d_pct'] ?? 100.0);
$slaTargetPct = (float) ($opHealth['sla_target_pct'] ?? 99.5);
$latencyP50Ms = (float) ($opHealth['latency_p50_ms'] ?? ($analytics['latency_p50_ms'] ?? 0.0));
$error5xxCount = (int) ($opHealth['error_5xx_count'] ?? ($analytics['error_5xx_count'] ?? 0));

$passActivity = $cockpitMetrics['pass_activity'];
$passActivityLabel = static fn(string $id): string => htmlspecialchars($passActivity['labels'][$id], ENT_QUOTES, 'UTF-8');

$walletChains = is_array($wallet['chains'] ?? null) ? $wallet['chains'] : [];
$walletTotalUsdc = (float) ($wallet['total_usdc_balance'] ?? ($wallet['usdc_balance'] ?? 0.0));
$walletPolyUsdc = (float) ($walletChains['polygon']['usdc_balance'] ?? 0.0);
$walletArbUsdc = (float) ($walletChains['arbitrum']['usdc_balance'] ?? 0.0);
$walletSolUsdc = (float) ($walletChains['solana']['usdc_balance'] ?? 0.0);
$walletSolSol = (float) ($walletChains['solana']['sol_balance'] ?? 0.0);
$walletSolAtaInit = $walletChains['solana']['ata_initialized'] ?? null;
$facCdpActive = !empty($facStatus['cdp_configured']);
$facSolanaEnabled = !empty($facStatus['solana_enabled']);
$sanctionsAvail = (bool) ($opHealth['sanctions_available'] ?? false);
$sanctionsFreshness = strtoupper((string) ($opHealth['sanctions_freshness'] ?? 'UNAVAILABLE'));
$sanctionsEntities = (int) ($opHealth['sanctions_total_entities'] ?? 0);
$sanctionsAddresses = (int) ($opHealth['sanctions_total_addresses'] ?? 0);
$sanctionsAgeHours = $opHealth['sanctions_age_hours'] ?? null;



$priorityServicesOrder = [
    'dossier', 'kyb-audit', 'cnpj', 'compliance', 'tcu-inidoneos', 'cvm-participants', 'bcb-proibidos',
    'cnj-extract', 'monetary-correction', 'ddd-anatel', 'batch', 'sec-company', 'abn',
    'vuln-audit', 'chain-telemetry', 'x402-guard', 'decripto', 'token-safety', 'prediction-markets',
    'extract', 'email-verify', 'lei', 'ofac', 'notarize', 'global-markets', 'pass', 'pass-emitir',
    'sanctions', 'simples', 'workdays', 'indicators', 'bcb-sgs', 'inflation-br', 'macro-br',
    'holidays', 'forex', 'crypto', 'dns', 'ssl', 'asn', 'cep', 'domain-audit', 'market-snapshot',
    'verify', 'summary',
];
$servicesCatalogOrder = [];
$pricingLookup = ['pass' => 2.0000, 'pass-emitir' => 2.0000, 'verify' => 0.0000, 'summary' => 0.0000];
foreach ($canonicalUtilityServices as $svcKey => $svcMeta) {
    $rawPrice = (string) ($svcMeta['price_usdc'] ?? '0');
    $pricingLookup[$svcKey] = ($svcKey === 'pass') ? 2.0000 : (is_numeric($rawPrice) ? (float) $rawPrice : 0.0050);
}
foreach ($priorityServicesOrder as $svcKey) {
    if (isset($canonicalUtilityServices[$svcKey]) || in_array($svcKey, ['pass-emitir', 'verify'], true)) {
        $servicesCatalogOrder[] = $svcKey;
    }
}
foreach (array_keys($canonicalUtilityServices) as $svcKey) {
    if (!in_array($svcKey, $servicesCatalogOrder, true)) {
        $servicesCatalogOrder[] = $svcKey;
    }
}

$x402scan = is_array($x402scanStats ?? null) ? $x402scanStats : [];
$x402scanStatus = (string) ($x402scan['status'] ?? 'unavailable');
$x402scanUrl = (string) ($x402scan['server_url'] ?? 'https://www.x402scan.com/server/00294038-51ff-4073-ab29-c59fca221a50');
$x402scanOrigin = is_array($x402scan['origin'] ?? null) ? $x402scan['origin'] : [];
$x402scanWallets = is_array($x402scan['wallets'] ?? null) ? $x402scan['wallets'] : [];
$x402scanWin = is_array($x402scan['windows'] ?? null) ? $x402scan['windows'] : [];
$x402scanStatusMeta = [
    'live' => ['label' => 'Ao vivo', 'color' => '#10B981'],
    'cached' => ['label' => 'Cache 5m', 'color' => '#00F0FF'],
    'stale_cache' => ['label' => 'Cache anterior · upstream indisponível', 'color' => '#F59E0B'],
    'unavailable' => ['label' => 'Indisponível', 'color' => '#EF4444'],
][$x402scanStatus] ?? ['label' => 'Indisponível', 'color' => '#EF4444'];
$x402scanMaskAddr = static function (?string $addr): string {
    $a = trim((string) $addr);
    if ($a === '') return '—';
    return strlen($a) <= 12 ? $a : (substr($a, 0, 6) . '...' . substr($a, -4));
};
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <title>Grid402 // Painel de Telemetria e Faturamento</title>
<?php require_once __DIR__ . '/seo_head.php'; grid402_render_seo_head(['private' => true]); ?>
    <!-- Tipografia system font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js" onerror="window.__chartJsLoadFailed=true"></script>
    <?php
    $cockpitCssPath = __DIR__ . '/../assets/css/admin_cockpit.css';
    $cockpitCssVer = is_file($cockpitCssPath) ? (int) filemtime($cockpitCssPath) : time();
    ?>
    <link rel="stylesheet" href="/assets/css/admin_cockpit.css?v=<?php echo $cockpitCssVer; ?>">
</head>
<body>
    <?php require_once __DIR__ . '/admin_nav.php'; grid402_render_admin_nav(['active' => 'overview', 'logout_url' => '/admin?action=logout']); ?>

    <div class="container">
        <?php if ((string)($_GET['recovery'] ?? '') === 'done'): ?>
            <div style="background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.4); color: #10B981; padding: 0.85rem 1.2rem; border-radius: 10px; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.6rem; font-size: 0.9rem;">
                <span>✅</span> <strong>Senha redefinida com sucesso via Telegram!</strong> Suas novas credenciais já estão ativas.
            </div>
        <?php endif; ?>

        <!-- Faixa Executiva Persistente -->
        <section class="exec-header" aria-label="Resumo executivo do sistema">
            <div class="exec-top-row">
                <div class="exec-title-block">
                    <h1>Monitoramento e Faturamento</h1>
                    <div class="exec-subtitle">Cockpit Executivo Grid402 · Operação, Audiência e Receita M2M em tempo real</div>
                </div>
                <div class="exec-actions">
                    <div id="live-indicator-pill" class="live-indicator" title="Atualização automática em segundo plano">
                        <span id="live-pulse-dot" class="pulse-dot"></span>
                        <span id="live-timer-text">Ao Vivo (5s)</span>
                    </div>
                    <a href="/admin?api=export_csv" class="btn-outline" title="Baixar relatório financeiro e telemetria CSV">📥 Exportar CSV</a>
                    <button type="button" id="btn-toggle-settings" class="btn-outline" aria-expanded="false" aria-controls="settings-drawer" onclick="toggleSettingsDrawer()">⚙️ Configurações</button>
                    <button type="button" id="btn-manual-refresh" class="btn-outline" onclick="fetchLiveStats(true); fetchGrowthAdmin(true);">🔄 Atualizar</button>
                </div>
            </div>
            <div class="exec-strip-row">
                <div class="strip-group">
                    <span id="header-services-pill" class="strip-pill <?php echo ($servicesUp >= $servicesTotal && $servicesTotal > 0) ? 'ok' : 'warn'; ?>">
                        🟢 <strong><?php echo $servicesUp . '/' . $servicesTotal; ?> UP</strong> · Uptime 30d: <?php echo number_format($uptime30dPct, 1, ',', '.'); ?>%
                    </span>
                    <span id="header-today-pill" class="strip-pill">
                        Hoje (<?php echo htmlspecialchars((string) ($tvsy['today_label'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>):
                        <strong><?php echo isset($tvsyMetrics['requests']['today']) ? number_format($tvsyMetrics['requests']['today'], 0, ',', '.') : 'N/D'; ?></strong> reqs ·
                        <strong><?php echo isset($tvsyMetrics['page_views']['today']) ? number_format($tvsyMetrics['page_views']['today'], 0, ',', '.') : 'N/D'; ?></strong> views ·
                        <strong><?php echo isset($tvsyMetrics['paid']['today']) ? number_format($tvsyMetrics['paid']['today'], 0, ',', '.') : 'N/D'; ?></strong> registros pagos (legado)
                    </span>
                </div>
                <div class="strip-group" id="header-alerts-strip">
                    <button type="button" id="header-alert-high" class="strip-pill alert-pill-btn <?php echo ((int)$alertsSummary['high'] > 0) ? 'danger' : 'ok'; ?>" onclick="activateTab('tab-resumo')">
                        Alta: <strong><?php echo (int) $alertsSummary['high']; ?></strong>
                    </button>
                    <button type="button" id="header-alert-medium" class="strip-pill alert-pill-btn <?php echo ((int)$alertsSummary['medium'] > 0) ? 'warn' : ''; ?>" onclick="activateTab('tab-resumo')">
                        Média: <strong><?php echo (int) $alertsSummary['medium']; ?></strong>
                    </button>
                    <button type="button" id="header-alert-low" class="strip-pill alert-pill-btn" onclick="activateTab('tab-resumo')">
                        Baixa: <strong><?php echo (int) $alertsSummary['low']; ?></strong>
                    </button>
                </div>
            </div>
        </section>

        <!-- Drawer / Painel de Configurações Operacionais (preserva todos os badges e modais) -->
        <section id="settings-drawer" class="settings-drawer" aria-label="Configurações e Integrações">
            <div class="panel-title" style="margin-bottom: 0;">
                <span>⚙️ Configurações Operacionais e Segurança</span>
                <button type="button" class="btn-outline" onclick="toggleSettingsDrawer(false)">Fechar ✕</button>
            </div>
            <div class="settings-grid">
                <div class="settings-card">
                    <div>
                        <div class="settings-card-title">Facilitador x402 &amp; Coletor</div>
                        <div class="settings-card-status" style="margin-top: 0.35rem;">
                            <div id="runtime-facilitator-badge" style="color:<?php echo ($facStatus['mode'] === 'settle' ? '#10B981' : '#F59E0B'); ?>;">
                                Facilitador x402: <strong><?php echo htmlspecialchars((string)$facStatus['mode'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                (<?php
                                    $facLabel = $facCdpActive ? 'Coinbase CDP (Base) + PayAI' : (($facStatus['host'] !== '' ? $facStatus['host'] : 'local') . ' · ' . $facStatus['auth_mode']);
                                    echo htmlspecialchars($facLabel . ' · ' . (int)($facStatus['multichain_accepts'] ?? 4) . ' chains' . ($facSolanaEnabled ? ' · Solana ON' : ' · Solana OFF'), ENT_QUOTES, 'UTF-8');
                                ?>)
                            </div>
                            <div id="runtime-collector-badge" style="margin-top: 0.25rem; color:<?php echo (!$colStatus['summary_stale'] ? '#10B981' : '#F59E0B'); ?>;">
                                Coletor (/status): <strong><?php
                                    if ($colStatus['summary_age_sec'] === null) {
                                        echo 'ausente';
                                    } elseif ($colStatus['summary_age_sec'] < 120) {
                                        echo $colStatus['summary_age_sec'] . 's atrás';
                                    } else {
                                        echo round($colStatus['summary_age_sec'] / 60) . ' min atrás';
                                    }
                                ?></strong>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="settings-card">
                    <div>
                        <div class="settings-card-title">RapidAPI Bridge</div>
                        <div class="settings-card-status" style="margin-top: 0.35rem;">
                            <span id="runtime-rapidapi-badge" style="color:<?php echo ($rapidOk ? '#10B981' : '#94A3B8'); ?>;">
                                RapidAPI Bridge: <strong><?php echo $rapidOk ? ($rapidCount > 1 ? 'ativo (' . $rapidCount . ' APIs)' : 'ativo') : 'inativo'; ?></strong>
                            </span>
                        </div>
                    </div>
                    <div class="settings-card-actions">
                        <button type="button" id="btn-config-rapidapi" class="btn-outline" onclick="openRapidApiModal()">⚡ Configurar RapidAPI</button>
                    </div>
                </div>

                <div class="settings-card">
                    <div>
                        <div class="settings-card-title">Alertas Telegram (Severidade Alta + 2FA)</div>
                        <div class="settings-card-status" style="margin-top: 0.35rem;">
                            <span id="runtime-telegram-badge" style="color:<?php echo $tgColor; ?>;">
                                Telegram: <strong><?php echo htmlspecialchars($tgLabel, ENT_QUOTES, 'UTF-8'); ?></strong><?php echo htmlspecialchars($tgSuffix, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                    </div>
                    <div class="settings-card-actions">
                        <button type="button" id="btn-config-telegram" class="btn-outline" onclick="openTelegramModal()">⚙️ Configurar Telegram</button>
                        <button type="button" id="btn-test-telegram" class="btn-outline" onclick="triggerTelegramTest()">🔔 Testar Telegram</button>
                    </div>
                </div>

                <div class="settings-card">
                    <div>
                        <div class="settings-card-title">Segurança da Conta e Sessão</div>
                        <div class="settings-card-status" style="margin-top: 0.35rem;">
                            <span id="runtime-security-badge" style="color:<?php echo $twoFactorActive ? '#10B981' : '#38BDF8'; ?>;">
                                Sessão: <strong id="runtime-security-text"><?php echo $twoFactorActive ? '2FA Telegram ativo' : ($twoFactorEnabled ? '2FA aguardando bot' : '2FA desativado'); ?> · 30m timeout · IP/UA vinculado</strong>
                            </span>
                        </div>
                    </div>
                    <div class="settings-card-actions">
                        <button type="button" class="btn-outline" onclick="openPasswordModal()">🔑 Alterar Senha / 2FA</button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Barra de 6 Abas -->
        <div class="tabs-bar" role="tablist" aria-label="Seções do Cockpit Administrativo">
            <button type="button" role="tab" id="btn-tab-resumo" class="tab-btn" aria-selected="true" aria-controls="tab-resumo" data-tab="tab-resumo">📊 Resumo Executivo</button>
            <button type="button" role="tab" id="btn-tab-tendencias" class="tab-btn" aria-selected="false" aria-controls="tab-tendencias" data-tab="tab-tendencias" tabindex="-1">📈 Tendências</button>
            <button type="button" role="tab" id="btn-tab-audiencia" class="tab-btn" aria-selected="false" aria-controls="tab-audiencia" data-tab="tab-audiencia" tabindex="-1">👥 Audiência e Funil</button>
            <button type="button" role="tab" id="btn-tab-receita" class="tab-btn" aria-selected="false" aria-controls="tab-receita" data-tab="tab-receita" tabindex="-1">💰 Receita e Passes</button>
            <button type="button" role="tab" id="btn-tab-saude" class="tab-btn" aria-selected="false" aria-controls="tab-saude" data-tab="tab-saude" tabindex="-1">🩺 Saúde e Alertas <span id="tab-badge-alerts" class="tab-badge"><?php echo (int) $alertsSummary['total']; ?></span></button>
            <button type="button" role="tab" id="btn-tab-eventos" class="tab-btn" aria-selected="false" aria-controls="tab-eventos" data-tab="tab-eventos" tabindex="-1">⚡ Eventos ao Vivo</button>
        </div>

        <!-- ===================================================================== -->
        <!-- ABA 1: RESUMO EXECUTIVO                                               -->
        <!-- ===================================================================== -->
        <section id="tab-resumo" class="tab-panel is-active" role="tabpanel" aria-labelledby="btn-tab-resumo">
            <div id="overview" class="panel">
                <div class="panel-title">
                    <span>Comparativo Hoje vs. Ontem (Fuso BRT)</span>
                    <span class="panel-subtitle" id="tvsy-dates-label">
                        <?php echo htmlspecialchars($tvsy['period_label'], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <div class="table-wrap">
                    <table style="min-width: 580px;">
                        <thead>
                            <tr>
                                <th>Indicador</th>
                                <th>Hoje (parcial)</th>
                                <th>Ontem</th>
                                <th>Acumulado Total</th>
                            </tr>
                        </thead>
                        <tbody id="tvsy-tbody">
                            <?php
                            $tvsyRows = [
                                ['key' => 'paid', 'label' => 'Registros pagos (legado)', 'fmt' => 'int'],
                                ['key' => 'requests', 'label' => 'Chamadas de API (Inclui 402/Sandbox)', 'fmt' => 'int'],
                                ['key' => 'page_views', 'label' => 'Page Views HTML (Humanos)', 'fmt' => 'int'],
                                ['key' => 'bot_views', 'label' => 'Page Views Bots/Crawlers (Filtrados)', 'fmt' => 'int'],
                                ['key' => 'revenue_usdc', 'label' => 'Valor registrado na telemetria (USDC)', 'fmt' => 'usdc'],
                                ['key' => 'revenue_brl', 'label' => 'Estimativa da telemetria (BRL)', 'fmt' => 'brl'],
                                ['key' => 'new_wallets', 'label' => 'Novas Wallets Conectadas', 'fmt' => 'int'],
                            ];
                            foreach ($tvsyRows as $rowSpec):
                                $mRow = $tvsyMetrics[$rowSpec['key']] ?? [];
                                $fmtVal = static function ($v, string $fmt): string {
                                    if ($v === null) return 'N/D';
                                    if ($fmt === 'usdc') return number_format((float) $v, 4, ',', '.') . ' USDC';
                                    if ($fmt === 'brl') return 'R$ ' . number_format((float) $v, 2, ',', '.');
                                    return number_format((int) $v, 0, ',', '.');
                                };
                            ?>
                            <tr>
                                <td style="font-family: var(--font-sans); font-weight: 600; color: #fff;"><?php echo $rowSpec['label']; ?></td>
                                <td><strong><?php echo $fmtVal($mRow['today'] ?? null, $rowSpec['fmt']); ?></strong></td>
                                <td style="color: var(--text-muted);"><?php echo $fmtVal($mRow['yesterday'] ?? null, $rowSpec['fmt']); ?></td>
                                <td style="color: var(--accent);"><?php echo $fmtVal($mRow['total'] ?? null, $rowSpec['fmt']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Indicador Compacto x402scan (30d) -->
            <div id="x402scan-summary-card" class="panel" style="padding: 0.95rem 1.15rem; margin-bottom: 1rem;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.7rem;">
                        <span style="font-weight: 700; color: #fff;">x402scan (Índice Público On-Chain · 30d)</span>
                        <span id="x402scan-summary-badge" style="font-size: 0.72rem; font-family: var(--font-mono); padding: 0.18rem 0.55rem; border-radius: 999px; border: 1px solid <?php echo htmlspecialchars($x402scanStatusMeta['color'], ENT_QUOTES, 'UTF-8'); ?>; color: <?php echo htmlspecialchars($x402scanStatusMeta['color'], ENT_QUOTES, 'UTF-8'); ?>;">
                            <?php echo htmlspecialchars($x402scanStatusMeta['label'], ENT_QUOTES, 'UTF-8'); ?><?php echo !empty($x402scanOrigin['has_x402_v2']) ? ' · x402 v2' : ''; ?>
                        </span>
                    </div>
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 1rem;">
                        <?php
                        $d30Sum = is_array($x402scanWin['d30'] ?? null) ? $x402scanWin['d30'] : [];
                        $d30Txs = $d30Sum['transactions'] ?? null;
                        $d30Vol = $d30Sum['volume_usdc'] ?? null;
                        $d30Buy = $d30Sum['unique_buyers'] ?? null;
                        ?>
                        <span id="x402scan-summary-metrics" style="font-family: var(--font-mono); font-size: 0.85rem; color: #E2E8F0;">
                            <?php if ($d30Txs !== null): ?>
                                <strong><?php echo number_format((int) $d30Txs, 0, ',', '.'); ?></strong> txs ·
                                <strong style="color: #00F0FF;">US$ <?php echo number_format((float) $d30Vol, 4, '.', ''); ?></strong> ·
                                <strong><?php echo (int) $d30Buy; ?></strong> buyers
                            <?php else: ?>
                                Índice x402scan indisponível no momento
                            <?php endif; ?>
                        </span>
                        <a id="x402scan-summary-link" href="<?php echo htmlspecialchars($x402scanUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn-outline" style="font-size: 0.74rem; padding: 0.28rem 0.65rem;">Abrir no x402scan ↗</a>
                    </div>
                </div>
            </div>

            <!-- Indicador Compacto Funil /mcp (7d) -->
            <?php
            $mcpFunnelData = is_array($mcpFunnel ?? null) ? $mcpFunnel : [];
            $mcp7 = is_array($mcpFunnelData['last_7d'] ?? null) ? $mcpFunnelData['last_7d'] : [];
            $mcpAvail = !empty($mcpFunnelData['available']);
            ?>
            <div id="mcp-summary-card" class="panel" style="padding: 0.95rem 1.15rem; margin-bottom: 1rem;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.7rem;">
                        <span style="font-weight: 700; color: #fff;">Funil /mcp (Últimos 7 dias)</span>
                        <span id="mcp-summary-badge" style="font-size: 0.72rem; font-family: var(--font-mono); padding: 0.18rem 0.55rem; border-radius: 999px; border: 1px solid <?php echo $mcpAvail ? '#10B981' : '#94A3B8'; ?>; color: <?php echo $mcpAvail ? '#34D399' : '#94A3B8'; ?>;">
                            <?php echo $mcpAvail ? 'ATIVO · Zero-PII' : 'AGUARDANDO TRÁFEGO'; ?>
                        </span>
                    </div>
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 1rem;">
                        <span id="mcp-summary-metrics" style="font-family: var(--font-mono); font-size: 0.85rem; color: #E2E8F0;">
                            <strong><?php echo number_format((int) ($mcp7['initialize'] ?? 0), 0, ',', '.'); ?></strong> init ·
                            <strong><?php echo number_format((int) ($mcp7['tools_list'] ?? 0), 0, ',', '.'); ?></strong> list ·
                            <strong><?php echo number_format((int) ($mcp7['free_calls'] ?? 0), 0, ',', '.'); ?></strong> free ·
                            <strong><?php echo number_format((int) ($mcp7['challenges_402'] ?? 0), 0, ',', '.'); ?></strong> 402 ·
                            <strong style="color: #34D399;"><?php echo number_format((int) ($mcp7['paid_calls_ok'] ?? 0), 0, ',', '.'); ?></strong> pagas ·
                            <strong style="color: #00F0FF;"><?php echo number_format((float) ($mcp7['conversion_rate_pct'] ?? 0.0), 1, ',', '.'); ?>%</strong> conv.
                        </span>
                        <button type="button" id="mcp-summary-open-btn" class="btn-outline" style="font-size: 0.74rem; padding: 0.28rem 0.65rem; cursor: pointer;">Ver funil /mcp →</button>
                    </div>
                </div>
            </div>

            <!-- Caixa de Pontos de Atenção -->
            <div id="alerts-panel" class="panel">
                <div class="panel-title">
                    <span>Pontos de Atenção Automáticos</span>
                    <span class="panel-subtitle">Severidade Alta notifica automaticamente no Telegram (cooldown 60 min)</span>
                </div>
                <div id="alerts-container" class="alerts-list">
                    <?php if (empty($alertsList)): ?>
                        <div class="alert-item sev-ok">
                            <div class="alert-head"><span class="alert-title">✅ Nenhum ponto de atenção ativo</span></div>
                            <div class="alert-detail">Todos os indicadores operacionais e de conversão estão dentro dos limiares saudáveis.</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($alertsList as $al):
                            $sev = (string) ($al['severity'] ?? 'low');
                            $sevLabel = $sev === 'high' ? 'ALTA' : ($sev === 'medium' ? 'MÉDIA' : 'BAIXA');
                        ?>
                        <div class="alert-item sev-<?php echo htmlspecialchars($sev, ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="alert-head">
                                <span class="sev-tag <?php echo htmlspecialchars($sev, ENT_QUOTES, 'UTF-8'); ?>"><?php echo $sevLabel; ?></span>
                                <span class="alert-title"><?php echo htmlspecialchars((string) ($al['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="alert-detail"><?php echo htmlspecialchars((string) ($al['detail'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="alert-action">→ <?php echo htmlspecialchars((string) ($al['action'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Gráfico Interativo Chart.js v4 + Tabela 14 Dias -->
            <div class="panel">
                <div class="panel-title">
                    <span>Evolução Diária (Últimos 14 Dias)</span>
                    <div class="chart-controls" role="group" aria-label="Alternar série do gráfico 14 dias">
                        <button type="button" class="filter-btn active" data-chart-metric="requests" onclick="setChartMetric('requests')">Requisições</button>
                        <button type="button" class="filter-btn" data-chart-metric="page_views" onclick="setChartMetric('page_views')">Page Views</button>
                        <button type="button" class="filter-btn" data-chart-metric="paid" onclick="setChartMetric('paid')">Registros pagos (legado)</button>
                        <button type="button" class="filter-btn" data-chart-metric="commercial_queries" onclick="setChartMetric('commercial_queries')">Consultas comerciais observadas até o corte</button>
                    </div>
                </div>
                <div class="chart-canvas-wrap" id="chart-14d-wrap">
                    <canvas id="chart-14d-canvas" aria-label="Gráfico temporal dos últimos 14 dias"></canvas>
                </div>
                <div id="chart-14d-fallback" class="chart-fallback">
                    ⚠️ Gráfico interativo Chart.js indisponível no momento (CDN offline ou bloqueada). Consulte a tabela diária completa abaixo.
                </div>

                <div class="table-wrap" style="margin-top: 1rem; max-height: 310px; overflow-y: auto;">
                    <table style="min-width: 540px;">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Requisições</th>
                                <th>Page Views</th>
                                <th>Registros pagos (legado)</th>
                                <th>Consultas comerciais observadas até o corte</th>
                                <th>Telemetria (USDC)</th>
                            </tr>
                        </thead>
                        <tbody id="daily-history-14d-tbody">
                            <?php foreach (array_reverse($dailyHistory14d) as $dRow): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars((string) ($dRow['label'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong> <span style="color: var(--text-muted); font-size: 0.72rem;">(<?php echo htmlspecialchars((string) ($dRow['date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>)</span></td>
                                <td><?php echo number_format((int) ($dRow['requests'] ?? 0), 0, ',', '.'); ?></td>
                                <td><?php echo number_format((int) ($dRow['page_views'] ?? 0), 0, ',', '.'); ?></td>
                                <td><?php echo isset($dRow['legacy_paid']) ? number_format((int) $dRow['legacy_paid'], 0, ',', '.') : 'N/D'; ?></td>
                                <td><?php echo isset($dRow['commercial_queries']) ? number_format((int) $dRow['commercial_queries'], 0, ',', '.') : 'N/D'; ?>
                                    <small><?php echo htmlspecialchars($dRow['commercial_coverage_label'], ENT_QUOTES, 'UTF-8'); ?></small></td>
                                <td>US$ <?php echo number_format((float) ($dRow['usdc'] ?? 0.0), 4, ',', '.'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- ===================================================================== -->
        <!-- ABA TENDÊNCIAS: RELATÓRIO CONSOLIDADO DIÁRIO (UMAMI + M2M + X402SCAN)  -->
        <!-- ===================================================================== -->
        <section id="tab-tendencias" class="tab-panel" role="tabpanel" aria-labelledby="btn-tab-tendencias">
            <?php
            $trendsData = function_exists('grid402_read_trends_history') ? grid402_read_trends_history() : [];
            $trendsDays = is_array($trendsData['days'] ?? null) ? $trendsData['days'] : [];
            krsort($trendsDays);
            $latestTrend = reset($trendsDays) ?: [];
            $rev = $latestTrend['revenue'] ?? [];
            $trendDate = (string) ($latestTrend['date'] ?? '');
            $trendClosed = $trendDate !== '' && substr((string) ($latestTrend['generated_at'] ?? ''), 0, 10) > $trendDate;
            $trendScore = $trendClosed ? (string) ($latestTrend['trend_score'] ?? 'N/D') : 'N/D';
            $aud = $latestTrend['audience'] ?? [];
            ?>
            <div class="panel" style="margin-bottom: 1.5rem;">
                <?php
                $umamiDiagStatus = (string) ($aud['umami_status'] ?? 'unavailable');
                $umamiDiagHttp = isset($aud['umami_http_status']) ? (int) $aud['umami_http_status'] : 0;
                $umamiDiagReason = (string) ($aud['umami_reason'] ?? '');
                if ($umamiDiagStatus === 'live') {
                    $umamiBadgeText = 'Umami API: LIVE';
                    $umamiBadgeColor = '#34D399';
                    $umamiBadgeBorder = '#10B981';
                } elseif ($umamiDiagReason === 'missing_env') {
                    $umamiBadgeText = 'Umami Hobby (API exige Pro) · Visitantes via Zero-DB';
                    $umamiBadgeColor = '#38BDF8';
                    $umamiBadgeBorder = '#0284C7';
                } elseif ($umamiDiagHttp > 0) {
                    $umamiBadgeText = 'Umami API: UNAVAILABLE · HTTP ' . $umamiDiagHttp;
                    $umamiBadgeColor = '#FCA5A5';
                    $umamiBadgeBorder = '#EF4444';
                } elseif ($umamiDiagReason === 'network_error' || $umamiDiagReason === 'curl_init_failed') {
                    $umamiBadgeText = 'Umami API: UNAVAILABLE · erro de rede';
                    $umamiBadgeColor = '#FCA5A5';
                    $umamiBadgeBorder = '#EF4444';
                } else {
                    $umamiBadgeText = 'Umami API: UNAVAILABLE';
                    $umamiBadgeColor = '#FDE68A';
                    $umamiBadgeBorder = '#F59E0B';
                }
                ?>
                <div class="panel-title">
                    <div>
                        <span>Relatório Executivo de Tendências (Diário)</span>
                        <span class="panel-subtitle">Consolidação multi-canal: Umami Web + Grid402 M2M + Índice On-Chain x402scan</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;">
                        <span id="trend-umami-api-badge" style="font-size: 0.72rem; font-family: var(--font-mono); padding: 0.22rem 0.6rem; border-radius: 999px; border: 1px solid <?php echo $umamiBadgeBorder; ?>; color: <?php echo $umamiBadgeColor; ?>;">
                            <?php echo htmlspecialchars($umamiBadgeText, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <button type="button" class="btn-outline" id="btn-force-trend-report" onclick="triggerManualTrendReport()" style="font-size: 0.76rem; padding: 0.35rem 0.75rem; border-color: var(--accent); color: var(--accent);">
                            ⚡ Gerar Relatório Agora
                        </button>
                    </div>
                </div>

                <div class="kpi-grid" style="margin-top: 1rem;">
                    <div class="kpi-card">
                        <div class="kpi-label">Tendência Geral</div>
                        <div class="kpi-value" id="trend-kpi-score" style="color: <?php echo $trendScore === 'ALTA' ? '#10B981' : ($trendScore === 'QUEDA' ? '#EF4444' : '#F59E0B'); ?>;">
                            <?php echo htmlspecialchars($trendScore, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div class="kpi-sub" id="trend-kpi-headline"><?php echo htmlspecialchars($trendClosed ? (string) ($latestTrend['summary_headline'] ?? '') : 'Variação disponível para snapshots de dias encerrados.', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-label">Valor registrado na telemetria (USDC) · Snapshot</div>
                        <div class="kpi-value" id="trend-kpi-rev">US$ <?php echo number_format((float) ($rev['today_usdc'] ?? 0.0), 4); ?></div>
                        <div class="kpi-sub" id="trend-kpi-rev-sub">
                            <?php echo (int) ($rev['paid_requests'] ?? 0); ?> registros pagos (legado)
                        </div>
                    </div>

                    <div class="kpi-card">
                        <?php
                        $viewsDisplay = ((int) ($aud['umami_pageviews'] ?? 0) > 0)
                            ? (int) $aud['umami_pageviews']
                            : (int) ($aud['human_page_views'] ?? 0);
                        $umamiLive = (($aud['umami_status'] ?? 'unavailable') === 'live') || ((int) ($aud['umami_visitors'] ?? 0) > 0);
                        $localUv = (int) ($aud['unique_visitors_local'] ?? 0);
                        $showLocalUv = !$umamiLive && $localUv > 0;
                        ?>
                        <div class="kpi-label" id="trend-kpi-visitors-label"><?php echo $umamiLive ? 'Visitantes Web (Umami 24h)' : ($showLocalUv ? 'Visitantes Únicos 24h (Zero-DB)' : 'Audiência Web 24h (Zero-DB)'); ?></div>
                        <div class="kpi-value" id="trend-kpi-visitors"><?php echo $umamiLive ? (int) ($aud['umami_visitors'] ?? 0) : ($showLocalUv ? $localUv : $viewsDisplay); ?></div>
                        <div class="kpi-sub" id="trend-kpi-visitors-sub">
                            <?php if ($umamiLive): ?><?php echo $viewsDisplay; ?> views<?php elseif ($showLocalUv): ?><?php echo $viewsDisplay; ?> views HTML · <a href="https://cloud.umami.is" target="_blank" rel="noopener noreferrer" style="color: var(--accent);">Umami Hobby ↗</a><?php else: ?>views HTML humanos · <a href="https://cloud.umami.is" target="_blank" rel="noopener noreferrer" style="color: var(--accent);">Umami Hobby ↗</a><?php endif; ?>
                        </div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-label">Saldo Multi-Chain Total</div>
                        <div class="kpi-value" id="trend-kpi-balance" style="color: #00F0FF;">US$ <?php echo number_format((float) ($rev['wallets_balance_total_usdc'] ?? 0.0), 4); ?></div>
                        <div class="kpi-sub" id="trend-kpi-balance-sub">
                            Base: US$ <?php echo number_format((float) ($rev['wallet_base_usdc'] ?? 0.0), 4); ?> · Solana: US$ <?php echo number_format((float) ($rev['wallet_solana_usdc'] ?? 0.0), 4); ?>
                        </div>
                    </div>
                </div>

                <!-- Funil e Telemetria Real -->
                <?php
                $utmData = is_array($latestTrend['utm'] ?? null) ? $latestTrend['utm'] : null;
                ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1rem; margin-top: 1.5rem;">
                    <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px; padding: 1rem;">
                        <a href="#tab-resumo">Ver valores de checkout e assinaturas no Resumo Executivo</a>
                    </div>
                    <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px; padding: 1rem;">
                        <h4 style="margin: 0 0 0.8rem 0; font-size: 0.85rem; color: #fff;">🎯 Telemetria M2M &amp; Origem Web</h4>
                        <div style="font-family: var(--font-mono); font-size: 0.8rem; line-height: 1.8;">
                            <div>Total M2M Acumulado: <strong style="color: #fff;"><?php echo number_format((int) ($aud['m2m_total_requests'] ?? 0), 0, ',', '.'); ?></strong> reqs (<?php echo number_format((int) ($aud['m2m_challenges_402'] ?? 0), 0, ',', '.'); ?> desafios 402)</div>
                            <div>Page Views HTML (Dia): <strong style="color: #00F0FF;"><?php echo (int) ($aud['human_page_views'] ?? 0); ?></strong> · Reqs Dia: <strong><?php echo (int) ($aud['day_requests'] ?? 0); ?></strong></div>
                            <div>Umami / UTM: <strong style="color: <?php echo $utmData ? '#10B981' : 'var(--text-muted)'; ?>;"><?php
                                if ($utmData && !empty($utmData['source'])) {
                                    echo htmlspecialchars((string) $utmData['source'] . ' / ' . (string) ($utmData['campaign'] ?? '—'), ENT_QUOTES, 'UTF-8');
                                } elseif (($aud['umami_status'] ?? 'unavailable') === 'live') {
                                    echo 'Umami conectado (sem UTM no período)';
                                } else {
                                    echo 'Tracker web ativo (Hobby · API exige Pro) · <a href="https://cloud.umami.is" target="_blank" rel="noopener noreferrer" style="color: var(--accent);">Abrir Umami Cloud ↗</a>';
                                }
                            ?></strong></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabela Histórica dos Últimos Dias -->
            <div class="panel">
                <div class="panel-title">
                    <span>Histórico Consolidado de Fechamentos Diários</span>
                    <span class="panel-subtitle">Sincronização diária (Cron 23:55 BRT)</span>
                </div>
                <div style="overflow-x: auto; margin-top: 1rem;">
                    <table class="data-table" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.82rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid var(--border-color); color: var(--text-muted);">
                                <th style="padding: 0.6rem;">Data</th>
                                <th style="padding: 0.6rem;">Tendência</th>
                                <th style="padding: 0.6rem;">Telemetria (USDC)</th>
                                <th style="padding: 0.6rem;">Registros pagos (legado)</th>
                                <th style="padding: 0.6rem;" title="Umami Pro quando ativo; senão contador diário Zero-DB/Zero-PII sem cookies">Visitantes Únicos</th>
                                <th style="padding: 0.6rem;">Visualizações</th>
                                <th style="padding: 0.6rem;">Saldo Total</th>
                            </tr>
                        </thead>
                        <tbody id="trends-history-tbody">
                            <?php if (empty($trendsDays)): ?>
                                <tr><td colspan="7" style="text-align:center; padding: 1rem; color: var(--text-muted);">Nenhum histórico diário disponível ainda.</td></tr>
                            <?php else: ?>
                                <?php foreach ($trendsDays as $dKey => $day): ?>
                                    <?php
                                    $dRev = $day['revenue'] ?? [];
                                    $dAud = $day['audience'] ?? [];
                                    $closed = substr((string) ($day['generated_at'] ?? ''), 0, 10) > $dKey;
                                    $dScore = $closed ? (string) ($day['trend_score'] ?? 'N/D') : 'N/D';
                                    $scoreColor = ($dScore === 'ALTA') ? '#10B981' : (($dScore === 'QUEDA') ? '#EF4444' : '#F59E0B');
                                    $rowViews = ((int) ($dAud['umami_pageviews'] ?? 0) > 0)
                                        ? (int) $dAud['umami_pageviews']
                                        : (int) ($dAud['human_page_views'] ?? 0);
                                    ?>
                                    <tr style="border-bottom: 1px solid rgba(255,255,255,0.04);">
                                        <td style="padding: 0.6rem; font-family: var(--font-mono); font-weight: 600; color: #fff;"><?php echo htmlspecialchars((string) $dKey, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td style="padding: 0.6rem; font-weight: 700; color: <?php echo $scoreColor; ?>;"><?php echo htmlspecialchars($dScore, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td style="padding: 0.6rem; font-family: var(--font-mono); color: #00F0FF; font-weight: 700;">US$ <?php echo number_format((float) ($dRev['today_usdc'] ?? 0), 4); ?></td>
                                        <td style="padding: 0.6rem; font-family: var(--font-mono);"><?php echo (int) ($dRev['paid_requests'] ?? 0); ?></td>
                                        <?php
                                        $rowUmamiUv = (int) ($dAud['umami_visitors'] ?? 0);
                                        $rowLocalUv = (int) ($dAud['unique_visitors_local'] ?? 0);
                                        ?>
                                        <td style="padding: 0.6rem; font-family: var(--font-mono);"><?php
                                            if ($rowUmamiUv > 0) {
                                                echo $rowUmamiUv;
                                            } elseif ($rowLocalUv > 0) {
                                                echo $rowLocalUv . ' <small style="color: var(--text-muted); font-size: 0.68rem;">Zero-DB</small>';
                                            } else {
                                                echo '0';
                                            }
                                        ?></td>
                                        <td style="padding: 0.6rem; font-family: var(--font-mono);"><?php echo $rowViews; ?></td>
                                        <td style="padding: 0.6rem; font-family: var(--font-mono); color: var(--text-muted);">US$ <?php echo number_format((float) ($dRev['wallets_balance_total_usdc'] ?? 0), 4); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- ===================================================================== -->
        <!-- ABA 2: AUDIÊNCIA E FUNIL (GROWTH CONSOLIDADO)                         -->
        <!-- ===================================================================== -->
        <section id="tab-audiencia" class="tab-panel" role="tabpanel" aria-labelledby="btn-tab-audiencia">
            <div class="panel">
                <div class="panel-title">
                    <span>Growth e atividade observada</span>
                    <div style="display: flex; gap: 0.45rem; flex-wrap: wrap;">
                        <a href="/growth_admin" class="btn-outline">⚙️ Configurar / Aprovar Rewards</a>
                        <a href="/growth" class="btn-outline" target="_blank" rel="noopener">Programa Público ↗</a>
                    </div>
                </div>
                <div class="kpi-grid" id="growth-kpi-grid" style="margin-bottom: 0;">
                    <div class="kpi-card">
                        <div class="kpi-title" id="classified-activity-title"><?php echo $passActivityLabel('classified-activity-title'); ?></div>
                        <div class="kpi-value" id="kpi-paid-main" style="color: #34D399;"><?php echo $passActivityLabel('kpi-paid-main'); ?></div>
                        <div class="kpi-sub" id="classified-activity-cutoff"><?php echo $passActivityLabel('classified-activity-cutoff'); ?></div>
                        <div class="kpi-sub" id="kpi-paid-reqs"><?php echo $passActivityLabel('kpi-paid-reqs'); ?></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Chamadas API Reais</div>
                        <div class="kpi-value" id="kpi-total-reqs"><?php echo number_format((int) ($analytics['real_api_requests'] ?? $totalReqs), 0, ',', '.'); ?></div>
                        <div class="kpi-sub" id="kpi-total-reqs-sub">Bruto: <?php echo number_format($totalReqs, 0, ',', '.'); ?> · <?php echo number_format((int) ($metrics['total_crawler_requests'] ?? 0), 0, ',', '.'); ?> crawlers x402</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Page Views HTML (Humanos)</div>
                        <div class="kpi-value" id="kpi-total-visits"><?php echo number_format($totalPageViews, 0, ',', '.'); ?></div>
                        <div class="kpi-sub" id="kpi-today-visits"><?php echo number_format($todayPageViews, 0, ',', '.'); ?> hoje · <?php echo number_format($totalBotViews, 0, ',', '.'); ?> bots filtrados</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Wallets Conectadas</div>
                        <div class="kpi-value" id="growth-wallets"><?php echo number_format((int) ($growthMetrics['wallets_connected'] ?? 0), 0, ',', '.'); ?></div>
                        <div class="kpi-sub" id="growth-paying-sub"><?php echo (int) ($growthMetrics['wallets_paying'] ?? 0); ?> pagantes • <?php echo (int) ($growthMetrics['identified_profiles'] ?? 0); ?> perfis M2M • retenção <?php echo number_format((float) ($growthMetrics['wallet_retention'] ?? 0.0), 1, ',', '.'); ?>%</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Perfis pagantes · aproximação</div>
                        <div class="kpi-value" id="growth-conversion"><?php echo number_format((float) ($growthMetrics['conversion_first_payment'] ?? 0.0), 1); ?>%</div>
                        <div class="kpi-sub">Perfis com operação paga · 2ª operação: <span id="growth-conversion-2"><?php echo number_format((float) ($growthMetrics['conversion_second_payment'] ?? 0.0), 1); ?>%</span></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Valor registrado por carteira · aproximação</div>
                        <div class="kpi-value" id="growth-revenue-wallet">US$ <?php echo number_format((float) ($growthMetrics['revenue_per_wallet_usdc'] ?? 0.0), 4); ?></div>
                        <div class="kpi-sub">Builders: <span id="growth-builders"><?php echo (int) ($growthMetrics['builders_registered'] ?? 0); ?></span> · Referrals: <span id="growth-referrals"><?php echo (int) ($growthMetrics['referrals_registered'] ?? 0); ?></span> · Promo: <span id="growth-promo-credits"><?php echo (int) ($growthMetrics['promo_credits_total'] ?? 0); ?></span></div>
                    </div>
                </div>
            </div>

            <div class="panel" id="panel-page-views-by-route" style="margin-bottom: 1.25rem;">
                <div class="panel-title">
                    <span>Page Views Humanos por Página (Funil Local — Zero-DB)</span>
                    <span class="panel-subtitle">Contagem em tempo real por rota (exclui bots, HEAD e sessões admin)</span>
                </div>
                <div class="table-wrap" style="max-height: 360px; overflow-y: auto;">
                    <table style="min-width: 520px;">
                        <thead>
                            <tr>
                                <th>Rota</th>
                                <th>Papel no Funil</th>
                                <th>Hoje (BRT)</th>
                                <th>Acumulado</th>
                                <th>% Hoje</th>
                            </tr>
                        </thead>
                        <tbody id="page-views-by-route-tbody">
                            <?php
                            $pvRoutes = is_array($pageViewsByRoute ?? null) ? $pageViewsByRoute : [];
                            if (empty($pvRoutes)):
                            ?>
                            <tr>
                                <td colspan="5" style="color: var(--text-muted); text-align: center; padding: 1rem;">
                                    Nenhuma visita humana por rota registrada ainda neste período.
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($pvRoutes as $pvRow):
                                $pvPath = (string) ($pvRow['route'] ?? '/');
                                $isFunnelKey = in_array($pvPath, ['/pass', '/dossie-kyb', '/calculadora-dias-uteis-anbima', '/lote-cnpj', '/verificador-email-b2b'], true);
                            ?>
                            <tr>
                                <td><strong style="color: <?php echo $isFunnelKey ? '#38BDF8' : '#E2E8F0'; ?>;"><?php echo htmlspecialchars($pvPath, ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                <td style="color: <?php echo $isFunnelKey ? '#34D399' : 'var(--text-muted)'; ?>; font-size: 0.82rem;"><?php echo htmlspecialchars((string) ($pvRow['role'] ?? 'Página Pública / SEO'), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td style="color: <?php echo ((int) ($pvRow['today'] ?? 0)) > 0 ? '#34D399' : 'var(--text-muted)'; ?>;"><strong><?php echo number_format((int) ($pvRow['today'] ?? 0), 0, ',', '.'); ?></strong></td>
                                <td><?php echo number_format((int) ($pvRow['total'] ?? 0), 0, ',', '.'); ?></td>
                                <td style="color: var(--text-muted);"><?php echo number_format((float) ($pvRow['share_today_pct'] ?? 0.0), 1, ',', '.'); ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Painel Dedicado: Funil /mcp (Zero-DB / Zero-PII) -->
            <div class="panel" id="panel-mcp-funnel" aria-label="Funil MCP" style="margin-bottom: 1.25rem;">
                <div class="panel-title">
                    <div>
                        <span>Funil /mcp (Hosted MCP · Zero-DB / Zero-PII)</span>
                        <span class="panel-subtitle" id="mcp-funnel-subtitle" style="display: block; margin-top: 0.2rem;">
                            <?php echo !empty($mcpFunnelData['available']) ? 'Contadores dedicados em mcp_metrics.json (resistentes à rotação de logs)' : 'Aguardando primeiras chamadas ao /mcp após deploy (zeros honestos)'; ?>
                            · auto-trial: <?php echo (int) ($mcpFunnelData['auto_trial_daily_limit'] ?? 0); ?>/dia
                        </span>
                    </div>
                    <div role="group" aria-label="Janela de tempo do funil MCP" style="display: flex; gap: 0.35rem; flex-wrap: wrap;">
                        <button type="button" class="btn-outline mcp-win-btn" data-mcp-win="today" aria-pressed="false" style="font-size: 0.74rem; padding: 0.28rem 0.6rem;">Hoje</button>
                        <button type="button" class="btn-outline mcp-win-btn is-active" data-mcp-win="last_7d" aria-pressed="true" style="font-size: 0.74rem; padding: 0.28rem 0.6rem; border-color: var(--accent); color: var(--accent);">Últimos 7 dias</button>
                        <button type="button" class="btn-outline mcp-win-btn" data-mcp-win="total" aria-pressed="false" style="font-size: 0.74rem; padding: 0.28rem 0.6rem;">Acumulado</button>
                    </div>
                </div>
                <div class="kpi-grid" id="mcp-kpi-grid" style="margin-bottom: 1rem;">
                    <div class="kpi-card">
                        <div class="kpi-title">initialize</div>
                        <div class="kpi-value" id="mcp-kpi-init"><?php echo number_format((int) ($mcp7['initialize'] ?? 0), 0, ',', '.'); ?></div>
                        <div class="kpi-sub">Sessões iniciadas</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">tools/list</div>
                        <div class="kpi-value" id="mcp-kpi-list"><?php echo number_format((int) ($mcp7['tools_list'] ?? 0), 0, ',', '.'); ?></div>
                        <div class="kpi-sub">Descoberta de catálogo</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Calls Gratuitas</div>
                        <div class="kpi-value" id="mcp-kpi-free"><?php echo number_format((int) ($mcp7['free_calls'] ?? 0), 0, ',', '.'); ?></div>
                        <div class="kpi-sub">summary / verify / pass_balance</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Desafios HTTP 402</div>
                        <div class="kpi-value" id="mcp-kpi-402" style="color: #F59E0B;"><?php echo number_format((int) ($mcp7['challenges_402'] ?? 0), 0, ',', '.'); ?></div>
                        <div class="kpi-sub">Falhas pagto: <span id="mcp-kpi-failures"><?php echo number_format((int) ($mcp7['payment_failures'] ?? 0), 0, ',', '.'); ?></span></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Calls Pagas (OK)</div>
                        <div class="kpi-value" id="mcp-kpi-paid" style="color: #34D399;"><?php echo number_format((int) ($mcp7['paid_calls_ok'] ?? 0), 0, ',', '.'); ?></div>
                        <div class="kpi-sub">Sandbox: <span id="mcp-kpi-sandbox"><?php echo number_format((int) ($mcp7['sandbox_calls'] ?? 0), 0, ',', '.'); ?></span></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Conversão (402 → Pago)</div>
                        <div class="kpi-value" id="mcp-kpi-conv" style="color: var(--accent);"><?php echo number_format((float) ($mcp7['conversion_rate_pct'] ?? 0.0), 1, ',', '.'); ?>%</div>
                        <div class="kpi-sub">Calls / init: <span id="mcp-kpi-disc"><?php echo number_format((float) ($mcp7['discovery_to_call_pct'] ?? 0.0), 1, ',', '.'); ?>%</span></div>
                    </div>
                </div>
                <div class="analytics-row" style="margin-bottom: 0;">
                    <div class="table-wrap" style="max-height: 290px; overflow-y: auto;">
                        <table style="min-width: 440px;">
                            <thead>
                                <tr>
                                    <th>Top Tool /mcp (acum.)</th>
                                    <th>Free</th>
                                    <th>402</th>
                                    <th>Falhas</th>
                                    <th>Pagas</th>
                                </tr>
                            </thead>
                            <tbody id="mcp-top-tools-tbody">
                                <?php $mcpTopTools = is_array($mcpFunnelData['top_tools'] ?? null) ? $mcpFunnelData['top_tools'] : []; ?>
                                <?php if (empty($mcpTopTools)): ?>
                                <tr><td colspan="5" style="color: var(--text-muted); text-align: center; padding: 0.9rem;">Nenhuma chamada /mcp registrada ainda.</td></tr>
                                <?php else: foreach ($mcpTopTools as $tRow): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars((string) ($tRow['tool'] ?? '_unknown'), ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td><?php echo number_format((int) ($tRow['free'] ?? 0), 0, ',', '.'); ?></td>
                                    <td style="color: #F59E0B;"><?php echo number_format((int) ($tRow['challenges_402'] ?? 0), 0, ',', '.'); ?></td>
                                    <td style="color: #FCA5A5;"><?php echo number_format((int) ($tRow['failures'] ?? 0), 0, ',', '.'); ?></td>
                                    <td style="color: #34D399;"><strong><?php echo number_format((int) ($tRow['paid_ok'] ?? 0), 0, ',', '.'); ?></strong></td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="table-wrap" style="max-height: 290px; overflow-y: auto;">
                        <table style="min-width: 340px;">
                            <thead>
                                <tr>
                                    <th>Falhas /mcp por Categoria</th>
                                    <th>7 dias</th>
                                    <th>Acum.</th>
                                </tr>
                            </thead>
                            <tbody id="mcp-failures-tbody">
                                <?php
                                $mcpFailLabels = is_array($mcpFunnelData['failure_category_labels'] ?? null) ? $mcpFunnelData['failure_category_labels'] : [];
                                $mcpFailTot = is_array($mcpFunnelData['failure_categories']['total'] ?? null) ? $mcpFunnelData['failure_categories']['total'] : [];
                                $mcpFail7d = is_array($mcpFunnelData['failure_categories']['last_7d'] ?? null) ? $mcpFunnelData['failure_categories']['last_7d'] : [];
                                if (empty($mcpFailLabels)):
                                ?>
                                <tr><td colspan="3" style="color: var(--text-muted); text-align: center; padding: 0.9rem;">Sem categorias registradas.</td></tr>
                                <?php else: foreach ($mcpFailLabels as $fk => $flbl):
                                    $v7 = (int) ($mcpFail7d[$fk] ?? 0);
                                    $vt = (int) ($mcpFailTot[$fk] ?? 0);
                                    $isHot = in_array($fk, ['insufficient_funds', 'sandbox_rate_limited'], true) && ($v7 > 0 || $vt > 0);
                                ?>
                                <tr>
                                    <td style="font-family: var(--font-sans); color: <?php echo $isHot ? '#FDE68A' : '#E2E8F0'; ?>;"><?php echo htmlspecialchars((string) $flbl, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td style="color: <?php echo $v7 > 0 ? '#FCA5A5' : 'var(--text-muted)'; ?>;"><?php echo number_format($v7, 0, ',', '.'); ?></td>
                                    <td><?php echo number_format($vt, 0, ',', '.'); ?></td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="analytics-row">
                <div class="panel">
                    <div class="panel-title">
                        <span>Consultas comerciais por serviço</span>
                        <span class="panel-subtitle">Consultas do recorte verificado de hoje · volume bruto e valor registrado são acumulados</span>
                    </div>
                    <div class="table-wrap" style="max-height: 440px; overflow-y: auto;">
                        <table style="min-width: 520px;">
                            <thead>
                                <tr>
                                    <th>Serviço</th>
                                    <th>Comerciais no recorte verificado</th>
                                    <th>Valor registrado</th>
                                    <th>API Bruto</th>
                                    <th>Sinal Comercial</th>
                                </tr>
                            </thead>
                            <tbody id="paid-vs-total-services-tbody">
                                <?php
                                $serviceCounts = $metrics['service_counts'] ?? [];
                                $serviceRowsCombined = [];
                                foreach ($servicesCatalogOrder as $svcKey) {
                                    $commercialMap = $passActivity['commercial_by_service'];
                                    $paidCnt = $commercialMap === null ? null : (int) ($commercialMap[$svcKey] ?? 0);
                                    $realUsdc = round((float) ($serviceRevenueUsdcMap[$svcKey] ?? 0.0), 4);
                                    $serviceRowsCombined[] = [
                                        'service' => $svcKey,
                                        'paid' => $paidCnt,
                                        'real_usdc' => $realUsdc,
                                        'total' => (int) ($serviceCounts[$svcKey] ?? 0),
                                        'price' => (float) ($pricingLookup[$svcKey] ?? 0.0050),
                                    ];
                                }
                                usort($serviceRowsCombined, static fn($a, $b) => ($b['real_usdc'] <=> $a['real_usdc']) ?: ($b['paid'] <=> $a['paid']) ?: ($b['total'] <=> $a['total']));
                                foreach ($serviceRowsCombined as $srRow):
                                    if ($srRow['service'] === 'summary') {
                                        $signalHtml = '<span style="color: var(--text-muted); font-size: 0.72rem;">Gratuito (/status)</span>';
                                    } elseif ($srRow['service'] === 'verify') {
                                        $signalHtml = '<span style="color: var(--text-muted); font-size: 0.72rem;">Gratuito (/api/v1/verify)</span>';
                                    } elseif ($srRow['paid'] === null) {
                                        $signalHtml = '<span class="tag-low-traction">N/D</span>';
                                    } elseif ($srRow['paid'] >= 30) {
                                        $signalHtml = '<span style="color: var(--ok); font-size: 0.72rem; font-weight: 700;">Ativo (Pago)</span>';
                                    } elseif ($srRow['paid'] > 0) {
                                        $signalHtml = '<span style="color: #38BDF8; font-size: 0.72rem; font-weight: 600;">Com tração paga</span>';
                                    } elseif ($srRow['total'] > 0) {
                                        $signalHtml = '<span class="tag-low-traction">Sem consultas comerciais observadas</span>';
                                    } else {
                                        $signalHtml = '<span class="tag-low-traction">Sem tráfego</span>';
                                    }
                                ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($srRow['service'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td style="color: <?php echo $srRow['paid'] > 0 ? '#34D399' : 'var(--text-muted)'; ?>;"><strong><?php echo $srRow['paid'] ?? 'N/D'; ?></strong></td>
                                    <td style="color: <?php echo $srRow['real_usdc'] > 0 ? '#34D399' : 'var(--text-muted)'; ?>;">$<?php echo number_format($srRow['real_usdc'], 4); ?></td>
                                    <td><?php echo number_format($srRow['total'], 0, ',', '.'); ?></td>
                                    <td><?php echo $signalHtml; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-title">
                        <span>Top Agentes / IPs Consumidores (LGPD)</span>
                        <span class="panel-subtitle">Últimas 100 consultas</span>
                    </div>
                    <div class="table-wrap" style="max-height: 440px; overflow-y: auto;">
                        <table style="min-width: 100%;">
                            <thead>
                                <tr>
                                    <th style="width: 32px;">#</th>
                                    <th>IP Mascarado</th>
                                    <th>Total</th>
                                    <th>Perfil</th>
                                    <th>Fav</th>
                                </tr>
                            </thead>
                            <tbody id="top-consumers-tbody">
                                <?php if (empty($topConsumers)): ?>
                                    <tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">Aguardando eventos no buffer.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($topConsumers as $c):
                                        $pCls = 'profile-agent';
                                        if ($c['paid'] > 0) $pCls = 'profile-paid';
                                        elseif ($c['sandbox'] > 0) $pCls = 'profile-sandbox';
                                        elseif ($c['challenges'] > 5) $pCls = 'profile-402';
                                        $rkCls = ($c['rank'] <= 3) ? 'top-' . $c['rank'] : '';
                                        $cCountryFmt = !empty($c['country_code']) && function_exists('grid402_format_country')
                                            ? grid402_format_country((string) $c['country_code'])
                                            : null;
                                    ?>
                                    <tr>
                                        <td><span class="rank-badge <?php echo $rkCls; ?>"><?php echo (int) $c['rank']; ?></span></td>
                                        <td><?php if ($cCountryFmt !== null && $cCountryFmt['code'] !== ''): ?><span title="<?php echo htmlspecialchars($cCountryFmt['name'] . ' (' . $cCountryFmt['code'] . ')', ENT_QUOTES, 'UTF-8'); ?>" style="margin-right: 0.35rem;"><?php echo htmlspecialchars($cCountryFmt['flag'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?><code><?php echo htmlspecialchars((string) $c['ip_masked'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                        <td><strong><?php echo (int) $c['total']; ?></strong> <span style="font-size: 0.7rem; color: var(--text-muted);">(<?php echo (int) $c['paid']; ?>p)</span></td>
                                        <td><span class="tag-profile <?php echo $pCls; ?>"><?php echo htmlspecialchars((string) $c['profile'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        <td><code style="color: var(--accent);"><?php echo htmlspecialchars((string) $c['favorite_service'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="panel">
                <div class="panel-title">Volume Acumulado por Endpoint (43 Micro-Serviços + Rotas Auxiliares)</div>
                <div id="service-bars-container">
                    <?php
                    $maxSvc = max(array_values($serviceCounts) ?: [1]);
                    if ($maxSvc <= 0) $maxSvc = 1;
                    foreach ($servicesCatalogOrder as $s):
                        $cnt = (int) ($serviceCounts[$s] ?? 0);
                        $pct = round(($cnt / $maxSvc) * 100);
                    ?>
                    <div class="bar-row">
                        <span class="bar-label"><?php echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); ?></span>
                        <div class="bar-track"><div class="bar-fill" style="width: <?php echo $pct; ?>%;"></div></div>
                        <span class="bar-count"><?php echo $cnt; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <!-- ===================================================================== -->
        <!-- ABA 3: RECEITA E PASSES                                               -->
        <!-- ===================================================================== -->
        <section id="tab-receita" class="tab-panel" role="tabpanel" aria-labelledby="btn-tab-receita">
            <p class="panel-subtitle" id="kpi-revenue-cutoff"><?php echo htmlspecialchars($revenueLabels['kpi-revenue-cutoff'], ENT_QUOTES, 'UTF-8'); ?></p>
            <div id="passes" class="kpi-grid">
                <?php
                $revenueCards = [
                    ['BRL aprovado · Mercado Pago', 'kpi-commercial-brl', 'mp_orders.json · Acumulado até o corte'],
                    ['USD aprovado · Stripe', 'kpi-commercial-usd', 'stripe_orders.json · Acumulado até o corte'],
                    ['USDC comercial confirmado', 'kpi-commercial-usdc', 'Acumulado · Fonte comercial deduplicada indisponível'],
                    ['Valor registrado na telemetria · Acumulado', 'kpi-total-usdc', 'metrics.json', 'kpi-total-brl'],
                    ['Valor registrado na telemetria · Hoje (parcial)', 'kpi-today-usdc', 'metrics.json · 00h até o corte', 'kpi-today-brl'],
                    ['Valor registrado por operação marcada como paga', 'kpi-arpu-usdc', 'metrics.json · Acumulado', 'kpi-arpu-base'],
                    ['Proporção de registros pagos entre pagos e 402', 'kpi-conversion', 'metrics.json · Acumulado', 'kpi-paid-share-base'],
                ];
                foreach ($revenueCards as $card):
                    [$title, $valueId, $source] = $card;
                    $subId = $card[3] ?? null;
                ?>
                <div class="kpi-card">
                    <div class="kpi-title"><?php echo $title; ?></div>
                    <div class="kpi-value" id="<?php echo $valueId; ?>"><?php echo htmlspecialchars($revenueLabels[$valueId], ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php if ($subId !== null): ?>
                        <div class="kpi-sub" id="<?php echo $subId; ?>"><?php echo htmlspecialchars($revenueLabels[$subId], ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <div class="kpi-sub"><?php echo $source; ?></div>
                </div>
                <?php endforeach; ?>
                <div class="kpi-card">
                    <div class="kpi-title">
                        <span>Saldo On-Chain (Base)</span>
                        <span id="kpi-rpc-status" style="font-size: 0.68rem; font-family: var(--font-mono); color: <?php echo !empty($wallet['rpc_operational']) ? '#10B981' : '#F59E0B'; ?>;"><?php echo !empty($wallet['rpc_operational']) ? 'RPC ATIVO' : 'CACHE OFFLINE'; ?></span>
                    </div>
                    <div class="kpi-value" id="kpi-wallet-usdc">US$ <?php echo number_format((float)($wallet['usdc_balance'] ?? 0.0), 4); ?></div>
                    <div class="kpi-sub" id="kpi-wallet-eth">Reserva Gas: <?php echo number_format((float)($wallet['eth_balance'] ?? 0.0), 5); ?> ETH · Total Multi-Chain: <strong>US$ <?php echo number_format($walletTotalUsdc, 4); ?></strong></div>
                    <div class="kpi-sub" id="kpi-wallet-multichain" style="font-size: 0.7rem; font-family: var(--font-mono); margin-top: 0.25rem;">
                        Poly: $<?php echo number_format($walletPolyUsdc, 4); ?> · Arb: $<?php echo number_format($walletArbUsdc, 4); ?> · Sol: $<?php echo number_format($walletSolUsdc, 4); ?> (<?php echo number_format($walletSolSol, 4); ?> SOL)<?php
                            if ($walletSolAtaInit === false) {
                                echo ' <span style="color:#F59E0B;">(ATA ausente)</span>';
                            } elseif ($walletSolAtaInit === true) {
                                echo ' <span style="color:#10B981;">(ATA OK)</span>';
                            }
                            echo $facSolanaEnabled
                                ? ' <span style="color:#10B981;">· x402 ON</span>'
                                : ' <span style="color:#94A3B8;">· x402 OFF</span>';
                        ?>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-title">Session Passes comerciais · ativos / emitidos no cadastro</div>
                    <div class="kpi-value" id="kpi-passes-active"><?php echo $passActivityLabel('kpi-passes-active'); ?></div>
                    <div class="kpi-sub" id="kpi-wallet-passes"><?php echo $passActivityLabel('kpi-wallet-passes'); ?></div>
                    <div class="kpi-sub" id="session-pass-query-breakdown"><?php echo $passActivityLabel('session-pass-query-breakdown'); ?></div>
                </div>
            </div>

            <!-- Emissor Autenticado de Partner / Test Session Pass (Zero-Revenue / Spend Controls Travados) -->
            <div id="partner-pass-issuer-panel" class="panel" style="margin-bottom: 1rem;">
                <div class="panel-title">
                    <span>🎟️ Emitir Partner / Test Session Pass</span>
                    <span class="panel-subtitle">Emissão interna de QA com limites travados e classificação pela referência gerada pelo servidor.</span>
                </div>
                <form id="partner-pass-form" onsubmit="submitPartnerTestPass(event)" style="display:flex; flex-wrap:wrap; gap:0.65rem; align-items:flex-end;">
                    <div style="flex:1 1 160px;">
                        <label for="pp-label" style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:0.25rem;">Parceiro / Rótulo</label>
                        <input type="text" id="pp-label" name="partner_label" value="agentsettle" maxlength="40" required style="width:100%; background:#060B19; border:1px solid var(--border); border-radius:6px; padding:0.45rem 0.6rem; color:var(--text-main); font-size:0.82rem; font-family:var(--font-mono);" />
                    </div>
                    <div style="flex:0 1 110px;">
                        <label for="pp-credits" style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:0.25rem;">Créditos (1–500)</label>
                        <input type="number" id="pp-credits" name="credits" value="100" min="1" max="500" required style="width:100%; background:#060B19; border:1px solid var(--border); border-radius:6px; padding:0.45rem 0.6rem; color:var(--text-main); font-size:0.82rem; font-family:var(--font-mono);" />
                    </div>
                    <div style="flex:0 1 120px;">
                        <label for="pp-daily" style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:0.25rem;">Limite diário</label>
                        <input type="number" id="pp-daily" name="daily_limit" value="25" min="1" max="500" required style="width:100%; background:#060B19; border:1px solid var(--border); border-radius:6px; padding:0.45rem 0.6rem; color:var(--text-main); font-size:0.82rem; font-family:var(--font-mono);" />
                    </div>
                    <div style="flex:0 1 110px;">
                        <label for="pp-days" style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:0.25rem;">Validade (dias)</label>
                        <input type="number" id="pp-days" name="validity_days" value="30" min="1" max="90" required style="width:100%; background:#060B19; border:1px solid var(--border); border-radius:6px; padding:0.45rem 0.6rem; color:var(--text-main); font-size:0.82rem; font-family:var(--font-mono);" />
                    </div>
                    <div style="flex:1 1 200px;">
                        <label for="pp-endpoints" style="display:block; font-size:0.74rem; color:var(--text-muted); margin-bottom:0.25rem;">Endpoints permitidos (vazio = todos)</label>
                        <input type="text" id="pp-endpoints" name="allowed_endpoints" value="ofac,lei" placeholder="ex.: ofac,lei (vazio = todos)" style="width:100%; background:#060B19; border:1px solid var(--border); border-radius:6px; padding:0.45rem 0.6rem; color:var(--text-main); font-size:0.82rem; font-family:var(--font-mono);" />
                    </div>
                    <div>
                        <button type="submit" id="btn-issue-partner-pass" class="btn-outline" style="font-size:0.8rem; padding:0.48rem 0.85rem;">🎟️ Emitir Test Pass</button>
                    </div>
                </form>
                <div id="partner-pass-feedback" role="status" aria-live="polite" style="display:none; margin-top:0.65rem; font-size:0.78rem;"></div>
                <div id="partner-pass-result" style="display:none; margin-top:0.75rem; background:#060B19; border:1px solid var(--border); border-radius:8px; padding:0.75rem 0.9rem; font-family:var(--font-mono); font-size:0.76rem;">
                    <div style="display:flex; flex-wrap:wrap; gap:0.5rem; align-items:center; justify-content:space-between;">
                        <span id="pp-token-output" style="color:#10B981; word-break:break-all;"></span>
                        <button type="button" class="btn-outline" style="font-size:0.72rem; padding:0.25rem 0.55rem;" onclick="copyPartnerPassToken()">📋 Copiar Token</button>
                    </div>
                    <div id="pp-summary-output" style="color:var(--text-muted); margin-top:0.35rem;"></div>
                    <div id="pp-curl-output" style="color:#93C5FD; margin-top:0.35rem; word-break:break-all;"></div>
                </div>
            </div>

            <!-- Painel x402scan — Índice Público On-Chain -->
            <div id="x402scan-panel" class="panel" style="margin-bottom: 1rem;">
                <div class="panel-title">
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.65rem;">
                        <span>x402scan — Índice Público On-Chain</span>
                        <span id="x402scan-v2-badge" style="font-size: 0.72rem; font-family: var(--font-mono); padding: 0.16rem 0.5rem; border-radius: 999px; background: rgba(0, 240, 255, 0.1); border: 1px solid rgba(0, 240, 255, 0.35); color: #00F0FF;">
                            <?php echo !empty($x402scanOrigin['has_x402_v2']) ? 'x402 v2 ativo' : 'x402'; ?>
                        </span>
                        <span id="x402scan-status-badge" style="font-size: 0.72rem; font-family: var(--font-mono); color: <?php echo htmlspecialchars($x402scanStatusMeta['color'], ENT_QUOTES, 'UTF-8'); ?>;">
                            <?php echo htmlspecialchars($x402scanStatusMeta['label'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                    <a id="x402scan-link" href="<?php echo htmlspecialchars($x402scanUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn-outline" style="font-size: 0.72rem; padding: 0.28rem 0.65rem;">Ver servidor no x402scan ↗</a>
                </div>
                <div class="panel-subtitle" style="margin: -0.35rem 0 0.75rem;">
                    Contabiliza apenas liquidações x402 on-chain indexadas publicamente pelo x402scan (não inclui compras Pix/Mercado Pago).
                </div>
                <div class="table-wrap">
                    <table style="min-width: 560px;">
                        <thead>
                            <tr>
                                <th>Janela</th>
                                <th>Transações</th>
                                <th>Volume (USDC)</th>
                                <th>Compradores Únicos</th>
                                <th>Última Liquidação Indexada</th>
                            </tr>
                        </thead>
                        <tbody id="x402scan-tbody">
                            <?php
                            $x402WinLabels = [
                                'd1' => 'Últimas 24h (1d)',
                                'd7' => 'Últimos 7 dias (7d)',
                                'd30' => 'Últimos 30 dias (30d)',
                            ];
                            foreach ($x402WinLabels as $wKey => $wTitle):
                                $wRow = is_array($x402scanWin[$wKey] ?? null) ? $x402scanWin[$wKey] : [];
                                $wTxs = $wRow['transactions'] ?? null;
                                $wVol = $wRow['volume_usdc'] ?? null;
                                $wBuy = $wRow['unique_buyers'] ?? null;
                                $wTs = $wRow['latest_tx_at'] ?? null;
                            ?>
                            <tr data-x402scan-win="<?php echo htmlspecialchars($wKey, ENT_QUOTES, 'UTF-8'); ?>">
                                <td style="font-family: var(--font-sans); font-weight: 600; color: #fff;"><?php echo htmlspecialchars($wTitle, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td style="font-family: var(--font-mono);"><?php echo $wTxs !== null ? number_format((int) $wTxs, 0, ',', '.') : '—'; ?></td>
                                <td style="font-family: var(--font-mono); color: #00F0FF; font-weight: 700;"><?php echo $wVol !== null ? ('US$ ' . number_format((float) $wVol, 4, '.', '')) : '—'; ?></td>
                                <td style="font-family: var(--font-mono);"><?php echo $wBuy !== null ? (int) $wBuy : '—'; ?></td>
                                <td style="font-family: var(--font-mono); font-size: 0.78rem; color: var(--text-muted);"><?php echo $wTs !== null ? htmlspecialchars((string) $wTs, ENT_QUOTES, 'UTF-8') : '—'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div style="display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0.5rem; margin-top: 0.65rem; font-size: 0.74rem; font-family: var(--font-mono); color: var(--text-muted);">
                    <span id="x402scan-wallets-meta">
                        Carteiras: EVM <?php echo htmlspecialchars($x402scanMaskAddr($x402scanWallets['evm'] ?? null), ENT_QUOTES, 'UTF-8'); ?> · Solana <?php echo htmlspecialchars($x402scanMaskAddr($x402scanWallets['solana'] ?? null), ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <span id="x402scan-origin-updated">
                        Atualizado no índice: <?php echo !empty($x402scanOrigin['updated_at']) ? htmlspecialchars((string) $x402scanOrigin['updated_at'], ENT_QUOTES, 'UTF-8') : '—'; ?>
                    </span>
                </div>
            </div>

            <div class="analytics-row">
                <div class="panel">
                    <div class="panel-title">
                        <span>Origem dos Pagamentos</span>
                        <a href="/admin?api=export_csv&amp;scope=paid" class="btn-outline" style="font-size: 0.72rem; padding: 0.28rem 0.6rem;">📥 CSV de registros pagos (legado)</a>
                    </div>
                    <div class="panel-subtitle" style="margin: -0.35rem 0 0.65rem;">Contadores acumulados legados e novas classes de Session Pass. RapidAPI Hub fatura em USD na plataforma externa.</div>
                    <div id="payment-source-bars-container">
                        <?php
                        $sourceCounts = $metrics['payment_sources'] ?? [];
                        $maxSource = max(array_values(array_map('intval', $sourceCounts)) ?: [0]);
                        if ($maxSource <= 0) $maxSource = 1;
                        $totalSource = array_sum(array_map('intval', $sourceCounts));
                        foreach ($paymentSourceLabels as $srcKey => $srcLabel):
                            $cnt = (int) ($sourceCounts[$srcKey] ?? 0);
                            if ($cnt === 0 && $srcKey === 'unknown') continue;
                            $widthPct = round(($cnt / $maxSource) * 100);
                            $sharePct = $totalSource > 0 ? round(($cnt / $totalSource) * 100) : 0;
                        ?>
                        <div class="bar-row" data-source-key="<?php echo htmlspecialchars($srcKey, ENT_QUOTES, 'UTF-8'); ?>">
                            <span class="bar-label wide"><?php echo htmlspecialchars($srcLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                            <div class="bar-track"><div class="bar-fill" style="width: <?php echo $widthPct; ?>%;"></div></div>
                            <span class="bar-count"><?php echo $cnt; ?> (<?php echo $sharePct; ?>%)</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-title">
                        <span>Valor registrado por serviço (equivalente em USDC)</span>
                        <span class="panel-subtitle">Valores registrados na telemetria · contagens pagas do acumulado legado</span>
                    </div>
                    <div id="service-revenue-bars-container">
                        <?php
                        $paidServiceRevRows = array_values(array_filter($serviceRevenue, static function (array $sr): bool {
                            return ((float) ($sr['real_usdc'] ?? 0.0) > 0.0)
                                || ((float) ($sr['estimated_usdc'] ?? 0.0) > 0.0)
                                || ((int) ($sr['paid_count'] ?? 0) > 0);
                        }));
                        $maxRev = 0.0001;
                        foreach ($paidServiceRevRows as $sr) {
                            $v = (float) ($sr['real_usdc'] ?? $sr['estimated_usdc'] ?? 0.0);
                            if ($v > $maxRev) $maxRev = $v;
                        }
                        if (empty($paidServiceRevRows)):
                        ?>
                        <div style="font-size: 0.8rem; color: var(--text-muted); padding: 0.65rem 0;">
                            Nenhum valor por serviço disponível na telemetria.
                        </div>
                        <?php
                        else:
                            foreach (array_slice($paidServiceRevRows, 0, 10) as $sr):
                                $revVal = (float) ($sr['real_usdc'] ?? $sr['estimated_usdc'] ?? 0.0);
                                $paidCnt = (int) ($sr['paid_count'] ?? 0);
                                $revPct = $revVal > 0.0 ? round(($revVal / $maxRev) * 100) : 0;
                        ?>
                        <div class="bar-row">
                            <span class="bar-label wide"><?php echo htmlspecialchars((string) $sr['service'], ENT_QUOTES, 'UTF-8'); ?> <small style="color: var(--text-muted);">(<?php echo $paidCnt; ?> pagas)</small></span>
                            <div class="bar-track"><div class="bar-fill" style="width: <?php echo $revPct; ?>%; background: linear-gradient(90deg, #10B981, #00F0FF);"></div></div>
                            <span class="bar-count">$<?php echo number_format($revVal, 4); ?></span>
                        </div>
                        <?php
                            endforeach;
                        endif;
                        ?>
                    </div>
                </div>
            </div>

            <div id="country-revenue-panel" class="panel" style="margin-top: 1rem;">
                <div class="panel-title">
                    <span>Valor registrado por país</span>
                    <span class="panel-subtitle">Pagamentos reais acumulados · geolocalização Zero-PII por origem de rede</span>
                </div>
                <div id="country-revenue-bars-container">
                    <?php
                    $maxCountryRev = 0.0001;
                    foreach ($countryRevenueList as $cr) {
                        $v = (float) ($cr['revenue_usdc'] ?? 0.0);
                        if ($v > $maxCountryRev) $maxCountryRev = $v;
                    }
                    if (empty($countryRevenueList)):
                    ?>
                    <div style="font-size: 0.8rem; color: var(--text-muted); padding: 0.65rem 0;">
                        Nenhum faturamento por país registrado até o momento (novas compras Pix, x402 e Web3 passam a contabilizar o país de origem).
                    </div>
                    <?php
                    else:
                        foreach (array_slice($countryRevenueList, 0, 15) as $cr):
                            $cCode = (string) ($cr['code'] ?? 'UNKNOWN');
                            $cFlag = (string) ($cr['flag'] ?? '🌐');
                            $cName = (string) ($cr['name'] ?? 'Não identificado');
                            $cPaid = (int) ($cr['paid_count'] ?? 0);
                            $cRev = (float) ($cr['revenue_usdc'] ?? 0.0);
                            $cShare = (float) ($cr['share_pct'] ?? 0.0);
                            $cBarPct = $cRev > 0.0 ? max(3, (int) round(($cRev / $maxCountryRev) * 100)) : ($cPaid > 0 ? 5 : 0);
                            $cDisplayLabel = $cCode !== 'UNKNOWN' ? ($cFlag . ' ' . $cName . ' (' . $cCode . ')') : ($cFlag . ' ' . $cName);
                    ?>
                    <div class="bar-row" data-country-code="<?php echo htmlspecialchars($cCode, ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="bar-label wide"><?php echo htmlspecialchars($cDisplayLabel, ENT_QUOTES, 'UTF-8'); ?> <small style="color: var(--text-muted);">(<?php echo $cPaid; ?> pagas)</small></span>
                        <div class="bar-track"><div class="bar-fill" style="width: <?php echo $cBarPct; ?>%; background: linear-gradient(90deg, #38BDF8, #10B981);"></div></div>
                        <span class="bar-count">$<?php echo number_format($cRev, 4); ?> (<?php echo number_format($cShare, 1, ',', '.'); ?>%)</span>
                    </div>
                    <?php
                        endforeach;
                    endif;
                    ?>
                </div>
            </div>
        </section>

        <!-- ===================================================================== -->
        <!-- ABA 4: SAÚDE E ALERTAS                                                -->
        <!-- ===================================================================== -->
        <section id="tab-saude" class="tab-panel" role="tabpanel" aria-labelledby="btn-tab-saude">
            <div class="panel">
                <div class="panel-title">
                    <span>Matriz de Saúde Operacional Consolidada</span>
                    <span class="panel-subtitle">SLA alvo: <?php echo number_format($slaTargetPct, 1, ',', '.'); ?>% (Best-Effort)</span>
                </div>
                <div class="health-grid">
                    <div class="health-tile">
                        <div class="health-label">Serviços Operantes</div>
                        <div class="health-val" id="health-services-up" style="color: <?php echo ($servicesUp >= $servicesTotal && $servicesTotal > 0) ? '#10B981' : '#F59E0B'; ?>;"><?php echo $servicesUp . '/' . $servicesTotal; ?> UP</div>
                        <div class="health-sub" id="health-uptime-30d">Uptime 30d: <?php echo number_format($uptime30dPct, 2, ',', '.'); ?>%</div>
                    </div>
                    <div class="health-tile">
                        <div class="health-label">SLA / Sucesso Técnico</div>
                        <div class="health-val" id="kpi-sla-tech" style="color: <?php echo $error5xxCount === 0 ? '#10B981' : '#EF4444'; ?>;"><?php echo $technicalSuccessRate; ?>%</div>
                        <div class="health-sub" id="kpi-latency-p95"><?php echo $error5xxCount === 0 ? 'Sem erros 5xx' : ($error5xxCount . ' erro(s) 5xx'); ?> · Latência p95: <?php echo number_format($latencyP95Ms, 1, ',', '.'); ?> ms</div>
                    </div>
                    <div class="health-tile">
                        <div class="health-label">Latência p50 / p95</div>
                        <div class="health-val" id="health-latencies"><?php echo number_format($latencyP50Ms, 1, ',', '.'); ?> / <?php echo number_format($latencyP95Ms, 1, ',', '.'); ?> ms</div>
                        <div class="health-sub">Janela circular (até 200 amostras)</div>
                    </div>
                    <div class="health-tile">
                        <div class="health-label">Coletor (/status)</div>
                        <div class="health-val" id="health-collector-val" style="color: <?php echo !$colStatus['summary_stale'] ? '#10B981' : '#EF4444'; ?>;"><?php echo !$colStatus['summary_stale'] ? 'SAUDÁVEL' : 'ATRASADO'; ?></div>
                        <div class="health-sub" id="health-collector-sub"><?php echo $colStatus['summary_age_sec'] === null ? 'Ausente' : ('Atualizado há ' . (int) $colStatus['summary_age_sec'] . 's'); ?></div>
                    </div>
                    <div class="health-tile">
                        <div class="health-label">Facilitador x402</div>
                        <div class="health-val" id="health-facilitator-val" style="color: <?php echo $facStatus['mode'] === 'settle' ? '#10B981' : '#F59E0B'; ?>;"><?php echo htmlspecialchars($facCdpActive ? 'CDP + PAYAI' : strtoupper((string) $facStatus['mode']), ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="health-sub" id="health-facilitator-sub"><?php echo htmlspecialchars(($facStatus['host'] ?: 'local') . ' · ' . (int) ($facStatus['multichain_accepts'] ?? 4) . ' chains' . ($facSolanaEnabled ? ' · Solana ON' : ''), ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="health-tile">
                        <div class="health-label">Índice de Sanções (5 Blocos)</div>
                        <div class="health-val" id="health-sanctions-val" style="color: <?php echo ($sanctionsAvail && $sanctionsFreshness === 'FRESH') ? '#10B981' : ($sanctionsAvail ? '#F59E0B' : '#EF4444'); ?>;"><?php echo htmlspecialchars($sanctionsAvail ? $sanctionsFreshness : 'AUSENTE', ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="health-sub" id="health-sanctions-sub"><?php echo $sanctionsAvail ? (number_format($sanctionsEntities, 0, ',', '.') . ' ent. · ' . number_format($sanctionsAddresses, 0, ',', '.') . ' wallets' . ($sanctionsAgeHours !== null ? ' · ' . number_format((float) $sanctionsAgeHours, 1, ',', '.') . 'h' : '')) : 'Fail-closed ativo (/ofac 503)'; ?></div>
                        <div style="margin-top:0.55rem; display:flex; flex-wrap:wrap; gap:0.4rem; align-items:center;">
                            <button type="button" id="btn-sync-sanctions" class="btn-outline" style="font-size:0.75rem; padding:0.32rem 0.65rem;" onclick="triggerSanctionsSync()">🔄 Sincronizar Agora</button>
                            <input type="file" id="input-dfat-xlsx" accept=".xlsx" style="display:none;" onchange="uploadDfatXlsx(this)">
                            <button type="button" id="btn-upload-dfat" class="btn-outline" style="font-size:0.75rem; padding:0.32rem 0.65rem;" onclick="document.getElementById('input-dfat-xlsx')?.click()">📤 Importar XLSX DFAT</button>
                        </div>
                        <div style="margin-top:0.3rem;">
                            <a href="https://www.dfat.gov.au/international-relations/security/sanctions/consolidated-list" target="_blank" rel="noopener noreferrer" style="font-size:0.7rem; color:#38BDF8; text-decoration:none;">Baixar XLSX oficial (dfat.gov.au) ↗</a>
                            <div id="sync-sanctions-feedback" role="status" aria-live="polite" style="font-size:0.72rem; margin-top:0.25rem; color:#94A3B8; display:none; overflow-wrap:anywhere; word-break:break-word; line-height:1.35;"></div>
                        </div>
                    </div>
                    <div class="health-tile">
                        <div class="health-label">RapidAPI / Telegram / RPC</div>
                        <div class="health-val" id="health-integrations-val" style="font-size: 0.92rem; color: #38BDF8;">
                            RapidAPI: <?php echo $rapidOk ? ('OK (' . max(1, $rapidCount) . ')') : 'OFF'; ?> · TG: <?php echo $tgOk ? 'OK' : 'OFF'; ?>
                        </div>
                        <div class="health-sub" id="health-rpc-sub">Base Mainnet RPC: <?php echo !empty($wallet['rpc_operational']) ? 'Operacional' : 'Indisponível'; ?></div>
                    </div>
                    <?php
                    $bk = is_array($backupHealth ?? null) ? $backupHealth : [];
                    $bkStatus = (string) ($bk['status'] ?? 'never');
                    $bkLabels = [
                        'ok' => 'OK',
                        'degraded' => 'DEGRADADO',
                        'stale' => 'ATRASADO (>28h)',
                        'failed' => 'FALHA',
                        'never' => 'AGUARDANDO',
                    ];
                    $bkColors = [
                        'ok' => '#10B981',
                        'degraded' => '#F59E0B',
                        'stale' => '#F59E0B',
                        'failed' => '#EF4444',
                        'never' => '#94A3B8',
                    ];
                    $bkLabel = $bkLabels[$bkStatus] ?? strtoupper($bkStatus);
                    $bkColor = $bkColors[$bkStatus] ?? '#94A3B8';
                    $bkSizeKb = number_format(((int) ($bk['size_bytes'] ?? 0)) / 1024, 1, ',', '.');
                    $bkFiles = (int) ($bk['files_count'] ?? 0);
                    $bkLocalTxt = !empty($bk['local_ok']) ? 'Local OK' : 'Local OFF';
                    $bkTgTxt = !empty($bk['telegram_configured']) ? (!empty($bk['telegram_ok']) ? 'TG OK' : 'TG ERRO') : 'TG OFF';
                    $bkGhTxt = !empty($bk['github_configured']) ? (!empty($bk['github_ok']) ? 'GitHub OK' : 'GitHub ERRO') : 'GitHub OFF';
                    $bkGcsTxt = !empty($bk['gcs_configured']) ? (!empty($bk['gcs_ok']) ? ' · GCS OK' : ' · GCS ERRO') : '';
                    $bkWhenTxt = !empty($bk['last_success_at']) ? date('d/m H:i', strtotime((string) $bk['last_success_at'])) : 'Nunca executado';
                    ?>
                    <div class="health-tile">
                        <div class="health-label">Backup Zero-DB (Local + Off-site)</div>
                        <div class="health-val" id="health-backup-val" style="color: <?php echo $bkColor; ?>;"><?php echo htmlspecialchars($bkLabel, ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="health-sub" id="health-backup-sub"><?php echo htmlspecialchars($bkWhenTxt . ' · ' . $bkSizeKb . ' KB (' . $bkFiles . ' arq.) · ' . $bkLocalTxt . ' · ' . $bkTgTxt . ' · ' . $bkGhTxt . $bkGcsTxt, ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <?php
                    $subSt = is_array($subscriptionStats ?? null) ? $subscriptionStats : [];
                    $subActive = (int) ($subSt['active_count'] ?? 0);
                    $subMrr = number_format((float) ($subSt['mrr_brl'] ?? 0.0), 2, ',', '.');
                    $subRen = (int) ($subSt['renewals_total'] ?? 0);
                    $subTop = (int) ($subSt['topups_total'] ?? 0);
                    ?>
                    <div class="health-tile">
                        <div class="health-label">Assinaturas &amp; Recargas (BRL)</div>
                        <div class="health-val" id="health-sub-val" style="color: #00F0FF;"><?php echo $subActive; ?> ativas · R$ <?php echo $subMrr; ?>/mês</div>
                        <div class="health-sub" id="health-sub-sub"><?php echo $subRen; ?> ciclos renovados · <?php echo $subTop; ?> recargas (top-ups)</div>
                    </div>
                </div>
            </div>

            <div class="analytics-row">
                <div class="panel">
                    <div class="panel-title">Distribuição de Status HTTP</div>
                    <div id="status-bars-container">
                        <?php
                        $statusCounts = $metrics['status_counts'] ?? [];
                        $totalRequests = (int) ($metrics['total_requests'] ?? 0);
                        $statusSum = array_sum(array_map('intval', $statusCounts));
                        $residual = $totalRequests - $statusSum;
                        $displayStatusCounts = $statusCounts;
                        if ($residual > 0) {
                            $displayStatusCounts['outros'] = (int) (($displayStatusCounts['outros'] ?? 0) + $residual);
                        }
                        $status400 = (int) ($displayStatusCounts['400'] ?? 0);
                        if ($status400 > 0) {
                            $invalidProof400 = min($status400, (int) ($metrics['failure_categories']['invalid_proof'] ?? 0));
                            $badRequest400 = max(0, $status400 - $invalidProof400);
                            unset($displayStatusCounts['400']);
                            if ($invalidProof400 > 0) {
                                $displayStatusCounts['400_proof'] = $invalidProof400;
                            }
                            if ($badRequest400 > 0) {
                                $displayStatusCounts['400_param'] = $badRequest400;
                            }
                        }
                        $totalStatus = array_sum(array_map('intval', $displayStatusCounts)) ?: 1;
                        $statuses = [
                            '200' => ['label' => '200 OK', 'color' => '#10B981'],
                            '402' => ['label' => '402 Desafio', 'color' => '#F59E0B'],
                            '403' => ['label' => '403 Replay', 'color' => '#EF4444'],
                            '400_proof' => ['label' => '400 Prova inválida', 'color' => '#F97316'],
                            '400_param' => ['label' => '400 Parâmetro inválido', 'color' => '#FB923C'],
                            '429' => ['label' => '429 Limite sandbox', 'color' => '#A855F7'],
                        ];
                        foreach (array_keys($displayStatusCounts) as $extraCode) {
                            if (!isset($statuses[(string) $extraCode])) {
                                $statuses[(string) $extraCode] = [
                                    'label' => ($extraCode === 'outros' ? 'Histórico pré-24/11 (sem status)' : $extraCode . ' Outros'),
                                    'color' => '#64748B',
                                ];
                            }
                        }
                        foreach ($statuses as $code => $info):
                            if (!isset($displayStatusCounts[$code]) && !in_array((string) $code, ['200', '402', '403'], true)) {
                                continue;
                            }
                            $cnt = (int) ($displayStatusCounts[$code] ?? 0);
                            $pct = round(($cnt / $totalStatus) * 100);
                        ?>
                        <div class="bar-row">
                            <span class="bar-label wide"><?php echo htmlspecialchars($info['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <div class="bar-track"><div class="bar-fill" style="width: <?php echo $pct; ?>%; background: <?php echo $info['color']; ?>;"></div></div>
                            <span class="bar-count"><?php echo $cnt; ?> (<?php echo $pct; ?>%)</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-title">Falhas de Pagamento por Categoria</div>
                    <div id="failure-bars-container">
                        <?php
                        $failureCounts = $metrics['failure_categories'] ?? [];
                        $maxFailure = max(array_values(array_map('intval', $failureCounts)) ?: [0]);
                        if ($maxFailure <= 0) $maxFailure = 1;
                        $totalFailure = array_sum(array_map('intval', $failureCounts));
                        foreach ($failureCategoryLabels as $failKey => $failLabel):
                            $cnt = (int) ($failureCounts[$failKey] ?? 0);
                            if ($cnt === 0 && $failKey === 'unknown') continue;
                            $widthPct = round(($cnt / $maxFailure) * 100);
                            $sharePct = $totalFailure > 0 ? round(($cnt / $totalFailure) * 100) : 0;
                        ?>
                        <div class="bar-row" data-failure-key="<?php echo htmlspecialchars($failKey, ENT_QUOTES, 'UTF-8'); ?>">
                            <span class="bar-label wide"><?php echo htmlspecialchars($failLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                            <div class="bar-track"><div class="bar-fill" style="width: <?php echo $widthPct; ?>%; background: linear-gradient(90deg, #EF4444, #F59E0B);"></div></div>
                            <span class="bar-count"><?php echo $cnt; ?> (<?php echo $sharePct; ?>%)</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div id="payment-failures-panel" class="panel">
                <div class="panel-title">
                    <span>Diagnóstico Real de Falhas de Pagamento (payment_failures.json · Zero-PII)</span>
                    <span class="panel-subtitle">Últimas 50 de até 500 falhas reais (separa rajadas sintéticas de pagadores reais)</span>
                </div>
                <?php
                $pfSumTotal = (int) ($paymentFailuresSummary['total'] ?? count($recentPaymentFailures));
                $pfSumPayer = (int) ($paymentFailuresSummary['payer_failure'] ?? 0);
                $pfSumProbe = (int) ($paymentFailuresSummary['compliance_probe'] ?? 0);
                ?>
                <div class="feed-toolbar" style="margin-bottom: 0.75rem;">
                    <div class="filter-group">
                        <button type="button" class="filter-btn active" id="pf-filter-btn-all" onclick="setPaymentFailureFilter('all')">Todos (<span id="pf-count-all"><?php echo $pfSumTotal; ?></span>)</button>
                        <button type="button" class="filter-btn" id="pf-filter-btn-payer" onclick="setPaymentFailureFilter('payer_failure')">💳 Pagadores Reais (<span id="pf-count-payer"><?php echo $pfSumPayer; ?></span>)</button>
                        <button type="button" class="filter-btn" id="pf-filter-btn-probe" onclick="setPaymentFailureFilter('compliance_probe')">🤖 Probes Conformidade (<span id="pf-count-probe"><?php echo $pfSumProbe; ?></span>)</button>
                    </div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Horário (BRT · UTC)</th>
                                <th>Serviço</th>
                                <th>HTTP</th>
                                <th>Origem / Classe</th>
                                <th>Motivo Exato (Sanitizado)</th>
                            </tr>
                        </thead>
                        <tbody id="payment-failures-tbody">
                            <?php if (empty($recentPaymentFailures)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--ok); padding: 1.25rem;">Nenhuma falha real de pagamento registrada recentemente.</td>
                            </tr>
                            <?php else: ?>
                                <?php foreach (array_slice($recentPaymentFailures, 0, 20) as $pf):
                                    $pfDualTs = grid402_admin_format_brt_utc((string) ($pf['ts'] ?? ''), false);
                                    $pfOrigin = (($pf['failure_origin'] ?? 'payer_failure') === 'compliance_probe') ? 'compliance_probe' : 'payer_failure';
                                ?>
                                <tr class="pf-row" data-failure-origin="<?php echo $pfOrigin; ?>">
                                    <td style="white-space: nowrap;">
                                        <div><?php echo htmlspecialchars($pfDualTs['brt'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php if ($pfDualTs['utc'] !== ''): ?>
                                        <div style="font-size: 0.7rem; color: var(--text-muted);"><?php echo htmlspecialchars($pfDualTs['utc'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?php echo htmlspecialchars((string) ($pf['service'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td><span class="tag-status status-<?php echo (int) ($pf['status'] ?? 402); ?>">HTTP <?php echo (int) ($pf['status'] ?? 402); ?></span></td>
                                    <td>
                                        <div><?php echo htmlspecialchars((string) ($pf['payment_source'] ?? 'unknown'), ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php if ($pfOrigin === 'compliance_probe'): ?>
                                        <span class="tag-status" style="margin-top: 0.25rem; display: inline-block; background: rgba(148,163,184,0.16); color: #CBD5E1; border: 1px solid rgba(148,163,184,0.35);">Probe Conformidade</span>
                                        <?php else: ?>
                                        <span class="tag-status" style="margin-top: 0.25rem; display: inline-block; background: rgba(245,158,11,0.16); color: #FCD34D; border: 1px solid rgba(245,158,11,0.4);">Pagador Real</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-family: var(--font-mono); font-size: 0.78rem; color: #FCA5A5; word-break: break-word;">
                                        <div><?php echo htmlspecialchars((string) ($pf['error'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php if (!empty($pf['proof_diag'])): ?>
                                        <div style="font-size: 0.72rem; color: var(--text-muted); margin-top: 0.25rem;"><?php echo htmlspecialchars((string) $pf['proof_diag'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- ===================================================================== -->
        <!-- ABA 5: EVENTOS AO VIVO                                                -->
        <!-- ===================================================================== -->
        <section id="tab-eventos" class="tab-panel" role="tabpanel" aria-labelledby="btn-tab-eventos">
            <div id="recent-pulse-panel" class="panel">
                <div class="panel-title">
                    <span>Pulso Operacional Recente (Janela de <?php echo (int) ($recentPulse['buffer_total'] ?? 0); ?> Eventos)</span>
                    <span id="pulse-window-badge" style="font-size: 0.75rem; font-family: var(--font-mono); color: var(--accent);">
                        1h: <?php echo (int) ($recentPulse['last_1h_count'] ?? 0); ?> reqs • 6h: <?php echo (int) ($recentPulse['last_6h_count'] ?? 0); ?> • 24h: <?php echo (int) ($recentPulse['last_24h_count'] ?? 0); ?>
                    </span>
                </div>
                <div class="kpi-grid" style="margin-bottom: 0.75rem;">
                    <div class="kpi-card">
                        <div class="kpi-title">Descoberta 402 vs. Falhas</div>
                        <div class="kpi-value" id="pulse-402-clean" style="color: #F59E0B;"><?php echo (int) ($recentPulse['challenge_402_clean'] ?? 0); ?> <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 500;">desafios</span></div>
                        <div class="kpi-sub" id="pulse-payment-failures"><?php echo (int) ($recentPulse['payment_failures'] ?? 0); ?> falhas • <?php echo (int) ($recentPulse['paid_count'] ?? 0); ?> registros pagos recentes (legado)</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Sandbox / Gratuitas</div>
                        <div class="kpi-value" id="pulse-sandbox-free" style="color: #A855F7;"><?php echo (int) ($recentPulse['sandbox_count'] ?? 0); ?> <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 500;">sandbox</span></div>
                        <div class="kpi-sub" id="pulse-free-sub"><?php echo (int) ($recentPulse['free_count'] ?? 0); ?> chamadas gratuitas (summary/status)</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-title">Erros Recentes (exceto 402)</div>
                        <div class="kpi-value" id="pulse-errors-recent" style="color: <?php echo ((int) ($recentPulse['error_non_402_count'] ?? 0) === 0) ? '#10B981' : '#EF4444'; ?>;"><?php echo (int) ($recentPulse['error_non_402_count'] ?? 0); ?></div>
                        <div class="kpi-sub" id="pulse-errors-sub"><?php echo ((int) ($recentPulse['error_non_402_count'] ?? 0) === 0) ? 'Zero 400/403/5xx nos últimos eventos' : 'Verificar feed recente abaixo'; ?></div>
                    </div>
                </div>
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                    <span style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600;">Top serviços sondados recentemente:</span>
                    <div id="pulse-top-services" style="display: flex; flex-wrap: wrap; gap: 0.45rem;">
                        <?php if (empty($recentPulse['top_recent_services'])): ?>
                            <span style="font-size: 0.78rem; color: var(--text-muted);">Sem eventos recentes</span>
                        <?php else: ?>
                            <?php foreach ($recentPulse['top_recent_services'] as $item): ?>
                                <span style="font-size: 0.74rem; font-family: var(--font-mono); padding: 0.2rem 0.55rem; border-radius: 999px; background: rgba(0, 240, 255, 0.08); border: 1px solid rgba(0, 240, 255, 0.25); color: #E2E8F0;">
                                    <?php echo htmlspecialchars((string) $item['service'], ENT_QUOTES, 'UTF-8'); ?>: <strong><?php echo (int) $item['count']; ?></strong>
                                </span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div id="telemetry" class="panel">
                <div class="panel-title">
                    <div>
                        <span>Feed de Consultas Recentes (Buffer de 100 Eventos)</span>
                        <span style="font-size: 0.78rem; font-weight: normal; color: var(--text-muted); margin-left: 0.5rem;" id="last-updated-text">Atualizado há instantes</span>
                    </div>
                    <a href="/admin?api=export_csv" class="btn-outline" style="font-size: 0.74rem; padding: 0.32rem 0.65rem;">📥 Exportar CSV</a>
                </div>

                <div class="feed-toolbar">
                    <div class="filter-group">
                        <button type="button" class="filter-btn active" id="filter-btn-all" onclick="setFeedFilter('all')">Todos (<span id="count-all">0</span>)</button>
                        <button type="button" class="filter-btn" id="filter-btn-paid" onclick="setFeedFilter('paid')">Registros pagos (legado) (<span id="count-paid">0</span>)</button>
                        <button type="button" class="filter-btn" id="filter-btn-commercial" onclick="setFeedFilter('commercial')">Comerciais (<span id="count-commercial">0</span>)</button>
                        <button type="button" class="filter-btn" id="filter-btn-qa" onclick="setFeedFilter('qa')">QA (<span id="count-qa">0</span>)</button>
                        <button type="button" class="filter-btn" id="filter-btn-promotion" onclick="setFeedFilter('promotion')">Promoção (<span id="count-promotion">0</span>)</button>
                        <button type="button" class="filter-btn" id="filter-btn-unknown" onclick="setFeedFilter('unknown')">Sem classificação (<span id="count-unknown">0</span>)</button>
                        <button type="button" class="filter-btn" id="filter-btn-sandbox" onclick="setFeedFilter('sandbox')">🧪 Sandbox (<span id="count-sandbox">0</span>)</button>
                        <button type="button" class="filter-btn" id="filter-btn-challenge" onclick="setFeedFilter('challenge_402')">🟡 Desafios 402 (<span id="count-challenge">0</span>)</button>
                        <button type="button" class="filter-btn" id="filter-btn-blocked" onclick="setFeedFilter('blocked_403')">🔴 Bloqueados 403 (<span id="count-blocked">0</span>)</button>
                    </div>
                    <div class="search-wrap">
                        <input type="text" id="feed-search-input" class="search-input" placeholder="Buscar por serviço, país, IP ou hash..." aria-label="Buscar no feed de consultas" oninput="applyFeedSearch()">
                        <span id="feed-visible-count" style="font-size: 0.74rem; color: var(--text-muted); white-space: nowrap;">Mostrando 0 de 0</span>
                    </div>
                </div>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Horário (BRT · UTC)</th>
                                <th>Serviço</th>
                                <th>Status</th>
                                <th>Tipo</th>
                                <th>Origem / Falha</th>
                                <th>Valor (USDC)</th>
                                <th>Transação On-Chain</th>
                                <th>País</th>
                                <th>IP Requisitante (LGPD)</th>
                            </tr>
                        </thead>
                        <tbody id="recent-events-tbody">
                            <?php
                            $events = $metrics['recent_events'] ?? [];
                            if (empty($events)):
                            ?>
                            <tr id="no-events-row">
                                <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2rem;">Nenhuma consulta registrada até o momento.</td>
                            </tr>
                            <?php else: ?>
                                <?php foreach (array_slice($events, 0, 25) as $ev):
                                    $evType = grid402_admin_event_activity_type($ev);
                                    $st = (int) ($ev['status'] ?? 200);
                                    $evDualTs = grid402_admin_format_brt_utc((string) ($ev['timestamp'] ?? ''), true);
                                ?>
                                <tr class="event-row" data-type="<?php echo htmlspecialchars($evType, ENT_QUOTES, 'UTF-8'); ?>">
                                    <td style="white-space: nowrap;">
                                        <div><?php echo htmlspecialchars($evDualTs['brt'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php if ($evDualTs['utc'] !== ''): ?>
                                        <div style="font-size: 0.7rem; color: var(--text-muted);"><?php echo htmlspecialchars($evDualTs['utc'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?php echo htmlspecialchars((string) ($ev['service'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td><span class="tag-status status-<?php echo $st; ?>">HTTP <?php echo $st; ?></span></td>
                                    <td>
                                        <?php if ($evType === 'paid'): ?>
                                            <span class="tag-paid">PAGO (LEGADO)</span>
                                        <?php elseif ($evType === 'commercial'): ?>
                                            <span class="tag-paid">COMERCIAL</span>
                                        <?php elseif ($evType === 'qa'): ?>
                                            <span class="tag-source">QA</span>
                                        <?php elseif ($evType === 'promotion'): ?>
                                            <span class="tag-source">PROMOÇÃO</span>
                                        <?php elseif ($evType === 'unknown'): ?>
                                            <span class="tag-source">SEM CLASSIFICAÇÃO</span>
                                        <?php elseif ($evType === 'sandbox'): ?>
                                            <span class="tag-status status-sandbox">SANDBOX (demo)</span>
                                        <?php elseif ($evType === 'challenge_402'): ?>
                                            <span class="tag-status status-402">DESAFIO 402</span>
                                        <?php elseif ($evType === 'blocked_403'): ?>
                                            <span class="tag-status status-403">BLOQUEADO 403</span>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted); font-size: 0.74rem;">GRATUITO</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $evFailure = (string) ($ev['failure_category'] ?? '');
                                        $evSource = (string) ($ev['payment_source'] ?? '');
                                        if ($evFailure !== '' && $evFailure !== 'unknown') {
                                            $failLbl = $failureCategoryLabels[$evFailure] ?? $evFailure;
                                            echo '<span class="tag-failure">' . htmlspecialchars($failLbl, ENT_QUOTES, 'UTF-8') . '</span>';
                                        } elseif ($evSource !== '' && $evSource !== 'unknown') {
                                            $srcLbl = $paymentSourceLabels[$evSource] ?? $evSource;
                                            echo '<span class="tag-source">' . htmlspecialchars($srcLbl, ENT_QUOTES, 'UTF-8') . '</span>';
                                        } else {
                                            echo '<span style="color: var(--text-muted);">-</span>';
                                        }
                                        ?>
                                    </td>
                                    <td><?php echo !empty($ev['is_paid']) ? '$' . htmlspecialchars((string) ($ev['price_usdc'] ?? '0.0000'), ENT_QUOTES, 'UTF-8') : '-'; ?></td>
                                    <td>
                                        <?php
                                        $evTx = (string) ($ev['settlement_tx'] ?? '');
                                        if ($evTx === '') $evTx = (string) ($ev['tx_hash'] ?? '');
                                        if ($evTx !== ''):
                                            $isEvmHexTx = (bool) preg_match('/^0x[a-f0-9]{64}$/i', $evTx);
                                            $isSolanaTx = !$isEvmHexTx && (bool) preg_match('/^[1-9A-HJ-NP-Za-km-z]{64,96}$/', $evTx);
                                            $txExplorerBase = 'https://basescan.org/tx/';
                                            if ($isSolanaTx || $evSource === 'solana_spl') $txExplorerBase = 'https://solscan.io/tx/';
                                            elseif ($evSource === 'evm_polygon') $txExplorerBase = 'https://polygonscan.com/tx/';
                                            elseif ($evSource === 'evm_arbitrum') $txExplorerBase = 'https://arbiscan.io/tx/';
                                            elseif ($evSource === 'evm_optimism') $txExplorerBase = 'https://optimistic.etherscan.io/tx/';
                                            elseif ($evSource === 'evm_ethereum') $txExplorerBase = 'https://etherscan.io/tx/';
                                            $txExplorerUrl = $txExplorerBase . rawurlencode($evTx);
                                        ?>
                                            <?php if ($isEvmHexTx || $isSolanaTx): ?>
                                                <a href="<?php echo htmlspecialchars($txExplorerUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" class="tx-link"><?php echo htmlspecialchars(substr($evTx, 0, 8) . '...' . substr($evTx, -6), ENT_QUOTES, 'UTF-8'); ?> ↗</a>
                                            <?php else: ?>
                                                <span style="color: var(--text-muted);"><?php echo htmlspecialchars(substr($evTx, 0, 14), ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="white-space: nowrap;">
                                        <?php
                                        $evCcRaw = isset($ev['country_code']) ? (string) $ev['country_code'] : '';
                                        $evCountryFmt = ($evCcRaw !== '' && function_exists('grid402_format_country'))
                                            ? grid402_format_country($evCcRaw)
                                            : null;
                                        if ($evCountryFmt !== null && $evCountryFmt['code'] !== ''):
                                        ?>
                                            <span title="<?php echo htmlspecialchars($evCountryFmt['name'], ENT_QUOTES, 'UTF-8'); ?>" style="font-family: var(--font-mono); font-size: 0.76rem; color: #E2E8F0;"><?php echo htmlspecialchars($evCountryFmt['short'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="color: var(--text-muted);"><?php echo htmlspecialchars((string) ($ev['ip_masked'] ?? 'xxx.xxx.xxx.xxx'), ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>

    <!-- Modal de Segurança e Alteração de Senha do Operador -->
    <div id="password-modal-overlay" class="modal-overlay" onclick="handlePasswordOverlayClick(event)">
        <div class="modal-card">
            <div class="modal-header">
                <span class="modal-title">🔑 Segurança, Conta e 2FA</span>
                <button type="button" class="modal-close" onclick="closePasswordModal()">✕</button>
            </div>
            <form id="change-password-form" onsubmit="submitPasswordChange(event)" style="padding: 1.4rem;">
                <div id="password-modal-alert" style="display: none; padding: 0.65rem 0.85rem; border-radius: 6px; font-size: 0.82rem; margin-bottom: 1rem;"></div>
                <div class="form-group" style="margin-bottom: 1rem;">
                    <label for="modal-new-user" style="display: block; font-size: 0.82rem; margin-bottom: 0.35rem; color: #fff;">Usuário Administrador</label>
                    <input type="text" id="modal-new-user" minlength="3" class="search-input" style="max-width: 100%; width: 100%;" value="<?php echo htmlspecialchars($currentAdminUser, ENT_QUOTES, 'UTF-8'); ?>" autocomplete="username">
                </div>
                <div class="form-group" style="margin-bottom: 1rem; padding: 0.65rem 0.85rem; background: rgba(0, 240, 255, 0.06); border: 1px solid rgba(0, 240, 255, 0.2); border-radius: 6px;">
                    <label style="display: flex; align-items: center; gap: 0.6rem; font-size: 0.82rem; color: #fff; cursor: pointer; margin: 0;">
                        <input type="checkbox" id="modal-2fa-telegram" <?php echo $twoFactorEnabled ? 'checked' : ''; ?> style="width: 16px; height: 16px; accent-color: var(--accent);">
                        <span>Exigir código 2FA no Telegram (@GRIG402BOT) a cada login</span>
                    </label>
                </div>
                <div class="form-group" style="margin-bottom: 1rem;">
                    <label for="modal-curr-pass" style="display: block; font-size: 0.82rem; margin-bottom: 0.35rem; color: #fff;">Senha Atual (obrigatória para autorizar)</label>
                    <input type="password" id="modal-curr-pass" required class="search-input" style="max-width: 100%; width: 100%;" autocomplete="current-password">
                </div>
                <div class="form-group" style="margin-bottom: 1rem;">
                    <label for="modal-new-pass" style="display: block; font-size: 0.82rem; margin-bottom: 0.35rem; color: #fff;">Nova Senha (min. 8 caracteres — deixe em branco para manter a atual)</label>
                    <input type="password" id="modal-new-pass" minlength="8" class="search-input" style="max-width: 100%; width: 100%;" autocomplete="new-password">
                </div>
                <div class="form-group" style="margin-bottom: 1.25rem;">
                    <label for="modal-confirm-pass" style="display: block; font-size: 0.82rem; margin-bottom: 0.35rem; color: #fff;">Confirmar Nova Senha</label>
                    <input type="password" id="modal-confirm-pass" minlength="8" class="search-input" style="max-width: 100%; width: 100%;" autocomplete="new-password">
                </div>
                <div style="display: flex; gap: 0.75rem; justify-content: flex-end;">
                    <button type="button" class="btn-outline" onclick="closePasswordModal()">Cancelar</button>
                    <button type="submit" id="btn-submit-password" class="btn">Salvar Segurança</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal de Configuração de Telegram -->
    <div id="telegram-modal-overlay" class="modal-overlay" onclick="handleTelegramOverlayClick(event)">
        <div class="modal-card">
            <div class="modal-header">
                <h3>⚙️ Configurar Alertas Telegram</h3>
                <button type="button" class="modal-close" onclick="closeTelegramModal()">&times;</button>
            </div>
            <form id="telegram-config-form" onsubmit="submitTelegramConfig(event)" style="padding: 1.4rem;">
                <p style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 1rem;">
                    Salva as credenciais em <code>telegram_config.json</code> (fora do DocumentRoot e preservado entre deploys) e dispara um alerta de teste imediatamente.
                </p>
                <div id="telegram-modal-alert" style="display: none; padding: 0.65rem 0.85rem; border-radius: 6px; font-size: 0.82rem; margin-bottom: 1rem;"></div>
                <div class="form-group" style="margin-bottom: 1rem;">
                    <label for="modal-tg-token" style="display: block; font-size: 0.82rem; margin-bottom: 0.35rem; color: #fff;">Bot Token (@BotFather)</label>
                    <input type="password" id="modal-tg-token" class="search-input" style="max-width: 100%; width: 100%; font-family: var(--font-mono);" placeholder="<?php echo $tgOk ? '•••••••• (deixe em branco para manter o atual)' : 'Ex.: 123456789:AAH...'; ?>" autocomplete="off">
                </div>
                <div class="form-group" style="margin-bottom: 1.25rem;">
                    <label for="modal-tg-chat" style="display: block; font-size: 0.82rem; margin-bottom: 0.35rem; color: #fff;">Chat ID (usuário, grupo ou canal)</label>
                    <input type="text" id="modal-tg-chat" class="search-input" style="max-width: 100%; width: 100%; font-family: var(--font-mono);" placeholder="Ex.: 123456789 ou -100123456789" autocomplete="off">
                </div>
                <div style="display: flex; gap: 0.75rem; justify-content: flex-end;">
                    <button type="button" class="btn-outline" onclick="closeTelegramModal()">Cancelar</button>
                    <button type="submit" id="btn-submit-telegram" class="btn">Salvar e Testar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal de Configuração do RapidAPI Bridge -->
    <div id="rapidapi-modal-overlay" class="modal-overlay" onclick="handleRapidApiOverlayClick(event)">
        <div class="modal-card">
            <div class="modal-header">
                <h3>⚡ Configurar RapidAPI Bridge</h3>
                <button type="button" class="modal-close" onclick="closeRapidApiModal()">&times;</button>
            </div>
            <form id="rapidapi-config-form" onsubmit="submitRapidApiConfig(event)" style="padding: 1.4rem;">
                <p style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 1rem;">
                    Cole 1 ou mais segredos (separados por vírgula) de <strong>RapidAPI Studio &rarr; Gateway &rarr; Firewall Settings &rarr; <code>X-RapidAPI-Proxy-Secret</code></strong>.
                </p>
                <div id="rapidapi-modal-alert" style="display: none; padding: 0.65rem 0.85rem; border-radius: 6px; font-size: 0.82rem; margin-bottom: 1rem;"></div>
                <div class="form-group" style="margin-bottom: 1.25rem;">
                    <label for="modal-rapidapi-secret" style="display: block; font-size: 0.82rem; margin-bottom: 0.35rem; color: #fff;">X-RapidAPI-Proxy-Secret (1 ou mais, separados por vírgula)</label>
                    <input type="password" id="modal-rapidapi-secret" class="search-input" style="max-width: 100%; width: 100%; font-family: var(--font-mono);" placeholder="<?php echo $rapidOk ? '•••••••• (informe 1 ou mais segredos separados por vírgula)' : 'Cole 1 ou mais segredos (min. 16 chars)'; ?>" autocomplete="off">
                </div>
                <div style="display: flex; gap: 0.75rem; justify-content: flex-end; flex-wrap: wrap;">
                    <button type="button" class="btn-outline" onclick="closeRapidApiModal()">Cancelar</button>
                    <button type="button" id="btn-clear-rapidapi" class="btn-outline" style="color: #FCA5A5; border-color: rgba(239, 68, 68, 0.35);" onclick="clearRapidApiConfig()">Desativar</button>
                    <button type="submit" id="btn-submit-rapidapi" class="btn">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        window.GRID402_ADMIN_INIT = {
            servicesCatalog: <?php echo json_encode($servicesCatalogOrder, JSON_HEX_TAG | JSON_HEX_AMP); ?>,
            servicesPricing: <?php echo json_encode($pricingLookup, JSON_HEX_TAG | JSON_HEX_AMP); ?>,
            dailyHistory: <?php echo json_encode($dailyHistory14d, JSON_HEX_TAG | JSON_HEX_AMP); ?>,
            mcpFunnel: <?php echo json_encode($mcpFunnelData, JSON_HEX_TAG | JSON_HEX_AMP); ?>
        };
    </script>
    <?php
    $cockpitJsPath = __DIR__ . '/../assets/js/admin_cockpit.js';
    $cockpitJsVer = is_file($cockpitJsPath) ? (int) filemtime($cockpitJsPath) : time();
    ?>
    <script src="/assets/js/admin_cockpit.js?v=<?php echo $cockpitJsVer; ?>"></script>
    <footer style="max-width: 1320px; margin: 1.5rem auto 1.5rem; padding: 1.1rem 1.25rem 0; border-top: 1px solid rgba(255,255,255,0.08); text-align: center; font-size: 0.76rem; color: #64748B;">
        © <?php echo date('Y'); ?> Grid402 Network Intelligence. Todos os direitos reservados • Software e Arquitetura Protegidos (Lei nº 9.609/1998 e Lei nº 9.610/1998).
    </footer>
</body>
</html>
