<?php
/**
 * Testes offline determinísticos — Horizonte 1 (6 novas APIs Zero-PII + Dossiê/Compliance)
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
define('GRID402_TESTING', true);

$tmpDir = sys_get_temp_dir() . '/grid402_h1_apis_' . bin2hex(random_bytes(5));
@mkdir($tmpDir . '/sanctions_index', 0700, true);
putenv('GRID402_STORAGE_DIR=' . $tmpDir);
putenv('GRID402_SANCTIONS_INDEX_DIR=' . $tmpDir . '/sanctions_index');

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/cgu_index.php';
require_once __DIR__ . '/../public_html/services/tcu_inidoneos.php';
require_once __DIR__ . '/../public_html/services/cvm_participants.php';
require_once __DIR__ . '/../public_html/services/bcb_proibidos.php';
require_once __DIR__ . '/../public_html/services/cnj_extract.php';
require_once __DIR__ . '/../public_html/services/monetary_correction.php';
require_once __DIR__ . '/../public_html/services/ddd_anatel.php';
require_once __DIR__ . '/../public_html/services/compliance.php';
require_once __DIR__ . '/../public_html/services/dossier.php';

$pass = 0;
$fail = 0;
function assert_true(bool $cond, string $msg): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] {$msg}\n";
    } else {
        $fail++;
        echo "[FAIL] {$msg}\n";
    }
}

$indexDir = $tmpDir . '/sanctions_index';
$cnpjBB = '00000000000191';
$cnpjPetro = '33000167000101';
$cnpjClean = '11222333000181';

// 1. Fixture CGU com TCU e não-TCU (sem CPF)
$cguFixture = [
    'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'updated_ts' => time(),
    'snapshot_date' => gmdate('Ymd'),
    'counts' => ['ceis_pj' => 1, 'cnep_pj' => 1, 'skipped_cpf' => 7, 'total_cnpjs' => 1],
    'by_cnpj' => [
        $cnpjBB => [
            [
                'cadastro' => 'CEIS',
                'orgao_sancionador' => 'Tribunal de Contas da União',
                'motivo' => 'Inidoneidade art. 46 Lei 8.443/1992',
                'data_inicio' => '2026-01-01',
                'data_fim' => '2029-01-01',
                'situacao' => 'ATIVA',
            ],
        ],
    ],
];
grid402_atomic_write($indexDir . '/cgu_ceis_cnep_index.json', $cguFixture);
grid402_cgu_reset_memory_cache();

$tcuHit = grid402_service_tcu_inidoneos($cnpjBB, false, $indexDir);
assert_true(($tcuHit['success'] ?? false) === true && ($tcuHit['found'] ?? false) === true, 'tcu-inidoneos HIT via CGU/CEIS');
assert_true(($tcuHit['cadastros_status']['tcu_inidoneos'] ?? '') === 'HIT', 'tcu-inidoneos cadastros_status HIT');
assert_true(($tcuHit['individuals_excluded'] ?? false) === true, 'tcu-inidoneos individuals_excluded true');

$tcuClean = grid402_service_tcu_inidoneos($cnpjClean, false, $indexDir);
assert_true(($tcuClean['success'] ?? false) === true && ($tcuClean['found'] ?? true) === false, 'tcu-inidoneos CLEAN');
assert_true(($tcuClean['cadastros_status']['tcu_inidoneos'] ?? '') === 'CLEAN', 'tcu-inidoneos cadastros_status CLEAN');

$tcuBad = grid402_service_tcu_inidoneos('123', false, $indexDir);
assert_true(($tcuBad['code'] ?? 0) === 400, 'tcu-inidoneos HTTP 400 invalid CNPJ');

$emptyDir = $tmpDir . '/empty_idx';
@mkdir($emptyDir, 0700, true);
$tcu503 = grid402_service_tcu_inidoneos($cnpjBB, false, $emptyDir);
assert_true(($tcu503['code'] ?? 0) === 503 && ($tcu503['cadastros_status']['tcu_inidoneos'] ?? '') === 'UNAVAILABLE', 'tcu-inidoneos HTTP 503 fail-closed');

// 2. CVM Participants (CSV ';' latin-1 -> UTF-8)
$cvmCsvLatin1 = iconv('UTF-8', 'ISO-8859-1', "CNPJ_CIA;DENOM_SOCIAL;DENOM_COMERC;CD_CVM;SIT;CATEG_REG;DT_REG;SETOR_ATIV\n33.000.167/0001-01;PETRÓLEO BRASILEIRO S.A. - PETROBRAS;PETROBRAS;9512;ATIVO;Categoria A;1977-07-20;Petróleo e Gás\n99999;INVALIDO;X;1;ATIVO;A;2020-01-01;X\n");
$GLOBALS['grid402_cvm_http_transport'] = static fn(string $url, int $t): array => ['ok' => true, 'status' => 200, 'body' => (string) $cvmCsvLatin1, 'error' => null];

$cvmSync = grid402_cvm_sync_index(null, $indexDir);
assert_true(!empty($cvmSync['ok']) && (int) ($cvmSync['counts']['total_cnpjs'] ?? 0) === 1, 'cvm sync parses valid PJ only');
$cvmHit = grid402_service_cvm_participants($cnpjPetro, false, $indexDir);
assert_true(($cvmHit['found'] ?? false) === true && ($cvmHit['cvm_code'] ?? '') === '9512' && str_contains((string) $cvmHit['legal_name'], 'PETRÓLEO'), 'cvm-participants HIT + UTF-8');
$cvmMiss = grid402_service_cvm_participants($cnpjClean, false, $indexDir);
assert_true(($cvmMiss['success'] ?? false) === true && ($cvmMiss['found'] ?? true) === false, 'cvm-participants NOT_FOUND');

$GLOBALS['grid402_cvm_http_transport'] = static fn(string $url, int $t): array => ['ok' => false, 'status' => 502, 'body' => '', 'error' => 'Bad Gateway'];
$cvm503 = grid402_service_cvm_participants($cnpjPetro, true, $emptyDir);
assert_true(($cvm503['code'] ?? 0) === 503 && ($cvm503['cadastros_status']['cvm_participants'] ?? '') === 'UNAVAILABLE', 'cvm-participants HTTP 503 fail-closed');
unset($GLOBALS['grid402_cvm_http_transport']);

// 3. BCB Proibidos (Olinda OData Entity-Only — descarta CPF!)
$GLOBALS['grid402_bcb_proibidos_http_transport'] = static function (string $url, int $t) use ($cnpjBB): array {
    if (str_contains($url, 'QuadroGeralProibidos')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['value' => [
                ['TipoPessoa' => 'F', 'CNPJ_CPF' => '12345678909', 'Nome' => 'FULANO PESSOA FISICA', 'Penalidade' => 'Proibição'],
                ['TipoPessoa' => 'J', 'CNPJ_CPF' => '00.000.000/0001-91', 'Nome' => 'ENTIDADE TESTE SA', 'Penalidade' => 'Proibição de auditar', 'NumeroProcesso' => '12345/2026'],
            ]]),
            'error' => null,
        ];
    }
    return [
        'ok' => true,
        'status' => 200,
        'body' => json_encode(['value' => [
            ['TipoPessoa' => 'F', 'CNPJ_CPF' => '***.456.789-**', 'Nome' => 'SICRANO PF MASCARADO', 'Penalidade' => 'Inabilitação'],
        ]]),
        'error' => null,
    ];
};

$bcbSync = grid402_bcb_proibidos_sync_index($indexDir);
assert_true(!empty($bcbSync['ok']) && (int) ($bcbSync['counts']['skipped_pf'] ?? 0) === 2, 'bcb sync skips all PF records');
$rawBcbFile = (string) file_get_contents($indexDir . '/bcb_proibidos_index.json');
assert_true(!str_contains($rawBcbFile, '12345678909') && !str_contains($rawBcbFile, 'FULANO') && !str_contains($rawBcbFile, 'SICRANO'), 'bcb index contains zero PF/CPF on disk');

$bcbHit = grid402_service_bcb_proibidos($cnpjBB, false, $indexDir);
assert_true(($bcbHit['found'] ?? false) === true && ($bcbHit['cadastros_status']['bcb_proibidos'] ?? '') === 'HIT', 'bcb-proibidos HIT');
$bcbClean = grid402_service_bcb_proibidos($cnpjClean, false, $indexDir);
assert_true(($bcbClean['success'] ?? false) === true && ($bcbClean['found'] ?? true) === false, 'bcb-proibidos CLEAN');

$GLOBALS['grid402_bcb_proibidos_http_transport'] = static fn(string $url, int $t): array => ['ok' => false, 'status' => 500, 'body' => '', 'error' => 'Err'];
$bcb503 = grid402_service_bcb_proibidos($cnpjBB, true, $emptyDir);
assert_true(($bcb503['code'] ?? 0) === 503 && ($bcb503['cadastros_status']['bcb_proibidos'] ?? '') === 'UNAVAILABLE', 'bcb-proibidos HTTP 503 fail-closed');
unset($GLOBALS['grid402_bcb_proibidos_http_transport']);

// 3b. BCB schema oficial OData (CPF_CNPJ, PAS, Prazo_em_anos, Inicio_do_cumprimento, Prazo_final_penalidade) + ingest_snapshot Zero-PII
$ingestDir = $tmpDir . '/ingest_bcb';
@mkdir($ingestDir, 0775, true);
$ingestRes = grid402_bcb_proibidos_ingest_snapshot([
    'QGP' => [
        ['CPF_CNPJ' => '00.000.000/0001-91', 'Nome' => 'AUDITORIA TESTE LTDA', 'Penalidade' => 'Proibição', 'PAS' => '123456', 'Inicio_do_cumprimento' => '2026-01-10', 'Prazo_final_penalidade' => '2028-01-10', 'Prazo_em_anos' => 2],
        ['CPF_CNPJ' => '***.456.789-**', 'Nome' => 'PESSOA FISICA VAZADA', 'Penalidade' => 'Proibição', 'PAS' => '999999'],
    ],
    'QGI' => [],
    'skipped_pf_upstream' => 5,
], $ingestDir);
assert_true(
    !empty($ingestRes['ok']) &&
    (int) ($ingestRes['counts']['pj_rows'] ?? -1) === 1 &&
    (int) ($ingestRes['counts']['skipped_pf'] ?? -1) === 6,
    'bcb ingest_snapshot maps official OData schema and enforces server-side Entity-Only (1 PJ, 6 PF skipped)'
);
$ingestedRaw = (string) file_get_contents($ingestDir . '/bcb_proibidos_index.json');
assert_true(!str_contains($ingestedRaw, 'PESSOA FISICA VAZADA') && !str_contains($ingestedRaw, '456.789'), 'bcb ingest_snapshot drops leaked CPF server-side');
$bcbIngestedHit = grid402_service_bcb_proibidos($cnpjBB, false, $ingestDir, false);
assert_true(
    ($bcbIngestedHit['found'] ?? false) === true &&
    ($bcbIngestedHit['records'][0]['process_number'] ?? '') === '123456' &&
    ($bcbIngestedHit['records'][0]['start_date'] ?? '') === '2026-01-10' &&
    ($bcbIngestedHit['records'][0]['end_date'] ?? '') === '2028-01-10' &&
    ($bcbIngestedHit['records'][0]['duration_years'] ?? null) === 2,
    'bcb-proibidos returns official PAS/dates/duration_years from ingested snapshot'
);

// 4. CNJ Extract (Módulo 97-10 local em RAM)
$cnjRes = grid402_service_cnj_extract('Processo válido 0000832-35.2018.4.01.3202 e inválido 0000832-99.2018.4.01.3202 e repetido 0000832-35.2018.4.01.3202.');
assert_true(($cnjRes['success'] ?? false) === true && ($cnjRes['valid_count'] ?? -1) === 1 && ($cnjRes['invalid_count'] ?? -1) === 1, 'cnj-extract valid=1 invalid=1 deduplicated');
assert_true(($cnjRes['zero_retention'] ?? false) === true && ($cnjRes['numbers'][0]['tribunal'] ?? '') === 'TRF1', 'cnj-extract zero_retention and tribunal TRF1');
assert_true((grid402_service_cnj_extract('')['code'] ?? 0) === 400, 'cnj-extract empty -> 400');
assert_true((grid402_service_cnj_extract(str_repeat('a', 52000))['code'] ?? 0) === 413, 'cnj-extract >50KB -> 413');

// 5. Monetary Correction (composto oficial via bcb_sgs_client mock)
$GLOBALS['grid402_bcb_sgs_http_transport'] = static fn(string $url, int $t): array => [
    'ok' => true,
    'status' => 200,
    'body' => json_encode([
        ['data' => '01/01/2025', 'valor' => '1.00'],
        ['data' => '01/02/2025', 'valor' => '2.00'],
    ]),
    'error' => null,
];
$mc = grid402_service_monetary_correction(1000, 'ipca', '2025-01-01', '2025-02-28');
assert_true(($mc['success'] ?? false) === true && abs((float) $mc['corrected_amount'] - 1030.20) < 0.01 && ($mc['periods_count'] ?? 0) === 2, 'monetary-correction compounded 1000 * 1.01 * 1.02 = 1030.20');
assert_true((grid402_service_monetary_correction(-10, 'ipca', '2025-01-01', '2025-02-01')['code'] ?? 0) === 400, 'monetary-correction negative amount -> 400');
assert_true((grid402_service_monetary_correction(100, 'foo', '2025-01-01', '2025-02-01')['code'] ?? 0) === 400, 'monetary-correction invalid index -> 400');
assert_true((grid402_service_monetary_correction(100, 'ipca', '2025-05-01', '2025-01-01')['code'] ?? 0) === 400, 'monetary-correction start > end -> 400');

$GLOBALS['grid402_bcb_sgs_http_transport'] = static fn(string $url, int $t): array => ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'Down'];
assert_true((grid402_service_monetary_correction(100, 'ipca', '2025-01-01', '2025-02-01')['code'] ?? 0) === 503, 'monetary-correction HTTP 503 fail-closed');
unset($GLOBALS['grid402_bcb_sgs_http_transport']);

// 6. DDD Anatel (67 DDDs locais)
$ddd11 = grid402_service_ddd_anatel('11');
assert_true(($ddd11['found'] ?? false) === true && ($ddd11['uf'] ?? '') === 'SP' && ($ddd11['cities'][0]['ibge_code'] ?? '') === '3550308', 'ddd-anatel ddd=11 -> SP / 3550308');
$dddMg = grid402_service_ddd_anatel(null, 'MG');
assert_true(($dddMg['found'] ?? false) === true && ($dddMg['total_matches'] ?? 0) >= 7, 'ddd-anatel uf=MG returns >=7 DDDs');
$dddMun = grid402_service_ddd_anatel(null, null, 'Campinas');
assert_true(($dddMun['found'] ?? false) === true && ($dddMun['matches'][0]['ddd'] ?? '') === '19', 'ddd-anatel municipio=Campinas -> 19');
assert_true((grid402_service_ddd_anatel()['code'] ?? 0) === 400, 'ddd-anatel missing params -> 400');
assert_true((grid402_service_ddd_anatel('9')['code'] ?? 0) === 400, 'ddd-anatel invalid ddd -> 400');
assert_true((grid402_service_ddd_anatel('20')['found'] ?? true) === false, 'ddd-anatel unused ddd=20 -> found false');

// Cleanup
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmpDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $file) {
    $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
}
@rmdir($tmpDir);

echo "\nTotal: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
