<?php
/**
 * Teste automatizado P1.3:
 * - Home corrige href="/console" para href="#console"
 * - Todos os 13 titles sinalizados pelo Bing + api-sancoes-cgu + api-dias-uteis-anbima em 50–60 chars
 * - Todas as 15 meta descriptions em 140–160 chars + ausência de "32 public-data"
 * - BreadcrumbList JSON-LD válido em bloco separado em todas as LPs e 4 ferramentas
 * - Blocos diretos GEO (40–60 palavras) + links contextuais nas 3 LPs PT-BR foco
 * - Crosslinks em inglês nas LPs de idioma en
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = 0;

function p13_assert(string $label, bool $cond, string $detail = ''): void {
    global $failures;
    if ($cond) {
        echo "[PASS] {$label}\n";
    } else {
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
        $failures++;
    }
}

function p13_len(string $s): int {
    return (int) preg_match_all('/./u', $s);
}

function p13_render(string $root, string $file, array $query = []): string {
    $full = $root . '/public_html/' . $file;
    $qStr = http_build_query($query);
    $uri = '/' . $file . ($qStr !== '' ? ('?' . $qStr) : '');
    $code = sprintf(
        '$_SERVER["REQUEST_URI"]=%s; $_GET=%s; $_SERVER["HTTP_HOST"]="grid402.online"; $_SERVER["REQUEST_METHOD"]="GET"; require %s;',
        var_export($uri, true),
        var_export($query, true),
        var_export($full, true)
    );
    $env = [
        'SystemRoot' => getenv('SystemRoot') ?: '',
        'PATH' => getenv('PATH') ?: '',
        'GRID402_MP_SANDBOX' => 'true',
    ];
    $proc = proc_open([PHP_BINARY, '-d', 'allow_url_fopen=0', '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root . '/public_html', $env);
    if (!is_resource($proc)) {
        return '';
    }
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return $out;
}

// 1. Home href="#console"
$indexSrc = (string) file_get_contents($root . '/public_html/index.php');
p13_assert('Home nao contem href="/console"', !str_contains($indexSrc, 'href="/console"'));
p13_assert('Home aponta Console para href="#console"', str_contains($indexSrc, 'href="#console"'));
p13_assert('Home mantem section id="console"', str_contains($indexSrc, 'id="console"'));

// 2. Guides stale count
$guidesSrc = (string) file_get_contents($root . '/public_html/includes/guides_catalog.php');
p13_assert('guides_catalog.php sem referencia obsoleta 32 public-data', !str_contains($guidesSrc, '32 public-data') && str_contains($guidesSrc, '36 public-data'));

// 3. 15 páginas auditadas: title 50–60, description 140–160, BreadcrumbList JSON-LD
$targets = [
    '/api-cnpj' => ['seo_landing.php', ['slug' => 'api-cnpj'], 'pt-BR'],
    '/api-sancoes-cgu' => ['seo_landing.php', ['slug' => 'api-sancoes-cgu'], 'pt-BR'],
    '/api-dias-uteis-anbima' => ['seo_landing.php', ['slug' => 'api-dias-uteis-anbima'], 'pt-BR'],
    '/url-to-markdown-api' => ['seo_landing.php', ['slug' => 'url-to-markdown-api'], 'en'],
    '/global-kyb-api' => ['seo_landing.php', ['slug' => 'global-kyb-api'], 'en'],
    '/zero-pii-email-verification-api' => ['seo_landing.php', ['slug' => 'zero-pii-email-verification-api'], 'en'],
    '/alternativa-api-cnpj-sem-mensalidade' => ['seo_landing.php', ['slug' => 'alternativa-api-cnpj-sem-mensalidade'], 'pt-BR'],
    '/alternativa-firecrawl-url-markdown' => ['seo_landing.php', ['slug' => 'alternativa-firecrawl-url-markdown'], 'en'],
    '/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil' => ['guides.php', ['slug' => 'como-fazer-kyb-de-fornecedores-e-clientes-no-brasil'], 'pt-BR'],
    '/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api' => ['guides.php', ['slug' => 'como-calcular-dias-uteis-anbima-e-boletos-via-api'], 'pt-BR'],
    '/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp' => ['guides.php', ['slug' => 'how-ai-agents-pay-for-apis-with-x402-and-mcp'], 'en'],
    '/dossie-kyb' => ['dossie_kyb.php', [], 'pt-BR'],
    '/lote-cnpj' => ['lote_cnpj.php', [], 'pt-BR'],
    '/calculadora-dias-uteis-anbima' => ['calculadora_anbima.php', [], 'pt-BR'],
    '/verificador-email-b2b' => ['verificador_email.php', [], 'pt-BR'],
];

$rendered = [];
foreach ($targets as $path => [$file, $q, $lang]) {
    $html = p13_render($root, $file, $q);
    $rendered[$path] = $html;
    $title = preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $tm) ? html_entity_decode(trim($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $desc = preg_match('/<meta\s+name="description"\s+content="([^"]*)"/is', $html, $dm) ? html_entity_decode(trim($dm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $tl = p13_len($title);
    $dl = p13_len($desc);
    p13_assert("{$path} title 50-60 ({$tl})", $tl >= 50 && $tl <= 60, $title);
    p13_assert("{$path} description 140-160 ({$dl})", $dl >= 140 && $dl <= 160, $desc);

    // BreadcrumbList em JSON-LD válido com URLs absolutas
    $hasBreadcrumb = false;
    $allJsonOk = true;
    $absOk = true;
    if (preg_match_all('/<script\s+type="application\/ld\+json"[^>]*>(.*?)<\/script>/is', $html, $scripts)) {
        foreach ($scripts[1] as $rawJson) {
            $decoded = json_decode(trim($rawJson), true);
            if (!is_array($decoded)) {
                $allJsonOk = false;
                continue;
            }
            if (($decoded['@type'] ?? '') === 'BreadcrumbList' && !empty($decoded['itemListElement'])) {
                $hasBreadcrumb = true;
                foreach ($decoded['itemListElement'] as $li) {
                    if (!str_starts_with((string) ($li['item'] ?? ''), 'https://grid402.online/')) {
                        $absOk = false;
                    }
                    if (str_contains((string) ($li['name'] ?? ''), '<')) {
                        $absOk = false;
                    }
                }
            } elseif (isset($decoded['@graph']) && is_array($decoded['@graph'])) {
                foreach ($decoded['@graph'] as $node) {
                    if (($node['@type'] ?? '') === 'BreadcrumbList') {
                        $hasBreadcrumb = true;
                    }
                }
            }
        }
    }
    p13_assert("{$path} JSON-LD valido + BreadcrumbList absoluto", $allJsonOk && $hasBreadcrumb && $absOk, "json={$allJsonOk} bc={$hasBreadcrumb} abs={$absOk}");

    if ($file === 'seo_landing.php' && $lang === 'en') {
        preg_match('/<nav class="crosslinks"[^>]*>(.*?)<\/nav>/is', $html, $nm);
        $navHtml = (string) ($nm[1] ?? '');
        p13_assert("{$path} crosslinks EN sem labels PT", $navHtml !== '' && !str_contains($navHtml, 'Guias Técnicos') && !str_contains($navHtml, 'Alternativa CNPJ') && !str_contains($navHtml, 'Dossiê 360º KYB'));
    }
}

// 4. Outras LPs de seo_landing.php tambem devem ter BreadcrumbList
foreach (['api-dossie-kyb', 'api-lote-cnpj', 'api-n8n-cnpj', 'alternativa-zerobounce-zero-pii'] as $extraSlug) {
    $html = p13_render($root, 'seo_landing.php', ['slug' => $extraSlug]);
    p13_assert("/{$extraSlug} possui BreadcrumbList separado", str_contains($html, '"@type": "BreadcrumbList"'));
}

// 5. Blocos GEO (40–60 palavras) + links contextuais nas 3 LPs PT-BR foco
$geoChecks = [
    '/api-dias-uteis-anbima' => ['/calculadora-dias-uteis-anbima', '/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api'],
    '/api-cnpj' => ['/lote-cnpj', '/dossie-kyb', '/api-sancoes-cgu'],
    '/api-sancoes-cgu' => ['/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil', '/dossie-kyb'],
];
foreach ($geoChecks as $path => $expectedLinks) {
    $html = $rendered[$path];
    preg_match('/<section class="card geo-direct".*?<p[^>]*>(.*?)<\/p>/is', $html, $gm);
    $geoText = trim(html_entity_decode(strip_tags((string) ($gm[1] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $wc = $geoText !== '' ? count(preg_split('/\s+/u', $geoText)) : 0;
    p13_assert("{$path} bloco GEO direto 40-60 palavras ({$wc}w)", $wc >= 40 && $wc <= 60, $geoText);
    foreach ($expectedLinks as $lnk) {
        p13_assert("{$path} linka contextualmente para {$lnk}", str_contains($html, 'href="' . $lnk . '"'));
    }
}

echo "\nTotal failures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
