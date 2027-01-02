<?php
/**
 * Suite de Testes Automatizados: Descoberta de Agentes e Marketplaces
 * 
 * Valida:
 * 1. GET /llms.txt (HTTP 200, text/plain)
 * 2. GET /llms-full.txt (HTTP 200, text/plain)
 * 3. GET /.well-known/mcp.json (HTTP 200, valid JSON com tools)
 * 4. GET /.well-known/ai-plugin.json (HTTP 200, valid JSON com metadados)
 * 5. GET /agents (HTTP 200, HTML dark terminal com snippets de codigo)
 * 6. Integridade sintatica e ausencia absoluta do caractere comercial ampersand
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_server.php';

echo "========================================================\n";
echo "  Grid402: Testes de Descoberta para Agentes e Marketplaces\n";
echo "========================================================\n\n";

try {
    $server = grid402_start_server([
        'docroot' => __DIR__ . '/../public_html',
        'router' => __DIR__ . '/router.php',
        'probe' => '/llms.txt',
    ]);
} catch (Throwable $e) {
    echo "FALHA: Nao foi possivel iniciar o servidor embutido do PHP: " . $e->getMessage() . "\n";
    exit(1);
}

$baseUrl = $server['base_url'];

function test_http_request(string $url, array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    return [
        'code' => $code,
        'body' => (string)$body,
        'content_type' => $contentType
    ];
}

$passed = 0;
$failed = 0;

function assert_test(bool $condition, string $title, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] {$title}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$title} - {$details}\n";
        $failed++;
    }
}

try {
    // 1. Teste /llms.txt
    echo "1. Validando /llms.txt...\n";
    $resLlms = test_http_request("{$baseUrl}/llms.txt");
    assert_test($resLlms['code'] === 200, "Status HTTP 200 para /llms.txt", "Recebido: {$resLlms['code']}");
    assert_test(str_contains($resLlms['content_type'], 'text/plain'), "Content-Type text/plain para /llms.txt", "Recebido: {$resLlms['content_type']}");
    assert_test(str_contains($resLlms['body'], 'Grid402'), "Contem nome Grid402");
    assert_test(str_contains($resLlms['body'], '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90'), "Contem carteira do oraculo");
    assert_test(str_contains($resLlms['body'], '/agents'), "Contem link para /agents");

    // 2. Teste /llms-full.txt
    echo "\n2. Validando /llms-full.txt...\n";
    $resFull = test_http_request("{$baseUrl}/llms-full.txt");
    assert_test($resFull['code'] === 200, "Status HTTP 200 para /llms-full.txt", "Recebido: {$resFull['code']}");
    assert_test(str_contains($resFull['content_type'], 'text/plain'), "Content-Type text/plain para /llms-full.txt", "Recebido: {$resFull['content_type']}");
    assert_test(str_contains($resFull['body'], '_oracle_proof'), "Contem documentacao da prova criptografica de oraculo");
    assert_test(str_contains($resFull['body'], 'consultar_cnpj'), "Contem exemplo de integracao em Python");
    assert_test(str_contains($resFull['body'], '/api/v1/workdays'), "Contem endpoint de dias uteis");

    // 3. Teste /.well-known/mcp.json e /.well-known/mcp/server-card.json
    echo "\n3. Validando /.well-known/mcp.json e /.well-known/mcp/server-card.json...\n";
    $package = json_decode(file_get_contents(__DIR__ . '/../mcp/package.json'), true, 512, JSON_THROW_ON_ERROR);
    $expectedVersion = $package['version'] ?? null;
    if (!is_string($expectedVersion) || trim($expectedVersion) === '') {
        throw new RuntimeException('Versao ausente ou invalida em mcp/package.json');
    }
    $resMcp = test_http_request("{$baseUrl}/.well-known/mcp.json");
    assert_test($resMcp['code'] === 200, "Status HTTP 200 para /.well-known/mcp.json", "Recebido: {$resMcp['code']}");
    $mcpData = json_decode($resMcp['body'], true);
    assert_test(is_array($mcpData), "Manifesto MCP e um JSON valido");
    assert_test(($mcpData['name'] ?? '') === 'grid402-mcp', "Nome do servidor MCP e grid402-mcp");
    assert_test(($mcpData['version'] ?? '') === $expectedVersion, "Versao do manifesto MCP sincronizada em {$expectedVersion}", "Recebido: " . ($mcpData['version'] ?? 'null'));
    assert_test(is_string($mcpData['instructions'] ?? null) && str_contains($mcpData['instructions'], 'GRID402_SESSION_PASS'), "Campo instructions presente no manifesto MCP");
    assert_test(isset($mcpData['tools']) and is_array($mcpData['tools']), "Manifesto declara array de tools");
    assert_test(count($mcpData['tools'] ?? []) === 45, "Manifesto MCP declara exatamente 45 tools sincronizadas", "Contagem: " . count($mcpData['tools'] ?? []));
    assert_test(($mcpData['mcp'] ?? false) === true, "Manifesto MCP declara flag raiz mcp: true");
    assert_test(($mcpData['url'] ?? '') === 'https://grid402.online/mcp', "Manifesto MCP declara url raiz https://grid402.online/mcp");
    assert_test(($mcpData['endpoint'] ?? '') === 'https://grid402.online/mcp', "Manifesto MCP declara endpoint raiz https://grid402.online/mcp");
    assert_test(($mcpData['server']['url'] ?? '') === 'https://grid402.online/mcp', "Manifesto MCP declara server.url https://grid402.online/mcp");

    $toolNames = array_column($mcpData['tools'] ?? [], 'name');
    assert_test(in_array('grid402_summary', $toolNames, true), "Tool grid402_summary presente");
    assert_test(in_array('grid402_lei', $toolNames, true), "Tool grid402_lei presente");
    assert_test(in_array('grid402_abn', $toolNames, true), "Tool grid402_abn presente");
    assert_test(in_array('grid402_get_dossier_360', $toolNames, true), "Tool grid402_get_dossier_360 presente");
    assert_test(in_array('grid402_extract', $toolNames, true), "Tool grid402_extract presente");
    assert_test(in_array('grid402_email_verify', $toolNames, true), "Tool grid402_email_verify presente");
    assert_test(in_array('grid402_token_safety', $toolNames, true), "Tool grid402_token_safety presente");
    assert_test(in_array('grid402_prediction_markets', $toolNames, true), "Tool grid402_prediction_markets presente");
    assert_test(in_array('grid402_batch', $toolNames, true), "Tool grid402_batch presente");
    assert_test(in_array('grid402_sec_company', $toolNames, true), "Tool grid402_sec_company presente");
    assert_test(in_array('grid402_vuln_audit', $toolNames, true), "Tool grid402_vuln_audit presente");
    assert_test(in_array('grid402_chain_telemetry', $toolNames, true), "Tool grid402_chain_telemetry presente");
    assert_test(in_array('grid402_indicators', $toolNames, true), "Tool grid402_indicators presente");
    assert_test(in_array('grid402_bcb_sgs', $toolNames, true), "Tool grid402_bcb_sgs presente");
    assert_test(in_array('grid402_inflation_br', $toolNames, true), "Tool grid402_inflation_br presente");
    assert_test(in_array('grid402_macro_br', $toolNames, true), "Tool grid402_macro_br presente");
    assert_test(in_array('grid402_workdays', $toolNames, true), "Tool grid402_workdays presente");
    assert_test(in_array('grid402_verify', $toolNames, true), "Tool grid402_verify presente");
    assert_test(in_array('grid402_pass_balance', $toolNames, true), "Tool grid402_pass_balance presente");

    $resCard = test_http_request("{$baseUrl}/.well-known/mcp/server-card.json");
    assert_test($resCard['code'] === 200, "Status HTTP 200 para /.well-known/mcp/server-card.json", "Recebido: {$resCard['code']}");
    $cardData = json_decode($resCard['body'], true);
    assert_test(is_array($cardData) && ($cardData['version'] ?? '') === $expectedVersion, "Server Card MCP valido e sincronizado em {$expectedVersion}");
    assert_test(count($cardData['tools'] ?? []) === 45, "Server Card MCP declara exatamente 45 tools", "Contagem: " . count($cardData['tools'] ?? []));
    assert_test(is_string($cardData['instructions'] ?? null) && strlen($cardData['instructions']) > 40, "Server Card MCP expoe instructions");

    // 4. Teste /.well-known/ai-plugin.json
    echo "\n4. Validando /.well-known/ai-plugin.json...\n";
    $resPlugin = test_http_request("{$baseUrl}/.well-known/ai-plugin.json");
    assert_test($resPlugin['code'] === 200, "Status HTTP 200 para /.well-known/ai-plugin.json", "Recebido: {$resPlugin['code']}");
    $pluginData = json_decode($resPlugin['body'], true);
    assert_test(is_array($pluginData), "Manifesto AI Plugin e um JSON valido");
    assert_test(($pluginData['schema_version'] ?? '') === 'v1', "Schema version v1 presente");
    assert_test(($pluginData['name_for_model'] ?? '') === 'grid402_brazil_data', "name_for_model correto");

    // 5. Teste /agents (Portal Web para Desenvolvedores de Agentes)
    echo "\n5. Validando pagina /agents...\n";
    $resAgents = test_http_request("{$baseUrl}/agents");
    assert_test($resAgents['code'] === 200, "Status HTTP 200 para /agents", "Recebido: {$resAgents['code']}");
    assert_test(str_contains($resAgents['body'], '<!DOCTYPE html>'), "Pagina /agents retorna documento HTML5");
    assert_test(str_contains($resAgents['body'], 'Global Data and M2M Utility Infrastructure for AI Agents'), "Titulo e header SSR em ingles presentes");
    assert_test(str_contains($resAgents['body'], 'grid402-mcp'), "Snippet do Claude Desktop MCP presente");
    assert_test(str_contains($resAgents['body'], 'query_oracle'), "Snippet Python para agentes presente");
    assert_test(str_contains($resAgents['body'], 'copySnippet'), "Script interativo de copia presente");
    assert_test(str_contains($resAgents['body'], 'Catalog of All 43 Global Endpoints and Fees'), "Tabela de endpoints e precos presente");

    // 6. Teste de Ausencia do Caractere Comercial Ampersand nos Arquivos
    echo "\n6. Validando conformidade estrita da regra de caracteres...\n";
    $filesToCheck = [
        __DIR__ . '/../public_html/llms.txt',
        __DIR__ . '/../public_html/llms-full.txt',
        __DIR__ . '/../public_html/pricing.json',
        __DIR__ . '/../public_html/.well-known/ai-agent.json',
        __DIR__ . '/../public_html/.well-known/agent-card.json',
        __DIR__ . '/../public_html/.well-known/mcp.json',
        __DIR__ . '/../public_html/.well-known/ai-plugin.json',
        __DIR__ . '/../public_html/.well-known/x402.json',
        __DIR__ . '/../docs/AGENT_MARKETPLACE_SUBMISSIONS.md'
    ];
    $hasAmp = false;
    foreach ($filesToCheck as $filePath) {
        if (!file_exists($filePath)) {
            continue;
        }
        $content = file_get_contents($filePath);
        if (str_contains($content, chr(38))) { // chr(38) e o caractere ampersand
            echo "  [FAIL] Encontrado caractere proibido em: {$filePath}\n";
            $hasAmp = true;
        }
    }
    assert_test(!$hasAmp, "Nenhum arquivo de descoberta contem o caractere ampersand");

    // 7. Teste de Content-Signal em /robots.txt e Schema.org PostalAddress
    echo "\n7. Validando Content-Signal em /robots.txt e Schema.org PostalAddress...\n";
    $chRobots = curl_init("{$baseUrl}/robots.txt");
    curl_setopt_array($chRobots, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 4]);
    $rawRobots = (string) curl_exec($chRobots);
    $robotsCode = (int) curl_getinfo($chRobots, CURLINFO_HTTP_CODE);
    $robotsHdrSize = (int) curl_getinfo($chRobots, CURLINFO_HEADER_SIZE);
    curl_close($chRobots);
    $robotsHdrs = substr($rawRobots, 0, $robotsHdrSize);
    $robotsBody = substr($rawRobots, $robotsHdrSize);
    assert_test($robotsCode === 200, "Status HTTP 200 para /robots.txt");
    assert_test(str_contains($robotsBody, 'Content-Signal: search=yes, ai-input=yes, ai-train=no'), "Diretiva Content-Signal declarada em /robots.txt");
    assert_test(stripos($robotsHdrs, 'Content-Signal: search=yes, ai-input=yes, ai-train=no') !== false, "Cabecalho HTTP Content-Signal emitido em /robots.txt");

    foreach (['/', '/about'] as $schemaRoute) {
        $resHtml = test_http_request("{$baseUrl}{$schemaRoute}", ['Accept: text/html']);
        assert_test($resHtml['code'] === 200, "Status HTTP 200 HTML para {$schemaRoute}");
        $matched = preg_match('#<script type="application/ld\+json">\s*(\{.*?\})\s*</script>#s', $resHtml['body'], $ldMatch);
        $ldJson = ($matched === 1) ? json_decode($ldMatch[1], true) : null;
        $orgNode = $ldJson['@graph'][0] ?? null;
        assert_test(is_array($orgNode), "JSON-LD estruturado e valido em {$schemaRoute}");
        assert_test(
            is_array($orgNode['address'] ?? null) &&
            ($orgNode['address']['@type'] ?? '') === 'PostalAddress' &&
            ($orgNode['address']['addressLocality'] ?? '') === 'São Paulo' &&
            ($orgNode['address']['addressRegion'] ?? '') === 'SP' &&
            ($orgNode['address']['addressCountry'] ?? '') === 'BR',
            "Business node em {$schemaRoute} contem PostalAddress completo (Sao Paulo, SP, BR)"
        );
    }

    // 8. Teste /.well-known/x402.json e /.well-known/x402 (estaticos + handler dinamico well_known_x402.php) com config.php e openapi.json
    echo "\n8. Validando paridade de /.well-known/x402.json e /.well-known/x402 com config.php e openapi.json...\n";
    if (!defined('GRID402_EXEC')) {
        define('GRID402_EXEC', true);
    }
    require_once __DIR__ . '/../public_html/config.php';
    $expectedSvcs = array_filter(grid402_get_utility_services(), static fn(array $s, string $k): bool => $k !== 'verify', ARRAY_FILTER_USE_BOTH);
    $expectedCount = count($expectedSvcs);
    $expectedPostSlugs = ['batch', 'x402-guard', 'email-verify', 'decripto', 'cnj-extract'];
    $expectedEvmNets = ['eip155:8453', 'eip155:137', 'eip155:42161'];
    $expectedSolNet = 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp';

    $openapiData = json_decode((string) file_get_contents(__DIR__ . '/../public_html/openapi.json'), true);
    assert_test(is_array($openapiData) && is_array($openapiData['paths'] ?? null), "openapi.json e um JSON valido com paths");
    $openapiMethodsByPath = [];
    foreach ($openapiData['paths'] ?? [] as $oaPath => $oaSpec) {
        if (!is_array($oaSpec)) {
            continue;
        }
        $ms = [];
        foreach (array_keys($oaSpec) as $oaKey) {
            $lk = strtolower((string) $oaKey);
            if (in_array($lk, ['get', 'post', 'put', 'delete', 'patch'], true)) {
                $ms[] = strtoupper($lk);
            }
        }
        $openapiMethodsByPath[(string) $oaPath] = $ms;
    }

    $validateX402Manifest = static function (array $xData, string $label, array $expectedNets) use (
        $expectedSvcs,
        $expectedCount,
        $expectedPostSlugs,
        $openapiMethodsByPath
    ): void {
        assert_test(($xData['x402Version'] ?? 0) === 2, "Manifesto {$label} e x402Version 2 valido");

        $actualNets = array_values(array_map('strval', $xData['networks'] ?? []));
        sort($actualNets);
        $expNetsSorted = $expectedNets;
        sort($expNetsSorted);
        assert_test(
            $actualNets === $expNetsSorted,
            "Manifesto {$label} preserva exatamente as redes esperadas (" . implode(', ', $expNetsSorted) . ")",
            'Recebido: ' . implode(', ', $actualNets)
        );

        $resources = is_array($xData['resources'] ?? null) ? $xData['resources'] : [];
        $resBySlug = [];
        $dupErrors = [];
        foreach ($resources as $item) {
            $path = (string) parse_url((string) ($item['resource'] ?? ''), PHP_URL_PATH);
            $slug = basename($path);
            if (isset($resBySlug[$slug])) {
                $dupErrors[] = $slug;
            }
            $resBySlug[$slug] = $item;
        }
        assert_test(
            count($resources) === $expectedCount && count($resBySlug) === $expectedCount && empty($dupErrors),
            "Manifesto {$label} lista exatamente os {$expectedCount} recursos pagos sem duplicatas",
            'count=' . count($resources) . ' unique=' . count($resBySlug) . (empty($dupErrors) ? '' : ' dup=' . implode(',', $dupErrors))
        );

        $priceErrors = [];
        $methodErrors = [];
        $netErrors = [];
        foreach ($expectedSvcs as $slug => $svc) {
            if (!isset($resBySlug[$slug])) {
                $priceErrors[] = "{$slug}: missing";
                $methodErrors[] = "{$slug}: missing";
                $netErrors[] = "{$slug}: missing";
                continue;
            }
            $item = $resBySlug[$slug];
            $canonicalPath = "/api/v1/{$slug}";
            $expectedRaw = (string) round(((float) $svc['price_usdc']) * 1000000);
            $accepts = is_array($item['accepts'] ?? null) ? $item['accepts'] : [];
            $acceptNets = [];
            foreach ($accepts as $acc) {
                $accNet = (string) ($acc['network'] ?? '');
                $acceptNets[] = $accNet;
                if ((string) ($acc['amount'] ?? '') !== $expectedRaw) {
                    $priceErrors[] = "{$slug}[{$accNet}]: got=" . ($acc['amount'] ?? 'missing') . " exp={$expectedRaw}";
                }
            }
            $acceptNetsSorted = $acceptNets;
            sort($acceptNetsSorted);
            if ($acceptNetsSorted !== $expNetsSorted) {
                $netErrors[] = "{$slug}: got=" . implode(',', $acceptNetsSorted) . " exp=" . implode(',', $expNetsSorted);
            }

            $gotMethod = strtoupper((string) ($item['method'] ?? ''));
            $expMethod = in_array($slug, $expectedPostSlugs, true) ? 'POST' : 'GET';
            $oaMethods = $openapiMethodsByPath[$canonicalPath] ?? [];
            if ($gotMethod !== $expMethod) {
                $methodErrors[] = "{$slug}: got={$gotMethod} exp={$expMethod}";
            } elseif (!in_array($gotMethod, $oaMethods, true)) {
                $methodErrors[] = "{$slug}: got={$gotMethod} not_in_openapi=" . implode(',', $oaMethods);
            }
        }
        assert_test(empty($priceErrors), "Manifesto {$label}: todos os precos raw USDC em todas as redes batem com config.php", implode('; ', $priceErrors));
        assert_test(empty($netErrors), "Manifesto {$label}: todas as rotas preservam o conjunto exato de redes em accepts[]", implode('; ', $netErrors));
        assert_test(empty($methodErrors), "Manifesto {$label}: metodos HTTP batem 100% com OpenAPI (POST: " . implode(', ', $expectedPostSlugs) . ")", implode('; ', $methodErrors));
    };

    foreach (['/.well-known/x402.json', '/.well-known/x402'] as $x402Path) {
        $resX = test_http_request("{$baseUrl}{$x402Path}");
        assert_test($resX['code'] === 200, "Status HTTP 200 para {$x402Path}", "Recebido: {$resX['code']}");
        $xData = json_decode($resX['body'], true);
        assert_test(is_array($xData), "Manifesto {$x402Path} e um JSON valido");
        if (is_array($xData)) {
            $validateX402Manifest($xData, $x402Path, $expectedEvmNets);
        }
    }

    // Valida tambem o gerador dinamico de producao (well_known_x402.php), que atende ambos os paths no .htaccess
    $htaccessX402 = (string) file_get_contents(__DIR__ . '/../public_html/.htaccess');
    assert_test(
        preg_match('#RewriteRule\s+\^\\\.well-known/x402\(\?:\\\.json\)\?/\?\$\s+well_known_x402\.php\s+\[L\]#', $htaccessX402) === 1,
        ".htaccess roteia /.well-known/x402 e /.well-known/x402.json para well_known_x402.php"
    );

    $wkScriptPath = str_replace('\\', '/', (string) realpath(__DIR__ . '/../public_html/well_known_x402.php'));
    foreach ([false => $expectedEvmNets, true => array_merge($expectedEvmNets, [$expectedSolNet])] as $solFlag => $expNets) {
        $flagStr = $solFlag ? 'true' : 'false';
        $tmpRunner = tempnam(sys_get_temp_dir(), 'g402_wk_');
        $runnerCode = "<?php\n"
            . "putenv('GRID402_SOLANA_X402_ENABLED={$flagStr}');\n"
            . "define('GRID402_EXEC', true);\n"
            . "define('GRID402_X402_MANIFEST_NO_EMIT', true);\n"
            . "require " . var_export($wkScriptPath, true) . ";\n"
            . "echo json_encode(grid402_build_well_known_x402_manifest(), JSON_UNESCAPED_SLASHES);\n";
        file_put_contents($tmpRunner, $runnerCode);
        try {
            $wkRaw = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpRunner));
        } finally {
            @unlink($tmpRunner);
        }
        assert_test($wkRaw !== '' && !str_contains($wkRaw, chr(38)), "well_known_x402.php (solana={$flagStr}) gera JSON nao-vazio sem ampersand");
        $wkData = json_decode($wkRaw, true);
        assert_test(is_array($wkData), "well_known_x402.php (solana={$flagStr}) gera JSON valido");
        if (is_array($wkData)) {
            $validateX402Manifest($wkData, "well_known_x402.php (solana={$flagStr})", $expNets);
        }
    }

    // 9. Teste /.well-known/ai-agent.json, /.well-known/agent-card.json, /pricing.json e whitelist .htaccess
    echo "\n9. Validando ai-agent.json, agent-card.json, pricing.json e .htaccess...\n";
    $resAiAgent = test_http_request("{$baseUrl}/.well-known/ai-agent.json");
    assert_test($resAiAgent['code'] === 200, "Status HTTP 200 para /.well-known/ai-agent.json", "Recebido: {$resAiAgent['code']}");
    $aiAgentData = json_decode($resAiAgent['body'], true);
    assert_test(is_array($aiAgentData), "Manifesto ai-agent.json e um JSON valido");
    assert_test(
        ($aiAgentData['name'] ?? '') === 'Grid402'
        && ($aiAgentData['url'] ?? '') === 'https://grid402.online'
        && is_string($aiAgentData['description'] ?? null)
        && strlen($aiAgentData['description']) > 30,
        "ai-agent.json contem name, url e description"
    );
    $aiCaps = $aiAgentData['capabilities'] ?? [];
    $allCapsHaveSchemas = is_array($aiCaps) && count($aiCaps) >= 25;
    if ($allCapsHaveSchemas) {
        foreach ($aiCaps as $cap) {
            if (empty($cap['id']) || empty($cap['name']) || empty($cap['description']) || !is_array($cap['inputSchema'] ?? null) || !is_array($cap['outputSchema'] ?? null)) {
                $allCapsHaveSchemas = false;
                break;
            }
        }
    }
    assert_test($allCapsHaveSchemas, "ai-agent.json lista >= 25 capabilities com id, name, description, inputSchema e outputSchema");
    assert_test(
        ($aiAgentData['pricing']['currency'] ?? '') === 'USD'
        && ($aiAgentData['pricing']['payableByAgent'] ?? false) === true
        && is_array($aiAgentData['pricing']['products'] ?? null)
        && count($aiAgentData['pricing']['products']) > 0,
        "ai-agent.json expoe bloco pricing com currency USD, payableByAgent true e products"
    );
    assert_test(
        ($aiAgentData['contact']['email'] ?? '') === 'contato@grid402.online'
        && ($aiAgentData['auth']['type'] ?? '') === 'x402'
        && is_array($aiAgentData['rateLimit'] ?? null)
        && ($aiAgentData['mcp']['url'] ?? '') === 'https://grid402.online/mcp'
        && ($aiAgentData['openapi'] ?? '') === 'https://grid402.online/openapi.json',
        "ai-agent.json expoe contact, auth x402, rateLimit, mcp.url e openapi"
    );

    $resAgentCard = test_http_request("{$baseUrl}/.well-known/agent-card.json");
    assert_test($resAgentCard['code'] === 200, "Status HTTP 200 para /.well-known/agent-card.json", "Recebido: {$resAgentCard['code']}");
    $agentCardData = json_decode($resAgentCard['body'], true);
    assert_test(is_array($agentCardData) && ($agentCardData['name'] ?? '') === 'Grid402' && ($agentCardData['url'] ?? '') === 'https://grid402.online', "agent-card.json valido com name e url");
    $cardSkills = $agentCardData['skills'] ?? [];
    $allSkillsValid = is_array($cardSkills) && count($cardSkills) >= 5;
    if ($allSkillsValid) {
        foreach ($cardSkills as $skill) {
            if (empty($skill['id']) || empty($skill['name']) || empty($skill['description']) || !is_array($skill['inputSchema'] ?? null) || !is_array($skill['outputSchema'] ?? null)) {
                $allSkillsValid = false;
                break;
            }
        }
    }
    assert_test($allSkillsValid, "agent-card.json expoe skills com id, name, description, inputSchema e outputSchema");
    assert_test(is_array($agentCardData['authentication']['schemes'] ?? null) && in_array('x402', $agentCardData['authentication']['schemes'], true), "agent-card.json declara authentication.schemes com x402");

    $resPricing = test_http_request("{$baseUrl}/pricing.json");
    assert_test($resPricing['code'] === 200, "Status HTTP 200 para /pricing.json", "Recebido: {$resPricing['code']}");
    $pricingData = json_decode($resPricing['body'], true);
    assert_test(
        is_array($pricingData)
        && ($pricingData['currency'] ?? '') === 'USD'
        && ($pricingData['payableByAgent'] ?? false) === true
        && is_array($pricingData['products'] ?? null),
        "pricing.json valido com currency USD e payableByAgent true"
    );
    $pricingById = [];
    foreach ($pricingData['products'] ?? [] as $prod) {
        $pricingById[(string) ($prod['id'] ?? '')] = $prod['price'] ?? null;
    }
    $pricingMatchesConfig = true;
    $pricingErrors = [];
    foreach ($expectedSvcs as $slug => $svc) {
        $expectedUsd = (float) $svc['price_usdc'];
        if (!array_key_exists($slug, $pricingById) || abs(((float) $pricingById[$slug]) - $expectedUsd) > 0.000001) {
            $pricingMatchesConfig = false;
            $pricingErrors[] = "{$slug}: got=" . var_export($pricingById[$slug] ?? null, true) . " exp={$expectedUsd}";
        }
    }
    foreach (['pass-starter' => 2.0, 'pass-pro' => 5.0, 'pass-fleet' => 20.0] as $packId => $packPrice) {
        if (!array_key_exists($packId, $pricingById) || abs(((float) $pricingById[$packId]) - $packPrice) > 0.000001) {
            $pricingMatchesConfig = false;
            $pricingErrors[] = "{$packId}: got=" . var_export($pricingById[$packId] ?? null, true) . " exp={$packPrice}";
        }
    }
    assert_test($pricingMatchesConfig, "Todos os precos em pricing.json batem 100% com config.php e Session Pass packs", implode('; ', $pricingErrors));

    $htaccessContent = (string) file_get_contents(__DIR__ . '/../public_html/.htaccess');
    assert_test(
        preg_match('/<FilesMatch\s+"\^\([^"]*pricing[^"]*ai-agent[^"]*agent-card[^"]*\)\$"/i', $htaccessContent) === 1
        || (str_contains($htaccessContent, 'pricing') && str_contains($htaccessContent, 'ai-agent') && str_contains($htaccessContent, 'agent-card')),
        "public_html/.htaccess libera pricing.json, ai-agent.json e agent-card.json no FilesMatch"
    );

} finally {
    // Encerramento do servidor web de teste (mata a arvore de processos)
    grid402_stop_server($server);
}

echo "\n--------------------------------------------------------\n";
echo "Resultado Final: {$passed} passaram, {$failed} falharam.\n";
echo "--------------------------------------------------------\n";

if ($failed > 0) {
    exit(1);
}

echo "Todos os testes de descoberta de agentes foram concluidos com sucesso!\n";
exit(0);

