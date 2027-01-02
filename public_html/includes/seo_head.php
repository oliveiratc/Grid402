<?php
/**
 * Grid402 // Helper centralizado de Favicon, Web Manifest, Open Graph e Twitter Cards
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    exit('Acesso direto proibido.');
}

/**
 * Renderiza tags de favicon, theme-color, manifest e pré-visualização social (OG/Twitter).
 *
 * @param array{
 *   title?: string,
 *   description?: string,
 *   path?: string,
 *   locale?: string,
 *   card?: string,
 *   image_alt?: string,
 *   emit_canonical?: bool,
 *   emit_description?: bool,
 *   private?: bool
 * } $opts
 */
function grid402_render_seo_head(array $opts = []): void
{
    $ver = 'v=4';
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

    echo "    <meta name=\"theme-color\" content=\"#060B19\">\n";
    echo "    <link rel=\"icon\" href=\"/favicon.ico?{$ver}\" sizes=\"any\">\n";
    echo "    <link rel=\"icon\" type=\"image/svg+xml\" href=\"/favicon.svg?{$ver}\">\n";
    echo "    <link rel=\"icon\" type=\"image/png\" sizes=\"32x32\" href=\"/assets/favicon-32x32.png?{$ver}\">\n";
    echo "    <link rel=\"icon\" type=\"image/png\" sizes=\"16x16\" href=\"/assets/favicon-16x16.png?{$ver}\">\n";
    echo "    <link rel=\"apple-touch-icon\" sizes=\"180x180\" href=\"/assets/apple-touch-icon.png?{$ver}\">\n";
    echo "    <link rel=\"manifest\" href=\"/site.webmanifest?{$ver}\">\n";

    if (!empty($opts['private'])) {
        echo "    <meta name=\"robots\" content=\"noindex, nofollow\">\n";
        return;
    }

    $baseUrl = defined('GRID402_CANONICAL_DOMAIN')
        ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/')
        : 'https://grid402.online';

    $rawPath = trim((string) ($opts['path'] ?? '/'));
    $path = ($rawPath === '' || $rawPath === '/') ? '/' : ('/' . ltrim($rawPath, '/'));
    $canonicalUrl = $baseUrl . $path;

    $cardKey = strtolower(trim((string) ($opts['card'] ?? 'global')));
    $isKybCard = in_array($cardKey, ['dossie-kyb', 'kyb', 'pt-br'], true);
    $imageType = 'image/png';
    $imageWidth = 1200;
    $imageHeight = 630;
    $defaultLocale = $isKybCard ? 'pt_BR' : 'en_US';
    $defaultAlt = $isKybCard
        ? 'Grid402 - Dossiê 360º de CNPJ com Veredito de Risco via Pix a partir de R$ 4,90'
        : 'Grid402 - 43 M2M APIs for AI Agents & Automated Pipelines via HTTP x402 v2 & MCP';

    if ($cardKey === 'vibe-coding') {
        $imagePath = "/assets/social/grid402-vibe-coding-mcp.jpg?{$ver}";
        $imageType = 'image/jpeg';
        $imageWidth = 1024;
        $imageHeight = 1024;
        $defaultLocale = 'pt_BR';
        $defaultAlt = 'Grid402 - Conecte 43 APIs brasileiras em 1 clique no Lovable, Cursor, Bolt, v0 e n8n';
    } elseif ($cardKey === 'horizonte1-br') {
        $imagePath = "/assets/social/grid402-horizonte1-br.jpg?{$ver}";
        $imageType = 'image/jpeg';
        $imageWidth = 1344;
        $imageHeight = 756;
        $defaultLocale = 'pt_BR';
        $defaultAlt = 'Grid402 v3.12.0 - 43 APIs Públicas BR. Zero Cadastro PJ.';
    } elseif ($cardKey === 'horizonte1-global') {
        $imagePath = "/assets/social/grid402-horizonte1-global.jpg?{$ver}";
        $imageType = 'image/jpeg';
        $imageWidth = 1344;
        $imageHeight = 756;
        $defaultLocale = 'en_US';
        $defaultAlt = 'Grid402 v3.12.0 & MCP v2.4.0 - 43 Verifiable APIs and 45 MCP Tools';
    } else {
        $imagePath = $isKybCard
            ? "/assets/og-card-dossie-kyb.png?{$ver}"
            : "/assets/og-card-global.png?{$ver}";
    }

    if (!empty($opts['image_path'])) {
        $imagePath = (string) $opts['image_path'];
    }
    if (!empty($opts['image_type'])) {
        $imageType = (string) $opts['image_type'];
    }
    if (!empty($opts['image_width'])) {
        $imageWidth = (int) $opts['image_width'];
    }
    if (!empty($opts['image_height'])) {
        $imageHeight = (int) $opts['image_height'];
    }
    $imageUrl = $baseUrl . $imagePath;

    $title = trim((string) ($opts['title'] ?? 'Grid402 - Global M2M Data & Network Utilities Oracle'));
    $description = trim((string) ($opts['description'] ?? '43 M2M public data and network utility APIs for AI agents and automated pipelines settled via HTTP x402 v2, MCP 2.4, and Session Pass.'));
    $locale = trim((string) ($opts['locale'] ?? $defaultLocale));
    $imageAlt = trim((string) ($opts['image_alt'] ?? $defaultAlt));

    if (!empty($opts['emit_description'])) {
        echo "    <meta name=\"description\" content=\"" . $esc($description) . "\">\n";
    }
    if (!empty($opts['emit_canonical'])) {
        echo "    <link rel=\"canonical\" href=\"" . $esc($canonicalUrl) . "\">\n";
    }

    // Integração Umami Analytics (Privacy-friendly / sem cookies / LGPD compliant)
    $defaultUmamiId = '93057430-b8e7-42d9-a580-e15887181b5b';
    $umamiId = getenv('GRID402_UMAMI_WEBSITE_ID') ?: (defined('GRID402_UMAMI_WEBSITE_ID') ? GRID402_UMAMI_WEBSITE_ID : $defaultUmamiId);
    $umamiHost = getenv('GRID402_UMAMI_HOST_URL') ?: (defined('GRID402_UMAMI_HOST_URL') ? GRID402_UMAMI_HOST_URL : 'https://cloud.umami.is');
    if (!empty($umamiId) && empty($opts['private'])) {
        $cleanHost = rtrim((string)$umamiHost, '/');
        echo "    <script defer src=\"{$cleanHost}/script.js\" data-website-id=\"" . $esc((string)$umamiId) . "\"></script>\n";
    }

    // Camada unificada de Analytics & Mídia Paga (Google Consent Mode v2 + Zero-PII + Umami)
    $adsCfg = function_exists('grid402_get_ads_tracking_config')
        ? grid402_get_ads_tracking_config()
        : ['enabled' => false, 'gtm_id' => '', 'ga4_id' => '', 'ads_id' => '', 'ads_purchase_label' => ''];
    $adsCfgJson = json_encode($adsCfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    echo "    <script>\n";
    echo "    (function(){\n";
    echo "      var cfg = {$adsCfgJson};\n";
    echo "      var CONSENT_KEY = 'grid402_ads_consent_v1';\n";
    echo "      var TIER_BRL = { micro: 4.9, starter: 12, pro: 29, finance_pack: 29.9, fleet: 115 };\n";
    echo "      var PII_KEYS = { cnpj: 1, cpf: 1, email: 1, payer_email: 1, token: 1, pass_token: 1, name: 1, phone: 1, ip: 1, url: 1, targeturl: 1, query: 1, challenge: 1, paymentrequiredheader: 1 };\n";
    echo "      window.dataLayer = window.dataLayer || [];\n";
    echo "      function gtag(){ window.dataLayer.push(arguments); }\n";
    echo "      window.gtag = window.gtag || gtag;\n";
    echo "      gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied', wait_for_update: 500 });\n";
    echo "      var savedConsent = null;\n";
    echo "      try { savedConsent = localStorage.getItem(CONSENT_KEY); } catch (_) {}\n";
    echo "      if (savedConsent === 'granted') {\n";
    echo "        gtag('consent', 'update', { ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted', analytics_storage: 'granted' });\n";
    echo "      }\n";
    echo "      function sanitize(params, stripTx) {\n";
    echo "        var out = {};\n";
    echo "        if (!params || typeof params !== 'object') return out;\n";
    echo "        var keys = Object.keys(params);\n";
    echo "        for (var i = 0; i < keys.length; i++) {\n";
    echo "          var k = keys[i];\n";
    echo "          var lk = String(k).toLowerCase();\n";
    echo "          if (PII_KEYS[lk]) continue;\n";
    echo "          if (stripTx && (lk === 'order_id' || lk === 'transaction_id')) continue;\n";
    echo "          var v = params[k];\n";
    echo "          if (v === undefined || v === null || v === '') continue;\n";
    echo "          out[k] = v;\n";
    echo "        }\n";
    echo "        return out;\n";
    echo "      }\n";
    echo "      var umamiQueue = [];\n";
    echo "      var umamiFlushTimer = null;\n";
    echo "      var umamiFlushAttempts = 0;\n";
    echo "      function flushUmamiQueue() {\n";
    echo "        if (!(window.umami && typeof window.umami.track === 'function')) return false;\n";
    echo "        while (umamiQueue.length > 0) {\n";
    echo "          var item = umamiQueue.shift();\n";
    echo "          try { window.umami.track(item[0], item[1]); } catch (_) {}\n";
    echo "        }\n";
    echo "        if (umamiFlushTimer) { clearInterval(umamiFlushTimer); umamiFlushTimer = null; }\n";
    echo "        return true;\n";
    echo "      }\n";
    echo "      function trackUmami(eventName, payload) {\n";
    echo "        if (window.umami && typeof window.umami.track === 'function') {\n";
    echo "          try { window.umami.track(eventName, payload); } catch (_) {}\n";
    echo "          return;\n";
    echo "        }\n";
    echo "        umamiQueue.push([eventName, payload]);\n";
    echo "        if (!umamiFlushTimer) {\n";
    echo "          umamiFlushTimer = setInterval(function() {\n";
    echo "            umamiFlushAttempts += 1;\n";
    echo "            if (flushUmamiQueue() || umamiFlushAttempts >= 40) {\n";
    echo "              clearInterval(umamiFlushTimer);\n";
    echo "              umamiFlushTimer = null;\n";
    echo "            }\n";
    echo "          }, 250);\n";
    echo "        }\n";
    echo "      }\n";
    echo "      window.addEventListener('load', flushUmamiQueue);\n";
    echo "      window.grid402Track = function(eventName, params) {\n";
    echo "        if (!eventName) return;\n";
    echo "        var umamiParams = sanitize(params, true);\n";
    echo "        var dlParams = sanitize(params, false);\n";
    echo "        trackUmami(eventName, umamiParams);\n";
    echo "        try { window.dataLayer.push(Object.assign({ event: eventName }, dlParams)); } catch (_) {}\n";
    echo "        if (!cfg.gtm_id && (cfg.ga4_id || cfg.ads_id)) {\n";
    echo "          try { gtag('event', eventName, dlParams); } catch (_) {}\n";
    echo "        }\n";
    echo "      };\n";
    echo "      window.grid402TrackPurchase = function(params) {\n";
    echo "        var p = params && typeof params === 'object' ? params : {};\n";
    echo "        var txId = String(p.transaction_id || p.order_id || '').trim();\n";
    echo "        if (txId) {\n";
    echo "          try {\n";
    echo "            if (sessionStorage.getItem('g402_tracked_tx_' + txId) === '1') return;\n";
    echo "            sessionStorage.setItem('g402_tracked_tx_' + txId, '1');\n";
    echo "          } catch (_) {}\n";
    echo "        }\n";
    echo "        var tier = String(p.tier || '').toLowerCase().trim();\n";
    echo "        var currency = String(p.currency || 'BRL').toUpperCase();\n";
    echo "        var rawVal = p.value !== undefined && p.value !== null ? Number(p.value) : (p.amount_brl !== undefined && p.amount_brl !== null ? Number(p.amount_brl) : NaN);\n";
    echo "        if (!(rawVal > 0) && currency === 'BRL' && TIER_BRL[tier]) rawVal = TIER_BRL[tier];\n";
    echo "        var val = (rawVal > 0) ? Number(rawVal.toFixed(2)) : undefined;\n";
    echo "        var method = String(p.payment_method || 'pix');\n";
    echo "        var page = String(p.page || '');\n";
    echo "        var umamiPayload = sanitize({ tier: tier || undefined, credits: p.credits, page: page || undefined, payment_method: method }, true);\n";
    echo "        try { if (window.umami && typeof window.umami.track === 'function') window.umami.track('purchase_completed', umamiPayload); } catch (_) {}\n";
    echo "        var purchasePayload = sanitize({ transaction_id: txId || undefined, value: val, currency: currency, tier: tier || undefined, page: page || undefined, payment_method: method }, false);\n";
    echo "        try { window.dataLayer.push(Object.assign({ event: 'purchase' }, purchasePayload)); } catch (_) {}\n";
    echo "        if (!cfg.gtm_id && cfg.ga4_id) {\n";
    echo "          try { gtag('event', 'purchase', purchasePayload); } catch (_) {}\n";
    echo "        }\n";
    echo "        if (cfg.ads_id && cfg.ads_purchase_label) {\n";
    echo "          var convPayload = { send_to: cfg.ads_id + '/' + cfg.ads_purchase_label, currency: currency };\n";
    echo "          if (val !== undefined) convPayload.value = val;\n";
    echo "          if (txId) convPayload.transaction_id = txId;\n";
    echo "          try { gtag('event', 'conversion', convPayload); } catch (_) {}\n";
    echo "        }\n";
    echo "      };\n";
    echo "      function removeBanner() { var el = document.getElementById('g402-consent-banner'); if (el && el.parentNode) el.parentNode.removeChild(el); }\n";
    echo "      window.grid402SetAdsConsent = function(granted) {\n";
    echo "        var st = granted ? 'granted' : 'denied';\n";
    echo "        try { localStorage.setItem(CONSENT_KEY, st); } catch (_) {}\n";
    echo "        gtag('consent', 'update', { ad_storage: st, ad_user_data: st, ad_personalization: st, analytics_storage: st });\n";
    echo "        try { window.dataLayer.push({ event: 'consent_preference_updated', consent_status: st }); } catch (_) {}\n";
    echo "        removeBanner();\n";
    echo "      };\n";
    echo "      function renderBanner() {\n";
    echo "        if (!cfg.enabled || document.getElementById('g402-consent-banner') || !document.body) return;\n";
    echo "        var box = document.createElement('div');\n";
    echo "        box.id = 'g402-consent-banner';\n";
    echo "        box.setAttribute('role', 'dialog');\n";
    echo "        box.setAttribute('aria-label', 'Preferências de medição e cookies');\n";
    echo "        box.style.cssText = 'position:fixed;left:16px;right:16px;bottom:16px;z-index:9999;max-width:760px;margin:0 auto;padding:14px 18px;border-radius:12px;background:#0B132B;border:1px solid #1E2C4F;color:#F8FAFC;box-shadow:0 12px 32px rgba(0,0,0,.45);font-family:system-ui,-apple-system,sans-serif;font-size:13px;line-height:1.45;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;';\n";
    echo "        box.innerHTML = '<div style=\"flex:1;min-width:240px;color:#CBD5E1;\"><strong style=\"color:#F8FAFC;\">Privacidade &amp; Medição (LGPD):</strong> Usamos medição opcional de campanhas (Google Consent Mode v2) sem coletar CNPJ, e-mail ou token. <a href=\"/cookies\" style=\"color:#00F0FF;text-decoration:underline;\">Política de Cookies</a></div>'\n";
    echo "          + '<div style=\"display:flex;gap:8px;flex-wrap:wrap;\">'\n";
    echo "          + '<button type=\"button\" id=\"g402-consent-deny\" style=\"padding:8px 12px;border-radius:8px;border:1px solid #1E2C4F;background:transparent;color:#CBD5E1;cursor:pointer;font-weight:600;\">Apenas essenciais</button>'\n";
    echo "          + '<button type=\"button\" id=\"g402-consent-accept\" style=\"padding:8px 14px;border-radius:8px;border:none;background:#0052FF;color:#F8FAFC;cursor:pointer;font-weight:700;\">Aceitar medição</button>'\n";
    echo "          + '</div>';\n";
    echo "        document.body.appendChild(box);\n";
    echo "        var btnAccept = document.getElementById('g402-consent-accept');\n";
    echo "        var btnDeny = document.getElementById('g402-consent-deny');\n";
    echo "        if (btnAccept) btnAccept.addEventListener('click', function(){ window.grid402SetAdsConsent(true); });\n";
    echo "        if (btnDeny) btnDeny.addEventListener('click', function(){ window.grid402SetAdsConsent(false); });\n";
    echo "      }\n";
    echo "      window.grid402OpenConsentSettings = function() { renderBanner(); };\n";
    echo "      if (cfg.enabled && savedConsent === null) {\n";
    echo "        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', renderBanner); } else { renderBanner(); }\n";
    echo "      }\n";
    echo "    })();\n";
    echo "    </script>\n";

    if (!empty($adsCfg['enabled'])) {
        if ($adsCfg['gtm_id'] !== '') {
            $gtmIdEsc = $esc($adsCfg['gtm_id']);
            echo "    <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{$gtmIdEsc}');</script>\n";
        } else {
            $primaryTagId = $adsCfg['ga4_id'] !== '' ? $adsCfg['ga4_id'] : $adsCfg['ads_id'];
            $primaryTagEsc = $esc($primaryTagId);
            echo "    <script async src=\"https://www.googletagmanager.com/gtag/js?id={$primaryTagEsc}\"></script>\n";
            echo "    <script>gtag('js', new Date());";
            if ($adsCfg['ga4_id'] !== '') {
                echo "gtag('config', '" . $esc($adsCfg['ga4_id']) . "', { anonymize_ip: true });";
            }
            if ($adsCfg['ads_id'] !== '') {
                echo "gtag('config', '" . $esc($adsCfg['ads_id']) . "');";
            }
            echo "</script>\n";
        }
    }

    echo "    <meta property=\"og:type\" content=\"website\">\n";
    echo "    <meta property=\"og:site_name\" content=\"Grid402\">\n";
    echo "    <meta property=\"og:locale\" content=\"" . $esc($locale) . "\">\n";
    echo "    <meta property=\"og:title\" content=\"" . $esc($title) . "\">\n";
    echo "    <meta property=\"og:description\" content=\"" . $esc($description) . "\">\n";
    echo "    <meta property=\"og:url\" content=\"" . $esc($canonicalUrl) . "\">\n";
    echo "    <meta property=\"og:image\" content=\"" . $esc($imageUrl) . "\">\n";
    echo "    <meta property=\"og:image:secure_url\" content=\"" . $esc($imageUrl) . "\">\n";
    echo "    <meta property=\"og:image:type\" content=\"" . $esc($imageType) . "\">\n";
    echo "    <meta property=\"og:image:width\" content=\"" . $imageWidth . "\">\n";
    echo "    <meta property=\"og:image:height\" content=\"" . $imageHeight . "\">\n";
    echo "    <meta property=\"og:image:alt\" content=\"" . $esc($imageAlt) . "\">\n";
    echo "    <meta name=\"twitter:card\" content=\"summary_large_image\">\n";
    echo "    <meta name=\"twitter:title\" content=\"" . $esc($title) . "\">\n";
    echo "    <meta name=\"twitter:description\" content=\"" . $esc($description) . "\">\n";
    echo "    <meta name=\"twitter:image\" content=\"" . $esc($imageUrl) . "\">\n";
    echo "    <meta name=\"twitter:image:alt\" content=\"" . $esc($imageAlt) . "\">\n";
}
