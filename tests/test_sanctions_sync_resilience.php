<?php
/**
 * Suite Offline Deterministica — Resiliencia do Sincronizador de Sancoes
 *
 * Cobre:
 * 1. Deteccao de pagina HTML de manutencao (ex.: sorry.ec.europa.eu) nos parsers XML sem erro criptico xmlParseEntityRef.
 * 2. Modo live sem indice previo + upstream EU retornando HTML -> falha fechado (fail-closed) com mensagem clara.
 * 3. Modo live com indice previo + upstream EU retornando HTML -> preserva 100% dos registros/sha256/fetched_at de eu_fsfi via cached_fallback enquanto atualiza OFAC/UN/UK.
 * 4. Freshness honesto: cached_fallback com fetched_at > 72h marca freshness_status=STALE e stale_dataset_warning=true.
 * 5. Falha total em modo live (todas as 4 fontes obrigatorias falhando) aborta e preserva synced_at e dataset_sha256 anteriores.
 * 6. Modo fixture (--from-dir) com HTML em eu_fsfi.xml continua falhando fechado e preservando o indice anterior.
 */

declare(strict_types=1);

define('GRID402_EXEC', true);
define('GRID402_TESTING', true);

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/sanctions_index.php';
require_once __DIR__ . '/../public_html/sync_sanctions.php';
require_once __DIR__ . '/helpers_server.php';

$passed = 0;
$total = 0;

function sr_assert(bool $cond, string $msg, string $detail = ''): void {
    global $passed, $total;
    $total++;
    if ($cond) {
        $passed++;
        echo "  [OK] {$msg}\n";
    } else {
        echo "  [FAIL] {$msg}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

$tmpBase = sys_get_temp_dir() . '/grid402_sync_resilience_' . bin2hex(random_bytes(5));
mkdir($tmpBase, 0775, true);
mkdir($tmpBase . '/fixtures', 0775, true);

$sorryHtml = "<!DOCTYPE html>\n<html lang=\"en\">\n<head><meta charset=\"utf-8\" /><title>Server temporarily unavailable</title></head>\n<body><script>var u='https://example.com?a=1&b=2';</script><p>Maintenance</p></body>\n</html>";

$ofacXmlV1 = '<sdnList><sdnEntry><uid>1001</uid><lastName>OFAC TEST CORP</lastName><sdnType>Entity</sdnType><programList><program>SDGT</program></programList></sdnEntry></sdnList>';
$ofacXmlV2 = '<sdnList><sdnEntry><uid>1001</uid><lastName>OFAC TEST CORP</lastName><sdnType>Entity</sdnType><programList><program>SDGT</program></programList></sdnEntry><sdnEntry><uid>1002</uid><lastName>OFAC UPDATED CORP</lastName><sdnType>Entity</sdnType><programList><program>NPWMD</program></programList></sdnEntry></sdnList>';
$unXml = '<CONSOLIDATED_LIST><ENTITIES><ENTITY><DATAID>2001</DATAID><FIRST_NAME>UN TEST ENTITY</FIRST_NAME><UN_LIST_TYPE>DPRK</UN_LIST_TYPE></ENTITY></ENTITIES></CONSOLIDATED_LIST>';
$euXml = '<export><sanctionEntity logicalId="3001"><subjectType code="enterprise"/><nameAlias wholeName="EU PRESERVED LOGISTICS SA"/><regulation programme="SYR"/></sanctionEntity><sanctionEntity logicalId="3002"><subjectType code="enterprise"/><nameAlias wholeName="EU SECOND ENTITY GMBH"/><regulation programme="RUS"/></sanctionEntity></export>';
$ukXml = '<Designations><Designation><UniqueID>4001</UniqueID><Names><Name><Name6>UK TEST HOLDINGS LTD</Name6><NameType>Primary Name</NameType></Name></Names><IndividualEntityShip>Entity</IndividualEntityShip><RegimeName>UK</RegimeName></Designation></Designations>';

$routerPath = $tmpBase . '/mock_feeds_router.php';
$modeFile = $tmpBase . '/mock_mode.txt';
file_put_contents($modeFile, 'eu_html');

$routerCode = <<<'PHP'
<?php
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$modeFile = getenv('GRID402_MOCK_MODE_FILE');
$mode = ($modeFile && is_file($modeFile)) ? trim((string) file_get_contents($modeFile)) : 'eu_html';

if ($uri === '/health') {
    header('Content-Type: text/plain');
    echo 'ok';
    exit;
}

if ($mode === 'all_fail') {
    if ($uri === '/eu.xml') {
        header('Content-Type: text/html; charset=utf-8');
        echo "<!DOCTYPE html><html><head><title>Server temporarily unavailable</title></head><body>var x='a&b';</body></html>";
        exit;
    }
    http_response_code(503);
    header('Content-Type: text/plain');
    echo 'Upstream down';
    exit;
}

if ($uri === '/ofac.xml') {
    header('Content-Type: application/xml');
    echo ($mode === 'v1')
        ? '<sdnList><sdnEntry><uid>1001</uid><lastName>OFAC TEST CORP</lastName><sdnType>Entity</sdnType><programList><program>SDGT</program></programList></sdnEntry></sdnList>'
        : '<sdnList><sdnEntry><uid>1001</uid><lastName>OFAC TEST CORP</lastName><sdnType>Entity</sdnType><programList><program>SDGT</program></programList></sdnEntry><sdnEntry><uid>1002</uid><lastName>OFAC UPDATED CORP</lastName><sdnType>Entity</sdnType><programList><program>NPWMD</program></programList></sdnEntry></sdnList>';
    exit;
}

if ($uri === '/un.xml') {
    header('Content-Type: application/xml');
    echo '<CONSOLIDATED_LIST><ENTITIES><ENTITY><DATAID>2001</DATAID><FIRST_NAME>UN TEST ENTITY</FIRST_NAME><UN_LIST_TYPE>DPRK</UN_LIST_TYPE></ENTITY></ENTITIES></CONSOLIDATED_LIST>';
    exit;
}

if ($uri === '/uk.xml') {
    header('Content-Type: application/xml');
    echo '<Designations><Designation><UniqueID>4001</UniqueID><Names><Name><Name6>UK TEST HOLDINGS LTD</Name6><NameType>Primary Name</NameType></Name></Names><IndividualEntityShip>Entity</IndividualEntityShip><RegimeName>UK</RegimeName></Designation></Designations>';
    exit;
}

if ($uri === '/eu.xml') {
    if ($mode === 'eu_cookie_307') {
        if (($_COOKIE['FSD_SESSIONID'] ?? '') !== 'test123') {
            header('HTTP/1.1 307 Temporary Redirect');
            header('Set-Cookie: FSD_SESSIONID=test123; Path=/');
            header('Location: /eu.xml');
            exit;
        }
        header('Content-Type: application/xml');
        echo '<export><sanctionEntity logicalId="3001"><subjectType code="enterprise"/><nameAlias wholeName="EU PRESERVED LOGISTICS SA"/><regulation programme="SYR"/></sanctionEntity><sanctionEntity logicalId="3002"><subjectType code="enterprise"/><nameAlias wholeName="EU SECOND ENTITY GMBH"/><regulation programme="RUS"/></sanctionEntity></export>';
        exit;
    }
    if ($mode === 'v1') {
        header('Content-Type: application/xml');
        echo '<export><sanctionEntity logicalId="3001"><subjectType code="enterprise"/><nameAlias wholeName="EU PRESERVED LOGISTICS SA"/><regulation programme="SYR"/></sanctionEntity><sanctionEntity logicalId="3002"><subjectType code="enterprise"/><nameAlias wholeName="EU SECOND ENTITY GMBH"/><regulation programme="RUS"/></sanctionEntity></export>';
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE html>\n<html lang=\"en\">\n<head><title>Server temporarily unavailable</title></head>\n<body><script>var u='https://example.com?a=1&b=2';</script></body>\n</html>";
    exit;
}

if ($uri === '/dfat.xlsx') {
    http_response_code(404);
    exit;
}

http_response_code(404);
PHP;
file_put_contents($routerPath, $routerCode);

$srv = null;
$origEnv = [
    'GRID402_SANCTIONS_OFAC_URL' => getenv('GRID402_SANCTIONS_OFAC_URL'),
    'GRID402_SANCTIONS_UN_URL' => getenv('GRID402_SANCTIONS_UN_URL'),
    'GRID402_SANCTIONS_EU_URL' => getenv('GRID402_SANCTIONS_EU_URL'),
    'GRID402_SANCTIONS_UK_URL' => getenv('GRID402_SANCTIONS_UK_URL'),
    'GRID402_SANCTIONS_DFAT_URL' => getenv('GRID402_SANCTIONS_DFAT_URL'),
];

try {
    echo "=== Teste de Resiliencia do Sincronizador de Sancoes ===\n\n";

    echo "[1/5] Deteccao de HTML nos parsers XML...\n";
    $htmlFile = $tmpBase . '/sorry.html';
    file_put_contents($htmlFile, $sorryHtml);
    $euParseErr = '';
    try {
        grid402_sanctions_parse_eu_xml($htmlFile);
    } catch (Throwable $e) {
        $euParseErr = $e->getMessage();
    }
    sr_assert(
        $euParseErr !== ''
            && str_contains($euParseErr, 'HTML')
            && str_contains($euParseErr, 'Server temporarily unavailable')
            && !str_contains($euParseErr, 'xmlParseEntityRef'),
        'grid402_sanctions_parse_eu_xml rejeita pagina HTML com mensagem clara sem xmlParseEntityRef',
        "err={$euParseErr}"
    );

    $srv = grid402_start_server([
        'docroot' => $tmpBase,
        'router' => $routerPath,
        'probe' => '/health',
        'env' => [
            'GRID402_MOCK_MODE_FILE' => $modeFile,
        ],
    ]);

    putenv('GRID402_SANCTIONS_OFAC_URL=' . $srv['base_url'] . '/ofac.xml');
    putenv('GRID402_SANCTIONS_UN_URL=' . $srv['base_url'] . '/un.xml');
    putenv('GRID402_SANCTIONS_EU_URL=' . $srv['base_url'] . '/eu.xml');
    putenv('GRID402_SANCTIONS_UK_URL=' . $srv['base_url'] . '/uk.xml');
    putenv('GRID402_SANCTIONS_DFAT_URL=' . $srv['base_url'] . '/dfat.xlsx');

    echo "\n[2/5] Modo live sem indice previo + EU retornando HTML falha fechado...\n";
    $idxEmpty = $tmpBase . '/idx_empty';
    file_put_contents($modeFile, 'eu_html');
    $liveNoIdxErr = '';
    try {
        grid402_run_sanctions_sync(null, $idxEmpty);
    } catch (Throwable $e) {
        $liveNoIdxErr = $e->getMessage();
    }
    sr_assert(
        $liveNoIdxErr !== '' && str_contains($liveNoIdxErr, 'HTML') && !is_file($idxEmpty . '/manifest.json'),
        'Sync live sem indice previo falha fechado com erro de HTML sem gravar indice parcial',
        "err={$liveNoIdxErr}"
    );

    echo "\n[3/5] Modo live com indice previo + EU em manutencao preserva EU via cached_fallback e atualiza demais...\n";
    $idxResilient = $tmpBase . '/idx_resilient';
    file_put_contents($modeFile, 'v1');
    $syncV1 = grid402_run_sanctions_sync(null, $idxResilient, '2026-12-17T10:00:00Z');
    $euShaV1 = (string) ($syncV1['manifest']['sources']['eu_fsfi']['source_sha256'] ?? '');
    sr_assert(
        !empty($syncV1['ok']) && ($syncV1['manifest']['total_entities'] ?? 0) === 5 && empty($syncV1['degraded_sources']),
        'Sync inicial v1 grava 5 entidades sem fontes degradadas'
    );

    file_put_contents($modeFile, 'eu_html');
    $syncV2 = grid402_run_sanctions_sync(null, $idxResilient, '2026-12-17T20:00:00Z');
    $m2 = $syncV2['manifest'] ?? [];
    $euMeta2 = $m2['sources']['eu_fsfi'] ?? [];
    $euFound1 = grid402_sanctions_lookup_entity('EU PRESERVED LOGISTICS SA', $idxResilient);
    $euFound2 = grid402_sanctions_lookup_entity('EU SECOND ENTITY GMBH', $idxResilient);
    $ofacUpdated = grid402_sanctions_lookup_entity('OFAC UPDATED CORP', $idxResilient);
    sr_assert(
        !empty($syncV2['ok'])
            && ($m2['total_entities'] ?? 0) === 6
            && ($euMeta2['records_count'] ?? 0) === 2
            && ($euMeta2['source_sha256'] ?? '') === $euShaV1
            && ($euMeta2['fetched_at'] ?? '') === '2026-12-17T10:00:00Z'
            && ($euMeta2['sync_status'] ?? '') === 'cached_fallback'
            && !empty($syncV2['degraded_sources']['eu_fsfi'])
            && count($euFound1) === 1
            && count($euFound2) === 1
            && count($ofacUpdated) === 1,
        'Sync com EU indisponivel atualiza OFAC/UN/UK e preserva 100% da UE (sha256, fetched_at e entidades)'
    );

    $sumFresh = grid402_sanctions_index_summary($idxResilient, strtotime('2026-12-17T20:30:00Z'));
    $sumStale = grid402_sanctions_index_summary($idxResilient, strtotime('2026-12-20T12:00:00Z'));
    sr_assert(
        ($sumFresh['freshness_status'] ?? '') === 'FRESH'
            && !empty($sumFresh['degraded_sources']['eu_fsfi'])
            && ($sumStale['freshness_status'] ?? '') === 'STALE'
            && ($sumStale['stale_dataset_warning'] ?? false) === true,
        'Summary expoe degraded_sources e marca STALE quando fetched_at da fonte em fallback excede 72h',
        'fresh=' . ($sumFresh['freshness_status'] ?? '') . ' stale=' . ($sumStale['freshness_status'] ?? '')
    );

    echo "\n[4/5] Falha total em modo live aborta e preserva indice anterior intacto...\n";
    $shaBeforeAllFail = (string) ($m2['dataset_sha256'] ?? '');
    file_put_contents($modeFile, 'all_fail');
    $allFailErr = '';
    try {
        grid402_run_sanctions_sync(null, $idxResilient, '2026-12-18T00:00:00Z');
    } catch (Throwable $e) {
        $allFailErr = $e->getMessage();
    }
    $afterAllFail = grid402_sanctions_read_manifest($idxResilient);
    sr_assert(
        $allFailErr !== ''
            && ($afterAllFail['dataset_sha256'] ?? '') === $shaBeforeAllFail
            && ($afterAllFail['synced_at'] ?? '') === '2026-12-17T20:00:00Z',
        'Falha total de todas as fontes obrigatorias aborta e preserva synced_at e dataset_sha256 anteriores',
        "err={$allFailErr}"
    );

    echo "\n[5/5] Modo fixture (--from-dir) com HTML em eu_fsfi.xml continua falhando fechado...\n";
    file_put_contents($tmpBase . '/fixtures/ofac_sdn.xml', $ofacXmlV1);
    file_put_contents($tmpBase . '/fixtures/un_consolidated.xml', $unXml);
    file_put_contents($tmpBase . '/fixtures/eu_fsfi.xml', $sorryHtml);
    file_put_contents($tmpBase . '/fixtures/uk_ofsi.xml', $ukXml);
    $fxErr = '';
    try {
        grid402_run_sanctions_sync($tmpBase . '/fixtures', $idxResilient, '2026-12-18T01:00:00Z');
    } catch (Throwable $e) {
        $fxErr = $e->getMessage();
    }
    $afterFx = grid402_sanctions_read_manifest($idxResilient);
    sr_assert(
        $fxErr !== ''
            && str_contains($fxErr, 'HTML')
            && ($afterFx['dataset_sha256'] ?? '') === $shaBeforeAllFail,
        'Modo fixture nao usa fallback silencioso e preserva indice anterior em caso de HTML',
        "err={$fxErr}"
    );

    echo "\n[6/6] Redirect HTTP 307 com Set-Cookie de sessao resolve sem loop...\n";
    $idxCookie = $tmpBase . '/idx_cookie';
    file_put_contents($modeFile, 'eu_cookie_307');
    $syncCookie = grid402_run_sanctions_sync(null, $idxCookie, '2026-12-18T12:00:00Z');
    sr_assert(
        !empty($syncCookie['ok'])
            && ($syncCookie['manifest']['sources']['eu_fsfi']['sync_status'] ?? '') === 'synced'
            && ($syncCookie['manifest']['sources']['eu_fsfi']['records_count'] ?? 0) === 2
            && empty($syncCookie['degraded_sources']),
        'Download com HTTP 307 + Set-Cookie usa cookie jar em memoria e sincroniza eu_fsfi com sucesso'
    );
} finally {
    if ($srv !== null) {
        grid402_stop_server($srv);
    }
    foreach ($origEnv as $k => $v) {
        if ($v === false) {
            putenv($k);
        } else {
            putenv("{$k}={$v}");
        }
    }
    grid402_sanctions_remove_dir_recursive($tmpBase);
}

echo "\nResultado: {$passed}/{$total} assercoes aprovadas.\n";
exit($passed === $total ? 0 : 1);
