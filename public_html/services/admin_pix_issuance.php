<?php
declare(strict_types=1);

/** Read a complete JSON snapshot without creating or modifying its source. */
function grid402_admin_pix_read_store(string $file): ?array {
    $fp = @fopen($file, 'rb');
    if ($fp === false) return null;
    if (!flock($fp, LOCK_SH)) { fclose($fp); return null; }
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($data) ? $data : null;
}

/** @return array<int, array<string, mixed>> Safe, aggregate rows for the authenticated admin. */
function grid402_admin_pix_issuance_rows(string $ordersFile, string $passesFile): array {
    $orders = grid402_admin_pix_read_store($ordersFile);
    if (!is_array($orders['orders'] ?? null)) return [];
    $passes = grid402_admin_pix_read_store($passesFile);
    $rows = [];
    foreach ($orders['orders'] as $id => $order) {
        if (!is_array($order) || ($order['method'] ?? '') !== 'pix' || ($order['status'] ?? '') !== 'approved' || !empty($order['sandbox'])
            || !empty($order['topup_token']) || !empty($order['topup_applied'])) continue;
        $paymentId = trim((string) ($order['mp_payment_id'] ?? ''));
        $expected = filter_var($order['credits'] ?? null, FILTER_VALIDATE_INT);
        $state = 'N/D';
        $found = null;
        $original = null;
        if ($paymentId !== '' && $passes !== null) {
            $matches = [];
            foreach ($passes as $pass) {
                if (is_array($pass) && ($pass['tx_hash'] ?? null) === 'mp_pay_' . $paymentId) $matches[] = $pass;
            }
            $found = count($matches);
            if ($found === 0) $state = 'Nenhum passe localizado';
            elseif ($found > 1) $state = 'Divergência';
            else {
                $state = 'Vínculo localizado';
                $opening = $matches[0]['opening_statement'] ?? null;
                if (is_array($opening) && ($opening['endpoint'] ?? null) === 'mercadopago_pix'
                    && ($opening['outcome'] ?? null) === 'topup'
                    && filter_var($opening['credits_debited'] ?? null, FILTER_VALIDATE_INT) === 0) {
                    $credited = filter_var($opening['credits_credited'] ?? null, FILTER_VALIDATE_INT);
                    $after = filter_var($opening['credits_after'] ?? null, FILTER_VALIDATE_INT);
                    if ($credited !== false && $credited > 0 && $after === $credited) {
                        $original = $credited;
                        if ($expected !== false && $expected > 0) {
                            $state = $original === $expected ? 'Emissão confirmada' : 'Divergência';
                        }
                    }
                }
            }
        }
        $ref = (string) ($order['order_id'] ?? $id);
        $rows[] = [
            'reference' => strlen($ref) > 8 ? substr($ref, 0, 6) . '…' . substr($ref, -4) : '…',
            'package' => (string) ($order['tier'] ?? ''),
            'expected' => $expected === false ? null : $expected,
            'original' => $original === false ? null : $original,
            'passes' => $found,
            'state' => $state,
        ];
    }
    return $rows;
}

function grid402_admin_render_pix_issuance(array $rows): string {
    $html = '<section class="panel" id="pix-issuance-panel"><div class="panel-title">Emissão de Session Pass · Pix aprovado</div><table><thead><tr><th>Pedido</th><th>Pacote</th><th>Créditos do pedido</th><th>Créditos originais</th><th>Passes</th><th>Vínculo</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $html .= '<tr>';
        foreach (['reference', 'package', 'expected', 'original', 'passes', 'state'] as $key) {
            $value = $row[$key] ?? null;
            $html .= '<td>' . htmlspecialchars($value === null ? 'N/D' : (string) $value, ENT_QUOTES, 'UTF-8') . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table><div class="panel-subtitle">Emissão não comprova acesso pelo comprador.</div></section>';
}
