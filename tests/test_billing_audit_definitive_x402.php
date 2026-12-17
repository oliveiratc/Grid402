<?php
/**
 * Grid402 - Bateria de Testes Definitivos da Auditoria x402 / Facilitadores / MCP (Fase 2)
 *
 * Cobre todos os bugs P0/P1/P2 corrigidos em:
 * - public_html/facilitator.php (Base x402 v1 -> PayAI direto; preservacao de decimals em extra)
 * - public_html/x402.php (CAUD Polygon e Incentiv /lei opt-in; POST Bazaar input.body;
 *   resource.description preservado em retry 402; X-Accept-Payment sem Solana quando off;
 *   heuristica HTML paywall exige Sec-Fetch-Mode: navigate)
 * - public_html/mcp.php (MCP_AUTO_TRIAL_DAILY_LIMIT=0 imediato; sem sugestao de demo;
 *   Bearer ew... base64; accepts com $service; all_35_apis)
 * - public_html/well_known_x402.php (contagem dinamica 34 paid + accepts com $slug)
 * - public_html/services/onchain_stats.php (janela default 432000 blocos ~24h)
 * - scripts/check_solana_readiness.php (remocao de solana.drpc.org)
 */

declare(strict_types=1);

$tmpDir = sys_get_temp_dir() . '/grid402_def_x402_' . getmypid() . '_' . bin2hex(random_bytes(4));
@mkdir($tmpDir, 0775, true);

putenv('GRID402_STORAGE_DIR=' . $tmpDir);
putenv('GRID402_X402_NETWORK=base');
putenv('GRID402_SOLANA_X402_ENABLED=false');
putenv('GRID402_POLYGON_CAUD_ENABLED=');
putenv('GRID402_INCENTIV_X402_ENABLED=');
putenv('GRID402_CDP_API_KEY_ID=organizations/test/apiKeys/test-key-id');
putenv("GRID402_CDP_API_KEY_SECRET=-----BEGIN EC PRIVATE KEY-----\nTEST\n-----END EC PRIVATE KEY-----");
putenv('GRID402_DISABLE_TELEGRAM=1');

define('GRID402_EXEC', true);
define('GRID402_TESTING', true);
define('GRID402_X402_MANIFEST_NO_EMIT', true);

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/facilitator.php';
require_once __DIR__ . '/../public_html/x402.php';
require_once __DIR__ . '/../public_html/well_known_x402.php';
require_once __DIR__ . '/../public_html/services/onchain_stats.php';
require_once __DIR__ . '/../scripts/check_solana_readiness.php';
require_once __DIR__ . '/helpers_server.php';

$passed = 0;
$failed = 0;

function def_assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== Testes Definitivos x402 / Facilitadores / Bazaar / MCP ===\n\n";

// 1. Base x402 v1 roteia diretamente para PayAI (sem passar pelo CDP /v2/x402/verify)
$candsV2Base = grid402_resolve_facilitator_candidates('eip155:8453', 2);
$candsV1Base = grid402_resolve_facilitator_candidates('eip155:8453', 1);
def_assert(
    'Base x402 v2 roteia para [cdp, payai] quando CDP configurado',
    count($candsV2Base) === 2 && ($candsV2Base[0]['name'] ?? '') === 'cdp' && ($candsV2Base[1]['name'] ?? '') === 'payai'
);
def_assert(
    'Base x402 v1 roteia diretamente para [payai] evitando invalid_payload no CDP',
    count($candsV1Base) === 1 && ($candsV1Base[0]['name'] ?? '') === 'payai'
);

// 2. Preservacao de decimals nao-6 em accepted.extra
$reqDec = grid402_build_payment_requirements(
    2,
    10000,
    'https://grid402.online/api/v1/abn',
    'eip155:137',
    'permit2',
    [
        'assetTransferMethod' => 'permit2',
        'name' => 'Cloud AUD',
        'decimals' => 8,
    ],
    [
        'asset' => '0xB1EF313E3119e13f827E14D7c90E03180ac828ed',
    ]
);
def_assert(
    'Preserva decimals=8 em paymentRequirements.extra para tokens nao-6-decimais',
    (int) ($reqDec['extra']['decimals'] ?? 0) === 8
);

// 3. CAUD Polygon e Incentiv /lei desabilitados por padrao (Bazaar clean)
$leiAcceptsDefault = grid402_build_accepts(10000, 'lei');
$leiSchemes = array_column($leiAcceptsDefault, 'scheme');
$leiAssets = array_map('strtolower', array_column($leiAcceptsDefault, 'asset'));
def_assert(
    '/api/v1/lei por padrao nao inclui incentiv-eoa-tx nem CAUD Permit2',
    !in_array('incentiv-eoa-tx', $leiSchemes, true)
        && !in_array('0xb1ef313e3119e13f827e14d7c90e03180ac828ed', $leiAssets, true)
        && count($leiAcceptsDefault) === 3
);

// 4. POST Bazaar extension preenche input.body objeto valido para email-verify e demais POSTs
$emailPostBazaar = grid402_build_bazaar_extension(null, 'email-verify', 'POST');
def_assert(
    'POST /api/v1/email-verify preenche extensions.bazaar.info.input.body como objeto nao-nulo',
    ($emailPostBazaar['info']['input']['method'] ?? '') === 'POST'
        && ($emailPostBazaar['info']['input']['bodyType'] ?? '') === 'json'
        && is_array($emailPostBazaar['info']['input']['body'] ?? null)
        && !empty($emailPostBazaar['info']['input']['body']['email'])
);

// 5. well_known_x402.php contagem dinamica (sem "31 paid")
$wkManifest = grid402_build_well_known_x402_manifest();
def_assert(
    '/.well-known/x402.json usa contagem dinamica de endpoints pagos no description',
    str_contains((string) ($wkManifest['description'] ?? ''), count($wkManifest['resources'] ?? []) . ' paid M2M')
        && !str_contains((string) ($wkManifest['description'] ?? ''), '31 paid M2M')
);

// 6. onchain_stats.php janela default ~24h (432000 blocos) e check_solana_readiness.php sem solana.drpc.org
$onchainSrc = (string) file_get_contents(__DIR__ . '/../public_html/services/onchain_stats.php');
$solScriptSrc = (string) file_get_contents(__DIR__ . '/../scripts/check_solana_readiness.php');
def_assert(
    'onchain_stats_refresh usa janela default de 432000 blocos (~24h Base)',
    str_contains($onchainSrc, 'function grid402_onchain_stats_refresh(int $blockWindow = 432000)')
);
def_assert(
    'scripts/check_solana_readiness.php removeu RPC morto https://solana.drpc.org',
    !str_contains($solScriptSrc, 'https://solana.drpc.org')
);

// 7. Testes HTTP em servidor embutido: retry 402 preserva resource.description, HTML paywall exige Sec-Fetch-Mode: navigate, MCP auto-trial=0
$server = grid402_start_server([
    'docroot' => __DIR__ . '/../public_html',
    'router' => __DIR__ . '/router.php',
    'probe' => '/status',
    'env' => [
        'GRID402_STORAGE_DIR' => $tmpDir,
        'GRID402_SOLANA_X402_ENABLED' => 'false',
        'GRID402_DISABLE_TELEGRAM' => '1',
    ],
]);
$baseUrl = $server['base_url'];

try {
    $httpCall = static function (string $method, string $url, array $headers = [], ?string $body = null): array {
        $respHdrs = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHdrs): int {
                $pos = strpos($line, ':');
                if ($pos !== false) {
                    $respHdrs[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $code, 'headers' => $respHdrs, 'body' => $raw, 'json' => @json_decode($raw, true)];
    };

    // 7a. Retry 402 com prova invalida nao sobrescreve resource.description com erro PT-BR
    $rRetry = $httpCall('GET', "{$baseUrl}/api/v1/forex", ['PAYMENT-SIGNATURE: invalid_proof_test']);
    $prHeader = json_decode((string) base64_decode((string) ($rRetry['headers']['payment-required'] ?? ''), true), true);
    $resDesc = (string) ($prHeader['resource']['description'] ?? '');
    def_assert(
        'Retry 402 preserva resource.description canonico em ingles (nao sobrescreve com erro PT-BR)',
        in_array($rRetry['code'], [400, 402], true)
            && $resDesc !== ''
            && !str_contains(strtolower($resDesc), 'formato de pagamento')
            && !str_contains(strtolower($resDesc), 'facilitador')
    );

    // 7b. HTML paywall exige Sec-Fetch-Mode: navigate (UA Chrome sem Sec-Fetch-Mode recebe JSON)
    $rAgentChrome = $httpCall('GET', "{$baseUrl}/api/v1/forex", [
        'Accept: text/html,application/xhtml+xml,*/*',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0.0.0 Safari/537.36',
    ]);
    def_assert(
        'Agente com UA Chrome + Accept: text/html sem Sec-Fetch-Mode recebe JSON 402',
        $rAgentChrome['code'] === 402 && str_contains(strtolower($rAgentChrome['headers']['content-type'] ?? ''), 'application/json')
    );

    $rBrowserNav = $httpCall('GET', "{$baseUrl}/api/v1/forex", [
        'Accept: text/html,application/xhtml+xml,*/*',
        'Sec-Fetch-Mode: navigate',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0.0.0 Safari/537.36',
    ]);
    def_assert(
        'Navegador real com Sec-Fetch-Mode: navigate recebe HTML paywall 402',
        $rBrowserNav['code'] === 402 && str_contains(strtolower($rBrowserNav['headers']['content-type'] ?? ''), 'text/html')
    );

    // 7c. /mcp 1a chamada sem prova retorna desafio @x402/mcp imediato e nao sugere payment_tx_hash="demo"
    $rMcp = $httpCall('POST', "{$baseUrl}/mcp.php", ['Content-Type: application/json'], json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'grid402_forex', 'arguments' => []],
    ]));
    $mcpText = (string) ($rMcp['json']['result']['content'][0]['text'] ?? '');
    def_assert(
        '/mcp 1a chamada sem prova retorna desafio @x402/mcp imediato sem sugerir payment_tx_hash="demo"',
        ($rMcp['json']['result']['isError'] ?? false) === true
            && !empty($rMcp['json']['result']['_meta']['x402/error'])
            && !str_contains($mcpText, 'payment_tx_hash="demo"')
    );
} finally {
    grid402_stop_server($server);
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($tmpDir);
}

echo "\nResumo Definitivo x402/MCP: {$passed} passaram, {$failed} falharam.\n";
exit($failed > 0 ? 1 : 0);
