<?php
/**
 * Grid402 - Índice Local da Lista Suja do Trabalho Escravo (MTE / SIT)
 *
 * Cadastro de Empregadores que submeteram trabalhadores a condições análogas
 * à de escravo (Portaria Interministerial MTE/MDHC/MIR nº 18/2024).
 *
 * Invariante Zero-PII / LGPD: indexa EXCLUSIVAMENTE pessoas jurídicas (CNPJ
 * de 14 dígitos), descartando CPFs e nomes de pessoas físicas.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/cnpj.php';

/**
 * Caminho do índice JSON local da Lista Suja MTE.
 */
function grid402_mte_lista_suja_index_path(): string {
    $envPath = getenv('GRID402_LISTA_SUJA_FILE');
    if (is_string($envPath) && trim($envPath) !== '') {
        return trim($envPath);
    }
    return rtrim(GRID402_PRIVATE_DIR, '/\\') . DIRECTORY_SEPARATOR . 'lista_suja_mte_index.json';
}

/**
 * Normaliza texto de cabeçalho CSV (remove acentos, pontuação e espaços extras).
 */
function grid402_mte_normalize_header(string $raw): string {
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    if (preg_match('//u', $raw) !== 1 && function_exists('utf8_encode')) {
        $raw = utf8_encode($raw);
    }
    $lower = strtolower(trim($raw));
    $map = [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
        'é' => 'e', 'ê' => 'e',
        'í' => 'i',
        'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u',
        'ç' => 'c',
    ];
    $lower = strtr($lower, $map);
    return preg_replace('/[^a-z0-9]+/', '_', trim($lower)) ?? $lower;
}

/**
 * Faz parse de um CSV oficial da Lista Suja MTE e retorna somente entradas PJ (CNPJ 14 dígitos).
 *
 * @return array{entries: array<string, array<int, array<string, mixed>>>, cnpj_count: int, total_records: int, skipped_cpf_or_invalid: int}
 */
function grid402_mte_lista_suja_parse_csv(string $csvContent): array {
    $csvContent = preg_replace('/^\xEF\xBB\xBF/', '', $csvContent) ?? $csvContent;
    if (preg_match('//u', $csvContent) !== 1 && function_exists('iconv')) {
        $converted = @iconv('ISO-8859-1', 'UTF-8//IGNORE', $csvContent);
        if (is_string($converted) && $converted !== '') {
            $csvContent = $converted;
        }
    }

    $lines = preg_split('/\r\n|\n|\r/', trim($csvContent)) ?: [];
    if (count($lines) < 2) {
        return ['entries' => [], 'cnpj_count' => 0, 'total_records' => 0, 'skipped_cpf_or_invalid' => 0];
    }

    // Detecta delimitador ';' (padrão gov.br) ou ','
    $firstLine = $lines[0];
    $delimiter = (substr_count($firstLine, ';') >= substr_count($firstLine, ',')) ? ';' : ',';

    $headersRaw = str_getcsv($firstLine, $delimiter, '"', '');
    $headers = array_map(static fn ($h): string => grid402_mte_normalize_header((string) $h), $headersRaw);

    $findCol = static function (array $candidates) use ($headers): int {
        foreach ($candidates as $cand) {
            foreach ($headers as $idx => $h) {
                if ($h !== '' && str_contains($h, $cand)) {
                    return $idx;
                }
            }
        }
        return -1;
    };

    $colDoc = $findCol(['cnpj_cpf', 'cpf_cnpj', 'cnpj', 'documento']);
    $colAno = $findCol(['ano_da_acao', 'ano_acao', 'ano']);
    $colUf = $findCol(['uf', 'estado']);
    $colTrab = $findCol(['trabalhadores', 'envolvidos']);
    $colCnae = $findCol(['cnae']);
    $colDecisao = $findCol(['decisao', 'procedencia']);
    $colInclusao = $findCol(['inclusao', 'data_inclusao']);

    if ($colDoc < 0) {
        return ['entries' => [], 'cnpj_count' => 0, 'total_records' => 0, 'skipped_cpf_or_invalid' => 0];
    }

    $entries = [];
    $totalRecords = 0;
    $skipped = 0;

    for ($i = 1, $n = count($lines); $i < $n; $i++) {
        $line = trim($lines[$i]);
        if ($line === '') {
            continue;
        }
        $cols = str_getcsv($line, $delimiter, '"', '');
        $docDigits = preg_replace('/\D/', '', (string) ($cols[$colDoc] ?? '')) ?? '';

        // Zero-PII: descarta CPF (11 dígitos) e documentos inválidos; mantém apenas CNPJ válido de 14 dígitos
        if (strlen($docDigits) !== 14 || !grid402_validate_cnpj_digits($docDigits)) {
            $skipped++;
            continue;
        }

        $record = [
            'ano_acao_fiscal' => ($colAno >= 0 && isset($cols[$colAno])) ? trim((string) $cols[$colAno]) : null,
            'uf' => ($colUf >= 0 && isset($cols[$colUf])) ? strtoupper(trim((string) $cols[$colUf])) : null,
            'trabalhadores_envolvidos' => ($colTrab >= 0 && isset($cols[$colTrab])) ? (int) preg_replace('/\D/', '', (string) $cols[$colTrab]) : null,
            'cnae' => ($colCnae >= 0 && isset($cols[$colCnae])) ? trim((string) $cols[$colCnae]) : null,
            'data_decisao_administrativa' => ($colDecisao >= 0 && isset($cols[$colDecisao])) ? trim((string) $cols[$colDecisao]) : null,
            'data_inclusao' => ($colInclusao >= 0 && isset($cols[$colInclusao])) ? trim((string) $cols[$colInclusao]) : null,
        ];

        $entries[$docDigits][] = $record;
        $totalRecords++;
    }

    return [
        'entries' => $entries,
        'cnpj_count' => count($entries),
        'total_records' => $totalRecords,
        'skipped_cpf_or_invalid' => $skipped,
    ];
}

/**
 * Consulta um CNPJ de 14 dígitos no índice local da Lista Suja MTE.
 *
 * @return array{status: string, data_as_of?: string, records?: array<int, array<string, mixed>>, reason?: string}
 */
function grid402_mte_lista_suja_lookup(string $cleanCnpj): array {
    $path = grid402_mte_lista_suja_index_path();
    if (!is_file($path)) {
        return ['status' => 'unavailable', 'reason' => 'index_missing'];
    }

    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return ['status' => 'unavailable', 'reason' => 'index_unreadable'];
    }

    $decoded = @json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['entries']) || !is_array($decoded['entries'])) {
        return ['status' => 'unavailable', 'reason' => 'index_invalid'];
    }

    $digits = preg_replace('/\D/', '', $cleanCnpj) ?? '';
    $records = $decoded['entries'][$digits] ?? [];
    if (!is_array($records)) {
        $records = [];
    }

    return [
        'status' => 'ok',
        'data_as_of' => (string) ($decoded['data_as_of'] ?? gmdate('Y-m-d\TH:i:s\Z', (int) (@filemtime($path) ?: time()))),
        'records' => array_values($records),
    ];
}

/**
 * Converte registros da Lista Suja MTE para o formato normalizado de `sanctions`.
 *
 * @param array<int, array<string, mixed>> $records
 * @return array<int, array<string, mixed>>
 */
function grid402_mte_lista_suja_to_sanctions(array $records): array {
    $out = [];
    foreach ($records as $rec) {
        if (!is_array($rec)) {
            continue;
        }
        $workers = isset($rec['trabalhadores_envolvidos']) && $rec['trabalhadores_envolvidos'] !== null
            ? (int) $rec['trabalhadores_envolvidos']
            : null;
        $detail = 'Cadastro de Empregadores — trabalho análogo à escravidão (Portaria MTE/MDHC/MIR nº 18/2024)';
        if ($workers !== null && $workers > 0) {
            $detail .= " ({$workers} trabalhador(es) envolvido(s))";
        }
        $out[] = [
            'cadastro' => 'LISTA_SUJA_MTE',
            'orgao_sancionador' => 'Ministério do Trabalho e Emprego (MTE / SIT)',
            'motivo' => $detail,
            'data_inicio' => ($rec['data_inclusao'] ?? null) ?: ($rec['data_decisao_administrativa'] ?? null),
            'data_fim' => null,
            'situacao' => 'ATIVA',
            'uf' => $rec['uf'] ?? null,
            'cnae' => $rec['cnae'] ?? null,
            'ano_acao_fiscal' => $rec['ano_acao_fiscal'] ?? null,
        ];
    }
    return $out;
}
