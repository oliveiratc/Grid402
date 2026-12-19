<?php
/**
 * Grid402 // Suíte Consolidada de Conformidade Jurídica, LGPD, GDPR, CDC, ePrivacy e Segurança
 *
 * Cobre integralmente os requisitos RF01–RF20 da change add-legal-lgpd-gdpr-compliance-hardening
 * de forma 100% offline (sem acesso externo nem alteração de storage de produção).
 */

declare(strict_types=1);

echo "=== Testando Conformidade Jurídica, LGPD, GDPR, CDC e ePrivacy (RF01–RF20) ===\n";

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grid402_legal_suite_' . bin2hex(random_bytes(5));
mkdir($tmpDir, 0700, true);
putenv('GRID402_STORAGE_DIR=' . $tmpDir);
$_ENV['GRID402_STORAGE_DIR'] = $tmpDir;
putenv('GRID402_CGU_API_KEY=');
$_ENV['GRID402_CGU_API_KEY'] = '';
putenv('GRID402_ENABLE_EXTERNAL_GEOIP_LOOKUP=false');
$_ENV['GRID402_ENABLE_EXTERNAL_GEOIP_LOOKUP'] = 'false';
putenv('GRID402_EXTRACT_BLOCKED_DOMAINS=optout-site.example');
$_ENV['GRID402_EXTRACT_BLOCKED_DOMAINS'] = 'optout-site.example';

define('GRID402_EXEC', true);

require_once __DIR__ . '/../public_html/config.php';
require_once __DIR__ . '/../public_html/services/cnpj.php';
require_once __DIR__ . '/../public_html/services/compliance.php';
require_once __DIR__ . '/../public_html/services/dossier.php';
require_once __DIR__ . '/../public_html/services/dossier_pdf.php';
require_once __DIR__ . '/../public_html/services/sanctions_index.php';
require_once __DIR__ . '/../public_html/services/ofac.php';
require_once __DIR__ . '/../public_html/services/forex.php';
require_once __DIR__ . '/../public_html/services/indicators.php';
require_once __DIR__ . '/../public_html/services/asn.php';
require_once __DIR__ . '/../public_html/services/crypto.php';
require_once __DIR__ . '/../public_html/services/global_markets.php';
require_once __DIR__ . '/../public_html/services/market_snapshot.php';
require_once __DIR__ . '/../public_html/services/holidays.php';
require_once __DIR__ . '/../public_html/services/notarize.php';
require_once __DIR__ . '/../public_html/services/vuln_audit.php';
require_once __DIR__ . '/../public_html/services/extract.php';
require_once __DIR__ . '/../public_html/services/geoip.php';
require_once __DIR__ . '/../public_html/growth.php';
require_once __DIR__ . '/../public_html/logger.php';
require_once __DIR__ . '/../public_html/services/backup_manager.php';
require_once __DIR__ . '/../public_html/services/mp_subscriptions.php';
require_once __DIR__ . '/../public_html/includes/legal_footer.php';
require_once __DIR__ . '/../public_html/includes/legal_pages.php';

function legal_assert(string $label, bool $cond): void {
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$label}\n");
        exit(1);
    }
}

function legal_rrmdir(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $p = $dir . DIRECTORY_SEPARATOR . $item;
        is_dir($p) ? legal_rrmdir($p) : @unlink($p);
    }
    @rmdir($dir);
}

try {
    $root = dirname(__DIR__);

    // 1. Identidade Legal, SSL Verify default true e source_category
    echo "[1/9] Identidade Legal, SSL Verify e source_category... ";
    $id = grid402_legal_identity();
    legal_assert('grid402_legal_identity retorna campos obrigatorios', isset($id['legal_name'], $id['legal_doc'], $id['legal_address'], $id['dpo_email'], $id['support_email']));
    legal_assert('GRID402_SSL_VERIFY padrao true', GRID402_SSL_VERIFY === true);
    $svcs = grid402_get_utility_services();
    legal_assert('forex marcado como official_open_data', ($svcs['forex']['source_category'] ?? '') === 'official_open_data');
    legal_assert('crypto marcado como third_party_api', ($svcs['crypto']['source_category'] ?? '') === 'third_party_api');
    echo "OK!\n";

    // 2. CGU Fail-Closed 503 sem chave, CGU CEIS/CNEP reais via transporte mockado, MEI 213-5 e PDF sem mb_strlen crash
    echo "[2/9] CGU fail-closed 503, MEI 213-5 e Dossier PDF... ";
    $compProdNoKey = grid402_service_compliance('00000000000191', false);
    legal_assert('compliance prod sem CGU key falha fechado HTTP 503', ($compProdNoKey['code'] ?? 0) === 503 && empty($compProdNoKey['success']));
    putenv('GRID402_CGU_API_KEY=test_cgu_key_123');
    $_ENV['GRID402_CGU_API_KEY'] = 'test_cgu_key_123';
    $GLOBALS['grid402_cnpj_http_transport'] = static function (string $url): array {
        if (str_contains($url, '12345678000195')) {
            return [
                'http_code' => 200,
                'data' => [
                    'cnpj' => '12345678000195',
                    'razao_social' => 'JOAO SILVA 12345678901',
                    'nome_fantasia' => 'JOAO SILVA MEI 123.456.789-01',
                    'codigo_natureza_juridica' => '2135',
                    'natureza_juridica' => '213-5 Empresario (Individual)',
                    'logradouro' => 'RUA PRIVADA RESIDENCIAL',
                    'numero' => '100',
                    'complemento' => 'APTO 12',
                    'bairro' => 'CENTRO',
                    'cep' => '01001000',
                    'municipio' => 'SAO PAULO',
                    'uf' => 'SP',
                    'opcao_pelo_simples' => true,
                    'opcao_pelo_mei' => true,
                    'data_inicio_atividade' => '2021-03-10',
                    'situacao_cadastral' => 2,
                    'descricao_situacao_cadastral' => 'ATIVA',
                ],
            ];
        }
        return [
            'http_code' => 200,
            'data' => [
                'cnpj' => '00000000000191',
                'razao_social' => 'EMPRESA EXEMPLO SA',
                'codigo_natureza_juridica' => '2046',
                'natureza_juridica' => '204-6 Sociedade Anonima Aberta',
                'logradouro' => 'SAUN QUADRA 5',
                'numero' => 'S/N',
                'municipio' => 'BRASILIA',
                'uf' => 'DF',
                'opcao_pelo_simples' => false,
                'opcao_pelo_mei' => false,
                'data_inicio_atividade' => '1966-08-01',
                'situacao_cadastral' => 2,
                'descricao_situacao_cadastral' => 'ATIVA',
            ],
        ];
    };
    $GLOBALS['grid402_compliance_http_transport'] = static function (string $endpointPath, string $cleanCnpj, string $apiKey): array {
        return ['ok' => true, 'status' => 200, 'data' => [], 'error' => null];
    };
    $compMocked = grid402_service_compliance('00000000000191', false);
    legal_assert('compliance com transporte mockado CGU CEIS/CNEP retorna 200 limpo', ($compMocked['status'] ?? '') === 'CLEAN' || !empty($compMocked['cnpj']));

    $meiRes = grid402_service_cnpj('12345678000195');
    legal_assert('MEI mascarado remove CPF da razao social', !str_contains((string) ($meiRes['razao_social'] ?? ''), '12345678901'));
    legal_assert('MEI mascarado oculta logradouro residencial e marca LGPD', !str_contains((string) ($meiRes['endereco']['logradouro'] ?? ''), 'RUA PRIVADA RESIDENCIAL') && ($meiRes['endereco_mascarado_lgpd'] ?? false) === true);
    legal_assert('MEI preserva municipio e UF', ($meiRes['endereco']['municipio'] ?? '') === 'SAO PAULO' && ($meiRes['endereco']['uf'] ?? '') === 'SP');

    $dosMocked = grid402_service_dossier('00000000000191', false);
    legal_assert('Dossier usa classificacao deterministica de regras', str_contains((string) ($dosMocked['methodology_label'] ?? ''), 'Determin') || str_contains(json_encode($dosMocked), 'Determin'));
    $pdfBytes = grid402_dossier_pdf_render($dosMocked);
    legal_assert('PDF renderizado com sucesso sem erro de mb_strlen', str_starts_with($pdfBytes, '%PDF-1.4'));
    unset($GLOBALS['grid402_cnpj_http_transport'], $GLOBALS['grid402_compliance_http_transport']);
    putenv('GRID402_CGU_API_KEY=');
    $_ENV['GRID402_CGU_API_KEY'] = '';
    echo "OK!\n";

    // 3. Sanctions PJ+Cripto apenas (descarta <INDIVIDUAL> e bloqueia substring curta)
    echo "[3/9] Sanções PJ+Cripto sem PF nominal nem substring curta... ";
    $ofacXml = '<sdnList><sdnEntry><uid>100</uid><lastName>JOHN DOE</lastName><sdnType>Individual</sdnType><programList><program>SDGT</program></programList><idList><id><idType>Digital Currency Address - ETH</idType><idNumber>0x1111111111111111111111111111111111111111</idNumber></id></idList></sdnEntry><sdnEntry><uid>200</uid><lastName>EVIL CORP INTERNATIONAL</lastName><sdnType>Entity</sdnType><programList><program>NPWMD</program></programList></sdnEntry></sdnList>';
    $ofacXmlPath = $tmpDir . '/ofac.xml';
    file_put_contents($ofacXmlPath, $ofacXml);
    $parsedOfac = grid402_sanctions_parse_ofac_xml($ofacXmlPath, '2026-12-01T00:00:00Z');
    $entityNames = array_map(static fn($r) => $r['name'] ?? '', $parsedOfac['records']);
    legal_assert('OFAC descarta PF nominal JOHN DOE', !in_array('JOHN DOE', $entityNames, true));
    legal_assert('OFAC preserva PJ EVIL CORP INTERNATIONAL', in_array('EVIL CORP INTERNATIONAL', $entityNames, true));
    legal_assert('OFAC preserva carteira cripto de PF com rotulo anonimo', count($parsedOfac['addresses']) === 1 && !str_contains((string) ($parsedOfac['addresses'][0]['entity'] ?? ''), 'JOHN DOE'));

    $sanDir = $tmpDir . '/sanctions_idx';
    $emptyBlock = ['records' => [['uid' => 'X1', 'name' => 'DUMMY ENTITY FOR SCHEMA', 'aliases' => [], 'source' => 'un', 'type' => 'Entity', 'program' => 'UN', 'list_date' => null, 'source_label' => 'UN']], 'addresses' => [], 'authority' => 'Test', 'license' => 'Test', 'url' => 'https://example.org', 'source_sha256' => hash('sha256', '1'), 'fetched_at' => '2026-12-01T00:00:00Z'];
    grid402_sanctions_build_index([
        'ofac_sdn' => array_merge($parsedOfac, ['authority' => 'OFAC', 'license' => 'Public', 'url' => 'https://ofac.treasury.gov', 'source_sha256' => hash('sha256', 'ofac'), 'fetched_at' => '2026-12-01T00:00:00Z']),
        'un_consolidated' => $emptyBlock,
        'eu_fsfi' => $emptyBlock,
        'uk_ofsi' => array_merge($emptyBlock, ['license' => 'UK OFSI Open Government Licence v3.0']),
    ], $sanDir, '2026-12-01T00:00:00Z');
    $shortFalse = grid402_sanctions_lookup_entity('EVIL', $sanDir);
    legal_assert('Substring curta EVIL nao gera falso positivo por match parcial', empty($shortFalse));
    $exactTrue = grid402_sanctions_lookup_entity('EVIL CORP INTERNATIONAL', $sanDir);
    legal_assert('Entidade exata EVIL CORP INTERNATIONAL detectada', !empty($exactTrue));
    echo "OK!\n";

    // 4. Upstreams oficiais sem valores hardcoded + Licenças + Extract Opt-Out
    echo "[4/9] Upstreams oficiais 503, Holidays >=2024, Notarize, OSV CC-BY 4.0 e Extract Opt-Out... ";
    $failHttp = static fn($url) => ['ok' => false, 'status' => 502, 'body' => '', 'error' => 'Timeout'];
    $GLOBALS['grid402_forex_http_transport'] = $failHttp;
    $GLOBALS['grid402_indicators_http_transport'] = $failHttp;
    $GLOBALS['grid402_asn_http_transport'] = $failHttp;
    $GLOBALS['grid402_crypto_http_transport'] = $failHttp;
    $GLOBALS['grid402_global_markets_http_transport'] = $failHttp;
    legal_assert('forex fail-closed 503', (grid402_service_forex()['code'] ?? 0) === 503);
    legal_assert('indicators fail-closed 503', (grid402_service_indicators()['code'] ?? 0) === 503);
    legal_assert('asn fail-closed 503', (grid402_service_asn('8.8.8.8')['code'] ?? 0) === 503);
    legal_assert('crypto fail-closed 503', (grid402_service_crypto()['code'] ?? 0) === 503);
    legal_assert('global_markets fail-closed 503', (grid402_service_global_markets()['code'] ?? 0) === 503);
    legal_assert('market_snapshot fail-closed 503', (grid402_service_market_snapshot()['code'] ?? 0) === 503);
    unset($GLOBALS['grid402_forex_http_transport'], $GLOBALS['grid402_indicators_http_transport'], $GLOBALS['grid402_asn_http_transport'], $GLOBALS['grid402_crypto_http_transport'], $GLOBALS['grid402_global_markets_http_transport']);

    $h23 = array_column(grid402_service_holidays(2023)['holidays'], 'date');
    $h26 = array_column(grid402_service_holidays(2026)['holidays'], 'date');
    legal_assert('Consciencia Negra ausente em 2023', !in_array('2023-11-20', $h23, true));
    legal_assert('Consciencia Negra presente >= 2024', in_array('2026-11-20', $h26, true));

    $not = grid402_service_notarize('hello');
    legal_assert('notarize contem disclaimer nao notarial / ICP-Brasil / eIDAS QTS', str_contains((string) ($not['legal_disclaimer'] ?? ''), 'ICP-Brasil'));
    legal_assert('vuln_audit contem CC-BY 4.0', str_contains((string) file_get_contents($root . '/public_html/services/vuln_audit.php'), 'CC-BY 4.0'));

    $exBlocked = grid402_service_extract('https://api.optout-site.example/doc');
    legal_assert('extract bloqueia dominio em opt-out com HTTP 403 DomainOptOut', ($exBlocked['code'] ?? 0) === 403 && ($exBlocked['error'] ?? '') === 'DomainOptOut');
    echo "OK!\n";

    // 5. Frontend privacy: Zero Google Fonts, GeoIP opt-in, Umami higienizado, email-verify & payment-dashboard
    echo "[5/9] Zero Google Fonts, GeoIP opt-in, Umami sem PII e rotas de privacidade... ";
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/public_html'));
    foreach ($it as $f) {
        if ($f->isFile() && in_array($f->getExtension(), ['php', 'html', 'htaccess', 'js'], true)) {
            $content = (string) file_get_contents($f->getPathname());
            legal_assert('Sem Google Fonts em ' . $f->getFilename(), !str_contains($content, 'fonts.googleapis.com') && !str_contains($content, 'fonts.gstatic.com'));
        }
    }
    legal_assert('GeoIP externo bloqueado por default', grid402_geoip_external_lookup('8.8.8.8') === null);
    $dkHtml = (string) file_get_contents($root . '/public_html/dossie_kyb.php');
    $passHtml = (string) file_get_contents($root . '/public_html/pass.php');
    legal_assert('dossie_kyb Umami sem cnpj nem order_id', preg_match('/umami\.track\s*\([^)]*\b(cnpj|order_id)\b/', $dkHtml) !== 1);
    legal_assert('pass Umami sem order_id', preg_match('/umami\.track\s*\([^)]*\border_id\b/', $passHtml) !== 1);
    $idxSrc = (string) file_get_contents($root . '/public_html/index.php');
    legal_assert('email-verify suporta POST body e Deprecation GET', str_contains($idxSrc, 'Query parameter ?email= is deprecated') && str_contains($idxSrc, 'emailPostExec'));
    $pdSrc = (string) file_get_contents($root . '/public_html/payment_dashboard.php');
    legal_assert('payment_dashboard emite HTTP 302 limpando ?token=', str_contains($pdSrc, "header('Location: ' . \$redirectTarget, true, 302)") && !str_contains($pdSrc, "params.set('token', stored)"));
    echo "OK!\n";

    // 6. Growth consent + DSAR + Logger 180d + Backup PII segregation
    echo "[6/9] Growth consent + DSAR erasure, Logger 180d purge e Backup Zero-PII offsite... ";
    $gFail = grid402_growth_register_builder(['name' => 'NoConsent', 'email' => 'no@example.com']);
    legal_assert('growth rejeita registro sem consentimento', ($gFail['error'] ?? '') === 'privacy_consent_required');
    $gOk = grid402_growth_register_builder(['name' => 'BuilderOk', 'email' => 'bob@example.com', 'privacy_consent' => true]);
    legal_assert('growth aceita registro com consentimento', empty($gOk['error']));
    $gDel = grid402_growth_delete_builder_pii('bob@example.com');
    legal_assert('DSAR erasure anonimiza PII', !empty($gDel['ok']) && ($gDel['erased_count'] ?? 0) === 1);

    $logPath = grid402_get_request_log_path();
    if (!is_dir(dirname($logPath))) {
        mkdir(dirname($logPath), 0700, true);
    }
    file_put_contents($logPath, json_encode(['ts' => gmdate('Y-m-d\TH:i:s\Z', time() - 190 * 86400), 'service' => 'expired']) . "\n");
    $purged = grid402_purge_expired_logs(180);
    legal_assert('logger expurga linhas > 180 dias', ($purged['lines_pruned'] ?? 0) === 1);

    file_put_contents($tmpDir . '/metrics.json', json_encode(['ok' => true]));
    file_put_contents($tmpDir . '/mp_orders.json', json_encode([['order_id' => 'o1']]));
    $fullB = grid402_backup_build_bundle($tmpDir, null, false);
    $zeroPiiB = grid402_backup_build_bundle($tmpDir, null, true);
    $keyBin = random_bytes(32);
    $decZero = grid402_backup_decrypt_and_verify(grid402_backup_encrypt_payload($zeroPiiB['compressed'], $keyBin), $keyBin);
    $decFull = grid402_backup_decrypt_and_verify(grid402_backup_encrypt_payload($fullB['compressed'], $keyBin), $keyBin);
    legal_assert('Bundle Zero-PII exclui growth.json e mp_orders.json', !isset($decZero['files']['growth.json']) && !isset($decZero['files']['mp_orders.json']) && ($decZero['manifest']['pii_segregated'] ?? false) === true);
    legal_assert('Bundle Completo preserva growth.json e mp_orders.json', isset($decFull['files']['growth.json']) && isset($decFull['files']['mp_orders.json']));
    echo "OK!\n";

    // 7. Clickwrap CDC/EU & Cancelamento Alternativo MP
    echo "[7/9] Clickwrap CDC/EU e Cancelamento MP por email... ";
    $cwHtml = grid402_render_clickwrap_consent('cw-test');
    legal_assert('Clickwrap contem CDC Art. 49 e Diretiva UE 16(m) desmarcado', str_contains($cwHtml, 'CDC Art. 49') && str_contains($cwHtml, '16(m)') && !str_contains($cwHtml, ' checked'));
    file_put_contents($tmpDir . '/mp_subscriptions.json', json_encode(['subscriptions' => ['sub_99' => ['subscription_id' => 'sub_99', 'pass_token' => 'pass_g402_starter_abcdef1234567890', 'payer_email_hash' => grid402_mp_sub_hash_email('titular@empresa.com.br'), 'status' => 'authorized', 'sandbox' => true]]]));
    legal_assert('Cancelamento com email errado bloqueado HTTP 403', (grid402_mp_sub_cancel('sub_99', '', 'invasor@empresa.com.br')['code'] ?? 0) === 403);
    legal_assert('Cancelamento alternativo por email correto aprovado', (grid402_mp_sub_cancel('sub_99', '', 'Titular@Empresa.com.br')['status'] ?? '') === 'cancelled');
    echo "OK!\n";

    // 8. Paginas legais (/terms, /privacy, /cookies, /dpa), X-Data-Protection-Policy, Trust, i18n, README
    echo "[8/9] Rotas legais HTML/JSON, headers honestos, i18n e README... ";
    foreach (['terms', 'privacy', 'cookies', 'dpa'] as $slug) {
        $pg = grid402_build_legal_page($slug);
        legal_assert("Pagina legal /{$slug} completa", !empty($pg['html']) && !empty($pg['json']));
    }
    legal_assert('Header X-Data-Protection-Policy sem afirmacao falsa Zero-PII', !str_contains($idxSrc, 'X-Data-Protection-Policy: Zero-PII') && str_contains($idxSrc, 'Minimized-PII'));
    $readmePt = (string) file_get_contents($root . '/README.pt-BR.md');
    legal_assert('README.pt-BR.md nao promete QSA', !str_contains($readmePt, 'combinando Receita Federal, QSA,'));
    echo "OK!\n";

    // 9. Documentacao interna docs/legal/ e Playbook B2B
    echo "[9/9] Documentos docs/legal/ e Playbook B2B... ";
    $requiredDocs = ['ROPA.md', 'RIPD_DPIA.md', 'LIA.md', 'PRSI_INCIDENT_RESPONSE.md', 'DPA_TEMPLATE.md', 'DSAR_PROCEDURE.md', 'UPSTREAM_LICENSES_MATRIX.md', 'TAX_CRYPTO_CHECKLIST.md'];
    foreach ($requiredDocs as $docName) {
        $docPath = $root . '/docs/legal/' . $docName;
        legal_assert("Documento {$docName} existe e nao esta vazio", is_file($docPath) && filesize($docPath) > 400);
    }
    $pbSrc = (string) file_get_contents($root . '/docs/revenue/b2b-outbound-playbook.md');
    legal_assert('Playbook B2B inclui List-Unsubscribe, ePrivacy e bloqueio WhatsApp', str_contains($pbSrc, 'List-Unsubscribe') && str_contains($pbSrc, 'ePrivacy') && str_contains($pbSrc, 'WhatsApp'));
    echo "OK!\n";

    echo "=== TODOS OS TESTES DE CONFORMIDADE JURÍDICA PASSARAM COM SUCESSO! ===\n";
} finally {
    legal_rrmdir($tmpDir);
}
