<?php
/**
 * Grid402 - Suíte de Verificação OpenSpec: add-retention-repurchase-loop
 *
 * Cobre todos os cenários (GIVEN/WHEN/THEN) das 5 delta specs:
 * 1. x402-payment-oracle: Headers M2M (X-Pass-Remaining, X-Pass-Low-Balance, X-Grid402-Savings-Hint)
 * 2. mcp-server: Aviso legível de saldo baixo no MCP (public_html/mcp.php e mcp/tools.mjs)
 * 3. mercadopago-checkout: E-mail transacional Resend (sucesso, escape HTML, idempotência, fail-safe, Zero-PII)
 * 4. human-revenue-funnel: CTAs de assinatura mensal em dossie_kyb.php e lote_cnpj.php
 * 5. admin-dashboard: Funil real BRL, MRR, canais x402 vs Session Pass e estado vazio no /admin
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_x402_exact.php';
$tmpDir = t_bootstrap('settle');

putenv('GRID402_DISABLE_TELEGRAM=1');
putenv('UMAMI_API_CLIENT_ENDPOINT=');
putenv('UMAMI_WEBSITE_ID=');

require_once __DIR__ . '/../public_html/services/mailer.php';
require_once __DIR__ . '/../public_html/services/mercadopago.php';
require_once __DIR__ . '/../public_html/services/mp_subscriptions.php';

if (!defined('GRID402_ADMIN_LIBRARY_ONLY')) {
    define('GRID402_ADMIN_LIBRARY_ONLY', true);
}
require_once __DIR__ . '/../public_html/admin.php';

$passed = 0;
$failed = 0;

function rrl_assert(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$label}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$label}\n";
        $failed++;
    }
}

/**
 * Extrai a definição de uma função PHP de um arquivo sem executar código top-level (roteador HTTP).
 */
function rrl_load_function_from_file(string $filePath, string $functionName): void {
    if (function_exists($functionName)) {
        return;
    }
    $code = (string) file_get_contents($filePath);
    $tokens = token_get_all($code);
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $tok = $tokens[$i];
        if (!is_array($tok) || $tok[0] !== T_FUNCTION) {
            continue;
        }
        $j = $i + 1;
        while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
            $j++;
        }
        if ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && $tokens[$j][1] === $functionName) {
            $snippet = '';
            $depth = 0;
            $startedBody = false;
            for ($k = $i; $k < $count; $k++) {
                $t = $tokens[$k];
                $text = is_array($t) ? $t[1] : $t;
                $snippet .= $text;
                if ($text === '{') {
                    $depth++;
                    $startedBody = true;
                } elseif ($text === '}') {
                    $depth--;
                    if ($startedBody && $depth === 0) {
                        eval($snippet);
                        return;
                    }
                }
            }
        }
    }
    throw new RuntimeException("Função {$functionName} não encontrada em {$filePath}");
}

echo "=== Suíte OpenSpec: add-retention-repurchase-loop ===\n";

// ===========================================================================
// 1. x402-payment-oracle: Headers M2M de Retenção e Economia
// ===========================================================================
echo "\n[1] x402-payment-oracle — Headers M2M\n";

$indexPath = __DIR__ . '/../public_html/index.php';
rrl_load_function_from_file($indexPath, 'grid402_build_retention_headers');

// Cenário 1.1: Saldo abaixo de 15% (50/400 = 12,5%)
$lowPctHeaders = grid402_build_retention_headers([
    'mode' => 'session_pass',
    'credits_total' => 400,
    'credits_remaining' => 50,
]);
rrl_assert(
    ($lowPctHeaders['X-Pass-Remaining'] ?? null) === '50'
    && ($lowPctHeaders['X-Pass-Low-Balance'] ?? null) === 'true'
    && ($lowPctHeaders['X-Pass-Total'] ?? null) === '400'
    && ($lowPctHeaders['X-Pass-Topup-Url'] ?? null) === 'https://grid402.online/pass',
    'Session Pass 50/400 (12,5% < 15%) emite X-Pass-Low-Balance, X-Pass-Remaining, X-Pass-Total e X-Pass-Topup-Url'
);

// Cenário 1.2: Saldo <= 5 créditos mesmo quando percentual >= 15% (ex.: 5/20 = 25%)
$lowAbsHeaders = grid402_build_retention_headers([
    'session_pass' => true,
    'credits_total' => 20,
    'credits_remaining' => 5,
]);
rrl_assert(
    ($lowAbsHeaders['X-Pass-Remaining'] ?? null) === '5'
    && ($lowAbsHeaders['X-Pass-Low-Balance'] ?? null) === 'true'
    && ($lowAbsHeaders['X-Pass-Total'] ?? null) === '20'
    && ($lowAbsHeaders['X-Pass-Topup-Url'] ?? null) === 'https://grid402.online/pass',
    'Session Pass com 5 créditos restantes (<= 5) emite X-Pass-Low-Balance: true'
);

// Cenário 1.3: Saldo saudável (>= 15% e > 5 créditos: 200/400 = 50%)
$healthyHeaders = grid402_build_retention_headers([
    'mode' => 'session_pass',
    'credits_total' => 400,
    'credits_remaining' => 200,
]);
rrl_assert(
    ($healthyHeaders['X-Pass-Remaining'] ?? null) === '200'
    && !array_key_exists('X-Pass-Low-Balance', $healthyHeaders)
    && !array_key_exists('X-Pass-Total', $healthyHeaders)
    && !array_key_exists('X-Pass-Topup-Url', $healthyHeaders),
    'Session Pass saudável (200/400) emite apenas X-Pass-Remaining sem X-Pass-Low-Balance'
);

// Cenário 1.4: Chamada avulsa x402 / onchain_tx
$x402Headers = grid402_build_retention_headers([
    'source' => 'facilitator',
]);
$savingsHint = (string) ($x402Headers['X-Grid402-Savings-Hint'] ?? '');
rrl_assert(
    str_contains($savingsHint, 'Session Pass USDC')
    && str_contains($savingsHint, 'POST /api/v1/batch')
    && ($x402Headers['X-Pass-Emit-Url'] ?? null) === 'https://grid402.online/pass',
    'Chamada avulsa x402 emite X-Grid402-Savings-Hint (Session Pass USDC + POST /api/v1/batch) e X-Pass-Emit-Url'
);

// Cenário 1.5: Modos excluídos (sandbox, rapidapi, verify_only)
$sandboxHeaders = grid402_build_retention_headers(['sandbox' => true, 'source' => 'sandbox']);
$rapidHeaders = grid402_build_retention_headers(['source' => 'rapidapi']);
$verifyOnlyHeaders = grid402_build_retention_headers(['source' => 'facilitator_verify_only']);
rrl_assert(
    $sandboxHeaders === [] && $rapidHeaders === [] && $verifyOnlyHeaders === [],
    'Modos sandbox, rapidapi e verify_only não emitem headers de retenção/economia'
);

// Cenário 1.6: Integração e CORS em public_html/index.php
$indexSrc = (string) file_get_contents($indexPath);
rrl_assert(
    str_contains($indexSrc, 'grid402_emit_retention_headers(')
    && str_contains($indexSrc, 'X-Pass-Remaining')
    && str_contains($indexSrc, 'X-Pass-Low-Balance')
    && str_contains($indexSrc, 'X-Grid402-Savings-Hint')
    && str_contains($indexSrc, 'X-Pass-Emit-Url'),
    'public_html/index.php invoca grid402_emit_retention_headers() e expõe headers no CORS'
);

// ===========================================================================
// 2. mcp-server: Aviso de Saldo Baixo no MCP (mcp.php e mcp/tools.mjs)
// ===========================================================================
echo "\n[2] mcp-server — Aviso de Saldo Baixo no MCP\n";

$mcpPhpPath = __DIR__ . '/../public_html/mcp.php';
rrl_load_function_from_file($mcpPhpPath, 'mcp_content_text');
rrl_load_function_from_file($mcpPhpPath, 'mcp_build_pass_low_balance_notice');

$mcpNotice = mcp_build_pass_low_balance_notice([
    'session_pass' => true,
    'credits_remaining' => 4,
    'credits_total' => 400,
]);
rrl_assert(
    is_array($mcpNotice)
    && ($mcpNotice['low_balance'] ?? false) === true
    && ($mcpNotice['credits_remaining'] ?? -1) === 4
    && ($mcpNotice['topup_url'] ?? '') === 'https://grid402.online/pass'
    && str_contains((string) ($mcpNotice['warning'] ?? ''), '4')
    && str_contains((string) ($mcpNotice['warning'] ?? ''), 'https://grid402.online/pass'),
    'public_html/mcp.php gera aviso legível de saldo baixo com 4 créditos restantes e URL de recarga'
);

$originalPayload = ['service' => 'forex', 'pair' => 'USD/BRL', 'rate' => 5.42];
$mcpContent = mcp_content_text($originalPayload, [], false, [$mcpNotice['content_block']]);
$decodedFirstBlock = json_decode((string) ($mcpContent['content'][0]['text'] ?? ''), true);
$secondBlockText = (string) ($mcpContent['content'][1]['text'] ?? '');
rrl_assert(
    $decodedFirstBlock === $originalPayload
    && str_contains($secondBlockText, '4')
    && str_contains($secondBlockText, 'https://grid402.online/pass'),
    'mcp_content_text preserva payload JSON original em content[0] e anexa aviso em content[1]'
);

$mcpHealthyNotice = mcp_build_pass_low_balance_notice([
    'session_pass' => true,
    'credits_remaining' => 200,
    'credits_total' => 400,
]);
rrl_assert(
    $mcpHealthyNotice === null,
    'public_html/mcp.php não gera aviso quando Session Pass tem saldo saudável (200/400)'
);

// Teste real em Node.js para mcp/tools.mjs (buildLowBalanceNotice + executeGrid402Request com fetch mockado)
$toolsMjsPath = realpath(__DIR__ . '/../mcp/tools.mjs');
$nodeScript = <<<'JS'
import { pathToFileURL } from 'node:url';
const toolsUrl = pathToFileURL(process.argv[2]).href;
const { buildLowBalanceNotice, executeGrid402Request } = await import(toolsUrl);

const hLow = new Headers({
  'x-pass-low-balance': 'true',
  'x-pass-remaining': '4',
  'x-pass-total': '400',
  'x-pass-topup-url': 'https://grid402.online/pass',
});
const noticeLow = buildLowBalanceNotice(hLow);
const noticeHealthy = buildLowBalanceNotice(new Headers({ 'x-pass-remaining': '200' }));

const origFetch = globalThis.fetch;
globalThis.fetch = async () => new Response(
  JSON.stringify({ service: 'forex', pair: 'USD/BRL', rate: 5.55 }),
  { status: 200, headers: hLow }
);
const execResult = await executeGrid402Request('forex', { pair: 'USD/BRL', payment: 'pass_g402_mocktoken1234567890' });
globalThis.fetch = origFetch;

console.log(JSON.stringify({ noticeLow, noticeHealthy, execResult }));
JS;

$nodeScriptFile = $tmpDir . '/test_mcp_tools_low_balance.mjs';
file_put_contents($nodeScriptFile, $nodeScript);
$nodeCmd = 'node ' . escapeshellarg($nodeScriptFile) . ' ' . escapeshellarg((string) $toolsMjsPath);
$nodeOut = [];
$nodeExit = 0;
exec($nodeCmd, $nodeOut, $nodeExit);
$nodeDecoded = json_decode(implode("\n", $nodeOut), true);

rrl_assert(
    $nodeExit === 0
    && is_array($nodeDecoded)
    && ($nodeDecoded['noticeLow']['credits_remaining'] ?? -1) === 4
    && ($nodeDecoded['noticeLow']['topup_url'] ?? '') === 'https://grid402.online/pass'
    && str_contains((string) ($nodeDecoded['noticeLow']['warning'] ?? ''), '4')
    && str_contains((string) ($nodeDecoded['noticeLow']['warning'] ?? ''), 'https://grid402.online/pass')
    && array_key_exists('noticeHealthy', $nodeDecoded) && $nodeDecoded['noticeHealthy'] === null,
    'mcp/tools.mjs buildLowBalanceNotice detecta X-Pass-Low-Balance: true (4 créditos) e ignora saldo saudável'
);

rrl_assert(
    is_array($nodeDecoded)
    && ($nodeDecoded['execResult']['service'] ?? '') === 'forex'
    && ($nodeDecoded['execResult']['rate'] ?? 0) === 5.55
    && ($nodeDecoded['execResult']['_pass_low_balance_notice']['credits_remaining'] ?? -1) === 4
    && str_contains((string) ($nodeDecoded['execResult']['_pass_low_balance_notice']['warning'] ?? ''), 'https://grid402.online/pass'),
    'mcp/tools.mjs executeGrid402Request preserva payload original da API e anexa _pass_low_balance_notice'
);

// ===========================================================================
// 3. mercadopago-checkout: E-mail Transacional via Resend API
// ===========================================================================
echo "\n[3] mercadopago-checkout — E-mail Transacional via Resend API\n";

$tplPublic = __DIR__ . '/../public_html/templates/email_session_pass.html';
$tplDocs = __DIR__ . '/../docs/templates/email_session_pass.html';
$normTpl = static function (string $path): string {
    $raw = str_replace("\r\n", "\n", (string) file_get_contents($path));
    $pos = strpos($raw, '<!DOCTYPE html>');
    return $pos !== false ? substr($raw, $pos) : $raw;
};
rrl_assert(
    is_file($tplPublic) && is_file($tplDocs) && $normTpl($tplPublic) === $normTpl($tplDocs),
    'Template public_html/templates/email_session_pass.html existe e está sincronizado com docs/templates/'
);

$mailerSrc = (string) file_get_contents(__DIR__ . '/../public_html/services/mailer.php');
rrl_assert(
    str_contains($mailerSrc, 'CURLOPT_CONNECTTIMEOUT => 3')
    && str_contains($mailerSrc, 'CURLOPT_TIMEOUT => 5'),
    'mailer.php usa PHP cURL puro com timeouts estritos (connect 3s, total 5s)'
);

// Escape HTML contra XSS
$xssHtml = grid402_mailer_render_session_pass_html([
    'customer_name' => '<script>alert("xss")</script>',
    'amount_display' => 'R$ 15,00',
    'pass_token' => 'pass_g402_<b>raw</b>',
    'credits_total' => '400',
    'tier' => 'Starter "Pro"',
    'expires_at' => '2027-01-01T00:00:00Z',
]);
rrl_assert(
    !str_contains($xssHtml, '<script>')
    && str_contains($xssHtml, '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;')
    && !str_contains($xssHtml, '<b>raw</b>')
    && str_contains($xssHtml, '&lt;b&gt;raw&lt;/b&gt;'),
    'grid402_mailer_render_session_pass_html escapa HTML obrigatoriamente contra XSS'
);

// Cenário 3.1: Ordem Pix aprovada com Resend configurado e e-mail válido
$GLOBALS['grid402_mp_sandbox_override'] = true;
$GLOBALS['grid402_resend_api_key_override'] = 're_test_key_123456';
$mailCalls = [];
$GLOBALS['grid402_mailer_transport'] = static function (string $url, array $headers, string $body) use (&$mailCalls): array {
    $mailCalls[] = ['url' => $url, 'headers' => $headers, 'body' => $body];
    return ['http_code' => 200, 'error' => ''];
};

$buyerEmail = 'comprador.real@empresa-teste.com.br';
$pixCreated = grid402_mp_create_pix('starter', $buyerEmail);
rrl_assert(!empty($pixCreated['ok']) && !empty($pixCreated['order_id']), 'Ordem Pix criada com sucesso para teste de e-mail');

$pixOrderId = (string) $pixCreated['order_id'];
$pixFinal = grid402_mp_finalize_approved_order($pixOrderId, 'mp_pay_email_ok_001', 15.00, true, $buyerEmail, 'Maria');

$sentPayload = isset($mailCalls[0]['body']) ? json_decode($mailCalls[0]['body'], true) : null;
$sentHtml = (string) ($sentPayload['html'] ?? '');
$issuedToken = (string) ($pixFinal['pass_token'] ?? '');
$issuedCredits = (int) ($pixFinal['credits'] ?? 0);
rrl_assert(
    !empty($pixFinal['ok'])
    && str_starts_with($issuedToken, 'pass_g402_')
    && $issuedCredits > 0
    && count($mailCalls) === 1
    && ($sentPayload['to'][0] ?? '') === $buyerEmail
    && str_contains($sentHtml, $issuedToken)
    && str_contains($sentHtml, (string) $issuedCredits)
    && str_contains($sentHtml, 'Maria'),
    'Ordem Pix aprovada dispara 1 e-mail via Resend contendo token pass_g402_..., créditos e nome'
);

// Verifica persistência de email_status, email_sent_at e política Zero-PII
$ordersRaw = (string) file_get_contents(grid402_mp_orders_file());
$ordersStore = json_decode($ordersRaw, true);
$savedOrder = $ordersStore['orders'][$pixOrderId] ?? [];
rrl_assert(
    ($savedOrder['email_status'] ?? '') === 'sent'
    && !empty($savedOrder['email_sent_at'])
    && ($savedOrder['payer_email'] ?? null) === null
    && !str_contains($ordersRaw, $buyerEmail),
    'Ordem persiste email_status=sent e email_sent_at e remove payer_email em texto claro (Zero-PII)'
);

// Verifica Zero-PII nos logs do diretório temporário
$logHasPlainEmail = false;
foreach (glob($tmpDir . '/*.jsonl') ?: [] as $logFile) {
    $content = (string) file_get_contents($logFile);
    if (str_contains($content, $buyerEmail) || str_contains($content, 're_test_key_123456')) {
        $logHasPlainEmail = true;
    }
}
rrl_assert(!$logHasPlainEmail, 'Logs JSONL não contêm e-mail em texto claro nem GRID402_RESEND_API_KEY (Zero-PII)');

// Cenário 3.2: Replay de webhook para ordem já notificada
$pixReplay = grid402_mp_finalize_approved_order($pixOrderId, 'mp_pay_email_ok_001', 15.00, true, $buyerEmail, 'Maria');
rrl_assert(
    !empty($pixReplay['ok']) && count($mailCalls) === 1,
    'Replay de webhook para ordem já notificada não dispara segundo e-mail'
);

// Cenário 3.3: Fail-safe sem GRID402_RESEND_API_KEY
$GLOBALS['grid402_resend_api_key_override'] = '';
$pixUnconf = grid402_mp_create_pix('starter', 'semchave@empresa-teste.com.br');
$pixUnconfId = (string) ($pixUnconf['order_id'] ?? '');
$pixUnconfFinal = grid402_mp_finalize_approved_order($pixUnconfId, 'mp_pay_unconf_002', 15.00, true);
$ordersStore2 = json_decode((string) file_get_contents(grid402_mp_orders_file()), true);
rrl_assert(
    !empty($pixUnconfFinal['ok'])
    && str_starts_with((string) ($pixUnconfFinal['pass_token'] ?? ''), 'pass_g402_')
    && ($ordersStore2['orders'][$pixUnconfId]['email_status'] ?? '') === 'skipped_unconfigured',
    'Fail-safe sem GRID402_RESEND_API_KEY emite Session Pass normalmente e grava email_status=skipped_unconfigured'
);

// Cenário 3.4: Fail-safe com erro HTTP 500 / timeout da Resend
$GLOBALS['grid402_resend_api_key_override'] = 're_test_key_123456';
$GLOBALS['grid402_mailer_transport'] = static function (): array {
    return ['http_code' => 0, 'error' => 'Operation timed out after 5001 milliseconds'];
};
$pixTimeout = grid402_mp_create_pix('starter', 'timeout@empresa-teste.com.br');
$pixTimeoutId = (string) ($pixTimeout['order_id'] ?? '');
$pixTimeoutFinal = grid402_mp_finalize_approved_order($pixTimeoutId, 'mp_pay_timeout_003', 15.00, true);
$ordersStore3 = json_decode((string) file_get_contents(grid402_mp_orders_file()), true);
rrl_assert(
    !empty($pixTimeoutFinal['ok'])
    && str_starts_with((string) ($pixTimeoutFinal['pass_token'] ?? ''), 'pass_g402_')
    && ($ordersStore3['orders'][$pixTimeoutId]['email_status'] ?? '') === 'failed',
    'Fail-safe com timeout da Resend emite Session Pass normalmente e grava email_status=failed'
);

// Cenário 3.5: Assinatura mensal (mp_subscriptions.php) — sucesso, idempotência e fail-safe
$subMailCalls = 0;
$subLastHtml = '';
$GLOBALS['grid402_mailer_transport'] = static function (string $url, array $headers, string $body) use (&$subMailCalls, &$subLastHtml): array {
    $subMailCalls++;
    $dec = json_decode($body, true);
    $subLastHtml = (string) ($dec['html'] ?? '');
    return ['http_code' => 200, 'error' => ''];
};
$subEmail = 'assinante@empresa-teste.com.br';
$subCreated = grid402_mp_sub_create('pro_monthly', $subEmail);
rrl_assert(!empty($subCreated['ok']) && !empty($subCreated['subscription_id']), 'Assinatura mensal Pro criada para teste');

$subId = (string) $subCreated['subscription_id'];
$subPaid1 = grid402_mp_sub_apply_paid_cycle($subId, 'sub_pay_cycle_1', 29.00, true, $subEmail, 'Carlos');
$subToken = (string) ($subPaid1['pass_token'] ?? '');
rrl_assert(
    !empty($subPaid1['ok'])
    && str_starts_with($subToken, 'pass_g402_')
    && $subMailCalls === 1
    && ($subPaid1['email_status'] ?? '') === 'sent'
    && str_contains($subLastHtml, $subToken),
    'Ativação de assinatura mensal dispara 1 e-mail com token pass_g402_... e grava email_status=sent'
);

// Replay do mesmo pagamento na assinatura
$subReplay = grid402_mp_sub_apply_paid_cycle($subId, 'sub_pay_cycle_1', 29.00, true, $subEmail, 'Carlos');
rrl_assert(
    !empty($subReplay['ok']) && $subMailCalls === 1,
    'Replay de pagamento de assinatura não dispara segundo e-mail'
);

// Fail-safe na renovação (ciclo 2) com erro HTTP 500 da Resend
$GLOBALS['grid402_mailer_transport'] = static function (): array {
    return ['http_code' => 500, 'error' => ''];
};
$subPaid2 = grid402_mp_sub_apply_paid_cycle($subId, 'sub_pay_cycle_2', 29.00, true, $subEmail, 'Carlos');
rrl_assert(
    !empty($subPaid2['ok'])
    && ($subPaid2['email_status'] ?? '') === 'failed',
    'Fail-safe em renovação de assinatura com HTTP 500 da Resend aplica créditos e grava email_status=failed'
);

// Verifica .env.example
$envExample = (string) file_get_contents(__DIR__ . '/../.env.example');
rrl_assert(
    str_contains($envExample, 'GRID402_RESEND_API_KEY=')
    && str_contains($envExample, 'GRID402_MAIL_FROM='),
    '.env.example documenta GRID402_RESEND_API_KEY e GRID402_MAIL_FROM'
);

unset($GLOBALS['grid402_mailer_transport'], $GLOBALS['grid402_resend_api_key_override']);

// ===========================================================================
// 4. human-revenue-funnel: CTAs de Assinatura Mensal em dossie_kyb e lote_cnpj
// ===========================================================================
echo "\n[4] human-revenue-funnel — CTAs de Assinatura Mensal B2B\n";

$dossieHtml = (string) file_get_contents(__DIR__ . '/../public_html/dossie_kyb.php');
$loteHtml = (string) file_get_contents(__DIR__ . '/../public_html/lote_cnpj.php');

rrl_assert(
    str_contains($dossieHtml, 'id="monthly-subscriptions-cta"')
    && str_contains($dossieHtml, 'R$ 29')
    && str_contains($dossieHtml, 'R$ 99')
    && str_contains($dossieHtml, 'href="/pass#monthly-subscriptions"'),
    'public_html/dossie_kyb.php exibe CTA de assinatura mensal (R$ 29 / R$ 99 -> /pass#monthly-subscriptions)'
);

rrl_assert(
    str_contains($loteHtml, 'id="monthly-subscriptions-cta"')
    && str_contains($loteHtml, 'R$ 29')
    && str_contains($loteHtml, 'R$ 99')
    && str_contains($loteHtml, 'href="/pass#monthly-subscriptions"'),
    'public_html/lote_cnpj.php exibe CTA de assinatura mensal (R$ 29 / R$ 99 -> /pass#monthly-subscriptions)'
);

// ===========================================================================
// 5. admin-dashboard: Funil Real BRL, MRR, Canais e Estado Vazio
// ===========================================================================
echo "\n[5] admin-dashboard — Funil Real BRL, MRR e Estado Vazio\n";

// Cenário 5.1: Dados reais (4 ordens reais, 2 aprovadas; 1 assinatura ativa R$ 29,00) + exclusão sandbox
$adminRealDir = $tmpDir . '/admin_real_fixture';
@mkdir($adminRealDir, 0777, true);

file_put_contents($adminRealDir . '/mp_orders.json', json_encode([
    'orders' => [
        'ord_1' => ['status' => 'approved', 'amount_brl' => 15.0, 'sandbox' => false],
        'ord_2' => ['status' => 'approved', 'amount_brl' => 25.0, 'sandbox' => false],
        'ord_3' => ['status' => 'pending', 'amount_brl' => 15.0, 'sandbox' => false],
        'ord_4' => ['status' => 'pending', 'amount_brl' => 15.0, 'sandbox' => false],
        'ord_sbx_1' => ['status' => 'approved', 'amount_brl' => 999.0, 'sandbox' => true],
        'ord_sbx_2' => ['status' => 'pending', 'amount_brl' => 500.0, 'sandbox' => true],
    ],
]));

file_put_contents($adminRealDir . '/mp_subscriptions.json', json_encode([
    'subscriptions' => [
        'sub_real_1' => ['status' => 'active', 'amount_brl' => 29.0, 'sandbox' => false],
        'sub_real_2' => ['status' => 'cancelled', 'amount_brl' => 99.0, 'sandbox' => false],
        'sub_sbx_1' => ['status' => 'active', 'amount_brl' => 99.0, 'sandbox' => true],
    ],
]));

file_put_contents($adminRealDir . '/metrics.json', json_encode([
    'total_revenue_usdc' => 5.0,
    'service_revenue_usdc' => ['pass' => 2.0, 'forex' => 3.0],
    'payment_sources' => ['facilitator' => 6, 'pass' => 4],
]));

$overviewReal = grid402_admin_collect_billing_overview(null, $adminRealDir);
$htmlReal = grid402_admin_render_billing_funnel_section($overviewReal);

rrl_assert(
    ($overviewReal['orders_created'] ?? -1) === 4
    && ($overviewReal['orders_approved'] ?? -1) === 2
    && ($overviewReal['orders_pending'] ?? -1) === 2
    && abs((float) ($overviewReal['conversion_rate_pct'] ?? -1) - 50.0) < 0.01
    && ($overviewReal['subscriptions_active'] ?? -1) === 1
    && abs((float) ($overviewReal['mrr_brl'] ?? -1) - 29.0) < 0.01,
    'grid402_admin_collect_billing_overview calcula 2/4 (50,0%), 1 assinatura ativa, MRR R$ 29,00 e ignora sandbox'
);

rrl_assert(
    str_contains($htmlReal, '50,0%')
    && str_contains($htmlReal, '2 / 4')
    && str_contains($htmlReal, 'R$ 29,00')
    && str_contains($htmlReal, 'id="funnel-subs-active">1<')
    && str_contains($htmlReal, 'x402 (On-Chain / Avulso)')
    && str_contains($htmlReal, 'Session Pass (Créditos/BRL)'),
    'HTML do painel /admin exibe 50,0%, 2 / 4, R$ 29,00, 1 assinatura ativa e comparativo x402 vs Session Pass'
);

// Cenário 5.2: Estado vazio (sem ordens/assinaturas reais)
$adminEmptyDir = $tmpDir . '/admin_empty_fixture';
@mkdir($adminEmptyDir, 0777, true);

$overviewEmpty = grid402_admin_collect_billing_overview([], $adminEmptyDir);
$htmlEmpty = grid402_admin_render_billing_funnel_section($overviewEmpty);

rrl_assert(
    ($overviewEmpty['is_empty'] ?? false) === true
    && ($overviewEmpty['orders_created'] ?? -1) === 0
    && ($overviewEmpty['orders_approved'] ?? -1) === 0
    && abs((float) ($overviewEmpty['conversion_rate_pct'] ?? -1)) < 0.01
    && ($overviewEmpty['subscriptions_active'] ?? -1) === 0
    && abs((float) ($overviewEmpty['mrr_brl'] ?? -1)) < 0.01,
    'grid402_admin_collect_billing_overview retorna zeros honestos em estado vazio'
);

rrl_assert(
    str_contains($htmlEmpty, 'id="funnel-approved-brl">N/D')
    && str_contains($htmlEmpty, 'id="funnel-conversion-rate" style="color: #00F0FF;">N/D'),
    'HTML do painel mostra N/D quando as fontes estão ausentes'
);

// Cenário 5.3: Pendentes >24h como expirados, acumulado histórico vs. Hoje (BRT) e data da última aprovação
$adminTtlDir = $tmpDir . '/admin_ttl_fixture';
@mkdir($adminTtlDir, 0777, true);

// 2026-12-02 20:50:00 BRT (-03:00)
$fixedNow = (new DateTimeImmutable('2026-12-02 20:50:00', new DateTimeZone('America/Sao_Paulo')))->getTimestamp();
// Aprovação antiga: 2026-11-27 20:38:00 BRT
$oldApprovedTs = (new DateTimeImmutable('2026-11-27 20:38:00', new DateTimeZone('America/Sao_Paulo')))->getTimestamp();

file_put_contents($adminTtlDir . '/mp_orders.json', json_encode([
    'orders' => [
        'ord_old_approved' => [
            'status' => 'approved',
            'amount_brl' => 4.90,
            'sandbox' => false,
            'created_at' => $oldApprovedTs - 35,
            'updated_at' => $oldApprovedTs,
            'approved_at' => $oldApprovedTs,
        ],
        'ord_old_pending' => [
            'status' => 'pending',
            'amount_brl' => 29.00,
            'sandbox' => false,
            'created_at' => $fixedNow - 90000,
            'updated_at' => $fixedNow - 90000,
        ],
        'ord_recent_pending' => [
            'status' => 'pending',
            'amount_brl' => 12.00,
            'sandbox' => false,
            'created_at' => $fixedNow - 1800,
            'updated_at' => $fixedNow - 1800,
        ],
        'ord_cancelled' => [
            'status' => 'cancelled',
            'amount_brl' => 115.00,
            'sandbox' => false,
            'created_at' => $fixedNow - 10000,
            'updated_at' => $fixedNow - 9000,
        ],
    ],
]));

$overviewTtl = grid402_admin_collect_billing_overview([], $adminTtlDir, $fixedNow);
$htmlTtl = grid402_admin_render_billing_funnel_section($overviewTtl);

rrl_assert(
    ($overviewTtl['orders_created'] ?? -1) === 4
    && ($overviewTtl['orders_approved'] ?? -1) === 1
    && ($overviewTtl['orders_approved_today'] ?? -1) === 0
    && abs((float) ($overviewTtl['approved_revenue_today_brl'] ?? -1)) < 0.01
    && ($overviewTtl['orders_pending'] ?? -1) === 1
    && ($overviewTtl['orders_pending_expired'] ?? -1) === 1
    && ($overviewTtl['orders_expired'] ?? -1) === 2
    && ($overviewTtl['last_approved_at_brt'] ?? '') === '27/11/2026 20:38',
    'Funil classifica pending >24h como expirado, separa aprovações de Hoje (BRT) e formata última aprovação em BRT'
);

rrl_assert(
    str_contains($htmlTtl, 'Acumulado Histórico')
    && str_contains($htmlTtl, 'id="funnel-orders-pending">1<')
    && str_contains($htmlTtl, 'Expirados/cancelados registrados: 1')
    && str_contains($htmlTtl, 'Aprovações de hoje (00h até o corte): <strong id="funnel-approved-today">0</strong> (R$ 0,00)')
    && str_contains($htmlTtl, 'Última aprovação: 27/11/2026 20:38 BRT'),
    'HTML do painel exibe Acumulado Histórico, Pendentes ativos=1, Expirados=2, Hoje (BRT)=0 e Último=27/11/2026 20:38 BRT'
);

// Cenário 5.4: Aprovação no mesmo dia BRT
$adminTodayDir = $tmpDir . '/admin_today_fixture';
@mkdir($adminTodayDir, 0777, true);
$todayApprovedTs = (new DateTimeImmutable('2026-12-02 14:15:00', new DateTimeZone('America/Sao_Paulo')))->getTimestamp();
file_put_contents($adminTodayDir . '/mp_orders.json', json_encode([
    'orders' => [
        'ord_today_approved' => [
            'status' => 'approved',
            'amount_brl' => 4.90,
            'sandbox' => false,
            'created_at' => $todayApprovedTs - 20,
            'updated_at' => $todayApprovedTs,
            'approved_at' => $todayApprovedTs,
        ],
    ],
]));

$overviewToday = grid402_admin_collect_billing_overview([], $adminTodayDir, $fixedNow);
rrl_assert(
    ($overviewToday['orders_approved_today'] ?? -1) === 1
    && abs((float) ($overviewToday['approved_revenue_today_brl'] ?? 0.0) - 4.90) < 0.01
    && ($overviewToday['last_approved_at_brt'] ?? '') === '02/12/2026 14:15',
    'Funil contabiliza aprovação no mesmo dia BRT em orders_approved_today e approved_revenue_today_brl'
);

// ===========================================================================
// Resumo final
// ===========================================================================
echo "\n=== Resultado Final: {$passed} PASSOU | {$failed} FALHOU ===\n";
exit($failed > 0 ? 1 : 0);
