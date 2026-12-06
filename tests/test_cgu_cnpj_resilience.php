<?php
/**
 * Grid402 - Suíte de Verificação OpenSpec: add-cgu-cnpj-resilience
 *
 * Cobre todos os cenários GIVEN/WHEN/THEN das 2 delta specs:
 * 1. legal-compliance-governance:
 *    - Ingestão ZIP/CSV CGU (CEIS + CNEP) descarta 100% dos CPFs (Zero-PII) e indexa apenas PJs
 *    - Falha no download CGU preserva índice anterior válido e não quebra sync_sanctions.php
 * 2. open-data-utilities:
 *    - Lookup em índice local fresco (<= 48h) em <5ms com source_mode="local_index", stale=false, data_as_of
 *    - Fallback online paralelo (curl_multi / transport) quando índice ausente ou > 48h (source_mode="live_api")
 *    - Política stale-if-error CGU: <= 72h retorna HTTP 200 (stale=true, stale_reason, source_mode="stale_cache", data_as_of); > 72h / sem cache retorna 503 fail-closed
 *    - 3º fallback publica.cnpj.ws em cnpj.php (PJ sem QSA + MEI 213-5 com minimização LGPD)
 *    - Política stale-if-error CNPJ: <= 30d retorna HTTP 200 (stale=true, source_mode="stale_cache", data_as_of); > 30d retorna 502 fail-closed
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers_x402_exact.php';
$tmpDir = t_bootstrap('settle');

$indexDir = $tmpDir . DIRECTORY_SEPARATOR . 'sanctions_index';
@mkdir($indexDir, 0775, true);
$GLOBALS['grid402_cgu_index_dir_override'] = $indexDir;
$GLOBALS['grid402_sanctions_index_dir_override'] = $indexDir;

putenv('GRID402_DISABLE_TELEGRAM=1');
putenv('GRID402_CGU_API_KEY=test_cgu_key_123');

require_once __DIR__ . '/../public_html/services/cgu_index.php';
require_once __DIR__ . '/../public_html/services/compliance.php';
require_once __DIR__ . '/../public_html/services/cnpj.php';
require_once __DIR__ . '/../public_html/sync_sanctions.php';

$passed = 0;
$failed = 0;

function ccr_assert(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$label}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$label}\n";
        $failed++;
    }
}

/**
 * Cria um arquivo PKZIP valido (metodo Store=0) sem depender da extensao ZipArchive.
 */
function ccr_create_zip_single_file(string $zipPath, string $entryName, string $content): void {
    $crc = crc32($content) & 0xFFFFFFFF;
    $len = strlen($content);
    $nameLen = strlen($entryName);

    $localHeader = "\x50\x4b\x03\x04"
        . pack('vvvvvVVVvv', 20, 0, 0, 0, 0, $crc, $len, $len, $nameLen, 0)
        . $entryName
        . $content;

    $cdOffset = strlen($localHeader);
    $centralDir = "\x50\x4b\x01\x02"
        . pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 0, 0, 0, $crc, $len, $len, $nameLen, 0, 0, 0, 0, 0, 0)
        . $entryName;
    $cdSize = strlen($centralDir);

    $eocd = "\x50\x4b\x05\x06"
        . pack('vvvvVVv', 0, 0, 1, 1, $cdSize, $cdOffset, 0);

    file_put_contents($zipPath, $localHeader . $centralDir . $eocd);
}

echo "=== SUITE DE VERIFICACAO: BLINDAGEM RESILIENCIA CGU & CNPJ ===\n\n";

// -----------------------------------------------------------------------------
// 1. Ingestão ZIP/CSV CGU descarta 100% dos CPFs (Zero-PII) e indexa PJs
// -----------------------------------------------------------------------------
echo "[1/7] Testando ingestao ZIP/CSV CGU (Zero-PII / descarte de CPFs):\n";
$fixtureDir = $tmpDir . DIRECTORY_SEPARATOR . 'cgu_fixtures';
@mkdir($fixtureDir, 0775, true);

// CNPJs válidos matematicamente: 00000000000191 (BB), 11222333000181
$ceisCsv = "\"CADASTRO\";\"CÓDIGO DA SANÇÃO\";\"TIPO DE PESSOA\";\"CPF OU CNPJ DO SANCIONADO\";\"NOME DO SANCIONADO\";\"CATEGORIA DA SANÇÃO\";\"DATA INÍCIO SANÇÃO\";\"DATA FINAL SANÇÃO\";\"ABRAGÊNCIA DA SANÇÃO\";\"ÓRGÃO SANCIONADOR\"\n"
    . "\"CEIS\";\"1\";\"F\";\"12345678909\";\"JOAO PESSOA FISICA\";\"Impedimento\";\"01/01/2024\";\"01/01/2027\";\"Nacional\";\"TRF1\"\n"
    . "\"CEIS\";\"2\";\"F\";\"98765432100\";\"MARIA CPF\";\"Impedimento\";\"01/01/2024\";\"01/01/2027\";\"Nacional\";\"TRF2\"\n"
    . "\"CEIS\";\"3\";\"J\";\"11.222.333/0001-81\";\"EMPRESA ALVO TESTE LTDA\";\"Inidoneidade\";\"10/03/2025\";\"10/03/2028\";\"Em todo o território nacional\";\"Controladoria-Geral da União\"\n";

$cnepCsv = "\"CADASTRO\";\"CÓDIGO DA SANÇÃO\";\"TIPO DE PESSOA\";\"CPF OU CNPJ DO SANCIONADO\";\"NOME DO SANCIONADO\";\"CATEGORIA DA SANÇÃO\";\"DATA INÍCIO SANÇÃO\";\"DATA FINAL SANÇÃO\";\"ABRAGÊNCIA DA SANÇÃO\";\"ÓRGÃO SANCIONADOR\"\n"
    . "\"CNEP\";\"10\";\"F\";\"11122233344\";\"FULANO CPF\";\"Multa\";\"05/05/2024\";\"\";\"Nacional\";\"CGU\"\n"
    . "\"CNEP\";\"11\";\"J\";\"11222333000181\";\"EMPRESA ALVO TESTE LTDA\";\"Multa Lei Anticorrupcao\";\"12/04/2025\";\"12/04/2030\";\"Nacional\";\"Ministério da Fazenda\"\n";

ccr_create_zip_single_file($fixtureDir . DIRECTORY_SEPARATOR . '20261202_CEIS.zip', '20261202_CEIS.csv', $ceisCsv);
ccr_create_zip_single_file($fixtureDir . DIRECTORY_SEPARATOR . '20261202_CNEP.zip', '20261202_CNEP.csv', $cnepCsv);

$syncRes = grid402_cgu_sync_index($fixtureDir, $indexDir, '20261202');
$indexRaw = (string) @file_get_contents(grid402_cgu_index_file($indexDir));

ccr_assert(!empty($syncRes['ok']), 'Sincronizacao CGU via ZIPs fixture concluiu com ok=true');
ccr_assert(
    (int) ($syncRes['counts']['ceis_pj'] ?? 0) === 1
    && (int) ($syncRes['counts']['cnep_pj'] ?? 0) === 1
    && (int) ($syncRes['counts']['skipped_cpf'] ?? 0) === 3
    && (int) ($syncRes['counts']['total_cnpjs'] ?? 0) === 1,
    'Contagem indexou 1 CEIS PJ, 1 CNEP PJ e descartou 3 CPFs'
);
ccr_assert(
    !str_contains($indexRaw, '12345678909')
    && !str_contains($indexRaw, '98765432100')
    && !str_contains($indexRaw, '11122233344')
    && !str_contains($indexRaw, 'JOAO PESSOA FISICA'),
    'Politica Zero-PII: nenhum CPF ou nome de PF foi gravado em cgu_ceis_cnep_index.json'
);

// -----------------------------------------------------------------------------
// 2. Falha no download CGU preserva índice válido anterior
// -----------------------------------------------------------------------------
echo "\n[2/7] Testando preservacao do indice valido anterior em falha de download CGU:\n";
$GLOBALS['grid402_cgu_download_transport'] = static function (string $reg, string $url, string $destPath): array {
    return ['ok' => false, 'status' => 503, 'error' => 'Simulated CGU Download Outage'];
};
$failSync = grid402_cgu_sync_index(null, $indexDir, '20261202');
unset($GLOBALS['grid402_cgu_download_transport']);

ccr_assert(
    ($failSync['ok'] ?? true) === false && !empty($failSync['preserved_previous']),
    'Falha total de download retorna ok=false mantendo preserved_previous=true'
);
ccr_assert(
    str_contains((string) @file_get_contents(grid402_cgu_index_file($indexDir)), '11222333000181'),
    'Indice anterior valido permanece intacto em disco apos falha de sync'
);

// -----------------------------------------------------------------------------
// 3. Lookup local fresco (<= 48h) em <5ms sem acionar API HTTP
// -----------------------------------------------------------------------------
echo "\n[3/7] Testando lookup em indice local fresco (<= 48h) sem chamar API:\n";
$httpCalled = 0;
$GLOBALS['grid402_compliance_http_transport'] = static function (string $ep, string $cleanCnpj, string $apiKey) use (&$httpCalled): array {
    $httpCalled++;
    return ['ok' => false, 'status' => 500, 'data' => null, 'error' => 'Should not be called'];
};

// Primeira leitura aquece cache em memoria; segunda mede lookup puro
grid402_service_sanctions('11222333000181');
$t0 = hrtime(true);
$hitRes = grid402_service_sanctions('11222333000181');
$elapsedMs = (hrtime(true) - $t0) / 1e6;

$cleanRes = grid402_service_sanctions('00000000000191');
unset($GLOBALS['grid402_compliance_http_transport']);

ccr_assert($httpCalled === 0, 'Consulta via indice local fresco nao dispara chamadas HTTP na API CGU');
ccr_assert(
    !empty($hitRes['success'])
    && !empty($hitRes['has_sanctions'])
    && (int) ($hitRes['total_sanctions'] ?? 0) === 2
    && ($hitRes['source_mode'] ?? '') === 'local_index'
    && ($hitRes['stale'] ?? true) === false
    && !empty($hitRes['data_as_of']),
    'CNPJ sancionado retorna source_mode=local_index, stale=false, total_sanctions=2 (CEIS+CNEP) e data_as_of'
);
ccr_assert($elapsedMs < 5.0, sprintf('Lookup local em %.3fms (< 5ms)', $elapsedMs));
ccr_assert(
    !empty($cleanRes['success']) && ($cleanRes['has_sanctions'] ?? true) === false && ($cleanRes['source_mode'] ?? '') === 'local_index',
    'CNPJ limpo no indice local retorna has_sanctions=false e source_mode=local_index'
);

// -----------------------------------------------------------------------------
// 4. Fallback online paralelo quando índice > 48h ou ausente (source_mode=live_api)
// -----------------------------------------------------------------------------
echo "\n[4/7] Testando fallback online quando indice > 48h (live_api):\n";
// Envelhece indice local para 60h (> 48h e <= 72h)
$idxFile = grid402_cgu_index_file($indexDir);
$idxDecoded = json_decode((string) file_get_contents($idxFile), true);
$idxDecoded['updated_ts'] = time() - (60 * 3600);
$idxDecoded['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', (int) $idxDecoded['updated_ts']);
file_put_contents($idxFile, json_encode($idxDecoded));
grid402_cgu_reset_memory_cache();

$calledEps = [];
$GLOBALS['grid402_compliance_http_transport'] = static function (string $ep, string $cleanCnpj, string $apiKey) use (&$calledEps): array {
    $calledEps[] = $ep;
    if ($ep === 'ceis') {
        return ['ok' => true, 'status' => 200, 'data' => [['cadastro' => ['nome' => 'CEIS'], 'orgaoSancionador' => ['nome' => 'TCU'], 'tipoSancao' => ['descricao' => 'Live Sanction']]], 'error' => null];
    }
    return ['ok' => true, 'status' => 200, 'data' => [], 'error' => null];
};

$liveRes = grid402_service_sanctions('11222333000181');
unset($GLOBALS['grid402_compliance_http_transport']);

ccr_assert(
    in_array('ceis', $calledEps, true) && in_array('cnep', $calledEps, true)
    && !empty($liveRes['success'])
    && ($liveRes['source_mode'] ?? '') === 'live_api'
    && ($liveRes['stale'] ?? true) === false,
    'Com indice > 48h, aciona CEIS e CNEP e retorna source_mode=live_api, stale=false'
);

// -----------------------------------------------------------------------------
// 5. Política stale-if-error na CGU (<= 72h vs > 72h fail-closed 503)
// -----------------------------------------------------------------------------
echo "\n[5/7] Testando politica stale-if-error CGU (<= 72h vs > 72h fail-closed):\n";
// Envelhece sanctions_11222333000181.json para 10h (> 6h cache TTL e <= 72h stale TTL)
$itemCacheFile = GRID402_PRIVATE_DIR . '/sanctions_11222333000181.json';
touch($itemCacheFile, time() - (10 * 3600));

$GLOBALS['grid402_compliance_http_transport'] = static function (string $ep, string $cleanCnpj, string $apiKey): array {
    return ['ok' => false, 'status' => 429, 'data' => null, 'error' => 'Rate limited 429'];
};
$staleCguItem = grid402_service_sanctions('11222333000181');
ccr_assert(
    !empty($staleCguItem['success'])
    && ($staleCguItem['stale'] ?? false) === true
    && ($staleCguItem['stale_reason'] ?? '') === 'upstream_unavailable'
    && ($staleCguItem['source_mode'] ?? '') === 'stale_cache'
    && !empty($staleCguItem['data_as_of']),
    'Cache de CNPJ vencido ha 10h + API 429 retorna stale=true, source_mode=stale_cache e data_as_of'
);

// Remove cache do item e testa fallback no indice local envelhecido ha 60h (<= 72h)
@unlink($itemCacheFile);
$staleCguIndex = grid402_service_sanctions('11222333000181');
ccr_assert(
    !empty($staleCguIndex['success'])
    && ($staleCguIndex['stale'] ?? false) === true
    && ($staleCguIndex['source_mode'] ?? '') === 'stale_cache',
    'Indice local com 60h + API 429 retorna stale=true via stale-if-error (<= 72h)'
);

// Envelhece indice local para 80h (> 72h) e confirma fail-closed 503
$idxDecoded['updated_ts'] = time() - (80 * 3600);
$idxDecoded['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', (int) $idxDecoded['updated_ts']);
file_put_contents($idxFile, json_encode($idxDecoded));
grid402_cgu_reset_memory_cache();

$failClosedCgu = grid402_service_sanctions('11222333000181');
unset($GLOBALS['grid402_compliance_http_transport']);
ccr_assert(
    ($failClosedCgu['success'] ?? true) === false && (int) ($failClosedCgu['code'] ?? 0) === 503,
    'Com indice > 72h e sem cache, CGU retorna HTTP 503 fail-closed sem cobranca'
);

// -----------------------------------------------------------------------------
// 6. 3º fallback publica.cnpj.ws em cnpj.php (PJ + MEI 213-5 LGPD)
// -----------------------------------------------------------------------------
echo "\n[6/7] Testando 3o fallback publica.cnpj.ws em cnpj.php (PJ sem QSA + MEI 213-5):\n";
$wsCalls = [];
$GLOBALS['grid402_cnpj_http_transport'] = static function (string $url, int $timeout) use (&$wsCalls): array {
    $wsCalls[] = $url;
    if (str_contains($url, 'brasilapi.com.br') || str_contains($url, 'minhareceita.org')) {
        return ['http_code' => 503, 'data' => null, 'raw' => ''];
    }
    if (str_contains($url, 'publica.cnpj.ws/cnpj/11222333000181')) {
        return [
            'http_code' => 200,
            'raw' => '{}',
            'data' => [
                'razao_social' => 'EMPRESA EXEMPLO PJ LTDA',
                'capital_social' => '50000.00',
                'natureza_juridica' => ['id' => '206-2', 'descricao' => 'Sociedade Empresária Limitada'],
                'socios' => [['nome' => 'SOCIO SECRETO NAO PODE VAZAR', 'cpf_cnpj_socio' => '12345678909']],
                'estabelecimento' => [
                    'nome_fantasia' => 'EXEMPLO PJ',
                    'situacao_cadastral' => 'Ativa',
                    'data_situacao_cadastral' => '2020-01-01',
                    'data_inicio_atividade' => '2018-05-10',
                    'tipo_logradouro' => 'AVENIDA',
                    'logradouro' => 'PAULISTA',
                    'numero' => '1000',
                    'bairro' => 'BELA VISTA',
                    'cep' => '01310-100',
                    'cidade' => ['nome' => 'SAO PAULO'],
                    'estado' => ['sigla' => 'SP'],
                    'atividade_principal' => ['id' => '6201501', 'descricao' => 'Desenvolvimento de programas de computador sob encomenda'],
                    'atividades_secundarias' => [['id' => '6202300', 'descricao' => 'Software customizavel']],
                ],
                'simples' => ['simples' => 'Sim', 'data_opcao_simples' => '2020-01-01', 'mei' => 'Não', 'data_opcao_mei' => null],
            ],
        ];
    }
    if (str_contains($url, 'publica.cnpj.ws/cnpj/00000000000191')) {
        return [
            'http_code' => 200,
            'raw' => '{}',
            'data' => [
                'razao_social' => 'JOAO DA SILVA 12345678909',
                'capital_social' => '1000.00',
                'natureza_juridica' => ['id' => '213-5', 'descricao' => 'Empresário (Individual)'],
                'estabelecimento' => [
                    'situacao_cadastral' => 'Ativa',
                    'logradouro' => 'RUA SECRETA RESIDENCIAL',
                    'numero' => '42',
                    'cidade' => ['nome' => 'CURITIBA'],
                    'estado' => ['sigla' => 'PR'],
                    'atividade_principal' => ['id' => '6201501', 'descricao' => 'TI'],
                ],
                'simples' => ['simples' => 'Sim', 'mei' => 'Sim'],
            ],
        ];
    }
    return ['http_code' => 503, 'data' => null, 'raw' => ''];
};

$pjWs = grid402_service_cnpj('11222333000181');
$pjWsJson = json_encode($pjWs) ?: '';
ccr_assert(
    !empty($pjWs['success'])
    && ($pjWs['razao_social'] ?? '') === 'EMPRESA EXEMPLO PJ LTDA'
    && ($pjWs['opcao_pelo_simples'] ?? false) === true
    && !isset($pjWs['socios'])
    && !str_contains($pjWsJson, 'SOCIO SECRETO')
    && str_contains((string) ($pjWs['source'] ?? ''), 'CNPJ.ws'),
    'publica.cnpj.ws funciona como 3o fallback para PJ normalizado e sem QSA'
);

$meiWs = grid402_service_cnpj('00000000000191');
ccr_assert(
    !empty($meiWs['success'])
    && !empty($meiWs['endereco_mascarado_lgpd'])
    && ($meiWs['razao_social'] ?? '') === 'JOAO DA SILVA'
    && !isset($meiWs['endereco']['logradouro'])
    && ($meiWs['endereco']['municipio'] ?? '') === 'CURITIBA',
    'publica.cnpj.ws preserva minimizacao LGPD MEI/EI 213-5 (remove CPF legado e mascara endereco)'
);

// -----------------------------------------------------------------------------
// 7. Política stale-if-error em cnpj.php (15d -> stale=true vs 40d -> 502)
// -----------------------------------------------------------------------------
echo "\n[7/7] Testando politica stale-if-error em cnpj.php (<= 30d vs > 30d fail-closed):\n";
$GLOBALS['grid402_cnpj_http_transport'] = static function (string $url, int $timeout): array {
    return ['http_code' => 503, 'data' => null, 'raw' => ''];
};

$cnpjCacheFile = GRID402_PRIVATE_DIR . '/cnpj_11222333000181.json';
// 15 dias (> 7d fresh TTL e <= 30d stale TTL)
touch($cnpjCacheFile, time() - (15 * 86400));
clearstatcache(true, $cnpjCacheFile);
$staleCnpj15d = grid402_service_cnpj('11222333000181');
ccr_assert(
    !empty($staleCnpj15d['success'])
    && ($staleCnpj15d['stale'] ?? false) === true
    && ($staleCnpj15d['stale_reason'] ?? '') === 'upstream_unavailable'
    && ($staleCnpj15d['source_mode'] ?? '') === 'stale_cache'
    && !empty($staleCnpj15d['data_as_of']),
    'Cache CNPJ com 15 dias + 3 upstreams 503 retorna stale=true, source_mode=stale_cache e data_as_of'
);

// 40 dias (> 30d stale TTL)
touch($cnpjCacheFile, time() - (40 * 86400));
clearstatcache(true, $cnpjCacheFile);
$failClosedCnpj = grid402_service_cnpj('11222333000181');
unset($GLOBALS['grid402_cnpj_http_transport']);

ccr_assert(
    ($failClosedCnpj['success'] ?? true) === false && (int) ($failClosedCnpj['code'] ?? 0) === 502,
    'Cache CNPJ com 40 dias (> 30d) + 3 upstreams 503 retorna HTTP 502 fail-closed'
);

// -----------------------------------------------------------------------------
// 8. P0 Hardening: fallback D0..D-5 (fim de semana), guarda parcial e status summary
// -----------------------------------------------------------------------------
echo "\n[8/8] Testando P0 Hardening CGU (D0..D-5, guarda contra sobrescrita parcial e status_summary):\n";
$attemptedUrls = [];
$GLOBALS['grid402_cgu_download_transport'] = static function (string $reg, string $url, string $destPath) use (&$attemptedUrls, $fixtureDir): array {
    $attemptedUrls[] = $url;
    // Simula domingo 20261206 e sabado 20261205 retornando 403, e sexta 20261204 retornando 200
    if (str_contains($url, '20261204')) {
        $src = $fixtureDir . DIRECTORY_SEPARATOR . ($reg === 'ceis' ? '20261202_CEIS.zip' : '20261202_CNEP.zip');
        @copy($src, $destPath);
        return ['ok' => true, 'status' => 200, 'error' => null];
    }
    return ['ok' => false, 'status' => 403, 'error' => 'HTTP 403 Weekend'];
};
$weekendDl = grid402_cgu_download_zip('ceis', $tmpDir . DIRECTORY_SEPARATOR . 'weekend_ceis.zip', '20261206');
ccr_assert(
    !empty($weekendDl['ok']) && ($weekendDl['date_used'] ?? '') === '20261204' && count($attemptedUrls) === 3,
    'Download CGU no domingo (20261206) retrocede D0..D-5 e baixa sexta-feira (20261204) apos 403 no fim de semana'
);
@unlink($tmpDir . DIRECTORY_SEPARATOR . 'weekend_ceis.zip');

// Guarda contra sobrescrita parcial: primeiro garante indice valido com CEIS + CNEP, depois falha apenas CEIS
unset($GLOBALS['grid402_cgu_download_transport']);
grid402_cgu_sync_index($fixtureDir, $indexDir, '20261204');
$GLOBALS['grid402_cgu_download_transport'] = static function (string $reg, string $url, string $destPath) use ($fixtureDir): array {
    if ($reg === 'ceis') {
        return ['ok' => false, 'status' => 503, 'error' => 'CEIS Down'];
    }
    @copy($fixtureDir . DIRECTORY_SEPARATOR . '20261202_CNEP.zip', $destPath);
    return ['ok' => true, 'status' => 200, 'error' => null];
};
$partialSync = grid402_cgu_sync_index(null, $indexDir, '20261204');
unset($GLOBALS['grid402_cgu_download_transport']);
$afterPartialJson = json_decode((string) @file_get_contents(grid402_cgu_index_file($indexDir)), true);
ccr_assert(
    ($partialSync['ok'] ?? true) === false
    && !empty($partialSync['partial_failure'])
    && !empty($partialSync['preserved_previous'])
    && (int) ($afterPartialJson['counts']['ceis_pj'] ?? 0) === 1,
    'Falha parcial (CEIS 503 + CNEP 200) preserva indice anterior integro sem apagar registros CEIS'
);

grid402_cgu_reset_memory_cache();
$sumFresh = grid402_cgu_index_status_summary($indexDir);
ccr_assert(
    !empty($sumFresh['available']) && ($sumFresh['freshness_status'] ?? '') === 'FRESH' && (int) ($sumFresh['total_cnpjs'] ?? 0) === 1,
    'grid402_cgu_index_status_summary reporta FRESH com contagem real de CNPJs'
);

echo "\n=== RESUMO RESILIENCIA CGU & CNPJ: {$passed} PASSOU | {$failed} FALHOU ===\n";
exit($failed === 0 ? 0 : 1);
