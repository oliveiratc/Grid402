<?php
/**
 * Grid402 // Helper Compartilhado de Recuperação Acionável (HTTP 402 e 429)
 *
 * Gera o objeto aditivo `recovery_options` reutilizado por `index.php` (REST)
 * e `mcp.php` (`/mcp`), sem alterar contratos existentes x402 v2 / `@x402/mcp`.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    exit('Acesso direto proibido.');
}

/**
 * Monta opções estruturadas de recuperação para falhas de pagamento (402/400)
 * e cota diária de Sandbox esgotada (429).
 *
 * @return array<string, mixed>
 */
function grid402_build_payment_recovery_options(
    string $service,
    int $rawCost,
    int $statusCode,
    string $category,
    string $reason = '',
    ?int $retryAfter = null
): array {
    $domain = defined('GRID402_CANONICAL_DOMAIN')
        ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/')
        : 'https://grid402.online';

    $catLower = strtolower(trim($category));
    $rsnLower = strtolower(trim($reason));
    $combined = $catLower . ' ' . $rsnLower;

    if ($statusCode === 429 || $catLower === 'sandbox_rate_limited') {
        $reasonCategory = 'sandbox_rate_limited';
    } elseif (
        $catLower === 'insufficient_funds'
        || str_contains($combined, 'insufficient_funds')
        || str_contains($combined, 'insufficient funds')
        || str_contains($combined, 'insufficient balance')
        || str_contains($combined, 'insufficient usdc')
        || str_contains($combined, 'balance is too low')
    ) {
        $reasonCategory = 'insufficient_funds';
    } elseif ($catLower === 'invalid_proof' || $statusCode === 400) {
        $reasonCategory = 'invalid_proof';
    } elseif ($catLower === 'payment_rejected' || $statusCode === 402) {
        $reasonCategory = 'payment_rejected';
    } else {
        $reasonCategory = 'other';
    }

    $solanaOn = (function_exists('grid402_is_solana_x402_enabled') && grid402_is_solana_x402_enabled())
        || (function_exists('grid402_is_solana_public_enabled') && grid402_is_solana_public_enabled());
    $chains = $solanaOn
        ? ['base', 'polygon', 'arbitrum', 'solana']
        : ['base', 'polygon', 'arbitrum'];
    $chainsLabel = implode('/', array_map('ucfirst', $chains));

    $priceUsdc = number_format(max(0, $rawCost) / 1e6, 4, '.', '');
    $credits = max(1, (int) ceil(max(0, $rawCost) / 5000));

    $rapidApiUrl = 'https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities';
    $microPixUrl = "{$domain}/pass?tier=micro&method=pix";
    $starterPixUrl = "{$domain}/pass?tier=starter&method=pix";
    $starterStripeUrl = "{$domain}/pass?tier=starter_usd&lang=en";

    $summary = match ($reasonCategory) {
        'insufficient_funds' => "Your wallet lacks enough USDC on the selected network for '{$service}' ({$priceUsdc} USDC / {$credits} credit(s)). Switch to another funded network ({$chainsLabel}) or unlock instantly via Session Pass (Stripe USD from \$5 / Pix BRL from R\$ 4.90) or RapidAPI.",
        'sandbox_rate_limited' => "Daily Sandbox quota reached for '{$service}'. Unlock production access immediately with a prepaid Session Pass (Micro R\$ 4.90 = 50 credits | Starter R\$ 12 / \$5 USD), x402 v2 USDC ({$chainsLabel}), or RapidAPI USD.",
        'invalid_proof' => "Payment proof could not be validated for '{$service}'. Re-sign the x402 v2 challenge from accepts[] ({$priceUsdc} USDC) or use a prepaid Session Pass token (pass_g402_...) from {$domain}/pass.",
        default => "Payment was not completed for '{$service}' ({$priceUsdc} USDC / {$credits} credit(s)). Retry via x402 v2 USDC ({$chainsLabel}), Session Pass ({$domain}/pass), or RapidAPI USD.",
    };

    $actions = [];
    if ($reasonCategory === 'insufficient_funds') {
        $actions[] = [
            'id' => 'switch_chain',
            'label' => "Pay {$priceUsdc} USDC on another supported network ({$chainsLabel})",
            'type' => 'switch_chain',
            'url' => null,
            'details' => "Inspect accepts[] and sign an x402 v2 authorization on any network where your wallet holds at least {$priceUsdc} USDC.",
        ];
    }
    if ($reasonCategory === 'invalid_proof') {
        $actions[] = [
            'id' => 'retry_proof',
            'label' => 'Re-sign fresh x402 v2 challenge',
            'type' => 'retry_proof',
            'url' => null,
            'details' => "Use the accepts[] entry in this response to produce a valid PAYMENT-SIGNATURE header or on-chain USDC txHash ({$priceUsdc} USDC).",
        ];
    }

    $actions[] = [
        'id' => 'session_pass_stripe',
        'label' => 'Session Pass via Stripe USD ($5.00 = 1,000 credits)',
        'type' => 'session_pass_stripe',
        'url' => $starterStripeUrl,
        'details' => 'Card or Apple Pay in USD with instant pass_g402_... token and <15ms latency.',
    ];
    $actions[] = [
        'id' => 'session_pass_pix_micro',
        'label' => 'Session Pass Micro via Pix BRL (R$ 4,90 = 50 credits)',
        'type' => 'session_pass_pix',
        'url' => $microPixUrl,
        'details' => 'No wallet or monthly fee required; ideal to unlock immediate production calls.',
    ];
    $actions[] = [
        'id' => 'session_pass_pix_starter',
        'label' => 'Session Pass Starter via Pix BRL (R$ 12,00 = 400 credits)',
        'type' => 'session_pass_pix',
        'url' => $starterPixUrl,
        'details' => 'Valid for 180 days across all 36 Grid402 APIs and Hosted /mcp.',
    ];
    $actions[] = [
        'id' => 'rapidapi',
        'label' => 'Subscribe via RapidAPI Hub (USD credit card)',
        'type' => 'rapidapi',
        'url' => $rapidApiUrl,
        'details' => 'Standard monthly billing starting at BASIC Free (25/mo) and PRO $9.90/mo.',
    ];

    $out = [
        'reason_category' => $reasonCategory,
        'http_status' => $statusCode,
        'summary' => $summary,
        'recommended_actions' => $actions,
        'supported_chains' => $chains,
        'pricing_shortcuts' => [
            'micro_pix_brl' => $microPixUrl,
            'starter_pix_brl' => $starterPixUrl,
            'starter_stripe_usd' => $starterStripeUrl,
            'rapidapi_url' => $rapidApiUrl,
        ],
    ];

    if ($statusCode === 429 && $retryAfter !== null && $retryAfter > 0) {
        $out['retry_after_seconds'] = $retryAfter;
    }

    return $out;
}
