<?php
/**
 * Grid402 - Testes do Passo 3 (Vitrine M2M EUA + ERC-6492 x402 + Higiene de Probes Sinteticos)
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_x402_exact.php';
$tmpDir = t_bootstrap('settle');

require_once __DIR__ . '/../public_html/logger.php';
require_once __DIR__ . '/../public_html/metrics.php';
require_once __DIR__ . '/../public_html/facilitator.php';

$passed = 0;
$failed = 0;

function p3_assert(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Manifestos M2M anunciam Stripe USD e Flagship Compliance/KYB
$llms = (string) file_get_contents(__DIR__ . '/../public_html/llms.txt');
$llmsFull = (string) file_get_contents(__DIR__ . '/../public_html/llms-full.txt');
p3_assert(
    str_contains($llms, 'Stripe USD')
    && str_contains($llms, '$5.00 USD')
    && str_contains($llms, '$15.00/mo')
    && str_contains($llms, '$49.00/mo')
    && str_contains($llms, 'stripe-usd-section')
    && str_contains($llms, 'Flagship Compliance and KYB Suite'),
    '1a. llms.txt anuncia Stripe USD ($5/$15/$49) e Flagship Compliance and KYB Suite'
);
p3_assert(
    str_contains($llmsFull, 'Stripe USD')
    && str_contains($llmsFull, 'starter_usd')
    && str_contains($llmsFull, '$5.00 USD'),
    '1b. llms-full.txt anuncia Stripe USD com link starter_usd'
);

$pricing = json_decode((string) file_get_contents(__DIR__ . '/../public_html/pricing.json'), true);
$pricingIds = is_array($pricing) ? array_column($pricing['products'] ?? [], 'id') : [];
p3_assert(
    is_array($pricing)
    && isset($pricing['payment']['stripeUsdCheckout']['starter_usd'])
    && in_array('stripe-starter-usd', $pricingIds, true)
    && in_array('stripe-pro-monthly-usd', $pricingIds, true)
    && in_array('stripe-fleet-monthly-usd', $pricingIds, true),
    '1c. pricing.json valido com stripeUsdCheckout e produtos Stripe USD'
);

$aiAgent = json_decode((string) file_get_contents(__DIR__ . '/../public_html/.well-known/ai-agent.json'), true);
$aiAgentIds = is_array($aiAgent) ? array_column($aiAgent['pricing']['products'] ?? [], 'id') : [];
p3_assert(
    is_array($aiAgent)
    && str_contains((string) ($aiAgent['auth']['note'] ?? ''), 'stripe-usd-section')
    && in_array('stripe-starter-usd', $aiAgentIds, true)
    && in_array('stripe-pro-monthly-usd', $aiAgentIds, true)
    && in_array('stripe-fleet-monthly-usd', $aiAgentIds, true),
    '1d. ai-agent.json valido com Stripe USD em auth.note e pricing.products'
);

$agentCard = json_decode((string) file_get_contents(__DIR__ . '/../public_html/.well-known/agent-card.json'), true);
p3_assert(
    is_array($agentCard)
    && str_contains((string) ($agentCard['description'] ?? ''), 'Stripe USD')
    && ($agentCard['endpoints']['sessionPassUsd'] ?? '') === 'https://grid402.online/pass?lang=en#stripe-usd-section',
    '1e. agent-card.json valido com Stripe USD e endpoint sessionPassUsd'
);

// 2. Suporte a assinatura longa ERC-6492 sem 0x (> 512 hex chars) em facilitator.php
$longErc6492Sig = str_repeat('ab', 350); // 700 hex chars sem prefixo 0x
$erc6492Payload = [
    'x402Version' => 2,
    'accepted' => [
        'scheme' => 'exact',
        'network' => 'eip155:8453',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'amount' => '5000',
        'payTo' => GRID402_WALLET_ADDRESS,
    ],
    'payload' => [
        'signature' => $longErc6492Sig,
        'authorization' => [
            'from' => '0x1234567890abcdef1234567890abcdef12345678',
            'to' => GRID402_WALLET_ADDRESS,
            'value' => '5000',
            'validAfter' => (string) (time() - 60),
            'validBefore' => (string) (time() + 300),
            'nonce' => '0x' . str_repeat('12', 32),
        ],
    ],
];
$decodedLong = grid402_decode_x402_payload(base64_encode((string) json_encode($erc6492Payload)));
p3_assert(
    !empty($decodedLong['ok']) && ($decodedLong['raw']['payload']['signature'] ?? '') === ('0x' . $longErc6492Sig),
    '2a. facilitator.php aceita assinatura longa ERC-6492 (700 hex chars sem 0x) e normaliza prefixo 0x'
);

$badSigPayload = $erc6492Payload;
$badSigPayload['payload']['signature'] = 'not-a-valid-hex-sig';
$decodedBad = grid402_decode_x402_payload(base64_encode((string) json_encode($badSigPayload)));
p3_assert(
    empty($decodedBad['ok']) && str_contains((string) ($decodedBad['error'] ?? ''), 'payload.signature'),
    '2b. facilitator.php continua rejeitando payload.signature invalido'
);

// 3. Classificacao de probes sinteticos (x402lint, Sipiteno-x402-preflight, ElizaOS) vs pagador real
p3_assert(
    grid402_is_synthetic_probe_failure('PaymentFailed', 'hdr=x-payment | ua=x402lint/0.1') === true
    && grid402_is_synthetic_probe_failure('Payload x402 sem "payload.signature" valido (hex).', 'hdr=x-payment | ua=Sipiteno-x402-preflight/0.1') === true
    && grid402_is_synthetic_probe_failure('PaymentFailed', '', 'Grid402-ElizaOS-Plugin/1.1.0') === true
    && grid402_is_synthetic_probe_failure('Underpaid', 'hdr=x-payment | ua=curl/8.5.0', 'curl/8.5.0') === false,
    '3a. grid402_is_synthetic_probe_failure separa scanners/probes conhecidos de falhas reais'
);

// 4. metrics.php e admin.php registram compliance_probe sem poluir invalid_proof/payment_rejected
grid402_record_telemetry('ofac', 400, false, null, null, 0.02, null, ['failure_category' => 'compliance_probe']);
$m = grid402_get_metrics();
p3_assert(
    (int) ($m['failure_categories']['compliance_probe'] ?? 0) === 1
    && (int) ($m['failure_categories']['invalid_proof'] ?? 0) === 0
    && (int) ($m['failure_categories']['payment_rejected'] ?? 0) === 0,
    '4a. metrics.php contabiliza compliance_probe separadamente sem inflar invalid_proof/payment_rejected'
);

$adminSrc = (string) file_get_contents(__DIR__ . '/../public_html/admin.php');
p3_assert(
    str_contains($adminSrc, "'compliance_probe' => 'Probes de conformidade (x402lint/preflight)'"),
    '4b. admin.php expoe label de compliance_probe em $failureCategoryLabels'
);

// Limpeza
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir);

echo "\nResultado: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
