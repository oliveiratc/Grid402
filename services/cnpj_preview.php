<?php

declare(strict_types=1);

/**
 * Reserva uma tentativa antes de consultar fornecedores. O armazenamento recebe
 * somente HMACs e contadores, com limite por IP e um teto global diário.
 */
function grid402_cnpj_preview_reserve(string $cnpj, string $clientIp): int {
    $file = GRID402_PRIVATE_DIR . '/cnpj_preview_rates.json';
    $lock = @fopen($file . '.lock', 'c+');
    if (!$lock) {
        return 503;
    }

    try {
        if (!flock($lock, LOCK_EX)) {
            return 503;
        }
        $today = gmdate('Y-m-d');
        $store = ['day' => $today, 'total' => 0, 'ips' => []];
        if (is_file($file)) {
            $raw = @file_get_contents($file);
            $saved = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($saved) || !isset($saved['day'], $saved['total']) || !is_array($saved['ips'] ?? null)) {
                return 503;
            }
            if ($saved['day'] === $today) {
                $store = $saved;
            }
        }

        $secret = grid402_pass_secret();
        $ipKey = hash_hmac('sha256', 'cnpj-preview-ip:' . $clientIp, $secret);
        $cnpjKey = hash_hmac('sha256', 'cnpj-preview-item:' . $ipKey . ':' . $cnpj, $secret);
        $items = $store['ips'][$ipKey] ?? [];
        if ($store['total'] >= 3000 || (!isset($items[$cnpjKey]) && count($items) >= 3)
            || ($items[$cnpjKey] ?? 0) >= 3) {
            return 429;
        }

        $items[$cnpjKey] = ($items[$cnpjKey] ?? 0) + 1;
        $store['ips'][$ipKey] = $items;
        $store['total']++;
        return grid402_atomic_write($file, $store) ? 200 : 503;
    } finally {
        fclose($lock);
    }
}

/** Consulta cadastral regular com projeção pública explícita e sem passar pelo faturamento. */
function grid402_cnpj_lote_preview(string $cnpj, string $clientIp): array {
    if (!preg_match('/^\d{14}$/D', $cnpj) || !grid402_validate_cnpj_digits($cnpj)) {
        return ['status' => 400, 'payload' => ['error' => 'invalid_cnpj']];
    }
    $quota = grid402_cnpj_preview_reserve($cnpj, $clientIp);
    if ($quota === 429) {
        return [
            'status' => 429,
            'retry_after' => max(1, strtotime('tomorrow 00:00:00 UTC') - time()),
            'payload' => ['error' => 'daily_limit'],
        ];
    }
    if ($quota !== 200) {
        return ['status' => 503, 'payload' => ['error' => 'unavailable']];
    }

    $data = grid402_service_cnpj($cnpj);
    if (empty($data['success'])) {
        return ($data['code'] ?? null) === 404
            ? ['status' => 404, 'payload' => ['error' => 'not_found']]
            : ['status' => 503, 'payload' => ['error' => 'unavailable']];
    }

    $situacao = $data['situacao_cadastral'] ?? null;
    $razaoSocial = $data['razao_social'] ?? null;
    if (empty($razaoSocial) && ($situacao === null || $situacao === '' || $situacao === 'DESCONHECIDA')) {
        return ['status' => 503, 'payload' => ['error' => 'unavailable']];
    }
    return ['status' => 200, 'payload' => [
        'cnpj' => grid402_format_cnpj($cnpj),
        'razao_social' => $razaoSocial,
        'situacao_cadastral' => $situacao === 'DESCONHECIDA' ? null : $situacao,
    ]];
}
