<?php
/**
 * Testes offline — Páginas Horizonte 1 (/apis-para-lovable, /comparar-kyb-brasil, sitemap e rodapé condicional)
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
define('GRID402_TESTING', true);

$pass = 0;
$fail = 0;
function check(bool $cond, string $msg): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "[PASS] {$msg}\n"; } else { $fail++; echo "[FAIL] {$msg}\n"; }
}

// 1. /apis-para-lovable SSR
ob_start();
require __DIR__ . '/../public_html/apis_lovable.php';
$lovableHtml = (string) ob_get_clean();

check(str_contains($lovableHtml, '<html lang="pt-BR">'), 'apis-para-lovable lang=pt-BR');
check(substr_count($lovableHtml, '<h1') === 1, 'apis-para-lovable has exactly 1 H1');
check(str_contains($lovableHtml, 'class="aeo-block"'), 'apis-para-lovable has AEO extraction blockquote');
foreach (['Lovable', 'Cursor', 'Bolt', 'v0', 'n8n', 'npx', 'grid402-mcp'] as $kw) {
    check(str_contains($lovableHtml, $kw), "apis-para-lovable covers {$kw}");
}
check(str_contains($lovableHtml, 'application/ld+json') && str_contains($lovableHtml, 'FAQPage') && str_contains($lovableHtml, 'SoftwareApplication'), 'apis-para-lovable has valid JSON-LD markers');
check(!preg_match('/apibrasil|api\s*brasil/i', $lovableHtml), 'apis-para-lovable does not mention competitor by name');
check(!preg_match('/revolucion[aá]ri|game-changing|10x/i', $lovableHtml), 'apis-para-lovable avoids banned buzzwords');

preg_match_all('/<details>\s*<summary>.*?<\/summary>\s*<p>(.*?)<\/p>\s*<\/details>/s', $lovableHtml, $faqMatches);
check(count($faqMatches[1]) >= 6, 'apis-para-lovable has >= 6 FAQ items (' . count($faqMatches[1]) . ')');
$allShort = true;
foreach ($faqMatches[1] as $ans) {
    $words = preg_split('/\s+/u', trim(strip_tags($ans)), -1, PREG_SPLIT_NO_EMPTY);
    if (count($words ?: []) >= 50) {
        $allShort = false;
        echo "  [WARN] Long FAQ (" . count($words ?: []) . " words): {$ans}\n";
    }
}
check($allShort, 'all FAQ answers < 50 words');

// 2. Rodapé público condicional SEM variáveis .env configuradas
check(!str_contains($lovableHtml, 'a configurar no .env'), 'legal footer hides placeholder when env empty');
check(str_contains($lovableHtml, '/trust') && str_contains($lovableHtml, 'Grid402 Network Intelligence'), 'legal footer preserves brand and /trust');

// 3. /comparar-kyb-brasil
ob_start();
require __DIR__ . '/../public_html/comparar.php';
$cmpHtml = (string) ob_get_clean();

check(str_contains($cmpHtml, 'Preço Aberto vs. Sob Consulta com CNPJ'), 'comparar.php has open vs closed pricing matrix');
check(!preg_match('/apibrasil|api\s*brasil/i', $cmpHtml), 'comparar.php never cites APIBrasil by name');
check(!str_contains($cmpHtml, 'a configurar no .env'), 'comparar.php hides legal placeholder when env empty');
check(str_contains($cmpHtml, '43 APIs') && str_contains($cmpHtml, '45 ferramentas MCP'), 'comparar.php reflects 43 APIs and 45 MCP tools');

// 4. Rodapé COM variáveis .env preenchidas (escape XSS)
putenv('GRID402_LEGAL_NAME=Grid402 Demo LTDA <script>');
putenv('GRID402_LEGAL_DOC=00.000.000/0001-91');
putenv('GRID402_LEGAL_ADDRESS=Av. Paulista, 1000 - SP');
$filledFooter = grid402_render_legal_footer();
check(str_contains($filledFooter, '00.000.000/0001-91') && str_contains($filledFooter, 'Av. Paulista, 1000 - SP'), 'legal footer renders filled env values');
check(!str_contains($filledFooter, '<script>') && str_contains($filledFooter, '&lt;script&gt;'), 'legal footer escapes HTML/XSS');
putenv('GRID402_LEGAL_NAME');
putenv('GRID402_LEGAL_DOC');
putenv('GRID402_LEGAL_ADDRESS');

// 5. Router, htaccess e sitemap
$router = (string) file_get_contents(__DIR__ . '/../public_html/router.php');
$htaccess = (string) file_get_contents(__DIR__ . '/../public_html/.htaccess');
$sitemap = (string) file_get_contents(__DIR__ . '/../public_html/sitemap.xml');
check(str_contains($router, "'/apis-para-lovable' => 'apis_lovable.php'"), 'router.php maps /apis-para-lovable');
check(str_contains($htaccess, 'apis-para-lovable'), '.htaccess maps /apis-para-lovable');
check(str_contains($sitemap, 'https://grid402.online/apis-para-lovable'), 'sitemap.xml lists /apis-para-lovable');

echo "\nTotal: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
