<?php
declare(strict_types=1);

/**
 * Grid402 // Rotina Diária de Reengajamento de Session Passes Ociosos (Zero-DB PHP)
 *
 * Lê `session_passes.json`, normaliza passes na escala oficial v2_5000,
 * identifica passes comerciais ociosos, pouco utilizados ou próximos do
 * vencimento e gera atomicamente `pass_reengagement_queue.json` para
 * consumo do banner em `/pass` e `/payment-dashboard`.
 *
 * Substitui `scripts/pass-reengagement.js` na Hostinger Shared Hosting
 * (onde `/usr/bin/node` não está disponível no cron).
 *
 * Linha de crontab recomendada (09:00 UTC):
 * 0 9 * * * /usr/bin/php /home/u637629962/domains/grid402.online/public_html/cron/pass_reengagement.php >/dev/null 2>&1
 */

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../services/pass.php';

if (!function_exists('grid402_build_pass_reengagement_queue')) {
    /**
     * Processa `session_passes.json` e gera `pass_reengagement_queue.json` atomicamente.
     */
    function grid402_build_pass_reengagement_queue(?int $nowTs = null): array {
        $now = $nowTs ?? time();
        $privateDir = defined('GRID402_PRIVATE_DIR')
            ? rtrim((string) GRID402_PRIVATE_DIR, '/\\')
            : (__DIR__ . '/../private_data');

        $passesFile = defined('GRID402_FILE_PASSES')
            ? (string) GRID402_FILE_PASSES
            : ($privateDir . '/session_passes.json');
        $queueFile = $privateDir . '/pass_reengagement_queue.json';

        $rawPasses = [];
        if (is_file($passesFile) && is_readable($passesFile)) {
            $fp = @fopen($passesFile, 'r');
            if ($fp !== false) {
                try {
                    if (@flock($fp, LOCK_SH)) {
                        rewind($fp);
                        $contents = (string) stream_get_contents($fp);
                        @flock($fp, LOCK_UN);
                    } else {
                        $contents = (string) file_get_contents($passesFile);
                    }
                    $decoded = json_decode($contents, true);
                    if (is_array($decoded)) {
                        $rawPasses = (isset($decoded['passes']) && is_array($decoded['passes']))
                            ? $decoded['passes']
                            : $decoded;
                    }
                } finally {
                    fclose($fp);
                }
            }
        }

        $summary = [
            'total_passes' => 0,
            'commercial_passes' => 0,
            'eligible_queue' => 0,
            'total_idle_usdc' => 0.0,
            'total_idle_credits' => 0,
            'by_reason' => [
                'unused_idle_pass' => 0,
                'expiring_soon' => 0,
                'low_usage_high_balance' => 0,
                'near_exhaustion' => 0,
            ],
        ];

        $queue = [];

        foreach ($rawPasses as $rawEntry) {
            if (!is_array($rawEntry)) {
                continue;
            }
            $entry = function_exists('grid402_normalize_pass_entry')
                ? grid402_normalize_pass_entry($rawEntry)
                : $rawEntry;

            $summary['total_passes']++;

            $activityClass = function_exists('grid402_pass_activity_class')
                ? grid402_pass_activity_class($entry)
                : ((($entry['mode'] ?? '') === 'sandbox') ? 'sandbox' : 'commercial');

            if (in_array($activityClass, ['sandbox', 'qa'], true)) {
                continue;
            }
            if ($activityClass === 'commercial') {
                $summary['commercial_passes']++;
            }

            $token = trim((string) ($entry['pass_token'] ?? ''));
            if ($token === '') {
                continue;
            }

            $creditsTotal = max(0, (int) ($entry['credits_total'] ?? 0));
            $creditsRemaining = max(0, (int) ($entry['credits_remaining'] ?? 0));
            $usageCount = max(0, (int) ($entry['usage_count'] ?? 0));

            $expiresTs = (int) ($entry['expires_epoch'] ?? 0);
            if ($expiresTs <= 0 && !empty($entry['expires_at'])) {
                $parsedExp = strtotime((string) $entry['expires_at']);
                $expiresTs = ($parsedExp !== false) ? $parsedExp : 0;
            }

            // Ignora passes sem saldo ou já expirados
            if ($creditsRemaining <= 0 || ($expiresTs > 0 && $expiresTs <= $now)) {
                continue;
            }

            $usdcDeposited = 0.0;
            $usdcRaw = trim((string) ($entry['usdc_deposited'] ?? '0'));
            if (preg_match('/^([0-9]+(?:\.[0-9]+)?)/', $usdcRaw, $m) === 1) {
                $usdcDeposited = (float) $m[1];
            }

            $issuedTs = $now;
            if (!empty($entry['issued_at'])) {
                $parsedIssued = strtotime((string) $entry['issued_at']);
                if ($parsedIssued !== false) {
                    $issuedTs = $parsedIssued;
                }
            }

            $lastActivityTs = $issuedTs;
            if (!empty($entry['last_used_at'])) {
                $parsedLastUsed = strtotime((string) $entry['last_used_at']);
                if ($parsedLastUsed !== false) {
                    $lastActivityTs = $parsedLastUsed;
                }
            }

            $daysIdle = max(0, (int) floor(($now - $lastActivityTs) / 86400));
            $daysSinceIssued = max(0, (int) floor(($now - $issuedTs) / 86400));
            $daysUntilExpiry = ($expiresTs > 0)
                ? max(0, (int) ceil(($expiresTs - $now) / 86400))
                : 999;

            $usageRatio = ($creditsTotal > 0)
                ? (($creditsTotal - $creditsRemaining) / $creditsTotal)
                : 1.0;

            $reason = null;
            if ($daysUntilExpiry <= 14) {
                $reason = 'expiring_soon';
            } elseif ($usageCount === 0 && $daysSinceIssued >= 2) {
                $reason = 'unused_idle_pass';
            } elseif ($daysIdle >= 7 && $usageRatio <= 0.25) {
                $reason = 'low_usage_high_balance';
            } elseif ($creditsTotal > 0 && ($creditsRemaining / $creditsTotal) <= 0.15) {
                $reason = 'near_exhaustion';
            }

            if ($reason === null) {
                continue;
            }

            $summary['by_reason'][$reason] = ($summary['by_reason'][$reason] ?? 0) + 1;
            $summary['total_idle_usdc'] = round($summary['total_idle_usdc'] + $usdcDeposited, 4);
            $summary['total_idle_credits'] += $creditsRemaining;

            $queue[] = [
                'pass_token' => $token,
                'tier' => (string) ($entry['tier'] ?? 'starter'),
                'activity_class' => $activityClass,
                'credits_remaining' => $creditsRemaining,
                'credits_total' => $creditsTotal,
                'usdc_deposited' => round($usdcDeposited, 4),
                'days_until_expiry' => $daysUntilExpiry,
                'days_idle' => $daysIdle,
                'usage_count' => $usageCount,
                'reason' => $reason,
                'issued_at' => (string) ($entry['issued_at'] ?? ''),
                'last_used_at' => (string) ($entry['last_used_at'] ?? ''),
                'expires_at' => (string) ($entry['expires_at'] ?? ''),
            ];
        }

        usort($queue, static function (array $a, array $b): int {
            $cmpDays = ((int) $a['days_until_expiry']) <=> ((int) $b['days_until_expiry']);
            if ($cmpDays !== 0) {
                return $cmpDays;
            }
            return ((int) $b['credits_remaining']) <=> ((int) $a['credits_remaining']);
        });

        $summary['eligible_queue'] = count($queue);

        $payload = [
            'generated_at' => gmdate('c', $now),
            'generator' => 'php-cron-v1',
            'summary' => $summary,
            'queue' => $queue,
        ];

        $written = function_exists('grid402_atomic_write')
            ? grid402_atomic_write($queueFile, $payload)
            : (file_put_contents($queueFile, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false);

        return [
            'ok' => $written,
            'passes_file' => $passesFile,
            'queue_file' => $queueFile,
            'payload' => $payload,
        ];
    }
}

if (!defined('GRID402_PASS_REENGAGEMENT_LIB_ONLY')) {
    $isCli = (php_sapi_name() === 'cli');
    $isInternal = !empty($_SERVER['GRID402_INTERNAL_CRON']);
    $isAuthorized = false;

    if (!$isCli && !$isInternal) {
        if (function_exists('grid402_is_default_secret') && grid402_is_default_secret()) {
            http_response_code(503);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'error' => 'CronSecretDefaultForbidden',
                'message' => 'O segredo GRID402_CRON_SECRET e o valor default e foi rejeitado em ambiente de producao.',
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            exit(1);
        }

        $headerAuth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if ($headerAuth === '' && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            $headerAuth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }

        $bearerToken = '';
        if (str_starts_with($headerAuth, 'Bearer ')) {
            $bearerToken = trim(substr($headerAuth, 7));
        }

        if ($bearerToken !== '' && defined('GRID402_CRON_SECRET') && hash_equals(GRID402_CRON_SECRET, $bearerToken)) {
            $isAuthorized = true;
        }
    } else {
        $isAuthorized = true;
    }

    if (!$isAuthorized) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'error' => 'Forbidden',
            'message' => 'Acesso permitido apenas via CLI ou HTTP com Bearer GRID402_CRON_SECRET.',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit(1);
    }

    $res = grid402_build_pass_reengagement_queue();
    if (empty($res['ok'])) {
        if (!$isCli && !$isInternal) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Falha ao gravar pass_reengagement_queue.json'], JSON_UNESCAPED_UNICODE);
        } else {
            fwrite(STDERR, "Falha ao gravar pass_reengagement_queue.json\n");
        }
        exit(1);
    }

    $summary = $res['payload']['summary'];
    if (!$isCli && !$isInternal) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        echo json_encode([
            'status' => 'ok',
            'generated_at' => $res['payload']['generated_at'],
            'summary' => $summary,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit(0);
    }

    echo "=== Grid402 Pass Reengagement Cron (PHP) ===\n";
    echo "Gerado em: " . $res['payload']['generated_at'] . "\n";
    echo "Total analisado: " . (int) $summary['total_passes'] . " | Comerciais: " . (int) $summary['commercial_passes'] . " | Na fila: " . (int) $summary['eligible_queue'] . "\n";
    echo "USDC ocioso: US$ " . number_format((float) $summary['total_idle_usdc'], 4) . " (" . (int) $summary['total_idle_credits'] . " creditos)\n";
    echo "Arquivo salvo: " . $res['queue_file'] . "\n";
}
