<?php
/**
 * Grid402 // Utilitário CLI Seguro de Ping IndexNow
 *
 * Uso:
 *   php scripts/ping_indexnow.php --dry-run
 *   php scripts/ping_indexnow.php --dry-run --only-new
 *   php scripts/ping_indexnow.php
 *
 * Lê a chave dinamicamente do arquivo público IndexNow (sem hardcoding)
 * e extrai as URLs canônicas de public_html/sitemap.xml.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

$args = array_slice($argv ?? [], 1);
$dryRun = in_array('--dry-run', $args, true);
$onlyNew = in_array('--only-new', $args, true);

$rootDir = dirname(__DIR__);
$publicDir = $rootDir . DIRECTORY_SEPARATOR . 'public_html';
$keyFile = $publicDir . DIRECTORY_SEPARATOR . 'g402indexnow8453a9b2c7e1f4d60318.txt';
$sitemapFile = $publicDir . DIRECTORY_SEPARATOR . 'sitemap.xml';

if (!is_file($keyFile)) {
    fwrite(STDERR, "ERRO: Arquivo de chave IndexNow não encontrado em {$keyFile}\n");
    exit(1);
}

$key = trim((string) file_get_contents($keyFile));
if ($key === '') {
    fwrite(STDERR, "ERRO: Arquivo de chave IndexNow está vazio.\n");
    exit(1);
}

if (!is_file($sitemapFile)) {
    fwrite(STDERR, "ERRO: Sitemap não encontrado em {$sitemapFile}\n");
    exit(1);
}

$xml = @simplexml_load_file($sitemapFile);
if ($xml === false) {
    fwrite(STDERR, "ERRO: Falha ao interpretar XML de {$sitemapFile}\n");
    exit(1);
}

$urls = [];
foreach ($xml->url as $entry) {
    $loc = trim((string) ($entry->loc ?? ''));
    if ($loc === '' || !str_starts_with($loc, 'https://grid402.online/')) {
        continue;
    }
    if ($onlyNew) {
        $isNew = str_contains($loc, '/guias')
            || str_contains($loc, '/alternativa-')
            || str_contains($loc, '/api-dossie-kyb')
            || str_contains($loc, '/api-lote-cnpj')
            || str_contains($loc, '/api-n8n-cnpj');
        if (!$isNew) {
            continue;
        }
    }
    $urls[] = $loc;
}

$urls = array_values(array_unique($urls));
if (empty($urls)) {
    fwrite(STDERR, "ERRO: Nenhuma URL válida encontrada no sitemap.\n");
    exit(1);
}

$keyFileName = basename($keyFile);
$payload = [
    'host' => 'grid402.online',
    'key' => $key,
    'keyLocation' => 'https://grid402.online/' . $keyFileName,
    'urlList' => $urls,
];

$json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($json === false) {
    fwrite(STDERR, "ERRO: Falha ao serializar payload IndexNow.\n");
    exit(1);
}

if ($dryRun) {
    echo $json . "\n";
    exit(0);
}

$ch = curl_init('https://api.indexnow.org/indexnow');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $json,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
]);
$response = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr = curl_error($ch);
curl_close($ch);

if ($curlErr !== '') {
    fwrite(STDERR, "ERRO cURL IndexNow: {$curlErr}\n");
    exit(1);
}

echo "IndexNow HTTP {$httpCode} (" . count($urls) . " URLs enviadas)\n";
if (is_string($response) && trim($response) !== '') {
    echo trim($response) . "\n";
}

exit(($httpCode >= 200 && $httpCode < 300) ? 0 : 1);
