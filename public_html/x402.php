<?php
/**
 * Grid402 - Módulo de Validação On-Chain do Protocolo x402
 * 
 * Validação de pagamentos em USDC na rede Base Mainnet via JSON-RPC
 * com trava atômica de arquivo (flock) para proteção estrita contra concorrência (TOCTOU).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/facilitator.php';
require_once __DIR__ . '/services/multichain.php';

/**
 * Lista ordenada e saudavel de RPCs da Base Mainnet (V-21).
 * Prioriza RPC customizado (se diferente do default rate-limited e de nos mortos),
 * depois base-rpc.publicnode.com e fallbacks vivos, deixando mainnet.base.org por ultimo.
 *
 * @return string[]
 */
function grid402_base_rpc_urls(): array {
    $urls = [
        'https://base-rpc.publicnode.com',
        'https://1rpc.io/base',
        'https://base.drpc.org',
        'https://mainnet.base.org',
    ];
    $configured = defined('GRID402_BASE_RPC_URL') ? trim((string) GRID402_BASE_RPC_URL) : '';
    if (
        $configured !== ''
        && str_starts_with($configured, 'https://')
        && !in_array(rtrim(strtolower($configured), '/'), ['https://mainnet.base.org', 'https://base.llamarpc.com'], true)
    ) {
        array_unshift($urls, $configured);
    }
    $envCustom = function_exists('grid402_env') ? trim((string) grid402_env('GRID402_RPC_BASE', '')) : '';
    if ($envCustom !== '' && str_starts_with($envCustom, 'https://') && rtrim(strtolower($envCustom), '/') !== 'https://base.llamarpc.com') {
        array_unshift($urls, $envCustom);
    }
    return array_values(array_unique($urls));
}

/**
 * Indica se o fallback de sandbox na testnet Base Sepolia esta explicitamente habilitado.
 * Padrao: false em producao (opt-in via GRID402_ALLOW_SEPOLIA_SANDBOX=true).
 */
function grid402_allow_sepolia_sandbox(): bool {
    if (defined('GRID402_ALLOW_SEPOLIA_SANDBOX')) {
        $v = GRID402_ALLOW_SEPOLIA_SANDBOX;
        if (is_bool($v)) {
            return $v;
        }
        return in_array(strtolower(trim((string) $v)), ['1', 'true', 'yes', 'on'], true);
    }
    $raw = function_exists('grid402_env') ? (string) grid402_env('GRID402_ALLOW_SEPOLIA_SANDBOX', 'false') : 'false';
    return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
}

/**
 * Consulta recibo de transação via JSON-RPC com fallback de nós públicos saudáveis da Base
 */
function grid402_rpc_get_receipt(string $txHash): ?array {
    $rpcUrls = grid402_base_rpc_urls();

    $payload = json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'eth_getTransactionReceipt',
        'params' => [$txHash],
    ]);

    foreach ($rpcUrls as $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_USERAGENT => 'Grid402-x402-Auditor/2.0',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && is_string($response)) {
            $json = @json_decode($response, true);
            // FIX: Use array_key_exists + strict null check to prevent bypass
            // when RPC returns {"result": null} (isset returns false for null,
            // but we also reject false/0/empty to be safe)
            if (is_array($json) && array_key_exists('result', $json) && $json['result'] !== null && $json['result'] !== false && $json['result'] !== 0 && $json['result'] !== '' && $json['result'] !== []) {
                if (is_array($json['result'])) {
                    return $json['result'];
                }
            }
        }
    }

    return null;
}

/**
 * Consulta recibo de transacao na testnet Base Sepolia via JSON-RPC
 */
function grid402_rpc_get_sepolia_receipt(string $txHash): ?array {
    $rpcUrl = defined('GRID402_SEPOLIA_RPC_URL') ? GRID402_SEPOLIA_RPC_URL : 'https://sepolia.base.org';

    $payload = json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'eth_getTransactionReceipt',
        'params' => [$txHash],
    ]);

    $ch = curl_init($rpcUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'Grid402-x402-Sepolia-Auditor/2.0',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && is_string($response)) {
        $json = @json_decode($response, true);
        if (is_array($json) && is_array($json['result'] ?? null) && !empty($json['result'])) {
            return $json['result'];
        }
    }

    return null;
}

/**
 * Consulta timestamp Unix de um bloco na testnet Base Sepolia via eth_getBlockByNumber.
 */
function grid402_rpc_get_sepolia_block_timestamp(string $blockNumberHex): ?int {
    $cleanBlock = strtolower(trim($blockNumberHex));
    if (preg_match('/^0x[0-9a-f]+$/', $cleanBlock) !== 1) {
        return null;
    }
    $rpcUrl = defined('GRID402_SEPOLIA_RPC_URL') ? GRID402_SEPOLIA_RPC_URL : 'https://sepolia.base.org';
    $payload = json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'eth_getBlockByNumber',
        'params' => [$cleanBlock, false],
    ]);

    $ch = curl_init($rpcUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'Grid402-x402-Sepolia-Auditor/2.0',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && is_string($response)) {
        $json = @json_decode($response, true);
        $tsRaw = is_array($json['result'] ?? null) ? ($json['result']['timestamp'] ?? null) : null;
        if (is_string($tsRaw) && preg_match('/^0x[0-9a-fA-F]+$/', $tsRaw) === 1) {
            $ts = (int) hexdec(substr($tsRaw, 2));
            return $ts > 0 ? $ts : null;
        }
        if (is_int($tsRaw) && $tsRaw > 0) {
            return $tsRaw;
        }
    }
    return null;
}

/**
 * Controle defensivo de taxa (Rate Limit) para requisicoes em Modo Sandbox (V-02).
 * Usa trava exclusiva atomica (fopen c+ + flock LOCK_EX) e comportamento estritamente fail-closed.
 * Permite ate 3 requisicoes por dia (janela 24h) por IP por padrao.
 */
function grid402_check_sandbox_rate_limit(string $clientIp): array {
    $file = defined('GRID402_FILE_SANDBOX_RATES') ? GRID402_FILE_SANDBOX_RATES : (dirname(__DIR__) . '/private_data/sandbox_rates.json');
    $maxRequests = defined('GRID402_SANDBOX_RATE_LIMIT') ? GRID402_SANDBOX_RATE_LIMIT : 3;
    $windowSeconds = defined('GRID402_SANDBOX_WINDOW_SECONDS') ? max(1, (int) GRID402_SANDBOX_WINDOW_SECONDS) : 86400;
    $now = time();

    $failClosed = static fn(string $errCode = 'RateLimitStorageUnavailable'): array => [
        'allowed' => false,
        'count' => $maxRequests,
        'remaining' => 0,
        'retry_after' => 60,
        'limit' => $maxRequests,
        'window_seconds' => $windowSeconds,
        'error' => $errCode,
    ];

    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return $failClosed('RateLimitDirUnavailable');
    }

    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return $failClosed('RateLimitFileOpenFailed');
    }

    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return $failClosed('RateLimitLockFailed');
    }

    try {
        if (function_exists('grid402_read_locked_json')) {
            $rates = grid402_read_locked_json($fp, []);
        } else {
            rewind($fp);
            $raw = stream_get_contents($fp);
            $decoded = ($raw !== false && trim($raw) !== '') ? @json_decode($raw, true) : [];
            $rates = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($rates)) {
            $rates = [];
        }

        // Limpeza de IPs expirados fora da janela configurada
        $cleanRates = [];
        foreach ($rates as $ipKey => $data) {
            if (is_array($data) && isset($data['first_request']) && ($now - (int) $data['first_request']) < $windowSeconds) {
                $cleanRates[$ipKey] = $data;
            }
        }

        // Pseudonimizacao criptografica do IP via HMAC-SHA256 (LGPD Art. 6º, III e GDPR Art. 5(1)(c))
        $ipSecret = function_exists('grid402_ip_hash_secret') ? grid402_ip_hash_secret('grid402_ip_salt') : (defined('GRID402_CRON_SECRET') ? GRID402_CRON_SECRET : 'grid402_ip_salt');
        $ipHashKey = 'ip_' . substr(hash_hmac('sha256', trim($clientIp), $ipSecret), 0, 24);

        $ipData = $cleanRates[$ipHashKey] ?? [
            'count' => 0,
            'first_request' => $now,
            'last_request' => $now,
        ];
        $currentCount = (int) ($ipData['count'] ?? 0);
        $firstReq = (int) ($ipData['first_request'] ?? $now);

        if ($currentCount >= $maxRequests) {
            $retryAfter = max(1, $windowSeconds - ($now - $firstReq));
            return [
                'allowed' => false,
                'count' => $currentCount,
                'remaining' => 0,
                'retry_after' => $retryAfter,
                'limit' => $maxRequests,
                'window_seconds' => $windowSeconds,
            ];
        }

        $ipData['count'] = $currentCount + 1;
        $ipData['first_request'] = $firstReq;
        $ipData['last_request'] = $now;
        $cleanRates[$ipHashKey] = $ipData;

        $encoded = json_encode($cleanRates, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            return $failClosed('RateLimitEncodeFailed');
        }
        if (!ftruncate($fp, 0) || !rewind($fp)) {
            return $failClosed('RateLimitTruncateFailed');
        }
        $written = fwrite($fp, $encoded);
        if ($written === false || $written !== strlen($encoded) || !fflush($fp)) {
            return $failClosed('RateLimitWriteFailed');
        }

        return [
            'allowed' => true,
            'count' => $ipData['count'],
            'remaining' => max(0, $maxRequests - $ipData['count']),
            'retry_after' => 0,
            'limit' => $maxRequests,
            'window_seconds' => $windowSeconds,
        ];
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/**
 * Normaliza chave de trava de transacao preservando case Base58 em assinaturas Solana.
 */
function grid402_normalize_tx_lock_key(string $txHash): string {
    $trimmed = trim($txHash);
    if ($trimmed === '') {
        return '';
    }
    if (preg_match('/^solana:(.+)$/i', $trimmed, $m) === 1) {
        return 'solana:' . trim($m[1]);
    }
    if (preg_match('/^[1-9A-HJ-NP-Za-km-z]{64,96}$/', $trimmed) === 1) {
        return $trimmed;
    }
    return strtolower($trimmed);
}

/**
 * Adquire trava atômica exclusiva (flock) e reserva a transação contra condições de corrida (TOCTOU)
 */
function grid402_claim_transaction_lock(string $txHash): bool {
    $file = GRID402_FILE_USED_TXS;
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $fp = fopen($file, 'c+');
    if (!$fp) {
        return false;
    }

    $acquired = false;
    if (flock($fp, LOCK_EX)) {
        $read = grid402_read_locked_json_strict($fp, []);
        if (empty($read['ok'])) {
            flock($fp, LOCK_UN);
            fclose($fp);
            return false;
        }
        $txs = $read['data'];

        $lockKey = grid402_normalize_tx_lock_key($txHash);

        if ($lockKey === '' || isset($txs[$lockKey])) {
            // Já utilizada por outra requisição (Replay Attack bloqueado)
            $acquired = false;
        } else {
            // Reserva atômica imediata
            $now = time();
            $txs[$lockKey] = $now;

            // Auto-limpeza de registros com mais de 7 dias (604800 segundos)
            $cleaned = [];
            foreach ($txs as $h => $ts) {
                if (($now - (int)$ts) <= 604800) {
                    $cleaned[$h] = $ts;
                }
            }

            $acquired = grid402_write_locked_json($fp, $cleaned);
        }

        flock($fp, LOCK_UN);
    }

    fclose($fp);
    return $acquired;
}

/**
 * Libera a reserva da transação se a verificação on-chain falhar
 */
function grid402_release_transaction_lock(string $txHash): void {
    $file = GRID402_FILE_USED_TXS;
    if (!file_exists($file)) {
        return;
    }

    $fp = fopen($file, 'c+');
    if (!$fp) {
        return;
    }

    if (flock($fp, LOCK_EX)) {
        $read = grid402_read_locked_json_strict($fp, []);
        if (empty($read['ok'])) {
            flock($fp, LOCK_UN);
            fclose($fp);
            return;
        }
        $txs = $read['data'];

        $lockKey = grid402_normalize_tx_lock_key($txHash);
        if ($lockKey !== '' && isset($txs[$lockKey])) {
            unset($txs[$lockKey]);
            grid402_write_locked_json($fp, $txs);
        }

        flock($fp, LOCK_UN);
    }

    fclose($fp);
}

/**
 * Obtém o array de transações utilizadas armazenadas
 */
function grid402_get_used_transactions(): array {
    $file = GRID402_FILE_USED_TXS;
    if (!file_exists($file)) {
        return [];
    }
    $content = @file_get_contents($file);
    if (!$content) {
        return [];
    }
    return @json_decode($content, true) ?: [];
}

/**
 * Escrita atômica em arquivo via arquivo temporário e rename
 */
if (!function_exists('grid402_atomic_write')) {
    function grid402_atomic_write(string $filePath, mixed $data): bool {
        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $content = is_array($data) ? (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : (string)$data;
        $tmp = $filePath . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (file_put_contents($tmp, $content, LOCK_EX) === false) {
            return false;
        }
        return @rename($tmp, $filePath);
    }
}

/**
 * Marca uma transação como utilizada manualmente (usado em testes ou bootstrap)
 */
function grid402_mark_transaction_used(string $txHash): bool {
    return grid402_claim_transaction_lock($txHash);
}

/**
 * Validação completa on-chain do pagamento x402 com proteção atômica
 * 
 * Retorna array ['valid' => bool, 'reason' => string, 'code' => int]
 */
function grid402_validate_payment(
    string $txHash,
    ?int $requiredRawUnits = null,
    ?string $clientIp = null,
    ?string $endpointId = null,
    ?string $paymentNetwork = null,
    bool $deferSettle = false,
    ?string $resourceUrlOverride = null
): array {
    if (function_exists('grid402_normalize_payment_proof_header')) {
        $txHash = grid402_normalize_payment_proof_header($txHash);
    }
    // Payload x402 padrao (base64) e sensivel a maiusculas: classifica antes de normalizar
    if (grid402_classify_payment_proof($txHash) === 'x402_payload') {
        $overrideTrim = ($resourceUrlOverride !== null) ? trim($resourceUrlOverride) : '';
        $canonicalBase = defined('GRID402_CANONICAL_DOMAIN') ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
        if ($overrideTrim !== '') {
            $resourceUrl = preg_match('#^https?://#i', $overrideTrim)
                ? $overrideTrim
                : ($canonicalBase . '/' . ltrim($overrideTrim, '/'));
        } else {
            $resourceUrl = isset($_SERVER['REQUEST_URI']) ? trim((string) $_SERVER['REQUEST_URI']) : '';
            $epClean = ($endpointId !== null) ? strtolower(trim($endpointId)) : '';
            if (
                $epClean !== ''
                && ($resourceUrl === '' || str_starts_with($resourceUrl, '/mcp') || !preg_match('#/api/v1/[a-z0-9-]+#i', $resourceUrl))
            ) {
                $resourceUrl = $canonicalBase . '/api/v1/' . $epClean;
            } elseif ($resourceUrl !== '' && !preg_match('#^https?://#i', $resourceUrl)) {
                $resourceUrl = $canonicalBase . '/' . ltrim($resourceUrl, '/');
            }
        }
        return $deferSettle
            ? grid402_verify_exact_payment(trim($txHash), $requiredRawUnits ?? GRID402_USDC_REQUIRED_RAW, $resourceUrl)
            : grid402_validate_exact_payment(trim($txHash), $requiredRawUnits ?? GRID402_USDC_REQUIRED_RAW, $resourceUrl);
    }

    $rawProof = trim($txHash);
    $txHash = strtolower($rawProof);
    $clientIp = $clientIp ?? (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

    // 0. Verificacao instantanea de Passe de Sessao Pre-pago (pass_g402_...)
    if (str_starts_with($txHash, 'pass_g402_')) {
        require_once __DIR__ . '/services/pass.php';
        return grid402_consume_session_pass($txHash, $requiredRawUnits ?? GRID402_USDC_REQUIRED_RAW, $endpointId);
    }

    // 1. Verificacao de Modo Sandbox simulado via cabecalho ('demo' ou 'sandbox')
    if ($txHash === 'demo' || $txHash === 'sandbox') {
        $rate = grid402_check_sandbox_rate_limit($clientIp);
        if (!$rate['allowed']) {
            $periodLabel = (($rate['window_seconds'] ?? 86400) >= 86400) ? 'per day' : 'per hour';
            $solanaOn429 = function_exists('grid402_is_solana_public_enabled') && grid402_is_solana_public_enabled();
            $chains429 = $solanaOn429 ? 'Base/Polygon/Arbitrum/Solana' : 'Base/Polygon/Arbitrum';
            return [
                'valid' => false,
                'sandbox' => true,
                'category' => 'sandbox_rate_limited',
                'reason' => "Free sandbox quota of {$rate['limit']} requests {$periodLabel} reached for this IP. Continue immediately with x402 v2 USDC ({$chains429}), a prepaid Session Pass (from $5 USD Card / Apple Pay via Stripe, R$ 4.90 Pix, or $2.00 USDC, <15ms) at https://grid402.online/pass, or RapidAPI (USD Credit Card).",
                'code' => 429,
                'retry_after' => $rate['retry_after'],
                'remaining' => 0,
                'upgrade_url' => 'https://grid402.online/pass',
                'stripe_usd_url' => 'https://grid402.online/pass?tier=starter_usd&lang=en',
                'quick_pix_pass_url' => 'https://grid402.online/pass?tier=micro&method=pix&ref=sandbox429',
                'quick_pix_price_brl' => 4.90,
            ];
        }

        return [
            'valid' => true,
            'sandbox' => true,
            'source' => 'sandbox',
            'reason' => 'Modo Sandbox autenticado com sucesso via cabecalho de simulacao.',
            'code' => 200,
            'remaining' => $rate['remaining'],
            'limit' => $rate['limit'],
            'window_seconds' => $rate['window_seconds'] ?? 86400,
        ];
    }

    // 1.5. Resolucao Multi-Chain (Arbitrum, Polygon, Optimism, Ethereum, Solana ou Base)
    $headerNet = $paymentNetwork ?? (string) ($_SERVER['HTTP_X_PAYMENT_NETWORK'] ?? '');
    $parsedNet = grid402_parse_network_proof($rawProof, $headerNet !== '' ? $headerNet : null);

    if ($parsedNet['invalid_network'] !== null) {
        return [
            'valid' => false,
            'error' => 'UnsupportedNetwork',
            'reason' => "Rede de pagamento nao suportada: {$parsedNet['invalid_network']}. Redes aceitas: base, arbitrum, polygon, optimism, ethereum, solana.",
            'category' => 'invalid_proof',
            'code' => 400,
        ];
    }

    if ($parsedNet['network'] !== 'base') {
        $mcResult = grid402_verify_multichain_usdc_tx(
            $parsedNet['network'],
            $parsedNet['tx_hash'],
            $requiredRawUnits ?? GRID402_USDC_REQUIRED_RAW
        );
        if (empty($mcResult['valid'])) {
            $mcErr = (string) ($mcResult['error'] ?? 'MultiChainVerificationFailed');
            $mcCat = match ($mcErr) {
                'TransactionAlreadyUsed' => 'replay',
                'TransactionExpired' => 'tx_expired',
                default => 'payment_rejected',
            };
            return [
                'valid' => false,
                'error' => $mcErr,
                'reason' => (string) ($mcResult['message'] ?? 'Falha na validacao multi-chain do pagamento.'),
                'category' => $mcCat,
                'code' => (int) ($mcResult['code'] ?? 403),
                'network' => $parsedNet['network'],
            ];
        }
        return [
            'valid' => true,
            'sandbox' => false,
            'source' => (string) ($mcResult['source'] ?? ('multichain_' . $parsedNet['network'])),
            'payer' => (string) ($mcResult['payer'] ?? ''),
            'network' => $parsedNet['network'],
            'chain_id' => $mcResult['chain_id'] ?? null,
            'raw_amount' => (int) ($mcResult['raw_amount'] ?? 0),
            'settlement_tx' => (string) ($mcResult['tx_hash'] ?? $parsedNet['tx_hash']),
            'lock_key' => (string) ($mcResult['lock_key'] ?? $parsedNet['lock_key']),
            'explorer_url' => (string) ($mcResult['explorer_url'] ?? ''),
            'block_timestamp' => $mcResult['block_timestamp'] ?? null,
            'reason' => "Pagamento USDC verificado com sucesso na rede {$parsedNet['network']}.",
            'code' => 200,
        ];
    }

    $txHash = $parsedNet['tx_hash'];

    // 2. Validacao do formato (0x + 64 hex)
    if (preg_match('/^0x[a-f0-9]{40}$/', $txHash) === 1) {
        return [
            'valid' => false,
            'reason' => 'Invalid payment proof: received a 40-hex EVM wallet address instead of a 64-hex USDC txHash or signed x402 payload. Accepted formats: "PAYMENT-SIGNATURE: <base64 x402 v2 payload>", "X-Payment: 0x<64 hex>" (txHash), "X-Payment: pass_g402_..." (Session Pass), or "X-Payment: demo" (sandbox). Guide: /llms.txt',
            'category' => 'invalid_proof',
            'code' => 400,
        ];
    }
    if (!preg_match('/^0x[a-f0-9]{64}$/', $txHash)) {
        return [
            'valid' => false,
            'reason' => 'Prova de pagamento invalida. Formatos aceitos: "X-Payment: 0x<64 hex>" (hash de transacao USDC na Base), "X-Payment: pass_g402_..." (Session Pass), "X-Payment: demo" (sandbox) ou payload x402 padrao em base64 (PAYMENT-SIGNATURE). Guia: /llms.txt',
            'category' => 'invalid_proof',
            'code' => 400,
        ];
    }

    // 3. Trava atomica anti-replay contra condicoes de corrida (TOCTOU)
    if (!grid402_claim_transaction_lock($txHash)) {
        return [
            'valid' => false,
            'reason' => 'Replay attack detectado: este hash de transacao ja foi liquidado anteriormente.',
            'category' => 'replay',
            'code' => 403,
        ];
    }

    $transferTopic = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';
    $walletLower = strtolower(trim((string) GRID402_WALLET_ADDRESS));
    if (preg_match('/^0x[a-f0-9]{40}$/', $walletLower) !== 1 || $walletLower === '0x0000000000000000000000000000000000000000') {
        grid402_release_transaction_lock($txHash);
        return [
            'valid' => false,
            'error' => 'InvalidRecipientWallet',
            'reason' => 'Carteira recebedora configurada de forma invalida no servidor.',
            'code' => 503,
        ];
    }
    $targetWallet = substr($walletLower, 2); // sem 0x
    $requiredAmount = $requiredRawUnits ?? GRID402_USDC_REQUIRED_RAW;
    $displayAmount = ($requiredRawUnits !== null) ? number_format($requiredRawUnits / 1e6, 4) : GRID402_PRICE_DISPLAY;

    // 4. Auditoria on-chain no RPC da Base Mainnet
    $receipt = grid402_rpc_get_receipt($txHash);
    if ($receipt === null) {
        // Fallback endurecido na testnet Base Sepolia (somente se opt-in GRID402_ALLOW_SEPOLIA_SANDBOX=true)
        if (grid402_allow_sepolia_sandbox()) {
            $sepoliaReceipt = grid402_rpc_get_sepolia_receipt($txHash);
            if ($sepoliaReceipt !== null && strtolower((string) ($sepoliaReceipt['status'] ?? '')) === '0x1') {
                $sepoliaUsdcContract = strtolower(defined('GRID402_SEPOLIA_USDC_CONTRACT') ? (string) GRID402_SEPOLIA_USDC_CONTRACT : '0x036cbd53842c5426634e7929541ec2318f3dcf7e');
                $sepoliaValidTransfer = false;
                foreach ((array) ($sepoliaReceipt['logs'] ?? []) as $sLog) {
                    if (!is_array($sLog)) {
                        continue;
                    }
                    if (strtolower((string) ($sLog['address'] ?? '')) !== $sepoliaUsdcContract) {
                        continue;
                    }
                    $sTopics = is_array($sLog['topics'] ?? null) ? $sLog['topics'] : [];
                    if (count($sTopics) < 3 || strtolower((string) $sTopics[0]) !== $transferTopic) {
                        continue;
                    }
                    $sRecipient = substr(strtolower((string) $sTopics[2]), -40);
                    if ($sRecipient !== $targetWallet) {
                        continue;
                    }
                    $sAmtDec = function_exists('grid402_parse_erc20_amount_dec')
                        ? grid402_parse_erc20_amount_dec((string) ($sLog['data'] ?? '0x0'))
                        : null;
                    if ($sAmtDec !== null && strlen($sAmtDec) <= 15 && grid402_dec_cmp($sAmtDec, (string) $requiredAmount) >= 0) {
                        $sepoliaValidTransfer = true;
                        break;
                    }
                }

                if ($sepoliaValidTransfer) {
                    $sepBlockTs = grid402_extract_receipt_timestamp($sepoliaReceipt);
                    if ($sepBlockTs === null && isset($sepoliaReceipt['blockNumber']) && is_string($sepoliaReceipt['blockNumber'])) {
                        $sepBlockTs = grid402_rpc_get_sepolia_block_timestamp($sepoliaReceipt['blockNumber']);
                    }
                    $sepAge = grid402_validate_tx_block_timestamp($sepBlockTs, 'Base Sepolia');
                    if (empty($sepAge['valid'])) {
                        grid402_release_transaction_lock($txHash);
                        return [
                            'valid' => false,
                            'error' => 'TransactionExpired',
                            'category' => 'tx_expired',
                            'reason' => (string) ($sepAge['message'] ?? 'Transacao expirada na Base Sepolia.'),
                            'code' => 403,
                        ];
                    }

                    $rate = grid402_check_sandbox_rate_limit($clientIp);
                    if (!$rate['allowed']) {
                        grid402_release_transaction_lock($txHash);
                        return [
                            'valid' => false,
                            'sandbox' => true,
                            'category' => 'sandbox_rate_limited',
                            'reason' => "Free sandbox quota of {$rate['limit']} requests reached for this IP. Upgrade to production via x402 v2 USDC payment or Session Pass at https://grid402.online/pass.",
                            'code' => 429,
                            'retry_after' => $rate['retry_after'],
                            'remaining' => 0,
                            'upgrade_url' => 'https://grid402.online/pass',
                        ];
                    }

                    return [
                        'valid' => true,
                        'sandbox' => true,
                        'source' => 'sandbox',
                        'payer' => strtolower((string) ($sepoliaReceipt['from'] ?? '')),
                        'network' => 'Base Sepolia',
                        'chain_id' => 84532,
                        'reason' => 'Transacao USDC validada com sucesso na testnet Base Sepolia (Modo Sandbox).',
                        'code' => 200,
                        'remaining' => $rate['remaining'],
                        'limit' => $rate['limit'],
                    ];
                }
            }
        }

        grid402_release_transaction_lock($txHash);
        return [
            'valid' => false,
            'reason' => 'Transacao nao encontrada ou ainda nao confirmada na rede Base Mainnet. Tente novamente em alguns segundos.',
            'code' => 402,
        ];
    }

    // 5. Verificacao de status na Mainnet (0x1 = Sucesso)
    if (strtolower((string) ($receipt['status'] ?? '')) !== '0x1') {
        grid402_release_transaction_lock($txHash);
        return [
            'valid' => false,
            'reason' => 'A transacao falhou na blockchain da Base (status de execucao diferente de 0x1).',
            'code' => 402,
        ];
    }

    // 6. Auditoria do evento ERC-20 Transfer (USDC)
    $usdcContract = GRID402_USDC_CONTRACT;

    $validTransferFound = false;
    $matchedRawAmount = 0;
    $logs = $receipt['logs'] ?? [];

    foreach ($logs as $log) {
        $contract = strtolower((string)($log['address'] ?? ''));
        $topics = $log['topics'] ?? [];

        if ($contract !== $usdcContract) {
            continue;
        }

        if (count($topics) < 3 || strtolower((string)$topics[0]) !== $transferTopic) {
            continue;
        }

        // Topico 2 = Destinatario (padded 32 bytes)
        $recipientTopic = strtolower((string)$topics[2]);
        $recipientAddress = substr($recipientTopic, -40);

        if ($recipientAddress !== $targetWallet) {
            continue;
        }

        // Dados = Quantidade uint256 exata em decimal (evita overflow de hexdec/(int))
        $amtDec = function_exists('grid402_parse_erc20_amount_dec')
            ? grid402_parse_erc20_amount_dec((string) ($log['data'] ?? '0x0'))
            : null;
        if ($amtDec === null || strlen($amtDec) > 15) {
            continue;
        }
        $rawAmount = (int) $amtDec;

        if (grid402_dec_cmp($amtDec, (string) $requiredAmount) >= 0) {
            $validTransferFound = true;
            $matchedRawAmount = $rawAmount;
            break;
        }
    }

    if (!$validTransferFound) {
        grid402_release_transaction_lock($txHash);
        return [
            'valid' => false,
            'reason' => 'Nenhuma transferencia de USDC valida para a carteira do oraculo com valor minimo de ' . $displayAmount . ' USDC foi identificada nesta transacao.',
            'code' => 402,
        ];
    }

    // 7. Validacao obrigatoria de idade maxima do bloco (V-04): fecha replay ilimitado apos 7 dias em used_txs.json
    $blockTimestamp = grid402_extract_receipt_timestamp($receipt);
    if ($blockTimestamp === null && isset($receipt['blockNumber']) && is_string($receipt['blockNumber'])) {
        $blockTimestamp = grid402_rpc_get_evm_block_timestamp('base', $receipt['blockNumber']);
    }
    $ageCheck = grid402_validate_tx_block_timestamp($blockTimestamp, 'Base Mainnet');
    if (empty($ageCheck['valid'])) {
        grid402_release_transaction_lock($txHash);
        return [
            'valid' => false,
            'error' => 'TransactionExpired',
            'category' => 'tx_expired',
            'reason' => (string) ($ageCheck['message'] ?? 'Transacao expirada na Base Mainnet.'),
            'code' => 403,
        ];
    }

    // Pagamento confirmado e trava retida com sucesso!
    return [
        'payer' => strtolower((string)($receipt['from'] ?? '')),
        'valid' => true,
        'sandbox' => false,
        'source' => 'tx_hash',
        'settlement_tx' => $txHash,
        'lock_key' => $txHash,
        'raw_amount' => $matchedRawAmount ?: $requiredAmount,
        'block_timestamp' => $blockTimestamp,
        'reason' => 'Pagamento x402 validado com sucesso na Base Mainnet.',
        'code' => 200,
    ];
}

/**
 * Indica se a oferta opcional Polygon CAUD Permit2 esta habilitada em accepts[] (opt-in; padrao false).
 */
if (!function_exists('grid402_is_polygon_caud_enabled')) {
    function grid402_is_polygon_caud_enabled(): bool {
        if (defined('GRID402_POLYGON_CAUD_ENABLED')) {
            $v = GRID402_POLYGON_CAUD_ENABLED;
            if (is_bool($v)) {
                return $v;
            }
            return in_array(strtolower(trim((string) $v)), ['1', 'true', 'yes', 'on'], true);
        }
        $envVal = function_exists('grid402_env')
            ? (string) grid402_env('GRID402_POLYGON_CAUD_ENABLED', '')
            : (string) (getenv('GRID402_POLYGON_CAUD_ENABLED') ?: '');
        return in_array(strtolower(trim($envVal)), ['1', 'true', 'yes', 'on'], true);
    }
}

/**
 * Indica se a liquidacao opcional Incentiv Mainnet (incentiv-eoa-tx) esta habilitada (opt-in; padrao false).
 */
if (!function_exists('grid402_is_incentiv_x402_enabled')) {
    function grid402_is_incentiv_x402_enabled(): bool {
        if (defined('GRID402_INCENTIV_X402_ENABLED')) {
            $v = GRID402_INCENTIV_X402_ENABLED;
            if (is_bool($v)) {
                return $v;
            }
            return in_array(strtolower(trim((string) $v)), ['1', 'true', 'yes', 'on'], true);
        }
        $envVal = function_exists('grid402_env')
            ? (string) grid402_env('GRID402_INCENTIV_X402_ENABLED', '')
            : (string) (getenv('GRID402_INCENTIV_X402_ENABLED') ?: '');
        return in_array(strtolower(trim($envVal)), ['1', 'true', 'yes', 'on'], true);
    }
}

/**
 * Indica se a oferta "incentiv-eoa-tx" deve ser anunciada no header PAYMENT-REQUIRED accepts[].
 * Fica oculta por padrao mesmo com Incentiv habilitado porque o validador OpenAPI oficial do
 * Coinbase CDP Bazaar rejeita schemes fora de ["exact","upto","batch-settlement","auth-capture","clearing"].
 * Pode ser habilitada explicitamente via GRID402_INCENTIV_ADVERTISE_402=true ou ?network=incentiv.
 */
if (!function_exists('grid402_is_incentiv_402_offer_enabled')) {
    function grid402_is_incentiv_402_offer_enabled(): bool {
        if (!grid402_is_incentiv_x402_enabled()) {
            return false;
        }
        $reqNet = strtolower(trim((string) ($_GET['network'] ?? '')));
        if (in_array($reqNet, ['incentiv', 'eip155:24101'], true)) {
            return true;
        }
        $reqHdr = strtolower(trim((string) ($_SERVER['HTTP_X_GRID402_OFFER_INCENTIV'] ?? '')));
        if (in_array($reqHdr, ['1', 'true', 'yes'], true)) {
            return true;
        }
        if (defined('GRID402_INCENTIV_ADVERTISE_402')) {
            $v = GRID402_INCENTIV_ADVERTISE_402;
            return is_bool($v) ? $v : in_array(strtolower(trim((string) $v)), ['1', 'true', 'yes', 'on'], true);
        }
        $envVal = function_exists('grid402_env')
            ? (string) grid402_env('GRID402_INCENTIV_ADVERTISE_402', '')
            : (string) (getenv('GRID402_INCENTIV_ADVERTISE_402') ?: '');
        return in_array(strtolower(trim($envVal)), ['1', 'true', 'yes', 'on'], true);
    }
}

/**
 * Monta a lista `accepts` padrão do fluxo x402 exact (usada no desafio 402 e na rejeição).
 * Em produção (Base Mainnet), expõe as redes gasless saudáveis do PayAI Facilitator:
 * Base (eip155:8453), Polygon (eip155:137), Arbitrum (eip155:42161) e, quando habilitada via
 * GRID402_SOLANA_X402_ENABLED=true, Solana (solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp).
 */
function grid402_build_accepts(int $priceRawUnits, ?string $serviceName = null): array {
    $amountStr = (string) $priceRawUnits;
    if (GRID402_X402_NETWORK === 'base-sepolia') {
        return [[
            'scheme' => 'exact',
            'network' => GRID402_X402_NETWORK_V2,
            'asset' => GRID402_X402_USDC_CONTRACT,
            'amount' => $amountStr,
            'payTo' => GRID402_WALLET_ADDRESS,
            'maxTimeoutSeconds' => 300,
            'extra' => [
                'name' => GRID402_X402_TOKEN_NAME,
                'version' => GRID402_X402_TOKEN_VERSION,
            ],
        ]];
    }

    $accepts = [
        [
            'scheme' => 'exact',
            'network' => 'eip155:8453',
            'asset' => GRID402_X402_USDC_CONTRACT,
            'amount' => $amountStr,
            'payTo' => GRID402_WALLET_ADDRESS,
            'maxTimeoutSeconds' => 300,
            'extra' => [
                'name' => GRID402_X402_TOKEN_NAME,
                'version' => GRID402_X402_TOKEN_VERSION,
            ],
        ],
        [
            'scheme' => 'exact',
            'network' => 'eip155:137',
            'asset' => '0x3c499c542cef5e3811e1192ce70d8cc03d5c3359',
            'amount' => $amountStr,
            'payTo' => GRID402_WALLET_ADDRESS,
            'maxTimeoutSeconds' => 300,
            'extra' => [
                'name' => 'USD Coin',
                'version' => '2',
            ],
        ],
        [
            'scheme' => 'exact',
            'network' => 'eip155:42161',
            'asset' => '0xaf88d065e77c8cc2239327c5edb3a432268e5831',
            'amount' => $amountStr,
            'payTo' => GRID402_WALLET_ADDRESS,
            'maxTimeoutSeconds' => 300,
            'extra' => [
                'name' => 'USD Coin',
                'version' => '2',
            ],
        ],
    ];

    if (function_exists('grid402_is_solana_x402_enabled') && grid402_is_solana_x402_enabled()) {
        $solWallet = defined('GRID402_SOLANA_WALLET_ADDRESS') ? (string) GRID402_SOLANA_WALLET_ADDRESS : 'CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C';
        $solMint = defined('GRID402_SOLANA_USDC_MINT') ? (string) GRID402_SOLANA_USDC_MINT : 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';
        $solFeePayer = defined('GRID402_PAYAI_SOLANA_FEE_PAYER') ? (string) GRID402_PAYAI_SOLANA_FEE_PAYER : 'CjNFTjvBhbJJd2B5ePPMHRLx1ELZpa8dwQgGL727eKww';
        $accepts[] = [
            'scheme' => 'exact',
            'network' => 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp',
            'asset' => $solMint,
            'amount' => $amountStr,
            'payTo' => $solWallet,
            'maxTimeoutSeconds' => 300,
            'extra' => [
                'feePayer' => $solFeePayer,
            ],
        ];
    }

    if (grid402_is_polygon_caud_enabled()) {
        $caudAmount = (string) ($priceRawUnits * 150);
        $accepts[] = [
            'scheme' => 'exact',
            'network' => 'eip155:137',
            'asset' => '0xB1EF313E3119e13f827E14D7c90E03180ac828ed',
            'amount' => $caudAmount,
            'payTo' => GRID402_WALLET_ADDRESS,
            'maxTimeoutSeconds' => 120,
            'extra' => [
                'assetTransferMethod' => 'permit2',
                'name' => 'Cloud AUD',
                'decimals' => 8,
            ],
        ];
    }

    // Oferta Incentiv Mainnet (eip155:24101, scheme incentiv-eoa-tx): anunciada em accepts[] apenas
    // sob opt-in explicito de descoberta (GRID402_INCENTIV_ADVERTISE_402=true ou ?network=incentiv),
    // preservando 100% de conformidade OpenAPI no Coinbase CDP Bazaar mesmo quando Incentiv esta ativo para liquidação.
    $incentivSvcNorm = strtolower(trim((string) $serviceName));
    if (grid402_is_incentiv_402_offer_enabled() && !in_array($incentivSvcNorm, ['pass', 'pass-emitir'], true)) {
        $accepts[] = [
            'scheme' => 'incentiv-eoa-tx',
            'network' => 'eip155:24101',
            'asset' => '0x16e43840d8D79896A389a3De85aB0B0210C05685',
            'amount' => $amountStr,
            'payTo' => GRID402_WALLET_ADDRESS,
            'maxTimeoutSeconds' => 300,
            'extra' => (object) [],
        ];
    }

    return $accepts;
}

/**
 * Metadados semanticos canonicos em ingles para descoberta no x402 Bazaar (resource.description, tags e output.example real).
 * Garante alto match semantico para agentes autonomos globais em vez de textos genericos ou teasers travados.
 */
function grid402_bazaar_service_metadata(?string $serviceName): array {
    $slug = strtolower(trim((string) $serviceName));
    $oracleProofSample = [
        'oracle_address' => defined('GRID402_ORACLE_WALLET') ? GRID402_ORACLE_WALLET : '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90',
        'timestamp' => 1796000000,
        'data_hash' => '0x...',
        'signature' => '0x...',
        'algorithm' => 'secp256k1-sha256',
        'sandbox' => false,
    ];

    $catalog = [
        'ofac' => [
            'description' => 'Screen multi-asset crypto addresses (EVM, Solana, Bitcoin, Tron) and legal entities against US OFAC SDN, UN, EU FSFi, UK OFSI, and Australia DFAT Consolidated List (entities only, CC BY 4.0) with Base AML and ECDSA proof.',
            'tags' => ['ofac', 'dfat', 'australia', 'sanctions', 'aml', 'compliance', 'kyb', 'base', 'x402'],
            'output_example' => ['target' => '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90', 'sanctioned' => false, 'risk_level' => 'LOW', 'lists_checked' => ['US Treasury OFAC SDN', 'UN Security Council Consolidated', 'EU FSFi', 'UK OFSI', 'Australia DFAT Consolidated List (Entities Only)'], '_oracle_proof' => $oracleProofSample],
        ],
        'abn' => [
            'description' => 'Australian corporate ABN and ACN lookup via official ASIC Company Register on data.gov.au (CC BY 3.0 AU, corporate entities only; GST status planned for v2) with check-digit validation and ECDSA proof.',
            'tags' => ['abn', 'acn', 'asic', 'australia', 'company-register', 'kyb', 'gst', 'x402'],
            'output_example' => ['found' => true, 'entity' => ['abn' => '53004085616', 'acn' => '004085616', 'company_name' => 'B P AUSTRALIA PTY LTD', 'status' => 'REGD'], 'gst_available' => false, '_oracle_proof' => $oracleProofSample],
        ],
        'dossier' => [
            'description' => 'Full 360-degree Brazil KYB corporate dossier (Receita Federal CNPJ, Simples Nacional/MEI, CGU CEIS/CNEP sanctions) with deterministic AI verdict (APPROVED, FLAGGED, REJECTED) and ECDSA proof.',
            'tags' => ['kyb', 'cnpj', 'compliance', 'brazil', 'sanctions', 'due-diligence', 'x402'],
            'output_example' => ['cnpj' => '00000000000191', 'legal_name' => 'BANCO DO BRASIL SA', 'verdict' => 'APPROVED', 'compliance_score' => 100, '_oracle_proof' => $oracleProofSample],
        ],
        'kyb-audit' => [
            'description' => 'Global corporate KYB audit combining Brazil Receita Federal CNPJ, US OFAC/UN sanctions screening and GLEIF ISO 17442 LEI verification in a single signed call.',
            'tags' => ['kyb', 'compliance', 'ofac', 'lei', 'cnpj', 'due-diligence', 'x402'],
            'output_example' => ['cnpj' => '00000000000191', 'risk_score' => 98, 'ofac_clear' => true, 'lei_verified' => true, '_oracle_proof' => $oracleProofSample],
        ],
        'compliance' => [
            'description' => 'Brazil corporate Compliance 360 risk score (0-100) cross-checking Receita Federal registration status, CGU CEIS/CNEP sanctions and tax profile.',
            'tags' => ['compliance', 'kyb', 'cnpj', 'risk-score', 'brazil', 'x402'],
            'output_example' => ['cnpj' => '00000000000191', 'compliance_score' => 100, 'status' => 'APPROVED', 'sanctions_count' => 0, '_oracle_proof' => $oracleProofSample],
        ],
        'extract' => [
            'description' => 'Transient SSRF-hardened web URL to clean LLM-ready Markdown extractor respecting robots.txt, X-Robots-Tag, Content-Signal, and paywall blocks.',
            'tags' => ['web-scraping', 'markdown', 'rag', 'llm', 'extractor', 'x402'],
            'output_example' => ['url' => 'https://example.com', 'title' => 'Example Domain', 'markdown' => '# Example Domain...', 'transient_only' => true, 'cached' => false, '_oracle_proof' => $oracleProofSample],
        ],
        'email-verify' => [
            'description' => 'Zero-PII B2B email deliverability and risk audit checking RFC syntax, authoritative DNS MX, SPF, DMARC, disposable domains and role-based addresses with 0-100 score.',
            'tags' => ['email-verification', 'b2b', 'deliverability', 'dns', 'anti-fraud', 'x402'],
            'output_example' => ['deliverable' => true, 'score' => 95, 'mx_valid' => true, 'spf_present' => true, 'dmarc_present' => true, 'disposable' => false, '_oracle_proof' => $oracleProofSample],
        ],
        'x402-guard' => [
            'description' => 'Stateless non-custodial pre-payment inspection of HTTP 402 (x402 v2) challenges: anti-SSRF (including obfuscated IPs), canonical Base USDC, payTo pinning, price ceiling, prompt injection heuristics and optional local sanctions/token enrichment.',
            'tags' => ['x402', 'security', 'firewall', 'anti-ssrf', 'prompt-injection', 'ai-agents', 'base'],
            'output_example' => ['verdict' => 'ALLOW', 'risk_score' => 0, 'reasons' => [], 'suggested_max_amount' => '500000', 'checked_at' => '2026-12-25T12:00:00Z', 'network' => 'eip155:8453', 'canonical_asset' => true, 'enrichment' => ['mode' => 'deterministic_only', 'sanctions_checked' => false, 'token_safety_checked' => false, 'enrichment_warnings' => []], '_oracle_proof' => $oracleProofSample],
        ],
        'token-safety' => [
            'description' => 'Multi-chain token and smart contract safety audit across Base, Ethereum, Polygon, Arbitrum, and Solana returning deterministic 0-100 risk score, honeypot/tax flags, DEX liquidity and ECDSA proof.',
            'tags' => ['token-safety', 'defi', 'security', 'honeypot', 'base', 'solana', 'x402'],
            'output_example' => ['chain' => 'base', 'address' => '0x833589fcd6edb6e08f4c7c32d4f71b54bda02913', 'safety_score' => 95, 'verdict' => 'SAFE', 'flags' => ['is_honeypot' => false, 'is_mintable' => false], '_oracle_proof' => $oracleProofSample],
        ],
        'prediction-markets' => [
            'description' => 'Normalized prediction markets oracle aggregating Polymarket Gamma and Kalshi public APIs with 0-100% outcome probabilities, 24h volume, liquidity and signed oracle proof.',
            'tags' => ['prediction-markets', 'polymarket', 'kalshi', 'probabilities', 'forecasting', 'x402'],
            'output_example' => ['count' => 2, 'markets' => [['source' => 'polymarket', 'title' => 'Sample Market', 'outcomes' => [['name' => 'Yes', 'probability_pct' => 62.5]], 'volume_24h_usd' => 150000]], '_oracle_proof' => $oracleProofSample],
        ],
        'batch' => [
            'description' => 'Multi-service batch execution running 1 to 5 Grid402 data endpoints in a single POST request with exact item-sum x402 pricing, automatic Session Pass refunds for failed items and signed output.',
            'tags' => ['batch', 'orchestration', 'high-frequency', 'multi-service', 'x402'],
            'output_example' => ['service' => 'batch', 'batch_summary' => ['total_items' => 2, 'succeeded' => 2, 'failed' => 0, 'credits_charged' => 4], 'results' => [['index' => 0, 'service' => 'dns', 'ok' => true]], '_oracle_proof' => $oracleProofSample],
        ],
        'sec-company' => [
            'description' => 'US SEC EDGAR public company profile (CIK, SIC, exchanges, fiscal year end), filtered 10-K/10-Q/8-K filings with direct EDGAR URLs and optional 8 MB-capped XBRL financial facts.',
            'tags' => ['sec-edgar', 'filings', '10-k', 'xbrl', 'corporate-data', 'finance', 'x402'],
            'output_example' => ['cik' => '0000320193', 'ticker' => 'AAPL', 'company_name' => 'Apple Inc.', 'filings_count' => 5, 'facts_status' => 'not_requested', '_oracle_proof' => $oracleProofSample],
        ],
        'vuln-audit' => [
            'description' => 'Deterministic package (npm, PyPI, Go, Maven, Packagist, crates.io, NuGet, RubyGems) or CVE/GHSA vulnerability audit crossing OSV.dev and CISA KEV with CLEAN to CRITICAL_KEV verdict.',
            'tags' => ['security', 'cve', 'osv', 'cisa-kev', 'devsecops', 'sbom', 'x402'],
            'output_example' => ['query_mode' => 'id', 'verdict' => 'CRITICAL_KEV', 'vulnerability_count' => 1, 'kev_match_count' => 1, '_oracle_proof' => $oracleProofSample],
        ],
        'chain-telemetry' => [
            'description' => 'Real-time multi-chain RPC telemetry (block/slot, gas/priority fees, RPC latency) and DeFiLlama TVL across Base, Ethereum, Polygon, Arbitrum and Solana with graceful fallback.',
            'tags' => ['chain-telemetry', 'rpc', 'gas', 'tvl', 'defillama', 'base', 'solana', 'x402'],
            'output_example' => ['chain' => 'base', 'chain_id' => 8453, 'block_number' => 24000000, 'gas_gwei' => 0.012, 'tvl_usd' => 3500000000, 'partial_data' => false, '_oracle_proof' => $oracleProofSample],
        ],
        'domain-audit' => [
            'description' => 'Consolidated domain security and infrastructure audit (authoritative DNS + TLS/SSL certificate + BGP/ASN routing) with risk score in one call.',
            'tags' => ['domain-audit', 'dns', 'ssl', 'asn', 'security', 'network', 'x402'],
            'output_example' => ['domain' => 'base.org', 'tls_valid' => true, 'days_until_expiry' => 64, 'asn' => 'AS13335', 'risk_score' => 95, '_oracle_proof' => $oracleProofSample],
        ],
        'lei' => [
            'description' => 'Global Legal Entity Identifier (ISO 17442) corporate identity lookup via official GLEIF registry covering 200+ jurisdictions with ECDSA oracle proof.',
            'tags' => ['lei', 'gleif', 'kyb', 'iso-17442', 'corporate-identity', 'x402'],
            'output_example' => ['lei' => '5493006MHB84DD0ZWV18', 'legal_name' => 'BANCO DO BRASIL S.A.', 'status' => 'ISSUED', 'jurisdiction' => 'BR', '_oracle_proof' => $oracleProofSample],
        ],
        'cnpj' => [
            'description' => 'Official Brazil Receita Federal CNPJ company lookup returning legal name, trade name, active status, CNAE activity codes, address and share capital.',
            'tags' => ['cnpj', 'brazil', 'kyb', 'receita-federal', 'company-data', 'x402'],
            'output_example' => ['cnpj' => '00000000000191', 'legal_name' => 'BANCO DO BRASIL SA', 'status' => 'ATIVA', 'uf' => 'DF', '_oracle_proof' => $oracleProofSample],
        ],
        'sanctions' => [
            'description' => 'Brazil CGU administrative sanctions lookup (CEIS and CNEP registries) checking whether a CNPJ is debarred or sanctioned.',
            'tags' => ['sanctions', 'ceis', 'cnep', 'cgu', 'brazil', 'compliance', 'x402'],
            'output_example' => ['cnpj' => '00000000000191', 'has_sanctions' => false, 'ceis_count' => 0, 'cnep_count' => 0, '_oracle_proof' => $oracleProofSample],
        ],
        'simples' => [
            'description' => 'Brazil Simples Nacional and SIMEI (MEI) tax regime enrollment verification by CNPJ.',
            'tags' => ['simples-nacional', 'mei', 'tax', 'cnpj', 'brazil', 'x402'],
            'output_example' => ['cnpj' => '00000000000191', 'optante_simples' => false, 'optante_mei' => false, '_oracle_proof' => $oracleProofSample],
        ],
        'market-snapshot' => [
            'description' => 'Consolidated financial and macro market snapshot combining commercial Forex (USD/EUR/GBP to BRL), Crypto spot prices, Selic/CDI/IPCA and ANBIMA calendar.',
            'tags' => ['finance', 'markets', 'forex', 'crypto', 'macro', 'x402'],
            'output_example' => ['usd_brl' => 5.75, 'btc_usd' => 95000, 'selic_pct' => 11.25, '_oracle_proof' => $oracleProofSample],
        ],
        'global-markets' => [
            'description' => 'Global exchange settlement calendar (US NYSE/Fed, EU TARGET2, UK LSE, BR B3) and 30+ European Central Bank (ECB) FX reference rates.',
            'tags' => ['forex', 'ecb', 'markets', 'settlement-calendar', 'finance', 'x402'],
            'output_example' => ['market' => 'US', 'is_open' => true, 'base' => 'USD', 'rates' => ['EUR' => 0.92, 'GBP' => 0.79, 'BRL' => 5.75], '_oracle_proof' => $oracleProofSample],
        ],
        'forex' => [
            'description' => 'Official commercial fiat exchange rates (USD, EUR, GBP to BRL) with daily percentage change and ECDSA oracle proof.',
            'tags' => ['forex', 'fx', 'currency', 'brl', 'finance', 'x402'],
            'output_example' => ['rates' => ['USD' => ['bid' => 5.75, 'ask' => 5.76], 'EUR' => ['bid' => 6.20, 'ask' => 6.21]], '_oracle_proof' => $oracleProofSample],
        ],
        'crypto' => [
            'description' => 'Real-time cryptocurrency spot prices and 24h changes for BTC, ETH, SOL, USDC and BASE in USD and BRL with signed oracle proof.',
            'tags' => ['crypto', 'prices', 'btc', 'eth', 'sol', 'base', 'x402'],
            'output_example' => ['prices' => ['BTC' => ['usd' => 95000], 'ETH' => ['usd' => 3400], 'SOL' => ['usd' => 220]], '_oracle_proof' => $oracleProofSample],
        ],
        'dns' => [
            'description' => 'Authoritative DNS record resolution returning A, AAAA, MX, TXT, NS and CNAME records with query latency.',
            'tags' => ['dns', 'network', 'domain', 'infrastructure', 'x402'],
            'output_example' => ['domain' => 'base.org', 'records' => ['A' => ['104.18.0.1'], 'MX' => ['aspmx.l.google.com']], '_oracle_proof' => $oracleProofSample],
        ],
        'ssl' => [
            'description' => 'Port 443 TLS/SSL certificate inspector returning issuer, validity dates, SANs, cipher suite and days until expiration.',
            'tags' => ['ssl', 'tls', 'security', 'certificates', 'network', 'x402'],
            'output_example' => ['host' => 'base.org', 'valid' => true, 'issuer' => 'Google Trust Services', 'days_remaining' => 64, '_oracle_proof' => $oracleProofSample],
        ],
        'asn' => [
            'description' => 'BGP routing and ASN intelligence returning ASN number, IP prefix, owner organization and country for any IPv4/IPv6 address.',
            'tags' => ['asn', 'bgp', 'ip-intelligence', 'network', 'security', 'x402'],
            'output_example' => ['ip' => '1.1.1.1', 'asn' => 'AS13335', 'organization' => 'Cloudflare, Inc.', 'country' => 'US', '_oracle_proof' => $oracleProofSample],
        ],
        'cep' => [
            'description' => 'Official Brazil postal code (CEP) lookup returning street, neighborhood, city, state and IBGE municipality code.',
            'tags' => ['cep', 'postal-code', 'address', 'ibge', 'brazil', 'x402'],
            'output_example' => ['cep' => '01310-100', 'street' => 'Avenida Paulista', 'city' => 'Sao Paulo', 'state' => 'SP', 'ibge' => '3550308', '_oracle_proof' => $oracleProofSample],
        ],
        'indicators' => [
            'description' => 'Official Brazil Central Bank (BCB) and IBGE macroeconomic indicators: Selic target/daily, CDI and 12-month IPCA inflation.',
            'tags' => ['macro', 'selic', 'cdi', 'ipca', 'bcb', 'brazil', 'x402'],
            'output_example' => ['selic_target_pct' => 11.25, 'cdi_annual_pct' => 11.15, 'ipca_12m_pct' => 4.5, '_oracle_proof' => $oracleProofSample],
        ],
        'holidays' => [
            'description' => 'Official Brazil national and ANBIMA/Febraban banking holidays calendar for any year (1900-2100).',
            'tags' => ['holidays', 'anbima', 'banking-calendar', 'brazil', 'finance', 'x402'],
            'output_example' => ['year' => 2026, 'total_holidays' => 12, 'holidays' => [['date' => '2026-01-01', 'name' => 'Confraternizacao Universal']], '_oracle_proof' => $oracleProofSample],
        ],
        'workdays' => [
            'description' => 'ANBIMA banking business-day calculator and D+N settlement maturity projector for Brazilian financial operations.',
            'tags' => ['workdays', 'anbima', 'settlement', 'finance', 'brazil', 'x402'],
            'output_example' => ['start_date' => '2026-12-23', 'end_date' => '2026-12-28', 'business_days' => 2, 'is_business_day' => true, '_oracle_proof' => $oracleProofSample],
        ],
        'notarize' => [
            'description' => 'M2M cryptographic timestamping and SHA-256 proof-of-existence notarization signed with ECDSA secp256k1.',
            'tags' => ['notarization', 'timestamp', 'sha256', 'ecdsa', 'cryptography', 'x402'],
            'output_example' => ['sha256' => '0x...', 'timestamp_utc' => '2026-11-23T20:00:00Z', '_oracle_proof' => $oracleProofSample],
        ],
        'pass' => [
            'description' => 'Issue a sub-15ms x402 prepaid Session Pass (Starter 2 USDC = 400 credits, Pro 5 USDC = 1,200 credits, Fleet 20 USDC = 6,000 credits) with Spend Controls.',
            'tags' => ['session-pass', 'prepaid', 'high-frequency', 'x402', 'usdc'],
            'output_example' => ['token' => 'pass_g402_...', 'credits_total' => 400, 'credits_remaining' => 400, 'expires_at' => '2027-05-22T00:00:00Z'],
        ],
    ];

    return $catalog[$slug] ?? [
        'description' => $slug !== ''
            ? "Verifiable public data API '{$slug}' by Grid402 with ECDSA secp256k1 oracle proof and HTTP x402 settlement."
            : 'Verifiable public data and network utilities API by Grid402 with ECDSA oracle proof and HTTP x402 settlement.',
        'tags' => ['public-data', 'oracle', 'x402', 'base', 'ai-agents'],
        'output_example' => null,
    ];
}

/**
 * Sanitiza e limita descricoes Bazaar a <= 500 caracteres tecnicos (CDP Bazaar policy).
 */
function grid402_sanitize_bazaar_description(string $description): string {
    $clean = preg_replace('/[\r\n\t]+/', ' ', $description) ?? $description;
    $clean = trim((string) (preg_replace('/\s{2,}/', ' ', $clean) ?? $clean));
    if (strlen($clean) <= 500) {
        return $clean;
    }
    return rtrim(substr($clean, 0, 497)) . '...';
}

/**
 * Constroi o objeto canônico `resource` para respostas 402 e payloads x402 v2 (Bazaar).
 */
function grid402_build_resource_info(?string $serviceName = null, ?string $priceDisplay = null, ?string $fullUrl = null, ?string $customDescription = null): array {
    $priceDisplay = $priceDisplay ?? GRID402_PRICE_DISPLAY;
    $canonicalBase = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
    if (!str_starts_with(strtolower($canonicalBase), 'https://')) {
        $canonicalBase = 'https://grid402.online';
    }

    if ($fullUrl === null || $fullUrl === '') {
        $host = $_SERVER['HTTP_HOST'] ?? (defined('GRID402_CANONICAL_HOST') ? GRID402_CANONICAL_HOST : 'grid402.online');
        $isHttps = (isset($_SERVER['HTTPS']) and $_SERVER['HTTPS'] === 'on') or (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) and $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $proto = $isHttps ? 'https' : 'http';
        $reqUri = $_SERVER['REQUEST_URI'] ?? ('/api/v1/' . ($serviceName ?? 'forex'));
        $resourceBase = rtrim((string) grid402_env('GRID402_X402_RESOURCE_URL', ''), '/');
        $fullUrl = ($resourceBase !== '') ? ($resourceBase . $reqUri) : ($proto . '://' . $host . $reqUri);
    } elseif (str_starts_with($fullUrl, '/')) {
        $fullUrl = $canonicalBase . $fullUrl;
    } elseif (!preg_match('#^https?://#i', $fullUrl)) {
        $fullUrl = $canonicalBase . '/' . ltrim($fullUrl, '/');
    }

    $meta = grid402_bazaar_service_metadata($serviceName);
    $msg = ($customDescription !== null && trim($customDescription) !== '')
        ? $customDescription
        : ($meta['description'] ?? ($serviceName
            ? "Access to Grid402 '{$serviceName}' API ({$priceDisplay} USDC via HTTP x402)."
            : 'Verifiable public data query via HTTP x402 protocol.'));
    $msg = grid402_sanitize_bazaar_description($msg);

    return [
        'url' => $fullUrl,
        'description' => $msg,
        'mimeType' => 'application/json',
        'serviceName' => 'Grid402 ' . strtoupper((string) ($serviceName ?? 'hub')),
        'tags' => $meta['tags'] ?? ['public-data', 'oracle', 'x402', 'base', 'ai-agents'],
        'iconUrl' => $canonicalBase . '/assets/icon-192x192.png',
    ];
}

function grid402_bazaar_default_query_params(?string $serviceName): array {
    return match (strtolower(trim((string) $serviceName))) {
        'dns', 'domain-audit' => ['domain' => 'base.org'],
        'ssl' => ['host' => 'base.org'],
        'asn' => ['ip' => '1.1.1.1'],
        'cep' => ['code' => '01310100'],
        'cnpj', 'sanctions', 'simples', 'compliance', 'kyb-audit', 'dossier' => ['cnpj' => '00000000000191'],
        'holidays' => ['year' => '2026'],
        'workdays' => ['start_date' => '2026-12-23', 'end_date' => '2026-12-28'],
        'lei' => ['lei' => '5493006MHB84DD0ZWV18'],
        'abn' => ['abn' => '53004085616'],
        'ofac' => ['target' => '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90'],
        'notarize' => ['content' => 'Grid402-M2M-Contract-v1'],
        'global-markets' => ['market' => 'US', 'base' => 'USD'],
        'extract' => ['url' => 'https://example.com'],
        'email-verify' => ['email' => 'contato@grid402.online'],
        'token-safety' => ['chain' => 'base', 'address' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913'],
        'prediction-markets' => ['q' => 'bitcoin', 'limit' => '5'],
        'sec-company' => ['ticker' => 'AAPL', 'forms' => '10-K,10-Q', 'limit' => '5'],
        'vuln-audit' => ['id' => 'CVE-2021-44228'],
        'chain-telemetry' => ['chain' => 'base'],
        default => [],
    };
}

/**
 * Constroi a extensao `extensions.bazaar` conforme @x402/extensions/bazaar (v2 createQueryDiscoveryExtension / POST)
 * com `info` + `schema` JSON Schema 2020-12 estrito (`additionalProperties: false` em `input`).
 */
function grid402_build_bazaar_extension(?array $exampleOutput = null, ?string $serviceName = null, ?string $httpMethod = null): array {
    $meta = grid402_bazaar_service_metadata($serviceName);
    $canonicalExample = is_array($meta['output_example'] ?? null) ? $meta['output_example'] : null;
    $example = $canonicalExample
        ?? (($exampleOutput !== null && !empty($exampleOutput)) ? $exampleOutput : ['status' => 'success']);
    $queryDefaults = grid402_bazaar_default_query_params($serviceName);

    $method = strtoupper(trim((string) ($httpMethod ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET'))));
    if (!in_array($method, ['GET', 'POST', 'HEAD', 'DELETE'], true)) {
        $method = 'GET';
    }

    $slugLower = strtolower(trim((string) $serviceName));
    $inputInfo = [
        'type' => 'http',
        'method' => $method,
    ];
    $querySchemaProps = [];
    if ($method !== 'POST' && !empty($queryDefaults)) {
        $inputInfo['queryParams'] = $queryDefaults;
        foreach ($queryDefaults as $paramName => $_val) {
            $querySchemaProps[$paramName] = ['type' => 'string'];
        }
    }

    $inputSchemaProps = [
        'type' => ['type' => 'string', 'const' => 'http'],
        'method' => ['type' => 'string', 'enum' => ['GET', 'POST', 'HEAD', 'DELETE']],
    ];
    if ($method === 'POST') {
        $inputInfo['bodyType'] = 'json';
        if ($slugLower === 'batch') {
            $inputInfo['body'] = [
                'items' => [
                    ['service' => 'dns', 'params' => ['domain' => 'base.org']],
                    ['service' => 'forex', 'params' => (object) []],
                ],
            ];
            $inputSchemaProps['bodyType'] = ['type' => 'string', 'enum' => ['json']];
            $inputSchemaProps['body'] = [
                'type' => 'object',
                'required' => ['items'],
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'minItems' => 1,
                        'maxItems' => 5,
                        'items' => [
                            'type' => 'object',
                            'required' => ['service'],
                            'properties' => [
                                'id' => ['type' => 'string'],
                                'service' => ['type' => 'string'],
                                'params' => ['type' => 'object'],
                            ],
                        ],
                    ],
                ],
            ];
        } elseif ($slugLower === 'email-verify') {
            $inputInfo['body'] = ['email' => 'contact@example.com'];
            $inputSchemaProps['bodyType'] = ['type' => 'string', 'enum' => ['json']];
            $inputSchemaProps['body'] = [
                'type' => 'object',
                'required' => ['email'],
                'properties' => [
                    'email' => ['type' => 'string'],
                ],
            ];
        } elseif ($slugLower === 'x402-guard') {
            $inputInfo['body'] = [
                'targetUrl' => 'https://api.example.com/v1/data',
                'challenge' => [
                    'x402Version' => 2,
                    'resource' => ['url' => 'https://api.example.com/v1/data'],
                    'accepts' => [[
                        'scheme' => 'exact',
                        'network' => 'eip155:8453',
                        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
                        'amount' => '10000',
                        'payTo' => defined('GRID402_ORACLE_WALLET') ? GRID402_ORACLE_WALLET : '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90',
                    ]],
                ],
                'enrich' => false,
            ];
            $inputSchemaProps['bodyType'] = ['type' => 'string', 'enum' => ['json']];
            $inputSchemaProps['body'] = [
                'type' => 'object',
                'properties' => [
                    'paymentRequiredHeader' => [
                        'type' => 'string',
                        'description' => 'Raw Base64 or Base64url PAYMENT-REQUIRED header from an HTTP 402 response.',
                    ],
                    'challenge' => [
                        'type' => 'object',
                        'description' => 'Decoded x402 v2 challenge object (alternative to paymentRequiredHeader).',
                    ],
                    'targetUrl' => [
                        'type' => 'string',
                        'description' => 'Target API URL being called, checked for SSRF and origin mismatch.',
                    ],
                    'policy' => [
                        'type' => 'object',
                        'description' => 'Optional policy overrides: maxAmountAtomic, allowedNetworks, expectedPayTo, trustedPayTo, blocklistDomains, blocklistPayTo.',
                        'properties' => [
                            'maxAmountAtomic' => ['type' => 'string'],
                            'expectedPayTo' => ['type' => 'string'],
                            'allowedNetworks' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'trustedPayTo' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'blocklistDomains' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'blocklistPayTo' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                    ],
                    'enrich' => [
                        'type' => 'boolean',
                        'description' => 'Optional enrichment using the local sanctions index and token safety check.',
                    ],
                ],
            ];
        } else {
            $inputInfo['body'] = !empty($queryDefaults) ? $queryDefaults : (object) [];
            $inputSchemaProps['bodyType'] = ['type' => 'string', 'enum' => ['json', 'form-data', 'text']];
            $inputSchemaProps['body'] = ['type' => 'object'];
        }
    }
    // So declara queryParams no schema quando ha parametros; evita `{}` virar `[]` em round-trips PHP assoc
    if (!empty($querySchemaProps)) {
        $inputSchemaProps['queryParams'] = [
            'type' => 'object',
            'properties' => $querySchemaProps,
        ];
    }

    return [
        'info' => [
            'input' => $inputInfo,
            'output' => [
                'type' => 'json',
                'example' => $example,
            ],
        ],
        'schema' => [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            'type' => 'object',
            'required' => ['input'],
            'properties' => [
                'input' => [
                    'type' => 'object',
                    'required' => ['type', 'method'],
                    'properties' => $inputSchemaProps,
                    'additionalProperties' => false,
                ],
                'output' => [
                    'type' => 'object',
                    'required' => ['type'],
                    'properties' => [
                        'type' => ['type' => 'string'],
                        'example' => ['type' => 'object'],
                    ],
                ],
            ],
        ],
    ];
}

/**
 * Constroi e emite o cabecalho padrao x402 v2 PAYMENT-REQUIRED (base64).
 */
function grid402_emit_payment_required_header(?string $serviceName, string $priceDisplay, int $priceRawUnits, string $errorText = 'Payment required', ?array $preview = null, ?string $resourceDescription = null): array {
    $acceptsList = grid402_build_accepts($priceRawUnits, $serviceName);
    $resourceInfo = grid402_build_resource_info($serviceName, $priceDisplay, null, $resourceDescription);
    $bazaarInfo = grid402_build_bazaar_extension($preview, $serviceName);

    $x402V2HeaderData = [
        'x402Version' => 2,
        'error' => $errorText,
        'resource' => $resourceInfo,
        'accepts' => $acceptsList,
        'extensions' => [
            'bazaar' => $bazaarInfo,
        ],
    ];

    $b64Header = base64_encode((string) json_encode($x402V2HeaderData, JSON_UNESCAPED_SLASHES));
    header('PAYMENT-REQUIRED: ' . $b64Header);

    return [
        'accepts' => $acceptsList,
        'resource' => $resourceInfo,
        'bazaar' => $bazaarInfo,
        'header' => $b64Header,
    ];
}

/**
 * Detecta se a chamada ao desafio HTTP 402 veio de navegacao direta por humano (Accept: text/html)
 * sem afetar agentes M2M, clientes x402, cURL ou chamadas XHR/fetch esperando JSON.
 */
function grid402_402_wants_html_paywall(): bool {
    if (strtolower(trim((string) ($_GET['format'] ?? ''))) === 'json') {
        return false;
    }
    if (strtolower(trim((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''))) === 'xmlhttprequest') {
        return false;
    }
    $secFetchMode = strtolower(trim((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '')));
    if ($secFetchMode !== 'navigate') {
        return false;
    }

    $accept = strtolower(trim((string) ($_SERVER['HTTP_ACCEPT'] ?? '')));
    if ($accept === '' || !str_contains($accept, 'text/html')) {
        return false;
    }
    if (str_contains($accept, 'application/json')) {
        $htmlPos = strpos($accept, 'text/html');
        $jsonPos = strpos($accept, 'application/json');
        if ($htmlPos === false || $jsonPos === false || $jsonPos <= $htmlPos) {
            return false;
        }
    }

    $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') {
        return false;
    }
    if (function_exists('grid402_is_bot_user_agent') && grid402_is_bot_user_agent($ua)) {
        return false;
    }
    if (preg_match('/curl\/|python|node|go-http-client|axios|undici|x402|mcp|wget|httpie|postman|insomnia|okhttp|libwww|scrapy|headless|playwright|puppeteer/i', $ua) === 1) {
        return false;
    }

    return true;
}

/**
 * Renderiza paywall HTML amigavel (mantendo status HTTP 402 e headers x402 intactos) para navegadores humanos.
 *
 * @param array<string, mixed> $payload
 */
function grid402_render_402_html_paywall(array $payload, string $canonicalBase): string {
    $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $svc = (string) ($payload['service'] ?? 'api');
    $priceUsdc = (string) ($payload['price_usdc'] ?? '0.0050');
    $credits = (int) ($payload['credits_cost'] ?? 1);
    $isPass = strtolower(trim($svc)) === 'pass';
    $microUrl = $canonicalBase . '/pass?tier=micro&method=pix&ref=http402';
    $starterPixUrl = $canonicalBase . '/pass?tier=starter&method=pix&ref=http402';
    $stripeUrl = $canonicalBase . '/pass?tier=starter_usd&lang=en&ref=http402';
    $web3Url = $canonicalBase . '/pass?ref=http402#multichain-web3';

    $webToolBtn = '';
    $svcLower = strtolower($svc);
    if (in_array($svcLower, ['cnpj', 'dossier', 'kyb-audit', 'compliance', 'sanctions', 'simples'], true)) {
        $webToolBtn = '<a class="btn btn-outline" href="' . $e($canonicalBase . '/dossie-kyb') . '">📄 Gerar Dossiê KYB na Web</a>';
    } elseif (in_array($svcLower, ['workdays', 'holidays'], true)) {
        $webToolBtn = '<a class="btn btn-outline" href="' . $e($canonicalBase . '/calculadora-dias-uteis-anbima') . '">📅 Abrir Calculadora ANBIMA</a>';
    } elseif ($svcLower === 'email-verify') {
        $webToolBtn = '<a class="btn btn-outline" href="' . $e($canonicalBase . '/verificador-email-b2b') . '">✉️ Testar Verificador de E-mail</a>';
    }

    $lockedHtml = '';
    $lockedList = is_array($payload['locked_fields'] ?? null) ? $payload['locked_fields'] : [];
    if (!empty($lockedList)) {
        $pills = [];
        foreach (array_slice($lockedList, 0, 10) as $lf) {
            if (is_string($lf) && $lf !== '') {
                $pills[] = '<span class="pill">🔒 ' . $e($lf) . '</span>';
            }
        }
        if (!empty($pills)) {
            $lockedHtml = '<div class="block"><div class="label">Campos prontos para liberação neste endpoint:</div><div class="pills">' . implode('', $pills) . '</div></div>';
        }
    }

    $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? ('/api/v1/' . $svc));
    $curlTarget = $canonicalBase . (str_starts_with($reqUri, '/') ? $reqUri : ('/' . $reqUri));
    $curlSnippet = $isPass
        ? "curl -s \"{$canonicalBase}/api/v1/pass/balance?token=pass_g402_SEU_TOKEN\""
        : "curl -sL -H \"X-Payment: demo\" \"{$curlTarget}\"";
    $jsonPretty = (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1.0">'
        . '<meta name="robots" content="noindex">'
        . '<title>Desbloquear ' . $e($svc) . ' (HTTP 402) | Grid402</title>'
        . '<style>'
        . '*{box-sizing:border-box}body{margin:0;background:#060B19;color:#F8FAFC;font-family:Inter,system-ui,-apple-system,sans-serif;line-height:1.55;padding:1.5rem 1rem 3rem}'
        . '.wrap{max-width:780px;margin:1.25rem auto;background:#0B132B;border:1px solid #1E2C4F;border-radius:16px;padding:1.65rem;box-shadow:0 16px 40px rgba(0,82,255,.16)}'
        . '.badge{display:inline-flex;align-items:center;gap:.4rem;padding:.26rem .75rem;border-radius:999px;font-size:.78rem;font-weight:700;background:rgba(0,240,255,.12);color:#00F0FF;border:1px solid rgba(0,240,255,.35);margin-bottom:.85rem}'
        . 'h1{margin:0 0 .5rem;font-size:clamp(1.4rem,3.4vw,1.95rem);line-height:1.2}'
        . '.sub{color:#94A3B8;margin:0 0 1.25rem;font-size:.98rem}'
        . '.ctas{display:flex;flex-wrap:wrap;gap:.75rem;margin-bottom:1.25rem}'
        . '.btn{display:inline-flex;align-items:center;justify-content:center;padding:.78rem 1.15rem;border-radius:10px;font-weight:700;font-size:.92rem;text-decoration:none;border:1px solid transparent}'
        . '.btn:focus-visible{outline:2px solid #00F0FF;outline-offset:2px}'
        . '.btn-pix{background:linear-gradient(135deg,#059669,#10B981);color:#04120D}'
        . '.btn-card{background:linear-gradient(135deg,#0052FF,#0284C7);color:#fff}'
        . '.btn-outline{background:transparent;border-color:#2A3B66;color:#E2E8F0}'
        . '.block{background:#070E20;border:1px solid #1E2C4F;border-radius:12px;padding:1rem;margin-top:.95rem}'
        . '.label{font-size:.82rem;color:#94A3B8;font-weight:600;margin-bottom:.45rem}'
        . '.pills{display:flex;flex-wrap:wrap;gap:.45rem}'
        . '.pill{font-size:.78rem;padding:.25rem .6rem;border-radius:6px;background:rgba(15,23,42,.9);border:1px solid #263864;color:#CBD5E1;font-family:monospace}'
        . 'pre{margin:.4rem 0 0;background:#050914;border:1px solid #1E2C4F;border-radius:8px;padding:.85rem;overflow-x:auto;font-size:.8rem;color:#E2E8F0;white-space:pre-wrap;word-break:break-word}'
        . 'summary{cursor:pointer;font-size:.86rem;font-weight:700;color:#00F0FF}'
        . '</style></head><body><main class="wrap">'
        . '<div class="badge">HTTP 402 · Acesso Imediato sem Cadastro · Zero-PII</div>'
        . '<h1>Desbloqueie <code>/api/v1/' . $e($svc) . '</code> em segundos</h1>'
        . '<p class="sub">Esta API utiliza micro-cobrança sob demanda: <strong>' . $e($priceUsdc) . ' USDC</strong> (<strong>' . $credits . ' crédito(s)</strong> no Session Pass). Escolha Pix, Cartão Internacional (USD) ou USDC Multi-Chain abaixo para gerar seu token <code>pass_g402_...</code> na hora.</p>'
        . '<div class="ctas">'
        . '<a class="btn btn-pix" href="' . $e($microUrl) . '">⚡ Liberar via Pix (Micro R$ 4,90 · 50 créditos)</a>'
        . '<a class="btn btn-outline" href="' . $e($starterPixUrl) . '">Starter Pix (R$ 12 · 400 cr)</a>'
        . '<a class="btn btn-card" href="' . $e($stripeUrl) . '">💳 Cartão / Apple Pay ($5 USD)</a>'
        . '<a class="btn btn-outline" href="' . $e($web3Url) . '">🌐 Pagar com USDC Web3</a>'
        . $webToolBtn
        . '</div>'
        . $lockedHtml
        . '<div class="block"><div class="label">' . ($isPass ? 'Consultar saldo de token existente:' : 'Quer apenas testar no terminal? Teste grátis em Sandbox (3 req/dia):') . '</div>'
        . '<pre>' . $e($curlSnippet) . '</pre></div>'
        . '<details class="block"><summary>Ver payload técnico x402 v2 completo (JSON)</summary><pre>' . $e($jsonPretty) . '</pre></details>'
        . '</main></body></html>';
}

/**
 * Créditos entregues por cada pacote de Session Pass (fonte única para quote e previews).
 *
 * @return array<string, int>
 */
function grid402_session_pass_credit_tiers(): array {
    return [
        'micro' => 50,
        'starter' => 400,
        'pro' => 1200,
        'fleet' => 6000,
        'starter_usd' => 1000,
        'pro_monthly_usd' => 3500,
        'fleet_monthly_usd' => 15000,
    ];
}

/**
 * Monta o bloco `quote` do 402: custo, equivalência dos pacotes e valor entregue.
 * Puro e determinístico: não altera preço nem fluxo de pagamento.
 *
 * @return array<string, mixed>
 */
function grid402_build_cost_quote(?string $serviceName, string $priceDisplay, int $priceRawUnits): array {
    $service = strtolower(trim((string) $serviceName));
    $creditsCost = max(1, (int) ceil($priceRawUnits / 5000));

    $equivalence = [];
    foreach (grid402_session_pass_credit_tiers() as $tier => $credits) {
        $equivalence[$tier] = [
            'credits' => $credits,
            'calls' => max(1, intdiv($credits, $creditsCost)),
        ];
    }

    $quote = [
        'credits_cost' => $creditsCost,
        'price_usdc' => $priceDisplay,
        'price_raw_units' => $priceRawUnits,
        'credit_unit_usdc' => '0.0050',
        'session_pass_equivalence' => $equivalence,
    ];

    if (in_array($service, ['cnpj', 'sanctions', 'tcu-inidoneos', 'cvm-participants', 'bcb-proibidos'], true)) {
        $quote['modes'] = [
            'cached' => [
                'credits_cost' => 1,
                'price_usdc' => '0.0050',
                'how' => 'default; may serve cached data (see data_as_of / cache_age_seconds in the response)',
            ],
            'fresh' => [
                'credits_cost' => 2,
                'price_usdc' => '0.0100',
                'how' => 'append ?fresh=1 to bypass the cache and query the official source again',
            ],
        ];
    }

    $includesMap = [
        'dossier' => [
            'Receita Federal CNPJ registry data and partners',
            'Simples Nacional / MEI status',
            'CGU CEIS and CNEP sanctions screening',
            'Deterministic verdict APPROVED / FLAGGED / REJECTED and 0-100 risk score',
            '_meta provenance per response (source authority, fetched_at, cache status)',
            '_oracle_proof ECDSA secp256k1 signature, verifiable for free at /api/v1/verify',
        ],
        'kyb-audit' => [
            'Receita Federal CNPJ registry data',
            'OFAC / UN sanctions screening',
            'GLEIF LEI lookup',
            '_meta provenance and _oracle_proof ECDSA signature',
        ],
        'compliance' => [
            'Compliance Score 360 (0-100) and approval status',
            'Receita Federal and CGU cross-check',
            '_meta provenance and _oracle_proof ECDSA signature',
        ],
        'sanctions' => [
            'CGU CEIS, CNEP, CEPIM, Leniency Agreements and MTE Slave Labor List (Lista Suja) match for the CNPJ',
            'Per-registry status (cadastros_status) plus _meta provenance and _oracle_proof ECDSA signature',
        ],
    ];
    if (isset($includesMap[$service])) {
        $quote['includes'] = $includesMap[$service];
        $quote['comparison'] = [
            'simple_sanctions_check' => [
                'what_you_get' => 'A match / no-match flag against sanctions lists, usually without registry context, evidence trail or signed proof.',
            ],
            'verified_dossier' => [
                'what_you_get' => 'Registry data, partners, tax regime, sanctions, deterministic verdict, per-source provenance and a cryptographic signature you can verify and archive as audit evidence.',
                'service' => 'dossier',
                'price_usdc' => '0.0500',
                'credits_cost' => 10,
            ],
            'note' => 'Compare scope and evidence, not only price per call. A signed, sourced decision costs less than a manual compliance review.',
        ];
    }

    return $quote;
}

/**
 * Emite a resposta HTTP 402 Payment Required estruturada compativel com x402 v2
 */
function grid402_respond_402(?string $serviceName = null, ?string $errorMessage = null, ?string $priceDisplay = null, ?int $priceRawUnits = null, ?array $preview = null, ?array $lockedFields = null): void {
    $priceDisplay = $priceDisplay ?? GRID402_PRICE_DISPLAY;
    $priceRawUnits = $priceRawUnits ?? GRID402_USDC_REQUIRED_RAW;

    if (function_exists('grid402_record_telemetry')) {
        grid402_record_telemetry($serviceName ?? 'unknown', 402, false, null, null, (float)$priceDisplay);
    }
    http_response_code(402);
    header('HTTP/1.1 402 Payment Required', true, 402);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    if (function_exists('grid402_emit_request_id_header')) {
        grid402_emit_request_id_header();
    }
    header('X-Authenticate: x402');
    $usdcChains = ['base', 'polygon', 'arbitrum'];
    if (function_exists('grid402_is_solana_x402_enabled') && grid402_is_solana_x402_enabled()) {
        $usdcChains[] = 'solana';
    }
    $acceptPaymentHdr = implode(',', $usdcChains) . ':usdc:' . GRID402_WALLET_ADDRESS . ':' . $priceDisplay;
    if (grid402_is_polygon_caud_enabled()) {
        $caudDisplay = number_format((float) $priceDisplay * 1.5, 4, '.', '');
        $acceptPaymentHdr .= ', polygon:caud:' . GRID402_WALLET_ADDRESS . ':' . $caudDisplay;
    }
    header('X-Accept-Payment: ' . $acceptPaymentHdr);
    header('Access-Control-Expose-Headers: WWW-Authenticate, X-Authenticate, X-Accept-Payment, X-Payment-Status, X-Payment-Amount, X-Payment-Network, PAYMENT-REQUIRED, Payment-Required, payment-required, PAYMENT-RESPONSE, X-PAYMENT-RESPONSE, X-Idempotent-Replay, X-Request-Id, X-Grid402-Credits-Remaining, X-Grid402-Low-Balance, X-Grid402-Topup-Url');

    $bazaarMeta = grid402_bazaar_service_metadata($serviceName);
    $msg = $errorMessage ?? ($serviceName
        ? "Access to Grid402 '{$serviceName}' API requires a {$priceDisplay} USDC micropayment via HTTP x402 (or a prepaid Session Pass)."
        : 'Query requires on-demand micropayment via HTTP x402 protocol.');

    $prErrorText = ($errorMessage !== null && trim($errorMessage) !== '') ? trim($errorMessage) : 'Payment required';
    $prBundle = grid402_emit_payment_required_header($serviceName, $priceDisplay, (int) $priceRawUnits, $prErrorText, $preview, null);
    $acceptsList = $prBundle['accepts'];
    $resourceInfo = $prBundle['resource'];
    $bazaarInfo = $prBundle['bazaar'];

    // Gatilhos de conversão visíveis apenas para clientes que não pagaram (402).
    // Não altera requisitos de pagamento, apenas informa opções.
    $growthCfgForAds = ['starter_promo_enabled' => false, 'starter_promo_credits' => 10, 'starter_promo_requires_first_paid' => true];
    if (function_exists('grid402_growth_read')) {
        $growthDataForAds = grid402_growth_read();
        $growthCfgForAds = $growthDataForAds['config'] ?? $growthCfgForAds;
    }
    $canonicalBase = defined('GRID402_CANONICAL_DOMAIN') ? GRID402_CANONICAL_DOMAIN : 'https://grid402.online';
    $fiatAndCardCheckout = [
        'stripe_credit_card_usd' => [
            'portal_url' => $canonicalBase . '/pass?lang=en#stripe-usd-section',
            'starter_url' => $canonicalBase . '/pass?tier=starter_usd&lang=en',
            'pro_monthly_url' => $canonicalBase . '/pass?tier=pro_monthly_usd&lang=en',
            'fleet_monthly_url' => $canonicalBase . '/pass?tier=fleet_monthly_usd&lang=en',
            'pricing' => 'Starter $5.00 USD (1,000 credits, 180d) | Pro Monthly $15/mo (3,500 credits/mo) | Fleet Monthly $49/mo (15,000 credits/mo) — International Card / Apple Pay via Stripe',
            'header_usage' => 'X-Payment: pass_g402_<token>',
        ],
        'pix_instant_brl' => [
            'micro_url' => $canonicalBase . '/pass?tier=micro&method=pix',
            'starter_url' => $canonicalBase . '/pass?tier=starter&method=pix',
            'pro_url' => $canonicalBase . '/pass?tier=pro&method=pix',
            'fleet_url' => $canonicalBase . '/pass?tier=fleet&method=pix',
            'pricing' => 'Micro R$ 4.90 (50 credits / 5 KYB dossiers, 90d) | Starter R$ 12 (400 credits, 180d) | Pro R$ 29 (1,200 credits, 180d) | Fleet R$ 115 (6,000 credits, 365d)',
            'header_usage' => 'X-Payment: pass_g402_<token>',
        ],
        'rapidapi_credit_card_usd' => [
            'plans' => 'BASIC Free (25/mo) | PRO $9.90/mo (1,500 std calls) | ULTRA $29.00/mo (6,000 std calls) | MEGA $79.00/mo (25,000 std calls; dedicated KYB quotas for /dossier and /compliance)',
            'all_35_apis_url' => 'https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities',
            'web_markdown_email_network_url' => 'https://rapidapi.com/oliveiratc/api/grid402-web-to-markdown-email-verify-network-utilities',
            'brazil_kyb_cnpj_anbima_url' => 'https://rapidapi.com/oliveiratc/api/brazil-kyb-cnpj-cgu-sanctions-anbima-workdays-api',
        ],
    ];
    $conversionInfo = [
        'starter_promo' => [
            'enabled' => (bool)($growthCfgForAds['starter_promo_enabled'] ?? false),
            'credits' => (int)($growthCfgForAds['starter_promo_credits'] ?? 10),
            'claim_url' => $canonicalBase . '/growth',
        ],
        'session_pass' => [
            'description' => 'Sub-15ms prepaid credits with Spend Controls (Stripe USD Card / Apple Pay, Pix BRL, or Multi-Chain USDC)',
            'url' => $canonicalBase . '/pass',
            'stripe_usd_url' => $canonicalBase . '/pass?tier=starter_usd&lang=en',
            'pix_starter_url' => $canonicalBase . '/pass?tier=starter&method=pix',
        ],
        'rapidapi_url' => $fiatAndCardCheckout['rapidapi_credit_card_usd']['all_35_apis_url'],
        'catalog_url' => $canonicalBase . '/catalog',
    ];

    $isPassEndpoint = (strtolower(trim((string) ($serviceName ?? ''))) === 'pass');
    $sandboxTestBlock = $isPassEndpoint
        ? [
            'supported' => false,
            'reason' => 'Sandbox/demo mode and existing Session Passes cannot issue a new Session Pass. Pay with real USDC (x402 or on-chain), Stripe USD Card, or Pix at ' . $canonicalBase . '/pass.',
        ]
        : [
            'header' => 'X-Payment: demo',
            'rate_limit' => GRID402_SANDBOX_RATE_LIMIT . ' req/day per IP',
            'description' => 'Test the full response schema for free by sending header X-Payment: demo (' . GRID402_SANDBOX_RATE_LIMIT . ' req/day per IP). For production traffic, pay via x402 v2, Session Pass (Stripe USD Card / Pix / USDC) at ' . $canonicalBase . '/pass, or RapidAPI.',
        ];
    $actionRequiredText = $isPassEndpoint
        ? "1) Session Pass via Stripe USD Card / Apple Pay (from $5 Starter = 1,000 credits) or Pix BRL (from R$ 4.90 Micro / R$ 12 Starter = 400 credits, <15ms): {$canonicalBase}/pass. 2) Pay {$priceDisplay} USDC via x402 v2 PAYMENT-SIGNATURE (gasless via PayAI) or send USDC on-chain and activate via POST {$canonicalBase}/api/v1/pass-emitir {\"txHash\":\"0x...\",\"chain\":\"base\"}. 3) Send your issued token in header X-Payment: pass_g402_<token> across all 43 APIs (or GRID402_SESSION_PASS in grid402-mcp)."
        : "1) Sign x402 v2 PAYMENT-SIGNATURE (gasless on " . ((function_exists('grid402_is_solana_x402_enabled') && grid402_is_solana_x402_enabled()) ? 'Base/Polygon/Arbitrum/Solana' : 'Base/Polygon/Arbitrum') . ") or send {$priceDisplay} USDC ({$priceRawUnits} raw units) and retry with X-Payment: <tx_hash>. 2) Sub-15ms Session Pass (Stripe USD Card / Apple Pay from $5, Pix from R$ 4.90 / Starter R$ 12, or USDC) at {$canonicalBase}/pass -> X-Payment: pass_g402_<token>. 3) Credit Card (USD) on RapidAPI. 4) Free Sandbox (" . GRID402_SANDBOX_RATE_LIMIT . " req/day): X-Payment: demo.";

    $payload = [
        'x402Version' => 2,
        'error' => 'PaymentRequired',
        'message' => $msg,
        'resource' => $resourceInfo,
        'accepts' => $acceptsList,
        'protocol' => 'x402',
        'service' => $serviceName ?? 'unknown',
        'network' => (GRID402_X402_NETWORK === 'base-sepolia' ? 'Base Sepolia' : 'Base'),
        'chain_id' => GRID402_X402_CHAIN_ID,
        'token' => 'USDC',
        'token_contract' => GRID402_X402_USDC_CONTRACT,
        'price_usdc' => $priceDisplay,
        'price_raw_units' => $priceRawUnits,
        'required_usdc' => $priceDisplay,
        'required_raw_units' => (int) $priceRawUnits,
        'credits_cost' => max(1, (int) ceil($priceRawUnits / 5000)),
        'recipient_wallet' => GRID402_WALLET_ADDRESS,
        'supported_networks' => grid402_supported_networks_public_summary(),
        'extensions' => [
            'bazaar' => $bazaarInfo,
        ],
        'sandbox_test' => $sandboxTestBlock,
        'action_required' => $actionRequiredText,
        'fiat_and_card_checkout' => $fiatAndCardCheckout,
        'quick_pix_pass_url' => $canonicalBase . '/pass?tier=micro&method=pix&ref=http402',
        'quick_pix_price_brl' => 4.90,
        'conversion' => $conversionInfo,
        'docs' => $canonicalBase . '/llms.txt',
    ];

    $payload['quote'] = grid402_build_cost_quote($serviceName, (string) $priceDisplay, (int) $priceRawUnits);

    if ($preview !== null and !empty($preview)) {
        $payload['preview'] = $preview;
        if (strtolower(trim((string) $serviceName)) === 'dossier') {
            $payload['teaser_data'] = $preview;
        }
        if (strtolower(trim((string) $serviceName)) === 'batch' && is_array($preview) && isset($preview['batch_plan'])) {
            $payload['batch_plan'] = $preview['batch_plan'];
        }
    }
    if ($lockedFields !== null and !empty($lockedFields)) {
        $payload['locked_fields'] = $lockedFields;
    }

    if (function_exists('grid402_log_request')) {
        grid402_log_request([
            'service' => $serviceName ?? 'unknown',
            'status' => 402,
            'payment_source' => 'none',
            'error' => 'PaymentRequired',
        ]);
    }
    if (grid402_402_wants_html_paywall()) {
        header('Content-Type: text/html; charset=utf-8', true);
        header('Vary: Accept, User-Agent');
        echo grid402_render_402_html_paywall($payload, $canonicalBase);
        exit;
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Caminho privado para gravar o resultado resumido (sem segredos) do ultimo envio Telegram.
 */
function grid402_telegram_status_path(): string {
    $dir = defined('GRID402_PRIVATE_DIR') ? rtrim((string) GRID402_PRIVATE_DIR, '/\\') : (__DIR__ . '/private_data');
    return $dir . '/telegram_last_status.json';
}

/**
 * Caminho privado para credenciais Telegram salvas via painel /admin (fallback quando .env nao contem).
 */
function grid402_telegram_config_path(): string {
    $dir = defined('GRID402_PRIVATE_DIR') ? rtrim((string) GRID402_PRIVATE_DIR, '/\\') : (__DIR__ . '/private_data');
    return $dir . '/telegram_config.json';
}

function grid402_read_telegram_config(): array {
    $path = grid402_telegram_config_path();
    if (!is_file($path)) {
        return ['bot_token' => '', 'chat_id' => ''];
    }
    $raw = @file_get_contents($path);
    $decoded = $raw ? @json_decode($raw, true) : null;
    if (!is_array($decoded)) {
        return ['bot_token' => '', 'chat_id' => ''];
    }
    return [
        'bot_token' => trim((string) ($decoded['bot_token'] ?? '')),
        'chat_id' => trim((string) ($decoded['chat_id'] ?? '')),
    ];
}

function grid402_save_telegram_config(string $botToken, string $chatId): bool {
    $path = grid402_telegram_config_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $payload = json_encode([
        'bot_token' => trim($botToken),
        'chat_id' => trim($chatId),
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($payload)) {
        return false;
    }
    return (@file_put_contents($path, $payload, LOCK_EX) !== false);
}

/**
 * Resolve credenciais do Telegram priorizando variaveis de ambiente (.env) com fallback para telegram_config.json.
 */
function grid402_resolve_telegram_credentials(): array {
    $envToken = defined('GRID402_TELEGRAM_BOT_TOKEN') ? GRID402_TELEGRAM_BOT_TOKEN : (string) grid402_env('GRID402_TELEGRAM_BOT_TOKEN', '');
    $envChat = defined('GRID402_TELEGRAM_CHAT_ID') ? GRID402_TELEGRAM_CHAT_ID : (string) grid402_env('GRID402_TELEGRAM_CHAT_ID', '');
    $envToken = trim($envToken);
    $envChat = trim($envChat);

    if ($envToken !== '' and $envChat !== '') {
        return ['token' => $envToken, 'chat_id' => $envChat, 'source' => 'env'];
    }

    $fileCfg = grid402_read_telegram_config();
    $token = $envToken !== '' ? $envToken : $fileCfg['bot_token'];
    $chatId = $envChat !== '' ? $envChat : $fileCfg['chat_id'];
    $source = ($token !== '' and $chatId !== '') ? (($envToken !== '' or $envChat !== '') ? 'mixed' : 'admin_file') : 'none';

    return ['token' => $token, 'chat_id' => $chatId, 'source' => $source];
}

function grid402_record_telegram_status(bool $ok, int $httpCode, string $error, string $service, bool $isTest): void {
    $path = grid402_telegram_status_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $payload = json_encode([
        'ok' => $ok,
        'http_code' => $httpCode,
        'error' => substr($error, 0, 180),
        'service' => $service,
        'is_test' => $isTest,
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (is_string($payload)) {
        @file_put_contents($path, $payload, LOCK_EX);
    }
}

/**
 * Snapshot seguro (sem expor token nem chat_id) da configuracao e ultimo disparo Telegram.
 */
function grid402_telegram_runtime_status(): array {
    $disabled = ((string) grid402_env('GRID402_DISABLE_TELEGRAM', '') === '1');
    $creds = grid402_resolve_telegram_credentials();
    $token = $creds['token'];
    $chatId = $creds['chat_id'];
    $lastStatus = null;
    $path = grid402_telegram_status_path();
    if (is_file($path)) {
        $raw = @file_get_contents($path);
        $decoded = $raw ? @json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $lastStatus = $decoded;
        }
    }
    return [
        'disabled' => $disabled,
        'token_configured' => ($token !== ''),
        'chat_id_configured' => ($chatId !== ''),
        'configured' => (!$disabled and $token !== '' and $chatId !== ''),
        'source' => $creds['source'],
        'last_status' => $lastStatus,
    ];
}

/**
 * Envia codigo OTP de 6 digitos via Telegram para autenticacao de dois fatores (2FA) no portal /admin.
 */
function grid402_send_telegram_admin_otp(string $username, string $otpCode, string $maskedIp): bool {
    if (preg_match('/^\d{6}$/', $otpCode) !== 1) {
        return false;
    }

    // Modo exclusivo de captura local para suite de testes automatizados (loopback estrito)
    $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ((string) grid402_env('GRID402_TEST_OTP_CAPTURE', '') === '1' and in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
        $dir = defined('GRID402_PRIVATE_DIR') ? rtrim((string) GRID402_PRIVATE_DIR, '/\\') : (__DIR__ . '/private_data');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/admin_test_otp.json', (string) json_encode([
            'username' => $username,
            'otp' => $otpCode,
            'timestamp' => time(),
        ], JSON_UNESCAPED_SLASHES), LOCK_EX);
        return true;
    }

    if ((string) grid402_env('GRID402_DISABLE_TELEGRAM', '') === '1') {
        return false;
    }

    $creds = grid402_resolve_telegram_credentials();
    $token = $creds['token'];
    $chatId = $creds['chat_id'];
    if ($token === '' or $chatId === '') {
        return false;
    }

    $safeUser = preg_replace('/[^a-zA-Z0-9_.-]/', '', $username) ?: 'admin';
    $safeIp = preg_replace('/[^a-zA-Z0-9:._-]/', '', $maskedIp) ?: 'unknown';
    $utcNow = gmdate('d/m/Y H:i:s \U\T\C');

    $lines = [
        "🔐 <b>Código de Acesso 2FA - Grid402 Admin</b>",
        "",
        "👤 <b>Operador:</b> <code>{$safeUser}</code>",
        "🔑 <b>Código OTP:</b> <code>{$otpCode}</code>",
        "🌐 <b>Origem:</b> <code>{$safeIp}</code>",
        "⏱ <b>Validade:</b> 5 minutos",
        "📅 <b>Data:</b> {$utcNow}",
    ];
    $payload = json_encode([
        'chat_id' => $chatId,
        'text' => implode("\n", $lines),
        'parse_mode' => 'HTML',
        'disable_web_page_preview' => true,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (!is_string($payload)) {
        return false;
    }

    try {
        $ch = @curl_init("https://api.telegram.org/bot{$token}/sendMessage");
        if (!$ch) {
            return false;
        }
        $curlOpts = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Grid402-Telegram-Notifier/1.0',
        ];
        if (defined('CURLOPT_IPRESOLVE') and defined('CURL_IPRESOLVE_V4')) {
            $curlOpts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        @curl_setopt_array($ch, $curlOpts);
        $rawResp = @curl_exec($ch);
        $httpCode = (int) @curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = (string) @curl_error($ch);
        @curl_close($ch);

        if ($httpCode === 200) {
            grid402_record_telegram_status(true, 200, '', 'admin_2fa', false);
            return true;
        }
        $tgDesc = '';
        if (is_string($rawResp) and $rawResp !== '') {
            $dec = @json_decode($rawResp, true);
            if (is_array($dec) and isset($dec['description'])) {
                $tgDesc = (string) $dec['description'];
            }
        }
        grid402_record_telegram_status(false, $httpCode, $tgDesc !== '' ? $tgDesc : ($curlErr !== '' ? $curlErr : "HTTP {$httpCode}"), 'admin_2fa', false);
        return false;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Envia codigo OTP de 6 digitos via Telegram para recuperacao de senha no portal /admin.
 */
function grid402_send_telegram_admin_recovery_otp(string $username, string $otpCode, string $maskedIp): bool {
    if (preg_match('/^\d{6}$/', $otpCode) !== 1) {
        return false;
    }

    // Modo exclusivo de captura local para suite de testes automatizados (loopback estrito)
    $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ((string) grid402_env('GRID402_TEST_OTP_CAPTURE', '') === '1' and in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
        $dir = defined('GRID402_PRIVATE_DIR') ? rtrim((string) GRID402_PRIVATE_DIR, '/\\') : (__DIR__ . '/private_data');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/admin_test_recovery_otp.json', (string) json_encode([
            'username' => $username,
            'otp' => $otpCode,
            'timestamp' => time(),
        ], JSON_UNESCAPED_SLASHES), LOCK_EX);
        return true;
    }

    if ((string) grid402_env('GRID402_DISABLE_TELEGRAM', '') === '1') {
        return false;
    }

    $creds = grid402_resolve_telegram_credentials();
    $token = $creds['token'];
    $chatId = $creds['chat_id'];
    if ($token === '' or $chatId === '') {
        return false;
    }

    $safeUser = preg_replace('/[^a-zA-Z0-9_.-]/', '', $username) ?: 'admin';
    $safeIp = preg_replace('/[^a-zA-Z0-9:._-]/', '', $maskedIp) ?: 'unknown';
    $utcNow = gmdate('d/m/Y H:i:s \U\T\C');

    $lines = [
        "🚨 <b>Recuperação de Acesso - Grid402 Admin</b>",
        "",
        "👤 <b>Operador:</b> <code>{$safeUser}</code>",
        "🔑 <b>Código de Recuperação:</b> <code>{$otpCode}</code>",
        "🌐 <b>Origem:</b> <code>{$safeIp}</code>",
        "⏱ <b>Validade:</b> 10 minutos",
        "📅 <b>Data:</b> {$utcNow}",
        "",
        "⚠️ <i>Se você não solicitou esta recuperação, ignore este alerta. Nenhuma alteração foi realizada.</i>",
    ];
    $payload = json_encode([
        'chat_id' => $chatId,
        'text' => implode("\n", $lines),
        'parse_mode' => 'HTML',
        'disable_web_page_preview' => true,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (!is_string($payload)) {
        return false;
    }

    try {
        $ch = @curl_init("https://api.telegram.org/bot{$token}/sendMessage");
        if (!$ch) {
            return false;
        }
        $curlOpts = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Grid402-Telegram-Notifier/1.0',
        ];
        if (defined('CURLOPT_IPRESOLVE') and defined('CURL_IPRESOLVE_V4')) {
            $curlOpts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        @curl_setopt_array($ch, $curlOpts);
        $rawResp = @curl_exec($ch);
        $httpCode = (int) @curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = (string) @curl_error($ch);
        @curl_close($ch);

        if ($httpCode === 200) {
            grid402_record_telegram_status(true, 200, '', 'admin_recovery', false);
            return true;
        }
        $tgDesc = '';
        if (is_string($rawResp) and $rawResp !== '') {
            $dec = @json_decode($rawResp, true);
            if (is_array($dec) and isset($dec['description'])) {
                $tgDesc = (string) $dec['description'];
            }
        }
        grid402_record_telegram_status(false, $httpCode, $tgDesc !== '' ? $tgDesc : ($curlErr !== '' ? $curlErr : "HTTP {$httpCode}"), 'admin_recovery', false);
        return false;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Notifica o operador via Telegram que a senha do administrador foi alterada com sucesso via recuperacao.
 */
function grid402_notify_telegram_admin_password_reset(string $username, string $maskedIp): bool {
    if ((string) grid402_env('GRID402_DISABLE_TELEGRAM', '') === '1') {
        return false;
    }
    $creds = grid402_resolve_telegram_credentials();
    $token = $creds['token'];
    $chatId = $creds['chat_id'];
    if ($token === '' or $chatId === '') {
        return false;
    }

    $safeUser = preg_replace('/[^a-zA-Z0-9_.-]/', '', $username) ?: 'admin';
    $safeIp = preg_replace('/[^a-zA-Z0-9:._-]/', '', $maskedIp) ?: 'unknown';
    $utcNow = gmdate('d/m/Y H:i:s \U\T\C');

    $lines = [
        "✅ <b>Senha Redefinida com Sucesso - Grid402 Admin</b>",
        "",
        "👤 <b>Operador:</b> <code>{$safeUser}</code>",
        "🌐 <b>Origem:</b> <code>{$safeIp}</code>",
        "📅 <b>Data:</b> {$utcNow}",
        "",
        "🔒 <i>A senha do painel foi redefinida com sucesso e a sessão administrativa foi liberada.</i>",
    ];
    $payload = json_encode([
        'chat_id' => $chatId,
        'text' => implode("\n", $lines),
        'parse_mode' => 'HTML',
        'disable_web_page_preview' => true,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (!is_string($payload)) {
        return false;
    }

    try {
        $ch = @curl_init("https://api.telegram.org/bot{$token}/sendMessage");
        if (!$ch) {
            return false;
        }
        $curlOpts = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Grid402-Telegram-Notifier/1.0',
        ];
        if (defined('CURLOPT_IPRESOLVE') and defined('CURL_IPRESOLVE_V4')) {
            $curlOpts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        @curl_setopt_array($ch, $curlOpts);
        $res = @curl_exec($ch);
        $httpCode = (int) @curl_getinfo($ch, CURLINFO_HTTP_CODE);
        @curl_close($ch);
        return ($httpCode === 200);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Notificacao em tempo real de micropagamentos x402 no Telegram
 * Disparo nao-bloqueante (IPv4 forcado, timeout curto) com registro de diagnostico sem segredos.
 */
function grid402_notify_telegram_purchase(string $service, float $priceUsdc, string $txHash, bool $isTest = false, string $network = 'base', ?string $countryCode = null): bool {
    $cleanSvc = strtolower(trim($service));
    if ((string) grid402_env('GRID402_DISABLE_TELEGRAM', '') === '1') {
        return false;
    }

    $creds = grid402_resolve_telegram_credentials();
    $token = $creds['token'];
    $chatId = $creds['chat_id'];

    $tgTransport = $GLOBALS['grid402_telegram_http_transport'] ?? null;
    $hasCustomTransport = is_callable($tgTransport);

    if (!$hasCustomTransport and ($token === '' or $chatId === '')) {
        grid402_record_telegram_status(false, 0, 'Credenciais GRID402_TELEGRAM_BOT_TOKEN / GRID402_TELEGRAM_CHAT_ID ausentes neste servidor.', $cleanSvc, $isTest);
        return false;
    }

    $cleanTx = trim($txHash);
    $lowerTx = strtolower($cleanTx);
    if (str_starts_with($lowerTx, 'pass_g402_')) {
        return false;
    }

    $netSlug = grid402_normalize_network_slug($network) ?? 'base';
    $isEvmHash = (preg_match('/^0x[a-f0-9]{64}$/i', $cleanTx) === 1);
    $isSolSig = ($netSlug === 'solana' and grid402_is_valid_solana_signature($cleanTx));
    $isOnChainHash = ($isEvmHash or $isSolSig);
    $isPixOrderRef = (!$isOnChainHash and str_contains($cleanSvc, 'pix/mp') and preg_match('/^[a-zA-Z0-9_-]{4,64}$/', $cleanTx) === 1);
    if (!$isOnChainHash and !$isPixOrderRef) {
        return false;
    }

    $serviceNames = [
        'cnpj' => 'Receita Federal CNPJ',
        'cep' => 'Correios e IBGE Geolocation CEP',
        'forex' => 'Cotacoes de Cambio BRL',
        'crypto' => 'Precos Cripto Spot (BTC, ETH, SOL)',
        'indicators' => 'Indicadores Economicos (Selic, CDI e IPCA)',
        'holidays' => 'Feriados Nacionais e Bancarios ANBIMA',
        'workdays' => 'Calculadora de Dias Uteis Financeiros',
        'dns' => 'Utilitario DNS Avancado',
        'ssl' => 'Auditoria de Certificado SSL e TLS',
        'asn' => 'Roteamento BGP e ASN de Rede',
        'sanctions' => 'Sancoes CGU (CEIS e CNEP)',
        'simples' => 'Simples Nacional e MEI',
        'compliance' => 'Compliance Score 360',
        'lei' => 'Identidade Global GLEIF LEI',
        'ofac' => 'OFAC SDN / ONU e AML Web3',
        'notarize' => 'Notarizacao M2M ECDSA',
        'global-markets' => 'Mercados Globais e Cambio BCE',
        'pass' => 'Session Pass x402',
        'domain-audit' => 'Auditoria Completa de Dominio (DNS + SSL + ASN)',
        'kyb-audit' => 'Auditoria KYB e Compliance (CNPJ + OFAC + LEI)',
        'dossier' => 'Dossie 360 KYB + Veredito IA (CNPJ + Simples + CGU + Score)',
        'market-snapshot' => 'Snapshot Consolidado de Mercado (Forex + Crypto + Indicadores)',
        'token-safety' => 'Auditoria Token Safety (EVM + Solana)',
        'prediction-markets' => 'Mercados de Previsao (Polymarket + Kalshi)',
        'extract' => 'Extracao Estruturada de Dados (URL para JSON)',
        'email-verify' => 'Verificacao de E-mail (MX e Descartaveis)',
        'batch' => 'Execucao Multi-Servico em Lote (POST /batch)',
    ];

    $displayName = $serviceNames[$cleanSvc] ?? ('Servico ' . strtoupper($service));
    $displayPrice = number_format($priceUsdc, 4, '.', '') . ' USDC';
    $nowUtc = gmdate('Y-m-d H:i:s') . ' UTC';

    if (!function_exists('grid402_format_country') and is_file(__DIR__ . '/services/geoip.php')) {
        require_once __DIR__ . '/services/geoip.php';
    }
    $resolvedCountry = function_exists('grid402_normalize_country_code')
        ? grid402_normalize_country_code($countryCode)
        : null;
    if ($resolvedCountry === null and function_exists('grid402_resolve_client_country')) {
        $resolvedCountry = grid402_resolve_client_country(null, !$isTest, $isPixOrderRef ? 'BR' : null);
    }
    $countryInfo = function_exists('grid402_format_country')
        ? grid402_format_country($resolvedCountry)
        : ['label' => '🌐 Não identificado'];
    $countryLabel = (string) ($countryInfo['label'] ?? '🌐 Não identificado');

    $isTestTx = $isTest || ($isOnChainHash and preg_match('/^0x(a{64}|0{64}|f{64}|1{64}|demo)$/i', $cleanTx) === 1);
    $titleHeader = $isTestTx ? "🧪 *TESTE DO SISTEMA: Simulação de Compra no Grid402*" : "💰 *Nova Compra no Grid402!*";

    $netMetaMap = grid402_supported_networks();
    $netMeta = $netMetaMap[$netSlug] ?? $netMetaMap['base'];
    $explorerNames = [
        'base' => 'BaseScan',
        'arbitrum' => 'Arbiscan',
        'polygon' => 'PolygonScan',
        'optimism' => 'Optimistic Etherscan',
        'ethereum' => 'Etherscan',
        'solana' => 'Solscan',
    ];
    $explorerName = $explorerNames[$netSlug] ?? 'Explorer';
    $explorerLink = grid402_explorer_tx_url($netSlug, $cleanTx);

    $netLabel = $isPixOrderRef
        ? 'Pix / Mercado Pago (BRL)'
        : ($netMeta['display_name'] . (!empty($netMeta['chain_id']) ? (' (ChainID ' . $netMeta['chain_id'] . ')') : ''));
    $proofLine = $isPixOrderRef
        ? ("🧾 *Comprovante MP:* `" . $cleanTx . "`")
        : ("🔗 *Transacao:* [" . $explorerName . "](" . $explorerLink . ")");

    $text = $titleHeader . "\n\n"
          . "📦 *Servico:* " . $displayName . "\n"
          . "💵 *Valor:* " . $displayPrice . "\n"
          . "🌍 *Pais:* " . $countryLabel . "\n"
          . "🌐 *Rede:* " . $netLabel . "\n"
          . "🕒 *Data:* " . $nowUtc . "\n"
          . ($isTestTx ? "ℹ️ *Nota:* Disparo originado por teste automatizado.\n" : "")
          . $proofLine;

    $apiUrl = 'https://api.telegram.org/bot' . $token . '/sendMessage';
    $payloadArr = [
        'chat_id' => $chatId,
        'text' => $text,
        'parse_mode' => 'Markdown',
        'disable_web_page_preview' => false,
    ];
    $payloadJson = json_encode($payloadArr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if ($hasCustomTransport) {
        try {
            $tRes = $tgTransport($apiUrl, $payloadArr, (string) $payloadJson);
            $tOk = is_array($tRes) ? !empty($tRes['ok']) : (bool) $tRes;
            $tCode = is_array($tRes) ? (int) ($tRes['http_code'] ?? ($tOk ? 200 : 500)) : ($tOk ? 200 : 500);
            $tErr = is_array($tRes) ? (string) ($tRes['error'] ?? '') : '';
            grid402_record_telegram_status($tOk, $tCode, $tErr, $cleanSvc, $isTestTx);
            return $tOk;
        } catch (Throwable $e) {
            grid402_record_telegram_status(false, 0, $e->getMessage(), $cleanSvc, $isTestTx);
            return false;
        }
    }

    $ch = @curl_init($apiUrl);
    if (!$ch) {
        grid402_record_telegram_status(false, 0, 'curl_init falhou', $cleanSvc, $isTestTx);
        return false;
    }

    @curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payloadJson,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $resp = @curl_exec($ch);
    $curlErr = ($resp === false) ? (string) @curl_error($ch) : '';
    $httpCode = (int) @curl_getinfo($ch, CURLINFO_HTTP_CODE);
    @curl_close($ch);

    $ok = ($httpCode === 200);
    $errMsg = '';
    if (!$ok) {
        $respData = is_string($resp) ? @json_decode($resp, true) : null;
        $tgDesc = is_array($respData) ? (string) ($respData['description'] ?? '') : '';
        $errMsg = $tgDesc !== '' ? $tgDesc : ($curlErr !== '' ? $curlErr : ('HTTP ' . $httpCode));
    }
    grid402_record_telegram_status($ok, $httpCode, $errMsg, $cleanSvc, $isTestTx);

    return $ok;
}
