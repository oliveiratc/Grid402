<?php
/**
 * Grid402 - Servico de E-mail Transacional via Resend API (PHP cURL puro, zero Composer)
 *
 * Envia confirmacao de Session Pass (Pix, Checkout Pro e Assinaturas Mensais) de forma
 * fail-safe, com timeout rigoroso (connect <= 3s, total <= 5s), escape HTML obrigatorio
 * e politica estrita Zero-PII (nunca grava e-mail em texto claro ou API key em logs/retornos).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once dirname(__DIR__) . '/config.php';

/**
 * Resolve configuracoes do servico de e-mail Resend a partir do ambiente (.env).
 *
 * @return array{api_key: string, from: string, endpoint: string}
 */
function grid402_mailer_config(): array {
    if (array_key_exists('grid402_resend_api_key_override', $GLOBALS)) {
        $apiKey = trim((string) $GLOBALS['grid402_resend_api_key_override']);
    } else {
        $apiKey = function_exists('grid402_env')
            ? trim((string) grid402_env('GRID402_RESEND_API_KEY', ''))
            : trim((string) (getenv('GRID402_RESEND_API_KEY') ?: ''));
    }

    $from = function_exists('grid402_env')
        ? trim((string) grid402_env('GRID402_MAIL_FROM', ''))
        : trim((string) (getenv('GRID402_MAIL_FROM') ?: ''));
    if ($from === '') {
        $from = 'Grid402 <noreply@grid402.online>';
    }

    $endpoint = function_exists('grid402_env')
        ? trim((string) grid402_env('GRID402_RESEND_ENDPOINT', ''))
        : trim((string) (getenv('GRID402_RESEND_ENDPOINT') ?: ''));
    if ($endpoint === '') {
        $endpoint = 'https://api.resend.com/emails';
    }

    return [
        'api_key' => $apiKey,
        'from' => $from,
        'endpoint' => $endpoint,
    ];
}

/**
 * Valida se um endereco de e-mail e entregavel (formato valido e nao sintetico).
 */
function grid402_mailer_is_deliverable_email(string $email): bool {
    $clean = strtolower(trim($email));
    if ($clean === '' || filter_var($clean, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }
    if (str_ends_with($clean, '@pagador.grid402.app')) {
        return false;
    }
    return true;
}

/**
 * Normaliza o idioma do e-mail transacional ('pt-BR' padrao ou 'en').
 */
function grid402_mailer_normalize_lang(?string $lang): string {
    $clean = strtolower(trim((string) $lang));
    if ($clean === 'en' || str_starts_with($clean, 'en-') || str_starts_with($clean, 'en_')) {
        return 'en';
    }
    return 'pt-BR';
}

/**
 * Carrega o template HTML de entrega do Session Pass no idioma solicitado ('pt-BR' ou 'en'):
 * 1) public_html/templates/email_session_pass[_en].html
 * 2) docs/templates/email_session_pass[_en].html
 * 3) HTML embutido seguro
 */
function grid402_mailer_load_session_pass_template(string $lang = 'pt-BR'): string {
    $normLang = grid402_mailer_normalize_lang($lang);
    $fileName = $normLang === 'en' ? 'email_session_pass_en.html' : 'email_session_pass.html';

    $candidates = [
        dirname(__DIR__) . '/templates/' . $fileName,
        dirname(__DIR__, 2) . '/docs/templates/' . $fileName,
    ];

    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            $contents = @file_get_contents($path);
            if (is_string($contents) && trim($contents) !== '') {
                return $contents;
            }
        }
    }

    if ($normLang === 'en') {
        return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Your Grid402 Session Pass</title></head>'
            . '<body style="font-family:sans-serif;background:#0a0e17;color:#e5e7eb;padding:24px;">'
            . '<div style="max-width:600px;margin:0 auto;">'
            . '<h1 style="color:#00f0ff;">Your Grid402 Session Pass is ready</h1>'
            . '<p>Hi {{customer_name}},</p>'
            . '<p>Your payment of <strong>{{amount_display}}</strong> has been confirmed.</p>'
            . '<div style="background:#111827;border:1px solid #00f0ff;border-radius:8px;padding:12px;font-family:monospace;color:#00f0ff;word-break:break-all;">{{pass_token}}</div>'
            . '<p><strong>Credits:</strong> {{credits_total}} | <strong>Plan:</strong> {{tier}} | <strong>Expires at:</strong> {{expires_at}}</p>'
            . '<p><a href="https://grid402.online/pass?lang=en" style="color:#00f0ff;">Manage my pass</a></p>'
            . '</div></body></html>';
    }

    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>Seu Session Pass Grid402</title></head>'
        . '<body style="font-family:sans-serif;background:#0a0e17;color:#e5e7eb;padding:24px;">'
        . '<div style="max-width:600px;margin:0 auto;">'
        . '<h1 style="color:#00f0ff;">Seu Session Pass Grid402 esta pronto</h1>'
        . '<p>Ola {{customer_name}},</p>'
        . '<p>Seu pagamento de <strong>{{amount_display}}</strong> foi confirmado.</p>'
        . '<div style="background:#111827;border:1px solid #00f0ff;border-radius:8px;padding:12px;font-family:monospace;color:#00f0ff;word-break:break-all;">{{pass_token}}</div>'
        . '<p><strong>Creditos:</strong> {{credits_total}} | <strong>Plano:</strong> {{tier}} | <strong>Expira em:</strong> {{expires_at}}</p>'
        . '<p><a href="https://grid402.online/pass" style="color:#00f0ff;">Gerenciar meu pass</a></p>'
        . '</div></body></html>';
}

/**
 * Interpola os placeholders do template de Session Pass com escape HTML obrigatorio.
 *
 * @param array<string, mixed> $vars
 */
function grid402_mailer_render_session_pass_html(array $vars, ?string $template = null): string {
    $normLang = grid402_mailer_normalize_lang(isset($vars['lang']) ? (string) $vars['lang'] : 'pt-BR');
    $tpl = ($template !== null && $template !== '') ? $template : grid402_mailer_load_session_pass_template($normLang);

    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

    $customerName = trim((string) ($vars['customer_name'] ?? ''));
    if ($customerName === '') {
        $customerName = $normLang === 'en' ? 'Customer' : 'Cliente';
    }

    $replacements = [
        '{{customer_name}}' => $escape($customerName),
        '{{amount_display}}' => $escape((string) ($vars['amount_display'] ?? '')),
        '{{pass_token}}' => $escape((string) ($vars['pass_token'] ?? '')),
        '{{credits_total}}' => $escape((string) ($vars['credits_total'] ?? '')),
        '{{tier}}' => $escape((string) ($vars['tier'] ?? '')),
        '{{expires_at}}' => $escape((string) ($vars['expires_at'] ?? '')),
    ];

    return strtr($tpl, $replacements);
}

/**
 * Executa requisicao HTTP POST para a Resend API com timeout rigoroso (3s connect / 5s total).
 * Suporta injecao de transport para testes:
 *   function(string $url, array $headers, string $body): array { return ['http_code' => int, 'error' => string]; }
 *
 * @return array{status: string, sent: bool, http_code?: int}
 */
function grid402_mailer_send_resend(string $to, string $subject, string $html, ?callable $transport = null): array {
    $cfg = grid402_mailer_config();
    if ($cfg['api_key'] === '') {
        return ['status' => 'skipped_unconfigured', 'sent' => false];
    }

    $cleanTo = trim($to);
    if (!grid402_mailer_is_deliverable_email($cleanTo)) {
        return ['status' => 'skipped_no_email', 'sent' => false];
    }

    $payload = [
        'from' => $cfg['from'],
        'to' => [$cleanTo],
        'subject' => $subject,
        'html' => $html,
    ];

    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($body) || $body === '') {
        return ['status' => 'failed', 'sent' => false];
    }

    $headers = [
        'Authorization: Bearer ' . $cfg['api_key'],
        'Content-Type: application/json',
        'Accept: application/json',
    ];

    $activeTransport = $transport;
    if ($activeTransport === null && is_callable($GLOBALS['grid402_mailer_transport'] ?? null)) {
        $activeTransport = $GLOBALS['grid402_mailer_transport'];
    }

    try {
        if ($activeTransport !== null) {
            $resp = $activeTransport($cfg['endpoint'], $headers, $body);
            $httpCode = is_array($resp) ? (int) ($resp['http_code'] ?? 0) : 0;
            $err = is_array($resp) ? trim((string) ($resp['error'] ?? '')) : 'invalid_transport_response';
        } else {
            if (!function_exists('curl_init')) {
                return ['status' => 'failed', 'sent' => false];
            }

            $sslVerify = defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true;
            $ch = @curl_init($cfg['endpoint']);
            if ($ch === false) {
                return ['status' => 'failed', 'sent' => false];
            }

            @curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_USERAGENT => 'Grid402-Mailer/1.0',
                CURLOPT_SSL_VERIFYPEER => $sslVerify,
                CURLOPT_SSL_VERIFYHOST => $sslVerify ? 2 : 0,
            ]);

            $raw = @curl_exec($ch);
            $httpCode = (int) @curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = trim((string) @curl_error($ch));
            @curl_close($ch);

            if ($raw === false && $err === '') {
                $err = 'curl_exec_failed';
            }
        }

        if ($err === '' && $httpCode >= 200 && $httpCode < 300) {
            return [
                'status' => 'sent',
                'sent' => true,
                'http_code' => $httpCode,
            ];
        }

        return [
            'status' => 'failed',
            'sent' => false,
            'http_code' => $httpCode,
        ];
    } catch (\Throwable $e) {
        // Fail-safe e Zero-PII: nunca propaga excecao nem expoe e-mail/API key
        return ['status' => 'failed', 'sent' => false];
    }
}

/**
 * Envia e-mail transacional de entrega/renovacao de Session Pass.
 *
 * @param array<string, mixed> $vars Placeholders: customer_name, amount_display, pass_token, credits_total, tier, expires_at, lang ('pt-BR' | 'en')
 * @return array{status: string, sent: bool, http_code?: int}
 */
function grid402_mailer_send_session_pass(string $to, array $vars, ?callable $transport = null): array {
    $cfg = grid402_mailer_config();
    if ($cfg['api_key'] === '') {
        return ['status' => 'skipped_unconfigured', 'sent' => false];
    }

    if (!grid402_mailer_is_deliverable_email($to)) {
        return ['status' => 'skipped_no_email', 'sent' => false];
    }

    $normLang = grid402_mailer_normalize_lang(isset($vars['lang']) ? (string) $vars['lang'] : 'pt-BR');
    $html = grid402_mailer_render_session_pass_html($vars);
    if ($normLang === 'en') {
        $safeTier = preg_replace('/[\r\n]+/', ' ', trim((string) ($vars['tier'] ?? ''))) ?? '';
        $subject = $safeTier !== ''
            ? ('Your Grid402 Session Pass is ready — ' . $safeTier)
            : 'Your Grid402 Session Pass is ready';
    } else {
        $subject = 'Seu Session Pass Grid402 esta pronto';
    }

    return grid402_mailer_send_resend($to, $subject, $html, $transport);
}
