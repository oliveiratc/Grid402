<?php
/**
 * Grid402 // Endpoint A2A (Agent-to-Agent) JSON-RPC 2.0
 *
 * Atende chamadas A2A v0.2/v0.3 (message/send, tasks/send, tasks/get, tasks/cancel)
 * em POST / (quando JSON-RPC 2.0) e POST /a2a, sem quebrar a landing page GET /.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/logger.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Payment, PAYMENT-SIGNATURE, X-Request-Id');
if (function_exists('grid402_emit_request_id_header')) {
    grid402_emit_request_id_header();
}

$methodHttp = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($methodHttp === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($methodHttp === 'GET') {
    http_response_code(200);
    echo json_encode([
        'protocol' => 'a2a',
        'version' => '0.2',
        'name' => 'Grid402',
        'url' => 'https://grid402.online',
        'endpoint' => 'https://grid402.online/a2a',
        'agent_card' => 'https://grid402.online/.well-known/agent-card.json',
        'methods' => ['message/send', 'tasks/send', 'tasks/get', 'tasks/cancel'],
        'mcp_endpoint' => 'https://grid402.online/mcp',
        'summary_endpoint' => 'https://grid402.online/api/v1/summary',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($methodHttp !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => null,
        'error' => ['code' => -32600, 'message' => 'Method not allowed; use POST with JSON-RPC 2.0'],
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Emite erro JSON-RPC 2.0 padrao e encerra.
 */
function grid402_a2a_error($id, int $code, string $message): void {
    http_response_code(200);
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => $id,
        'error' => [
            'code' => $code,
            'message' => $message,
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Extrai o texto do usuario de params.message.parts (compativel com A2A v0.1/v0.2/v0.3).
 */
function grid402_a2a_extract_user_text(array $params): string {
    $parts = $params['message']['parts'] ?? [];
    if (!is_array($parts)) {
        return '';
    }
    $chunks = [];
    foreach ($parts as $part) {
        if (!is_array($part)) {
            continue;
        }
        if (isset($part['text']) && is_string($part['text']) && trim($part['text']) !== '') {
            $chunks[] = trim($part['text']);
        } elseif (isset($part['data']) && is_array($part['data'])) {
            $chunks[] = (string) json_encode($part['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
    }
    return trim(implode("\n", $chunks));
}

/**
 * Gera resposta deterministica e util do agente Grid402 para uma tarefa A2A.
 */
function grid402_a2a_build_reply(string $userText): string {
    $services = function_exists('grid402_get_utility_services') ? grid402_get_utility_services() : [];
    $paidCount = 0;
    foreach ($services as $svcKey => $svcMeta) {
        if ($svcKey === 'verify' || strtolower((string) ($svcMeta['price_usdc'] ?? '')) === 'gratuito') {
            continue;
        }
        $paidCount++;
    }
    $lower = strtolower($userText);

    $skillHints = [
        'ofac' => ['/api/v1/ofac?target=<wallet_or_name>', '0.0200 USDC', 'Global sanctions screening across 5 official lists (US OFAC SDN, UN, EU, UK OFSI, AU DFAT).'],
        'sanction' => ['/api/v1/ofac?target=<wallet_or_name>', '0.0200 USDC', 'Global sanctions screening across 5 official lists (US OFAC SDN, UN, EU, UK OFSI, AU DFAT).'],
        'lei' => ['/api/v1/lei?lei=<20_char_lei>', '0.0100 USDC', 'Global ISO 17442 LEI corporate identity lookup via GLEIF.'],
        'abn' => ['/api/v1/abn?abn=<11_digit_abn>', '0.0100 USDC', 'Australian Business Number (ABN) corporate lookup via official ASIC registry.'],
        'cnpj' => ['/api/v1/cnpj?cnpj=<14_digit_cnpj>', '0.0100 USDC', 'Official Brazilian corporate registry (Receita Federal) without partner PII.'],
        'dossier' => ['/api/v1/dossier?cnpj=<14_digit_cnpj>', '0.0500 USDC', 'Brazilian KYB 360 risk dossier combining Receita Federal CNPJ, Simples/MEI and CGU CEIS/CNEP sanctions.'],
        'kyb' => ['/api/v1/kyb-audit?cnpj=<cnpj>&lei=<lei>&address=<evm>', '0.0250 USDC', 'Composite KYB & Web3 AML compliance audit with ECDSA oracle proof.'],
        'token-safety' => ['/api/v1/token-safety?chain=base&address=<token>', '0.0150 USDC', 'Token honeypot, tax, and security audit across Base, Ethereum, Polygon, Arbitrum, and Solana.'],
        'token safety' => ['/api/v1/token-safety?chain=base&address=<token>', '0.0150 USDC', 'Token honeypot, tax, and security audit across Base, Ethereum, Polygon, Arbitrum, and Solana.'],
        'dns' => ['/api/v1/dns?domain=<domain>', '0.0050 USDC', 'Authoritative DNS lookup (A, AAAA, MX, TXT, NS, SOA).'],
        'ssl' => ['/api/v1/ssl?host=<hostname>', '0.0050 USDC', 'Port 443 TLS/SSL certificate chain, issuer, and expiration audit.'],
        'asn' => ['/api/v1/asn?ip=<ip>', '0.0050 USDC', 'IP geolocation and BGP/ASN routing intelligence.'],
        'forex' => ['/api/v1/forex', '0.0050 USDC', 'Real-time FX rates (USD-BRL, EUR-BRL, GBP-BRL).'],
        'bcb-sgs' => ['/api/v1/bcb-sgs?series=432&last=12', '0.0050 USDC', 'Banco Central do Brasil SGS time-series lookup (OData/REST).'],
        'inflation-br' => ['/api/v1/inflation-br', '0.0050 USDC', 'Curated Brazilian inflation bundle (IPCA, INPC, IGP-M, IGP-DI).'],
        'macro-br' => ['/api/v1/macro-br', '0.0050 USDC', 'Curated Brazilian macro and credit bundle (IBC-Br, TR, Reserves, Credit Rate, Delinquency).'],
        'crypto' => ['/api/v1/crypto', '0.0050 USDC', 'Live BTC, ETH, and SOL spot market prices.'],
        'workdays' => ['/api/v1/workdays?start_date=2026-12-01&end_date=2026-12-31', '0.0050 USDC', 'ANBIMA Brazilian banking workdays calculator.'],
        'extract' => ['/api/v1/extract?url=<https_url>', '0.0050 USDC', 'Clean HTML-to-Markdown web extraction with SSRF protection.'],
        'email' => ['/api/v1/email-verify (POST JSON {"email":"<address>"})', '0.0050 USDC', 'Zero-PII email syntax, MX, SPF, DMARC, and disposable domain verification.'],
        'x402-guard' => ['/api/v1/x402-guard (POST JSON)', '0.0050 USDC', 'Stateless non-custodial pre-payment inspection of HTTP 402 v2 challenges (static anti-SSRF, canonical Base USDC, prompt injection).'],
        'guard' => ['/api/v1/x402-guard (POST JSON)', '0.0050 USDC', 'Stateless non-custodial pre-payment inspection of HTTP 402 v2 challenges (static anti-SSRF, canonical Base USDC, prompt injection).'],
        'verify' => ['/api/v1/verify', 'FREE', 'Public cryptographic verifier for Grid402 ECDSA secp256k1 _oracle_proof payloads and settlement bindings.'],
    ];

    $matched = [];
    foreach ($skillHints as $needle => $info) {
        if ($lower !== '' && str_contains($lower, $needle)) {
            $matched[$info[0]] = $info;
        }
    }

    if (!empty($matched)) {
        $lines = [
            "Grid402 can handle this request directly via HTTP x402 v2 or MCP (https://grid402.online/mcp):",
        ];
        foreach (array_slice(array_values($matched), 0, 4) as $info) {
            $lines[] = "- https://grid402.online{$info[0]} ({$info[1]}): {$info[2]}";
        }
        $lines[] = "Try free sandbox mode with header `X-Payment: demo`, or settle per call in USDC via x402 (Base, Polygon, Arbitrum, Solana) or Session Pass. Every paid response includes an ECDSA secp256k1 `_oracle_proof` bound to its `settlement_tx`, verifiable at https://grid402.online/api/v1/verify.";
        return implode("\n", $lines);
    }

    $countLabel = $paidCount > 0 ? (string) $paidCount : '35';
    return "Grid402 is an operational M2M public-data, KYB/compliance, and network-utility oracle hub ({$countLabel} paid endpoints + free /api/v1/summary and /api/v1/verify).\n"
        . "- Free discovery & health: https://grid402.online/api/v1/summary and https://grid402.online/.well-known/agent-card.json\n"
        . "- Hosted MCP (38 tools): https://grid402.online/mcp\n"
        . "- Key skills: global sanctions (/api/v1/ofac: OFAC, UN, EU, UK, AU DFAT), GLEIF LEI (/api/v1/lei), ASIC ABN (/api/v1/abn), Brazilian KYB/CNPJ (/api/v1/dossier, /api/v1/cnpj), x402 pre-payment guard (POST /api/v1/x402-guard), token safety (/api/v1/token-safety), DNS/SSL/ASN, web-to-Markdown (/api/v1/extract), and email verification (POST /api/v1/email-verify).\n"
        . "- Payments: HTTP x402 v2 USDC (Base, Polygon, Arbitrum, Solana), Prepaid Session Pass, or free sandbox via `X-Payment: demo`. Every paid response carries an ECDSA secp256k1 `_oracle_proof` verifiable at https://grid402.online/api/v1/verify.";
}

$rawBody = isset($GLOBALS['GRID402_A2A_RAW_BODY']) && is_string($GLOBALS['GRID402_A2A_RAW_BODY'])
    ? $GLOBALS['GRID402_A2A_RAW_BODY']
    : (string) file_get_contents('php://input');

if (strlen($rawBody) > 256 * 1024) {
    grid402_a2a_error(null, -32600, 'Payload too large');
}
if (trim($rawBody) === '') {
    grid402_a2a_error(null, -32700, 'Parse error: empty body');
}

$req = json_decode($rawBody, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($req)) {
    grid402_a2a_error(null, -32700, 'Parse error: invalid JSON');
}

$reqId = $req['id'] ?? null;
if (($req['jsonrpc'] ?? '') !== '2.0' || !isset($req['method']) || !is_string($req['method'])) {
    grid402_a2a_error($reqId, -32600, 'Invalid Request: expected JSON-RPC 2.0 envelope');
}

$rpcMethod = trim($req['method']);
$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : [];
$nowIso = gmdate('Y-m-d\TH:i:s\Z');

if (in_array($rpcMethod, ['message/send', 'tasks/send'], true)) {
    $taskId = trim((string) ($params['id'] ?? $params['taskId'] ?? ''));
    if ($taskId === '') {
        $taskId = 'task_' . bin2hex(random_bytes(8));
    }
    $contextId = trim((string) ($params['contextId'] ?? $params['sessionId'] ?? $params['message']['contextId'] ?? ''));
    if ($contextId === '') {
        $contextId = 'ctx_' . bin2hex(random_bytes(8));
    }
    $userText = grid402_a2a_extract_user_text($params);
    $replyText = grid402_a2a_build_reply($userText);

    $agentMessage = [
        'kind' => 'message',
        'messageId' => 'msg_' . bin2hex(random_bytes(8)),
        'role' => 'agent',
        'parts' => [
            ['kind' => 'text', 'type' => 'text', 'text' => $replyText],
        ],
    ];

    $task = [
        'id' => $taskId,
        'contextId' => $contextId,
        'kind' => 'task',
        'status' => [
            'state' => 'completed',
            'timestamp' => $nowIso,
            'message' => $agentMessage,
        ],
        'artifacts' => [
            [
                'artifactId' => 'art_' . bin2hex(random_bytes(6)),
                'name' => 'grid402-response',
                'parts' => [
                    ['kind' => 'text', 'type' => 'text', 'text' => $replyText],
                ],
            ],
        ],
    ];

    http_response_code(200);
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => $reqId,
        'result' => $task,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($rpcMethod === 'tasks/get') {
    $taskId = trim((string) ($params['id'] ?? $params['taskId'] ?? ''));
    if ($taskId === '') {
        grid402_a2a_error($reqId, -32602, 'Invalid params: missing task id');
    }
    http_response_code(200);
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => $reqId,
        'result' => [
            'id' => $taskId,
            'kind' => 'task',
            'status' => [
                'state' => 'completed',
                'timestamp' => $nowIso,
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($rpcMethod === 'tasks/cancel') {
    $taskId = trim((string) ($params['id'] ?? $params['taskId'] ?? ''));
    if ($taskId === '') {
        grid402_a2a_error($reqId, -32602, 'Invalid params: missing task id');
    }
    http_response_code(200);
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => $reqId,
        'result' => [
            'id' => $taskId,
            'kind' => 'task',
            'status' => [
                'state' => 'canceled',
                'timestamp' => $nowIso,
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

grid402_a2a_error($reqId, -32601, "Method not found: {$rpcMethod}");
