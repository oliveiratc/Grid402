<?php
/**
 * Testes Automatizados do Endpoint A2A JSON-RPC 2.0 (POST / e POST /a2a)
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_server.php';

echo "=== Testes do Endpoint A2A JSON-RPC 2.0 ===\n\n";

try {
    $server = grid402_start_server([
        'docroot' => __DIR__ . '/../public_html',
        'router' => __DIR__ . '/../public_html/router.php',
        'probe' => '/status',
    ]);
} catch (Throwable $e) {
    echo "FALHA: Nao foi possivel iniciar o servidor embutido do PHP: " . $e->getMessage() . "\n";
    exit(1);
}

$baseUrl = $server['base_url'];
$passed = 0;
$failed = 0;

function a2a_assert(string $name, bool $cond, string $details = ''): void {
    global $passed, $failed;
    if ($cond) {
        echo "[PASS] {$name}\n";
        $passed++;
    } else {
        echo "[FAIL] {$name}" . ($details !== '' ? " - {$details}" : '') . "\n";
        $failed++;
    }
}

function a2a_http(string $url, string $method = 'GET', ?string $body = null, array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        'code' => $code,
        'body' => (string) $raw,
        'json' => json_decode((string) $raw, true),
    ];
}

try {
    // 1. POST / com message/send (A2A v0.2+/v0.3)
    $rRootMsg = a2a_http(
        "{$baseUrl}/",
        'POST',
        (string) json_encode([
            'jsonrpc' => '2.0',
            'id' => 'req-1',
            'method' => 'message/send',
            'params' => [
                'message' => [
                    'role' => 'user',
                    'parts' => [['kind' => 'text', 'text' => 'What services does Grid402 offer?']],
                ],
            ],
        ]),
        ['Content-Type: application/json']
    );
    $jRoot = $rRootMsg['json'] ?? [];
    a2a_assert(
        'POST / com message/send retorna Task A2A completed com status.message e artifacts',
        $rRootMsg['code'] === 200
        && ($jRoot['jsonrpc'] ?? '') === '2.0'
        && ($jRoot['id'] ?? '') === 'req-1'
        && ($jRoot['result']['kind'] ?? '') === 'task'
        && ($jRoot['result']['status']['state'] ?? '') === 'completed'
        && !empty($jRoot['result']['status']['message']['parts'][0]['text'])
        && !empty($jRoot['result']['artifacts'][0]['parts'][0]['text']),
        substr($rRootMsg['body'], 0, 260)
    );

    // 2. POST / com tasks/send (A2A legado) perguntando sobre OFAC e CNPJ
    $rRootTask = a2a_http(
        "{$baseUrl}/",
        'POST',
        (string) json_encode([
            'jsonrpc' => '2.0',
            'id' => 'req-2',
            'method' => 'tasks/send',
            'params' => [
                'id' => 'task-custom-42',
                'message' => [
                    'role' => 'user',
                    'parts' => [['type' => 'text', 'text' => 'How do I run an OFAC sanctions and CNPJ check?']],
                ],
            ],
        ]),
        ['Content-Type: application/json']
    );
    $jTask = $rRootTask['json'] ?? [];
    $taskReply = (string) ($jTask['result']['status']['message']['parts'][0]['text'] ?? '');
    a2a_assert(
        'POST / com tasks/send preserva taskId e responde com endpoints /api/v1/ofac e /api/v1/cnpj',
        $rRootTask['code'] === 200
        && ($jTask['result']['id'] ?? '') === 'task-custom-42'
        && ($jTask['result']['status']['state'] ?? '') === 'completed'
        && str_contains($taskReply, '/api/v1/ofac')
        && str_contains($taskReply, '/api/v1/cnpj'),
        substr($rRootTask['body'], 0, 260)
    );

    // 3. POST /a2a com message/send, tasks/get e tasks/cancel
    $rA2aGet = a2a_http(
        "{$baseUrl}/a2a",
        'POST',
        (string) json_encode([
            'jsonrpc' => '2.0',
            'id' => 'req-3',
            'method' => 'tasks/get',
            'params' => ['id' => 'task-custom-42'],
        ]),
        ['Content-Type: application/json']
    );
    a2a_assert(
        'POST /a2a tasks/get retorna state=completed',
        $rA2aGet['code'] === 200 && ($rA2aGet['json']['result']['status']['state'] ?? '') === 'completed',
        $rA2aGet['body']
    );

    $rA2aCancel = a2a_http(
        "{$baseUrl}/a2a",
        'POST',
        (string) json_encode([
            'jsonrpc' => '2.0',
            'id' => 'req-4',
            'method' => 'tasks/cancel',
            'params' => ['id' => 'task-custom-42'],
        ]),
        ['Content-Type: application/json']
    );
    a2a_assert(
        'POST /a2a tasks/cancel retorna state=canceled',
        $rA2aCancel['code'] === 200 && ($rA2aCancel['json']['result']['status']['state'] ?? '') === 'canceled',
        $rA2aCancel['body']
    );

    // 4. GET /a2a retorna metadados JSON
    $rA2aInfo = a2a_http("{$baseUrl}/a2a", 'GET');
    a2a_assert(
        'GET /a2a retorna metadados A2A com agent_card',
        $rA2aInfo['code'] === 200
        && ($rA2aInfo['json']['protocol'] ?? '') === 'a2a'
        && ($rA2aInfo['json']['agent_card'] ?? '') === 'https://grid402.online/.well-known/agent-card.json',
        $rA2aInfo['body']
    );

    // 5. Erros JSON-RPC padrao (-32601 e -32700)
    $rUnknown = a2a_http(
        "{$baseUrl}/a2a",
        'POST',
        (string) json_encode(['jsonrpc' => '2.0', 'id' => 9, 'method' => 'unknown/method']),
        ['Content-Type: application/json']
    );
    a2a_assert(
        'POST /a2a com metodo desconhecido retorna erro JSON-RPC -32601',
        $rUnknown['code'] === 200 && (int) ($rUnknown['json']['error']['code'] ?? 0) === -32601,
        $rUnknown['body']
    );

    $rBadJson = a2a_http("{$baseUrl}/a2a", 'POST', '{bad json', ['Content-Type: application/json']);
    a2a_assert(
        'POST /a2a com JSON malformado retorna erro JSON-RPC -32700',
        $rBadJson['code'] === 200 && (int) ($rBadJson['json']['error']['code'] ?? 0) === -32700,
        $rBadJson['body']
    );

    // 6. GET / continua servindo HTML da landing page normalmente
    $rHome = a2a_http("{$baseUrl}/", 'GET', null, ['Accept: text/html']);
    a2a_assert(
        'GET / continua retornando HTML da landing page sem interferencia do A2A',
        $rHome['code'] === 200 && stripos($rHome['body'], '<!DOCTYPE html>') !== false,
        "code={$rHome['code']}"
    );
} finally {
    grid402_stop_server($server);
}

echo "\nResumo A2A: {$passed} passaram, {$failed} falharam.\n";
exit($failed > 0 ? 1 : 0);
