<?php
/**
 * Grid402 - Assinaturas Mensais Recorrentes BRL via Mercado Pago Preapproval
 *
 * Planos mensais cumulativos (creditos somados e validade estendida no mesmo Session Pass):
 * - pro_monthly: R$ 29,00/mes -> 1.500 creditos/mes
 * - fleet_monthly: R$ 99,00/mes -> 6.000 creditos/mes
 *
 * Zero-DB (JSON + flock(LOCK_EX) em mp_subscriptions.json) e Zero-PII
 * (armazena apenas payer_email_hash HMAC e payer_email_masked, nunca e-mail completo).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/metrics.php';
require_once dirname(__DIR__) . '/growth.php';
if (is_file(dirname(__DIR__) . '/logger.php')) {
    require_once dirname(__DIR__) . '/logger.php';
}
require_once __DIR__ . '/pass.php';
require_once __DIR__ . '/mercadopago.php';
if (is_file(__DIR__ . '/mailer.php')) {
    require_once __DIR__ . '/mailer.php';
}

/**
 * Tabela oficial de planos mensais recorrentes em BRL.
 */
function grid402_mp_subscription_plans(): array {
    return [
        'pro_monthly' => [
            'plan' => 'pro_monthly',
            'label' => 'Pro Mensal (Recorrente)',
            'amount_brl' => 29.00,
            'credits_per_cycle' => 1500,
            'extend_days' => 45,
            'raw_usdc_units' => 7500000,
        ],
        'fleet_monthly' => [
            'plan' => 'fleet_monthly',
            'label' => 'Fleet Mensal (Recorrente)',
            'amount_brl' => 99.00,
            'credits_per_cycle' => 6000,
            'extend_days' => 45,
            'raw_usdc_units' => 30000000,
        ],
    ];
}

function grid402_mp_subscriptions_file(): string {
    if (defined('GRID402_FILE_MP_SUBSCRIPTIONS')) {
        return GRID402_FILE_MP_SUBSCRIPTIONS;
    }
    $dir = defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : (dirname(__DIR__) . '/private_data');
    return $dir . '/mp_subscriptions.json';
}

function grid402_mp_with_subscriptions(callable $callback): mixed {
    $file = grid402_mp_subscriptions_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $fp = fopen($file, 'c+');
    if (!$fp) {
        return null;
    }

    $result = null;
    if (flock($fp, LOCK_EX)) {
        $store = grid402_read_locked_json($fp, []);
        if (!isset($store['subscriptions']) || !is_array($store['subscriptions'])) {
            $store['subscriptions'] = [];
        }
        if (!isset($store['processed_payments']) || !is_array($store['processed_payments'])) {
            $store['processed_payments'] = [];
        }
        if (!isset($store['mp_index']) || !is_array($store['mp_index'])) {
            $store['mp_index'] = [];
        }

        [$result, $dirty] = $callback($store);

        if ($dirty) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($fp);
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
    return $result;
}

function grid402_mp_sub_hash_email(string $email): string {
    $norm = strtolower(trim($email));
    return hash_hmac('sha256', $norm, grid402_pass_secret());
}

function grid402_mp_sub_mask_email(string $email): string {
    $norm = strtolower(trim($email));
    if (!str_contains($norm, '@')) {
        return '***';
    }
    [$local, $domain] = explode('@', $norm, 2);
    $prefix = substr($local, 0, min(2, strlen($local)));
    return $prefix . '***@' . $domain;
}

/**
 * Cria assinatura mensal Preapproval no Mercado Pago (ou em sandbox) vinculada a um token existente ou novo.
 */
function grid402_mp_sub_create(string $plan, string $email, string $topupToken = ''): array {
    $plans = grid402_mp_subscription_plans();
    $planKey = strtolower(trim($plan));
    if (!isset($plans[$planKey])) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidSubscriptionPlan',
            'message' => 'Plano de assinatura invalido. Escolha pro_monthly ou fleet_monthly.',
        ];
    }
    $planCfg = $plans[$planKey];

    $cleanEmail = filter_var(trim($email), FILTER_VALIDATE_EMAIL);
    if ($cleanEmail === false || str_ends_with(strtolower($cleanEmail), '@grid402.online')) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidPayerEmail',
            'message' => 'Informe um e-mail valido do pagador para criar a assinatura mensal.',
        ];
    }

    $topupCheck = grid402_mp_validate_topup_token($topupToken);
    if (empty($topupCheck['valid'])) {
        return [
            'ok' => false,
            'code' => (int) ($topupCheck['code'] ?? 400),
            'error' => (string) ($topupCheck['error'] ?? 'InvalidTopupToken'),
            'message' => (string) ($topupCheck['message'] ?? 'Token para vinculacao da assinatura e invalido.'),
        ];
    }
    $linkedToken = (string) ($topupCheck['token'] ?? '');
    $linkedPassId = $linkedToken !== '' ? grid402_pass_verify_token_format($linkedToken) : null;

    $sandbox = grid402_mp_is_sandbox();
    $hasTransport = is_callable($GLOBALS['grid402_mp_http_transport'] ?? null);
    if (!$sandbox && !$hasTransport && grid402_mp_access_token() === '') {
        return [
            'ok' => false,
            'code' => 503,
            'error' => 'MercadoPagoNotConfigured',
            'message' => 'Assinatura em BRL (Mercado Pago) ainda nao configurada neste servidor.',
        ];
    }

    $subId = 'sub_g402_' . bin2hex(random_bytes(8));
    $domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
    $backUrl = $domain . '/pass?mp_sub=' . urlencode($subId);
    $now = time();

    if ($sandbox && !$hasTransport) {
        $mpPreapprovalId = 'sbx_pre_' . bin2hex(random_bytes(5));
        $initPoint = $backUrl . '&sandbox_sub=1';
    } else {
        $payload = [
            'reason' => 'Grid402 ' . $planCfg['label'] . ' (' . number_format($planCfg['credits_per_cycle'], 0, '', '.') . ' cr/mes)',
            'external_reference' => $subId,
            'payer_email' => $cleanEmail,
            'back_url' => $backUrl,
            'notification_url' => $domain . '/api/v1/pass/mp-webhook?source_news=webhooks',
            'auto_recurring' => [
                'frequency' => 1,
                'frequency_type' => 'months',
                'transaction_amount' => (float) $planCfg['amount_brl'],
                'currency_id' => 'BRL',
            ],
            'status' => 'pending',
        ];
        $resp = grid402_mp_http('POST', '/preapproval', $payload, $subId);
        if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['data']['id'])) {
            $detail = grid402_mp_sanitize_error_detail($resp, 'Erro ao criar assinatura recorrente no Mercado Pago.');
            grid402_mp_log_gateway_error('create_subscription', $detail, 502);
            return ['ok' => false, 'code' => 502, 'error' => 'MercadoPagoGatewayError', 'message' => $detail, 'error_detail' => $detail];
        }
        $mpPreapprovalId = (string) $resp['data']['id'];
        $initPoint = (string) ($sandbox
            ? ($resp['data']['sandbox_init_point'] ?? $resp['data']['init_point'] ?? $backUrl)
            : ($resp['data']['init_point'] ?? $resp['data']['sandbox_init_point'] ?? $backUrl));
    }

    $record = [
        'subscription_id' => $subId,
        'mp_preapproval_id' => $mpPreapprovalId,
        'plan' => $planCfg['plan'],
        'label' => $planCfg['label'],
        'amount_brl' => (float) $planCfg['amount_brl'],
        'credits_per_cycle' => (int) $planCfg['credits_per_cycle'],
        'extend_days' => (int) $planCfg['extend_days'],
        'raw_usdc_units' => (int) $planCfg['raw_usdc_units'],
        'status' => 'pending',
        'pass_token' => ($linkedToken !== '' ? $linkedToken : null),
        'pass_token_id' => $linkedPassId,
        'payer_email_hash' => grid402_mp_sub_hash_email($cleanEmail),
        'payer_email_masked' => grid402_mp_sub_mask_email($cleanEmail),
        'cycles_paid' => 0,
        'last_payment_at' => null,
        'email_status' => null,
        'last_email_cycle' => 0,
        'email_sent_at' => null,
        'init_point' => $initPoint,
        'sandbox' => $sandbox,
        'created_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
    ];

    grid402_mp_with_subscriptions(static function (array &$store) use ($subId, $mpPreapprovalId, $record): array {
        $store['subscriptions'][$subId] = $record;
        if ($mpPreapprovalId !== '') {
            $store['mp_index'][$mpPreapprovalId] = $subId;
        }
        return [true, true];
    });

    return [
        'ok' => true,
        'code' => 200,
        'subscription_id' => $subId,
        'mp_preapproval_id' => $mpPreapprovalId,
        'plan' => $planCfg['plan'],
        'label' => $planCfg['label'],
        'amount_brl' => (float) $planCfg['amount_brl'],
        'credits_per_cycle' => (int) $planCfg['credits_per_cycle'],
        'status' => 'pending',
        'init_point' => $initPoint,
        'sandbox' => $sandbox,
        'linked_topup_token' => ($linkedToken !== '' ? $linkedToken : null),
    ];
}

/**
 * Aplica um ciclo pago de assinatura mensal de forma estritamente idempotente e cumulativa.
 */
function grid402_mp_sub_apply_paid_cycle(string $subscriptionId, string $paymentRef, float $paidAmount, bool $isSandbox = false, ?string $payerEmail = null, ?string $customerName = null): array {
    $cleanSubId = trim($subscriptionId);
    $cleanPayRef = trim($paymentRef);
    if ($cleanSubId === '' || $cleanPayRef === '') {
        return ['ok' => false, 'code' => 400, 'error' => 'InvalidSubscriptionCycle', 'message' => 'Identificador de assinatura ou pagamento ausente.'];
    }

    $precheck = grid402_mp_with_subscriptions(static function (array &$store) use ($cleanSubId, $cleanPayRef, $paidAmount): array {
        if (!isset($store['subscriptions'][$cleanSubId]) || !is_array($store['subscriptions'][$cleanSubId])) {
            return [['done' => true, 'response' => ['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Assinatura nao encontrada.']], false];
        }
        $sub = $store['subscriptions'][$cleanSubId];

        $mpPreId = trim((string) ($sub['mp_preapproval_id'] ?? ''));
        $initKey = $mpPreId !== '' ? ('preapproval_init_' . $mpPreId) : '';
        $cyclesPaidNow = (int) ($sub['cycles_paid'] ?? 0);

        $isUnboundCycle1Payment = false;
        if ($initKey !== ''
            && $cleanPayRef !== $initKey
            && !str_starts_with($cleanPayRef, 'preapproval_init_')
            && !str_starts_with($cleanPayRef, 'sbx_cycle_')
            && isset($store['processed_payments'][$initKey])
            && empty($sub['first_cycle_payment_bound'])
            && $cyclesPaidNow === 1
        ) {
            $initTsRaw = (string) ($store['processed_payments'][$initKey]['ts'] ?? $sub['last_payment_at'] ?? '');
            $initEpoch = $initTsRaw !== '' ? strtotime($initTsRaw) : false;
            // O 1o authorized_payment do MP chega logo apos a autorizacao; renovacao mensal ocorre ~30 dias depois.
            $withinCycle1Window = ($initEpoch === false) || (abs(time() - $initEpoch) < (20 * 86400));
            if ($withinCycle1Window) {
                $isUnboundCycle1Payment = true;
            }
        }

        $isLatePreapprovalInit = str_starts_with($cleanPayRef, 'preapproval_init_') && $cyclesPaidNow >= 1;

        if (isset($store['processed_payments'][$cleanPayRef]) || $isUnboundCycle1Payment || $isLatePreapprovalInit) {
            $dirtyBind = false;
            if ($isUnboundCycle1Payment) {
                $store['subscriptions'][$cleanSubId]['first_cycle_payment_bound'] = $cleanPayRef;
                $store['processed_payments'][$cleanPayRef] = $store['processed_payments'][$initKey];
                $dirtyBind = true;
            } elseif ($isLatePreapprovalInit && !isset($store['processed_payments'][$cleanPayRef])) {
                $store['processed_payments'][$cleanPayRef] = [
                    'subscription_id' => $cleanSubId,
                    'credited' => (int) ($sub['credits_per_cycle'] ?? 0),
                    'ts' => (string) ($sub['last_payment_at'] ?? gmdate('Y-m-d\TH:i:s\Z')),
                    'bound_to_existing_cycle1' => true,
                ];
                $dirtyBind = true;
            }
            $prev = $store['processed_payments'][$cleanPayRef] ?? ($initKey !== '' ? ($store['processed_payments'][$initKey] ?? []) : []);
            return [['done' => true, 'response' => [
                'ok' => true,
                'code' => 200,
                'idempotent' => true,
                'subscription_id' => $cleanSubId,
                'status' => (string) ($sub['status'] ?? 'active'),
                'plan' => (string) ($sub['plan'] ?? ''),
                'pass_token' => $sub['pass_token'] ?? null,
                'credits_added' => (int) ($prev['credited'] ?? $sub['credits_per_cycle'] ?? 0),
                'cycles_paid' => (int) ($sub['cycles_paid'] ?? 1),
                'sandbox' => (bool) ($sub['sandbox'] ?? false),
            ]], $dirtyBind];
        }

        $subStatus = strtolower((string) ($sub['status'] ?? 'pending'));
        if (in_array($subStatus, ['cancelled', 'paused'], true)) {
            return [['done' => true, 'response' => [
                'ok' => false,
                'code' => 409,
                'error' => 'SubscriptionNotActive',
                'message' => "Assinatura esta '{$subStatus}' e nao pode receber novos creditos.",
            ]], false];
        }

        $expectedBrl = (float) ($sub['amount_brl'] ?? 0);
        if ($expectedBrl <= 0.0 || $paidAmount <= 0.0 || ($paidAmount + 0.01) < $expectedBrl) {
            return [['done' => true, 'response' => [
                'ok' => false,
                'code' => 402,
                'error' => 'InsufficientAmount',
                'message' => 'Valor pago inferior ao valor mensal do plano.',
            ]], false];
        }

        return [['done' => false, 'sub' => $sub], false];
    });

    if (!is_array($precheck)) {
        return ['ok' => false, 'code' => 500, 'error' => 'StorageError', 'message' => 'Falha ao acessar armazenamento de assinaturas.'];
    }
    if (!empty($precheck['done'])) {
        return $precheck['response'];
    }

    $subSnapshot = $precheck['sub'];
    $credits = max(1, (int) ($subSnapshot['credits_per_cycle'] ?? 1500));
    $extendDays = max(30, (int) ($subSnapshot['extend_days'] ?? 45));
    $existingToken = trim((string) ($subSnapshot['pass_token'] ?? ''));
    $rawUsdc = (int) ($subSnapshot['raw_usdc_units'] ?? ($credits * 5000));
    $subSandbox = $isSandbox || !empty($subSnapshot['sandbox']);

    if ($existingToken !== '') {
        $topupRes = grid402_topup_session_pass(
            $existingToken,
            $credits,
            $extendDays,
            'mp_sub_' . $cleanPayRef,
            ['source' => 'mp_subscription', 'outcome' => 'subscription_renewal']
        );
        if (empty($topupRes['ok']) || empty($topupRes['pass_token'])) {
            return [
                'ok' => false,
                'code' => (int) ($topupRes['code'] ?? 500),
                'error' => (string) ($topupRes['error'] ?? 'SubscriptionTopupFailed'),
                'message' => (string) ($topupRes['message'] ?? 'Falha ao creditar renovacao no Session Pass.'),
            ];
        }
        $targetToken = (string) $topupRes['pass_token'];
        $creditsRemaining = (int) ($topupRes['credits_remaining'] ?? $credits);
        $creditsTotal = (int) ($topupRes['credits_total'] ?? $credits);
        $expiresAt = (string) ($topupRes['expires_at'] ?? '');
    } else {
        $repo = grid402_pass_repository();
        if (method_exists($repo, 'issueExactPass')) {
            $issued = $repo->issueExactPass(
                'mp_sub_init_' . $cleanSubId,
                $credits,
                $extendDays,
                (string) ($subSnapshot['plan'] ?? 'pro_monthly'),
                $rawUsdc / 1000000.0,
                $subSandbox
            );
        } else {
            $issued = grid402_issue_session_pass('mp_sub_init_' . $cleanSubId, $rawUsdc, $subSandbox);
        }
        if (empty($issued['pass_token'])) {
            return ['ok' => false, 'code' => 500, 'error' => 'PassIssuanceFailed', 'message' => 'Falha ao emitir Session Pass da assinatura.'];
        }
        $targetToken = (string) $issued['pass_token'];
        $creditsRemaining = (int) ($issued['credits_remaining'] ?? $credits);
        $creditsTotal = (int) ($issued['credits_total'] ?? $credits);
        $expiresAt = (string) ($issued['expires_at'] ?? '');

        $repo->recordStatementEvent($targetToken, [
            'ts_epoch' => time(),
            'endpoint' => 'mp_subscription',
            'credits_debited' => 0,
            'credits_credited' => $credits,
            'credits_after' => $creditsRemaining,
            'http_status' => 200,
            'outcome' => 'subscription_renewal',
        ]);
    }

    $targetPassId = grid402_pass_verify_token_format($targetToken);

    $saved = grid402_mp_with_subscriptions(static function (array &$store) use ($cleanSubId, $cleanPayRef, $targetToken, $targetPassId, $credits, $subSandbox): array {
        if (!isset($store['subscriptions'][$cleanSubId]) || !is_array($store['subscriptions'][$cleanSubId])) {
            return [['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Assinatura nao encontrada.'], false];
        }
        if (isset($store['processed_payments'][$cleanPayRef])) {
            $subNow = $store['subscriptions'][$cleanSubId];
            return [[
                'ok' => true,
                'code' => 200,
                'idempotent' => true,
                'subscription_id' => $cleanSubId,
                'status' => (string) ($subNow['status'] ?? 'active'),
                'plan' => (string) ($subNow['plan'] ?? ''),
                'pass_token' => $subNow['pass_token'] ?? $targetToken,
                'credits_added' => $credits,
                'cycles_paid' => (int) ($subNow['cycles_paid'] ?? 1),
                'sandbox' => $subSandbox,
            ], false];
        }

        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $newCycles = (int) ($store['subscriptions'][$cleanSubId]['cycles_paid'] ?? 0) + 1;
        $store['subscriptions'][$cleanSubId]['status'] = 'active';
        $store['subscriptions'][$cleanSubId]['pass_token'] = $targetToken;
        $store['subscriptions'][$cleanSubId]['pass_token_id'] = $targetPassId;
        $store['subscriptions'][$cleanSubId]['cycles_paid'] = $newCycles;
        if ($newCycles === 1 && !str_starts_with($cleanPayRef, 'preapproval_init_') && empty($store['subscriptions'][$cleanSubId]['first_cycle_payment_bound'])) {
            $store['subscriptions'][$cleanSubId]['first_cycle_payment_bound'] = $cleanPayRef;
        }
        $store['subscriptions'][$cleanSubId]['last_payment_at'] = $nowIso;
        $store['subscriptions'][$cleanSubId]['updated_at'] = $nowIso;
        $store['processed_payments'][$cleanPayRef] = [
            'subscription_id' => $cleanSubId,
            'credited' => $credits,
            'ts' => $nowIso,
        ];

        return [[
            'ok' => true,
            'code' => 200,
            'idempotent' => false,
            'subscription_id' => $cleanSubId,
            'status' => 'active',
            'plan' => (string) ($store['subscriptions'][$cleanSubId]['plan'] ?? ''),
            'pass_token' => $targetToken,
            'credits_added' => $credits,
            'cycles_paid' => (int) $store['subscriptions'][$cleanSubId]['cycles_paid'],
            'sandbox' => $subSandbox,
        ], true];
    });

    if (!empty($saved['ok']) && empty($saved['idempotent'])) {
        $saved['credits_remaining'] = $creditsRemaining;
        $saved['credits_total'] = $creditsTotal;
        $saved['expires_at'] = $expiresAt;
        $usdcEquiv = $rawUsdc / 1000000.0;
        if (function_exists('grid402_record_telemetry')) {
            grid402_record_telemetry(
                'pass',
                200,
                !$subSandbox,
                'mp_sub_' . $cleanPayRef,
                null,
                $subSandbox ? 0.0 : $usdcEquiv,
                $subSandbox ? 'sandbox' : 'paid',
                ['payment_source' => $subSandbox ? 'sandbox' : 'mercadopago', 'country_code' => 'BR']
            );
        }
        if (function_exists('grid402_log_request')) {
            grid402_log_request([
                'service' => 'pass-subscription',
                'status' => 200,
                'payment_source' => $subSandbox ? 'sandbox' : 'mercadopago',
                'price_usdc' => $subSandbox ? '0.0000' : number_format($usdcEquiv, 4, '.', ''),
                'country_code' => 'BR',
                'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? 'POST'),
            ]);
            $saved['logged_paid_request'] = true;
        }
        if (!$subSandbox && function_exists('grid402_notify_telegram_purchase')) {
            grid402_notify_telegram_purchase(
                'subscription (' . ($saved['plan'] ?? 'pro_monthly') . ' ciclo #' . ($saved['cycles_paid'] ?? 1) . ')',
                $usdcEquiv,
                'mp_sub_' . $cleanPayRef,
                false,
                'base',
                'BR'
            );
        }

        // E-mail transacional idempotente por ciclo de assinatura (fail-safe e Zero-PII)
        $currentCycle = (int) ($saved['cycles_paid'] ?? 1);
        $lastEmailCycle = (int) ($subSnapshot['last_email_cycle'] ?? 0);
        if ($lastEmailCycle < $currentCycle && function_exists('grid402_mailer_send_session_pass')) {
            try {
                $recipientEmail = trim((string) ($payerEmail ?? ''));
                $amountBrl = (float) ($subSnapshot['amount_brl'] ?? $paidAmount);
                $expiresDisplay = $expiresAt !== ''
                    ? $expiresAt
                    : gmdate('Y-m-d\TH:i:s\Z', time() + ($extendDays * 86400));

                $mailRes = grid402_mailer_send_session_pass($recipientEmail, [
                    'customer_name' => trim((string) ($customerName ?? '')) !== '' ? trim((string) $customerName) : 'Cliente',
                    'amount_display' => 'R$ ' . number_format($amountBrl, 2, ',', '.'),
                    'pass_token' => $targetToken,
                    'credits_total' => (string) $creditsTotal,
                    'tier' => (string) ($subSnapshot['label'] ?? $subSnapshot['plan'] ?? 'Assinatura Mensal'),
                    'expires_at' => $expiresDisplay,
                ]);

                $mailStatus = (string) ($mailRes['status'] ?? 'failed');
                $mailSent = !empty($mailRes['sent']);
                $mailSentAt = $mailSent ? gmdate('Y-m-d\TH:i:s\Z') : null;

                grid402_mp_with_subscriptions(static function (array &$store) use ($cleanSubId, $cleanPayRef, $currentCycle, $mailStatus, $mailSent, $mailSentAt): array {
                    if (!isset($store['subscriptions'][$cleanSubId]) || !is_array($store['subscriptions'][$cleanSubId])) {
                        return [false, false];
                    }
                    if ((int) ($store['subscriptions'][$cleanSubId]['last_email_cycle'] ?? 0) >= $currentCycle) {
                        return [false, false];
                    }
                    $store['subscriptions'][$cleanSubId]['email_status'] = $mailStatus;
                    $store['subscriptions'][$cleanSubId]['last_email_status'] = $mailStatus;
                    if ($mailSent && $mailSentAt !== null) {
                        $store['subscriptions'][$cleanSubId]['last_email_cycle'] = $currentCycle;
                        $store['subscriptions'][$cleanSubId]['email_sent_at'] = $mailSentAt;
                    }
                    if (isset($store['processed_payments'][$cleanPayRef]) && is_array($store['processed_payments'][$cleanPayRef])) {
                        $store['processed_payments'][$cleanPayRef]['email_status'] = $mailStatus;
                    }
                    $store['subscriptions'][$cleanSubId]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
                    return [true, true];
                });

                $saved['email_status'] = $mailStatus;
                if ($mailSentAt !== null) {
                    $saved['email_sent_at'] = $mailSentAt;
                }
            } catch (\Throwable $e) {
                // Fail-safe: erro de e-mail nunca interrompe ativacao/renovacao da assinatura
                $saved['email_status'] = 'failed';
            }
        }
    }

    return $saved;
}

/**
 * Trata notificacoes de webhook de assinatura (subscription_preapproval e subscription_authorized_payment).
 */
function grid402_mp_sub_handle_webhook_event(string $topic, string $dataId, array $body = []): array {
    $normTopic = strtolower(trim($topic));
    if ($dataId === '') {
        return ['ok' => true, 'code' => 200, 'ignored' => true];
    }

    if (str_contains($normTopic, 'authorized_payment')) {
        $resp = grid402_mp_http('GET', '/authorized_payments/' . rawurlencode($dataId));
        if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['data'])) {
            $detail = grid402_mp_sanitize_error_detail($resp, 'Erro ao consultar authorized_payment no Mercado Pago.');
            grid402_mp_log_gateway_error('sync_authorized_payment', $detail, 502);
            return ['ok' => false, 'code' => 502, 'error' => 'MercadoPagoLookupFailed', 'message' => $detail];
        }
        $pay = $resp['data'];
        $payStatus = strtolower(trim((string) ($pay['status'] ?? '')));
        $payDetail = strtolower(trim((string) ($pay['payment']['status'] ?? '')));
        $preapprovalId = trim((string) ($pay['preapproval_id'] ?? ''));
        $extRef = trim((string) ($pay['external_reference'] ?? ''));

        $subId = grid402_mp_with_subscriptions(static function (array &$store) use ($extRef, $preapprovalId): array {
            if ($extRef !== '' && isset($store['subscriptions'][$extRef])) {
                return [$extRef, false];
            }
            if ($preapprovalId !== '' && isset($store['mp_index'][$preapprovalId])) {
                return [(string) $store['mp_index'][$preapprovalId], false];
            }
            return ['', false];
        });

        if (!is_string($subId) || $subId === '') {
            return ['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Assinatura correspondente nao encontrada.'];
        }

        if (in_array($payStatus, ['processed', 'approved', 'accredited'], true) || $payDetail === 'approved') {
            $payCurr = strtoupper(trim((string) ($pay['currency_id'] ?? $pay['payment']['currency_id'] ?? '')));
            if ($payCurr !== '' && $payCurr !== 'BRL') {
                return ['ok' => false, 'code' => 402, 'error' => 'CurrencyMismatch', 'message' => 'Moeda da assinatura diferente de BRL.'];
            }
            $expectedCol = function_exists('grid402_mp_expected_collector_id') ? grid402_mp_expected_collector_id() : '';
            if ($expectedCol !== '') {
                $actualCol = trim((string) ($pay['collector_id'] ?? $pay['payment']['collector_id'] ?? ''));
                if ($actualCol === '' || !hash_equals($expectedCol, $actualCol)) {
                    return ['ok' => false, 'code' => 403, 'error' => 'CollectorMismatch', 'message' => 'Conta recebedora (collector_id) divergente na assinatura.'];
                }
            }
            $amt = (float) ($pay['transaction_amount'] ?? $pay['payment']['transaction_amount'] ?? 0);
            $authId = (string) ($pay['id'] ?? $dataId);
            $isSbx = isset($pay['live_mode']) ? !$pay['live_mode'] : grid402_mp_is_sandbox();
            $payEmail = trim((string) ($pay['payer']['email'] ?? $pay['payment']['payer']['email'] ?? $pay['payer_email'] ?? ''));
            $payName = trim((string) ($pay['payer']['first_name'] ?? $pay['payment']['payer']['first_name'] ?? ''));
            return grid402_mp_sub_apply_paid_cycle(
                $subId,
                $authId,
                $amt,
                $isSbx,
                $payEmail !== '' ? $payEmail : null,
                $payName !== '' ? $payName : null
            );
        }

        return [
            'ok' => true,
            'code' => 200,
            'subscription_id' => $subId,
            'status' => $payStatus !== '' ? $payStatus : 'pending',
        ];
    }

    // subscription_preapproval / preapproval
    $resp = grid402_mp_http('GET', '/preapproval/' . rawurlencode($dataId));
    if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['data'])) {
        $detail = grid402_mp_sanitize_error_detail($resp, 'Erro ao consultar preapproval no Mercado Pago.');
        grid402_mp_log_gateway_error('sync_preapproval', $detail, 502);
        return ['ok' => false, 'code' => 502, 'error' => 'MercadoPagoLookupFailed', 'message' => $detail];
    }

    $pre = $resp['data'];
    $mpStatus = strtolower(trim((string) ($pre['status'] ?? 'pending')));
    $extRef = trim((string) ($pre['external_reference'] ?? ''));
    $preCurrency = strtoupper(trim((string) ($pre['auto_recurring']['currency_id'] ?? '')));
    $expectedPreCol = function_exists('grid402_mp_expected_collector_id') ? grid402_mp_expected_collector_id() : '';
    $actualPreCol = trim((string) ($pre['collector_id'] ?? ''));

    // Valida moeda e collector_id antes de persistir status active em mp_subscriptions.json
    $syncInfo = grid402_mp_with_subscriptions(static function (array &$store) use ($extRef, $dataId, $mpStatus, $preCurrency, $expectedPreCol, $actualPreCol): array {
        $subId = '';
        if ($extRef !== '' && isset($store['subscriptions'][$extRef])) {
            $subId = $extRef;
        } elseif (isset($store['mp_index'][$dataId])) {
            $subId = (string) $store['mp_index'][$dataId];
        }
        if ($subId === '') {
            return [null, false];
        }
        if ($preCurrency !== '' && $preCurrency !== 'BRL') {
            return [['_webhook_error' => ['ok' => false, 'code' => 402, 'error' => 'CurrencyMismatch', 'message' => 'Moeda do preapproval diferente de BRL.']], false];
        }
        if ($expectedPreCol !== '' && ($actualPreCol === '' || !hash_equals($expectedPreCol, $actualPreCol))) {
            return [['_webhook_error' => ['ok' => false, 'code' => 403, 'error' => 'CollectorMismatch', 'message' => 'Conta recebedora (collector_id) divergente no preapproval.']], false];
        }
        $mapped = match ($mpStatus) {
            'authorized' => 'active',
            'paused' => 'paused',
            'cancelled' => 'cancelled',
            default => 'pending',
        };
        $dirty = false;
        if (($store['subscriptions'][$subId]['status'] ?? '') !== $mapped) {
            $store['subscriptions'][$subId]['status'] = $mapped;
            $store['subscriptions'][$subId]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
            $dirty = true;
        }
        return [$store['subscriptions'][$subId], $dirty];
    });

    if (!is_array($syncInfo)) {
        return ['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Assinatura correspondente nao encontrada.'];
    }
    if (isset($syncInfo['_webhook_error'])) {
        return $syncInfo['_webhook_error'];
    }

    $chargedQty = (int) ($pre['summarized']['charged_quantity'] ?? 0);
    if ($mpStatus === 'authorized' && (int) ($syncInfo['cycles_paid'] ?? 0) === 0) {
        if ($chargedQty >= 1) {
            $amt = (float) ($pre['summarized']['last_charged_amount'] ?? $pre['auto_recurring']['transaction_amount'] ?? $syncInfo['amount_brl'] ?? 0);
            $preEmail = trim((string) ($pre['payer_email'] ?? $pre['payer']['email'] ?? ''));
            $preName = trim((string) ($pre['payer_first_name'] ?? $pre['payer']['first_name'] ?? ''));
            $isPreSbx = isset($pre['live_mode']) ? !$pre['live_mode'] : (!empty($syncInfo['sandbox']) || grid402_mp_is_sandbox());
            return grid402_mp_sub_apply_paid_cycle(
                (string) $syncInfo['subscription_id'],
                'preapproval_init_' . $dataId,
                $amt,
                $isPreSbx,
                $preEmail !== '' ? $preEmail : null,
                $preName !== '' ? $preName : null
            );
        }

        // Fallback quando MP autoriza o preapproval mas summarized.charged_quantity ainda retorna 0:
        // tenta localizar o 1o authorized_payment ja aprovado sem falhar caso o endpoint nao retorne resultados.
        $authSearch = grid402_mp_http('GET', '/authorized_payments/search?preapproval_id=' . rawurlencode($dataId));
        $authResults = is_array($authSearch['data']['results'] ?? null) ? $authSearch['data']['results'] : [];
        if ($authSearch['status'] >= 200 && $authSearch['status'] < 300 && !empty($authResults)) {
            foreach ($authResults as $cand) {
                if (!is_array($cand)) {
                    continue;
                }
                $cStatus = strtolower(trim((string) ($cand['status'] ?? '')));
                $cPayDetail = strtolower(trim((string) ($cand['payment']['status'] ?? '')));
                if (in_array($cStatus, ['processed', 'approved', 'accredited'], true) || $cPayDetail === 'approved') {
                    $cId = trim((string) ($cand['id'] ?? ''));
                    if ($cId === '') {
                        continue;
                    }
                    $cAmt = (float) ($cand['transaction_amount'] ?? $cand['payment']['transaction_amount'] ?? $syncInfo['amount_brl'] ?? 0);
                    $cSbx = isset($cand['live_mode']) ? !$cand['live_mode'] : (!empty($syncInfo['sandbox']) || grid402_mp_is_sandbox());
                    $cEmail = trim((string) ($cand['payer']['email'] ?? $cand['payment']['payer']['email'] ?? $pre['payer_email'] ?? ''));
                    $cName = trim((string) ($cand['payer']['first_name'] ?? $cand['payment']['payer']['first_name'] ?? $pre['payer_first_name'] ?? ''));
                    return grid402_mp_sub_apply_paid_cycle(
                        (string) $syncInfo['subscription_id'],
                        $cId,
                        $cAmt,
                        $cSbx,
                        $cEmail !== '' ? $cEmail : null,
                        $cName !== '' ? $cName : null
                    );
                }
            }
        }
    }

    return [
        'ok' => true,
        'code' => 200,
        'subscription_id' => (string) $syncInfo['subscription_id'],
        'status' => (string) $syncInfo['status'],
        'pass_token' => $syncInfo['pass_token'] ?? null,
    ];
}

/**
 * Consulta status atual da assinatura mensal.
 */
function grid402_mp_sub_get_status(string $subscriptionId): array {
    $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($subscriptionId));
    if ($cleanId === '') {
        return ['ok' => false, 'code' => 400, 'error' => 'MissingSubscriptionId', 'message' => 'Parametro subscription_id obrigatorio.'];
    }

    $sub = grid402_mp_with_subscriptions(static function (array &$store) use ($cleanId): array {
        return [$store['subscriptions'][$cleanId] ?? null, false];
    });
    if (!is_array($sub)) {
        return ['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Assinatura nao encontrada.'];
    }

    $hasTransport = is_callable($GLOBALS['grid402_mp_http_transport'] ?? null);
    $needsInitialCycleSync = (($sub['status'] ?? '') === 'pending')
        || (($sub['status'] ?? '') === 'active' && (int) ($sub['cycles_paid'] ?? 0) === 0);
    if ($needsInitialCycleSync && !empty($sub['mp_preapproval_id']) && ($hasTransport || empty($sub['sandbox']))) {
        $sync = grid402_mp_sub_handle_webhook_event('subscription_preapproval', (string) $sub['mp_preapproval_id'], []);
        if (!empty($sync['ok']) && !empty($sync['subscription_id'])) {
            $sub = grid402_mp_with_subscriptions(static function (array &$store) use ($cleanId): array {
                return [$store['subscriptions'][$cleanId] ?? null, false];
            }) ?? $sub;
        }
    }

    $creditsRemaining = null;
    $passToken = !empty($sub['pass_token']) ? (string) $sub['pass_token'] : null;
    if ($passToken !== null) {
        $passSt = grid402_get_session_pass_status($passToken);
        if (!empty($passSt['ok'])) {
            $creditsRemaining = (int) ($passSt['credits_remaining'] ?? 0);
        }
    }

    return [
        'ok' => true,
        'code' => 200,
        'subscription_id' => (string) $sub['subscription_id'],
        'plan' => (string) $sub['plan'],
        'label' => (string) ($sub['label'] ?? $sub['plan']),
        'amount_brl' => (float) ($sub['amount_brl'] ?? 0),
        'credits_per_cycle' => (int) ($sub['credits_per_cycle'] ?? 0),
        'status' => (string) ($sub['status'] ?? 'pending'),
        'cycles_paid' => (int) ($sub['cycles_paid'] ?? 0),
        'last_payment_at' => $sub['last_payment_at'] ?? null,
        'pass_token' => ($sub['status'] === 'active' || (int) ($sub['cycles_paid'] ?? 0) > 0) ? $passToken : null,
        'credits_remaining' => $creditsRemaining,
        'payer_email_masked' => (string) ($sub['payer_email_masked'] ?? '***'),
        'sandbox' => !empty($sub['sandbox']),
    ];
}

/**
 * Cancela assinatura mensal mediante prova de posse do pass_g402_... vinculado.
 */
function grid402_mp_sub_cancel(string $subscriptionId, string $passToken = '', string $payerEmail = ''): array {
    $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($subscriptionId));
    $cleanPass = strtolower(trim($passToken));
    $cleanEmail = strtolower(trim($payerEmail));
    if ($cleanId === '') {
        return ['ok' => false, 'code' => 400, 'error' => 'MissingSubscriptionId', 'message' => 'Parametro subscription_id obrigatorio.'];
    }
    $hasValidPassFormat = ($cleanPass !== '' && grid402_pass_verify_token_format($cleanPass) !== null);
    $hasValidEmailFormat = ($cleanEmail !== '' && filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) !== false);
    if (!$hasValidPassFormat && !$hasValidEmailFormat) {
        return ['ok' => false, 'code' => 403, 'error' => 'Forbidden', 'message' => 'Informe um token pass_g402_... valido ou o e-mail do titular para cancelar a assinatura.'];
    }

    $sub = grid402_mp_with_subscriptions(static function (array &$store) use ($cleanId): array {
        return [$store['subscriptions'][$cleanId] ?? null, false];
    });
    if (!is_array($sub)) {
        return ['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Assinatura nao encontrada.'];
    }

    $boundToken = strtolower(trim((string) ($sub['pass_token'] ?? '')));
    $boundEmailHash = strtolower(trim((string) ($sub['payer_email_hash'] ?? '')));
    $tokenMatches = ($hasValidPassFormat && $boundToken !== '' && hash_equals($boundToken, $cleanPass));
    $expectedEmailHash = $hasValidEmailFormat ? strtolower(grid402_mp_sub_hash_email($cleanEmail)) : '';
    $emailMatches = ($hasValidEmailFormat && $boundEmailHash !== '' && hash_equals($boundEmailHash, $expectedEmailHash));

    if (!$tokenMatches && !$emailMatches) {
        return ['ok' => false, 'code' => 403, 'error' => 'Forbidden', 'message' => 'O Session Pass ou e-mail informado nao corresponde ao titular desta assinatura.'];
    }

    $hasTransport = is_callable($GLOBALS['grid402_mp_http_transport'] ?? null);
    $mpPreId = trim((string) ($sub['mp_preapproval_id'] ?? ''));
    if ($mpPreId !== '' && ($hasTransport || empty($sub['sandbox']))) {
        $resp = grid402_mp_http('PUT', '/preapproval/' . rawurlencode($mpPreId), ['status' => 'cancelled']);
        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            $detail = grid402_mp_sanitize_error_detail($resp, 'Falha ao cancelar assinatura no Mercado Pago.');
            grid402_mp_log_gateway_error('cancel_subscription', $detail, 502);
            return ['ok' => false, 'code' => 502, 'error' => 'MercadoPagoGatewayError', 'message' => $detail];
        }
    }

    grid402_mp_with_subscriptions(static function (array &$store) use ($cleanId): array {
        if (isset($store['subscriptions'][$cleanId])) {
            $store['subscriptions'][$cleanId]['status'] = 'cancelled';
            $store['subscriptions'][$cleanId]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
            return [true, true];
        }
        return [false, false];
    });

    return [
        'ok' => true,
        'code' => 200,
        'subscription_id' => $cleanId,
        'status' => 'cancelled',
        'message' => 'Assinatura cancelada com sucesso. Os creditos ja acumulados permanecem validos ate o vencimento.',
    ];
}

/**
 * Simula aprovacao de ciclo de assinatura apenas quando GRID402_MP_SANDBOX=true.
 */
function grid402_mp_sub_sandbox_approve(string $subscriptionId): array {
    if (!grid402_mp_is_sandbox()) {
        return ['ok' => false, 'code' => 403, 'error' => 'SandboxDisabled', 'message' => 'Aprovacao simulada disponivel apenas com GRID402_MP_SANDBOX=true.'];
    }
    $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($subscriptionId));
    $sub = grid402_mp_with_subscriptions(static function (array &$store) use ($cleanId): array {
        return [$store['subscriptions'][$cleanId] ?? null, false];
    });
    if (!is_array($sub)) {
        return ['ok' => false, 'code' => 404, 'error' => 'SubscriptionNotFound', 'message' => 'Assinatura nao encontrada.'];
    }

    $nextCycle = (int) ($sub['cycles_paid'] ?? 0) + 1;
    return grid402_mp_sub_apply_paid_cycle(
        $cleanId,
        'sbx_cycle_' . $cleanId . '_' . $nextCycle,
        (float) ($sub['amount_brl'] ?? 29.0),
        true
    );
}

/**
 * Busca assinatura vinculada a um token para exibicao no /payment-dashboard (sem PII).
 */
function grid402_mp_sub_find_by_pass_token(string $passToken): ?array {
    $clean = strtolower(trim($passToken));
    if ($clean === '' || grid402_pass_verify_token_format($clean) === null) {
        return null;
    }
    $found = grid402_mp_with_subscriptions(static function (array &$store) use ($clean): array {
        $match = null;
        foreach (($store['subscriptions'] ?? []) as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            if (strtolower(trim((string) ($sub['pass_token'] ?? ''))) === $clean) {
                $match = [
                    'subscription_id' => (string) ($sub['subscription_id'] ?? ''),
                    'plan' => (string) ($sub['plan'] ?? ''),
                    'label' => (string) ($sub['label'] ?? ''),
                    'amount_brl' => (float) ($sub['amount_brl'] ?? 0),
                    'credits_per_cycle' => (int) ($sub['credits_per_cycle'] ?? 0),
                    'status' => (string) ($sub['status'] ?? 'pending'),
                    'cycles_paid' => (int) ($sub['cycles_paid'] ?? 0),
                    'last_payment_at' => $sub['last_payment_at'] ?? null,
                ];
                if ($match['status'] === 'active') {
                    break;
                }
            }
        }
        return [$match, false];
    });
    return is_array($found) ? $found : null;
}

/**
 * Retorna resumo sanitizado (Zero-PII) de assinaturas mensais e recargas para o cockpit /admin.
 */
function grid402_mp_sub_admin_stats(): array {
    $active = 0;
    $paused = 0;
    $cancelled = 0;
    $pending = 0;
    $mrrBrl = 0.0;
    $renewalsTotal = 0;

    $subFile = grid402_mp_subscriptions_file();
    if (is_file($subFile)) {
        $fp = @fopen($subFile, 'r');
        if ($fp && flock($fp, LOCK_SH)) {
            $store = grid402_read_locked_json($fp, []);
            flock($fp, LOCK_UN);
            fclose($fp);
            foreach (($store['subscriptions'] ?? []) as $sub) {
                if (!is_array($sub)) {
                    continue;
                }
                $st = strtolower((string) ($sub['status'] ?? 'pending'));
                $cycles = (int) ($sub['cycles_paid'] ?? 0);
                $renewalsTotal += $cycles;
                if ($st === 'active') {
                    $active++;
                    if (empty($sub['sandbox'])) {
                        $mrrBrl += (float) ($sub['amount_brl'] ?? 0);
                    }
                } elseif ($st === 'paused') {
                    $paused++;
                } elseif ($st === 'cancelled') {
                    $cancelled++;
                } else {
                    $pending++;
                }
            }
        } elseif ($fp) {
            fclose($fp);
        }
    }

    $topupsTotal = 0;
    $ordersFile = grid402_mp_orders_file();
    if (is_file($ordersFile)) {
        $fpOrd = @fopen($ordersFile, 'r');
        if ($fpOrd && flock($fpOrd, LOCK_SH)) {
            $ordStore = grid402_read_locked_json($fpOrd, []);
            flock($fpOrd, LOCK_UN);
            fclose($fpOrd);
            foreach (($ordStore['orders'] ?? []) as $ord) {
                if (is_array($ord) && !empty($ord['topup_applied']) && ($ord['status'] ?? '') === 'approved') {
                    $topupsTotal++;
                }
            }
        } elseif ($fpOrd) {
            fclose($fpOrd);
        }
    }

    return [
        'active_count' => $active,
        'paused_count' => $paused,
        'cancelled_count' => $cancelled,
        'pending_count' => $pending,
        'mrr_brl' => round($mrrBrl, 2),
        'renewals_total' => $renewalsTotal,
        'topups_total' => $topupsTotal,
    ];
}
