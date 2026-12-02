<?php
/**
 * Grid402 - Micro-serviço de Compliance e Antifraude (Sanções CGU, Simples Nacional e Score 360)
 *
 * Consultas públicas oficiais ao Cadastro de Empresas Inidôneas e Suspensas (CEIS),
 * Cadastro Nacional de Empresas Punidas (CNEP da CGU) com chave-api-dados,
 * opção pelo Simples Nacional e MEI, e pontuação determinística de conformidade.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/cnpj.php';

/**
 * Executa consulta HTTP em endpoint da API do Portal da Transparência da CGU (/ceis ou /cnep).
 * Suporta $GLOBALS['grid402_compliance_http_transport'] para testes offline determinísticos.
 *
 * @return array{ok: bool, status: int, data: mixed, error: ?string}
 */
function grid402_compliance_cgu_fetch(string $endpointPath, string $cleanCnpj, string $apiKey): array {
    $cleanPath = ltrim(strtolower(trim($endpointPath)), '/');
    $transport = $GLOBALS['grid402_compliance_http_transport'] ?? null;
    if (is_callable($transport)) {
        return $transport($cleanPath, $cleanCnpj, $apiKey);
    }

    $ampChar = chr(38);
    $url = "https://api.portaldatransparencia.gov.br/api-de-dados/{$cleanPath}?codigoSancionado={$cleanCnpj}" . $ampChar . "pagina=1";

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'chave-api-dados: ' . $apiKey,
            'User-Agent: Grid402-Compliance/2.0 (+https://grid402.online)',
        ],
        CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
        CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
    ]);

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $status < 200 || $status >= 400) {
        return [
            'ok' => false,
            'status' => $status > 0 ? $status : 503,
            'data' => null,
            'error' => $curlErr !== '' ? $curlErr : ('HTTP ' . $status),
        ];
    }

    $decoded = @json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        return [
            'ok' => false,
            'status' => 502,
            'data' => null,
            'error' => 'InvalidJSON',
        ];
    }

    return [
        'ok' => true,
        'status' => $status,
        'data' => $decoded,
        'error' => null,
    ];
}

/**
 * Consulta sanções ativas nos cadastros CEIS e CNEP da CGU para um CNPJ (fail-closed em erro).
 */
function grid402_service_sanctions(string $cnpj, bool $bypassCache = false, bool $isSandbox = false): array {
    $clean = preg_replace('/\D/', '', trim($cnpj));

    if (!grid402_validate_cnpj_digits($clean)) {
        return [
            'success' => false,
            'error' => 'InvalidCNPJ',
            'message' => 'O CNPJ informado é matematicamente inválido ou possui dígitos verificadores incorretos.',
            'cnpj' => $cnpj,
            'code' => 400,
        ];
    }

    // Mocks ilustrativos estritamente restritos ao modo Sandbox / testes explícitos
    $sanctionedTestCnpjs = [
        '11111111000191' => [
            [
                'cadastro' => 'CEIS',
                'orgao_sancionador' => 'Tribunal de Contas da União',
                'motivo' => 'Fraude comprovada em licitação pública federal (Simulação Sandbox)',
                'data_inicio' => '2025-01-10',
                'data_fim' => '2028-01-10',
                'situacao' => 'ATIVA',
            ],
        ],
        '22222222000191' => [
            [
                'cadastro' => 'CNEP',
                'orgao_sancionador' => 'Controladoria-Geral da União',
                'motivo' => 'Condenação transitada em julgado pela Lei Anticorrupção (Lei 12.846/2013) (Simulação Sandbox)',
                'data_inicio' => '2024-06-15',
                'data_fim' => '2029-06-15',
                'situacao' => 'ATIVA',
            ],
        ],
    ];

    if ($isSandbox && isset($sanctionedTestCnpjs[$clean])) {
        return [
            'success' => true,
            'schema_version' => 2,
            'sandbox_mock' => true,
            'cnpj' => grid402_format_cnpj($clean),
            'cnpj_raw' => $clean,
            'has_sanctions' => true,
            'total_sanctions' => count($sanctionedTestCnpjs[$clean]),
            'cadastros_consultados' => ['CEIS (Sandbox Fixture)', 'CNEP (Sandbox Fixture)'],
            'sanctions' => $sanctionedTestCnpjs[$clean],
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'fonte_oficial' => 'Controladoria-Geral da União (CGU — Sandbox Mock)',
            'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Lei nº 12.846/2013)',
            'data_protection_compliance' => 'LGPD Art. 1º e GDPR Recital 14 (Dados Corporativos — Sandbox)',
            'cached' => false,
        ];
    }

    $cacheFile = GRID402_PRIVATE_DIR . '/sanctions_' . $clean . '.json';
    $cacheTtlSeconds = 21600; // 6 horas

    if (!$bypassCache && file_exists($cacheFile)) {
        $mtime = @filemtime($cacheFile);
        $age = time() - ($mtime ?: 0);
        if ($mtime && $age < $cacheTtlSeconds) {
            $rawContent = @file_get_contents($cacheFile);
            if ($rawContent) {
                $cached = @json_decode($rawContent, true);
                if (is_array($cached) && isset($cached['cnpj']) && ((int) ($cached['schema_version'] ?? 1)) >= 2) {
                    $cached['cached'] = true;
                    $cached['cache_age_seconds'] = $age;
                    return $cached;
                }
            }
        }
    }

    // Chave de API obrigatória da CGU em produção (aceita getenv em runtime ou override de transporte em teste)
    $envKey = getenv('GRID402_CGU_API_KEY');
    $apiKey = is_string($envKey) && trim($envKey) !== ''
        ? trim($envKey)
        : (defined('GRID402_CGU_API_KEY') ? trim((string) GRID402_CGU_API_KEY) : '');
    $hasMockTransport = is_callable($GLOBALS['grid402_compliance_http_transport'] ?? null);

    if ($apiKey === '' && !$hasMockTransport) {
        if ($isSandbox) {
            // Em sandbox sem chave CGU configurada, sinaliza claramente modo de demonstração ou erro explícito quando solicitado
            return [
                'success' => false,
                'error' => 'UpstreamUnavailable',
                'reason' => 'cgu_api_key_missing',
                'code' => 503,
                'message' => 'A chave GRID402_CGU_API_KEY não está configurada neste nó. Configure a chave gratuita da CGU no .env; nenhuma cobrança foi efetuada.',
                'cnpj' => grid402_format_cnpj($clean),
            ];
        }
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'reason' => 'cgu_api_key_missing',
            'code' => 503,
            'message' => 'A chave de API do Portal da Transparência da CGU (GRID402_CGU_API_KEY) não está configurada neste nó. Nenhuma cobrança foi efetuada.',
            'cnpj' => grid402_format_cnpj($clean),
        ];
    }

    // Consulta real aos DOIS cadastros oficiais da CGU (CEIS e CNEP)
    $ceisResp = grid402_compliance_cgu_fetch('ceis', $clean, $apiKey);
    if (empty($ceisResp['ok']) || !is_array($ceisResp['data'])) {
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'failed_registry' => 'CEIS',
            'code' => 503,
            'message' => 'O cadastro CGU CEIS está temporariamente indisponível. Fail-closed aplicado; nenhuma cobrança foi efetuada.',
            'cnpj' => grid402_format_cnpj($clean),
        ];
    }

    $cnepResp = grid402_compliance_cgu_fetch('cnep', $clean, $apiKey);
    if (empty($cnepResp['ok']) || !is_array($cnepResp['data'])) {
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'failed_registry' => 'CNEP',
            'code' => 503,
            'message' => 'O cadastro CGU CNEP está temporariamente indisponível. Fail-closed aplicado; nenhuma cobrança foi efetuada.',
            'cnpj' => grid402_format_cnpj($clean),
        ];
    }

    $sanctions = [];
    foreach (['CEIS' => $ceisResp['data'], 'CNEP' => $cnepResp['data']] as $registryCode => $rows) {
        foreach ($rows as $item) {
            if (!is_array($item)) {
                continue;
            }
            $sanctions[] = [
                'cadastro' => (string) ($item['cadastro']['nome'] ?? $registryCode),
                'orgao_sancionador' => (string) ($item['orgaoSancionador']['nome'] ?? 'Órgão Federal'),
                'motivo' => (string) ($item['tipoSancao']['descricao'] ?? $item['fundamentacaoLegal'] ?? 'Sanção administrativa'),
                'data_inicio' => $item['dataInicioSancao'] ?? null,
                'data_fim' => $item['dataFimSancao'] ?? null,
                'situacao' => 'ATIVA',
            ];
        }
    }

    $hasSanctions = count($sanctions) > 0;
    $result = [
        'success' => true,
        'schema_version' => 2,
        'cnpj' => grid402_format_cnpj($clean),
        'cnpj_raw' => $clean,
        'has_sanctions' => $hasSanctions,
        'total_sanctions' => count($sanctions),
        'cadastros_consultados' => ['CEIS', 'CNEP'],
        'sanctions' => $sanctions,
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'fonte_oficial' => 'Controladoria-Geral da União (CGU — CEIS e CNEP)',
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Lei nº 12.846/2013)',
        'data_protection_compliance' => 'LGPD Art. 1º e GDPR Recital 14 (Dados Corporativos — Zero QSA/CPF)',
        'cached' => false,
    ];

    if (function_exists('grid402_atomic_write')) {
        grid402_atomic_write($cacheFile, $result);
    } else {
        @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    return $result;
}

/**
 * Consulta a situação de opção pelo Simples Nacional e MEI de um CNPJ
 */
function grid402_service_simples(string $cnpj, bool $bypassCache = false): array {
    $clean = preg_replace('/\D/', '', trim($cnpj));

    if (!grid402_validate_cnpj_digits($clean)) {
        return [
            'success' => false,
            'error' => 'InvalidCNPJ',
            'message' => 'O CNPJ informado é matematicamente inválido ou possui dígitos verificadores incorretos.',
            'cnpj' => $cnpj,
            'code' => 400,
        ];
    }

    $cacheFile = GRID402_PRIVATE_DIR . '/simples_' . $clean . '.json';
    $cacheTtlSeconds = 7 * 86400; // 7 dias

    if (!$bypassCache && file_exists($cacheFile)) {
        $mtime = @filemtime($cacheFile);
        $age = time() - ($mtime ?: 0);
        if ($mtime && $age < $cacheTtlSeconds) {
            $rawContent = @file_get_contents($cacheFile);
            if ($rawContent) {
                $cached = @json_decode($rawContent, true);
                if (is_array($cached) && isset($cached['cnpj']) && ((int) ($cached['schema_version'] ?? 1)) >= 2) {
                    $cached['cached'] = true;
                    $cached['cache_age_seconds'] = $age;
                    return $cached;
                }
            }
        }
    }

    // Reutiliza a infraestrutura resiliente de dados cadastrais da Receita Federal
    $cnpjData = grid402_service_cnpj($clean, $bypassCache);
    if (!($cnpjData['success'] ?? false)) {
        return $cnpjData;
    }

    // Lê os campos preservados diretamente em cnpj.php (com fallback retrocompatível para raw_data)
    $raw = is_array($cnpjData['raw_data'] ?? null) ? $cnpjData['raw_data'] : [];
    $optanteSimples = array_key_exists('opcao_pelo_simples', $cnpjData)
        ? !empty($cnpjData['opcao_pelo_simples'])
        : !empty($raw['opcao_pelo_simples']);
    $dataOpcaoSimples = $cnpjData['data_opcao_pelo_simples'] ?? ($raw['data_opcao_pelo_simples'] ?? null);
    $optanteSimei = array_key_exists('opcao_pelo_mei', $cnpjData)
        ? !empty($cnpjData['opcao_pelo_mei'])
        : !empty($raw['opcao_pelo_mei']);
    $dataOpcaoSimei = $cnpjData['data_opcao_pelo_mei'] ?? ($raw['data_opcao_pelo_mei'] ?? null);

    $situacaoAtual = 'NAO_OPTANTE';
    if ($optanteSimei) {
        $situacaoAtual = 'OPTANTE_SIMEI_MEI';
    } elseif ($optanteSimples) {
        $situacaoAtual = 'OPTANTE_SIMPLES_NACIONAL';
    }

    $result = [
        'success' => true,
        'schema_version' => 2,
        'cnpj' => grid402_format_cnpj($clean),
        'cnpj_raw' => $clean,
        'razao_social' => $cnpjData['razao_social'] ?? '',
        'optante_simples' => $optanteSimples,
        'data_opcao_simples' => $dataOpcaoSimples,
        'optante_simei' => $optanteSimei,
        'data_opcao_simei' => $dataOpcaoSimei,
        'situacao_atual' => $situacaoAtual,
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'fonte_oficial' => 'Receita Federal do Brasil (Simples Nacional / SIMEI)',
        'legal_license' => 'Dados Abertos Governamentais (Lei Complementar nº 123/2006 e Lei nº 12.527/2011 - LAI)',
        'data_protection_compliance' => $cnpjData['data_protection_compliance'] ?? 'LGPD Art. 1º e GDPR Recital 14 (Dados Corporativos — Sem QSA ou CPF)',
        'cached' => false,
    ];

    if (function_exists('grid402_atomic_write')) {
        grid402_atomic_write($cacheFile, $result);
    } else {
        @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    return $result;
}

/**
 * Calcula o Compliance Score 360 consolidado cruzando cadastro, sanções reais e regime tributário.
 */
function grid402_service_compliance(string $cnpj, bool $bypassCache = false, bool $isSandbox = false): array {
    $clean = preg_replace('/\D/', '', trim($cnpj));

    if (!grid402_validate_cnpj_digits($clean)) {
        return [
            'success' => false,
            'error' => 'InvalidCNPJ',
            'message' => 'O CNPJ informado é matematicamente inválido ou possui dígitos verificadores incorretos.',
            'cnpj' => $cnpj,
            'code' => 400,
        ];
    }

    // 1. Consulta Sanções CGU (fail-closed antes de qualquer score)
    $sanctionsData = grid402_service_sanctions($clean, $bypassCache, $isSandbox);
    if (!($sanctionsData['success'] ?? false)) {
        return $sanctionsData;
    }

    // 2. Consulta Cadastral Receita Federal
    $cnpjData = grid402_service_cnpj($clean, $bypassCache);
    if (!($cnpjData['success'] ?? false)) {
        if ($isSandbox && !empty($sanctionsData['sandbox_mock'])) {
            $cnpjData = [
                'success' => true,
                'razao_social' => 'EMPRESA SANDBOX DEMONSTRACAO LTDA',
                'situacao_cadastral' => 'ATIVA',
                'data_abertura' => '2020-01-10',
                'endereco' => ['municipio' => 'SAO PAULO', 'uf' => 'SP'],
                'cached' => false,
            ];
        } else {
            return $cnpjData;
        }
    }

    // 3. Consulta Simples Nacional
    $simplesData = grid402_service_simples($clean, $bypassCache);
    if (!($simplesData['success'] ?? false) && $isSandbox && !empty($sanctionsData['sandbox_mock'])) {
        $simplesData = ['success' => true, 'optante_simples' => false, 'optante_simei' => false, 'situacao_atual' => 'NAO_OPTANTE'];
    }

    // 4. Algoritmo Determinístico de Pontuação de Risco (Score 0 a 100)
    $score = 100;
    $flags = [];

    $situacaoCadastral = strtoupper((string) ($cnpjData['situacao_cadastral'] ?? 'ATIVA'));
    if ($situacaoCadastral !== 'ATIVA') {
        $score -= 60;
        $flags[] = [
            'tipo' => 'CRITICO',
            'codigo' => 'EMPRESA_INATIVA',
            'descricao' => "Situação cadastral na Receita Federal não é ativa ({$situacaoCadastral}).",
        ];
    }

    if (!empty($sanctionsData['has_sanctions'])) {
        $score -= 70;
        $flags[] = [
            'tipo' => 'CRITICO',
            'codigo' => 'SANCAO_CGU_ATIVA',
            'descricao' => 'Empresa possui sanções administrativas ativas registradas no CEIS ou CNEP.',
        ];
    }

    // Corrigido: lê data_abertura (campo normalizado de cnpj.php) com fallback para data_inicio_atividade
    $dataInicioAtividade = (string) ($cnpjData['data_abertura'] ?? ($cnpjData['data_inicio_atividade'] ?? ''));
    if ($dataInicioAtividade !== '') {
        $timestampAbertura = strtotime($dataInicioAtividade);
        if ($timestampAbertura !== false) {
            $diasAtividade = (time() - $timestampAbertura) / 86400;
            if ($diasAtividade < 180) {
                $score -= 15;
                $flags[] = [
                    'tipo' => 'ATENCAO',
                    'codigo' => 'EMPRESA_RECEM_ABERTA',
                    'descricao' => 'Empresa possui menos de 6 meses de atividade cadastrada.',
                ];
            }
        }
    }

    $score = max(0, min(100, $score));

    // Classificação determinística baseada em regras
    $status = 'APROVADO';
    if ($score < 50) {
        $status = 'REJEITADO';
    } elseif ($score < 85) {
        $status = 'ALERTA';
    }

    $isCached = !empty($cnpjData['cached']) || !empty($sanctionsData['cached']);

    return [
        'success' => true,
        'cnpj' => grid402_format_cnpj($clean),
        'cnpj_raw' => $clean,
        'razao_social' => $cnpjData['razao_social'] ?? '',
        'score' => $score,
        'status' => $status,
        'classification_engine' => 'deterministic_rule_based',
        'flags' => $flags,
        'summary' => [
            'situacao_cadastral' => $situacaoCadastral,
            'has_sanctions' => !empty($sanctionsData['has_sanctions']),
            'total_sanctions' => $sanctionsData['total_sanctions'] ?? 0,
            'cadastros_consultados' => $sanctionsData['cadastros_consultados'] ?? ['CEIS', 'CNEP'],
            'optante_simples' => !empty($simplesData['optante_simples']),
            'optante_simei' => !empty($simplesData['optante_simei']),
            'regime_tributario' => $simplesData['situacao_atual'] ?? 'DESCONHECIDO',
            'data_abertura' => $dataInicioAtividade,
            'uf' => $cnpjData['endereco']['uf'] ?? ($cnpjData['uf'] ?? ''),
        ],
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
        'legal_disclaimer' => 'Classificação informativa gerada por regras matemáticas determinísticas sobre bases públicas oficiais (Receita Federal e CGU CEIS/CNEP). Não constitui aconselhamento jurídico, decisão de crédito ou substituição de diligência humana.',
        'data_protection_compliance' => $cnpjData['data_protection_compliance'] ?? 'LGPD Art. 1º e GDPR Recital 14 (Sem QSA ou CPF de sócios)',
        'cached' => $isCached,
    ];
}

/**
 * Previsão / Teaser de Sanções para exibição prévia no desafio 402
 */
function grid402_teaser_sanctions(string $cnpj): array {
    $clean = preg_replace('/\D/', '', trim($cnpj));
    return [
        'preview' => [
            'cnpj' => grid402_format_cnpj($clean),
            'cadastros_analisados' => 'CEIS e CNEP (CGU)',
            'base_oficial' => 'Portal da Transparência Federal',
            'tipo_consulta' => 'Sanções Administrativas e Inidoneidade',
        ],
        'locked_fields' => [
            'has_sanctions',
            'total_sanctions',
            'sanctions',
            '_oracle_proof',
        ],
    ];
}

/**
 * Previsão / Teaser do Simples Nacional para exibição prévia no desafio 402
 */
function grid402_teaser_simples(string $cnpj): array {
    $clean = preg_replace('/\D/', '', trim($cnpj));
    return [
        'preview' => [
            'cnpj' => grid402_format_cnpj($clean),
            'base_oficial' => 'Receita Federal do Brasil',
            'regimes_cobertos' => 'Simples Nacional e SIMEI (MEI)',
            'tipo_consulta' => 'Enquadramento Tributário e Retenções',
        ],
        'locked_fields' => [
            'optante_simples',
            'data_opcao_simples',
            'optante_simei',
            'data_opcao_simei',
            'situacao_atual',
            '_oracle_proof',
        ],
    ];
}

/**
 * Previsão / Teaser do Compliance Score 360 para exibição prévia no desafio 402
 */
function grid402_teaser_compliance(string $cnpj): array {
    $clean = preg_replace('/\D/', '', trim($cnpj));
    return [
        'preview' => [
            'cnpj' => grid402_format_cnpj($clean),
            'modelo_analise' => 'Score Determinístico 360 (0 a 100)',
            'fontes_cruzadas' => 'Receita Federal, CGU CEIS e CNEP',
            'classificacao_tipo' => 'APROVADO, ALERTA ou REJEITADO',
        ],
        'locked_fields' => [
            'score',
            'status',
            'flags',
            'summary',
            '_oracle_proof',
        ],
    ];
}
