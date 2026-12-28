<?php
/**
 * Testes offline: Índice Zero-PII da Lista Suja do Trabalho Escravo (MTE) — Fase 2.
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grid402_mte_' . bin2hex(random_bytes(4));
@mkdir($tmpDir, 0700, true);
$indexPath = $tmpDir . DIRECTORY_SEPARATOR . 'lista_suja_mte_index.json';
$csvPath = $tmpDir . DIRECTORY_SEPARATOR . 'mte_sample.csv';
putenv('GRID402_PRIVATE_DIR=' . $tmpDir);
putenv('GRID402_LISTA_SUJA_FILE=' . $indexPath);
putenv('GRID402_CGU_API_KEY=test-key');

require_once __DIR__ . '/../public_html/services/compliance.php';

$pass = 0;
$fail = 0;
function ok(string $name, bool $cond, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) { echo "  [PASS] {$name}\n"; $pass++; }
    else { echo "  [FAIL] {$name}" . ($detail !== '' ? " - {$detail}" : '') . "\n"; $fail++; }
}

$cnpjHit = '00000000000191';
$cnpjClean = '33000167000101';

// 1. Índice ausente: degradação transparente sem derrubar CEIS/CNEP
$GLOBALS['grid402_compliance_http_transport'] = static fn () => ['ok' => true, 'status' => 200, 'data' => [], 'error' => null];
$missing = grid402_service_sanctions($cnpjHit, true, false);
ok('sem índice: success = true', !empty($missing['success']));
ok('sem índice: LISTA_SUJA_MTE fora de cadastros_consultados', !in_array('LISTA_SUJA_MTE', $missing['cadastros_consultados'] ?? [], true));
ok('sem índice: status = unavailable / index_missing', ($missing['cadastros_status']['LISTA_SUJA_MTE']['status'] ?? '') === 'unavailable' && ($missing['cadastros_status']['LISTA_SUJA_MTE']['reason'] ?? '') === 'index_missing');

// 2. CSV oficial simulado com BOM, CNPJ válido, CPF (deve ser descartado) e inválido
$csv = "\xEF\xBB\xBF" . implode("\n", [
    'ID;Ano da Ação Fiscal;UF;Empregador;CNPJ/CPF;Estabelecimento;Trabalhadores envolvidos;CNAE;Decisão administrativa de procedência;Inclusão no Cadastro de Empregadores',
    '1;2025;PA;Empresa Exemplo LTDA;00.000.000/0001-91;Fazenda X;14;0111301;2025-03-10;2025-04-05',
    '2;2025;MG;Joao Pessoa Fisica;123.456.789-01;Sitio Y;3;0111301;2025-02-01;2025-04-05',
    '3;2024;MT;Doc Invalido;11.111.111/1111-11;Area Z;2;0111301;2024-08-01;2024-10-05',
]);
file_put_contents($csvPath, $csv);

$syncCmd = sprintf(
    'php %s --from-file=%s',
    escapeshellarg(__DIR__ . '/../scripts/sync_mte_lista_suja.php'),
    escapeshellarg($csvPath)
);
$syncOut = [];
$syncCode = 0;
exec($syncCmd, $syncOut, $syncCode);
ok('sync CLI exit 0', $syncCode === 0, implode(' ', $syncOut));
ok('índice criado no disco', is_file($indexPath));

$indexRaw = (string) file_get_contents($indexPath);
ok('Zero-PII: CPF descartado do índice', !str_contains($indexRaw, '12345678901') && !str_contains($indexRaw, 'Joao Pessoa Fisica'));
ok('Zero-PII: razão social/nome não gravado', !str_contains($indexRaw, 'Empresa Exemplo'));
$indexJson = json_decode($indexRaw, true);
ok('índice tem exatamente 1 CNPJ válido e 2 descartados', ($indexJson['cnpj_count'] ?? 0) === 1 && ($indexJson['skipped_cpf_or_invalid'] ?? 0) === 2);

// 3. Consulta completa das 5 listas com hit em LISTA_SUJA_MTE
$hit = grid402_service_sanctions($cnpjHit, true, false);
ok('5 listas: success = true', !empty($hit['success']));
ok('5 listas: todas em cadastros_consultados', ($hit['cadastros_consultados'] ?? []) === ['CEIS', 'CNEP', 'CEPIM', 'ACORDOS_LENIENCIA', 'LISTA_SUJA_MTE'], json_encode($hit['cadastros_consultados'] ?? []));
ok('5 listas: has_sanctions = true e total = 1', !empty($hit['has_sanctions']) && ($hit['total_sanctions'] ?? 0) === 1);
ok('5 listas: cadastro LISTA_SUJA_MTE normalizado', ($hit['sanctions'][0]['cadastro'] ?? '') === 'LISTA_SUJA_MTE' && str_contains((string) ($hit['sanctions'][0]['motivo'] ?? ''), '14 trabalhador(es)'));
ok('5 listas: status ok com data_as_of', ($hit['cadastros_status']['LISTA_SUJA_MTE']['status'] ?? '') === 'ok' && !empty($hit['cadastros_status']['LISTA_SUJA_MTE']['data_as_of']));

// 4. Consulta limpa: sem sanções em nenhuma das 5 listas
$clean = grid402_service_sanctions($cnpjClean, true, false);
ok('CNPJ limpo: has_sanctions = false e LISTA_SUJA_MTE ok (count=0)', empty($clean['has_sanctions']) && ($clean['cadastros_status']['LISTA_SUJA_MTE']['status'] ?? '') === 'ok' && ($clean['cadastros_status']['LISTA_SUJA_MTE']['count'] ?? -1) === 0);

unset($GLOBALS['grid402_compliance_http_transport']);
@array_map('unlink', glob($tmpDir . '/*') ?: []);
@rmdir($tmpDir);

echo "\nResultado: {$pass} passaram, {$fail} falharam\n";
exit($fail > 0 ? 1 : 0);
