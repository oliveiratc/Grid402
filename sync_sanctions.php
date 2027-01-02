<?php
/**
 * Grid402 - Sincronizador CLI/Cron/HTTP Autenticado dos 4 Blocos Oficiais de Sancoes
 *
 * Fontes publicas oficiais (Zero risco de copyright / dominio publico / dados abertos):
 * 1. US Treasury OFAC SDN (sdn_advanced.xml - 17 U.S.C. 105)
 * 2. UN Security Council Consolidated Sanctions List (consolidated.xml)
 * 3. EU Financial Sanctions (FSFi XML)
 * 4. UK Sanctions List FCDO/OFSI (UK-Sanctions-List.xml - Open Government Licence v3.0)
 *
 * Uso CLI:
 *   /usr/bin/php /home/.../public_html/sync_sanctions.php
 *   php public_html/sync_sanctions.php --json
 *
 * Uso HTTP autenticado:
 *   HTTP: POST /sync_sanctions.php com header Authorization: Bearer CRON_SECRET
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/services/sanctions_index.php';
require_once __DIR__ . '/services/cgu_index.php';
require_once __DIR__ . '/services/tcu_inidoneos.php';
require_once __DIR__ . '/services/cvm_participants.php';
require_once __DIR__ . '/services/bcb_proibidos.php';

if (!function_exists('grid402_sanctions_feed_definitions')) {
    function grid402_sanctions_feed_definitions(): array {
        return [
            'ofac_sdn' => [
                'url' => (string) grid402_env('GRID402_SANCTIONS_OFAC_URL', 'https://sanctionslistservice.ofac.treas.gov/api/publicationpreview/exports/sdn_advanced.xml'),
                'authority' => 'US Treasury OFAC SDN',
                'license' => 'Public Domain (17 U.S.C. 105 - US Government Works)',
                'fixture_candidates' => ['ofac_sdn.xml', 'sdn_advanced.xml'],
                'parser' => 'grid402_sanctions_parse_ofac_xml',
            ],
            'un_consolidated' => [
                'url' => (string) grid402_env('GRID402_SANCTIONS_UN_URL', 'https://scsanctions.un.org/resources/xml/en/consolidated.xml'),
                'authority' => 'UN Security Council Consolidated List',
                'license' => 'UN Open Data',
                'fixture_candidates' => ['un_consolidated.xml', 'consolidated.xml'],
                'parser' => 'grid402_sanctions_parse_un_xml',
            ],
            'eu_fsfi' => [
                'url' => (string) grid402_env('GRID402_SANCTIONS_EU_URL', 'https://webgate.ec.europa.eu/fsd/fsf/public/files/xmlFullSanctionsList_1_1/content?token=dG9rZW4tMjAxNw'),
                'fallback_urls' => array_values(array_filter([
                    (string) grid402_env(
                        'GRID402_SANCTIONS_EU_FALLBACK_URL',
                        (defined('GRID402_TESTING') && GRID402_TESTING === true) ? '' : 'https://data.opensanctions.org/datasets/latest/eu_fsf/source.xml'
                    ),
                ])),
                'authority' => 'European Union Financial Sanctions (FSFi)',
                'license' => 'EU Open Data (Commission Decision 2011/833/EU)',
                'fixture_candidates' => ['eu_fsfi.xml', 'eu_fsf.xml'],
                'parser' => 'grid402_sanctions_parse_eu_xml',
            ],
            'uk_ofsi' => [
                'url' => (string) grid402_env('GRID402_SANCTIONS_UK_URL', 'https://sanctionslist.fcdo.gov.uk/docs/UK-Sanctions-List.xml'),
                'authority' => 'UK Sanctions List (FCDO / HM Treasury OFSI)',
                'license' => 'Open Government Licence v3.0 (UK OGL)',
                'fixture_candidates' => ['uk_ofsi.xml', 'UK-Sanctions-List.xml', 'ConList.xml', 'uk_ofsi.csv', 'ConList.csv'],
                'parser' => 'grid402_sanctions_parse_uk_ofsi',
            ],
            'au_dfat' => [
                'url' => (string) grid402_env('GRID402_SANCTIONS_DFAT_URL', 'https://www.dfat.gov.au/sites/default/files/Australian_Sanctions_Consolidated_List.xlsx'),
                'authority' => 'Australia DFAT Consolidated List (Entities Only)',
                'license' => 'Creative Commons Attribution 4.0 International (CC BY 4.0 - Commonwealth of Australia)',
                'fixture_candidates' => ['au_dfat.xlsx', 'Australian_Sanctions_Consolidated_List.xlsx'],
                'parser' => 'grid402_sanctions_parse_au_dfat',
                'optional' => true,
            ],
        ];
    }
}

if (!function_exists('grid402_sanctions_download_to_file')) {
    function grid402_sanctions_download_to_file(string $url, string $destPath, int $timeoutSec = 300, string $expectedType = '', int $maxRetries = 3): void {
        $attempts = max(0, $maxRetries) + 1;
        $lastError = 'Erro desconhecido ao baixar ' . $url;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            @unlink($destPath);
            $fp = @fopen($destPath, 'wb');
            if (!$fp) {
                throw new RuntimeException("Falha ao criar arquivo temporario de download: {$destPath}");
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FILE => $fp,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 8,
                CURLOPT_COOKIEFILE => '',
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => max(5, $timeoutSec),
                CURLOPT_ENCODING => $attempt > 1 ? 'identity' : '',
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_USERAGENT => 'Grid402-Sanctions-Sync/1.0 (+https://grid402.online)',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $ok = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $effectiveUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            $err = curl_error($ch);
            curl_close($ch);
            fclose($fp);

            if ($ok === false || $httpCode < 200 || $httpCode >= 300 || !is_file($destPath) || filesize($destPath) === 0) {
                @unlink($destPath);
                $lastError = "Falha ao baixar {$url} (HTTP {$httpCode}): {$err}";
            } else {
                $validationErr = null;
                $htmlReason = grid402_sanctions_detect_html_response($destPath, $contentType, $effectiveUrl);
                if ($expectedType === 'xml') {
                    if ($htmlReason !== null) {
                        $validationErr = "Upstream indisponivel para {$url}: {$htmlReason}";
                    } else {
                        $fh = @fopen($destPath, 'rb');
                        $head = $fh ? (string) @fread($fh, 1024) : '';
                        if ($fh) {
                            fclose($fh);
                        }
                        $trimmed = ltrim($head);
                        if (str_starts_with($trimmed, "\xEF\xBB\xBF")) {
                            $trimmed = ltrim(substr($trimmed, 3));
                        }
                        if ($trimmed === '' || $trimmed[0] !== '<') {
                            $validationErr = "Resposta invalida para {$url}: esperado XML, recebido conteudo nao-XML";
                        }
                    }
                } elseif ($expectedType === 'xlsx') {
                    if ($htmlReason !== null) {
                        $validationErr = "Upstream indisponivel para {$url}: {$htmlReason}";
                    } else {
                        $magic = @file_get_contents($destPath, false, null, 0, 4);
                        if ($magic !== "PK\x03\x04") {
                            $validationErr = "Arquivo XLSX invalido recebido de {$url}";
                        }
                    }
                } elseif ($expectedType === 'csv') {
                    if ($htmlReason !== null) {
                        $validationErr = "Upstream indisponivel para {$url}: {$htmlReason}";
                    }
                }

                if ($validationErr === null) {
                    return;
                }
                @unlink($destPath);
                $lastError = $validationErr;
            }

            if ($attempt < $attempts) {
                if (!(defined('GRID402_TESTING') && GRID402_TESTING === true)) {
                    sleep(min(5, $attempt * 2));
                }
            }
        }

        throw new RuntimeException($lastError);
    }
}

if (!function_exists('grid402_sanctions_ensure_memory_limit')) {
    function grid402_sanctions_ensure_memory_limit(int $minBytes = 536870912): void {
        $raw = trim((string) @ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return;
        }
        $unit = strtolower(substr($raw, -1));
        $val = (int) $raw;
        $bytes = match ($unit) {
            'g' => $val * 1024 * 1024 * 1024,
            'm' => $val * 1024 * 1024,
            'k' => $val * 1024,
            default => $val,
        };
        if ($bytes > 0 && $bytes < $minBytes) {
            @ini_set('memory_limit', '512M');
        }
    }
}

if (!function_exists('grid402_run_sanctions_sync')) {
    function grid402_run_sanctions_sync(?string $fromDir = null, ?string $outputDir = null, ?string $syncedAt = null, bool $preferLocalDfat = false): array {
        grid402_sanctions_ensure_memory_limit(536870912);
        if (php_sapi_name() === 'cli') {
            @set_time_limit(0);
        } else {
            @set_time_limit(360);
        }

        $feeds = grid402_sanctions_feed_definitions();
        $targetDir = ($outputDir !== null && trim($outputDir) !== '')
            ? rtrim(trim($outputDir), '/\\')
            : grid402_sanctions_index_dir();

        $tmpWorkDir = sys_get_temp_dir() . '/grid402_sync_' . bin2hex(random_bytes(5));
        if (!@mkdir($tmpWorkDir, 0775, true)) {
            throw new RuntimeException("Nao foi possivel criar diretorio temporario {$tmpWorkDir}");
        }

        try {
            $isLiveMode = ($fromDir === null || trim($fromDir) === '');
            $existingManifest = $isLiveMode ? grid402_sanctions_read_manifest($targetDir) : null;
            $parsedBySource = [];
            $dfatSyncStatus = 'not_configured';
            $freshRequiredCount = 0;
            $degradedSources = [];
            $sourceStatuses = [];

            foreach ($feeds as $sourceKey => $meta) {
                $isOptional = !empty($meta['optional']);
                $localFile = null;
                $usedFallbackCopy = false;

                $lowerUrl = strtolower($meta['url']);
                $ext = str_ends_with($lowerUrl, '.xlsx') ? '.xlsx' : (str_ends_with($lowerUrl, '.csv') ? '.csv' : '.xml');
                $expectedType = ($ext === '.xlsx') ? 'xlsx' : (($ext === '.csv') ? 'csv' : 'xml');
                $lastGood = dirname($targetDir) . '/' . $sourceKey . '_last_good' . $ext;

                try {
                    if ($isOptional && $sourceKey === 'au_dfat' && $preferLocalDfat && is_file($lastGood) && is_readable($lastGood)) {
                        $localFile = $lastGood;
                        $usedFallbackCopy = true;
                        $dfatSyncStatus = 'uploaded_local';
                    } elseif (!$isLiveMode) {
                        $baseFrom = rtrim(trim((string) $fromDir), '/\\');
                        foreach ($meta['fixture_candidates'] as $cand) {
                            $p = $baseFrom . '/' . $cand;
                            if (is_file($p) && is_readable($p)) {
                                $localFile = $p;
                                break;
                            }
                        }
                        if ($localFile === null) {
                            if ($isOptional) {
                                if ($sourceKey === 'au_dfat' && is_file($lastGood) && is_readable($lastGood)) {
                                    $localFile = $lastGood;
                                    $usedFallbackCopy = true;
                                    $dfatSyncStatus = 'local_cached';
                                } else {
                                    if ($sourceKey === 'au_dfat') {
                                        $dfatSyncStatus = 'skipped_missing_fixture';
                                    }
                                    continue;
                                }
                            } else {
                                throw new RuntimeException("Fixture nao encontrada para {$sourceKey} em {$baseFrom}");
                            }
                        }
                    } else {
                        $localFile = $tmpWorkDir . '/' . $sourceKey . $ext;
                        $dlTimeout = ($sourceKey === 'au_dfat') ? 15 : 300;
                        $maxRetries = $isOptional ? 0 : 1;
                        $candidateUrls = array_values(array_unique(array_filter(array_merge(
                            [$meta['url']],
                            is_array($meta['fallback_urls'] ?? null) ? $meta['fallback_urls'] : []
                        ))));
                        $dlSuccess = false;
                        $lastDlErr = null;
                        foreach ($candidateUrls as $candidateUrl) {
                            try {
                                grid402_sanctions_download_to_file((string) $candidateUrl, $localFile, $dlTimeout, $expectedType, $maxRetries);
                                $dlSuccess = true;
                                break;
                            } catch (Throwable $candidateErr) {
                                $lastDlErr = $candidateErr;
                            }
                        }
                        if (!$dlSuccess) {
                            if ($isOptional) {
                                if (is_file($lastGood) && is_readable($lastGood)) {
                                    $localFile = $lastGood;
                                    $usedFallbackCopy = true;
                                    if ($sourceKey === 'au_dfat') {
                                        $dfatSyncStatus = 'local_cached';
                                    }
                                } else {
                                    if ($sourceKey === 'au_dfat') {
                                        $dfatSyncStatus = 'unavailable';
                                    }
                                    continue;
                                }
                            } else {
                                throw ($lastDlErr ?? new RuntimeException("Falha ao baixar {$sourceKey}"));
                            }
                        }
                    }

                    $parserFn = $meta['parser'];
                    $parsed = $parserFn($localFile);
                    if (empty($parsed['records'])) {
                        throw new RuntimeException("Nenhum registro valido extraido da fonte {$sourceKey}");
                    }
                    $sha = hash_file('sha256', $localFile) ?: '';
                    if ($isOptional && $sourceKey === 'au_dfat' && !$usedFallbackCopy && $isLiveMode) {
                        $lastGoodDir = dirname($targetDir);
                        if (!is_dir($lastGoodDir)) {
                            @mkdir($lastGoodDir, 0700, true);
                        }
                        @copy($localFile, $lastGoodDir . '/' . $sourceKey . '_last_good.xlsx');
                        $dfatSyncStatus = 'synced';
                    } elseif ($isOptional && $sourceKey === 'au_dfat' && !$usedFallbackCopy && !$isLiveMode) {
                        $dfatSyncStatus = 'synced';
                    }

                    if (!$isOptional) {
                        $freshRequiredCount++;
                    }
                    $sourceStatuses[$sourceKey] = 'synced';
                    $parsedBySource[$sourceKey] = [
                        'records' => $parsed['records'],
                        'addresses' => $parsed['addresses'],
                        'authority' => $meta['authority'],
                        'license' => $meta['license'],
                        'url' => $meta['url'],
                        'source_sha256' => $sha,
                        'fetched_at' => $syncedAt ?? gmdate('Y-m-d\TH:i:s\Z'),
                        'sync_status' => 'synced',
                    ];
                } catch (Throwable $srcErr) {
                    if ($isOptional) {
                        if ($sourceKey === 'au_dfat' && $dfatSyncStatus === 'not_configured') {
                            $dfatSyncStatus = 'parse_error';
                        }
                        continue;
                    }

                    if ($isLiveMode && $existingManifest !== null) {
                        $cachedBlock = grid402_sanctions_extract_source_from_index($targetDir, $sourceKey, $existingManifest);
                        if ($cachedBlock !== null && !empty($cachedBlock['records'])) {
                            $cachedBlock['sync_status'] = 'cached_fallback';
                            $cachedBlock['fallback_reason'] = $srcErr->getMessage();
                            $parsedBySource[$sourceKey] = $cachedBlock;
                            $degradedSources[$sourceKey] = $srcErr->getMessage();
                            $sourceStatuses[$sourceKey] = 'cached_fallback';
                            error_log('[Grid402][sync_sanctions] Usando fallback do indice anterior para ' . $sourceKey . ': ' . $srcErr->getMessage());
                            continue;
                        }
                    }

                    throw $srcErr;
                }
            }

            if ($isLiveMode && $freshRequiredCount === 0) {
                $details = !empty($degradedSources)
                    ? implode('; ', array_map(static fn(string $k, string $v): string => "{$k}: {$v}", array_keys($degradedSources), $degradedSources))
                    : 'nenhuma fonte obrigatoria respondeu';
                throw new RuntimeException("Todas as fontes obrigatorias de sancoes falharam; indice anterior preservado ({$details}).");
            }

            $manifest = grid402_sanctions_build_index($parsedBySource, $targetDir, $syncedAt);

            // Libera memoria das 5 listas globais antes do parser streaming ZIP/CSV da CGU (evita OOM em hospedagem compartilhada)
            unset($parsedBySource);
            if (function_exists('gc_collect_cycles')) {
                gc_collect_cycles();
            }

            $cguSyncResult = ['ok' => false, 'status' => 'skipped'];
            if ($fromDir !== null && trim($fromDir) !== '') {
                $baseFrom = rtrim(trim($fromDir), '/\\');
                $hasCguFixture = grid402_cgu_find_fixture($baseFrom, 'ceis') !== null
                    || grid402_cgu_find_fixture($baseFrom, 'cnep') !== null;
                if ($hasCguFixture) {
                    try {
                        $cguSyncResult = grid402_cgu_sync_index($baseFrom, $targetDir);
                    } catch (Throwable $cguErr) {
                        $cguSyncResult = ['ok' => false, 'status' => 'error', 'error' => $cguErr->getMessage()];
                    }
                } else {
                    $cguSyncResult = ['ok' => true, 'status' => 'skipped_no_fixture'];
                }
            } else {
                try {
                    $cguSyncResult = grid402_cgu_sync_index(null, $targetDir);
                } catch (Throwable $cguErr) {
                    $cguSyncResult = ['ok' => false, 'status' => 'error', 'error' => $cguErr->getMessage()];
                }
            }

            if (empty($cguSyncResult['ok'])) {
                error_log('[Grid402][sync_sanctions] CGU sync failed (previous index preserved if present): ' . json_encode([
                    'status' => $cguSyncResult['status'] ?? 'failed',
                    'error' => $cguSyncResult['error'] ?? null,
                    'errors' => $cguSyncResult['errors'] ?? null,
                    'preserved_previous' => $cguSyncResult['preserved_previous'] ?? null,
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }

            $isTestMode = defined('GRID402_TESTING') && GRID402_TESTING === true;
            $cvmSyncResult = ['ok' => false, 'status' => 'skipped_test_mode'];
            if (!$isTestMode || is_callable($GLOBALS['grid402_cvm_http_transport'] ?? null)) {
                try {
                    $cvmSyncResult = grid402_cvm_sync_index(null, $targetDir, 10);
                } catch (Throwable $cvmErr) {
                    $cvmSyncResult = ['ok' => false, 'status' => 'error', 'error' => $cvmErr->getMessage()];
                }
            }

            $bcbQgpSyncResult = ['ok' => false, 'status' => 'skipped_test_mode'];
            if (!$isTestMode || is_callable($GLOBALS['grid402_bcb_proibidos_http_transport'] ?? null)) {
                try {
                    $bcbQgpSyncResult = grid402_bcb_proibidos_sync_index($targetDir, 10);
                } catch (Throwable $bcbErr) {
                    $bcbQgpSyncResult = ['ok' => false, 'status' => 'error', 'error' => $bcbErr->getMessage()];
                }
            }

            $tcuOpenSyncResult = ['ok' => false, 'status' => 'skipped_not_configured'];
            if (trim((string) grid402_env('GRID402_TCU_OPEN_DATA_URL', '')) !== '') {
                try {
                    $tcuOpenSyncResult = grid402_tcu_sync_open_feed(null, $targetDir);
                } catch (Throwable $tcuErr) {
                    $tcuOpenSyncResult = ['ok' => false, 'status' => 'error', 'error' => $tcuErr->getMessage()];
                }
            }

            return [
                'ok' => true,
                'target_dir' => $targetDir,
                'dfat_sync_status' => $dfatSyncStatus,
                'degraded_sources' => $degradedSources,
                'source_statuses' => $sourceStatuses,
                'cgu_sync' => $cguSyncResult,
                'cvm_sync' => $cvmSyncResult,
                'bcb_qgp_sync' => $bcbQgpSyncResult,
                'tcu_open_sync' => $tcuOpenSyncResult,
                'manifest' => $manifest,
            ];
        } finally {
            grid402_sanctions_remove_dir_recursive($tmpWorkDir);
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $isCli = (php_sapi_name() === 'cli');

    if ($isCli) {
        $args = $_SERVER['argv'] ?? [];
        $asJson = in_array('--json', $args, true);
        $fromDir = null;
        $outputDir = null;
        $only = null;
        foreach ($args as $arg) {
            if (str_starts_with($arg, '--from-dir=')) {
                $fromDir = substr($arg, strlen('--from-dir='));
            } elseif (str_starts_with($arg, '--output-dir=')) {
                $outputDir = substr($arg, strlen('--output-dir='));
            } elseif (str_starts_with($arg, '--only=')) {
                $only = strtolower(trim(substr($arg, strlen('--only='))));
            }
        }

        try {
            if ($only === 'cgu') {
                $cguRes = grid402_cgu_sync_index($fromDir, $outputDir);
                if ($asJson) {
                    echo json_encode($cguRes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
                } elseif (!empty($cguRes['ok'])) {
                    $c = $cguRes['counts'] ?? [];
                    echo "[OK] Indice CGU (CEIS/CNEP) sincronizado em {$cguRes['index_file']}\n";
                    echo "     snapshot={$cguRes['snapshot_date']} | total_cnpjs=" . ($c['total_cnpjs'] ?? 0) . " | skipped_cpf=" . ($c['skipped_cpf'] ?? 0) . "\n";
                } else {
                    fwrite(STDERR, "[FAIL] Sync CGU falhou (indice anterior preservado): " . json_encode($cguRes['errors'] ?? []) . "\n");
                    exit(1);
                }
                exit(!empty($cguRes['ok']) ? 0 : 1);
            }

            $res = grid402_run_sanctions_sync($fromDir, $outputDir);
            if ($asJson) {
                echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
            } else {
                $m = $res['manifest'];
                echo "[OK] Indice de sancoes sincronizado em {$res['target_dir']}\n";
                echo "     synced_at={$m['synced_at']} | sha256={$m['dataset_sha256']}\n";
                echo "     total_entities={$m['total_entities']} | total_addresses={$m['total_addresses']}\n";
                if (!empty($res['degraded_sources']) && is_array($res['degraded_sources'])) {
                    fwrite(STDERR, "[WARN] Fontes em fallback (cache anterior preservado): " . json_encode($res['degraded_sources'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
                }
                $cguResCli = is_array($res['cgu_sync'] ?? null) ? $res['cgu_sync'] : [];
                if (empty($cguResCli['ok'])) {
                    fwrite(STDERR, "[WARN] cgu_sync falhou (indice anterior preservado se existente): " . json_encode($cguResCli['errors'] ?? ($cguResCli['error'] ?? 'unknown')) . "\n");
                } elseif (($cguResCli['status'] ?? '') !== 'skipped_no_fixture') {
                    $cguCounts = is_array($cguResCli['counts'] ?? null) ? $cguResCli['counts'] : [];
                    echo "     cgu_index=OK | snapshot=" . ($cguResCli['snapshot_date'] ?? '') . " | total_cnpjs=" . ($cguCounts['total_cnpjs'] ?? 0) . "\n";
                }
            }
            exit(0);
        } catch (Throwable $e) {
            $errOut = ['ok' => false, 'error' => $e->getMessage()];
            if ($asJson) {
                echo json_encode($errOut, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
            } else {
                fwrite(STDERR, "[FAIL] Sync abortado (indice anterior preservado): {$e->getMessage()}\n");
            }
            exit(1);
        }
    }

    // Execucao HTTP autenticada exclusivamente via header Authorization: Bearer CRON_SECRET
    header('Content-Type: application/json; charset=utf-8');
    $headerAuth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($headerAuth === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $headerAuth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    $providedToken = str_starts_with($headerAuth, 'Bearer ') ? trim(substr($headerAuth, 7)) : '';

    $isAuthorized = !grid402_is_default_secret()
        && $providedToken !== ''
        && hash_equals(GRID402_CRON_SECRET, $providedToken);

    if (!$isAuthorized) {
        http_response_code(403);
        echo json_encode([
            'error' => 'Forbidden',
            'message' => 'Acesso nao autorizado ao sincronizador de sancoes.',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    ignore_user_abort(true);
    @set_time_limit(360);

    try {
        $actionHttp = strtolower(trim((string) ($_GET['action'] ?? '')));
        if ($actionHttp === 'upload_bcb_qgp') {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                http_response_code(405);
                header('Allow: POST');
                echo json_encode(['ok' => false, 'error' => 'MethodNotAllowed', 'message' => 'Use POST com corpo JSON.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $maxBytes = 2 * 1024 * 1024;
            $rawBody = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
            if (!is_string($rawBody) || $rawBody === '') {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'EmptyBody', 'message' => 'Corpo JSON vazio.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (strlen($rawBody) > $maxBytes) {
                http_response_code(413);
                echo json_encode(['ok' => false, 'error' => 'PayloadTooLarge', 'message' => 'Limite máximo de 2 MB excedido.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $decoded = @json_decode($rawBody, true);
            if (!is_array($decoded)) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'InvalidJSON', 'message' => 'JSON inválido.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ingestRes = grid402_bcb_proibidos_ingest_snapshot($decoded);
            if (empty($ingestRes['ok'])) {
                http_response_code(($ingestRes['status'] ?? '') === 'write_failed' ? 500 : 400);
                echo json_encode($ingestRes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }
            // Resposta sem expor caminho absoluto em disco
            unset($ingestRes['index_file']);
            echo json_encode($ingestRes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $onlyHttp = strtolower(trim((string) ($_GET['only'] ?? '')));
        if ($onlyHttp === 'cgu') {
            $cguRes = grid402_cgu_sync_index();
            if (empty($cguRes['ok'])) {
                http_response_code(502);
            }
            echo json_encode($cguRes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $res = grid402_run_sanctions_sync();
        $m = $res['manifest'];
        $publicSources = [];
        foreach (($m['sources'] ?? []) as $k => $src) {
            $publicSources[$k] = [
                'authority' => $src['authority'] ?? $k,
                'records_count' => (int) ($src['records_count'] ?? 0),
                'addresses_count' => (int) ($src['addresses_count'] ?? 0),
                'source_sha256' => (string) ($src['source_sha256'] ?? ''),
                'sync_status' => (string) ($src['sync_status'] ?? 'synced'),
            ];
        }
        echo json_encode([
            'ok' => true,
            'synced_at' => $m['synced_at'],
            'dataset_sha256' => $m['dataset_sha256'],
            'total_entities' => (int) $m['total_entities'],
            'total_addresses' => (int) $m['total_addresses'],
            'degraded_sources' => $res['degraded_sources'] ?? [],
            'sources' => $publicSources,
            'cgu_sync' => $res['cgu_sync'] ?? null,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => $e->getMessage(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    exit;
}
