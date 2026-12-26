<?php
/**
 * Teste estático e SSR para P1.2 em public_html/pass.php:
 * - Precedência SSR de idioma (<html lang="pt-BR"> vs <html lang="en">)
 * - Cobertura data-i18n do painel Pix, modal clickwrap e progresso Stripe sem '&' literal
 * - Ausência de checked padrão em #pass-clickwrap-consent e #pass-clickwrap-modal-consent
 * - Presença do fallback history.state ('hs:') preservando window.navigation primário
 * - Cadência progressiva da Stripe (~60s)
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$passFile = $root . '/public_html/pass.php';
$failures = 0;

function p12_assert(string $label, bool $cond, string $detail = ''): void {
    global $failures;
    if ($cond) {
        echo "[PASS] {$label}\n";
    } else {
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
        $failures++;
    }
}

function p12_render(string $passFile, array $query): string {
    $qStr = http_build_query($query);
    $uri = '/pass' . ($qStr !== '' ? ('?' . $qStr) : '');
    $code = sprintf(
        '$_SERVER["REQUEST_URI"]=%s; $_GET=%s; $_SERVER["HTTP_HOST"]="grid402.online"; require %s;',
        var_export($uri, true),
        var_export($query, true),
        var_export($passFile, true)
    );
    $env = array_merge($_ENV, [
        'GRID402_MP_SANDBOX' => 'true',
        'SystemRoot' => getenv('SystemRoot') ?: '',
        'PATH' => getenv('PATH') ?: '',
    ]);
    $desc = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open([PHP_BINARY, '-d', 'allow_url_fopen=0', '-r', $code], $desc, $pipes, dirname($passFile), $env);
    if (!is_resource($proc)) {
        return '';
    }
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    if ($exit !== 0) {
        fwrite(STDERR, "SSR error ({$uri}): {$err}\n");
    }
    return $out;
}

// 1. SSR language routing
$htmlDefault = p12_render($passFile, []);
$htmlPixPt = p12_render($passFile, ['tier' => 'micro', 'method' => 'pix']);
$htmlStarterPt = p12_render($passFile, ['tier' => 'starter']);
$htmlPixEn = p12_render($passFile, ['tier' => 'micro', 'method' => 'pix', 'lang' => 'en']);
$htmlUsd = p12_render($passFile, ['tier' => 'starter_usd']);

p12_assert('SSR default usa lang="en"', str_contains($htmlDefault, '<html lang="en">'));
p12_assert('SSR ?tier=micro&method=pix usa lang="pt-BR"', str_contains($htmlPixPt, '<html lang="pt-BR">'));
p12_assert('SSR ?tier=starter usa lang="pt-BR"', str_contains($htmlStarterPt, '<html lang="pt-BR">'));
p12_assert('SSR ?tier=micro&method=pix&lang=en respeita lang="en"', str_contains($htmlPixEn, '<html lang="en">'));
p12_assert('SSR ?tier=starter_usd usa lang="en"', str_contains($htmlUsd, '<html lang="en">'));

// 2. Painel Pix SSR PT/EN & data-i18n
p12_assert('Pix SSR PT exibe textos em português', str_contains($htmlPixPt, 'Verificando pagamento automaticamente a cada 2s') && str_contains($htmlPixPt, 'Expira em 30:00') && str_contains($htmlPixPt, 'Já paguei — Verificar agora') && str_contains($htmlPixPt, '1. Copie ou escaneie o QR'));
p12_assert('Pix SSR EN exibe textos em inglês', str_contains($htmlPixEn, 'Auto-checking payment every 2s') && str_contains($htmlPixEn, 'Expires in 30:00') && str_contains($htmlPixEn, 'I already paid — Check now') && str_contains($htmlPixEn, '1. Copy or scan the QR'));

$requiredKeys = [
    'pass.pix.live_text',
    'pass.pix.countdown_initial',
    'pass.pix.verify_now_btn',
    'pass.pix.step1',
    'pass.pix.step2',
    'pass.pix.step3',
    'pass.cw_modal.title',
    'pass.cw_modal.summary_prefix',
    'pass.cw_modal.cancel',
    'pass.cw_modal.continue',
    'pass.cw_modal.required_alert',
    'pass.stripe.attempt_progress',
];
foreach ($requiredKeys as $key) {
    $count = substr_count($htmlPixPt, "'{$key}':");
    p12_assert("Chave i18n {$key} presente em pt e en", $count >= 2, "ocorrencias={$count}");
    if (preg_match_all("/'" . preg_quote($key, '/') . "':\s*'([^']*)'/", $htmlPixPt, $matches)) {
        foreach ($matches[1] as $val) {
            p12_assert("Chave i18n {$key} sem '&' literal", !str_contains($val, '&'), $val);
        }
    }
}

// 3. Clickwrap inline + modal unchecked & legal references
p12_assert('Modal clickwrap com role="dialog" e aria-modal="true"', str_contains($htmlPixPt, 'id="g402-clickwrap-modal"') && str_contains($htmlPixPt, 'role="dialog"') && str_contains($htmlPixPt, 'aria-modal="true"'));
p12_assert('Inline #pass-clickwrap-consent presente e desmarcado', str_contains($htmlPixPt, 'id="pass-clickwrap-consent"') && preg_match('/id="pass-clickwrap-consent"[^>]*checked/i', $htmlPixPt) !== 1);
p12_assert('Modal #pass-clickwrap-modal-consent presente e desmarcado', str_contains($htmlPixPt, 'id="pass-clickwrap-modal-consent"') && preg_match('/id="pass-clickwrap-modal-consent"[^>]*checked/i', $htmlPixPt) !== 1);
p12_assert('Modal contem CDC Art. 49 e Art. 16(m)', str_contains($htmlPixPt, 'CDC Art. 49') && str_contains($htmlPixPt, '16(m)'));

// 4. Fallback history.state & Stripe progressive backoff
$src = (string) file_get_contents($passFile);
p12_assert('Fallback Pix preserva window.navigation primário e adiciona hs:', str_contains($src, 'window.navigation?.currentEntry?.key') && str_contains($src, 'g402PixEntryKey') && str_contains($src, "'hs:' + uuid"));
p12_assert('Stripe polling agenda [2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000]', str_contains($src, '[2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000]'));
p12_assert('Todos os 5 fluxos de checkout passam callback para ensurePassClickwrapAccepted', substr_count($src, 'buildClickwrapContext(') >= 5);

// 5. Sintaxe JS do script inline renderizado
if (preg_match_all('/<script(?:\s[^>]*)?>(.*?)<\/script>/is', $htmlPixPt, $scripts)) {
    $inlineCount = 0;
    foreach ($scripts[1] as $idx => $jsBody) {
        if (trim($jsBody) === '') {
            continue;
        }
        $inlineCount++;
        $tmpJs = tempnam(sys_get_temp_dir(), 'g402_pass_js_') . '.js';
        file_put_contents($tmpJs, $jsBody);
        exec('node --check ' . escapeshellarg($tmpJs) . ' 2>&1', $chkOut, $chkCode);
        @unlink($tmpJs);
        p12_assert("Sintaxe JS inline bloco #{$inlineCount}", $chkCode === 0, implode(' ', $chkOut));
        $chkOut = [];
    }
    p12_assert('Encontrou ao menos 1 script inline em /pass', $inlineCount >= 1);
}

echo "\nTotal failures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
