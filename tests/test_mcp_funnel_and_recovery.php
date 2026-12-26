<?php
/**
 * Grid402 // Suite de Testes: Funil /mcp, Recuperação 402/429 e Cockpit /admin (P1.1)
 */

declare(strict_types=1);

define('GRID402_EXEC', true);

$root = dirname(__DIR__);
$publicDir = $root . '/public_html';
$tmpDir = sys_get_temp_dir() . '/grid402_p11_' . bin2hex(random_bytes(6));
mkdir($tmpDir, 0775, true);

putenv('GRID402_PRIVATE_DIR=' . $tmpDir);
putenv('GRID402_STORAGE_DIR=' . $tmpDir);
putenv('GRID402_DISABLE_TELEGRAM=1');
putenv('GRID402_FILE_MCP_METRICS=' . $tmpDir . '/mcp_metrics.json');
putenv('GRID402_FILE_REQUEST_LOGS=' . $tmpDir . '/requests.jsonl');
putenv('GRID402_FILE_SANDBOX_RATES=' . $tmpDir . '/sandbox_rates.json');
putenv('GRID402_FILE_PAYMENT_FAILURES=' . $tmpDir . '/payment_failures.json');
putenv('GRID402_ADMIN_BYPASS_IP_CHECK=1');

require_once $publicDir . '/config.php';
require_once $publicDir . '/services/mcp_metrics.php';
require_once $publicDir . '/services/payment_recovery.php';
require_once $publicDir . '/services/backup_manager.php';

$passed = 0;
$failed = 0;

function p11_assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function p11_http(string $method, string $url, array $headers = [], ?string $body = null, ?string $cookieJar = null): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $body,
    ];
    if ($cookieJar !== null && $cookieJar !== '') {
        $opts[CURLOPT_COOKIEJAR] = $cookieJar;
        $opts[CURLOPT_COOKIEFILE] = $cookieJar;
    }
    curl_setopt_array($ch, $opts);
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $rawHeaders = substr($raw, 0, $hSize);
    $respBody = substr($raw, $hSize);
    $parsedHeaders = [];
    foreach (preg_split('/\r?\n/', $rawHeaders) ?: [] as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $parsedHeaders[strtolower(trim($k))] = trim($v);
        }
    }
    return ['code' => $code, 'headers' => $parsedHeaders, 'raw_headers' => $rawHeaders, 'body' => $respBody];
}

function p11_rrmdir(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $p = $dir . '/' . $item;
        is_dir($p) ? p11_rrmdir($p) : @unlink($p);
    }
    @rmdir($dir);
}

try {
    echo "=== Grid402 P1.1: Funil /mcp, Recuperação 402/429 e Admin ===\n\n";

    // [1] Config + Backup Allowlist
    echo "[1] Configuração e Backup Allowlist:\n";
    p11_assert('GRID402_FILE_MCP_METRICS definido', defined('GRID402_FILE_MCP_METRICS') && str_ends_with(GRID402_FILE_MCP_METRICS, 'mcp_metrics.json'));
    p11_assert('mcp_metrics.json está em grid402_backup_allowlist()', in_array('mcp_metrics.json', grid402_backup_allowlist(), true));
    p11_assert('mcp_metrics.json NÃO está em grid402_backup_pii_files()', !in_array('mcp_metrics.json', grid402_backup_pii_files(), true));

    // [2] Unitários mcp_metrics.php
    echo "\n[2] Telemetria Zero-DB / Zero-PII (mcp_metrics.php):\n";
    $unitFile = $tmpDir . '/unit_mcp_metrics.json';
    $emptySum = grid402_get_mcp_funnel_summary($unitFile);
    p11_assert('Arquivo ausente retorna zeros honestos e available=false', $emptySum['available'] === false && $emptySum['today']['initialize'] === 0 && $emptySum['last_7d']['paid_calls_ok'] === 0);

    $nowTs = strtotime('2026-12-26 12:00:00 America/Sao_Paulo');
    grid402_record_mcp_event('initialize', null, ['timestamp' => $nowTs, 'ip' => '203.0.113.99', 'email' => 'leak@example.com', 'token' => 'pass_g402_secret'], $unitFile);
    grid402_record_mcp_event('tools_list', null, ['timestamp' => $nowTs], $unitFile);
    grid402_record_mcp_event('free_call', 'grid402_summary', ['timestamp' => $nowTs], $unitFile);
    grid402_record_mcp_event('challenge_402', 'grid402_cnpj', ['timestamp' => $nowTs], $unitFile);
    grid402_record_mcp_event('challenge_402', 'tool_inventada_999', ['timestamp' => $nowTs], $unitFile);
    grid402_record_mcp_event('payment_failure', 'grid402_cnpj', ['timestamp' => $nowTs, 'failure_category' => 'payment_rejected', 'reason' => 'Facilitator returned insufficient_funds on Base', 'http_code' => 402], $unitFile);
    grid402_record_mcp_event('payment_failure', 'grid402_cnpj', ['timestamp' => $nowTs, 'failure_category' => 'categoria_maluca', 'reason' => 'weird', 'http_code' => 418], $unitFile);
    grid402_record_mcp_event('paid_ok', 'grid402_cnpj', ['timestamp' => $nowTs], $unitFile);
    // Dia há 5 dias (dentro de last_7d)
    grid402_record_mcp_event('initialize', null, ['timestamp' => $nowTs - (5 * 86400)], $unitFile);
    // Dia há 9 dias (fora de last_7d, dentro de total)
    grid402_record_mcp_event('initialize', null, ['timestamp' => $nowTs - (9 * 86400)], $unitFile);
    // Dia há 75 dias (deve ser podado pela retenção de 60 dias)
    grid402_record_mcp_event('initialize', null, ['timestamp' => $nowTs - (75 * 86400)], $unitFile);
    // Re-executa evento atual para acionar poda em relação a $nowTs
    grid402_record_mcp_event('tools_list', null, ['timestamp' => $nowTs], $unitFile);

    $rawUnit = (string) file_get_contents($unitFile);
    p11_assert('Zero-PII garantido em mcp_metrics.json (sem IP/email/token)',
        !str_contains($rawUnit, '203.0.113.99') && !str_contains($rawUnit, 'leak@example.com') && !str_contains($rawUnit, 'pass_g402_secret'));

    $sum = grid402_get_mcp_funnel_summary($unitFile, $nowTs);
    p11_assert('Janela today / last_7d / total calculada corretamente',
        $sum['available'] === true
        && $sum['today']['initialize'] === 1
        && $sum['last_7d']['initialize'] === 2
        && $sum['total']['initialize'] === 4
        && $sum['today']['tools_list'] === 2
        && $sum['today']['free_calls'] === 1
        && $sum['today']['challenges_402'] === 2
        && $sum['today']['payment_failures'] === 2
        && $sum['today']['paid_calls_ok'] === 1,
        json_encode(['today' => $sum['today'], '7d' => $sum['last_7d'], 'total' => $sum['total']])
    );
    p11_assert('Normalização de insufficient_funds e cardinalidade fechada (other)',
        ($sum['failure_categories']['total']['insufficient_funds'] ?? 0) === 1
        && ($sum['failure_categories']['total']['other'] ?? 0) === 1);
    p11_assert('Taxa de conversão 402->pago correta (1 / (1+2+2) = 20.0%)',
        abs(((float) $sum['today']['conversion_rate_pct']) - 20.0) < 0.01);

    $toolNames = array_column($sum['top_tools'], 'tool');
    p11_assert('Tool desconhecida agrupada em _unknown', in_array('_unknown', $toolNames, true) && !in_array('tool_inventada_999', $toolNames, true));
    $decodedUnit = json_decode($rawUnit, true);
    $oldDay75 = grid402_mcp_metrics_day($nowTs - (75 * 86400));
    p11_assert('Poda de 60 dias remove bucket diário antigo', !isset($decodedUnit['daily'][$oldDay75]));

    // Teste de concorrência multi-processo com flock(LOCK_EX)
    $concFile = $tmpDir . '/conc_mcp_metrics.json';
    $workerPhp = sprintf(
        'define("GRID402_EXEC", true); require %s; for ($i=0;$i<15;$i++){ grid402_record_mcp_event("challenge_402", "grid402_cnpj", [], %s); }',
        var_export($publicDir . '/services/mcp_metrics.php', true),
        var_export($concFile, true)
    );
    $procs = [];
    for ($p = 0; $p < 6; $p++) {
        $procs[] = proc_open([PHP_BINARY, '-r', $workerPhp], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    }
    foreach ($procs as $pr) {
        if (is_resource($pr)) {
            proc_close($pr);
        }
    }
    $concSum = grid402_get_mcp_funnel_summary($concFile);
    p11_assert('Concorrência 6x15 grava exatamente 90 eventos sem corrupção', ($concSum['total']['challenges_402'] ?? 0) === 90, 'got=' . ($concSum['total']['challenges_402'] ?? -1));

    // [3] Unitários payment_recovery.php
    echo "\n[3] Helper de Recuperação Acionável (payment_recovery.php):\n";
    $recInsuff = grid402_build_payment_recovery_options('cnpj', 10000, 402, 'payment_rejected', 'CDP error: insufficient_funds');
    p11_assert('insufficient_funds detectado com switch_chain + Session Pass + RapidAPI',
        $recInsuff['reason_category'] === 'insufficient_funds'
        && $recInsuff['recommended_actions'][0]['type'] === 'switch_chain'
        && !empty($recInsuff['pricing_shortcuts']['micro_pix_brl'])
        && !empty($recInsuff['pricing_shortcuts']['starter_stripe_usd'])
        && !empty($recInsuff['pricing_shortcuts']['rapidapi_url']));

    $rec429 = grid402_build_payment_recovery_options('cnpj', 10000, 429, 'sandbox_rate_limited', 'Daily limit', 7200);
    p11_assert('sandbox_rate_limited (429) expõe retry_after_seconds e atalhos Micro/Starter',
        $rec429['reason_category'] === 'sandbox_rate_limited' && ($rec429['retry_after_seconds'] ?? 0) === 7200);

    $rec400 = grid402_build_payment_recovery_options('cnpj', 10000, 400, 'invalid_proof', 'Malformed signature');
    p11_assert('invalid_proof (400) expõe ação retry_proof',
        $rec400['reason_category'] === 'invalid_proof' && $rec400['recommended_actions'][0]['type'] === 'retry_proof');

    // [4] Testes HTTP Ponta a Ponta (/mcp, REST 429, /admin?api=stats e UI)
    echo "\n[4] Integração HTTP (/mcp, REST 429 e /admin):\n";
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $port = 18940;
    if (is_resource($sock)) {
        $name = (string) stream_socket_get_name($sock, false);
        $port = (int) substr(strrchr($name, ':') ?: ':18940', 1);
        fclose($sock);
    }

    $envSpec = null;
    $procDesc = [0 => ['pipe', 'r'], 1 => ['file', $tmpDir . '/srv.log', 'a'], 2 => ['file', $tmpDir . '/srv_err.log', 'a']];
    $cmd = sprintf('"%s" -S 127.0.0.1:%d -t "%s" "%s"', PHP_BINARY, $port, $publicDir, $publicDir . '/router.php');
    $server = proc_open($cmd, $procDesc, $srvPipes, $root);
    $base = "http://127.0.0.1:{$port}";

    $ready = false;
    for ($i = 0; $i < 30; $i++) {
        usleep(100000);
        $chk = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.3);
        if (is_resource($chk)) {
            fclose($chk);
            $ready = true;
            break;
        }
    }
    p11_assert('Servidor HTTP local iniciado', $ready);

    // 4a. /admin?api=stats ANTES de qualquer evento /mcp (mcp_metrics.json inexistente)
    $adminPass = 'TestAdminPass#2026';
    $cookieJar = $tmpDir . '/admin_cookies.txt';
    file_put_contents($tmpDir . '/admin_auth.json', json_encode([
        'username' => 'admin_p11',
        'password_hash' => password_hash($adminPass, PASSWORD_BCRYPT, ['cost' => 10]),
        'two_factor_telegram' => false,
        'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ]));
    $loginPage = p11_http('GET', "{$base}/admin", [], null, $cookieJar);
    $csrf = '';
    if (preg_match('/name="csrf-token"\s+content="([^"]+)"/i', $loginPage['body'], $m)) {
        $csrf = $m[1];
    }
    $doLogin = p11_http(
        'POST',
        "{$base}/admin",
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['action' => 'login', 'username' => 'admin_p11', 'password' => $adminPass, 'csrf_token' => $csrf]),
        $cookieJar
    );

    $statsEmpty = p11_http('GET', "{$base}/admin?api=stats", ['Accept: application/json'], null, $cookieJar);
    $jStatsEmpty = json_decode($statsEmpty['body'], true);
    p11_assert('/admin?api=stats sem mcp_metrics.json retorna HTTP 200 e available=false',
        $statsEmpty['code'] === 200
        && isset($jStatsEmpty['mcp_funnel'])
        && $jStatsEmpty['mcp_funnel']['available'] === false
        && $jStatsEmpty['mcp_funnel']['last_7d']['initialize'] === 0,
        "code={$statsEmpty['code']} login={$doLogin['code']} body=" . substr(preg_replace('/\s+/', ' ', $statsEmpty['body']), 0, 120)
    );

    // 4b. /mcp initialize, tools/list, free tool, unpaid 402, invalid proof, sandbox 429
    $rInit = p11_http('POST', "{$base}/mcp", ['Content-Type: application/json'], json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26']]));
    p11_assert('POST /mcp initialize retorna HTTP 200 com X-Request-Id', $rInit['code'] === 200 && !empty($rInit['headers']['x-request-id']));

    $rList = p11_http('POST', "{$base}/mcp", ['Content-Type: application/json'], json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => []]));
    $jList = json_decode($rList['body'], true);
    p11_assert('POST /mcp tools/list retorna 38 tools', $rList['code'] === 200 && count($jList['result']['tools'] ?? []) === 38);

    $rFree = p11_http('POST', "{$base}/mcp", ['Content-Type: application/json'], json_encode(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'grid402_summary', 'arguments' => []]]));
    p11_assert('POST /mcp tools/call gratuita (grid402_summary) retorna HTTP 200', $rFree['code'] === 200 && empty(json_decode($rFree['body'], true)['result']['isError']));

    $rUnpaid = p11_http('POST', "{$base}/mcp", ['Content-Type: application/json'], json_encode(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'grid402_cnpj', 'arguments' => ['cnpj' => '00000000000191']]]));
    $jUnpaid = json_decode($rUnpaid['body'], true);
    p11_assert('POST /mcp sem pagamento retorna desafio imediato (auto-trial=0) com x402/error e PAYMENT-REQUIRED',
        $rUnpaid['code'] === 200
        && !empty($jUnpaid['result']['isError'])
        && isset($jUnpaid['result']['_meta']['x402/error'])
        && !empty($rUnpaid['headers']['payment-required']));

    $rBad = p11_http('POST', "{$base}/mcp", ['Content-Type: application/json', 'X-Payment: 0xinvalidproof123'], json_encode(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => ['name' => 'grid402_cnpj', 'arguments' => ['cnpj' => '00000000000191']]]));
    $jBad = json_decode($rBad['body'], true);
    p11_assert('POST /mcp com prova inválida inclui _meta["grid402/recovery"] e seção Recovery:',
        isset($jBad['result']['_meta']['grid402/recovery']['reason_category'])
        && str_contains((string) ($jBad['result']['content'][0]['text'] ?? ''), 'Recovery ('));

    // Consome cota sandbox (3 chamadas) via REST e verifica 4ª (429) no REST e no /mcp
    for ($i = 1; $i <= 3; $i++) {
        p11_http('GET', "{$base}/api/v1/holidays?year=2026", ['X-Payment: demo']);
    }
    $rRest429 = p11_http('GET', "{$base}/api/v1/holidays?year=2026", ['X-Payment: demo']);
    $jRest429 = json_decode($rRest429['body'], true);
    p11_assert('REST 429 inclui recovery_options + all_36_apis_url + alias all_35_apis_url',
        $rRest429['code'] === 429
        && ($jRest429['recovery_options']['reason_category'] ?? '') === 'sandbox_rate_limited'
        && !empty($jRest429['recovery_options']['retry_after_seconds'])
        && !empty($jRest429['upgrade_to_production']['rapidapi_credit_card_usd']['all_36_apis_url'])
        && !empty($jRest429['upgrade_to_production']['rapidapi_credit_card_usd']['all_35_apis_url']));

    $rMcp429 = p11_http('POST', "{$base}/mcp", ['Content-Type: application/json', 'X-Payment: demo'], json_encode(['jsonrpc' => '2.0', 'id' => 6, 'method' => 'tools/call', 'params' => ['name' => 'grid402_holidays', 'arguments' => ['year' => 2026]]]));
    $jMcp429 = json_decode($rMcp429['body'], true);
    p11_assert('POST /mcp 429 inclui _meta["grid402/recovery"] sandbox_rate_limited + retry_after_seconds',
        ($jMcp429['result']['_meta']['grid402/recovery']['reason_category'] ?? '') === 'sandbox_rate_limited'
        && !empty($jMcp429['result']['_meta']['grid402/recovery']['retry_after_seconds']));

    // 4c. /admin?api=stats DEPOIS dos eventos /mcp
    $statsAfter = p11_http('GET', "{$base}/admin?api=stats", ['Accept: application/json'], null, $cookieJar);
    $jStatsAfter = json_decode($statsAfter['body'], true);
    $mf = $jStatsAfter['mcp_funnel'] ?? [];
    p11_assert('/admin?api=stats reflete todos os eventos /mcp reais',
        $statsAfter['code'] === 200
        && ($mf['available'] ?? false) === true
        && ($mf['today']['initialize'] ?? 0) === 1
        && ($mf['today']['tools_list'] ?? 0) === 1
        && ($mf['today']['free_calls'] ?? 0) === 1
        && ($mf['today']['challenges_402'] ?? 0) === 1
        && ($mf['today']['payment_failures'] ?? 0) === 2
        && ($mf['failure_categories']['last_7d']['sandbox_rate_limited'] ?? 0) === 1,
        json_encode($mf['today'] ?? [])
    );

    // 4d. HTML do /admin contém #mcp-summary-card e #panel-mcp-funnel
    $adminHtml = p11_http('GET', "{$base}/admin", ['Accept: text/html'], null, $cookieJar);
    p11_assert('HTML /admin renderiza #mcp-summary-card, #panel-mcp-funnel e botões de janela',
        $adminHtml['code'] === 200
        && str_contains($adminHtml['body'], 'id="mcp-summary-card"')
        && str_contains($adminHtml['body'], 'id="panel-mcp-funnel"')
        && str_contains($adminHtml['body'], 'data-mcp-win="today"')
        && str_contains($adminHtml['body'], 'data-mcp-win="last_7d"')
        && str_contains($adminHtml['body'], 'data-mcp-win="total"'));

    // 4e. Logs estruturados Zero-PII
    $logRaw = (string) @file_get_contents($tmpDir . '/requests.jsonl');
    p11_assert('requests.jsonl registra mcp_initialize, mcp_tools_list e mcp_free_grid402_summary sem PII/tokens',
        str_contains($logRaw, '"service":"mcp_initialize"')
        && str_contains($logRaw, '"service":"mcp_tools_list"')
        && str_contains($logRaw, '"service":"mcp_free_grid402_summary"')
        && !str_contains($logRaw, '0xinvalidproof123')
        && !str_contains($logRaw, $adminPass));

    if (is_resource($server)) {
        $status = proc_get_status($server);
        if (!empty($status['pid'])) {
            if (DIRECTORY_SEPARATOR === '\\') {
                @exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' 2>NUL');
            } else {
                @proc_terminate($server);
            }
        }
        @proc_close($server);
    }
} finally {
    p11_rrmdir($tmpDir);
}

echo "\n=======================================================\n";
echo "Resultado Final (P1.1 Funil /mcp e Recuperação): {$passed} PASSOU | {$failed} FALHOU\n";
echo "=======================================================\n";
exit($failed === 0 ? 0 : 1);
