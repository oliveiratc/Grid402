<?php
/**
 * Grid402 // Testes Automatizados de Tracking de Mídia Paga (GTM/GA4/Google Ads),
 * Consent Mode v2, CSP (.htaccess), LGPD (/cookies, /privacy) e Instrumentação Zero-PII.
 */

declare(strict_types=1);

echo "=== Testando Tracking Google Ads / GA4 / GTM, Consent Mode v2 e CSP ===\n";

$root = dirname(__DIR__);
define('GRID402_EXEC', true);

// Limpar variaveis antes de carregar config
foreach (['GRID402_GTM_ID', 'GRID402_GA4_ID', 'GRID402_GOOGLE_ADS_ID', 'GRID402_GOOGLE_ADS_PURCHASE_LABEL'] as $k) {
    putenv($k . '=');
    $_ENV[$k] = '';
}

require_once $root . '/public_html/config.php';
require_once $root . '/public_html/includes/seo_head.php';
require_once $root . '/public_html/includes/legal_pages.php';

$passed = 0;
function ads_assert(string $label, bool $cond): void {
    global $passed;
    if (!$cond) {
        fwrite(STDERR, "  [FAIL] {$label}\n");
        exit(1);
    }
    $passed++;
    echo "  [PASS] {$label}\n";
}

function set_ads_env(array $vars): void {
    foreach (['GRID402_GTM_ID', 'GRID402_GA4_ID', 'GRID402_GOOGLE_ADS_ID', 'GRID402_GOOGLE_ADS_PURCHASE_LABEL'] as $k) {
        $v = (string) ($vars[$k] ?? '');
        putenv($k . '=' . $v);
        $_ENV[$k] = $v;
    }
}

// 1. Validacao de config e sanitizacao anti-XSS
echo "\n[1] Validando grid402_get_ads_tracking_config()...\n";
set_ads_env([]);
$cfgEmpty = grid402_get_ads_tracking_config();
ads_assert('Config vazia retorna enabled=false', $cfgEmpty['enabled'] === false && $cfgEmpty['gtm_id'] === '' && $cfgEmpty['ga4_id'] === '' && $cfgEmpty['ads_id'] === '');

set_ads_env([
    'GRID402_GTM_ID' => 'gtm-abcd123',
    'GRID402_GA4_ID' => 'g-test1234',
    'GRID402_GOOGLE_ADS_ID' => 'aw-123456789',
    'GRID402_GOOGLE_ADS_PURCHASE_LABEL' => 'PixConv_01-ok',
]);
$cfgValid = grid402_get_ads_tracking_config();
ads_assert('IDs validos aceitos e normalizados', $cfgValid['enabled'] === true && $cfgValid['gtm_id'] === 'GTM-ABCD123' && $cfgValid['ga4_id'] === 'G-TEST1234' && $cfgValid['ads_id'] === 'AW-123456789' && $cfgValid['ads_purchase_label'] === 'PixConv_01-ok');

set_ads_env([
    'GRID402_GTM_ID' => 'GTM-123"><script>alert(1)</script>',
    'GRID402_GA4_ID' => 'javascript:alert(1)',
    'GRID402_GOOGLE_ADS_ID' => 'AW-abc',
    'GRID402_GOOGLE_ADS_PURCHASE_LABEL' => 'bad label / xss',
]);
$cfgBad = grid402_get_ads_tracking_config();
ads_assert('IDs malformados/XSS sao rejeitados integralmente', $cfgBad['enabled'] === false && $cfgBad['gtm_id'] === '' && $cfgBad['ga4_id'] === '' && $cfgBad['ads_id'] === '' && $cfgBad['ads_purchase_label'] === '');

// 2. Validacao da CSP no .htaccess
echo "\n[2] Validando Content-Security-Policy em public_html/.htaccess...\n";
$ht = (string) file_get_contents($root . '/public_html/.htaccess');
ads_assert('CSP libera googletagmanager.com', str_contains($ht, 'https://www.googletagmanager.com'));
ads_assert('CSP libera google-analytics.com e region1', str_contains($ht, 'https://www.google-analytics.com') && str_contains($ht, 'https://region1.google-analytics.com'));
ads_assert('CSP libera googleadservices e doubleclick', str_contains($ht, 'https://www.googleadservices.com') && str_contains($ht, 'https://googleads.g.doubleclick.net') && str_contains($ht, 'https://bid.g.doubleclick.net'));
ads_assert('CSP preserva proibicao de Google Fonts', !str_contains($ht, 'fonts.googleapis.com') && !str_contains($ht, 'fonts.gstatic.com'));

// 3. Renderizacao de seo_head.php nos 4 modos
echo "\n[3] Validando renderizacao de grid402_render_seo_head()...\n";
set_ads_env([]);
ob_start();
grid402_render_seo_head(['path' => '/dossie-kyb']);
$headOff = (string) ob_get_clean();
ads_assert('Modo vazio emite Consent Mode v2 default denied e helpers grid402Track/Purchase', str_contains($headOff, "gtag('consent', 'default'") && str_contains($headOff, 'window.grid402Track') && str_contains($headOff, 'window.grid402TrackPurchase'));
ads_assert('Modo vazio NAO injeta gtm.js nem gtag/js', !str_contains($headOff, 'googletagmanager.com/gtm.js') && !str_contains($headOff, 'googletagmanager.com/gtag/js'));

set_ads_env(['GRID402_GTM_ID' => 'GTM-TEST999']);
ob_start();
grid402_render_seo_head(['path' => '/dossie-kyb']);
$headGtm = (string) ob_get_clean();
ads_assert('Modo GTM injeta gtm.js?id=GTM-TEST999 e nao injeta gtag/js redundante', str_contains($headGtm, "GTM-TEST999") && str_contains($headGtm, 'googletagmanager.com/gtm.js') && !str_contains($headGtm, 'googletagmanager.com/gtag/js'));

set_ads_env([
    'GRID402_GA4_ID' => 'G-TEST9999',
    'GRID402_GOOGLE_ADS_ID' => 'AW-987654321',
    'GRID402_GOOGLE_ADS_PURCHASE_LABEL' => 'PixBuy01',
]);
ob_start();
grid402_render_seo_head(['path' => '/dossie-kyb']);
$headGtag = (string) ob_get_clean();
ads_assert('Modo gtag direto injeta gtag/js com GA4 + Google Ads + purchase label', str_contains($headGtag, 'googletagmanager.com/gtag/js?id=G-TEST9999') && str_contains($headGtag, "gtag('config', 'G-TEST9999'") && str_contains($headGtag, "gtag('config', 'AW-987654321')") && str_contains($headGtag, 'PixBuy01'));

ob_start();
grid402_render_seo_head(['private' => true]);
$headPriv = (string) ob_get_clean();
ads_assert('Paginas privadas (/admin) NAO recebem scripts Google nem grid402Track', !str_contains($headPriv, 'googletagmanager.com') && !str_contains($headPriv, 'grid402Track'));

// 4. Legal pages (/cookies e suboperadores)
echo "\n[4] Validando transparencia LGPD em legal_pages.php...\n";
set_ads_env([]);
$ckOff = grid402_build_legal_page('cookies');
$subsOff = grid402_legal_subprocessors();
ads_assert('/cookies com tracking vazio marca tracking_or_ads_cookies=false', ($ckOff['json']['tracking_or_ads_cookies'] ?? true) === false && ($ckOff['json']['consent_mode_v2_ready'] ?? false) === true);
ads_assert('Suboperadores com tracking vazio nao listam Google Ads', !str_contains((string) json_encode($subsOff), 'Google Ads'));

set_ads_env(['GRID402_GTM_ID' => 'GTM-TEST999']);
$ckOn = grid402_build_legal_page('cookies');
$subsOn = grid402_legal_subprocessors();
ads_assert('/cookies com tracking ativo marca tracking_or_ads_cookies=true e exibe botao de preferencias', ($ckOn['json']['tracking_or_ads_cookies'] ?? false) === true && ($ckOn['json']['consent_mode_v2'] ?? false) === true && str_contains($ckOn['html'], 'grid402OpenConsentSettings'));
ads_assert('Suboperadores com tracking ativo listam Google Analytics 4 / Google Ads', str_contains((string) json_encode($subsOn, JSON_UNESCAPED_SLASHES), 'Google Analytics 4 / Google Ads'));

// Reset env
set_ads_env([]);

// 5. Instrumentacao nas 4 LPs / checkouts sem vazamento PII
echo "\n[5] Validando instrumentacao nas LPs e checkouts...\n";
$dk = (string) file_get_contents($root . '/public_html/dossie_kyb.php');
$lt = (string) file_get_contents($root . '/public_html/lote_cnpj.php');
$ps = (string) file_get_contents($root . '/public_html/pass.php');
$sl = (string) file_get_contents($root . '/public_html/seo_landing.php');

ads_assert('dossie_kyb instrumenta preview_cnpj_searched, pix_checkout_started, purchase e dossier_pdf_downloaded', str_contains($dk, "'preview_cnpj_searched'") && str_contains($dk, "'pix_checkout_started'") && str_contains($dk, 'grid402TrackPurchase') && str_contains($dk, "'dossier_pdf_downloaded'"));
ads_assert('lote_cnpj instrumenta lote_csv_loaded, pix_checkout_started, pix_code_copied, purchase e lote_csv_exported', str_contains($lt, "'lote_csv_loaded'") && str_contains($lt, "'pix_checkout_started'") && str_contains($lt, "'pix_code_copied'") && str_contains($lt, 'grid402TrackPurchase') && str_contains($lt, "'lote_csv_exported'"));
ads_assert('pass.php instrumenta pix_checkout_started, pix_code_copied e grid402TrackPurchase', str_contains($ps, "'pix_checkout_started'") && str_contains($ps, "'pix_code_copied'") && str_contains($ps, 'grid402TrackPurchase'));
ads_assert('seo_landing.php instrumenta api_docs_snippet_copied com botoes Copiar', str_contains($sl, "'api_docs_snippet_copied'") && str_contains($sl, 'copy-snippet-btn'));
ads_assert('Nenhum umami.track recebe cnpj ou order_id em dossie_kyb/pass', preg_match('/umami\.track\s*\([^)]*\b(cnpj|order_id)\b/', $dk) !== 1 && preg_match('/umami\.track\s*\([^)]*\border_id\b/', $ps) !== 1);

echo "\n=== TODOS OS {$passed} TESTES DE TRACKING GOOGLE ADS & CSP PASSARAM! ===\n";
exit(0);
