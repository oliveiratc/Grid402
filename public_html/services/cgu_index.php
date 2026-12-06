<?php
/**
 * Grid402 - Indexador Local Zero-PII de Sancoes CGU (CEIS e CNEP)
 *
 * Baixa diariamente os arquivos oficiais de Dados Abertos da CGU (ZIP/CSV),
 * filtra estritamente Pessoas Juridicas (CNPJs de 14 digitos validos — descartando
 * 100% dos CPFs por LGPD/Zero-PII) e grava atomicamente cgu_ceis_cnep_index.json
 * para lookup em <5ms sem consumir cota da API do Portal da Transparencia.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/cnpj.php';

/**
 * Resolve o diretorio onde fica salvo cgu_ceis_cnep_index.json.
 */
function grid402_cgu_index_dir(?string $indexDir = null): string {
    if (is_string($indexDir) && trim($indexDir) !== '') {
        return rtrim(trim($indexDir), '/\\');
    }
    $override = $GLOBALS['grid402_cgu_index_dir_override'] ?? null;
    if (is_string($override) && trim($override) !== '') {
        return rtrim(trim($override), '/\\');
    }
    if (function_exists('grid402_sanctions_index_dir')) {
        return grid402_sanctions_index_dir();
    }
    if (defined('GRID402_SANCTIONS_INDEX_DIR') && GRID402_SANCTIONS_INDEX_DIR !== '') {
        return rtrim((string) GRID402_SANCTIONS_INDEX_DIR, '/\\');
    }
    $privateDir = defined('GRID402_PRIVATE_DIR') ? (string) GRID402_PRIVATE_DIR : (dirname(__DIR__) . '/private_data');
    return rtrim($privateDir, '/\\') . '/sanctions_index';
}

function grid402_cgu_index_file(?string $indexDir = null): string {
    return grid402_cgu_index_dir($indexDir) . '/cgu_ceis_cnep_index.json';
}

/**
 * Idade maxima do indice local para consulta primaria sem bater na API online (padrao: 48h).
 */
function grid402_cgu_index_max_age_seconds(): int {
    $raw = function_exists('grid402_env')
        ? grid402_env('GRID402_CGU_INDEX_MAX_AGE_SECONDS', '172800')
        : (getenv('GRID402_CGU_INDEX_MAX_AGE_SECONDS') ?: '172800');
    $val = (int) $raw;
    return $val > 0 ? $val : 172800;
}

/**
 * Idade maxima para politica stale-if-error na CGU (padrao: 72h).
 */
function grid402_cgu_stale_max_age_seconds(): int {
    $raw = function_exists('grid402_env')
        ? grid402_env('GRID402_CGU_STALE_MAX_AGE_SECONDS', '259200')
        : (getenv('GRID402_CGU_STALE_MAX_AGE_SECONDS') ?: '259200');
    $val = (int) $raw;
    return $val > 0 ? $val : 259200;
}

function grid402_cgu_url_template(string $registry): string {
    $reg = strtolower(trim($registry));
    if ($reg === 'cnep') {
        $tpl = function_exists('grid402_env')
            ? (string) grid402_env('GRID402_CGU_CNEP_URL_TEMPLATE', '')
            : (string) (getenv('GRID402_CGU_CNEP_URL_TEMPLATE') ?: '');
        return trim($tpl) !== '' ? trim($tpl) : 'https://portaldatransparencia.gov.br/download-de-dados/cnep/{YYYYMMDD}';
    }

    $tpl = function_exists('grid402_env')
        ? (string) grid402_env('GRID402_CGU_CEIS_URL_TEMPLATE', '')
        : (string) (getenv('GRID402_CGU_CEIS_URL_TEMPLATE') ?: '');
    return trim($tpl) !== '' ? trim($tpl) : 'https://portaldatransparencia.gov.br/download-de-dados/ceis/{YYYYMMDD}';
}

function grid402_cgu_build_url(string $registry, string $ymd): string {
    $tpl = grid402_cgu_url_template($registry);
    return str_replace(['{YYYYMMDD}', '{{YYYYMMDD}}'], $ymd, $tpl);
}

/**
 * Converte texto possivelmente em ISO-8859-1 / Windows-1252 para UTF-8 limpo, sem exigir mbstring.
 */
function grid402_cgu_to_utf8(string $text): string {
    if ($text === '') {
        return '';
    }
    if (str_starts_with($text, "\xEF\xBB\xBF")) {
        $text = substr($text, 3);
    }
    $isUtf8 = function_exists('mb_check_encoding')
        ? mb_check_encoding($text, 'UTF-8')
        : (preg_match('//u', $text) === 1);
    if ($isUtf8) {
        return $text;
    }
    if (function_exists('mb_convert_encoding')) {
        return (string) mb_convert_encoding($text, 'UTF-8', 'Windows-1252, ISO-8859-1');
    }
    if (function_exists('iconv')) {
        $conv = @iconv('Windows-1252', 'UTF-8//IGNORE', $text);
        if (is_string($conv)) {
            return $conv;
        }
    }
    return $text;
}

/**
 * Normaliza nome de coluna CSV para comparacao resiliente (sem acentos, minusculo).
 */
function grid402_cgu_normalize_header(string $header): string {
    $utf8 = grid402_cgu_to_utf8($header);
    $clean = trim($utf8);
    if ($clean === '') {
        return '';
    }
    if (function_exists('iconv')) {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $clean);
        if (is_string($ascii) && $ascii !== '') {
            $clean = $ascii;
        }
    }
    $clean = strtolower($clean);
    $clean = preg_replace('/[^a-z0-9]+/', ' ', $clean) ?? $clean;
    return trim($clean);
}

/**
 * Baixa um ZIP oficial da CGU tentando a data de Brasilia atual e fazendo fallback para D-1.
 *
 * @return array{ok: bool, status: int, date_used: ?string, url: ?string, error: ?string}
 */
function grid402_cgu_download_zip(string $registry, string $destPath, ?string $dateYmd = null): array {
    $reg = strtolower(trim($registry));
    $tz = new DateTimeZone('America/Sao_Paulo');
    if (is_string($dateYmd) && preg_match('/^\d{8}$/', $dateYmd) === 1) {
        $baseDt = DateTimeImmutable::createFromFormat('Ymd', $dateYmd, $tz) ?: new DateTimeImmutable('now', $tz);
    } else {
        $baseDt = new DateTimeImmutable('now', $tz);
    }

    $candidates = [];
    for ($d = 0; $d <= 5; $d++) {
        $candidates[] = ($d === 0) ? $baseDt->format('Ymd') : $baseDt->modify("-{$d} days")->format('Ymd');
    }

    $transport = $GLOBALS['grid402_cgu_download_transport'] ?? null;
    $lastErr = 'Download failed';
    $lastStatus = 0;

    foreach ($candidates as $ymd) {
        $url = grid402_cgu_build_url($reg, $ymd);
        if (is_callable($transport)) {
            $res = $transport($reg, $url, $destPath, $ymd);
            $status = (int) ($res['status'] ?? 0);
            if (!empty($res['ok']) && is_file($destPath) && filesize($destPath) > 0) {
                return ['ok' => true, 'status' => $status > 0 ? $status : 200, 'date_used' => $ymd, 'url' => $url, 'error' => null];
            }
            $lastStatus = $status;
            $lastErr = (string) ($res['error'] ?? ('HTTP ' . $status));
            continue;
        }

        $fp = @fopen($destPath, 'wb');
        if (!$fp) {
            return ['ok' => false, 'status' => 0, 'date_used' => $ymd, 'url' => $url, 'error' => 'Cannot open destination file'];
        }

        $ch = curl_init($url);
        $opts = [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_USERAGENT => 'Grid402-CGU-Index/1.0 (+https://grid402.online)',
            CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
            CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
        ];
        if (DIRECTORY_SEPARATOR === '\\' && defined('CURLOPT_SSL_OPTIONS') && defined('CURLSSLOPT_NATIVE_CA')) {
            $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        curl_setopt_array($ch, $opts);
        $execOk = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if ($execOk && $status >= 200 && $status < 300 && is_file($destPath) && filesize($destPath) > 0) {
            return ['ok' => true, 'status' => $status, 'date_used' => $ymd, 'url' => $url, 'error' => null];
        }

        @unlink($destPath);
        $lastStatus = $status;
        $lastErr = $curlErr !== '' ? $curlErr : ('HTTP ' . $status);
    }

    return ['ok' => false, 'status' => $lastStatus, 'date_used' => null, 'url' => null, 'error' => $lastErr];
}

/**
 * Localiza indices de colunas no cabecalho normalizado do CSV CGU.
 *
 * @param array<int, string> $rawHeaders
 * @return array<string, int>
 */
function grid402_cgu_map_csv_columns(array $rawHeaders): array {
    $map = [];
    foreach ($rawHeaders as $idx => $h) {
        $norm = grid402_cgu_normalize_header((string) $h);
        if ($norm === '') {
            continue;
        }
        if (!isset($map['doc']) && (str_contains($norm, 'cpf ou cnpj') || $norm === 'cnpj' || str_contains($norm, 'codigo sancionado'))) {
            $map['doc'] = (int) $idx;
        } elseif (!isset($map['tipo_pessoa']) && str_contains($norm, 'tipo de pessoa')) {
            $map['tipo_pessoa'] = (int) $idx;
        } elseif (!isset($map['orgao']) && ($norm === 'orgao sancionador' || (!str_starts_with($norm, 'uf ') && !str_starts_with($norm, 'esfera ') && !str_contains($norm, 'nome informado') && str_contains($norm, 'orgao sancionador')))) {
            $map['orgao'] = (int) $idx;
        } elseif (!isset($map['tipo_sancao']) && (str_contains($norm, 'categoria da sancao') || str_contains($norm, 'tipo de sancao') || str_contains($norm, 'tipo sancao'))) {
            $map['tipo_sancao'] = (int) $idx;
        } elseif (!isset($map['fundamentacao']) && str_contains($norm, 'fundamentacao')) {
            $map['fundamentacao'] = (int) $idx;
        } elseif (!isset($map['data_inicio']) && str_contains($norm, 'data inicio')) {
            $map['data_inicio'] = (int) $idx;
        } elseif (!isset($map['data_fim']) && (str_contains($norm, 'data fim') || str_contains($norm, 'data final'))) {
            $map['data_fim'] = (int) $idx;
        } elseif (!isset($map['situacao']) && (str_contains($norm, 'abrangencia') || str_contains($norm, 'abragencia') || str_contains($norm, 'situacao'))) {
            $map['situacao'] = (int) $idx;
        }
    }
    return $map;
}

/**
 * Faz parsing em streaming de um CSV oficial da CGU (CEIS/CNEP), descartando 100% dos CPFs (Zero-PII).
 *
 * @return array{by_cnpj: array<string, array<int, array<string, mixed>>>, pj_rows: int, skipped_cpf: int}
 */
function grid402_cgu_parse_csv_file(string $csvPath, string $registryCode): array {
    $regUpper = strtoupper(trim($registryCode));
    $fp = @fopen($csvPath, 'rb');
    if (!$fp) {
        throw new RuntimeException("Falha ao abrir CSV CGU: {$csvPath}");
    }

    $byCnpj = [];
    $pjRows = 0;
    $skippedCpf = 0;

    try {
        $firstLine = fgets($fp);
        if ($firstLine === false) {
            return ['by_cnpj' => [], 'pj_rows' => 0, 'skipped_cpf' => 0];
        }
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
        rewind($fp);

        $headers = fgetcsv($fp, 0, $delimiter, '"', '\\');
        if (!is_array($headers)) {
            return ['by_cnpj' => [], 'pj_rows' => 0, 'skipped_cpf' => 0];
        }
        $cols = grid402_cgu_map_csv_columns($headers);

        if (!isset($cols['doc'])) {
            throw new RuntimeException("Cabecalho CSV CGU ({$regUpper}) sem coluna de CPF/CNPJ.");
        }

        while (($row = fgetcsv($fp, 0, $delimiter, '"', '\\')) !== false) {
            if (!is_array($row) || (count($row) === 1 && trim((string) ($row[0] ?? '')) === '')) {
                continue;
            }

            $rawDoc = (string) ($row[$cols['doc']] ?? '');
            $digits = preg_replace('/\D/', '', $rawDoc) ?? '';

            // Politica estrita Zero-PII: apenas PJs (14 digitos com DV valido). Qualquer CPF (11 digitos) e descartado.
            if (strlen($digits) !== 14 || !grid402_validate_cnpj_digits($digits)) {
                if ($digits !== '') {
                    $skippedCpf++;
                }
                continue;
            }

            if (isset($cols['tipo_pessoa'])) {
                $tp = strtoupper(trim(grid402_cgu_to_utf8((string) ($row[$cols['tipo_pessoa']] ?? ''))));
                if ($tp === 'F' || str_contains($tp, 'FISICA')) {
                    $skippedCpf++;
                    continue;
                }
            }

            $orgao = isset($cols['orgao']) ? trim(grid402_cgu_to_utf8((string) ($row[$cols['orgao']] ?? ''))) : '';
            $motivo = isset($cols['tipo_sancao']) ? trim(grid402_cgu_to_utf8((string) ($row[$cols['tipo_sancao']] ?? ''))) : '';
            if ($motivo === '' && isset($cols['fundamentacao'])) {
                $motivo = trim(grid402_cgu_to_utf8((string) ($row[$cols['fundamentacao']] ?? '')));
            }
            $dataInicio = isset($cols['data_inicio']) ? trim(grid402_cgu_to_utf8((string) ($row[$cols['data_inicio']] ?? ''))) : '';
            $dataFim = isset($cols['data_fim']) ? trim(grid402_cgu_to_utf8((string) ($row[$cols['data_fim']] ?? ''))) : '';
            $situacaoRaw = isset($cols['situacao']) ? trim(grid402_cgu_to_utf8((string) ($row[$cols['situacao']] ?? ''))) : '';

            $entry = [
                'cadastro' => $regUpper,
                'orgao_sancionador' => $orgao !== '' ? $orgao : 'Órgão Público',
                'motivo' => $motivo !== '' ? $motivo : 'Sanção administrativa',
                'data_inicio' => $dataInicio !== '' ? $dataInicio : null,
                'data_fim' => $dataFim !== '' ? $dataFim : null,
                'situacao' => $situacaoRaw !== '' ? $situacaoRaw : 'ATIVA',
            ];

            if (!isset($byCnpj[$digits])) {
                $byCnpj[$digits] = [];
            }
            $dedupKey = md5(json_encode($entry, JSON_UNESCAPED_UNICODE) ?: '');
            $already = false;
            foreach ($byCnpj[$digits] as $existing) {
                if (md5(json_encode($existing, JSON_UNESCAPED_UNICODE) ?: '') === $dedupKey) {
                    $already = true;
                    break;
                }
            }
            if (!$already) {
                $byCnpj[$digits][] = $entry;
                $pjRows++;
            }
        }
    } finally {
        fclose($fp);
    }

    return ['by_cnpj' => $byCnpj, 'pj_rows' => $pjRows, 'skipped_cpf' => $skippedCpf];
}

/**
 * Extrai entradas CSV de um arquivo PKZIP usando somente PHP + zlib (fallback quando ZipArchive nao esta instalado).
 *
 * @return array<int, string> Lista de caminhos temporarios de CSVs extraidos
 */
function grid402_cgu_extract_csvs_pure_php(string $zipPath): array {
    $raw = @file_get_contents($zipPath);
    if (!is_string($raw) || strlen($raw) < 22) {
        throw new RuntimeException("ZIP CGU invalido ou vazio: {$zipPath}");
    }

    // Localiza End of Central Directory (PK\x05\x06) nos ultimos 66KB
    $searchStart = max(0, strlen($raw) - 65557);
    $eocdPos = strrpos($raw, "\x50\x4b\x05\x06", $searchStart);
    if ($eocdPos === false) {
        throw new RuntimeException("Assinatura EOCD ausente no ZIP CGU: {$zipPath}");
    }
    $eocd = unpack('vdisk/vcdDisk/vdiskEntries/vtotalEntries/VcdSize/VcdOffset/vcommentLen', substr($raw, $eocdPos + 4, 18));
    if (!is_array($eocd)) {
        throw new RuntimeException("Cabecalho EOCD invalido no ZIP CGU: {$zipPath}");
    }

    $offset = (int) $eocd['cdOffset'];
    $entries = (int) $eocd['totalEntries'];
    $csvTempFiles = [];

    for ($i = 0; $i < $entries; $i++) {
        if ($offset + 46 > strlen($raw) || substr($raw, $offset, 4) !== "\x50\x4b\x01\x02") {
            break;
        }
        $cd = unpack(
            'vverMade/vverNeed/vflags/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdisk/vattrInt/VattrExt/VlocalOffset',
            substr($raw, $offset + 4, 42)
        );
        if (!is_array($cd)) {
            break;
        }
        $name = substr($raw, $offset + 46, (int) $cd['nameLen']);
        $offset += 46 + (int) $cd['nameLen'] + (int) $cd['extraLen'] + (int) $cd['commentLen'];

        if (!str_ends_with(strtolower($name), '.csv')) {
            continue;
        }

        $lhPos = (int) $cd['localOffset'];
        if ($lhPos + 30 > strlen($raw) || substr($raw, $lhPos, 4) !== "\x50\x4b\x03\x04") {
            continue;
        }
        $lh = unpack('vver/vflags/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen', substr($raw, $lhPos + 4, 26));
        if (!is_array($lh)) {
            continue;
        }
        $dataStart = $lhPos + 30 + (int) $lh['nameLen'] + (int) $lh['extraLen'];
        $compSize = (int) $cd['compSize'];
        if ($compSize === 0 && (int) $lh['compSize'] > 0) {
            $compSize = (int) $lh['compSize'];
        }
        $compData = substr($raw, $dataStart, $compSize);
        $method = (int) $cd['method'];

        if ($method === 0) {
            $uncomp = $compData;
        } elseif ($method === 8) {
            if (!function_exists('gzinflate')) {
                throw new RuntimeException('Extensao zlib necessaria para descompactar ZIP CGU.');
            }
            $uncomp = @gzinflate($compData);
            if (!is_string($uncomp)) {
                throw new RuntimeException("Falha ao descompactar {$name} no ZIP CGU.");
            }
        } else {
            throw new RuntimeException("Metodo de compressao ZIP nao suportado ({$method}) em {$name}.");
        }

        $tmpCsv = tempnam(sys_get_temp_dir(), 'g402_cgu_csv_');
        if ($tmpCsv !== false) {
            file_put_contents($tmpCsv, $uncomp);
            $csvTempFiles[] = $tmpCsv;
        }
    }

    return $csvTempFiles;
}

/**
 * Extrai e indexa o(s) CSV(s) dentro de um ZIP oficial da CGU sem deixar temporarios.
 * Usa ZipArchive quando disponivel e fallback puro em PHP + zlib caso contrario.
 *
 * @return array{by_cnpj: array<string, array<int, array<string, mixed>>>, pj_rows: int, skipped_cpf: int}
 */
function grid402_cgu_parse_zip_file(string $zipPath, string $registryCode): array {
    $merged = [];
    $pjTotal = 0;
    $cpfTotal = 0;

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        $opened = $zip->open($zipPath);
        if ($opened !== true) {
            throw new RuntimeException("Falha ao abrir ZIP CGU ({$zipPath}), codigo={$opened}");
        }
        $tmpCsv = tempnam(sys_get_temp_dir(), 'g402_cgu_csv_');
        if ($tmpCsv === false) {
            $zip->close();
            throw new RuntimeException('Falha ao criar arquivo temporario para extracao CSV CGU.');
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (!str_ends_with(strtolower($name), '.csv')) {
                    continue;
                }
                $stream = $zip->getStream($name);
                if (!$stream) {
                    continue;
                }
                $outFp = @fopen($tmpCsv, 'wb');
                if (!$outFp) {
                    fclose($stream);
                    continue;
                }
                stream_copy_to_stream($stream, $outFp);
                fclose($stream);
                fclose($outFp);

                $parsed = grid402_cgu_parse_csv_file($tmpCsv, $registryCode);
                $pjTotal += $parsed['pj_rows'];
                $cpfTotal += $parsed['skipped_cpf'];
                foreach ($parsed['by_cnpj'] as $cnpj => $rows) {
                    if (!isset($merged[$cnpj])) {
                        $merged[$cnpj] = [];
                    }
                    foreach ($rows as $r) {
                        $merged[$cnpj][] = $r;
                    }
                }
            }
        } finally {
            $zip->close();
            @unlink($tmpCsv);
        }

        return ['by_cnpj' => $merged, 'pj_rows' => $pjTotal, 'skipped_cpf' => $cpfTotal];
    }

    $csvTemps = grid402_cgu_extract_csvs_pure_php($zipPath);
    try {
        foreach ($csvTemps as $tmpCsv) {
            $parsed = grid402_cgu_parse_csv_file($tmpCsv, $registryCode);
            $pjTotal += $parsed['pj_rows'];
            $cpfTotal += $parsed['skipped_cpf'];
            foreach ($parsed['by_cnpj'] as $cnpj => $rows) {
                if (!isset($merged[$cnpj])) {
                    $merged[$cnpj] = [];
                }
                foreach ($rows as $r) {
                    $merged[$cnpj][] = $r;
                }
            }
        }
    } finally {
        foreach ($csvTemps as $tmpCsv) {
            @unlink($tmpCsv);
        }
    }

    return ['by_cnpj' => $merged, 'pj_rows' => $pjTotal, 'skipped_cpf' => $cpfTotal];
}

/**
 * Grava JSON atomicamente (temp + flock + rename) sem corromper o indice em concorrencia.
 */
function grid402_cgu_atomic_write_json(string $targetPath, array $payload): bool {
    $dir = dirname($targetPath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $tmpPath = $targetPath . '.tmp.' . bin2hex(random_bytes(4));
    $fp = @fopen($tmpPath, 'wb');
    if (!$fp) {
        return false;
    }
    $written = false;
    try {
        if (flock($fp, LOCK_EX)) {
            $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (is_string($json)) {
                fwrite($fp, $json);
                fflush($fp);
                $written = true;
            }
            flock($fp, LOCK_UN);
        }
    } finally {
        fclose($fp);
    }

    if (!$written) {
        @unlink($tmpPath);
        return false;
    }
    if (!@rename($tmpPath, $targetPath)) {
        @copy($tmpPath, $targetPath);
        @unlink($tmpPath);
    }
    return is_file($targetPath);
}

/**
 * Localiza fixture ZIP/CSV da CGU em um diretorio de forma case-insensitive e portavel (sem GLOB_BRACE).
 */
function grid402_cgu_find_fixture(string $dir, string $reg): ?string {
    $base = rtrim(trim($dir), '/\\');
    if ($base === '' || !is_dir($base)) {
        return null;
    }
    $entries = @scandir($base);
    if (!is_array($entries)) {
        return null;
    }
    sort($entries, SORT_STRING);
    $csvFallback = null;
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        if (stripos($entry, $reg) === false) {
            continue;
        }
        $lower = strtolower($entry);
        $fullPath = $base . DIRECTORY_SEPARATOR . $entry;
        if (!is_file($fullPath) || !is_readable($fullPath)) {
            continue;
        }
        if (str_ends_with($lower, '.zip')) {
            return $fullPath;
        }
        if (str_ends_with($lower, '.csv') && $csvFallback === null) {
            $csvFallback = $fullPath;
        }
    }
    return $csvFallback;
}

/**
 * Sincroniza o indice local CGU (CEIS + CNEP) a partir de $fromDir (fixtures) ou downloads oficiais.
 * Em falha total de download, preserva intacto qualquer indice valido anterior em disco.
 *
 * @return array<string, mixed>
 */
function grid402_cgu_sync_index(?string $fromDir = null, ?string $outputDir = null, ?string $snapshotDate = null): array {
    $targetFile = grid402_cgu_index_file($outputDir);
    $tmpWork = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'g402_cgu_work_' . bin2hex(random_bytes(4));
    @mkdir($tmpWork, 0775, true);

    $byCnpj = [];
    $ceisPj = 0;
    $cnepPj = 0;
    $skippedCpf = 0;
    $datesUsed = [];
    $errors = [];
    $sourcesOk = 0;

    try {
        foreach (['ceis', 'cnep'] as $reg) {
            $regUpper = strtoupper($reg);
            $localArchive = null;
            $isZip = true;

            if (is_string($fromDir) && trim($fromDir) !== '') {
                $cand = grid402_cgu_find_fixture($fromDir, $reg);
                if ($cand !== null) {
                    $localArchive = $cand;
                    $isZip = str_ends_with(strtolower($cand), '.zip');
                }
                if ($localArchive === null) {
                    $errors[$reg] = 'fixture_not_found';
                    continue;
                }
            } else {
                $dlDest = $tmpWork . DIRECTORY_SEPARATOR . $reg . '.zip';
                $dlRes = grid402_cgu_download_zip($reg, $dlDest, $snapshotDate);
                if (empty($dlRes['ok'])) {
                    $errors[$reg] = (string) ($dlRes['error'] ?? 'download_failed');
                    continue;
                }
                $localArchive = $dlDest;
                $isZip = true;
                if (!empty($dlRes['date_used'])) {
                    $datesUsed[] = (string) $dlRes['date_used'];
                }
            }

            try {
                $parsed = $isZip
                    ? grid402_cgu_parse_zip_file($localArchive, $regUpper)
                    : grid402_cgu_parse_csv_file($localArchive, $regUpper);

                $sourcesOk++;
                $skippedCpf += $parsed['skipped_cpf'];
                if ($reg === 'ceis') {
                    $ceisPj += $parsed['pj_rows'];
                } else {
                    $cnepPj += $parsed['pj_rows'];
                }

                foreach ($parsed['by_cnpj'] as $cnpj => $rows) {
                    if (!isset($byCnpj[$cnpj])) {
                        $byCnpj[$cnpj] = [];
                    }
                    foreach ($rows as $r) {
                        $byCnpj[$cnpj][] = $r;
                    }
                }
            } catch (Throwable $e) {
                $errors[$reg] = $e->getMessage();
            }
        }
    } finally {
        $leftovers = glob($tmpWork . DIRECTORY_SEPARATOR . '*') ?: [];
        foreach ($leftovers as $lf) {
            @unlink($lf);
        }
        @rmdir($tmpWork);
    }

    // Se nenhuma das fontes foi processada, ou se houve falha parcial (apenas 1 de 2 cadastros)
    // enquanto ja existe um indice anterior valido em disco, preserva o indice anterior intacto
    // para evitar sobrescrever CEIS+CNEP com apenas um dos cadastros.
    $hasPrevious = is_file($targetFile);
    if ($sourcesOk === 0 || ($sourcesOk < 2 && $hasPrevious)) {
        return [
            'ok' => false,
            'partial_failure' => ($sourcesOk > 0 && $sourcesOk < 2),
            'preserved_previous' => $hasPrevious,
            'index_file' => $targetFile,
            'errors' => $errors,
        ];
    }

    $nowTs = time();
    $tz = new DateTimeZone('America/Sao_Paulo');
    $snapDate = $datesUsed[0] ?? ($snapshotDate ?: (new DateTimeImmutable('now', $tz))->format('Ymd'));

    $indexPayload = [
        'schema_version' => 1,
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z', $nowTs),
        'updated_ts' => $nowTs,
        'snapshot_date' => $snapDate,
        'counts' => [
            'ceis_pj' => $ceisPj,
            'cnep_pj' => $cnepPj,
            'skipped_cpf' => $skippedCpf,
            'total_cnpjs' => count($byCnpj),
        ],
        'errors' => $errors,
        'by_cnpj' => $byCnpj,
    ];

    if (!grid402_cgu_atomic_write_json($targetFile, $indexPayload)) {
        return [
            'ok' => false,
            'preserved_previous' => is_file($targetFile),
            'index_file' => $targetFile,
            'errors' => array_merge($errors, ['write' => 'atomic_write_failed']),
        ];
    }

    // Limpa cache estatico em memoria se o mesmo processo acabou de atualizar o arquivo
    grid402_cgu_reset_memory_cache();

    return [
        'ok' => true,
        'index_file' => $targetFile,
        'snapshot_date' => $snapDate,
        'updated_at' => $indexPayload['updated_at'],
        'counts' => $indexPayload['counts'],
        'errors' => $errors,
    ];
}

/**
 * Cache em memoria por processo PHP (invalidado por path + mtime + size) para lookup <5ms.
 *
 * @return array<string, mixed>|null
 */
function grid402_cgu_load_index_cached(?string $indexDir = null, bool $reset = false): ?array {
    static $cache = [];
    if ($reset) {
        $cache = [];
        return null;
    }

    $file = grid402_cgu_index_file($indexDir);
    if (!is_file($file) || !is_readable($file)) {
        return null;
    }

    clearstatcache(true, $file);
    $mtime = @filemtime($file) ?: 0;
    $size = @filesize($file) ?: 0;
    $cacheKey = $file . ':' . $mtime . ':' . $size;

    if (isset($cache[$cacheKey]) && is_array($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $raw = @file_get_contents($file);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $decoded = @json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['by_cnpj']) || !is_array($decoded['by_cnpj'])) {
        return null;
    }

    $cache = [$cacheKey => $decoded];
    return $decoded;
}

function grid402_cgu_reset_memory_cache(): void {
    grid402_cgu_load_index_cached(null, true);
}

/**
 * Consulta um CNPJ (14 digitos) no indice local CGU respeitando idade maxima.
 *
 * @return array{found: bool, sanctions: array<int, array<string, mixed>>, data_as_of: string, age_seconds: int, snapshot_date: string, counts: array<string, mixed>}|null
 */
function grid402_cgu_lookup_local_index(string $cleanCnpj, ?int $maxAgeSeconds = null, ?string $indexDir = null): ?array {
    $digits = preg_replace('/\D/', '', $cleanCnpj) ?? '';
    if (strlen($digits) !== 14) {
        return null;
    }

    $data = grid402_cgu_load_index_cached($indexDir);
    if (!is_array($data)) {
        return null;
    }

    $file = grid402_cgu_index_file($indexDir);
    $updatedTs = isset($data['updated_ts']) ? (int) $data['updated_ts'] : (@filemtime($file) ?: 0);
    if ($updatedTs <= 0 && !empty($data['updated_at'])) {
        $parsedTs = strtotime((string) $data['updated_at']);
        if ($parsedTs !== false) {
            $updatedTs = $parsedTs;
        }
    }
    if ($updatedTs <= 0) {
        return null;
    }

    $age = max(0, time() - $updatedTs);
    $limit = $maxAgeSeconds ?? grid402_cgu_index_max_age_seconds();
    if ($limit > 0 && $age > $limit) {
        return null;
    }

    $rows = $data['by_cnpj'][$digits] ?? [];
    if (!is_array($rows)) {
        $rows = [];
    }

    return [
        'found' => count($rows) > 0,
        'sanctions' => array_values($rows),
        'data_as_of' => (string) ($data['updated_at'] ?? gmdate('Y-m-d\TH:i:s\Z', $updatedTs)),
        'age_seconds' => $age,
        'snapshot_date' => (string) ($data['snapshot_date'] ?? ''),
        'counts' => is_array($data['counts'] ?? null) ? $data['counts'] : [],
    ];
}

/**
 * Retorna resumo publico de frescor e saude do indice local CGU (CEIS + CNEP) para /status e monitoramento.
 *
 * @return array{available: bool, freshness_status: string, updated_at: ?string, age_hours: ?float, snapshot_date: ?string, total_cnpjs: int, counts: array<string, int>}
 */
function grid402_cgu_index_status_summary(?string $outputDir = null): array {
    $file = grid402_cgu_index_file($outputDir);
    if (!is_file($file) || !is_readable($file)) {
        return [
            'available' => false,
            'freshness_status' => 'MISSING',
            'updated_at' => null,
            'age_hours' => null,
            'snapshot_date' => null,
            'total_cnpjs' => 0,
            'counts' => ['ceis_pj' => 0, 'cnep_pj' => 0, 'skipped_cpf' => 0, 'total_cnpjs' => 0],
        ];
    }

    $data = grid402_cgu_load_index_cached($outputDir);
    if (!is_array($data)) {
        return [
            'available' => false,
            'freshness_status' => 'MISSING',
            'updated_at' => null,
            'age_hours' => null,
            'snapshot_date' => null,
            'total_cnpjs' => 0,
            'counts' => ['ceis_pj' => 0, 'cnep_pj' => 0, 'skipped_cpf' => 0, 'total_cnpjs' => 0],
        ];
    }

    $updatedTs = isset($data['updated_ts']) ? (int) $data['updated_ts'] : (@filemtime($file) ?: 0);
    if ($updatedTs <= 0 && !empty($data['updated_at'])) {
        $parsedTs = strtotime((string) $data['updated_at']);
        if ($parsedTs !== false) {
            $updatedTs = $parsedTs;
        }
    }
    $ageSeconds = $updatedTs > 0 ? max(0, time() - $updatedTs) : null;
    $ageHours = $ageSeconds !== null ? round($ageSeconds / 3600, 2) : null;

    $freshMax = grid402_cgu_index_max_age_seconds();
    $staleMax = grid402_cgu_stale_max_age_seconds();
    if ($ageSeconds === null) {
        $status = 'EXPIRED';
    } elseif ($ageSeconds <= $freshMax) {
        $status = 'FRESH';
    } elseif ($ageSeconds <= $staleMax) {
        $status = 'STALE';
    } else {
        $status = 'EXPIRED';
    }

    $counts = is_array($data['counts'] ?? null) ? $data['counts'] : [];
    $totalCnpjs = (int) ($counts['total_cnpjs'] ?? count($data['by_cnpj'] ?? []));

    return [
        'available' => true,
        'freshness_status' => $status,
        'updated_at' => (string) ($data['updated_at'] ?? ($updatedTs > 0 ? gmdate('Y-m-d\TH:i:s\Z', $updatedTs) : '')),
        'age_hours' => $ageHours,
        'snapshot_date' => (string) ($data['snapshot_date'] ?? ''),
        'total_cnpjs' => $totalCnpjs,
        'counts' => [
            'ceis_pj' => (int) ($counts['ceis_pj'] ?? 0),
            'cnep_pj' => (int) ($counts['cnep_pj'] ?? 0),
            'skipped_cpf' => (int) ($counts['skipped_cpf'] ?? 0),
            'total_cnpjs' => $totalCnpjs,
        ],
    ];
}
