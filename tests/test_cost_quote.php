<?php
/**
 * Testes: Cotação de custo (quote) no desafio HTTP 402 e equivalência do Session Pass.
 * Spec: openspec/changes/add-cost-quote-and-dossier-comparison
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/x402.php';

echo "=== TESTES DE COST QUOTE NO 402 ===\n\n";

$passed = 0;
$failed = 0;

function assert_test(string $name, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] {$name}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$name} - {$detail}\n";
        $failed++;
    }
}

// 1. serviço de 1 crédito
$q = grid402_build_cost_quote('forex', '0.0050', 5000);
assert_test('forex: credits_cost = 1', ($q['credits_cost'] ?? null) === 1);
assert_test('forex: micro = 50 chamadas', ($q['session_pass_equivalence']['micro']['calls'] ?? null) === 50);
assert_test('forex: sem comparison', !isset($q['comparison']));

// 2. Dossiê 360
$q = grid402_build_cost_quote('dossier', '0.0500', 50000);
assert_test('dossier: credits_cost = 10', ($q['credits_cost'] ?? null) === 10);
assert_test('dossier: micro = 5 dossiês', ($q['session_pass_equivalence']['micro']['calls'] ?? null) === 5);
assert_test('dossier: starter = 40 dossiês', ($q['session_pass_equivalence']['starter']['calls'] ?? null) === 40);
assert_test('dossier: price_usdc preservado', ($q['price_usdc'] ?? null) === '0.0500');
assert_test('dossier: price_raw_units preservado', ($q['price_raw_units'] ?? null) === 50000);
$inc = implode(' ', $q['includes'] ?? []);
assert_test('dossier: includes _meta e _oracle_proof', str_contains($inc, '_meta') && str_contains($inc, '_oracle_proof'), $inc);
assert_test('dossier: comparison completo',
    isset($q['comparison']['simple_sanctions_check']['what_you_get'], $q['comparison']['verified_dossier']['what_you_get']));

// 3. comparativo não cita concorrentes
$json = json_encode($q, JSON_UNESCAPED_UNICODE);
foreach (['Brazilayer', 'Apify', 'AgentBIT', 'Limitguard', 'Direct Data'] as $name) {
    assert_test("sem menção a {$name}", stripos((string) $json, $name) === false);
}

// 4. demais serviços com comparativo
foreach (['kyb-audit', 'compliance', 'sanctions'] as $svc) {
    $qs = grid402_build_cost_quote($svc, '0.0100', 10000);
    assert_test("{$svc}: possui comparison e includes", isset($qs['comparison']) && !empty($qs['includes']));
}

// 5. serviço desconhecido não quebra
$q = grid402_build_cost_quote(null, '0.0050', 5000);
assert_test('serviço nulo: quote válido', ($q['credits_cost'] ?? 0) === 1);

// 6. chamadas nunca zero e crédito mínimo
$q = grid402_build_cost_quote('dossier', '0.0500', 50000);
foreach ($q['session_pass_equivalence'] as $tier => $row) {
    assert_test("tier {$tier}: calls >= 1", ($row['calls'] ?? 0) >= 1);
}

// 7. código-fonte: quote injetado no 402 e tier_equivalence no pass
$x402 = (string) file_get_contents(__DIR__ . '/../public_html/x402.php');
assert_test('respond_402 injeta quote', str_contains($x402, "\$payload['quote']"));
$index = (string) file_get_contents(__DIR__ . '/../public_html/index.php');
assert_test('preview do pass tem tier_equivalence', str_contains($index, "'tier_equivalence'"));

// 8. MCP
$tools = (string) file_get_contents(__DIR__ . '/../mcp/tools.mjs');
assert_test('MCP dossier descreve 10 credits e 0.0500 USDC', str_contains($tools, '10 credits') && str_contains($tools, '0.0500 USDC'));


// 9. Modo cached vs fresh (cnpj e sanctions)
foreach (['cnpj', 'sanctions'] as $svc) {
    $qm = grid402_build_cost_quote($svc, '0.0050', 5000);
    assert_test("{$svc}: modes.cached = 1 crédito / 0.0050", ($qm['modes']['cached']['credits_cost'] ?? 0) === 1 && ($qm['modes']['cached']['price_usdc'] ?? '') === '0.0050');
    assert_test("{$svc}: modes.fresh = 2 créditos / 0.0100", ($qm['modes']['fresh']['credits_cost'] ?? 0) === 2 && ($qm['modes']['fresh']['price_usdc'] ?? '') === '0.0100');
}
assert_test('forex: sem modes', !isset(grid402_build_cost_quote('forex', '0.0050', 5000)['modes']));
assert_test('constantes: CNPJ cached 0.0050/5000', GRID402_PRICE_CNPJ === '0.0050' && GRID402_USDC_CNPJ_RAW === 5000);
assert_test('constantes: CNPJ fresh 0.0100/10000', GRID402_PRICE_CNPJ_FRESH === '0.0100' && GRID402_USDC_CNPJ_FRESH_RAW === 10000);
$_GET['fresh'] = '1';
assert_test('fresh=1 detectado', grid402_request_wants_fresh() === true);
$_GET['fresh'] = '0';
assert_test('fresh=0 ignorado', grid402_request_wants_fresh() === false);
unset($_GET['fresh']);
assert_test('sem fresh = cached', grid402_request_wants_fresh() === false);
$idx = (string) file_get_contents(__DIR__ . '/../public_html/index.php');
assert_test('gateway repassa fresh ao cnpj e sanctions', str_contains($idx, 'grid402_service_cnpj($cnpjVal, grid402_request_wants_fresh())') && str_contains($idx, 'grid402_service_sanctions($cnpjVal, grid402_request_wants_fresh()'));
echo "\nResultado: {$passed} passaram, {$failed} falharam\n";
exit($failed > 0 ? 1 : 0);
