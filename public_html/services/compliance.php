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
require_once __DIR__ . '/cgu_index.php';
require_once __DIR__ . '/mte_lista_suja_index.php';
require_once __DIR__ . '/tcu_inidoneos.php';
require_once __DIR__ . '/cvm_participants.php';
require_once __DIR__ . '/bcb_proibidos.php';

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
 * Executa consultas CEIS, CNEP, CEPIM e Acordos de Leniência em paralelo via curl_multi (ou via mock transport em testes).
 *
 * @return array<string, array{ok: bool, status: int, data: mixed, error: ?string}>
 */
function grid402_compliance_cgu_fetch_parallel(string $cleanCnpj, string $apiKey): array {
    $ampChar = chr(38);
    $endpointQueries = [
        'ceis' => "ceis?codigoSancionado={$cleanCnpj}" . $ampChar . 'pagina=1',
        'cnep' => "cnep?codigoSancionado={$cleanCnpj}" . $ampChar . 'pagina=1',
        'cepim' => "cepim?cnpjSancionado={$cleanCnpj}" . $ampChar . 'pagina=1',
        'acordos-leniencia' => "acordos-leniencia?cnpjSancionado={$cleanCnpj}" . $ampChar . 'pagina=1',
    ];

    $transport = $GLOBALS['grid402_compliance_http_transport'] ?? null;
    if (is_callable($transport)) {
        $mockResults = [];
        foreach (array_keys($endpointQueries) as $ep) {
            $resp = $transport($ep, $cleanCnpj, $apiKey);
            $mockResults[$ep] = is_array($resp)
                ? $resp
                : ['ok' => false, 'status' => 503, 'data' => null, 'error' => 'NotMocked'];
        }
        return $mockResults;
    }

    $mh = curl_multi_init();
    $handles = [];

    foreach ($endpointQueries as $ep => $queryPath) {
        $url = "https://api.portaldatransparencia.gov.br/api-de-dados/{$queryPath}";
        $ch = curl_init($url);
        $opts = [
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
        ];
        if (DIRECTORY_SEPARATOR === '\\' && defined('CURLOPT_SSL_OPTIONS') && defined('CURLSSLOPT_NATIVE_CA')) {
            $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        curl_setopt_array($ch, $opts);
        curl_multi_add_handle($mh, $ch);
        $handles[$ep] = $ch;
    }

    $active = null;
    do {
        $mrc = curl_multi_exec($mh, $active);
        if ($active && $mrc === CURLM_OK) {
            if (curl_multi_select($mh, 0.2) === -1) {
                usleep(10000);
            }
        }
    } while ($active && $mrc === CURLM_OK);

    $results = [];
    foreach ($handles as $ep => $ch) {
        $raw = curl_multi_getcontent($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);

        if ($raw === false || $status < 200 || $status >= 400) {
            $results[$ep] = [
                'ok' => false,
                'status' => $status > 0 ? $status : 503,
                'data' => null,
                'error' => $curlErr !== '' ? $curlErr : ('HTTP ' . $status),
            ];
            continue;
        }

        $decoded = @json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            $results[$ep] = [
                'ok' => false,
                'status' => 502,
                'data' => null,
                'error' => 'InvalidJSON',
            ];
            continue;
        }

        $results[$ep] = [
            'ok' => true,
            'status' => $status,
            'data' => $decoded,
            'error' => null,
        ];
    }

    curl_multi_close($mh);
    return $results;
}

/**
 * Monta payload padrao de sancoes CGU a partir de uma lista normalizada.
 *
 * @param array<int, array<string, mixed>> $sanctions
 * @return array<string, mixed>
 */
function grid402_compliance_build_sanctions_payload(string $cleanCnpj, array $sanctions, array $meta = []): array {
    $checkedAt = (string) ($meta['checked_at'] ?? gmdate('Y-m-d\TH:i:s\Z'));
    $dataAsOf = (string) ($meta['data_as_of'] ?? $checkedAt);
    $cadastros = isset($meta['cadastros_consultados']) && is_array($meta['cadastros_consultados'])
        ? array_values($meta['cadastros_consultados'])
        : ['CEIS', 'CNEP'];
    $fonteLabel = count($cadastros) > 2
        ? 'Controladoria-Geral da União (CGU — ' . implode(', ', $cadastros) . ')'
        : 'Controladoria-Geral da União (CGU — CEIS e CNEP)';
    $payload = [
        'success' => true,
        'schema_version' => 2,
        'cnpj' => grid402_format_cnpj($cleanCnpj),
        'cnpj_raw' => $cleanCnpj,
        'has_sanctions' => count($sanctions) > 0,
        'total_sanctions' => count($sanctions),
        'cadastros_consultados' => $cadastros,
        'sanctions' => array_values($sanctions),
        'checked_at' => $checkedAt,
        'data_as_of' => $dataAsOf,
        'source_mode' => (string) ($meta['source_mode'] ?? 'live_api'),
        'stale' => !empty($meta['stale']),
        'fonte_oficial' => $fonteLabel,
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Lei nº 12.846/2013)',
        'data_protection_compliance' => 'LGPD Art. 1º e GDPR Recital 14 (Dados Corporativos — Zero QSA/CPF)',
        'cached' => !empty($meta['cached']),
    ];
    if (isset($meta['cadastros_status']) && is_array($meta['cadastros_status'])) {
        $payload['cadastros_status'] = $meta['cadastros_status'];
    }
    if (isset($meta['cache_age_seconds'])) {
        $payload['cache_age_seconds'] = (int) $meta['cache_age_seconds'];
    }
    if (!empty($meta['stale']) && !empty($meta['stale_reason'])) {
        $payload['stale_reason'] = (string) $meta['stale_reason'];
    }
    return $payload;
}

/**
 * Resolve fallback stale-if-error da CGU (<= 72h) via cache em disco ou indice local envelhecido.
 *
 * @return array<string, mixed>|null
 */
function grid402_compliance_try_stale_sanctions(string $cleanCnpj, ?array $staleItemCandidate): ?array {
    $maxStaleAge = grid402_cgu_stale_max_age_seconds();

    if (is_array($staleItemCandidate) && isset($staleItemCandidate['data']) && is_array($staleItemCandidate['data'])) {
        $age = (int) ($staleItemCandidate['age'] ?? 0);
        if ($age <= $maxStaleAge) {
            $item = $staleItemCandidate['data'];
            $item['success'] = true;
            $item['cached'] = true;
            $item['cache_age_seconds'] = $age;
            $item['stale'] = true;
            $item['stale_reason'] = 'upstream_unavailable';
            $item['source_mode'] = 'stale_cache';
            $item['data_as_of'] = (string) ($item['data_as_of'] ?? $item['checked_at'] ?? gmdate('Y-m-d\TH:i:s\Z', time() - $age));
            return $item;
        }
    }

    $localStale = grid402_cgu_lookup_local_index($cleanCnpj, $maxStaleAge);
    if (is_array($localStale)) {
        return grid402_compliance_build_sanctions_payload($cleanCnpj, $localStale['sanctions'], [
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'data_as_of' => $localStale['data_as_of'],
            'source_mode' => 'stale_cache',
            'stale' => true,
            'stale_reason' => 'upstream_unavailable',
            'cached' => true,
            'cache_age_seconds' => $localStale['age_seconds'],
        ]);
    }

    return null;
}

/**
 * Consulta sanções ativas nos cadastros CEIS e CNEP da CGU para um CNPJ (local_index -> curl_multi -> stale-if-error 72h -> fail-closed 503).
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
            'data_as_of' => gmdate('Y-m-d\TH:i:s\Z'),
            'source_mode' => 'sandbox_mock',
            'stale' => false,
            'fonte_oficial' => 'Controladoria-Geral da União (CGU — Sandbox Mock)',
            'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Lei nº 12.846/2013)',
            'data_protection_compliance' => 'LGPD Art. 1º e GDPR Recital 14 (Dados Corporativos — Sandbox)',
            'cached' => false,
        ];
    }

    // 1. Prioridade maxima: indice local diario CGU (<= 48h, <5ms, zero rate limit)
    if (!$bypassCache) {
        $localHit = grid402_cgu_lookup_local_index($clean, grid402_cgu_index_max_age_seconds());
        if (is_array($localHit)) {
            $localSanctions = $localHit['sanctions'];
            $localCadastros = ['CEIS', 'CNEP'];
            $localStatus = [
                'CEIS' => ['status' => 'ok', 'source' => 'local_index'],
                'CNEP' => ['status' => 'ok', 'source' => 'local_index'],
            ];
            $mteLocal = grid402_mte_lista_suja_lookup($clean);
            if (($mteLocal['status'] ?? '') === 'ok') {
                $mteRecords = is_array($mteLocal['records'] ?? null) ? $mteLocal['records'] : [];
                $localSanctions = array_merge($localSanctions, grid402_mte_lista_suja_to_sanctions($mteRecords));
                $localCadastros[] = 'LISTA_SUJA_MTE';
                $localStatus['LISTA_SUJA_MTE'] = [
                    'status' => 'ok',
                    'count' => count($mteRecords),
                    'data_as_of' => $mteLocal['data_as_of'] ?? null,
                ];
            } else {
                $localStatus['LISTA_SUJA_MTE'] = [
                    'status' => 'unavailable',
                    'count' => 0,
                    'reason' => (string) ($mteLocal['reason'] ?? 'index_missing'),
                ];
            }
            return grid402_compliance_build_sanctions_payload($clean, $localSanctions, [
                'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
                'data_as_of' => $localHit['data_as_of'],
                'source_mode' => 'local_index',
                'stale' => false,
                'cached' => true,
                'cache_age_seconds' => $localHit['age_seconds'],
                'cadastros_consultados' => $localCadastros,
                'cadastros_status' => $localStatus,
            ]);
        }
    }

    $cacheFile = GRID402_PRIVATE_DIR . '/sanctions_' . $clean . '.json';
    $cacheTtlSeconds = 21600; // 6 horas
    $staleMaxAgeSeconds = grid402_cgu_stale_max_age_seconds(); // 72 horas
    $staleItemCandidate = null;

    if (file_exists($cacheFile)) {
        $mtime = @filemtime($cacheFile);
        $age = $mtime ? max(0, time() - $mtime) : PHP_INT_MAX;
        $rawContent = @file_get_contents($cacheFile);
        if ($rawContent) {
            $cached = @json_decode($rawContent, true);
            if (is_array($cached) && isset($cached['cnpj']) && ((int) ($cached['schema_version'] ?? 1)) >= 2) {
                if (!$bypassCache && $age < $cacheTtlSeconds) {
                    $cached['cached'] = true;
                    $cached['cache_age_seconds'] = $age;
                    $cached['stale'] = false;
                    $cached['source_mode'] = (string) ($cached['source_mode'] ?? 'live_api');
                    $cached['data_as_of'] = (string) ($cached['data_as_of'] ?? $cached['checked_at'] ?? gmdate('Y-m-d\TH:i:s\Z', $mtime));
                    return $cached;
                }
                if ($age <= $staleMaxAgeSeconds) {
                    $staleItemCandidate = ['data' => $cached, 'age' => $age];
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
        if (!$bypassCache) {
            $staleFallback = grid402_compliance_try_stale_sanctions($clean, $staleItemCandidate);
            if (is_array($staleFallback)) {
                return $staleFallback;
            }
        }
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'reason' => 'cgu_api_key_missing',
            'code' => 503,
            'message' => $isSandbox
                ? 'A chave GRID402_CGU_API_KEY não está configurada neste nó. Configure a chave gratuita da CGU no .env; nenhuma cobrança foi efetuada.'
                : 'A chave de API do Portal da Transparência da CGU (GRID402_CGU_API_KEY) não está configurada neste nó. Nenhuma cobrança foi efetuada.',
            'cnpj' => grid402_format_cnpj($clean),
        ];
    }

    // 2. Consulta paralela (curl_multi) aos QUATRO cadastros oficiais da CGU (CEIS, CNEP, CEPIM e Acordos de Leniência)
    $parallel = grid402_compliance_cgu_fetch_parallel($clean, $apiKey);
    $ceisResp = $parallel['ceis'] ?? ['ok' => false, 'data' => null];
    $cnepResp = $parallel['cnep'] ?? ['ok' => false, 'data' => null];
    $cepimResp = $parallel['cepim'] ?? ['ok' => false, 'data' => null, 'status' => 503];
    $lenienciaResp = $parallel['acordos-leniencia'] ?? ['ok' => false, 'data' => null, 'status' => 503];

    if (empty($ceisResp['ok']) || !is_array($ceisResp['data'])) {
        if (!$bypassCache) {
            $staleFallback = grid402_compliance_try_stale_sanctions($clean, $staleItemCandidate);
            if (is_array($staleFallback)) {
                return $staleFallback;
            }
        }
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'failed_registry' => 'CEIS',
            'code' => 503,
            'message' => 'O cadastro CGU CEIS está temporariamente indisponível. Fail-closed aplicado; nenhuma cobrança foi efetuada.',
            'cnpj' => grid402_format_cnpj($clean),
        ];
    }

    if (empty($cnepResp['ok']) || !is_array($cnepResp['data'])) {
        if (!$bypassCache) {
            $staleFallback = grid402_compliance_try_stale_sanctions($clean, $staleItemCandidate);
            if (is_array($staleFallback)) {
                return $staleFallback;
            }
        }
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
    $cadastrosConsultados = ['CEIS', 'CNEP'];
    $cadastrosStatus = [
        'CEIS' => ['status' => 'ok', 'count' => count($ceisResp['data'])],
        'CNEP' => ['status' => 'ok', 'count' => count($cnepResp['data'])],
    ];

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

    // Cadastros adicionais da mesma API CGU (degradação transparente: informa status individual sem derrubar CEIS/CNEP)
    if (!empty($cepimResp['ok']) && is_array($cepimResp['data'])) {
        $cadastrosConsultados[] = 'CEPIM';
        $cepimCount = 0;
        foreach ($cepimResp['data'] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $cepimCount++;
            $sanctions[] = [
                'cadastro' => 'CEPIM',
                'orgao_sancionador' => (string) ($item['orgaoSuperior']['nome'] ?? $item['convenio']['orgao'] ?? 'Órgão Federal'),
                'motivo' => (string) ($item['motivoImpedimento'] ?? 'Entidade sem fins lucrativos impedida (CEPIM)'),
                'data_inicio' => $item['dataReferencia'] ?? null,
                'data_fim' => null,
                'situacao' => 'ATIVA',
            ];
        }
        $cadastrosStatus['CEPIM'] = ['status' => 'ok', 'count' => $cepimCount];
    } else {
        $cadastrosStatus['CEPIM'] = [
            'status' => 'unavailable',
            'count' => 0,
            'error_status' => (int) ($cepimResp['status'] ?? 503),
        ];
    }

    if (!empty($lenienciaResp['ok']) && is_array($lenienciaResp['data'])) {
        $cadastrosConsultados[] = 'ACORDOS_LENIENCIA';
        $lenCount = 0;
        foreach ($lenienciaResp['data'] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $lenCount++;
            $sanctions[] = [
                'cadastro' => 'ACORDOS_LENIENCIA',
                'orgao_sancionador' => (string) ($item['orgaoResponsavel'] ?? 'Controladoria-Geral da União'),
                'motivo' => 'Acordo de Leniência (Lei 12.846/2013)' . (!empty($item['situacaoAcordo']) ? ' — ' . (string) $item['situacaoAcordo'] : ''),
                'data_inicio' => $item['dataInicioAcordo'] ?? null,
                'data_fim' => $item['dataFimAcordo'] ?? null,
                'situacao' => (string) ($item['situacaoAcordo'] ?? 'VIGENTE'),
            ];
        }
        $cadastrosStatus['ACORDOS_LENIENCIA'] = ['status' => 'ok', 'count' => $lenCount];
    } else {
        $cadastrosStatus['ACORDOS_LENIENCIA'] = [
            'status' => 'unavailable',
            'count' => 0,
            'error_status' => (int) ($lenienciaResp['status'] ?? 503),
        ];
    }

    // 5a lista: Lista Suja do Trabalho Escravo (MTE / SIT — índice local Zero-PII, <5ms)
    $mteLive = grid402_mte_lista_suja_lookup($clean);
    if (($mteLive['status'] ?? '') === 'ok') {
        $mteRecords = is_array($mteLive['records'] ?? null) ? $mteLive['records'] : [];
        $sanctions = array_merge($sanctions, grid402_mte_lista_suja_to_sanctions($mteRecords));
        $cadastrosConsultados[] = 'LISTA_SUJA_MTE';
        $cadastrosStatus['LISTA_SUJA_MTE'] = [
            'status' => 'ok',
            'count' => count($mteRecords),
            'data_as_of' => $mteLive['data_as_of'] ?? null,
        ];
    } else {
        $cadastrosStatus['LISTA_SUJA_MTE'] = [
            'status' => 'unavailable',
            'count' => 0,
            'reason' => (string) ($mteLive['reason'] ?? 'index_missing'),
        ];
    }

    $nowIso = gmdate('Y-m-d\TH:i:s\Z');
    $result = grid402_compliance_build_sanctions_payload($clean, $sanctions, [
        'checked_at' => $nowIso,
        'data_as_of' => $nowIso,
        'source_mode' => 'live_api',
        'stale' => false,
        'cached' => false,
        'cadastros_consultados' => $cadastrosConsultados,
        'cadastros_status' => $cadastrosStatus,
    ]);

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
        'verificacao' => $cnpjData['verificacao_tributaria'] ?? ['simples' => 'nao_informado', 'mei' => 'nao_informado'],
        'data_opcao_simei' => $dataOpcaoSimei,
        'situacao_atual' => $situacaoAtual,
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'fonte_oficial' => 'Receita Federal do Brasil (Simples Nacional / SIMEI)',
        'legal_license' => 'Dados Abertos Governamentais (Lei Complementar nº 123/2006 e Lei nº 12.527/2011 - LAI)',
        'data_protection_compliance' => $cnpjData['data_protection_compliance'] ?? 'LGPD Art. 1º e GDPR Recital 14 (Dados Corporativos — Sem QSA ou CPF)',
        'cached' => false,
    ];

    // Uma resposta de contingência não deve impedir nova tentativa após a recuperação da fonte.
    if (in_array('indisponivel', $result['verificacao'], true)) {
        return $result;
    }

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

    // 3b. Consultas complementares regulatórias (apenas índice local; nunca gera falso negativo se indisponível)
    $tcuData = grid402_service_tcu_inidoneos($clean, false);
    $cvmData = grid402_service_cvm_participants($clean, false, null, false);
    $bcbData = grid402_service_bcb_proibidos($clean, false, null, false);

    $tcuStatus = ($tcuData['cadastros_status']['tcu_inidoneos'] ?? 'UNAVAILABLE');
    $cvmStatus = ($cvmData['cadastros_status']['cvm_participants'] ?? 'UNAVAILABLE');
    $bcbStatus = ($bcbData['cadastros_status']['bcb_proibidos'] ?? 'UNAVAILABLE');

    $cadastrosStatus = [
        'CEIS' => isset($sanctionsData['cadastros_status']['CEIS']) ? strtoupper((string) ($sanctionsData['cadastros_status']['CEIS']['status'] ?? 'OK')) : 'OK',
        'CNEP' => isset($sanctionsData['cadastros_status']['CNEP']) ? strtoupper((string) ($sanctionsData['cadastros_status']['CNEP']['status'] ?? 'OK')) : 'OK',
        'LISTA_SUJA_MTE' => isset($sanctionsData['cadastros_status']['LISTA_SUJA_MTE']) ? strtoupper((string) ($sanctionsData['cadastros_status']['LISTA_SUJA_MTE']['status'] ?? 'UNAVAILABLE')) : 'UNAVAILABLE',
        'tcu_inidoneos' => $tcuStatus,
        'cvm_participants' => $cvmStatus,
        'bcb_proibidos' => $bcbStatus,
    ];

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

    // Não penaliza duplamente se o apontamento TCU já veio consolidado dentro de has_sanctions (CGU CEIS)
    if ($tcuStatus === 'HIT' && empty($sanctionsData['has_sanctions'])) {
        $score -= 70;
        $flags[] = [
            'tipo' => 'CRITICO',
            'codigo' => 'TCU_INIDONEO_ATIVO',
            'descricao' => 'Empresa consta como licitante inidôneo declarado pelo TCU (art. 46 da Lei 8.443/1992).',
        ];
    }

    if ($bcbStatus === 'HIT') {
        $score -= 50;
        $flags[] = [
            'tipo' => 'CRITICO',
            'codigo' => 'BCB_PROIBIDO_OU_INABILITADO',
            'descricao' => 'Empresa possui registro ativo nos quadros oficiais QGP/QGI do Banco Central (Entity-Only).',
        ];
    }

    if ($cvmStatus === 'REGISTERED') {
        $flags[] = [
            'tipo' => 'INFO',
            'codigo' => 'CVM_COMPANHIA_ABERTA',
            'descricao' => 'Empresa possui registro como companhia aberta/regulada na CVM.',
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
        'cadastros_status' => $cadastrosStatus,
        'regulatory_checks' => [
            'tcu_inidoneos' => [
                'status' => $tcuStatus,
                'found' => ($tcuStatus === 'HIT'),
                'total_records' => (int) ($tcuData['total_records'] ?? 0),
                'data_as_of' => $tcuData['data_as_of'] ?? null,
            ],
            'cvm_participants' => [
                'status' => $cvmStatus,
                'found' => ($cvmStatus === 'REGISTERED'),
                'cvm_code' => $cvmData['cvm_code'] ?? null,
                'situation' => $cvmData['situation'] ?? null,
                'dataset_as_of' => $cvmData['dataset_as_of'] ?? null,
            ],
            'bcb_proibidos' => [
                'status' => $bcbStatus,
                'found' => ($bcbStatus === 'HIT'),
                'total_records' => (int) ($bcbData['total_records'] ?? 0),
                'individuals_excluded' => true,
                'data_as_of' => $bcbData['data_as_of'] ?? null,
            ],
        ],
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
