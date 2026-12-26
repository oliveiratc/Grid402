<?php
declare(strict_types=1);

/**
 * Grid402 // Motor de Análise Diária de Tendências de Audiência e Faturamento
 *
 * Consolida:
 * 1. Métricas do Umami Analytics (Web Humana: visitantes, visualizações, rejeição, funil, UTMs)
 * 2. Métricas internas do Grid402 (M2M: requisições, status 200/402/429, pagas, passes)
 * 3. Índice público On-Chain x402scan (transações, volume USDC, compradores únicos)
 *
 * Persistência Zero-DB atômica em `private_data/trends_history.json`.
 */

if (!defined('GRID402_TRENDS_HISTORY_FILE')) {
    $privateDir = defined('GRID402_PRIVATE_DIR')
        ? rtrim((string) GRID402_PRIVATE_DIR, '/\\')
        : (__DIR__ . '/../private_data');
    define('GRID402_TRENDS_HISTORY_FILE', $privateDir . '/trends_history.json');
}

/**
 * Lê o histórico de tendências gravado em disco.
 *
 * @return array<string, mixed>
 */
function grid402_read_trends_history(): array {
    $filePath = (string) GRID402_TRENDS_HISTORY_FILE;
    if (!is_file($filePath)) {
        return [
            'version' => '1.0',
            'updated_at' => null,
            'days' => []
        ];
    }
    $raw = @file_get_contents($filePath);
    if (!is_string($raw) || trim($raw) === '') {
        return [
            'version' => '1.0',
            'updated_at' => null,
            'days' => []
        ];
    }
    $decoded = @json_decode($raw, true);
    if (!is_array($decoded)) {
        return [
            'version' => '1.0',
            'updated_at' => null,
            'days' => []
        ];
    }
    if (!isset($decoded['days']) || !is_array($decoded['days'])) {
        $decoded['days'] = [];
    }
    return $decoded;
}

/**
 * Grava atomicamente o histórico de tendências.
 *
 * @param array<string, mixed> $data
 * @return bool
 */
function grid402_save_trends_history(array $data): bool {
    $filePath = (string) GRID402_TRENDS_HISTORY_FILE;
    $dir = dirname($filePath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($json)) {
        return false;
    }

    if (function_exists('grid402_atomic_write')) {
        return grid402_atomic_write($filePath, $json);
    }

    $tmp = $filePath . '.tmp.' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmp, $json) === false) {
        return false;
    }
    return @rename($tmp, $filePath);
}

/**
 * Coortes instrumentadas de Pix transparente de /pass, por data de criação em Brasília.
 * As três contagens são observações independentes até o corte.
 */
function grid402_trend_pass_pix_funnel(string $file, int $cutoff): array {
    $snapshot = grid402_mp_read_pix_measurement_orders($file);
    $visibility = grid402_mp_read_pix_visibility(grid402_mp_pix_visibility_file($file));
    $tz = new DateTimeZone('America/Sao_Paulo');
    $today = (new DateTimeImmutable('@' . $cutoff))->setTimezone($tz)->setTime(0, 0);
    $startedAt = $snapshot['pix_measurement_started_at'] ?? null;
    $coverage = is_int($startedAt) && $startedAt > 0 && $startedAt <= $cutoff && is_array($snapshot['orders'] ?? null)
        ? (new DateTimeImmutable('@' . $startedAt))->setTimezone($tz) : null;
    $v2Start = $snapshot['pix_measurement_v2_started_at'] ?? null;
    $v2Coverage = is_int($v2Start) && $v2Start > 0 && $v2Start <= $cutoff && is_array($snapshot['orders'] ?? null)
        ? (new DateTimeImmutable('@' . $v2Start))->setTimezone($tz) : null;
    $empty = ['generated' => 0, 'qr_visible' => $visibility === null ? null : 0, 'approved' => 0];

    $days = [];
    $v2Days = [];
    for ($offset = 0; $offset < 7; $offset++) {
        $day = $today->modify("-{$offset} days")->format('Y-m-d');
        $days[$day] = $coverage !== null && $day >= $coverage->format('Y-m-d')
            ? ['open' => $empty, 'closed' => $empty] : null;
        $v2Days[$day] = $v2Coverage !== null && $day >= $v2Coverage->format('Y-m-d')
            ? ['confirmed' => 0, 'unclassified' => 0] : null;
    }
    foreach ($v2Coverage === null ? [] : $snapshot['orders'] as $order) {
        if (!is_array($order) || ($order['source'] ?? null) !== 'pass'
            || ($order['method'] ?? null) !== 'pix' || !empty($order['sandbox'])) {
            continue;
        }
        $createdAt = (int) ($order['created_at'] ?? 0);
        if ($createdAt < $v2Start || $createdAt > $cutoff) {
            continue;
        }
        $day = (new DateTimeImmutable('@' . $createdAt))->setTimezone($tz)->format('Y-m-d');
        $class = $order['pix_measurement_class'] ?? null;
        if (isset($v2Days[$day]) && in_array($class, ['confirmed', 'unclassified'], true)) {
            $v2Days[$day][$class]++;
        }
    }
    foreach ($coverage === null ? [] : $snapshot['orders'] as $order) {
        if (!is_array($order) || empty($order['pix_measurement_ref']) || ($order['source'] ?? null) !== 'pass'
            || ($order['method'] ?? null) !== 'pix' || !empty($order['sandbox'])) {
            continue;
        }
        $createdAt = (int) ($order['created_at'] ?? 0);
        if ($createdAt < $startedAt || $createdAt > $cutoff) {
            continue;
        }
        $day = (new DateTimeImmutable('@' . $createdAt))->setTimezone($tz)->format('Y-m-d');
        if (!isset($days[$day])) {
            continue;
        }

        $expiresAt = strtotime((string) ($order['expires_at'] ?? ''));
        $window = $expiresAt === false ? 'unknown' : ($expiresAt > $cutoff ? 'open' : 'closed');
        $days[$day][$window] ??= $empty;
        $days[$day][$window]['generated']++;
        $seenAt = $visibility[hash('sha256', $order['pix_measurement_ref'])] ?? null;
        if (is_int($seenAt) && $seenAt >= $createdAt && $seenAt <= $cutoff) {
            $days[$day][$window]['qr_visible']++;
        }
        if (($order['status'] ?? null) === 'approved') {
            $days[$day][$window]['approved']++;
        }
    }

    return [
        'coverage_brt' => $coverage?->format('d/m/Y H:i:s'),
        'partial_day' => $coverage !== null && $coverage->format('H:i:s') !== '00:00:00'
            ? $coverage->format('Y-m-d') : null,
        'partial_from' => $coverage?->format('H:i'),
        'days' => $days,
        'v2_coverage_brt' => $v2Coverage?->format('d/m/Y H:i:s'),
        'v2_partial_day' => $v2Coverage !== null && $v2Coverage->format('H:i:s') !== '00:00:00'
            ? $v2Coverage->format('Y-m-d') : null,
        'v2_partial_from' => $v2Coverage?->format('H:i'),
        'v2_days' => $v2Days,
    ];
}

/**
 * Lê métricas reais do funil de checkout e assinaturas a partir de mp_orders.json,
 * mp_subscriptions.json, stripe_orders.json e stripe_subscriptions.json,
 * sem valores hardcoded/fictícios.
 *
 * @param string|null $privateDir
 * @param int|null $nowTs Timestamp de referência (opcional; padrão: time())
 * @param int $pendingTtlSeconds Prazo máximo (s) para ordem pending contar como ativa (padrão: 24h)
 * @return array<string, mixed>
 */
function grid402_read_billing_funnel_metrics(?string $privateDir = null, ?int $nowTs = null, int $pendingTtlSeconds = 86400, bool $legacy = false): array {
    $dir = $privateDir !== null
        ? rtrim($privateDir, '/\\')
        : (defined('GRID402_PRIVATE_DIR')
            ? rtrim((string) GRID402_PRIVATE_DIR, '/\\')
            : (__DIR__ . '/../private_data'));

    $ordersFile = ($privateDir === null && defined('GRID402_FILE_MP_ORDERS'))
        ? (string) GRID402_FILE_MP_ORDERS
        : ($dir . '/mp_orders.json');
    $subsFile = ($privateDir === null && defined('GRID402_FILE_MP_SUBSCRIPTIONS'))
        ? (string) GRID402_FILE_MP_SUBSCRIPTIONS
        : ($dir . '/mp_subscriptions.json');
    $stripeOrdersFile = ($privateDir === null && defined('GRID402_FILE_STRIPE_ORDERS'))
        ? (string) GRID402_FILE_STRIPE_ORDERS
        : ($dir . '/stripe_orders.json');
    $stripeSubsFile = ($privateDir === null && defined('GRID402_FILE_STRIPE_SUBSCRIPTIONS'))
        ? (string) GRID402_FILE_STRIPE_SUBSCRIPTIONS
        : ($dir . '/stripe_subscriptions.json');

    $now = $nowTs ?? time();
    $tzBrt = new DateTimeZone('America/Sao_Paulo');
    $todayBrt = (new DateTimeImmutable('@' . $now))->setTimezone($tzBrt)->format('Y-m-d');

    $isSandboxRecord = static function (array $row) use ($legacy): bool {
        if ((!$legacy && ($row['livemode'] ?? null) === false) || !empty($row['sandbox']) || !empty($row['is_test']) || !empty($row['test'])) {
            return true;
        }
        $env = strtolower(trim((string) ($row['environment'] ?? '')));
        return in_array($env, ['sandbox', 'test'], true);
    };

    $parseTimestamp = static function (mixed $value): int {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return (int) $value;
        }
        if (is_string($value) && trim($value) !== '') {
            $ts = strtotime($value);
            return $ts !== false ? $ts : 0;
        }
        return 0;
    };

    $extractAmountUsd = static function (array $row): float {
        if (isset($row['amount_usd']) && is_numeric($row['amount_usd'])) {
            return max(0.0, (float) $row['amount_usd']);
        }
        if (isset($row['amount_cents']) && is_numeric($row['amount_cents'])) {
            return max(0.0, ((float) $row['amount_cents']) / 100.0);
        }
        if (isset($row['amount_total']) && is_numeric($row['amount_total'])) {
            return max(0.0, ((float) $row['amount_total']) / 100.0);
        }
        return 0.0;
    };

    $brlOrdersAvailable = false;
    $brlSubscriptionsAvailable = false;
    $approvalDatesComplete = true;
    $cohortDatesComplete = true;
    $stripeSubscriptionsAvailable = false;
    $ordersCreated = 0;
    $ordersApproved = 0;
    $ordersPending = 0;
    $ordersPendingExpired = 0;
    $ordersExpired = 0;
    $ordersApprovedToday = 0;
    $approvedRevenueBrl = 0.0;
    $approvedRevenueTodayBrl = 0.0;
    $lastApprovedAt = null;
    $ordersBySource = [];
    $recent7dCutoff = $now - (7 * 86400);
    $recent7d = [
        'created' => 0,
        'approved' => 0,
        'pending' => 0,
        'expired' => 0,
        'approved_revenue_brl' => 0.0,
        'conversion_rate_pct' => 0.0,
    ];

    if (is_file($ordersFile)) {
        $rawOrders = @file_get_contents($ordersFile);
        $decodedOrders = is_string($rawOrders) ? @json_decode($rawOrders, true) : null;
        if ($legacy ? is_array($decodedOrders) : (is_array($decodedOrders['orders'] ?? null) || $decodedOrders === [])) {
            $brlOrdersAvailable = true;
            $ordersList = is_array($decodedOrders['orders'] ?? null) ? $decodedOrders['orders'] : [];
            foreach ($ordersList as $order) {
                if (!is_array($order) || $isSandboxRecord($order)) {
                    continue;
                }
                $ordersCreated++;
                $st = strtolower(trim((string) ($order['status'] ?? 'pending')));
                $createdAt = $parseTimestamp($order['created_at'] ?? 0);
                $updatedAt = $parseTimestamp($order['updated_at'] ?? 0);
                $rawSource = strtolower(trim((string) ($order['source'] ?? '')));
                $srcKey = ($rawSource !== '' && preg_match('/^[a-z0-9_-]{1,32}$/', $rawSource) === 1) ? $rawSource : 'legacy';
                if (!isset($ordersBySource[$srcKey])) {
                    $ordersBySource[$srcKey] = [
                        'created' => 0,
                        'approved' => 0,
                        'pending' => 0,
                        'expired' => 0,
                        'approved_revenue_brl' => 0.0,
                    ];
                }
                $ordersBySource[$srcKey]['created']++;
                $cohortDatesComplete = $cohortDatesComplete && $createdAt > 0 && $createdAt <= $now;
                $inRecent7d = $createdAt >= $recent7dCutoff && ($legacy || $createdAt <= $now) && $createdAt > 0;
                if ($inRecent7d) {
                    $recent7d['created']++;
                }

                if ($st === 'approved') {
                    $ordersApproved++;
                    $orderAmountBrl = (float) ($order['amount_brl'] ?? 0.0);
                    $approvedRevenueBrl += $orderAmountBrl;
                    $ordersBySource[$srcKey]['approved']++;
                    $ordersBySource[$srcKey]['approved_revenue_brl'] = round($ordersBySource[$srcKey]['approved_revenue_brl'] + $orderAmountBrl, 2);
                    if ($inRecent7d) {
                        $recent7d['approved']++;
                        $recent7d['approved_revenue_brl'] = round($recent7d['approved_revenue_brl'] + $orderAmountBrl, 2);
                    }

                    // The old API retains its historical timestamp proxy. The cockpit requires explicit approval.
                    $approvedTs = $legacy
                        ? ($updatedAt > 0 ? $updatedAt : $createdAt)
                        : ($order['approved_at'] ?? null);
                    $hasApprovalDate = is_int($approvedTs) && $approvedTs > 0
                        && ($legacy || $approvedTs <= $now);
                    $approvalDatesComplete = $approvalDatesComplete && $hasApprovalDate;
                    if ($hasApprovalDate) {
                        if ($lastApprovedAt === null || $approvedTs > $lastApprovedAt) {
                            $lastApprovedAt = $approvedTs;
                        }
                        $approvedDayBrt = (new DateTimeImmutable('@' . $approvedTs))->setTimezone($tzBrt)->format('Y-m-d');
                        if ($approvedDayBrt === $todayBrt) {
                            $ordersApprovedToday++;
                            $approvedRevenueTodayBrl += $orderAmountBrl;
                        }
                    }
                } elseif ($st === 'pending') {
                    $refTs = $createdAt > 0 ? $createdAt : $updatedAt;
                    if ($refTs > 0 && $pendingTtlSeconds > 0 && ($now - $refTs) > $pendingTtlSeconds) {
                        $ordersPendingExpired++;
                        $ordersExpired++;
                        $ordersBySource[$srcKey]['expired']++;
                        if ($inRecent7d) {
                            $recent7d['expired']++;
                        }
                    } else {
                        $ordersPending++;
                        $ordersBySource[$srcKey]['pending']++;
                        if ($inRecent7d) {
                            $recent7d['pending']++;
                        }
                    }
                } elseif (in_array($st, ['cancelled', 'expired'], true)) {
                    $ordersExpired++;
                    $ordersBySource[$srcKey]['expired']++;
                    if ($inRecent7d) {
                        $recent7d['expired']++;
                    }
                }
            }
        }
    }
    $recent7d['conversion_rate_pct'] = $recent7d['created'] > 0
        ? round(($recent7d['approved'] / $recent7d['created']) * 100, 1)
        : 0.0;
    uasort($ordersBySource, static fn(array $a, array $b): int => ((int) $b['created']) <=> ((int) $a['created']));

    $lastApprovedAt = $approvalDatesComplete ? $lastApprovedAt : null;
    $lastApprovedAtBrt = $lastApprovedAt !== null
        ? (new DateTimeImmutable('@' . $lastApprovedAt))->setTimezone($tzBrt)->format('d/m/Y H:i')
        : null;

    $subsTotal = 0;
    $subsActive = 0;
    $mrrBrl = 0.0;

    if (is_file($subsFile)) {
        $rawSubs = @file_get_contents($subsFile);
        $decodedSubs = is_string($rawSubs) ? @json_decode($rawSubs, true) : null;
        if ($legacy ? is_array($decodedSubs) : (is_array($decodedSubs['subscriptions'] ?? null) || $decodedSubs === [])) {
            $brlSubscriptionsAvailable = true;
            $subsList = is_array($decodedSubs['subscriptions'] ?? null) ? $decodedSubs['subscriptions'] : [];
            foreach ($subsList as $sub) {
                if (!is_array($sub) || $isSandboxRecord($sub)) {
                    continue;
                }
                $subsTotal++;
                $st = strtolower(trim((string) ($sub['status'] ?? 'pending')));
                if (in_array($st, ['authorized', 'active'], true)) {
                    $subsActive++;
                    $mrrBrl += (float) ($sub['amount_brl'] ?? 0.0);
                }
            }
        }
    }

    $stripeHasRealData = false;
    $stripeOrdersTotal = 0;
    $stripeOrdersApproved = 0;
    $stripeOrdersPending = 0;
    $stripeOrdersPendingExpired = 0;
    $stripeOrdersExpired = 0;
    $stripeRevenueUsd = 0.0;

    if (is_file($stripeOrdersFile)) {
        $rawStripeOrders = @file_get_contents($stripeOrdersFile);
        $decodedStripeOrders = is_string($rawStripeOrders) ? @json_decode($rawStripeOrders, true) : null;
        if (is_array($decodedStripeOrders) && ($legacy || is_array($decodedStripeOrders['orders'] ?? null) || array_is_list($decodedStripeOrders))) {
            $stripeHasRealData = true;
            $stripeOrdersList = is_array($decodedStripeOrders['orders'] ?? null)
                ? $decodedStripeOrders['orders']
                : (array_is_list($decodedStripeOrders) ? $decodedStripeOrders : []);
            foreach ($stripeOrdersList as $order) {
                if (!is_array($order) || $isSandboxRecord($order)
                    || (!$legacy && strtolower((string) ($order['currency'] ?? 'usd')) !== 'usd')) {
                    continue;
                }
                $stripeOrdersTotal++;
                $st = strtolower(trim((string) ($order['status'] ?? 'pending')));
                $paySt = strtolower(trim((string) ($order['payment_status'] ?? '')));
                $createdAt = $parseTimestamp($order['created_at'] ?? 0);
                $updatedAt = $parseTimestamp($order['updated_at'] ?? 0);

                if (
                    in_array($st, ['approved', 'paid', 'succeeded'], true)
                    || ($legacy && in_array($st, ['complete', 'completed'], true))
                    || ($paySt === 'paid' && !in_array($st, ['cancelled', 'canceled', 'expired', 'failed', 'refunded'], true))
                ) {
                    $stripeOrdersApproved++;
                    $stripeRevenueUsd += $extractAmountUsd($order);
                } elseif (in_array($st, ['pending', 'open', 'processing', 'unpaid'], true)) {
                    $refTs = $createdAt > 0 ? $createdAt : $updatedAt;
                    if ($refTs > 0 && $pendingTtlSeconds > 0 && ($now - $refTs) > $pendingTtlSeconds) {
                        $stripeOrdersPendingExpired++;
                        $stripeOrdersExpired++;
                    } else {
                        $stripeOrdersPending++;
                    }
                } elseif (in_array($st, ['cancelled', 'canceled', 'expired', 'failed'], true)) {
                    $stripeOrdersExpired++;
                }
            }
        }
    }

    $stripeSubsTotal = 0;
    $stripeActiveSubs = 0;
    $stripeMrrUsd = 0.0;

    if (is_file($stripeSubsFile)) {
        $rawStripeSubs = @file_get_contents($stripeSubsFile);
        $decodedStripeSubs = is_string($rawStripeSubs) ? @json_decode($rawStripeSubs, true) : null;
        if (is_array($decodedStripeSubs) && ($legacy || is_array($decodedStripeSubs['subscriptions'] ?? null) || array_is_list($decodedStripeSubs))) {
            $stripeSubscriptionsAvailable = true;
            $stripeSubsList = is_array($decodedStripeSubs['subscriptions'] ?? null)
                ? $decodedStripeSubs['subscriptions']
                : (array_is_list($decodedStripeSubs) ? $decodedStripeSubs : []);
            foreach ($stripeSubsList as $sub) {
                if (!is_array($sub) || $isSandboxRecord($sub)
                    || (!$legacy && strtolower((string) ($sub['currency'] ?? 'usd')) !== 'usd')) {
                    continue;
                }
                $stripeSubsTotal++;
                $st = strtolower(trim((string) ($sub['status'] ?? 'pending')));
                if (in_array($st, ['active', 'authorized'], true)) {
                    $stripeActiveSubs++;
                    $stripeMrrUsd += $extractAmountUsd($sub);
                }
            }
        }
    }

    $stripeHasRealData = $stripeHasRealData || ($legacy && $stripeSubscriptionsAvailable);
    $todayApprovalsPartial = $brlOrdersAvailable && !$approvalDatesComplete && $ordersApprovedToday > 0;
    $todayApprovalsAvailable = $legacy || ($brlOrdersAvailable && ($approvalDatesComplete || $todayApprovalsPartial));

    $stripeConversionRate = $stripeOrdersTotal > 0
        ? round(($stripeOrdersApproved / $stripeOrdersTotal) * 100, 1)
        : 0.0;

    $stripeUsd = [
        'source' => $stripeHasRealData ? 'real_orders' : 'unavailable',
        'orders_total' => $stripeOrdersTotal,
        'orders_approved' => $stripeOrdersApproved,
        'orders_pending' => $stripeOrdersPending,
        'orders_pending_expired' => $stripeOrdersPendingExpired,
        'orders_expired' => $stripeOrdersExpired,
        'conversion_rate' => $stripeConversionRate,
        'revenue_usd' => round($stripeRevenueUsd, 2),
        'subscriptions_total' => $stripeSubsTotal,
        'active_subscriptions' => $stripeActiveSubs,
        'mrr_usd' => round($stripeMrrUsd, 2),
    ];

    return [
        'source' => ($brlOrdersAvailable || $stripeHasRealData || ($legacy && $brlSubscriptionsAvailable)) ? 'real_orders' : 'unavailable',
        'brl_orders_available' => $brlOrdersAvailable,
        'brl_subscriptions_available' => $brlSubscriptionsAvailable,
        'stripe_subscriptions_available' => $stripeSubscriptionsAvailable,
        'brl_creation_cohort_available' => $brlOrdersAvailable && $cohortDatesComplete,
        'cutoff_brt' => (new DateTimeImmutable('@' . $now))->setTimezone($tzBrt)->format('d/m/Y H:i:s'),
        'orders_created' => $ordersCreated,
        'orders_approved' => $ordersApproved,
        'orders_pending' => $ordersPending,
        'orders_pending_expired' => $ordersPendingExpired,
        'orders_expired' => $ordersExpired,
        ...($legacy ? [] : ['today_approvals_partial' => $todayApprovalsPartial]),
        'orders_approved_today' => $todayApprovalsAvailable ? $ordersApprovedToday : null,
        'approved_revenue_brl' => round($approvedRevenueBrl, 2),
        'approved_revenue_today_brl' => $todayApprovalsAvailable ? round($approvedRevenueTodayBrl, 2) : null,
        'last_approved_at' => $lastApprovedAt,
        'last_approved_at_brt' => $lastApprovedAtBrt,
        'conversion_rate_pct' => $ordersCreated > 0 ? round(($ordersApproved / $ordersCreated) * 100, 1) : 0.0,
        'orders_by_source' => $ordersBySource,
        'recent_7d' => $recent7d,
        'subscriptions_total' => $subsTotal,
        'subscriptions_active' => $subsActive,
        'mrr_brl' => round($mrrBrl, 2),
        'stripe_usd' => $stripeUsd,
    ];
}

/**
 * Monta a URL correta de estatisticas do Umami (suporta Umami Cloud v1 e instancias self-hosted).
 */
function grid402_umami_build_stats_url(string $endpoint, string $websiteId, int $startAtMs, int $endAtMs): string {
    $base = rtrim(trim($endpoint), '/');
    $host = $base !== '' ? strtolower((string) parse_url($base, PHP_URL_HOST)) : '';
    $qs = "startAt={$startAtMs}&endAt={$endAtMs}";

    if ($base === '' || $host === 'cloud.umami.is' || $host === 'api.umami.is') {
        return "https://api.umami.is/v1/websites/{$websiteId}/stats?{$qs}";
    }
    if (preg_match('#/(v1|api)$#i', $base) === 1) {
        return "{$base}/websites/{$websiteId}/stats?{$qs}";
    }
    return "{$base}/api/websites/{$websiteId}/stats?{$qs}";
}

/**
 * Normaliza o payload de /stats do Umami (aceita formato Cloud v2 escalar ou objeto {value: N}).
 *
 * @param array<string, mixed> $data
 * @return array{visitors: int, visits: int, pageviews: int, bounce_rate: float, avg_time_sec: int}
 */
function grid402_umami_parse_stats_payload(array $data): array {
    $extractNum = static function (array $src, string $key): float {
        if (!array_key_exists($key, $src)) {
            return 0.0;
        }
        $val = $src[$key];
        if (is_array($val) && array_key_exists('value', $val) && is_numeric($val['value'])) {
            return (float) $val['value'];
        }
        return is_numeric($val) ? (float) $val : 0.0;
    };

    $visitors = max(0, (int) round($extractNum($data, 'visitors')));
    $visits = max(0, (int) round($extractNum($data, 'visits')));
    $pageviews = max(0, (int) round($extractNum($data, 'pageviews')));
    $bounces = max(0.0, $extractNum($data, 'bounces'));
    $totaltime = max(0.0, $extractNum($data, 'totaltime'));

    $bounceRate = $visits > 0 ? round(min(100.0, ($bounces / $visits) * 100.0), 1) : 0.0;
    $avgTimeSec = $visits > 0 ? (int) round($totaltime / $visits) : 0;

    return [
        'visitors' => $visitors,
        'visits' => $visits,
        'pageviews' => $pageviews,
        'bounce_rate' => $bounceRate,
        'avg_time_sec' => $avgTimeSec,
    ];
}

/**
 * Consulta estatísticas do Umami via API REST caso configurado,
 * ou retorna zeros honestos junto do funil real de pedidos/assinaturas.
 *
 * @param string $date YYYY-MM-DD (fuso America/Sao_Paulo)
 * @return array<string, mixed>
 */
function grid402_fetch_umami_stats(string $date): array {
    $override = $GLOBALS['grid402_umami_api_override'] ?? null;
    if (is_callable($override)) {
        return $override($date);
    }

    $billingFunnel = grid402_read_billing_funnel_metrics();

    $readEnv = static function (array $constNames, array $envNames): string {
        foreach ($constNames as $c) {
            if (defined($c)) {
                $v = trim((string) constant($c));
                if ($v !== '') {
                    return $v;
                }
            }
        }
        foreach ($envNames as $e) {
            if (function_exists('grid402_env')) {
                $v = trim((string) grid402_env($e, ''));
                if ($v !== '') {
                    return $v;
                }
            }
            $gv = getenv($e);
            if ($gv !== false && trim((string) $gv) !== '') {
                return trim((string) $gv);
            }
        }
        return '';
    };

    $endpoint = $readEnv(
        ['GRID402_UMAMI_ENDPOINT', 'GRID402_UMAMI_HOST_URL'],
        ['GRID402_UMAMI_ENDPOINT', 'UMAMI_API_CLIENT_ENDPOINT', 'GRID402_UMAMI_HOST_URL', 'UMAMI_HOST_URL']
    );
    $websiteId = $readEnv(
        ['GRID402_UMAMI_WEBSITE_ID'],
        ['GRID402_UMAMI_WEBSITE_ID', 'UMAMI_WEBSITE_ID']
    );
    $apiKey = $readEnv(
        ['GRID402_UMAMI_API_KEY'],
        ['GRID402_UMAMI_API_KEY', 'UMAMI_API_KEY']
    );

    if ($websiteId !== '' && $apiKey !== '' && $endpoint === '') {
        $endpoint = 'https://api.umami.is/v1';
    }

    if ($endpoint === '' || $websiteId === '' || $apiKey === '') {
        return [
            'status' => 'unavailable',
            'reason' => 'missing_env',
            'http_status' => null,
            'visitors' => 0,
            'visits' => 0,
            'pageviews' => 0,
            'bounce_rate' => 0.0,
            'avg_time_sec' => 0,
            'funnel' => $billingFunnel,
            'top_pages' => [],
            'top_countries' => [],
            'utm' => null,
        ];
    }

    $tz = new DateTimeZone('America/Sao_Paulo');
    try {
        $startDt = new DateTimeImmutable($date . ' 00:00:00', $tz);
        $endDt = new DateTimeImmutable($date . ' 23:59:59', $tz);
    } catch (\Throwable $e) {
        $nowDt = new DateTimeImmutable('now', $tz);
        $startDt = $nowDt->setTime(0, 0, 0);
        $endDt = $nowDt->setTime(23, 59, 59);
    }
    $startAtMs = $startDt->getTimestamp() * 1000;
    $endAtMs = ($endDt->getTimestamp() * 1000) + 999;

    $url = grid402_umami_build_stats_url($endpoint, $websiteId, $startAtMs, $endAtMs);
    $ch = @curl_init($url);
    if (!$ch) {
        return [
            'status' => 'unavailable',
            'reason' => 'curl_init_failed',
            'http_status' => null,
            'error' => 'curl_init_failed',
            'visitors' => 0,
            'visits' => 0,
            'pageviews' => 0,
            'bounce_rate' => 0.0,
            'avg_time_sec' => 0,
            'funnel' => $billingFunnel,
            'top_pages' => [],
            'top_countries' => [],
            'utm' => null,
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Authorization: Bearer ' . $apiKey,
            'x-umami-api-key: ' . $apiKey,
            'User-Agent: Grid402-TrendAnalyzer/1.0'
        ]
    ]);

    $raw = @curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && is_string($raw)) {
        $data = @json_decode($raw, true);
        if (is_array($data)) {
            $parsed = grid402_umami_parse_stats_payload($data);
            return [
                'status' => 'live',
                'visitors' => $parsed['visitors'],
                'visits' => $parsed['visits'],
                'pageviews' => $parsed['pageviews'],
                'bounce_rate' => $parsed['bounce_rate'],
                'avg_time_sec' => $parsed['avg_time_sec'],
                'funnel' => $billingFunnel,
                'top_pages' => [],
                'top_countries' => [],
                'utm' => null,
            ];
        }
    }

    return [
        'status' => 'unavailable',
        'reason' => $httpCode > 0 ? ('http_' . $httpCode) : 'network_error',
        'http_status' => $httpCode > 0 ? $httpCode : null,
        'visitors' => 0,
        'visits' => 0,
        'pageviews' => 0,
        'bounce_rate' => 0.0,
        'avg_time_sec' => 0,
        'funnel' => $billingFunnel,
        'top_pages' => [],
        'top_countries' => [],
        'utm' => null,
    ];
}

/**
 * Lê arquivo JSON de cache de forma segura, retornando array vazio se ausente ou inválido.
 *
 * @param string $path
 * @return array<string, mixed>
 */
function grid402_trend_read_json_file(string $path): array {
    if (!is_file($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = @json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Calcula variação percentual segura contra divisão por zero.
 */
function grid402_trend_delta_pct(int|float $current, int|float $previous): float {
    $curr = (float) $current;
    $prev = (float) $previous;
    if ($prev > 0.0) {
        return round((($curr - $prev) / $prev) * 100.0, 1);
    }
    return $curr > 0.0 ? 100.0 : 0.0;
}

/**
 * Compila o snapshot de tendências para a data informada (padrão: hoje no fuso BRT),
 * lendo exclusivamente dados reais de metrics.json, caches on-chain e Umami.
 *
 * @param string|null $targetDate YYYY-MM-DD
 * @param bool $forceRefresh
 * @return array<string, mixed>
 */
function grid402_generate_trend_snapshot(?string $targetDate = null, bool $forceRefresh = false): array {
    $tzBrt = new DateTimeZone('America/Sao_Paulo');
    $now = new DateTimeImmutable('now', $tzBrt);
    $date = $targetDate ?: $now->format('Y-m-d');

    $history = grid402_read_trends_history();
    if (!$forceRefresh && isset($history['days'][$date]) && is_array($history['days'][$date])) {
        // Se já foi gerado recentemente (menos de 1 hora), retorna o snapshot existente
        $existing = $history['days'][$date];
        if (!empty($existing['generated_at'])) {
            $genTime = strtotime((string) $existing['generated_at']);
            if ($genTime && (time() - $genTime) < 3600) {
                return $existing;
            }
        }
    }

    // 1. Coleta dados internos reais (metrics, saldos on-chain, câmbio)
    $privateDir = defined('GRID402_PRIVATE_DIR')
        ? rtrim((string) GRID402_PRIVATE_DIR, '/\\')
        : (__DIR__ . '/../private_data');

    $metrics = grid402_trend_read_json_file($privateDir . '/metrics.json');
    $onchain = grid402_trend_read_json_file($privateDir . '/onchain_stats_cache.json');
    $walletCache = grid402_trend_read_json_file($privateDir . '/wallet_balance_cache.json');
    $x402scan = grid402_trend_read_json_file($privateDir . '/x402scan_cache.json');
    $forexCache = grid402_trend_read_json_file($privateDir . '/forex_cache.json');

    // 2. Coleta dados do x402scan (zeros honestos se indisponível)
    $x402d1 = is_array($x402scan['windows']['d1'] ?? null) ? $x402scan['windows']['d1'] : [];
    $x402d30 = is_array($x402scan['windows']['d30'] ?? null) ? $x402scan['windows']['d30'] : [];

    // 3. Coleta dados do Umami + funil BRL real
    $umami = grid402_fetch_umami_stats($date);
    $umamiStatus = (string) ($umami['status'] ?? 'unavailable');

    // 4. Saldo multi-chain real (prioriza wallet_balance_cache.json se preenchido e > 0 ou se onchain_stats_cache.json ausente)
    $onchainTotal = (float) ($onchain['wallet_usdc_balance_total'] ?? 0.0);
    $onchainBase = (float) ($onchain['wallet_balances']['base']['usdc_balance'] ?? $onchain['wallet_usdc_balance'] ?? 0.0);
    $onchainSol = (float) ($onchain['wallet_balances']['solana']['usdc_balance'] ?? 0.0);

    $walletCacheValid = isset($walletCache['cached_at'])
        && (isset($walletCache['total_usdc_balance']) || isset($walletCache['usdc_balance']));
    $walletCacheTotal = isset($walletCache['total_usdc_balance'])
        ? (float) $walletCache['total_usdc_balance']
        : (float) ($walletCache['usdc_balance'] ?? 0.0);

    if ($walletCacheValid && ($walletCacheTotal > 0.0 || $onchainTotal <= 0.0)) {
        $balanceTotal = round(max(0.0, $walletCacheTotal), 4);
        $baseBalance = round(max(0.0, (float) ($walletCache['chains']['base']['usdc_balance'] ?? $walletCache['usdc_balance'] ?? 0.0)), 4);
        $solBalance = round(max(0.0, (float) ($walletCache['chains']['solana']['usdc_balance'] ?? 0.0)), 4);
    } else {
        $balanceTotal = round(max(0.0, $onchainTotal), 4);
        $baseBalance = round(max(0.0, $onchainBase), 4);
        $solBalance = round(max(0.0, $onchainSol), 4);
    }

    // 5. Métricas reais do dia em metrics.json['daily'][$date] (fuso BRT)
    $daily = is_array($metrics['daily'] ?? null) ? $metrics['daily'] : [];
    $dayRow = is_array($daily[$date] ?? null) ? $daily[$date] : [];

    $paidRequests = max(0, (int) ($dayRow['paid'] ?? 0));
    $revenueUsdc = round(max(0.0, (float) ($dayRow['usdc'] ?? 0.0)), 4);
    $usdBid = (float) ($forexCache['rates']['USD']['bid'] ?? 0.0);
    $usdRate = $usdBid > 0.0 ? $usdBid : 5.50;
    $revenueBrl = round($revenueUsdc * $usdRate, 2);

    $dayRequests = max(0, (int) ($dayRow['requests'] ?? 0));
    $dayHumanPageViews = max(0, (int) ($dayRow['page_views'] ?? 0));
    $dayUniqueVisitors = max(0, (int) ($dayRow['unique_visitors'] ?? 0));
    $m2mRequests = max(0, (int) ($metrics['total_requests'] ?? 0));
    $challenges402 = max(0, (int) ($metrics['status_counts']['402'] ?? 0));

    // 6. Comparativo real com dia anterior (D-1)
    $prevDate = (new DateTimeImmutable($date, $tzBrt))->modify('-1 day')->format('Y-m-d');
    $prevDay = $history['days'][$prevDate] ?? null;
    $prevMetricsRow = is_array($daily[$prevDate] ?? null) ? $daily[$prevDate] : [];

    $prevRevenue = is_array($prevDay)
        ? (float) ($prevDay['revenue']['today_usdc'] ?? 0.0)
        : (float) ($prevMetricsRow['usdc'] ?? 0.0);
    $prevPaid = is_array($prevDay)
        ? (int) ($prevDay['revenue']['paid_requests'] ?? 0)
        : (int) ($prevMetricsRow['paid'] ?? 0);
    $prevVisitors = is_array($prevDay)
        ? (int) ($prevDay['audience']['umami_visitors'] ?? 0)
        : 0;
    $prevPageViews = is_array($prevDay)
        ? (int) ($prevDay['audience']['human_page_views'] ?? $prevDay['audience']['umami_pageviews'] ?? 0)
        : (int) ($prevMetricsRow['page_views'] ?? 0);

    $revenueD1Pct = grid402_trend_delta_pct($revenueUsdc, $prevRevenue);
    $paidD1Pct = grid402_trend_delta_pct($paidRequests, $prevPaid);
    $visitorsD1Pct = ($umamiStatus === 'live')
        ? grid402_trend_delta_pct((int) ($umami['visitors'] ?? 0), $prevVisitors)
        : grid402_trend_delta_pct($dayHumanPageViews, $prevPageViews);

    // 7. Determina score de tendência geral com base nos deltas reais
    $trendScore = 'ESTAVEL';
    if ($revenueD1Pct > 10.0 || $paidD1Pct > 10.0) {
        $trendScore = 'ALTA';
    } elseif ($revenueD1Pct < -10.0 || ($paidD1Pct < -10.0 && $revenueD1Pct <= 0.0)) {
        $trendScore = 'QUEDA';
    }

    $revSign = $revenueD1Pct >= 0.0 ? '+' : '';
    $visSign = $visitorsD1Pct >= 0.0 ? '+' : '';
    $umamiVisitors = max(0, (int) ($umami['visitors'] ?? 0));
    $umamiPageviews = max(0, (int) ($umami['pageviews'] ?? 0));

    $snapshot = [
        'date' => $date,
        'generated_at' => $now->format('c'),
        'trend_score' => $trendScore,
        'revenue' => [
            'today_usdc' => $revenueUsdc,
            'today_brl' => $revenueBrl,
            'paid_requests' => $paidRequests,
            'x402scan_txs_d1' => max(0, (int) ($x402d1['transactions'] ?? 0)),
            'x402scan_volume_d1_usdc' => round(max(0.0, (float) ($x402d1['volume_usdc'] ?? 0.0)), 4),
            'x402scan_txs_d30' => max(0, (int) ($x402d30['transactions'] ?? 0)),
            'x402scan_volume_d30_usdc' => round(max(0.0, (float) ($x402d30['volume_usdc'] ?? 0.0)), 4),
            'wallets_balance_total_usdc' => $balanceTotal,
            'wallet_base_usdc' => $baseBalance,
            'wallet_solana_usdc' => $solBalance,
            'comparison_d1_revenue_pct' => $revenueD1Pct,
            'comparison_d1_paid_pct' => $paidD1Pct,
        ],
        'audience' => [
            'umami_status' => $umamiStatus,
            'umami_http_status' => isset($umami['http_status']) && (int) $umami['http_status'] > 0 ? (int) $umami['http_status'] : null,
            'umami_reason' => isset($umami['reason']) && is_string($umami['reason']) ? $umami['reason'] : ($umamiStatus === 'live' ? 'ok' : 'unavailable'),
            'umami_visitors' => $umamiVisitors,
            'unique_visitors_local' => $dayUniqueVisitors,
            'umami_visits' => max(0, (int) ($umami['visits'] ?? 0)),
            'umami_pageviews' => $umamiPageviews,
            'umami_bounce_rate_pct' => (float) ($umami['bounce_rate'] ?? 0.0),
            'umami_avg_time_sec' => max(0, (int) ($umami['avg_time_sec'] ?? 0)),
            'human_page_views' => $dayHumanPageViews,
            'day_requests' => $dayRequests,
            'm2m_total_requests' => $m2mRequests,
            'm2m_challenges_402' => $challenges402,
            'comparison_d1_visitors_pct' => $visitorsD1Pct,
        ],
        'funnel' => $umami['funnel'] ?? grid402_read_billing_funnel_metrics($privateDir),
        'top_pages' => $umami['top_pages'] ?? [],
        'top_countries' => $umami['top_countries'] ?? [],
        'utm' => $umami['utm'] ?? null,
        'summary_headline' => sprintf(
            'Tendência %s: %s%.1f%% em receita (US$ %.4f · %d pagas) e %s%.1f%% em audiência (%d views HTML).',
            $trendScore,
            $revSign,
            $revenueD1Pct,
            $revenueUsdc,
            $paidRequests,
            $visSign,
            $visitorsD1Pct,
            $umamiStatus === 'live' ? $umamiPageviews : $dayHumanPageViews
        )
    ];

    $history['days'][$date] = $snapshot;
    $history['updated_at'] = $now->format('c');

    // Mantém no máximo 90 dias no arquivo
    if (count($history['days']) > 90) {
        ksort($history['days']);
        $history['days'] = array_slice($history['days'], -90, 90, true);
    }

    grid402_save_trends_history($history);

    return $snapshot;
}

/**
 * Preenche dias recentes faltantes em trends_history.json a partir de metrics.json['daily']
 * e gera/atualiza o snapshot do dia atual (fuso BRT).
 *
 * @param int $lookbackDays
 * @return array<string, mixed> Snapshot do dia atual
 */
function grid402_sync_missing_trend_days(int $lookbackDays = 7): array {
    $tzBrt = new DateTimeZone('America/Sao_Paulo');
    $now = new DateTimeImmutable('now', $tzBrt);
    $todayKey = $now->format('Y-m-d');

    $privateDir = defined('GRID402_PRIVATE_DIR')
        ? rtrim((string) GRID402_PRIVATE_DIR, '/\\')
        : (__DIR__ . '/../private_data');

    $metrics = grid402_trend_read_json_file($privateDir . '/metrics.json');
    $daily = is_array($metrics['daily'] ?? null) ? $metrics['daily'] : [];
    $history = grid402_read_trends_history();
    $existingDays = is_array($history['days'] ?? null) ? $history['days'] : [];

    $days = max(0, $lookbackDays);
    for ($i = $days; $i >= 1; $i--) {
        $dayKey = $now->modify("-{$i} days")->format('Y-m-d');
        if ($dayKey === $todayKey) {
            continue;
        }
        if (isset($daily[$dayKey]) && !isset($existingDays[$dayKey])) {
            grid402_generate_trend_snapshot($dayKey, true);
        }
    }

    return grid402_generate_trend_snapshot($todayKey, true);
}
