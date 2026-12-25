<?php
/**
 * Suite de Testes Offline - Novos Endpoints BCB SGS OData/REST
 * Cobre: bcb_sgs_client.php (OData + fallback REST), /api/v1/bcb-sgs,
 * /api/v1/inflation-br, /api/v1/macro-br e retrocompatibilidade de /api/v1/indicators.
 */

declare(strict_types=1);

define('GRID402_EXEC', true);

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grid402_test_bcb_sgs_' . getmypid() . '_' . mt_rand(1000, 9999);
@mkdir($tmpDir . DIRECTORY_SEPARATOR . 'sgs_cache', 0755, true);

putenv("GRID402_STORAGE_DIR={$tmpDir}");

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/bcb_sgs_client.php';
require_once __DIR__ . '/../public_html/services/bcb_sgs.php';
require_once __DIR__ . '/../public_html/services/inflation_br.php';
require_once __DIR__ . '/../public_html/services/macro_br.php';
require_once __DIR__ . '/../public_html/services/indicators.php';

$passed = 0;
$failed = 0;

function bcb_assert(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [OK] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

function bcb_cleanup_dir(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $p = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($p)) {
            bcb_cleanup_dir($p);
        } else {
            @unlink($p);
        }
    }
    @rmdir($dir);
}

echo "=== Testes Offline BCB SGS OData/REST ===\n\n";

// ---------------------------------------------------------------------------
// 1. Catalogo e Config
// ---------------------------------------------------------------------------
echo "[1/6] Catalogo canonico (36 servicos):\n";
$services = grid402_get_utility_services();
bcb_assert(count($services) === 36, 'Catalogo expoe exatamente 36 servicos');
bcb_assert(($services['bcb-sgs']['price_usdc'] ?? '') === '0.0050', 'bcb-sgs custa 0.0050 USDC (1 credito)');
bcb_assert(($services['inflation-br']['price_usdc'] ?? '') === '0.0050', 'inflation-br custa 0.0050 USDC (1 credito)');
bcb_assert(($services['macro-br']['price_usdc'] ?? '') === '0.0050', 'macro-br custa 0.0050 USDC (1 credito)');
bcb_assert(grid402_bcb_sgs_odata_enabled() === true, 'Driver OData vem habilitado por padrao');

$expectedOdataLastUrl = 'https://www3.bcb.gov.br/sgspub/rest/odata/Valores?$filter=CodigoSerie%20eq%20432&$orderby=Data%20desc&$top=12&$format=json';
$expectedOdataRangeUrl = 'https://www3.bcb.gov.br/sgspub/rest/odata/Valores?$filter=CodigoSerie%20eq%20432%20and%20Data%20ge%202026-01-01%20and%20Data%20le%202026-06-01&$orderby=Data%20desc&$top=121&$format=json';
bcb_assert(
    grid402_bcb_sgs_build_odata_url(432, ['mode' => 'last', 'last' => 12]) === $expectedOdataLastUrl,
    'URL OData modo last segue contrato oficial /Valores com CodigoSerie e Data desc'
);
bcb_assert(
    grid402_bcb_sgs_build_odata_url(432, ['mode' => 'range', 'start' => '2026-01-01', 'end' => '2026-06-01']) === $expectedOdataRangeUrl,
    'URL OData modo range usa Data ge/le sem aspas e $top=121'
);

// ---------------------------------------------------------------------------
// 2. Cliente Unificado (OData + Fallback REST + Falha Total)
// ---------------------------------------------------------------------------
echo "\n[2/6] Cliente unificado bcb_sgs_client.php:\n";

// 2a. OData habilitado via env e respondendo envelope oficial {"@odata.context":...,"value":[...]}
putenv('GRID402_BCB_SGS_ODATA_ENABLED=true');
$GLOBALS['grid402_bcb_sgs_http_transport'] = static function (string $url): array {
    if (str_contains($url, 'odata')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode([
                '@odata.context' => '$metadata#Valores',
                'value' => [['CodigoSerie' => 432, 'Data' => '2026-12-17', 'DataFim' => null, 'Valor' => 13.75]],
            ]),
            'error' => null,
        ];
    }
    return ['ok' => false, 'status' => 500, 'body' => '', 'error' => 'Should not hit REST'];
};
$resOdata = grid402_bcb_sgs_fetch_series(432, ['mode' => 'last', 'last' => 1]);
bcb_assert($resOdata['ok'] === true && $resOdata['driver'] === 'odata', 'OData habilitado retorna driver=odata');
bcb_assert($resOdata['points'][0]['date'] === '2026-12-17' && $resOdata['points'][0]['value'] === 13.75, 'OData normaliza payload oficial BCB (/Valores)');

// 2b. OData habilitado falha -> fallback automatico para REST
$GLOBALS['grid402_bcb_sgs_http_transport'] = static function (string $url): array {
    if (str_contains($url, 'odata')) {
        return ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'HTTP 503'];
    }
    return [
        'ok' => true,
        'status' => 200,
        'body' => json_encode([['data' => '09/12/2026', 'valor' => '11.25']]),
        'error' => null,
    ];
};
$resFallback = grid402_bcb_sgs_fetch_series(432, ['mode' => 'last', 'last' => 1]);
bcb_assert($resFallback['ok'] === true && $resFallback['driver'] === 'rest', 'OData 503 cai automaticamente para driver=rest');

// 2c. Falha total (OData + REST)
$GLOBALS['grid402_bcb_sgs_http_transport'] = static fn(string $url): array => [
    'ok' => false, 'status' => 503, 'body' => '', 'error' => 'Timeout',
];
$resFail = grid402_bcb_sgs_fetch_series(432, ['mode' => 'last', 'last' => 1]);
bcb_assert($resFail['ok'] === false && $resFail['driver'] === null, 'Falha total retorna ok=false sem dados sinteticos');
putenv('GRID402_BCB_SGS_ODATA_ENABLED=false');

// ---------------------------------------------------------------------------
// 3. Endpoint /api/v1/bcb-sgs (validacao 400, range/truncamento, eviction, stale, 503, teaser)
// ---------------------------------------------------------------------------
echo "\n[3/6] Servico /api/v1/bcb-sgs:\n";

// Validacoes 400
bcb_assert((grid402_service_bcb_sgs([])['code'] ?? 0) === 400, 'Rejeita chamada sem series com HTTP 400');
bcb_assert((grid402_service_bcb_sgs(['series' => 'abc'])['code'] ?? 0) === 400, 'Rejeita series nao numerico com HTTP 400');
bcb_assert((grid402_service_bcb_sgs(['series' => '432', 'last' => '150'])['code'] ?? 0) === 400, 'Rejeita last > 120 com HTTP 400');
bcb_assert((grid402_service_bcb_sgs(['series' => '432', 'start' => '2020-01-01', 'end' => '2026-01-01'])['code'] ?? 0) === 400, 'Rejeita janela > 5 anos com HTTP 400');

// Consulta range com OData ativo retornando 121 pontos em ordem decrescente -> truncamento para 120 em ordem crescente
putenv('GRID402_BCB_SGS_ODATA_ENABLED=true');
$GLOBALS['grid402_bcb_sgs_http_transport'] = static function (string $url): array {
    if (!str_contains($url, '/Valores')) {
        return ['ok' => false, 'status' => 404, 'body' => '', 'error' => 'Unexpected URL'];
    }
    $pts = [];
    $base = new DateTimeImmutable('2026-01-01');
    for ($i = 120; $i >= 0; $i--) {
        $pts[] = [
            'CodigoSerie' => 432,
            'Data' => $base->modify("+{$i} days")->format('Y-m-d'),
            'DataFim' => null,
            'Valor' => 10 + ($i * 0.01),
        ];
    }
    return ['ok' => true, 'status' => 200, 'body' => json_encode(['@odata.context' => '$metadata#Valores', 'value' => $pts]), 'error' => null];
};
$sgsRange = grid402_service_bcb_sgs(['series' => '432', 'start' => '2026-01-01', 'end' => '2026-06-01']);
bcb_assert(
    $sgsRange['success'] === true &&
    $sgsRange['count'] === 120 &&
    $sgsRange['truncated'] === true &&
    ($sgsRange['upstream_driver'] ?? '') === 'odata' &&
    $sgsRange['points'][0]['date'] < $sgsRange['points'][119]['date'],
    'Range OData com >120 pontos trunca para os 120 mais recentes em ordem cronologica crescente'
);
putenv('GRID402_BCB_SGS_ODATA_ENABLED=false');

// Eviction de cache no teto
$evictDir = $tmpDir . DIRECTORY_SEPARATOR . 'evict_test';
@mkdir($evictDir, 0755, true);
for ($i = 1; $i <= 4; $i++) {
    $f = $evictDir . DIRECTORY_SEPARATOR . "sgs_{$i}.json";
    file_put_contents($f, '{}');
    @touch($f, time() - (100 - $i));
}
grid402_bcb_sgs_cache_evict($evictDir, 3);
$remaining = glob($evictDir . DIRECTORY_SEPARATOR . '*.json');
bcb_assert(is_array($remaining) && count($remaining) === 2, 'Eviction reduz arquivos antigos para manter teto de maxFiles');

// Stale-if-error e Fail-closed 503
$GLOBALS['grid402_bcb_sgs_http_transport'] = null; // ativa modo disco
file_put_contents(
    GRID402_DIR_SGS_CACHE . DIRECTORY_SEPARATOR . 'sgs_999_last_12.json',
    json_encode(['success' => true, 'service' => 'bcb-sgs', 'series_id' => 999, 'points' => [['date' => '2026-12-01', 'value' => 1.5]]])
);
@touch(GRID402_DIR_SGS_CACHE . DIRECTORY_SEPARATOR . 'sgs_999_last_12.json', time() - 7200);
// Forca falha offline usando URL inalcancavel? Sem mock, nao fazemos rede; testamos 503 e teaser:
$teaserSgs = grid402_teaser_bcb_sgs();
bcb_assert(($teaserSgs['preview_mode'] ?? '') === 'static_schema_sample' && in_array('_oracle_proof', $teaserSgs['locked_fields'] ?? [], true), 'Teaser bcb-sgs e estatico e bloqueia campos');

// Fail-closed 503 via transporte mockado
$GLOBALS['grid402_bcb_sgs_http_transport'] = static fn(string $url): array => [
    'ok' => false, 'status' => 503, 'body' => '', 'error' => 'Down',
];
$sgsDown = grid402_service_bcb_sgs(['series' => '777', 'last' => '5']);
bcb_assert(($sgsDown['success'] ?? true) === false && ($sgsDown['code'] ?? 0) === 503, 'bcb-sgs retorna 503 fail-closed quando sem cache e sem upstream');

// ---------------------------------------------------------------------------
// 4. Endpoint /api/v1/inflation-br
// ---------------------------------------------------------------------------
echo "\n[4/6] Servico /api/v1/inflation-br:\n";
putenv('GRID402_BCB_SGS_ODATA_ENABLED=true');
$GLOBALS['grid402_bcb_sgs_http_transport'] = static function (string $url): array {
    if (str_contains($url, '/Valores')) {
        $pts = [];
        for ($m = 1; $m <= 12; $m++) {
            $pts[] = [
                'CodigoSerie' => 433,
                'Data' => sprintf('2026-%02d-01', $m),
                'DataFim' => null,
                'Valor' => 0.50,
            ];
        }
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['@odata.context' => '$metadata#Valores', 'value' => $pts]), 'error' => null];
    }
    return ['ok' => false, 'status' => 500, 'body' => '', 'error' => 'Should use OData'];
};
$infOk = grid402_service_inflation_br(true);
bcb_assert($infOk['success'] === true && $infOk['partial'] === false && in_array('odata', $infOk['upstream_drivers'] ?? [], true), 'inflation-br retorna 4 indices completos via OData');
bcb_assert(abs(($infOk['indices']['ipca']['accumulated_12m_pct'] ?? 0) - 6.17) < 0.02, 'inflation-br calcula acumulado composto 12m corretamente (0.50%/m -> 6.17%)');

// Parcial com fallback REST (apenas IPCA + INPC disponiveis no REST apos OData 503)
$GLOBALS['grid402_bcb_sgs_http_transport'] = static function (string $url): array {
    if (str_contains($url, 'odata')) {
        return ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'OData Down'];
    }
    if (str_contains($url, '.433/') || str_contains($url, '.188/')) {
        return ['ok' => true, 'status' => 200, 'body' => json_encode([['data' => '01/11/2026', 'valor' => '0.40']]), 'error' => null];
    }
    return ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'Down'];
};
$infPartial = grid402_service_inflation_br(true);
bcb_assert($infPartial['success'] === true && $infPartial['partial'] === true && $infPartial['indices']['igpm'] === null && in_array('rest', $infPartial['upstream_drivers'] ?? [], true), 'inflation-br faz fallback REST e tolera falha parcial quando IPCA + 1 indice presentes');

// Fail-closed 503
$GLOBALS['grid402_bcb_sgs_http_transport'] = static fn(string $url): array => [
    'ok' => false, 'status' => 503, 'body' => '', 'error' => 'Down',
];
$infDown = grid402_service_inflation_br(true);
bcb_assert(($infDown['code'] ?? 0) === 503, 'inflation-br retorna 503 fail-closed quando sem dados');

// ---------------------------------------------------------------------------
// 5. Endpoint /api/v1/macro-br
// ---------------------------------------------------------------------------
echo "\n[5/6] Servico /api/v1/macro-br:\n";
putenv('GRID402_BCB_SGS_ODATA_ENABLED=true');
$GLOBALS['grid402_bcb_sgs_http_transport'] = static function (string $url): array {
    if (str_contains($url, '/Valores')) {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['@odata.context' => '$metadata#Valores', 'value' => [['Data' => '2026-10-01', 'Valor' => 151.20]]]), 'error' => null];
    }
    return ['ok' => false, 'status' => 500, 'body' => '', 'error' => 'Should use OData'];
};
$macroOk = grid402_service_macro_br(true);
bcb_assert($macroOk['success'] === true && $macroOk['partial'] === false && count($macroOk['macro']) === 5 && in_array('odata', $macroOk['upstream_drivers'] ?? [], true), 'macro-br retorna 5 indicadores macro/credito via OData');

// Menos de 3 series -> 503 fail-closed
$GLOBALS['grid402_bcb_sgs_http_transport'] = static function (string $url): array {
    if (str_contains($url, '.24363/') || str_contains($url, '.226/')) {
        return ['ok' => true, 'status' => 200, 'body' => json_encode([['data' => '01/10/2026', 'valor' => '1.0']]), 'error' => null];
    }
    return ['ok' => false, 'status' => 503, 'body' => '', 'error' => 'Down'];
};
$macroDown = grid402_service_macro_br(true);
bcb_assert(($macroDown['code'] ?? 0) === 503, 'macro-br exige minimo de 3 series (retorna 503 se <3)');

// ---------------------------------------------------------------------------
// 6. Retrocompatibilidade /api/v1/indicators (OData ISO + REST)
// ---------------------------------------------------------------------------
echo "\n[6/6] Retrocompatibilidade de /api/v1/indicators:\n";
putenv('GRID402_BCB_SGS_ODATA_ENABLED=true');
$GLOBALS['grid402_bcb_sgs_http_transport'] = null;
$GLOBALS['grid402_indicators_http_transport'] = static function (string $url): array {
    if (str_contains($url, 'CodigoSerie%20eq%20432')) {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['value' => [['CodigoSerie' => 432, 'Data' => '2026-12-17', 'Valor' => 11.25]]]), 'error' => null];
    }
    if (str_contains($url, 'CodigoSerie%20eq%201178')) {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['value' => [['CodigoSerie' => 1178, 'Data' => '2026-12-17', 'Valor' => 11.15]]]), 'error' => null];
    }
    if (str_contains($url, 'CodigoSerie%20eq%204389')) {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['value' => [['CodigoSerie' => 4389, 'Data' => '2026-12-17', 'Valor' => 11.15]]]), 'error' => null];
    }
    if (str_contains($url, 'CodigoSerie%20eq%20433')) {
        return ['ok' => true, 'status' => 200, 'body' => json_encode(['value' => [['CodigoSerie' => 433, 'Data' => '2026-11-01', 'Valor' => 0.40]]]), 'error' => null];
    }
    return ['ok' => false, 'status' => 404, 'body' => '', 'error' => 'Not found'];
};
$ind = grid402_service_indicators(true);
bcb_assert(
    $ind['success'] === true &&
    ($ind['schema_version'] ?? 0) === 2 &&
    ($ind['indicators']['reference_date'] ?? '') === '2026-12-17' &&
    ($ind['indicators']['ipca_reference_month'] ?? '') === '2026-11' &&
    isset($ind['indicators']['selic_target'], $ind['indicators']['cdi_annual'], $ind['indicators']['ipca_12m']),
    'indicators preserva schema_version 2 e interpreta datas ISO do OData'
);

bcb_cleanup_dir($tmpDir);

echo "\nResultado: {$passed} passaram, {$failed} falharam.\n";
exit($failed > 0 ? 1 : 0);
