<?php
/**
 * Grid402 // Hub Editorial SSR Zero-DB (/guias e /guias/<slug>)
 *
 * Renderiza:
 * - GET /guias         -> Índice filtrável por idioma (SSR) com JSON-LD CollectionPage + BreadcrumbList
 * - GET /guias/<slug>  -> Artigo pilar otimizado para SEO e GEO com JSON-LD Article + BreadcrumbList + FAQPage
 * - Slug inexistente   -> HTTP 404 estilizado no padrão Obsidian Grid
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/includes/seo_head.php';
require_once __DIR__ . '/includes/nav.php';
require_once __DIR__ . '/includes/guides_catalog.php';
require_once __DIR__ . '/includes/organic_growth_banner.php';

$domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$catalog = grid402_get_guides_catalog();

$slug = strtolower(trim((string) ($_GET['slug'] ?? '')));
if ($slug === '') {
    $reqPath = trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/guias'), PHP_URL_PATH), '/');
    if (str_starts_with(strtolower($reqPath), 'guias/')) {
        $slug = strtolower(substr($reqPath, strlen('guias/')));
    }
}

$esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// 1. Modo 404 para slug inválido
if ($slug !== '' && !isset($catalog[$slug])) {
    http_response_code(404);
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guia não encontrado (404) | Grid402</title>
    <meta name="robots" content="noindex, follow">
<?php grid402_render_seo_head(['private' => true]); ?>
    <style>
        :root { --bg:#060B19; --surface:#0B132B; --border:#1E2C4F; --text:#F8FAFC; --muted:#94A3B8; --cyan:#00F0FF; --blue:#0052FF; }
        body { margin:0; background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; line-height:1.6; }
        .wrap { max-width:760px; margin:0 auto; padding:3.5rem 1.25rem; text-align:center; }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:14px; padding:2rem; }
        h1 { font-family:'Space Grotesk',system-ui,sans-serif; font-size:2rem; margin:0 0 .75rem; }
        p { color:var(--muted); margin:0 0 1.5rem; }
        .actions { display:flex; flex-wrap:wrap; justify-content:center; gap:.75rem; }
        .btn { display:inline-flex; padding:.75rem 1.2rem; border-radius:9px; text-decoration:none; font-weight:700; font-size:.92rem; }
        .btn-primary { background:linear-gradient(135deg,var(--blue),var(--cyan)); color:#041024; }
        .btn-outline { border:1px solid var(--border); color:var(--text); }
    </style>
</head>
<body>
<?php grid402_render_public_nav(['active' => '/guias', 'domain' => $domain, 'show_lang' => false]); ?>
<main class="wrap">
    <div class="card">
        <h1>404 — Guia não encontrado</h1>
        <p>O guia técnico solicitado não existe ou foi movido. Explore nosso hub editorial ou o catálogo completo de 32 APIs.</p>
        <div class="actions">
            <a class="btn btn-primary" href="/guias">Ver todos os Guias</a>
            <a class="btn btn-outline" href="/catalog">Catálogo de APIs</a>
            <a class="btn btn-outline" href="/">Voltar à Home</a>
        </div>
    </div>
</main>
</body>
</html>
    <?php
    exit;
}

// 2. Modo Índice (/guias)
if ($slug === '') {
    $langFilter = trim((string) ($_GET['lang'] ?? 'all'));
    if (!in_array($langFilter, ['all', 'pt-BR', 'en'], true)) {
        $langFilter = 'all';
    }

    $filteredGuides = array_filter($catalog, static function (array $item) use ($langFilter): bool {
        return $langFilter === 'all' || ($item['lang'] ?? 'pt-BR') === $langFilter;
    });

    if (function_exists('grid402_record_page_visit')) {
        grid402_record_page_visit('/guias', grid402_get_trusted_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    }

    $pageTitle = 'Guias Técnicos de APIs CNPJ, KYB, n8n, ANBIMA e Agentes x402 | Grid402';
    $pageDesc = 'Tutoriais práticos em PT-BR e EN sobre consulta CNPJ e sanções CGU no n8n, KYB corporativo, cálculo de dias úteis ANBIMA e pagamentos autônomos de APIs com HTTP x402 e MCP.';

    $jsonLd = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'CollectionPage',
                'name' => 'Guias Técnicos Grid402',
                'url' => $domain . '/guias',
                'description' => $pageDesc,
                'inLanguage' => 'pt-BR',
                'hasPart' => array_values(array_map(static fn(array $g): array => [
                    '@type' => 'Article',
                    'headline' => (string) $g['h1'],
                    'url' => $domain . '/guias/' . (string) $g['slug'],
                    'inLanguage' => (string) $g['lang'],
                    'datePublished' => (string) $g['published_at'],
                ], $catalog)),
            ],
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $domain . '/'],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Guias Técnicos', 'item' => $domain . '/guias'],
                ],
            ],
        ],
    ];
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $esc($pageTitle); ?></title>
    <meta name="description" content="<?php echo $esc($pageDesc); ?>">
    <link rel="canonical" href="<?php echo $esc($domain . '/guias'); ?>">
<?php grid402_render_seo_head([
    'title' => $pageTitle,
    'description' => $pageDesc,
    'path' => '/guias',
    'card' => 'dossie-kyb',
    'locale' => 'pt_BR',
]); ?>
    <!-- System font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
    <script type="application/ld+json"><?php echo json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); ?></script>
    <style>
        :root { --bg:#060B19; --surface:#0B132B; --border:#1E2C4F; --text:#F8FAFC; --muted:#94A3B8; --cyan:#00F0FF; --blue:#0052FF; --green:#10B981; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; line-height:1.65; }
        .wrap { max-width:1040px; margin:0 auto; padding:2.25rem 1.25rem 4rem; }
        .badge { display:inline-block; background:rgba(0,240,255,.1); border:1px solid rgba(0,240,255,.35); color:var(--cyan); border-radius:999px; padding:.25rem .8rem; font-size:.78rem; font-weight:700; margin-bottom:.8rem; }
        h1 { font-family:'Space Grotesk',system-ui,sans-serif; font-size:clamp(1.85rem,4vw,2.55rem); line-height:1.15; letter-spacing:-.03em; margin:0 0 .8rem; }
        h2 { font-family:'Space Grotesk',system-ui,sans-serif; font-size:1.3rem; color:var(--cyan); margin:2.2rem 0 .85rem; }
        p { color:var(--muted); }
        .filters { display:flex; flex-wrap:wrap; gap:.55rem; margin:1.25rem 0 1.75rem; }
        .pill { display:inline-flex; padding:.45rem .9rem; border-radius:999px; border:1px solid var(--border); color:#CBD5E1; text-decoration:none; font-size:.86rem; font-weight:700; }
        .pill.active, .pill:hover { border-color:var(--cyan); color:var(--cyan); background:rgba(0,240,255,.08); }
        .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(290px,1fr)); gap:1.15rem; }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:1.35rem; display:flex; flex-direction:column; justify-content:space-between; }
        .card h3 { margin:.35rem 0 .5rem; font-size:1.12rem; line-height:1.3; }
        .card h3 a { color:#F8FAFC; text-decoration:none; }
        .card h3 a:hover { color:var(--cyan); }
        .meta { font-size:.8rem; color:#94A3B8; display:flex; flex-wrap:wrap; gap:.5rem; margin-bottom:.35rem; }
        .tag { color:var(--cyan); font-weight:700; }
        .read-more { display:inline-flex; margin-top:.9rem; color:var(--cyan); font-weight:700; text-decoration:none; font-size:.9rem; }
        .read-more:hover { text-decoration:underline; }
        .shortcut-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:.85rem; }
        .shortcut { background:var(--surface); border:1px solid var(--border); border-radius:10px; padding:1rem; text-decoration:none; color:#F8FAFC; display:block; }
        .shortcut:hover { border-color:var(--cyan); }
        .shortcut small { display:block; color:var(--muted); margin-top:.25rem; font-size:.82rem; }
    </style>
</head>
<body>
<?php grid402_render_public_nav(['active' => '/guias', 'domain' => $domain, 'show_lang' => false]); ?>
<main class="wrap">
    <span class="badge">Hub Editorial Técnico · 100% SSR · SEO &amp; GEO</span>
    <h1>Guias Técnicos de Automação, KYB, ANBIMA e Agentes de IA</h1>
    <p style="max-width:780px;font-size:1.03rem;">Tutoriais diretos ao ponto com exemplos copiáveis em cURL, Python, n8n e MCP para integrar as 32 APIs Zero-PII do Grid402 sem mensalidade (Pix BRL, Stripe USD e x402 USDC).</p>

    <nav class="filters" aria-label="Filtrar guias por idioma">
        <a class="pill<?php echo $langFilter === 'all' ? ' active' : ''; ?>" href="/guias">Todos (<?php echo count($catalog); ?>)</a>
        <a class="pill<?php echo $langFilter === 'pt-BR' ? ' active' : ''; ?>" href="/guias?lang=pt-BR">Português (PT-BR)</a>
        <a class="pill<?php echo $langFilter === 'en' ? ' active' : ''; ?>" href="/guias?lang=en">English (EN)</a>
    </nav>

    <?php if (empty($filteredGuides)): ?>
    <div class="card">
        <p>Nenhum guia encontrado para o filtro selecionado.</p>
        <a class="read-more" href="/guias">Redefinir filtros e ver todos os guias →</a>
    </div>
    <?php else: ?>
    <section class="grid" aria-label="Artigos pilar">
        <?php foreach ($filteredGuides as $g): ?>
        <article class="card">
            <div>
                <div class="meta">
                    <span class="tag"><?php echo $esc((string) $g['category']); ?></span>
                    <span>·</span>
                    <span><?php echo $esc(strtoupper((string) $g['lang'])); ?></span>
                    <span>·</span>
                    <span><?php echo $esc((string) $g['reading_time']); ?></span>
                </div>
                <h3><a href="/guias/<?php echo $esc((string) $g['slug']); ?>"><?php echo $esc((string) $g['h1']); ?></a></h3>
                <p style="font-size:.92rem;margin:0;"><?php echo $esc((string) $g['description']); ?></p>
            </div>
            <a class="read-more" href="/guias/<?php echo $esc((string) $g['slug']); ?>">
                <?php echo ($g['lang'] === 'en') ? 'Read full guide →' : 'Ler guia completo →'; ?>
            </a>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <h2>Comparativos Honestos (Alternativas e X vs Y)</h2>
    <div class="shortcut-grid">
        <a class="shortcut" href="/alternativa-api-cnpj-sem-mensalidade">
            <strong>Alternativa API CNPJ sem Mensalidade</strong>
            <small>Grid402 Pix vs. Bureaus Tradicionais vs. APIs Gratuitas</small>
        </a>
        <a class="shortcut" href="/alternativa-firecrawl-url-markdown">
            <strong>Firecrawl Alternative (URL-to-Markdown)</strong>
            <small>$0.005/page SSRF-safe + $5 Stripe Pass vs. Subscriptions</small>
        </a>
        <a class="shortcut" href="/alternativa-zerobounce-zero-pii">
            <strong>Alternativa ZeroBounce Zero-PII</strong>
            <small>Verificação RAM-only LGPD (MX/SPF/DMARC) via Pix</small>
        </a>
    </div>

    <h2>Ferramentas Interativas Gratuitas e Landing Pages de API</h2>
    <div class="shortcut-grid">
        <a class="shortcut" href="/dossie-kyb">
            <strong>Gerador de Dossiê 360º KYB</strong>
            <small>Amostra grátis + PDF oficial assinado ECDSA</small>
        </a>
        <a class="shortcut" href="/lote-cnpj">
            <strong>Lote CSV até 500 CNPJs</strong>
            <small>Processamento client-side + prévia grátis de 3 CNPJs</small>
        </a>
        <a class="shortcut" href="/calculadora-dias-uteis-anbima">
            <strong>Calculadora Dias Úteis ANBIMA</strong>
            <small>Projeção D+N e feriados bancários gratuitos</small>
        </a>
        <a class="shortcut" href="/verificador-email-b2b">
            <strong>Verificador de E-mail B2B</strong>
            <small>5 verificações/dia grátis, RAM-only Zero-PII</small>
        </a>
        <a class="shortcut" href="/api-n8n-cnpj">
            <strong>API CNPJ e CGU para n8n</strong>
            <small>Community Node + HTTP Request via Pix R$ 12</small>
        </a>
        <a class="shortcut" href="/global-kyb-api">
            <strong>Global KYB API (EN)</strong>
            <small>OFAC 5-block, GLEIF LEI, SEC EDGAR · $5 Stripe Pass</small>
        </a>
    </div>

<?php grid402_render_organic_growth_banner([
    'lang' => 'pt-BR',
    'context' => 'guias_index',
    'links' => [
        ['href' => '/api-dossie-kyb', 'label' => 'API Dossiê KYB', 'type' => 'guide'],
        ['href' => '/api-lote-cnpj', 'label' => 'API Lote CSV', 'type' => 'guide'],
        ['href' => '/alternativa-api-cnpj-sem-mensalidade', 'label' => 'Comparativo API CNPJ', 'type' => 'comparison'],
    ],
]); ?>
</main>
</body>
</html>
    <?php
    exit;
}

// 3. Modo Artigo Individual (/guias/<slug>)
$guide = $catalog[$slug];
$isEn = (($guide['lang'] ?? 'pt-BR') === 'en');
$htmlLang = $isEn ? 'en' : 'pt-BR';
$canonical = $domain . '/guias/' . $slug;

if (function_exists('grid402_record_page_visit')) {
    grid402_record_page_visit('/guias/' . $slug, grid402_get_trusted_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Article',
            'headline' => (string) $guide['h1'],
            'description' => (string) $guide['description'],
            'inLanguage' => $htmlLang,
            'datePublished' => (string) $guide['published_at'],
            'dateModified' => (string) $guide['updated_at'],
            'author' => [
                '@type' => 'Organization',
                'name' => (string) $guide['author'],
                'url' => $domain,
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'Grid402',
                'url' => $domain,
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => $domain . '/assets/logo-horizontal.png',
                ],
            ],
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonical,
            ],
        ],
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $domain . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $isEn ? 'Guides' : 'Guias', 'item' => $domain . '/guias'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => (string) $guide['h1'], 'item' => $canonical],
            ],
        ],
        [
            '@type' => 'FAQPage',
            'mainEntity' => array_map(static fn(array $item): array => [
                '@type' => 'Question',
                'name' => (string) $item['q'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => (string) $item['a'],
                ],
            ], (array) ($guide['faq'] ?? [])),
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="<?php echo $esc($htmlLang); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $esc((string) $guide['title']); ?></title>
    <meta name="description" content="<?php echo $esc((string) $guide['description']); ?>">
    <link rel="canonical" href="<?php echo $esc($canonical); ?>">
<?php grid402_render_seo_head([
    'title' => (string) $guide['title'],
    'description' => (string) $guide['description'],
    'path' => '/guias/' . $slug,
    'card' => $isEn ? 'global' : 'dossie-kyb',
    'locale' => $isEn ? 'en_US' : 'pt_BR',
]); ?>
    <!-- System font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
    <script type="application/ld+json"><?php echo json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); ?></script>
    <style>
        :root { --bg:#060B19; --surface:#0B132B; --border:#1E2C4F; --text:#F8FAFC; --muted:#94A3B8; --cyan:#00F0FF; --blue:#0052FF; --green:#10B981; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; line-height:1.7; }
        .wrap { max-width:920px; margin:0 auto; padding:2rem 1.25rem 4rem; }
        .breadcrumb { font-size:.84rem; color:var(--muted); margin-bottom:1rem; }
        .breadcrumb a { color:var(--cyan); text-decoration:none; }
        .breadcrumb a:hover { text-decoration:underline; }
        .badge { display:inline-block; background:rgba(0,240,255,.1); border:1px solid rgba(0,240,255,.35); color:var(--cyan); border-radius:999px; padding:.25rem .8rem; font-size:.78rem; font-weight:700; margin-bottom:.8rem; }
        h1 { font-family:'Space Grotesk',system-ui,sans-serif; font-size:clamp(1.75rem,4vw,2.45rem); line-height:1.15; letter-spacing:-.03em; margin:0 0 .75rem; }
        h2 { font-family:'Space Grotesk',system-ui,sans-serif; font-size:1.32rem; color:var(--cyan); margin:2.1rem 0 .75rem; }
        p { color:#CBD5E1; }
        .meta-bar { display:flex; flex-wrap:wrap; gap:.6rem 1.1rem; font-size:.84rem; color:var(--muted); margin-bottom:1.35rem; }
        .lead-box { background:rgba(0,82,255,.12); border:1px solid rgba(0,240,255,.35); border-radius:12px; padding:1.25rem 1.35rem; margin-bottom:1.6rem; color:#F8FAFC; }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:1.35rem; margin-bottom:1rem; }
        ul.list { padding-left:1.25rem; color:#CBD5E1; margin:.75rem 0 0; }
        ul.list li { margin-bottom:.45rem; }
        table { width:100%; border-collapse:collapse; margin-top:.4rem; }
        th, td { text-align:left; padding:.75rem; border-bottom:1px solid var(--border); font-size:.92rem; }
        th { color:#CBD5E1; background:#111C38; }
        pre { margin:.55rem 0 0; background:#050914; border:1px solid var(--border); border-radius:8px; padding:1rem; overflow-x:auto; color:#E2E8F0; font-family:'JetBrains Mono',monospace; font-size:.84rem; line-height:1.5; }
        .cta-row { display:flex; flex-wrap:wrap; gap:.75rem; margin:1.25rem 0 0; }
        .btn { display:inline-flex; align-items:center; justify-content:center; padding:.8rem 1.25rem; border-radius:9px; font-weight:800; text-decoration:none; font-size:.93rem; }
        .btn-pix { background:linear-gradient(135deg,#059669,#10B981); color:#04120D; }
        .btn-outline { border:1px solid var(--border); color:var(--text); }
        .btn-outline:hover { border-color:var(--cyan); color:var(--cyan); }
        .faq-item { border-bottom:1px solid var(--border); padding:.85rem 0; }
        .faq-item:last-child { border-bottom:0; }
        .faq-q { font-weight:700; color:#fff; margin-bottom:.3rem; }
    </style>
</head>
<body>
<?php grid402_render_public_nav(['active' => '/guias', 'domain' => $domain, 'show_lang' => false]); ?>
<main class="wrap">
    <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="/">Home</a> / <a href="/guias"><?php echo $isEn ? 'Guides' : 'Guias'; ?></a> / <span><?php echo $esc((string) $guide['category']); ?></span>
    </nav>

    <article>
        <span class="badge"><?php echo $esc((string) $guide['badge']); ?></span>
        <h1><?php echo $esc((string) $guide['h1']); ?></h1>
        <div class="meta-bar">
            <span><?php echo $isEn ? 'Author:' : 'Autor:'; ?> <strong><?php echo $esc((string) $guide['author']); ?></strong></span>
            <span>·</span>
            <span><?php echo $isEn ? 'Published:' : 'Publicado em:'; ?> <time datetime="<?php echo $esc((string) $guide['published_at']); ?>"><?php echo $esc((string) $guide['published_at']); ?></time></span>
            <span>·</span>
            <span><?php echo $isEn ? 'Updated:' : 'Atualizado em:'; ?> <time datetime="<?php echo $esc((string) $guide['updated_at']); ?>"><?php echo $esc((string) $guide['updated_at']); ?></time></span>
            <span>·</span>
            <span><?php echo $esc((string) $guide['reading_time']); ?></span>
        </div>

        <div class="lead-box">
            <strong><?php echo $isEn ? 'Direct Answer:' : 'Resposta Direta:'; ?></strong>
            <?php echo $esc((string) $guide['lead_answer']); ?>
        </div>

        <?php foreach ((array) ($guide['sections'] ?? []) as $sec): ?>
        <section>
            <h2><?php echo $esc((string) $sec['heading']); ?></h2>
            <div class="card">
                <?php if (!empty($sec['citability_block'])): ?>
                <p style="margin-top:0;color:#E2E8F0;"><?php echo $esc((string) $sec['citability_block']); ?></p>
                <?php elseif (!empty($sec['text'])): ?>
                <p style="margin-top:0;"><?php echo $esc((string) $sec['text']); ?></p>
                <?php endif; ?>
                <?php if (!empty($sec['bullets']) && is_array($sec['bullets'])): ?>
                <ul class="list">
                    <?php foreach ($sec['bullets'] as $b): ?>
                    <li><?php echo $esc((string) $b); ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </section>
        <?php endforeach; ?>

        <?php if (!empty($guide['summary_table']['headers']) && !empty($guide['summary_table']['rows'])): ?>
        <section>
            <h2><?php echo $isEn ? 'Quick Reference Table' : 'Tabela Resumo de Referência'; ?></h2>
            <div class="card" style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <?php foreach ($guide['summary_table']['headers'] as $hdr): ?>
                            <th><?php echo $esc((string) $hdr); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($guide['summary_table']['rows'] as $row): ?>
                        <tr>
                            <?php foreach ($row as $idx => $cell): ?>
                            <td><?php echo $idx === 0 ? '<strong>' . $esc((string) $cell) . '</strong>' : $esc((string) $cell); ?></td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>

        <?php if (!empty($guide['code_examples'])): ?>
        <section>
            <h2><?php echo $isEn ? 'Copy-and-Run Code Examples' : 'Exemplos Práticos Prontos para Copiar'; ?></h2>
            <?php foreach ($guide['code_examples'] as $ex): ?>
            <div class="card">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;">
                    <strong><?php echo $esc((string) $ex['label']); ?></strong>
                    <button type="button" class="copy-snippet-btn" data-snippet-lang="<?php echo $esc((string) ($ex['lang'] ?? 'code')); ?>" style="background:transparent;border:1px solid var(--border);color:var(--cyan);border-radius:6px;padding:.2rem .55rem;font-size:.75rem;font-weight:700;cursor:pointer;"><?php echo $isEn ? 'Copy' : 'Copiar'; ?></button>
                </div>
                <pre><?php echo $esc((string) $ex['code']); ?></pre>
            </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <?php if (!empty($guide['faq'])): ?>
        <section>
            <h2><?php echo $isEn ? 'Frequently Asked Questions (FAQ)' : 'Perguntas Frequentes (FAQ)'; ?></h2>
            <div class="card">
                <?php foreach ($guide['faq'] as $faq): ?>
                <div class="faq-item">
                    <div class="faq-q"><?php echo $esc((string) $faq['q']); ?></div>
                    <div style="color:var(--muted);font-size:.94rem;"><?php echo $esc((string) $faq['a']); ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php if (!empty($guide['primary_cta'])): ?>
        <section class="card" style="border-color:rgba(16,185,129,.45);">
            <h2 style="margin-top:0;"><?php echo $isEn ? 'Put This Guide Into Production' : 'Coloque Este Guia em Produção Agora'; ?></h2>
            <p style="margin:0;"><?php echo $isEn ? 'Start with free Sandbox calls (X-Payment: demo) or activate instant credits with zero monthly subscription.' : 'Comece com testes gratuitos no Sandbox (X-Payment: demo) ou ative créditos imediatos via Pix sem mensalidade.'; ?></p>
            <div class="cta-row">
                <a class="btn btn-pix"
                   href="<?php echo $esc((string) $guide['primary_cta']['href']); ?>"
                   data-g402-organic-event="organic_guide_cta_click"
                   data-g402-organic-context="<?php echo $esc($slug); ?>">
                    <?php echo $esc((string) $guide['primary_cta']['label']); ?>
                </a>
                <?php if (!empty($guide['primary_cta']['secondary_href'])): ?>
                <a class="btn btn-outline"
                   href="<?php echo $esc((string) $guide['primary_cta']['secondary_href']); ?>"
                   data-g402-organic-event="organic_guide_cta_click"
                   data-g402-organic-context="<?php echo $esc($slug); ?>">
                    <?php echo $esc((string) $guide['primary_cta']['secondary_label']); ?>
                </a>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>
    </article>

<?php grid402_render_organic_growth_banner([
    'lang' => $htmlLang,
    'context' => 'guide_' . $slug,
    'links' => (array) ($guide['related_links'] ?? []),
]); ?>
</main>
<script>
(function(){
    var slug = <?php echo json_encode($slug, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    var copiedLabel = <?php echo json_encode($isEn ? 'Copied!' : 'Copiado!', JSON_UNESCAPED_UNICODE); ?>;
    document.querySelectorAll('.copy-snippet-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            var card = btn.closest('.card');
            var pre = card ? card.querySelector('pre') : null;
            if (!pre) return;
            var txt = pre.textContent || '';
            var lang = btn.getAttribute('data-snippet-lang') || 'code';
            var done = function(){
                var prev = btn.textContent;
                btn.textContent = copiedLabel;
                setTimeout(function(){ btn.textContent = prev; }, 1600);
                try {
                    if (window.grid402Track) {
                        window.grid402Track('api_docs_snippet_copied', { page: 'guide_' + slug, snippet_lang: lang });
                    }
                } catch (_) {}
            };
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                navigator.clipboard.writeText(txt).then(done).catch(function(){});
            }
        });
    });
})();
</script>
</body>
</html>
