<?php
/**
 * Grid402 - Micro-serviço Extrator e Validador de Número Único CNJ (Resolução CNJ 65/2008)
 * Endpoint: GET ou POST /api/v1/cnj-extract
 *
 * 100% local em RAM volátil (zero_retention: true, sem persistência de texto, sem PII de partes).
 * Algoritmo oficial Módulo 97-10 executado em string pura (sem depender de bcmath/gmp).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';

if (!defined('GRID402_CNJ_MAX_TEXT_BYTES')) {
    define('GRID402_CNJ_MAX_TEXT_BYTES', 51200); // 50 KB
}

/**
 * Calcula (número decimal arbitrário) mod 97 sem overflow de inteiro ou extensão bcmath/gmp.
 */
function grid402_cnj_mod97(string $digits): int {
    $remainder = 0;
    $len = strlen($digits);
    for ($i = 0; $i < $len; $i++) {
        $remainder = ($remainder * 10 + (ord($digits[$i]) - 48)) % 97;
    }
    return $remainder;
}

/**
 * Valida o dígito verificador CNJ segundo a Resolução CNJ nº 65/2008:
 * NNNNNNN + AAAA + J + TR + OOOO + DD ≡ 1 (mod 97).
 */
function grid402_cnj_is_valid_number(string $n, string $dd, string $aaaa, string $j, string $tr, string $oooo): bool {
    if (strlen($n) !== 7 || strlen($dd) !== 2 || strlen($aaaa) !== 4 || strlen($j) !== 1 || strlen($tr) !== 2 || strlen($oooo) !== 4) {
        return false;
    }
    $reordered = $n . $aaaa . $j . $tr . $oooo . $dd;
    return grid402_cnj_mod97($reordered) === 1;
}

/**
 * Decodifica segmento de justiça (J) e tribunal (TR) conforme Resolução CNJ 65/2008.
 *
 * @return array{segmento_justica:string,tribunal:string}
 */
function grid402_cnj_decode_court(string $j, string $tr): array {
    $segments = [
        '1' => 'Supremo Tribunal Federal (STF)',
        '2' => 'Conselho Nacional de Justiça (CNJ)',
        '3' => 'Superior Tribunal de Justiça (STJ)',
        '4' => 'Justiça Federal',
        '5' => 'Justiça do Trabalho',
        '6' => 'Justiça Eleitoral',
        '7' => 'Justiça Militar da União',
        '8' => 'Justiça dos Estados e do Distrito Federal',
        '9' => 'Justiça Militar Estadual',
    ];

    $tjs = [
        '01' => 'TJAC', '02' => 'TJAL', '03' => 'TJAP', '04' => 'TJAM', '05' => 'TJBA',
        '06' => 'TJCE', '07' => 'TJDFT', '08' => 'TJES', '09' => 'TJGO', '10' => 'TJMA',
        '11' => 'TJMT', '12' => 'TJMS', '13' => 'TJMG', '14' => 'TJPA', '15' => 'TJPB',
        '16' => 'TJPR', '17' => 'TJPE', '18' => 'TJPI', '19' => 'TJRJ', '20' => 'TJRN',
        '21' => 'TJRS', '22' => 'TJRO', '23' => 'TJRR', '24' => 'TJSC', '25' => 'TJSE',
        '26' => 'TJSP', '27' => 'TJTO',
    ];

    $tres = [
        '00' => 'TSE', '01' => 'TRE-AC', '02' => 'TRE-AL', '03' => 'TRE-AP', '04' => 'TRE-AM',
        '05' => 'TRE-BA', '06' => 'TRE-CE', '07' => 'TRE-DF', '08' => 'TRE-ES', '09' => 'TRE-GO',
        '10' => 'TRE-MA', '11' => 'TRE-MT', '12' => 'TRE-MS', '13' => 'TRE-MG', '14' => 'TRE-PA',
        '15' => 'TRE-PB', '16' => 'TRE-PR', '17' => 'TRE-PE', '18' => 'TRE-PI', '19' => 'TRE-RJ',
        '20' => 'TRE-RN', '21' => 'TRE-RS', '22' => 'TRE-RO', '23' => 'TRE-RR', '24' => 'TRE-SC',
        '25' => 'TRE-SE', '26' => 'TRE-SP', '27' => 'TRE-TO',
    ];

    $tjms = [
        '13' => 'TJMMG', '21' => 'TJMRS', '26' => 'TJMSP',
    ];

    $tribunal = match ($j) {
        '1' => 'STF',
        '2' => 'CNJ',
        '3' => 'STJ',
        '4' => $tr === '90' ? 'CJF' : ($tr === '00' ? 'CJF' : 'TRF' . ltrim($tr, '0')),
        '5' => $tr === '00' ? 'TST' : ($tr === '90' ? 'CSJT' : 'TRT' . ltrim($tr, '0')),
        '6' => $tres[$tr] ?? ('TRE-' . $tr),
        '7' => $tr === '00' ? 'STM' : ('CJM-' . $tr),
        '8' => $tjs[$tr] ?? ('TJ-' . $tr),
        '9' => $tjms[$tr] ?? ('TJM-' . $tr),
        default => 'Desconhecido',
    };

    return [
        'segmento_justica' => $segments[$j] ?? 'Desconhecido',
        'tribunal' => $tribunal,
    ];
}

/**
 * Extrai e valida números CNJ de um texto livre exclusivamente em RAM volátil.
 */
function grid402_service_cnj_extract(string $text): array {
    $maxBytes = defined('GRID402_CNJ_MAX_TEXT_BYTES') ? (int) GRID402_CNJ_MAX_TEXT_BYTES : 51200;
    if (strlen($text) > $maxBytes) {
        return [
            'success' => false,
            'error' => 'PayloadTooLarge',
            'message' => 'O texto enviado excede o limite máximo de 50 KB (51.200 bytes). Nenhum crédito foi cobrado.',
            'max_bytes' => $maxBytes,
            'code' => 413,
        ];
    }

    $trimmed = trim($text);
    if ($trimmed === '') {
        return [
            'success' => false,
            'error' => 'MissingText',
            'message' => 'Informe um texto contendo ao menos um possível número CNJ via POST JSON {"text":"..."} ou GET ?text=....',
            'code' => 400,
        ];
    }

    $pattern = '/\b(\d{7})-(\d{2})\.(\d{4})\.(\d)\.(\d{2})\.(\d{4})\b/';
    $matches = [];
    preg_match_all($pattern, $trimmed, $matches, PREG_SET_ORDER);

    $seen = [];
    $items = [];
    $validCount = 0;
    $invalidCount = 0;

    foreach ($matches as $m) {
        $formatted = $m[0];
        if (isset($seen[$formatted])) {
            continue;
        }
        $seen[$formatted] = true;

        $n = $m[1];
        $dd = $m[2];
        $aaaa = $m[3];
        $j = $m[4];
        $tr = $m[5];
        $oooo = $m[6];

        $isValid = grid402_cnj_is_valid_number($n, $dd, $aaaa, $j, $tr, $oooo);
        $decoded = grid402_cnj_decode_court($j, $tr);

        if ($isValid) {
            $validCount++;
        } else {
            $invalidCount++;
        }

        $items[] = [
            'number' => $formatted,
            'digits_only' => $n . $dd . $aaaa . $j . $tr . $oooo,
            'valid' => $isValid,
            'sequencial' => $n,
            'digito_verificador' => $dd,
            'ano' => (int) $aaaa,
            'segmento_codigo' => $j,
            'segmento_justica' => $decoded['segmento_justica'],
            'tribunal_codigo' => $tr,
            'tribunal' => $decoded['tribunal'],
            'unidade_origem' => $oooo,
        ];
    }

    return [
        'success' => true,
        'schema_version' => 1,
        'service' => 'cnj-extract',
        'total_found' => count($items),
        'valid_count' => $validCount,
        'invalid_count' => $invalidCount,
        'input_bytes' => strlen($trimmed),
        'numbers' => $items,
        'zero_retention' => true,
        'source_category' => 'official_open_data',
        'fonte_oficial' => 'Resolução CNJ nº 65/2008 (Numeração Única + Algoritmo Módulo 97-10)',
        'data_protection_compliance' => 'LGPD Art. 1º (Processamento 100% em RAM — texto descartado após extração, zero nomes de partes)',
        'cached' => false,
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ];
}

/**
 * Teaser HTTP 402 estático para /api/v1/cnj-extract.
 */
function grid402_teaser_cnj_extract(): array {
    return [
        'preview' => [
            'padrao' => 'NNNNNNN-DD.AAAA.J.TR.OOOO (Resolução CNJ 65/2008)',
            'validacao' => 'Algoritmo oficial Módulo 97-10 + decodificação de tribunal',
            'privacidade' => 'Processamento 100% em RAM (zero_retention: true)',
        ],
        'locked_fields' => ['total_found', 'valid_count', 'invalid_count', 'numbers', '_oracle_proof'],
    ];
}
