<?php
/**
 * Grid402 - Rate Limit Dedicado Zero-PII para Ferramentas Isca SEO (/api/v1/tools/*)
 *
 * Persistencia atomica em JSON + flock(LOCK_EX) com chave HMAC do IP por dia UTC,
 * isolada da cota sandbox da API paga (X-Payment: demo).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once dirname(__DIR__) . '/config.php';
require_once __DIR__ . '/pass.php';

function grid402_tools_rate_limit_file(): string {
    if (defined('GRID402_FILE_TOOLS_RATE_LIMIT')) {
        return GRID402_FILE_TOOLS_RATE_LIMIT;
    }
    $dir = defined('GRID402_PRIVATE_DIR') ? GRID402_PRIVATE_DIR : (dirname(__DIR__) . '/private_data');
    return $dir . '/tools_rate_limit.json';
}

/**
 * Consulta ou consome cota diaria de ferramenta gratuita por IP HMAC (sem gravar IP ou PII em texto claro).
 *
 * @return array{allowed:bool,used:int,limit:int,remaining:int,retry_after:int}
 */
function grid402_tools_rate_limit_check(string $toolName, ?string $clientIp = null, int $dailyLimit = 5, bool $consume = false): array {
    $dailyLimit = max(1, $dailyLimit);
    $ip = trim((string) ($clientIp ?? (function_exists('grid402_get_trusted_client_ip') ? grid402_get_trusted_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'))));
    $todayUtc = gmdate('Y-m-d');
    $ipHmac = substr(hash_hmac('sha256', strtolower($ip), grid402_pass_secret()), 0, 24);
    $bucketKey = preg_replace('/[^a-z0-9_-]/', '', strtolower($toolName)) . ':' . $todayUtc . ':' . $ipHmac;
    $retryAfter = max(60, strtotime('tomorrow 00:00:00 UTC') - time());

    $file = grid402_tools_rate_limit_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return [
            'allowed' => true,
            'used' => 0,
            'limit' => $dailyLimit,
            'remaining' => $dailyLimit,
            'retry_after' => $retryAfter,
        ];
    }

    $allowed = true;
    $used = 0;

    if (flock($fp, LOCK_EX)) {
        $store = grid402_read_locked_json($fp, []);
        $dirty = false;

        // Expurgo leve de chaves de dias anteriores
        $todayNeedle = ':' . $todayUtc . ':';
        foreach (array_keys($store) as $k) {
            if (!str_contains((string) $k, $todayNeedle)) {
                unset($store[$k]);
                $dirty = true;
            }
        }

        $used = max(0, (int) ($store[$bucketKey]['count'] ?? 0));
        if ($used >= $dailyLimit) {
            $allowed = false;
        } elseif ($consume) {
            $used++;
            $store[$bucketKey] = [
                'count' => $used,
                'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ];
            $dirty = true;
        }

        if ($dirty) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($fp);
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);

    return [
        'allowed' => $allowed,
        'used' => $used,
        'limit' => $dailyLimit,
        'remaining' => max(0, $dailyLimit - $used),
        'retry_after' => $retryAfter,
    ];
}
