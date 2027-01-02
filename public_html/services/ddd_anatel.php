<?php
/**
 * Grid402 - Micro-serviço DDD Anatel (Plano Geral de Códigos Nacionais + Códigos IBGE)
 * Endpoint: GET /api/v1/ddd-anatel?ddd=11 | ?uf=SP | ?municipio=Campinas
 *
 * Lê base local versionada public_html/data/ddd_anatel.json (67 DDDs oficiais).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';

function grid402_ddd_normalize_search(string $text): string {
    $map = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c',
        'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a',
        'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
        'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
        'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o',
        'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
        'Ç' => 'c',
    ];
    return strtolower(trim(strtr($text, $map)));
}

/**
 * Carrega base local de DDDs (cache estático em memória).
 *
 * @return array<string,mixed>|null
 */
function grid402_ddd_load_dataset(): ?array {
    static $dataset = null;
    if (is_array($dataset)) {
        return $dataset;
    }
    $path = dirname(__DIR__) . '/data/ddd_anatel.json';
    if (!is_file($path) || !is_readable($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    $decoded = is_string($raw) ? @json_decode($raw, true) : null;
    if (!is_array($decoded) || !isset($decoded['ddds']) || !is_array($decoded['ddds'])) {
        return null;
    }
    $dataset = $decoded;
    return $dataset;
}

/**
 * Consulta DDDs por ?ddd=, ?uf= ou ?municipio=.
 */
function grid402_service_ddd_anatel(?string $ddd = null, ?string $uf = null, ?string $municipio = null): array {
    $cleanDdd = preg_replace('/\D/', '', trim((string) $ddd)) ?? '';
    $cleanUf = strtoupper(trim((string) $uf));
    $cleanMun = trim((string) $municipio);

    $hasDdd = ($ddd !== null && trim($ddd) !== '');
    $hasUf = ($cleanUf !== '');
    $hasMun = ($cleanMun !== '');

    if (!$hasDdd && !$hasUf && !$hasMun) {
        return [
            'success' => false,
            'error' => 'MissingParameter',
            'message' => 'Informe um dos parâmetros: ddd (2 dígitos), uf (sigla de 2 letras) ou municipio.',
            'code' => 400,
        ];
    }

    if ($hasDdd && preg_match('/^\d{2}$/', $cleanDdd) !== 1) {
        return [
            'success' => false,
            'error' => 'InvalidDDD',
            'message' => 'DDD inválido. Informe exatamente 2 dígitos numéricos (ex.: 11, 21, 31).',
            'code' => 400,
        ];
    }

    $validUfs = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
    if ($hasUf && !in_array($cleanUf, $validUfs, true)) {
        return [
            'success' => false,
            'error' => 'InvalidUF',
            'message' => 'UF inválida. Informe uma sigla estadual brasileira válida (ex.: SP, MG, RJ).',
            'code' => 400,
        ];
    }

    if ($hasMun && strlen($cleanMun) < 2) {
        return [
            'success' => false,
            'error' => 'InvalidMunicipio',
            'message' => 'Nome de município muito curto (mínimo 2 caracteres).',
            'code' => 400,
        ];
    }

    $dataset = grid402_ddd_load_dataset();
    if ($dataset === null) {
        return [
            'success' => false,
            'error' => 'UpstreamUnavailable',
            'message' => 'Base local PGCN/Anatel indisponível. Nenhum crédito foi cobrado.',
            'code' => 503,
        ];
    }

    $results = [];
    $normMun = grid402_ddd_normalize_search($cleanMun);

    foreach ($dataset['ddds'] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $rowDdd = (string) ($row['ddd'] ?? '');
        $rowUf = strtoupper((string) ($row['uf'] ?? ''));
        $cities = is_array($row['cities'] ?? null) ? $row['cities'] : [];

        if ($hasDdd && $rowDdd !== $cleanDdd) {
            continue;
        }
        if ($hasUf && $rowUf !== $cleanUf) {
            continue;
        }
        if ($hasMun) {
            $matchedCity = false;
            foreach ($cities as $city) {
                $cityName = grid402_ddd_normalize_search((string) ($city['name'] ?? ''));
                if ($cityName !== '' && str_contains($cityName, $normMun)) {
                    $matchedCity = true;
                    break;
                }
            }
            if (!$matchedCity) {
                continue;
            }
        }
        $results[] = $row;
    }

    $found = count($results) > 0;
    $primary = $found && $hasDdd ? $results[0] : null;

    return [
        'success' => true,
        'schema_version' => 1,
        'service' => 'ddd-anatel',
        'found' => $found,
        'query' => [
            'ddd' => $hasDdd ? $cleanDdd : null,
            'uf' => $hasUf ? $cleanUf : null,
            'municipio' => $hasMun ? $cleanMun : null,
        ],
        'ddd' => $primary['ddd'] ?? ($found && count($results) === 1 ? $results[0]['ddd'] : null),
        'uf' => $primary['uf'] ?? ($hasUf ? $cleanUf : ($found && count($results) === 1 ? $results[0]['uf'] : null)),
        'region' => $primary['region'] ?? ($found && count($results) === 1 ? $results[0]['region'] : null),
        'cities' => $primary['cities'] ?? ($found && count($results) === 1 ? $results[0]['cities'] : null),
        'total_matches' => count($results),
        'matches' => $results,
        'dataset_as_of' => (string) ($dataset['dataset_as_of'] ?? '2027-01-01'),
        'source_category' => 'official_open_data',
        'fonte_oficial' => (string) ($dataset['source_authority'] ?? 'Anatel PGCN + IBGE'),
        'legal_license' => 'Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI)',
        'cached' => true,
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ];
}

/**
 * Teaser HTTP 402 estático para /api/v1/ddd-anatel.
 */
function grid402_teaser_ddd_anatel(?string $ddd = null, ?string $uf = null): array {
    return [
        'preview' => [
            'consulta' => $ddd ? "DDD {$ddd}" : ($uf ? "UF {$uf}" : 'Plano Geral de Códigos Nacionais'),
            'cobertura' => '67 códigos nacionais (11 a 99) com códigos IBGE',
            'base_oficial' => 'Anatel PGCN + IBGE',
        ],
        'locked_fields' => ['found', 'uf', 'region', 'cities', 'matches', '_oracle_proof'],
    ];
}
