<?php
/**
 * Suite de Testes Automatizados: Campanha de Tráfego Orgânico SEO/GEO, Hub /guias e Growth Loops
 *
 * Valida integralmente os cenários das specs:
 * - organic-growth-campaign
 * - human-revenue-funnel (delta)
 * - agent-discovery (delta)
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_server.php';

echo "====================================================================\n";
echo "  Grid402: Testes da Campanha Orgânica SEO/GEO, /guias e /growth\n";
echo "====================================================================\n\n";

$server = grid402_start_server([
    'docroot' => __DIR__ . '/../public_html',
    'router' => __DIR__ . '/router.php',
    'probe' => '/guias',
]);

$baseUrl = $server['base_url'];
$rootDir = dirname(__DIR__);
$passed = 0;
$failed = 0;

function oc_assert(bool $cond, string $label, string $details = ''): void
{
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$label}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$label}" . ($details !== '' ? " — {$details}" : '') . "\n";
        $failed++;
    }
}

function oc_http_get(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
}

function oc_extract_jsonld(string $html): ?array
{
    if (preg_match('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m) !== 1) {
        return null;
    }
    $decoded = json_decode(trim($m[1]), true);
    return is_array($decoded) ? $decoded : null;
}

try {
    // 1. Todas as 6 LPs PT-BR, 3 LPs EN, 3 Comparativos, /guias e 4 artigos pilar
    $seoRoutes = [
        '/api-cnpj' => ['lang' => 'pt-BR', 'type' => 'lp_pt'],
        '/api-sancoes-cgu' => ['lang' => 'pt-BR', 'type' => 'lp_pt'],
        '/api-dias-uteis-anbima' => ['lang' => 'pt-BR', 'type' => 'lp_pt'],
        '/api-dossie-kyb' => ['lang' => 'pt-BR', 'type' => 'lp_pt'],
        '/api-lote-cnpj' => ['lang' => 'pt-BR', 'type' => 'lp_pt'],
        '/api-n8n-cnpj' => ['lang' => 'pt-BR', 'type' => 'lp_pt'],
        '/url-to-markdown-api' => ['lang' => 'en', 'type' => 'lp_en'],
        '/global-kyb-api' => ['lang' => 'en', 'type' => 'lp_en'],
        '/zero-pii-email-verification-api' => ['lang' => 'en', 'type' => 'lp_en'],
        '/alternativa-api-cnpj-sem-mensalidade' => ['lang' => 'pt-BR', 'type' => 'comparison'],
        '/alternativa-firecrawl-url-markdown' => ['lang' => 'en', 'type' => 'comparison'],
        '/alternativa-zerobounce-zero-pii' => ['lang' => 'pt-BR', 'type' => 'comparison'],
        '/guias' => ['lang' => 'pt-BR', 'type' => 'guides_index'],
        '/guias/como-consultar-cnpj-e-cgu-no-n8n' => ['lang' => 'pt-BR', 'type' => 'guide'],
        '/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil' => ['lang' => 'pt-BR', 'type' => 'guide'],
        '/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api' => ['lang' => 'pt-BR', 'type' => 'guide'],
        '/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp' => ['lang' => 'en', 'type' => 'guide'],
        '/guias/x402-pre-payment-security-guard-for-ai-agents' => ['lang' => 'en', 'type' => 'guide', 'wave2' => true, 'cta_en' => true],
        '/guias/como-proteger-agentes-ia-com-x402-guard' => ['lang' => 'pt-BR', 'type' => 'guide', 'wave2' => true, 'cta_pt' => true],
        '/guias/ai-agent-token-safety-ofac-and-kyb-api-guide' => ['lang' => 'en', 'type' => 'guide', 'wave2' => true, 'cta_en' => true],
    ];

    $seenTitles = [];
    $seenDescs = [];

    echo "1. Validando rotas SSR (LPs, Comparativos e Hub /guias)...\n";
    foreach ($seoRoutes as $route => $meta) {
        $res = oc_http_get($baseUrl . $route);
        $html = $res['body'];
        oc_assert($res['code'] === 200, "HTTP 200 em {$route}", "Recebido {$res['code']}");
        oc_assert(str_contains($html, '<html lang="' . $meta['lang'] . '"'), "Idioma {$meta['lang']} em {$route}");

        preg_match_all('#<h1\b[^>]*>.*?</h1>#is', $html, $h1Matches);
        oc_assert(count($h1Matches[0]) === 1, "Exatamente um <h1> em {$route}", 'Count=' . count($h1Matches[0]));

        $canonical = 'https://grid402.online' . $route;
        oc_assert(str_contains($html, 'rel="canonical" href="' . $canonical . '"'), "Canonical absoluto em {$route}");
        oc_assert(!str_contains($html, 'fonts.googleapis.com'), "Zero Google Fonts externo em {$route}");
        oc_assert(str_contains($html, 'href="/growth"'), "Banner/link /growth presente em {$route}");
        oc_assert(str_contains($html, 'href="/guias"'), "Link /guias presente na navegação ou rodapé de {$route}");

        if (preg_match('#<title>(.*?)</title>#is', $html, $tm) === 1) {
            $t = trim($tm[1]);
            oc_assert($t !== '' && !isset($seenTitles[$t]), "Title único em {$route}", $t);
            $seenTitles[$t] = true;
        } else {
            oc_assert(false, "Tag <title> ausente em {$route}");
        }

        if (preg_match('#<meta\s+name="description"\s+content="([^"]+)"#i', $html, $dm) === 1) {
            $d = trim($dm[1]);
            oc_assert($d !== '' && !isset($seenDescs[$d]), "Meta description única em {$route}");
            $seenDescs[$d] = true;
        } else {
            oc_assert(false, "Meta description ausente em {$route}");
        }

        $jsonLd = oc_extract_jsonld($html);
        oc_assert(is_array($jsonLd) && isset($jsonLd['@graph']), "JSON-LD válido em {$route}");

        $graphTypes = array_map(static fn($n) => (string) ($n['@type'] ?? ''), (array) ($jsonLd['@graph'] ?? []));

        if ($meta['type'] === 'lp_en') {
            oc_assert(str_contains($html, '/pass?lang=en&amp;tier=starter_usd'), "CTA Stripe USD $5 presente em {$route}");
            $softApp = $jsonLd['@graph'][0] ?? [];
            oc_assert(($softApp['offers']['price'] ?? '') === '5.00' && ($softApp['offers']['priceCurrency'] ?? '') === 'USD', "JSON-LD Offer $5.00 USD em {$route}");
        }

        if ($meta['type'] === 'comparison') {
            oc_assert(str_contains($html, '<table>'), "Tabela comparativa <table> presente em {$route}");
            oc_assert(str_contains($html, 'NÃO é a Melhor Escolha') || str_contains($html, 'NOT the Best Fit'), "Seção honesta de limites presente em {$route}");
            oc_assert(in_array('SoftwareApplication', $graphTypes, true) && in_array('FAQPage', $graphTypes, true), "JSON-LD SoftwareApplication + FAQPage em {$route}");
        }

        if ($meta['type'] === 'guides_index') {
            oc_assert(in_array('CollectionPage', $graphTypes, true) && in_array('BreadcrumbList', $graphTypes, true), "JSON-LD CollectionPage + BreadcrumbList em /guias");
        }

        if ($meta['type'] === 'guide') {
            oc_assert(
                in_array('Article', $graphTypes, true) && in_array('BreadcrumbList', $graphTypes, true) && in_array('FAQPage', $graphTypes, true),
                "JSON-LD Article + BreadcrumbList + FAQPage em {$route}"
            );
            $articleNode = $jsonLd['@graph'][0] ?? [];
            oc_assert(!empty($articleNode['datePublished']) && !empty($articleNode['dateModified']), "Metadados datePublished/dateModified em {$route}");
            if (!empty($meta['wave2'])) {
                $uLen = static fn(string $s): int => (int) preg_match_all('/./u', html_entity_decode($s, ENT_QUOTES, 'UTF-8'));
                if (preg_match('#<title>(.*?)</title>#is', $html, $twm) === 1) {
                    $tl = $uLen(trim($twm[1]));
                    oc_assert($tl >= 50 && $tl <= 60, "Title 50-60 chars em {$route}", "Len={$tl}");
                }
                if (preg_match('#<meta\s+name="description"\s+content="([^"]+)"#i', $html, $dwm) === 1) {
                    $dl = $uLen(trim($dwm[1]));
                    oc_assert($dl >= 140 && $dl <= 160, "Meta description 140-160 chars em {$route}", "Len={$dl}");
                }
                $faqNode = null;
                foreach ((array) ($jsonLd['@graph'] ?? []) as $node) {
                    if (($node['@type'] ?? '') === 'FAQPage') {
                        $faqNode = $node;
                        break;
                    }
                }
                $faqItems = (array) ($faqNode['mainEntity'] ?? []);
                oc_assert(count($faqItems) === 5, "Exatamente 5 FAQs em {$route}", 'Count=' . count($faqItems));
                foreach ($faqItems as $fi => $fq) {
                    $ans = trim((string) ($fq['acceptedAnswer']['text'] ?? ''));
                    $awc = count((array) preg_split('/\s+/u', $ans));
                    oc_assert($awc > 0 && $awc <= 50, "FAQ #{$fi} <=50 palavras em {$route}", "Words={$awc}");
                }
                if (!empty($meta['cta_en'])) {
                    oc_assert(str_contains($html, '/pass?lang=en&amp;tier=starter_usd'), "CTA Stripe USD $5 em {$route}");
                }
                if (!empty($meta['cta_pt'])) {
                    oc_assert(str_contains($html, '/pass?tier=starter&amp;method=pix'), "CTA Pix R$ 12 em {$route}");
                }
            }
        }
    }

    // 1b. Método HTTP preciso nos cards da Home
    echo "\n1b. Validando método HTTP real nos cards da Home (/)...\n";
    $homeRes = oc_http_get($baseUrl . '/');
    oc_assert($homeRes['code'] === 200, 'HTTP 200 na Home /');
    oc_assert(str_contains($homeRes['body'], '<div class="card-route">POST /api/v1/x402-guard</div>'), 'Home exibe POST /api/v1/x402-guard');
    oc_assert(str_contains($homeRes['body'], '<div class="card-route">POST /api/v1/batch</div>'), 'Home exibe POST /api/v1/batch');
    oc_assert(str_contains($homeRes['body'], '<div class="card-route">POST /api/v1/email-verify</div>'), 'Home exibe POST /api/v1/email-verify');
    oc_assert(str_contains($homeRes['body'], '<div class="card-route">GET /api/v1/cnpj</div>'), 'Home mantém GET /api/v1/cnpj');

    // 2. HTTP 404 amigável para guia inexistente
    echo "\n2. Validando HTTP 404 para slug inválido em /guias...\n";
    $res404 = oc_http_get($baseUrl . '/guias/artigo-inexistente-xyz');
    oc_assert($res404['code'] === 404, "HTTP 404 em /guias/artigo-inexistente-xyz", "Recebido {$res404['code']}");
    oc_assert(str_contains($res404['body'], 'href="/guias"'), "Página 404 oferece retorno para /guias");

    // 3. Banner /growth e links /guias nas 4 ferramentas web
    echo "\n3. Validando loop /growth nas 4 ferramentas web...\n";
    foreach (['/dossie-kyb', '/lote-cnpj', '/calculadora-dias-uteis-anbima', '/verificador-email-b2b'] as $toolRoute) {
        $resTool = oc_http_get($baseUrl . $toolRoute);
        oc_assert($resTool['code'] === 200, "HTTP 200 em {$toolRoute}");
        oc_assert(str_contains($resTool['body'], 'href="/growth"'), "Link /growth integrado em {$toolRoute}");
        oc_assert(str_contains($resTool['body'], 'href="/guias'), "Link /guias integrado em {$toolRoute}");
    }

    // 4. Sitemap, robots.txt e llms.txt
    echo "\n4. Validando sitemap.xml, robots.txt e llms.txt...\n";
    $sitemapXml = @simplexml_load_file($rootDir . '/public_html/sitemap.xml');
    oc_assert($sitemapXml !== false, "public_html/sitemap.xml é XML válido");
    $locs = [];
    if ($sitemapXml !== false) {
        foreach ($sitemapXml->url as $u) {
            $locs[] = trim((string) $u->loc);
        }
    }
    $expectedSitemapUrls = [
        'https://grid402.online/api-dossie-kyb',
        'https://grid402.online/api-lote-cnpj',
        'https://grid402.online/api-n8n-cnpj',
        'https://grid402.online/alternativa-api-cnpj-sem-mensalidade',
        'https://grid402.online/alternativa-firecrawl-url-markdown',
        'https://grid402.online/alternativa-zerobounce-zero-pii',
        'https://grid402.online/guias',
        'https://grid402.online/guias/como-consultar-cnpj-e-cgu-no-n8n',
        'https://grid402.online/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil',
        'https://grid402.online/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api',
        'https://grid402.online/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp',
        'https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents',
        'https://grid402.online/guias/como-proteger-agentes-ia-com-x402-guard',
        'https://grid402.online/guias/ai-agent-token-safety-ofac-and-kyb-api-guide',
    ];
    foreach ($expectedSitemapUrls as $u) {
        oc_assert(in_array($u, $locs, true), "Sitemap contém {$u}");
    }
    oc_assert(count($locs) === 42, 'Sitemap possui exatamente 42 URLs HTML', 'Count=' . count($locs));

    $robotsRes = oc_http_get($baseUrl . '/robots.txt');
    oc_assert($robotsRes['code'] === 200 && str_contains($robotsRes['body'], 'Allow: /guias'), "robots.txt contém Allow: /guias");

    $llmsRes = oc_http_get($baseUrl . '/llms.txt');
    oc_assert($llmsRes['code'] === 200, "GET /llms.txt retorna HTTP 200");
    oc_assert(!str_contains($llmsRes['body'], '&'), "llms.txt mantém ZERO ocorrências do caractere &");
    oc_assert(str_contains($llmsRes['body'], 'https://grid402.online/guias'), "llms.txt lista /guias");
    oc_assert(str_contains($llmsRes['body'], 'https://grid402.online/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp'), "llms.txt lista guia EN x402/MCP");
    oc_assert(str_contains($llmsRes['body'], 'https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents'), "llms.txt lista guia EN x402-guard");
    oc_assert(str_contains($llmsRes['body'], 'https://grid402.online/guias/como-proteger-agentes-ia-com-x402-guard'), "llms.txt lista guia PT-BR x402-guard");
    oc_assert(str_contains($llmsRes['body'], 'https://grid402.online/guias/ai-agent-token-safety-ofac-and-kyb-api-guide'), "llms.txt lista guia EN token-safety/OFAC/KYB");

    // 5. Script IndexNow --dry-run
    echo "\n5. Validando scripts/ping_indexnow.php --dry-run...\n";
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($rootDir . '/scripts/ping_indexnow.php') . ' --dry-run';
    $outLines = [];
    $exitCode = 1;
    exec($cmd, $outLines, $exitCode);
    $idxJson = json_decode(implode("\n", $outLines), true);
    oc_assert($exitCode === 0, "ping_indexnow.php --dry-run retorna exit code 0", "Exit={$exitCode}");
    oc_assert(is_array($idxJson) && ($idxJson['host'] ?? '') === 'grid402.online', "Payload IndexNow possui host grid402.online");
    oc_assert(in_array('https://grid402.online/guias', (array) ($idxJson['urlList'] ?? []), true), "Payload IndexNow inclui https://grid402.online/guias");

    // 6. Integridade dos 6 documentos em docs/organic-campaign/
    echo "\n6. Validando os 6 documentos em docs/organic-campaign/...\n";
    $docs = [
        'SEO-STRATEGY.md' => ['Cluster', '90'],
        'GEO-ANALYSIS.md' => ['Citability', '134'],
        'COMPETITOR-ANALYSIS.md' => ['NÃO é a Melhor Escolha', 'Zero-PII'],
        'CONTENT-CALENDAR.md' => ['12 Semanas', '5 a 10 horas'],
        'GROWTH-LOOPS.md' => ['AARRR', 'K-Factor'],
        'CONTENT-KIT.md' => ['LinkedIn', 'canonical_url'],
        'X402-GUARD-LAUNCH-KIT.md' => ['Show HN', 'TabNews', 'Directory Update Kit', '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90', 'bestmcp.it', 'x402station.io'],
    ];
    foreach ($docs as $file => $mustContain) {
        $path = $rootDir . '/docs/organic-campaign/' . $file;
        $exists = is_file($path);
        oc_assert($exists, "Arquivo docs/organic-campaign/{$file} existe");
        if ($exists) {
            $content = (string) file_get_contents($path);
            oc_assert(strlen($content) > 1000, "docs/organic-campaign/{$file} possui conteúdo substancial");
            foreach ($mustContain as $needle) {
                oc_assert(str_contains($content, $needle), "docs/organic-campaign/{$file} contém '{$needle}'");
            }
        }
    }
} finally {
    grid402_stop_server($server);
}

echo "\n====================================================================\n";
echo "  Resumo: {$passed} passou | {$failed} falhou\n";
echo "====================================================================\n";

exit($failed === 0 ? 0 : 1);
