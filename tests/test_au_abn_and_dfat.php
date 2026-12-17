<?php
/**
 * Suite Offline Deterministica — Expansao Australia/APAC (/api/v1/abn + DFAT no /api/v1/ofac)
 */

declare(strict_types=1);

define('GRID402_EXEC', true);

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/x402.php';
require_once __DIR__ . '/../public_html/services/abn.php';
require_once __DIR__ . '/../public_html/services/sanctions_index.php';
require_once __DIR__ . '/../public_html/services/ofac.php';
require_once __DIR__ . '/../public_html/services/batch.php';
require_once __DIR__ . '/../public_html/services/pass.php';
require_once __DIR__ . '/../public_html/sync_sanctions.php';
require_once __DIR__ . '/helpers_server.php';

$passed = 0;
$total = 0;

function au_assert(bool $cond, string $msg, string $detail = ''): void {
    global $passed, $total;
    $total++;
    if ($cond) {
        $passed++;
        echo "  [OK] {$msg}\n";
    } else {
        echo "  [FAIL] {$msg}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

/**
 * Constroi um arquivo ZIP minimo em PHP puro contendo arquivos especificos (metodo Stored=0).
 *
 * @param array<string, string> $files
 */
function au_build_minimal_zip(array $files): string {
    $localData = '';
    $centralDir = '';
    $offset = 0;
    $count = 0;

    foreach ($files as $name => $content) {
        $nameLen = strlen($name);
        $size = strlen($content);
        $crc = crc32($content) & 0xFFFFFFFF;

        $localHdr = "PK\x03\x04"
            . pack('vvvvvVVVvv', 20, 0, 0, 0, 0, $crc, $size, $size, $nameLen, 0)
            . $name
            . $content;
        $localData .= $localHdr;

        $centralDir .= "PK\x01\x02"
            . pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 0, 0, 0, $crc, $size, $size, $nameLen, 0, 0, 0, 0, 0, $offset)
            . $name;

        $offset += strlen($localHdr);
        $count++;
    }

    $eocd = "PK\x05\x06"
        . pack('vvvvVVv', 0, 0, $count, $count, strlen($centralDir), $offset, 0);

    return $localData . $centralDir . $eocd;
}

/**
 * Gera uma fixture .xlsx valida da DFAT contendo Entity + Alias + Individual.
 */
function au_create_dfat_xlsx_fixture(string $destPath): void {
    $strings = [
        'Reference',
        'Name of Individual or Entity',
        'Type',
        'Name Type',
        'Committees',
        'Control Date',
        'Citizenship',
        'AU-ENT-9001',
        'ACME SANCTIONED PTY LTD',
        'Entity',
        'Primary Name',
        'Autonomous Sanctions',
        '46073',
        'Australia',
        'ACME AU TRADING',
        'aka',
        'AU-IND-9002',
        'JOHN DOE AUSTRALIA',
        'Individual',
    ];

    $ssXml = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($strings) . '" uniqueCount="' . count($strings) . '">';
    foreach ($strings as $s) {
        $ssXml .= '<si><t>' . htmlspecialchars($s, ENT_XML1, 'UTF-8') . '</t></si>';
    }
    $ssXml .= '</sst>';

    $rows = [
        [0, 1, 2, 3, 4, 5, 6],
        [7, 8, 9, 10, 11, 12, 13],
        [7, 14, 9, 15, 11, 12, 13],
        [16, 17, 18, 10, 11, 12, 13],
    ];
    $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
    $sheetXml = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach ($rows as $rIdx => $rowVals) {
        $rNum = $rIdx + 1;
        $sheetXml .= '<row r="' . $rNum . '">';
        foreach ($rowVals as $cIdx => $sIdx) {
            $sheetXml .= '<c r="' . $cols[$cIdx] . $rNum . '" t="s"><v>' . $sIdx . '</v></c>';
        }
        $sheetXml .= '</row>';
    }
    $sheetXml .= '</sheetData></worksheet>';

    $zipBytes = au_build_minimal_zip([
        'xl/sharedStrings.xml' => $ssXml,
        'xl/worksheets/sheet1.xml' => $sheetXml,
    ]);
    file_put_contents($destPath, $zipBytes);
}

$tmpBase = sys_get_temp_dir() . '/grid402_test_au_' . bin2hex(random_bytes(4));
@mkdir($tmpBase . '/abn_cache', 0700, true);
@mkdir($tmpBase . '/fixtures', 0700, true);
@mkdir($tmpBase . '/sanctions_idx', 0700, true);
@mkdir($tmpBase . '/sanctions_idx_4', 0700, true);

// Isola cache do /api/v1/abn limpando cache preexistente em GRID402_PRIVATE_DIR durante o teste
$privDir = defined('GRID402_PRIVATE_DIR') ? rtrim((string) GRID402_PRIVATE_DIR, '/\\') : sys_get_temp_dir();
@unlink($privDir . '/abn_asic_resource_cache.json');
@unlink($privDir . '/abn_cache/abn_53004085616.json');
@unlink($privDir . '/abn_cache/acn_004085616.json');
@unlink($privDir . '/abn_cache/abn_51824753556.json');

echo "=== Testando Expansao Australia/APAC (/api/v1/abn e DFAT no /ofac) ===\n\n";

echo "[1/6] Validacao matematica local de ABN e ACN (pre-cobranca)...\n";
au_assert(grid402_abn_check_digit_abn('53004085616') === true, 'ABN valido 53004085616 aprovado');
au_assert(grid402_abn_check_digit_abn('51824753556') === true, 'ABN valido 51824753556 aprovado');
au_assert(grid402_abn_check_digit_abn('12345678901') === false, 'ABN invalido 12345678901 rejeitado');
au_assert(grid402_abn_check_digit_acn('004085616') === true, 'ACN valido 004085616 aprovado');
au_assert(grid402_abn_check_digit_acn('123456789') === false, 'ACN invalido 123456789 rejeitado');

$httpCalls = 0;
$vEmpty = grid402_service_abn('', '', static function () use (&$httpCalls): array {
    $httpCalls++;
    return ['ok' => false, 'status' => 500, 'data' => null, 'error' => 'should not be called'];
});
$vBadAbn = grid402_service_abn('12345678901', '', static function () use (&$httpCalls): array {
    $httpCalls++;
    return ['ok' => false, 'status' => 500, 'data' => null, 'error' => 'should not be called'];
});
au_assert(($vEmpty['code'] ?? 0) === 400 && ($vEmpty['error_code'] ?? '') === 'MissingAbnIdentifier', 'Entrada vazia retorna HTTP 400');
au_assert(($vBadAbn['code'] ?? 0) === 400 && ($vBadAbn['error_code'] ?? '') === 'InvalidAbnFormat', 'Checksum ABN invalido retorna HTTP 400');
au_assert($httpCalls === 0, 'Validacao pre-cobranca nao dispara chamadas de rede externas');

echo "\n[2/6] Consulta paga /api/v1/abn (ABN, ACN, nao-company e rotacao resource_id)...\n";
$mockTransport = static function (string $url): array {
    if (str_contains($url, 'package_show')) {
        return [
            'ok' => true,
            'status' => 200,
            'error' => null,
            'data' => [
                'success' => true,
                'result' => [
                    'resources' => [
                        [
                            'id' => 'res-asic-v1',
                            'format' => 'CSV',
                            'datastore_active' => true,
                            'last_modified' => '2026-12-01T04:59:00Z',
                        ],
                    ],
                ],
            ],
        ];
    }
    if (str_contains($url, 'datastore_search') && str_contains($url, '53004085616')) {
        return [
            'ok' => true,
            'status' => 200,
            'error' => null,
            'data' => [
                'success' => true,
                'result' => [
                    'records' => [[
                        'Company Name' => 'B P AUSTRALIA PTY LTD',
                        'ACN' => '004085616',
                        'ABN' => '53004085616',
                        'Type' => 'APTY',
                        'Class' => 'LMSH',
                        'Sub Class' => 'PROP',
                        'Status' => 'REGD',
                        'Date of Registration' => '25/08/1920',
                        'Date of Deregistration' => null,
                        'Previous State of Registration' => 'VIC',
                        'State Registration number' => 'C0007382M',
                        'Current Name Indicator' => 'Y',
                    ]],
                ],
            ],
        ];
    }
    if (str_contains($url, 'datastore_search') && str_contains($url, '004085616')) {
        return [
            'ok' => true,
            'status' => 200,
            'error' => null,
            'data' => [
                'success' => true,
                'result' => [
                    'records' => [[
                        'Company Name' => 'B P AUSTRALIA PTY LTD',
                        'ACN' => '004085616',
                        'ABN' => '53004085616',
                        'Type' => 'APTY',
                        'Class' => 'LMSH',
                        'Sub Class' => 'PROP',
                        'Status' => 'REGD',
                        'Date of Registration' => '25/08/1920',
                        'Date of Deregistration' => null,
                        'Current Name Indicator' => 'Y',
                    ]],
                ],
            ],
        ];
    }
    if (str_contains($url, 'datastore_search') && str_contains($url, '51824753556')) {
        return [
            'ok' => true,
            'status' => 200,
            'error' => null,
            'data' => [
                'success' => true,
                'result' => ['records' => []],
            ],
        ];
    }
    return ['ok' => false, 'status' => 503, 'data' => null, 'error' => 'upstream down'];
};

$resAbn = grid402_service_abn('53004085616', '', $mockTransport);
au_assert(($resAbn['found'] ?? false) === true && ($resAbn['entity']['acn'] ?? '') === '004085616', 'Consulta por ABN retorna empresa ASIC com ACN');
au_assert(($resAbn['dataset_as_of'] ?? '') === '2026-12-01T04:59:00Z' && ($resAbn['gst_available'] ?? true) === false, 'Retorna dataset_as_of e gst_available=false');
au_assert(str_contains((string) ($resAbn['legal_license'] ?? ''), 'CC BY 3.0'), 'Atribuicao CC BY 3.0 AU presente');

$resAcn = grid402_service_abn('', '004085616', $mockTransport);
au_assert(($resAcn['found'] ?? false) === true && ($resAcn['entity']['abn'] ?? '') === '53004085616', 'Consulta por ACN retorna cross-reference de ABN');

$resNonCompany = grid402_service_abn('51824753556', '', $mockTransport);
au_assert(
    ($resNonCompany['found'] ?? true) === false && ($resNonCompany['reason'] ?? '') === 'not_in_asic_company_dataset',
    'ABN valido ausente do dataset ASIC retorna not_in_asic_company_dataset'
);

// Testa rotacao de resource_id (HTTP 404 na busca dispara refresh do package_show)
@unlink($privDir . '/abn_cache/abn_53004085616.json');
file_put_contents($privDir . '/abn_asic_resource_cache.json', json_encode([
    'resource_id' => 'stale-resource-id',
    'dataset_as_of' => '2026-11-24T00:00:00Z',
    'cached_at' => time(),
]));
$pkgRefreshed = false;
$rotationTransport = static function (string $url) use (&$pkgRefreshed, $mockTransport): array {
    if (str_contains($url, 'package_show')) {
        $pkgRefreshed = true;
    }
    if (str_contains($url, 'stale-resource-id')) {
        return ['ok' => false, 'status' => 404, 'data' => null, 'error' => 'HTTP 404'];
    }
    return $mockTransport($url);
};
$resRotated = grid402_service_abn('53004085616', '', $rotationTransport);
au_assert($pkgRefreshed && ($resRotated['found'] ?? false) === true, 'Rotacao semanal de resource_id (HTTP 404 -> package_show) recuperada');

echo "\n[3/6] Fail-Closed HTTP 503 em falha upstream sem cache...\n";
@unlink($privDir . '/abn_cache/abn_53004085616.json');
@unlink($privDir . '/abn_asic_resource_cache.json');
$failTransport = static fn(string $url): array => ['ok' => false, 'status' => 503, 'data' => null, 'error' => 'timeout'];
$resFail = grid402_service_abn('53004085616', '', $failTransport);
au_assert(($resFail['error'] ?? false) === true && ($resFail['code'] ?? 0) === 503, 'Falha CKAN sem cache retorna HTTP 503 Fail-Closed');

echo "\n[4/6] Teste HTTP real: 400 pre-cobranca, desafio 402 (USDC + CAUD) e POST /api/v1/batch...\n";
$srv = grid402_start_server(['router' => __DIR__ . '/../public_html/router.php']);
try {
    $httpGet = static function (string $url, ?string $postBody = null): array {
        $ch = curl_init($url);
        $respHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HEADERFUNCTION => static function ($ch, $headerLine) use (&$respHeaders): int {
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($headerLine);
            },
        ]);
        if ($postBody !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postBody);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $code, 'headers' => $respHeaders, 'body' => $body, 'json' => @json_decode($body, true)];
    };

    $r400 = $httpGet($srv['base_url'] . '/api/v1/abn?abn=12345678901');
    $r400Msg = (string) ($r400['json']['message'] ?? '');
    au_assert(
        $r400['code'] === 400 && str_contains($r400Msg, 'Invalid ABN') && str_contains($r400Msg, 'No fee was charged'),
        'HTTP /api/v1/abn rejeita checksum invalido com 400 em ingles antes do 402',
        "code={$r400['code']} msg={$r400Msg}"
    );

    $r402 = $httpGet($srv['base_url'] . '/api/v1/abn?abn=53004085616');
    $prRaw = base64_decode((string) ($r402['headers']['payment-required'] ?? ''), true);
    $prJson = is_string($prRaw) ? @json_decode($prRaw, true) : null;
    $accepts402 = $prJson['accepts'] ?? [];
    $hasUsdc10k = false;
    $hasCaud15m = false;
    foreach ($accepts402 as $acc) {
        if (($acc['network'] ?? '') === 'eip155:8453' && ($acc['amount'] ?? '') === '10000') {
            $hasUsdc10k = true;
        }
        if (($acc['network'] ?? '') === 'eip155:137' && strtolower((string) ($acc['asset'] ?? '')) === '0xb1ef313e3119e13f827e14d7c90e03180ac828ed' && ($acc['amount'] ?? '') === '1500000') {
            $hasCaud15m = true;
        }
    }
    au_assert($r402['code'] === 402 && $hasUsdc10k && !$hasCaud15m, 'HTTP 402 em /api/v1/abn anuncia 10000 raw USDC sem CAUD Permit2 por padrao');
    au_assert(!str_contains((string) ($r402['headers']['x-accept-payment'] ?? ''), 'polygon:caud:'), 'Header X-Accept-Payment nao anuncia polygon:caud por padrao em /api/v1/abn');

    $batchBody = json_encode([
        'items' => [
            ['service' => 'abn', 'params' => ['abn' => '53004085616']],
            ['service' => 'ofac', 'params' => ['target' => '0x8589427373d6d84e98730d7795d8f6f8731fda16']],
        ],
    ]);
    $rBatch402 = $httpGet($srv['base_url'] . '/api/v1/batch', (string) $batchBody);
    $batchAccepts = $rBatch402['json']['accepts'] ?? [];
    $batchRaw = (string) ($batchAccepts[0]['amount'] ?? '');
    au_assert($rBatch402['code'] === 402 && $batchRaw === '30000', 'POST /api/v1/batch cotando abn + ofac anuncia exatamente 30000 raw units', "raw={$batchRaw}");
} finally {
    grid402_stop_server($srv);
}

echo "\n[5/6] Ingestao XLSX DFAT (Entity-Only) e busca no /api/v1/ofac...\n";
$xlsxFixture = $tmpBase . '/fixtures/au_dfat.xlsx';
au_create_dfat_xlsx_fixture($xlsxFixture);
$parsedDfat = grid402_sanctions_parse_au_dfat($xlsxFixture);
au_assert(count($parsedDfat['records']) === 1, 'Parser DFAT indexa apenas Entity e descarta Individual', 'count=' . count($parsedDfat['records']));
au_assert(($parsedDfat['records'][0]['name'] ?? '') === 'ACME SANCTIONED PTY LTD' && in_array('ACME AU TRADING', $parsedDfat['records'][0]['aliases'] ?? [], true), 'Parser DFAT agrupa Primary Name e aka por Reference');
au_assert(($parsedDfat['records'][0]['listed_date'] ?? '') === '2026-02-20', 'Parser DFAT converte data serial Excel para YYYY-MM-DD', 'got=' . (string) ($parsedDfat['records'][0]['listed_date'] ?? ''));

// Cria fixtures minimas para os outros 4 blocos
file_put_contents($tmpBase . '/fixtures/ofac_sdn.xml', '<sdnList><sdnEntry><uid>100</uid><lastName>EVIL ENTITY</lastName><sdnType>Entity</sdnType><programList><program>NPWMD</program></programList></sdnEntry></sdnList>');
file_put_contents($tmpBase . '/fixtures/un_consolidated.xml', '<CONSOLIDATED_LIST><ENTITIES><ENTITY><DATAID>1</DATAID><FIRST_NAME>UN SANCTIONED CORP</FIRST_NAME><UN_LIST_TYPE>DPRK</UN_LIST_TYPE></ENTITY></ENTITIES></CONSOLIDATED_LIST>');
file_put_contents($tmpBase . '/fixtures/eu_fsfi.xml', '<export><sanctionEntity logicalId="1"><subjectType code="enterprise"/><nameAlias wholeName="EU SANCTIONED GMBH"/><regulation programme="SYR"/></sanctionEntity></export>');
file_put_contents($tmpBase . '/fixtures/uk_ofsi.xml', '<Designations><Designation><UniqueID>UK1</UniqueID><Names><Name><Name6>UK SANCTIONED LTD</Name6><NameType>Primary Name</NameType></Name></Names><IndividualEntityShip>Entity</IndividualEntityShip><RegimeName>UK</RegimeName></Designation></Designations>');

$syncRes5 = grid402_run_sanctions_sync($tmpBase . '/fixtures', $tmpBase . '/sanctions_idx');
au_assert(!empty($syncRes5['ok']) && ($syncRes5['dfat_sync_status'] ?? '') === 'synced', 'Sync de 5 blocos com fixture DFAT concluido');

$GLOBALS['grid402_sanctions_index_dir_override'] = $tmpBase . '/sanctions_idx';
$ofacEntity = grid402_service_ofac('', 'ACME SANCTIONED PTY LTD', false);
$ofacIndiv = grid402_service_ofac('', 'JOHN DOE AUSTRALIA', false);
au_assert(($ofacEntity['sanctioned'] ?? false) === true && in_array('Australia DFAT Consolidated List (Entities Only)', $ofacEntity['lists_checked'] ?? [], true), 'Entidade DFAT detectada no /api/v1/ofac');
au_assert(($ofacEntity['dfat_scope']['included'] ?? false) === true && ($ofacEntity['dfat_scope']['individuals_excluded'] ?? false) === true, 'Campo dfat_scope exposto corretamente no /api/v1/ofac');
au_assert(($ofacIndiv['sanctioned'] ?? true) === false, 'Individuo presente na planilha DFAT nao existe no indice Zero-PII');
unset($GLOBALS['grid402_sanctions_index_dir_override']);

echo "\n[6/6] Isolamento de falha DFAT no sync e estorno parcial no batch...\n";
@unlink($xlsxFixture);
$syncRes4 = grid402_run_sanctions_sync($tmpBase . '/fixtures', $tmpBase . '/sanctions_idx_4');
au_assert(!empty($syncRes4['ok']) && ($syncRes4['dfat_sync_status'] ?? '') === 'skipped_missing_fixture', 'Ausencia da DFAT nao interrompe sincronizacao dos outros 4 blocos');

$batchPlan = grid402_batch_parse_and_validate((string) json_encode([
    'items' => [
        ['service' => 'abn', 'params' => ['abn' => '53004085616']],
        ['service' => 'dns', 'params' => ['domain' => 'base.org']],
    ],
]), false);
$execBatch = grid402_batch_execute_items($batchPlan, static function (string $svc): array {
    if ($svc === 'abn') {
        return ['error' => true, 'code' => 503, 'error_code' => 'AsicUpstreamUnavailable'];
    }
    return ['service' => 'dns', 'status' => 'UP'];
}, false);
au_assert(($execBatch['batch_summary']['credits_charged'] ?? 0) === 1 && ($execBatch['batch_summary']['credits_refunded'] ?? 0) === 2, 'Batch estorna 2 creditos de abn em falha 503 mantendo cobranca de 1 credito do item bem-sucedido');

echo "\n[7/7] Endpoint autenticado POST /admin?action=sync_sanctions e botao no cockpit...\n";
au_create_dfat_xlsx_fixture($xlsxFixture);
$adminStorageDir = $tmpBase . '/admin_storage';
mkdir($adminStorageDir, 0777, true);
$adminUser = 'admin_sync_test';
$adminPass = 'SyncAdmin#2026';
grid402_atomic_write($adminStorageDir . '/admin_auth.json', [
    'username' => $adminUser,
    'password_hash' => password_hash($adminPass, PASSWORD_BCRYPT, ['cost' => 10]),
    'two_factor_telegram' => false,
    'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
]);
grid402_atomic_write($adminStorageDir . '/summary_free.json', [
    'protocol' => 'x402',
    'status' => 'OPERATIONAL',
    'services' => [],
]);
grid402_atomic_write($adminStorageDir . '/wallet_balance_cache.json', [
    'cached_at' => time(),
    'oracle_address' => '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90',
    'usdc_balance' => 0.0,
    'eth_balance' => 0.0,
    'rpc_operational' => true,
]);
grid402_atomic_write($adminStorageDir . '/x402scan_cache.json', [
    'status' => 'cached',
    'stale' => false,
    'cached_at' => time(),
    'cache_ttl_sec' => 300,
    'server_url' => 'https://www.x402scan.com',
    'wallets' => ['evm' => '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90', 'solana' => 'CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C'],
    'origin' => ['id' => 'test', 'title' => 'Grid402', 'has_x402_v2' => true, 'updated_at' => gmdate('c')],
    'windows' => [
        'd1' => ['transactions' => 0, 'volume_usdc' => 0.0, 'unique_buyers' => 0, 'latest_tx_at' => null],
        'd7' => ['transactions' => 0, 'volume_usdc' => 0.0, 'unique_buyers' => 0, 'latest_tx_at' => null],
        'd30' => ['transactions' => 0, 'volume_usdc' => 0.0, 'unique_buyers' => 0, 'latest_tx_at' => null],
    ],
]);

$adminSrv = grid402_start_server([
    'docroot' => __DIR__ . '/../public_html',
    'router' => __DIR__ . '/../public_html/router.php',
    'probe' => '/status',
    'env' => [
        'GRID402_TESTING' => '1',
        'GRID402_STORAGE_DIR' => $adminStorageDir,
        'GRID402_DISABLE_TELEGRAM' => '1',
        'GRID402_TEST_SANCTIONS_FROM_DIR' => $tmpBase . '/fixtures',
    ],
]);

try {
    $adminHttp = static function (string $method, string $url, array $headers = [], $body = null, ?string $cookieFile = null): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        if ($cookieFile !== null) {
            $opts[CURLOPT_COOKIEJAR] = $cookieFile;
            $opts[CURLOPT_COOKIEFILE] = $cookieFile;
        }
        curl_setopt_array($ch, $opts);
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $code, 'body' => $raw, 'json' => @json_decode($raw, true)];
    };

    $rSyncUnauth = $adminHttp('POST', $adminSrv['base_url'] . '/admin?action=sync_sanctions');
    au_assert(
        $rSyncUnauth['code'] === 401 && ($rSyncUnauth['json']['success'] ?? true) === false,
        'POST /admin?action=sync_sanctions sem sessao retorna HTTP 401',
        "code={$rSyncUnauth['code']}"
    );
    $rUploadUnauth = $adminHttp('POST', $adminSrv['base_url'] . '/admin?action=upload_dfat_xlsx');
    au_assert(
        $rUploadUnauth['code'] === 401 && ($rUploadUnauth['json']['success'] ?? true) === false,
        'POST /admin?action=upload_dfat_xlsx sem sessao retorna HTTP 401',
        "code={$rUploadUnauth['code']}"
    );

    $cookieFile = $adminStorageDir . '/admin_cookies.txt';
    $rLoginPage = $adminHttp('GET', $adminSrv['base_url'] . '/admin', [], null, $cookieFile);
    preg_match('/name="csrf_token"\s+value="([^"]+)"/', $rLoginPage['body'], $mLoginCsrf);
    $loginCsrf = $mLoginCsrf[1] ?? '';

    $rLoginPost = $adminHttp(
        'POST',
        $adminSrv['base_url'] . '/admin',
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query([
            'username' => $adminUser,
            'password' => $adminPass,
            'csrf_token' => $loginCsrf,
        ]),
        $cookieFile
    );
    au_assert($rLoginPost['code'] === 302, 'Login em /admin autentica sessao para sync_sanctions', "code={$rLoginPost['code']}");

    $rCockpit = $adminHttp('GET', $adminSrv['base_url'] . '/admin', [], null, $cookieFile);
    preg_match('/name="csrf-token"\s+content="([^"]+)"/', $rCockpit['body'], $mSessionCsrf);
    $sessionCsrf = $mSessionCsrf[1] ?? '';
    au_assert(
        $rCockpit['code'] === 200
        && str_contains($rCockpit['body'], 'id="btn-sync-sanctions"')
        && str_contains($rCockpit['body'], 'triggerSanctionsSync()')
        && str_contains($rCockpit['body'], 'id="btn-upload-dfat"')
        && str_contains($rCockpit['body'], 'uploadDfatXlsx(')
        && $sessionCsrf !== '',
        'Cockpit /admin renderiza botoes sync_sanctions e upload_dfat_xlsx com handlers JS',
        "code={$rCockpit['code']} len=" . strlen($rCockpit['body']) . " csrf_len=" . strlen($sessionCsrf)
    );

    $rBadCsrf = $adminHttp(
        'POST',
        $adminSrv['base_url'] . '/admin?action=sync_sanctions',
        ['Accept: application/json', 'X-CSRF-Token: csrf_invalido_123'],
        'csrf_token=csrf_invalido_123',
        $cookieFile
    );
    au_assert($rBadCsrf['code'] === 403, 'POST /admin?action=sync_sanctions rejeita CSRF invalido com HTTP 403', "code={$rBadCsrf['code']}");

    $rSyncOk = $adminHttp(
        'POST',
        $adminSrv['base_url'] . '/admin?action=sync_sanctions',
        ['Accept: application/json', 'X-CSRF-Token: ' . $sessionCsrf],
        http_build_query(['csrf_token' => $sessionCsrf]),
        $cookieFile
    );
    au_assert(
        $rSyncOk['code'] === 200
        && ($rSyncOk['json']['success'] ?? false) === true
        && ($rSyncOk['json']['dfat_sync_status'] ?? '') === 'synced'
        && ((int) ($rSyncOk['json']['lists_counts']['au_dfat']['records'] ?? 0)) >= 1,
        'POST /admin?action=sync_sanctions autenticado sincroniza os 5 blocos incluindo au_dfat',
        substr($rSyncOk['body'], 0, 260)
    );

    $rStatusAfter = $adminHttp('GET', $adminSrv['base_url'] . '/status');
    au_assert(
        $rStatusAfter['code'] === 200
        && ((int) ($rStatusAfter['json']['sanctions_index']['lists_counts']['au_dfat']['records'] ?? 0)) >= 1,
        'GET /status reflete imediatamente au_dfat no sanctions_index apos sync no /admin'
    );

    // Upload invalido (.txt) deve retornar HTTP 400
    $badTxtFile = $tmpBase . '/not_xlsx.txt';
    file_put_contents($badTxtFile, str_repeat('NOT_A_ZIP_', 20));
    $rBadUpload = $adminHttp(
        'POST',
        $adminSrv['base_url'] . '/admin?action=upload_dfat_xlsx',
        ['Accept: application/json', 'X-CSRF-Token: ' . $sessionCsrf],
        ['csrf_token' => $sessionCsrf, 'dfat_xlsx' => new CURLFile($badTxtFile, 'text/plain', 'not_xlsx.txt')],
        $cookieFile
    );
    au_assert($rBadUpload['code'] === 400, 'POST /admin?action=upload_dfat_xlsx rejeita arquivo invalido com HTTP 400', "code={$rBadUpload['code']}");

    // Remove fixture DFAT do dir para provar que upload_dfat_xlsx grava e usa au_dfat_last_good.xlsx
    $uploadedXlsx = $tmpBase . '/manual_dfat_upload.xlsx';
    @copy($xlsxFixture, $uploadedXlsx);
    @unlink($xlsxFixture);
    $rGoodUpload = $adminHttp(
        'POST',
        $adminSrv['base_url'] . '/admin?action=upload_dfat_xlsx',
        ['Accept: application/json', 'X-CSRF-Token: ' . $sessionCsrf],
        ['csrf_token' => $sessionCsrf, 'dfat_xlsx' => new CURLFile($uploadedXlsx, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Australian_Sanctions_Consolidated_List.xlsx')],
        $cookieFile
    );
    au_assert(
        $rGoodUpload['code'] === 200
        && ($rGoodUpload['json']['success'] ?? false) === true
        && ($rGoodUpload['json']['dfat_sync_status'] ?? '') === 'uploaded_local'
        && ((int) ($rGoodUpload['json']['dfat_entities_imported'] ?? 0)) === 1
        && ((int) ($rGoodUpload['json']['lists_counts']['au_dfat']['records'] ?? 0)) === 1
        && is_file($adminStorageDir . '/au_dfat_last_good.xlsx'),
        'POST /admin?action=upload_dfat_xlsx importa XLSX valido, persiste au_dfat_last_good.xlsx e consolida 5 blocos',
        substr($rGoodUpload['body'], 0, 260)
    );

    // Emissor de Partner / Test Session Pass (/admin?action=issue_partner_pass)
    $rPartnerUnauth = $adminHttp('POST', $adminSrv['base_url'] . '/admin?action=issue_partner_pass');
    au_assert(
        $rPartnerUnauth['code'] === 401 && ($rPartnerUnauth['json']['success'] ?? true) === false,
        'POST /admin?action=issue_partner_pass sem sessao retorna HTTP 401',
        "code={$rPartnerUnauth['code']}"
    );
    au_assert(
        str_contains($rCockpit['body'], 'id="partner-pass-form"')
        && str_contains($rCockpit['body'], 'id="btn-issue-partner-pass"')
        && str_contains($rCockpit['body'], 'submitPartnerTestPass('),
        'Cockpit /admin renderiza formulario e handler submitPartnerTestPass()'
    );

    $rPartnerBadEp = $adminHttp(
        'POST',
        $adminSrv['base_url'] . '/admin?action=issue_partner_pass',
        ['Accept: application/json', 'X-CSRF-Token: ' . $sessionCsrf],
        http_build_query([
            'csrf_token' => $sessionCsrf,
            'partner_label' => 'agentsettle',
            'credits' => 100,
            'daily_limit' => 25,
            'validity_days' => 30,
            'allowed_endpoints' => 'ofac,endpoint_fake',
        ]),
        $cookieFile
    );
    au_assert($rPartnerBadEp['code'] === 400, 'POST /admin?action=issue_partner_pass rejeita endpoint desconhecido com HTTP 400', "code={$rPartnerBadEp['code']}");

    $rPartnerOk = $adminHttp(
        'POST',
        $adminSrv['base_url'] . '/admin?action=issue_partner_pass',
        ['Accept: application/json', 'X-CSRF-Token: ' . $sessionCsrf],
        http_build_query([
            'csrf_token' => $sessionCsrf,
            'partner_label' => 'agentsettle',
            'credits' => 100,
            'daily_limit' => 25,
            'validity_days' => 30,
            'allowed_endpoints' => 'ofac,lei',
        ]),
        $cookieFile
    );
    $partnerToken = (string) ($rPartnerOk['json']['pass_token'] ?? '');
    au_assert(
        $rPartnerOk['code'] === 200
        && ($rPartnerOk['json']['success'] ?? false) === true
        && str_starts_with($partnerToken, 'pass_g402_')
        && ($rPartnerOk['json']['tier'] ?? '') === 'promo_partner_test'
        && ((int) ($rPartnerOk['json']['credits_total'] ?? 0)) === 100
        && ((int) ($rPartnerOk['json']['daily_credit_limit'] ?? 0)) === 25
        && ($rPartnerOk['json']['allowed_endpoints'] ?? []) === ['ofac', 'lei']
        && ($rPartnerOk['json']['locked_limits'] ?? false) === true,
        'POST /admin?action=issue_partner_pass emite pass promo_partner_test travado para ofac,lei',
        substr($rPartnerOk['body'], 0, 260)
    );

    $rPartnerBal = $adminHttp('GET', $adminSrv['base_url'] . '/api/v1/pass/balance', ['X-Payment: ' . $partnerToken]);
    au_assert(
        $rPartnerBal['code'] === 200
        && ((int) ($rPartnerBal['json']['credits_remaining'] ?? 0)) === 100
        && ((int) ($rPartnerBal['json']['daily_credit_limit'] ?? 0)) === 25
        && ($rPartnerBal['json']['allowed_endpoints'] ?? []) === ['ofac', 'lei']
        && !empty($rPartnerBal['json']['locked_limits']),
        'GET /api/v1/pass/balance confirma saldo e Spend Controls do Partner Test Pass',
        substr($rPartnerBal['body'], 0, 220)
    );

    $rPartnerBlockedEp = $adminHttp('GET', $adminSrv['base_url'] . '/api/v1/holidays?year=2026', ['X-Payment: ' . $partnerToken]);
    au_assert(
        $rPartnerBlockedEp['code'] === 403 && ($rPartnerBlockedEp['json']['error'] ?? '') === 'PassEndpointRestricted',
        'Partner Test Pass bloqueia endpoint fora de allowed_endpoints com HTTP 403 PassEndpointRestricted',
        substr($rPartnerBlockedEp['body'], 0, 200)
    );

    $rPartnerUnlock = $adminHttp(
        'POST',
        $adminSrv['base_url'] . '/api/v1/pass/limits',
        ['Content-Type: application/json', 'X-Payment: ' . $partnerToken],
        json_encode(['daily_credit_limit' => 500, 'allowed_endpoints' => []])
    );
    au_assert(
        $rPartnerUnlock['code'] === 403 && ($rPartnerUnlock['json']['error'] ?? '') === 'PassLimitsLocked',
        'Partner Test Pass bloqueia tentativa de alterar limites com HTTP 403 PassLimitsLocked',
        substr($rPartnerUnlock['body'], 0, 200)
    );
} finally {
    grid402_stop_server($adminSrv);
}

// Limpeza de diretorios temporarios
grid402_sanctions_remove_dir_recursive($tmpBase);
@unlink($privDir . '/abn_asic_resource_cache.json');
@unlink($privDir . '/abn_cache/abn_53004085616.json');
@unlink($privDir . '/abn_cache/acn_004085616.json');
@unlink($privDir . '/abn_cache/abn_51824753556.json');

echo "\n--------------------------------------------------\n";
echo "Resultado: {$passed} de {$total} testes aprovados.\n";
exit($passed === $total ? 0 : 1);
