<?php
/**
 * Testes offline: CEPIM e Acordos de Leniência em parallel curl_multi na CGU (Fase 1).
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grid402_cgu4_' . bin2hex(random_bytes(4));
@mkdir($tmpDir, 0700, true);
putenv('GRID402_PRIVATE_DIR=' . $tmpDir);
putenv('GRID402_LISTA_SUJA_FILE=' . $tmpDir . DIRECTORY_SEPARATOR . 'lista_suja_mte_index.json');
putenv('GRID402_CGU_API_KEY=test-key');

require_once __DIR__ . '/../public_html/services/compliance.php';

$pass = 0;
$fail = 0;
function ok(string $name, bool $cond, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) { echo "  [PASS] {$name}\n"; $pass++; }
    else { echo "  [FAIL] {$name}" . ($detail !== '' ? " - {$detail}" : '') . "\n"; $fail++; }
}

$cnpj = '00000000000191';

// 1. Todos os 4 cadastros OK, com hit em CEPIM e ACORDOS_LENIENCIA
$GLOBALS['grid402_compliance_http_transport'] = static function (string $ep) {
    if ($ep === 'cepim') {
        return ['ok' => true, 'status' => 200, 'data' => [
            ['orgaoSuperior' => ['nome' => 'Ministério da Saúde'], 'motivoImpedimento' => 'Prestação de contas rejeitada', 'dataReferencia' => '2025-05-01'],
        ], 'error' => null];
    }
    if ($ep === 'acordos-leniencia') {
        return ['ok' => true, 'status' => 200, 'data' => [
            ['orgaoResponsavel' => 'CGU', 'situacaoAcordo' => 'Em cumprimento', 'dataInicioAcordo' => '2024-03-10', 'dataFimAcordo' => '2027-03-10'],
        ], 'error' => null];
    }
    return ['ok' => true, 'status' => 200, 'data' => [], 'error' => null];
};

$r1 = grid402_service_sanctions($cnpj, true, false);
ok('4 cadastros: success = true', !empty($r1['success']));
ok('4 cadastros: has_sanctions = true e total = 2', !empty($r1['has_sanctions']) && ($r1['total_sanctions'] ?? 0) === 2);
ok('4 cadastros: todos em cadastros_consultados', ($r1['cadastros_consultados'] ?? []) === ['CEIS', 'CNEP', 'CEPIM', 'ACORDOS_LENIENCIA']);
ok('4 cadastros: CEPIM normalizado', ($r1['sanctions'][0]['cadastro'] ?? '') === 'CEPIM' && ($r1['sanctions'][0]['orgao_sancionador'] ?? '') === 'Ministério da Saúde');
ok('4 cadastros: ACORDOS_LENIENCIA normalizado', ($r1['sanctions'][1]['cadastro'] ?? '') === 'ACORDOS_LENIENCIA' && ($r1['sanctions'][1]['situacao'] ?? '') === 'Em cumprimento');
ok('4 cadastros: status individual ok', ($r1['cadastros_status']['CEPIM']['status'] ?? '') === 'ok' && ($r1['cadastros_status']['ACORDOS_LENIENCIA']['status'] ?? '') === 'ok');
ok('4 cadastros: fonte_oficial lista CEPIM e ACORDOS_LENIENCIA', str_contains((string) ($r1['fonte_oficial'] ?? ''), 'CEPIM') && str_contains((string) ($r1['fonte_oficial'] ?? ''), 'ACORDOS_LENIENCIA'));

// 2. Degradação transparente: CEPIM indisponível não derruba CEIS/CNEP
$GLOBALS['grid402_compliance_http_transport'] = static function (string $ep) {
    if ($ep === 'cepim') {
        return ['ok' => false, 'status' => 503, 'data' => null, 'error' => 'Timeout'];
    }
    return ['ok' => true, 'status' => 200, 'data' => [], 'error' => null];
};

$r2 = grid402_service_sanctions($cnpj, true, false);
ok('degradação: success = true quando só CEPIM falha', !empty($r2['success']));
ok('degradação: CEPIM fora de cadastros_consultados', !in_array('CEPIM', $r2['cadastros_consultados'] ?? [], true));
ok('degradação: cadastros_status.CEPIM = unavailable', ($r2['cadastros_status']['CEPIM']['status'] ?? '') === 'unavailable' && ($r2['cadastros_status']['CEPIM']['error_status'] ?? 0) === 503);

// 3. CEIS continua strict fail-closed 503
$GLOBALS['grid402_compliance_http_transport'] = static function (string $ep) {
    if ($ep === 'ceis') {
        return ['ok' => false, 'status' => 503, 'data' => null, 'error' => 'Down'];
    }
    return ['ok' => true, 'status' => 200, 'data' => [], 'error' => null];
};

$r3 = grid402_service_sanctions($cnpj, true, false);
ok('CEIS down: strict fail-closed HTTP 503', empty($r3['success']) && ($r3['code'] ?? 0) === 503 && ($r3['failed_registry'] ?? '') === 'CEIS');

unset($GLOBALS['grid402_compliance_http_transport']);
@array_map('unlink', glob($tmpDir . '/*') ?: []);
@rmdir($tmpDir);

echo "\nResultado: {$pass} passaram, {$fail} falharam\n";
exit($fail > 0 ? 1 : 0);
