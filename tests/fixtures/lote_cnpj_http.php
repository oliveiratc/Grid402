<?php

declare(strict_types=1);

$web = getenv('GRID402_LOTE_TEST_WEB_ROOT') ?: __DIR__ . '/../../public_html';

if (PHP_SAPI === 'cli') {
    define('GRID402_EXEC', true);
    require $web . '/config.php';
    require $web . '/services/pass.php';
    if (($argv[1] ?? '') === 'debit') {
        $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
        echo json_encode(grid402_consume_session_pass($input['token'], 10000, 'cnpj', $input['context']), JSON_THROW_ON_ERROR);
        exit;
    }

    $repo = grid402_pass_repository();
    $passes = [
        'commercial' => grid402_issue_session_pass('0x' . str_repeat('a', 64), 2000000)['pass_token'],
        'partner' => $repo->issueExactPass('partner_test_20261214100000_a1b2c3d4', 200, 1, 'promo_partner_test')['pass_token'],
        'promotion' => $repo->issueExactPass('promo:contabilidade:1:0123456789abcdef', 20, 1, 'promo_contabilidade')['pass_token'],
        'unknown' => $repo->issueExactPass('unknown_origin_fixture', 20, 1, 'promo_partner_test')['pass_token'],
        'load' => $repo->issueExactPass('lote_load_fixture', 1000, 1, 'starter', 5)['pass_token'],
        'limited' => $repo->issueExactPass('lote_limited_fixture', 4, 1, 'starter')['pass_token'],
    ];

    $store = json_decode(file_get_contents(GRID402_FILE_PASSES), true, 512, JSON_THROW_ON_ERROR);
    $partner = grid402_pass_verify_token_format($passes['partner']);
    $store[$partner]['allowed_endpoints'] = ['cnpj'];
    $store[$partner]['locked_limits'] = true;
    grid402_atomic_write(GRID402_FILE_PASSES, $store);
    echo json_encode($passes, JSON_THROW_ON_ERROR);
    exit;
}

$GLOBALS['grid402_cnpj_http_transport'] = static function (string $url, int $timeout): array {
    $cnpj = basename($url);
    $storage = getenv('GRID402_STORAGE_DIR');
    $failure = is_file("$storage/fixture_failure.json")
        ? json_decode(file_get_contents("$storage/fixture_failure.json"), true) : [];
    $code = $failure[$cnpj] ?? 200;
    if ($code !== 200) {
        return ['http_code' => $code, 'data' => null];
    }

    $sourceNumber = (int) substr($cnpj, 0, 8) % 3;
    $host = parse_url($url, PHP_URL_HOST);
    $provider = ['brasilapi.com.br', 'minhareceita.org', 'publica.cnpj.ws'][$sourceNumber];
    if ($host !== $provider) {
        return ['http_code' => 503, 'data' => null];
    }

    $status = match ((int) substr($cnpj, 0, 8)) {
        2 => 'INAPTA',
        3 => 'BAIXADA',
        default => 'ATIVA',
    };
    $company = [
        'razao_social' => 'Empresa "' . $cnpj . '"; São José',
        'capital_social' => 10000,
        'opcao_pelo_simples' => false,
        'opcao_pelo_mei' => false,
        'logradouro' => 'Dado protegido da fixture',
    ];
    if ($sourceNumber === 2) {
        return ['http_code' => 200, 'data' => $company + ['estabelecimento' => [
            'situacao_cadastral' => $status,
            'estado' => ['sigla' => 'SC'],
            'cidade' => ['nome' => 'São José'],
            'atividade_principal' => ['id' => '6201501', 'descricao' => 'Produção'],
        ]]];
    }
    return ['http_code' => 200, 'data' => $company + [
        'descricao_situacao_cadastral' => $status, 'municipio' => 'São José', 'uf' => 'SC',
        'cnae_fiscal' => 6201501, 'cnae_fiscal_descricao' => 'Produção',
    ]];
};
$GLOBALS['grid402_compliance_http_transport'] = static fn(): array => [
    'ok' => true, 'status' => 200, 'data' => [], 'error' => null,
];

return require $web . '/router.php';
