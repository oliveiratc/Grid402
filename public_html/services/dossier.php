<?php
/**
 * Grid402 - Micro-serviço Premium de Dossiê 360º KYB para Agentes Autônomos
 *
 * Consolida em chamada atômica única:
 * - Dados Cadastrais da Receita Federal (CNPJ — estritamente Zero PII)
 * - Enquadramento Tributário (Simples Nacional e MEI)
 * - Sanções Administrativas e Inidoneidade (CEIS e CNEP da CGU)
 * - Compliance Score 360 (0 a 100)
 * - Veredito Sintetizado para IA (APPROVED, FLAGGED, REJECTED)
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/cnpj.php';
require_once __DIR__ . '/compliance.php';

/**
 * Motor determinístico de veredito para tomada de decisão por agentes autônomos de IA.
 */
function grid402_dossier_compute_verdict(array $company, array $taxRegime, array $sanctions, array $complianceData): array {
    $situacao = strtoupper(trim((string) ($company['situacao_cadastral'] ?? 'DESCONHECIDA')));
    $hasSanctions = !empty($sanctions['has_sanctions']);
    $totalSanctions = (int) ($sanctions['total_sanctions'] ?? 0);
    $score = (int) ($complianceData['score'] ?? 100);
    $complianceFlags = is_array($complianceData['flags'] ?? null) ? $complianceData['flags'] : [];

    $alerts = [];
    $hasAttentionAlert = false;

    if ($situacao !== 'ATIVA') {
        $alerts[] = [
            'severity' => 'CRITICAL',
            'code' => 'COMPANY_NOT_ACTIVE',
            'message' => "Situação cadastral na Receita Federal não está ativa ({$situacao}).",
        ];
    }

    if ($hasSanctions) {
        $alerts[] = [
            'severity' => 'CRITICAL',
            'code' => 'CGU_SANCTION_ACTIVE',
            'message' => "Empresa possui {$totalSanctions} registro(s) de sanção administrativa ativa no CEIS/CNEP da CGU.",
        ];
    }

    foreach ($complianceFlags as $flag) {
        if (!is_array($flag)) {
            continue;
        }
        $code = (string) ($flag['codigo'] ?? '');
        if ($code === 'EMPRESA_INATIVA' || $code === 'SANCAO_CGU_ATIVA') {
            continue;
        }
        $tipo = strtoupper((string) ($flag['tipo'] ?? 'ATENCAO'));
        if ($tipo === 'INFO') {
            $alerts[] = [
                'severity' => 'INFO',
                'code' => $code !== '' ? $code : 'COMPLIANCE_INFO',
                'message' => (string) ($flag['descricao'] ?? 'Registro informativo de transparência regulatória.'),
            ];
            continue;
        }
        $alerts[] = [
            'severity' => ($tipo === 'CRITICO') ? 'CRITICAL' : 'WARNING',
            'code' => $code !== '' ? $code : 'COMPLIANCE_NOTICE',
            'message' => (string) ($flag['descricao'] ?? 'Ponto de atenção detectado na análise de compliance.'),
        ];
        $hasAttentionAlert = true;
    }

    $capitalSocial = (float) ($company['capital_social'] ?? 0);
    if ($situacao === 'ATIVA' && $capitalSocial <= 0 && empty($taxRegime['opcao_pelo_mei'])) {
        $alerts[] = [
            'severity' => 'WARNING',
            'code' => 'ZERO_DECLARED_CAPITAL',
            'message' => 'Capital social declarado zerado ou não informado na base pública.',
        ];
        $hasAttentionAlert = true;
    }

    $score = max(0, min(100, $score));

    $hasCriticalFlag = false;
    foreach ($alerts as $al) {
        if (($al['severity'] ?? '') === 'CRITICAL') {
            $hasCriticalFlag = true;
            break;
        }
    }

    if ($situacao !== 'ATIVA' || $hasSanctions || $hasCriticalFlag) {
        $status = 'REJECTED';
        $riskLevel = 'HIGH';
        if ($hasSanctions && $situacao !== 'ATIVA') {
            $summary = "Classificação determinística de alto risco: empresa com situação {$situacao} na Receita Federal e {$totalSanctions} registro(s) no CEIS/CNEP da CGU (score {$score}/100). Uso exclusivamente informativo.";
        } elseif ($hasSanctions) {
            $summary = "Classificação determinística de alto risco: empresa consta com {$totalSanctions} registro(s) ativo(s) no CEIS/CNEP da CGU (score {$score}/100). Recomenda-se verificação documental humana antes de decisão negocial.";
        } else {
            $summary = "Classificação determinística de alto risco: empresa encontra-se com situação cadastral {$situacao} na Receita Federal (score {$score}/100). Uso exclusivamente informativo.";
        }
    } elseif ($score < 70 || $hasAttentionAlert) {
        $status = 'FLAGGED';
        $riskLevel = 'MEDIUM';
        $summary = "Empresa ATIVA na Receita Federal e sem apontamentos no CEIS/CNEP, porém com pontos de atenção cadastrais (score {$score}/100). Uso informativo; recomenda-se revisão humana.";
    } else {
        $status = 'APPROVED';
        $riskLevel = 'LOW';
        $summary = "Empresa ATIVA na Receita Federal, sem registros no CEIS/CNEP da CGU e com alta consistência cadastral pelas regras aplicadas (score {$score}/100). Uso exclusivamente informativo.";
    }

    return [
        'status' => $status,
        'score' => $score,
        'risk_level' => $riskLevel,
        'classification_engine' => 'deterministic_rule_based',
        'label' => 'Classificação Determinística de Regras (Pronta para IA)',
        'alerts' => $alerts,
        'summary' => $summary,
    ];
}

/**
 * Executa a agregação completa do Dossiê 360º KYB para um CNPJ (Zero-DB com cache atômico 24h e CGU fail-closed).
 */
function grid402_service_dossier(string $cnpj, bool $bypassCache = false, bool $isSandbox = false): array {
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

    $cacheFile = GRID402_PRIVATE_DIR . '/dossier_' . $clean . '.json';
    $cacheTtlSeconds = 86400; // 24 horas

    if (!$bypassCache && !$isSandbox && file_exists($cacheFile)) {
        $mtime = @filemtime($cacheFile);
        $age = time() - ($mtime ?: 0);
        if ($mtime && $age < $cacheTtlSeconds) {
            $rawContent = @file_get_contents($cacheFile);
            if ($rawContent) {
                $cached = @json_decode($rawContent, true);
                if (is_array($cached) && isset($cached['verdict']['status']) && ((int) ($cached['schema_version'] ?? 1)) >= 2) {
                    $cached['cached'] = true;
                    $cached['cache_age_seconds'] = $age;
                    if (is_array($cached['tax_regime'] ?? null)) {
                        $cached['tax_regime']['verificacao'] ??= ['simples' => 'nao_informado', 'mei' => 'nao_informado'];
                    }
                    return $cached;
                }
            }
        }
    }

    // 1. Consulta Sanções CGU (CEIS e CNEP) — fail-closed antes de aprovar qualquer dossiê
    $sanctionsData = grid402_service_sanctions($clean, $bypassCache, $isSandbox);
    if (!($sanctionsData['success'] ?? false)) {
        return $sanctionsData;
    }

    // 2. Consulta Cadastral Receita Federal (com minimização LGPD automática para MEI/EI 213-5)
    $cnpjData = grid402_service_cnpj($clean, $bypassCache);
    if (!($cnpjData['success'] ?? false)) {
        if ($isSandbox && !empty($sanctionsData['sandbox_mock'])) {
            $cnpjData = [
                'success' => true,
                'razao_social' => 'EMPRESA SANDBOX DEMONSTRACAO LTDA',
                'nome_fantasia' => '',
                'situacao_cadastral' => 'ATIVA',
                'data_abertura' => '2020-01-10',
                'natureza_juridica' => '206-2 - Sociedade Empresária Limitada',
                'cnae_fiscal' => 6201501,
                'cnae_fiscal_descricao' => 'Desenvolvimento de programas de computador sob encomenda',
                'capital_social' => 100000.0,
                'endereco' => ['municipio' => 'SAO PAULO', 'uf' => 'SP'],
                'endereco_mascarado_lgpd' => false,
            ];
        } else {
            return $cnpjData;
        }
    }

    // 3. Consulta Enquadramento Tributário (Simples Nacional e MEI)
    $simplesData = grid402_service_simples($clean, $bypassCache);
    $taxVerification = !empty($simplesData['success'])
        ? ($simplesData['verificacao'] ?? ['simples' => 'nao_informado', 'mei' => 'nao_informado'])
        : ['simples' => 'indisponivel', 'mei' => 'indisponivel'];
    if (!($simplesData['success'] ?? false) && $isSandbox && !empty($sanctionsData['sandbox_mock'])) {
        $simplesData = ['success' => true, 'optante_simples' => false, 'optante_simei' => false, 'situacao_atual' => 'NAO_OPTANTE'];
    }

    // 4. Consulta Compliance Score 360 consolidado (também fail-closed)
    $complianceData = grid402_service_compliance($clean, $bypassCache, $isSandbox);
    if (!($complianceData['success'] ?? false)) {
        return $complianceData;
    }

    // Projeção estrita por allowlist de Pessoa Jurídica (sem QSA ou CPF; MEI com endereço já restrito a município/UF)
    $endereco = is_array($cnpjData['endereco'] ?? null) ? $cnpjData['endereco'] : [];
    $company = [
        'razao_social' => (string) ($cnpjData['razao_social'] ?? ''),
        'nome_fantasia' => (string) ($cnpjData['nome_fantasia'] ?? ''),
        'situacao_cadastral' => strtoupper((string) ($cnpjData['situacao_cadastral'] ?? 'ATIVA')),
        'data_abertura' => (string) ($cnpjData['data_abertura'] ?? ($cnpjData['data_inicio_atividade'] ?? '')),
        'natureza_juridica' => (string) ($cnpjData['natureza_juridica'] ?? ''),
        'cnae_fiscal' => $cnpjData['cnae_fiscal'] ?? null,
        'cnae_fiscal_descricao' => (string) ($cnpjData['cnae_fiscal_descricao'] ?? ''),
        'capital_social' => (float) ($cnpjData['capital_social'] ?? 0),
        'municipio' => (string) ($endereco['municipio'] ?? ($cnpjData['municipio'] ?? '')),
        'uf' => (string) ($endereco['uf'] ?? ($cnpjData['uf'] ?? '')),
        'endereco_mascarado_lgpd' => !empty($cnpjData['endereco_mascarado_lgpd']),
    ];

    $optSimples = !empty($simplesData['optante_simples']);
    $optMei = !empty($simplesData['optante_simei']);
    $regimeResumo = (string) ($simplesData['situacao_atual'] ?? ($optMei ? 'Optante pelo SIMEI (MEI)' : ($optSimples ? 'Optante pelo Simples Nacional' : 'Lucro Real / Presumido (Não optante pelo Simples)')));

    $taxRegime = [
        'opcao_pelo_simples' => $optSimples,
        'opcao_pelo_mei' => $optMei,
        'verificacao' => $taxVerification,
        'regime_resumido' => $regimeResumo,
    ];

    $sanctionsRecords = is_array($sanctionsData['sanctions'] ?? null) ? $sanctionsData['sanctions'] : [];
    $sanctions = [
        'has_sanctions' => !empty($sanctionsData['has_sanctions']),
        'total_sanctions' => (int) ($sanctionsData['total_sanctions'] ?? count($sanctionsRecords)),
        'cadastros_consultados' => $sanctionsData['cadastros_consultados'] ?? ['CEIS', 'CNEP'],
        'records' => $sanctionsRecords,
    ];

    $verdict = grid402_dossier_compute_verdict($company, $taxRegime, $sanctions, $complianceData);

    $result = [
        'success' => true,
        'schema_version' => 2,
        'service' => 'dossier',
        'cnpj' => grid402_format_cnpj($clean),
        'cnpj_raw' => $clean,
        'verdict' => $verdict,
        'company' => $company,
        'tax_regime' => $taxRegime,
        'sanctions' => $sanctions,
        'cadastros_status' => is_array($complianceData['cadastros_status'] ?? null) ? $complianceData['cadastros_status'] : [
            'tcu_inidoneos' => 'UNAVAILABLE',
            'cvm_participants' => 'UNAVAILABLE',
            'bcb_proibidos' => 'UNAVAILABLE',
        ],
        'regulatory_checks' => is_array($complianceData['regulatory_checks'] ?? null) ? $complianceData['regulatory_checks'] : [],
        'compliance_score' => [
            'score' => (int) ($complianceData['score'] ?? $verdict['score']),
            'classification_engine' => 'deterministic_rule_based',
            'factors' => is_array($complianceData['flags'] ?? null) ? $complianceData['flags'] : [],
        ],
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)',
        'legal_disclaimer' => 'Classificação Determinística de Regras (Pronta para IA) com caráter exclusivamente informativo. Não substitui decisão humana, auditoria jurídica/contábil ou análise de crédito regulada (LGPD Art. 20 / GDPR Art. 22).',
        'data_protection_compliance' => $cnpjData['data_protection_compliance'] ?? 'LGPD Art. 1º e GDPR Recital 14 (Sem QSA ou CPF de sócios)',
        'cached' => false,
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ];

    if (empty($sanctionsData['sandbox_mock']) && !in_array('indisponivel', $taxVerification, true)) {
        grid402_atomic_write($cacheFile, $result);
    }

    return $result;
}

/**
 * Gera prévia estrutural estática/mascarada (Teaser) do Dossiê 360º para exibição no desafio HTTP 402 antes do pagamento.
 * Nunca consulta Receita Federal nem CGU no 402 e nunca vaza has_sanctions, razao_social ou situacao_cadastral reais.
 */
function grid402_teaser_dossier(string $cnpj): array {
    $clean = preg_replace('/\D/', '', trim($cnpj));
    $formattedCnpj = grid402_validate_cnpj_digits($clean) ? grid402_format_cnpj($clean) : $cnpj;
    $preview = [
        'cnpj' => $formattedCnpj,
        'modelo_analise' => 'Dossiê 360º KYB + Classificação Determinística de Regras (Pronta para IA)',
        'fontes_cruzadas' => 'Receita Federal (CNPJ), Simples Nacional/MEI e CGU (CEIS/CNEP)',
        'veredito_tipo' => 'APPROVED, FLAGGED ou REJECTED',
        'preview_mode' => 'static_schema_sample',
        'sample_schema' => [
            'verdict' => [
                'status' => 'APPROVED | FLAGGED | REJECTED',
                'score' => '0-100',
                'risk_level' => 'LOW | MEDIUM | HIGH',
            ],
            'company' => [
                'razao_social' => '[LOCKED — unlock via x402 or Session Pass]',
                'situacao_cadastral' => '[LOCKED]',
                'municipio' => '[LOCKED]',
                'uf' => '[LOCKED]',
            ],
            'tax_regime' => [
                'opcao_pelo_simples' => '[LOCKED]',
                'opcao_pelo_mei' => '[LOCKED]',
            ],
            'sanctions' => [
                'has_sanctions' => '[LOCKED]',
                'total_sanctions' => '[LOCKED]',
            ],
        ],
    ];

    return [
        'preview' => $preview,
        'locked_fields' => [
            'verdict',
            'company.razao_social',
            'company.situacao_cadastral',
            'company',
            'tax_regime',
            'sanctions.has_sanctions',
            'sanctions.records',
            'compliance_score',
            '_oracle_proof',
        ],
    ];
}
