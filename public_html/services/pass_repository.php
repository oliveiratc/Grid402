<?php
/**
 * Grid402 - Abstração de Persistência e Extrato Zero-PII de Session Passes (Fase 2)
 *
 * Fornece o contrato PassStorageInterface e a implementação padrão Zero-DB
 * (JsonFlockPassRepository) usando JSON + flock() + ring buffer de 200 eventos/passe.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';

if (!defined('GRID402_PASS_STATEMENT_MAX_ENTRIES')) {
    define('GRID402_PASS_STATEMENT_MAX_ENTRIES', 200);
}
if (!defined('GRID402_CREDIT_UNIT_RAW')) {
    define('GRID402_CREDIT_UNIT_RAW', 5000); // 0.0050 USDC = 1 crédito
}
if (!defined('GRID402_SANDBOX_PASS_CREDITS')) {
    define('GRID402_SANDBOX_PASS_CREDITS', 3); // Alinhado ao teto sandbox de 3/dia (nunca multiplicador 100x)
}

/**
 * Contrato de persistência para emissão, consumo, limites e extrato de Session Passes.
 */
interface PassStorageInterface {
    public function issuePass(string $txHash, int $rawUsdcUnits = 50000, bool $isSandbox = false): array;

    public function getPassStatus(string $token): array;

    public function updatePassLimits(string $token, ?int $dailyCreditLimit, ?array $allowedEndpoints = null): array;

    public function consumePass(string $token, int $requiredRawUnits = 5000, ?string $endpointId = null, array $auditContext = []): array;

    public function topUpPass(string $token, int $creditsToAdd, int $extendDays, string $idempotencyRef, array $meta = []): array;

    public function refundPass(string $token, int $creditsToRefund, ?string $endpointId = null, array $auditContext = []): bool;

    public function recordStatementEvent(string $token, array $event): bool;

    public function getStatement(string $token, array $filters = []): array;
}

/**
 * Neutraliza fórmulas de planilha (CSV Injection) conforme OWASP.
 */
function grid402_csv_safe_cell(string $value): string {
    if ($value === '') {
        return '';
    }
    $firstChar = $value[0];
    if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}

/**
 * Serializa uma lista de eventos do extrato em CSV UTF-8 com BOM e proteção anti CSV injection.
 */
function grid402_format_statement_csv(array $entries): string {
    $fp = fopen('php://temp', 'r+');
    if ($fp === false) {
        return '';
    }

    fwrite($fp, "\xEF\xBB\xBF");
    fputcsv($fp, ['ts', 'request_id', 'endpoint', 'outcome', 'http_status', 'credits_debited', 'credits_after', 'usdc_equivalent'], ',', '"', '');

    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $row = [
            grid402_csv_safe_cell((string) ($entry['ts'] ?? '')),
            grid402_csv_safe_cell((string) ($entry['request_id'] ?? '')),
            grid402_csv_safe_cell((string) ($entry['endpoint'] ?? '')),
            grid402_csv_safe_cell((string) ($entry['outcome'] ?? '')),
            (string) (int) ($entry['http_status'] ?? 200),
            (string) (int) ($entry['credits_debited'] ?? 0),
            (string) (int) ($entry['credits_after'] ?? 0),
            grid402_csv_safe_cell((string) ($entry['usdc_equivalent'] ?? '0.0000')),
        ];
        fputcsv($fp, $row, ',', '"', '');
    }

    rewind($fp);
    $csv = (string) stream_get_contents($fp);
    fclose($fp);
    return $csv;
}

/**
 * Implementação padrão Zero-DB usando arquivos JSON sob trava exclusiva flock().
 */
final class JsonFlockPassRepository implements PassStorageInterface {
    private function passesFile(): string {
        return defined('GRID402_FILE_PASSES') ? GRID402_FILE_PASSES : (GRID402_PRIVATE_DIR . '/session_passes.json');
    }

    private function statementsFile(): string {
        $env = (string) grid402_env('GRID402_FILE_PASS_STATEMENTS', '');
        if ($env !== '') {
            return $env;
        }
        return defined('GRID402_FILE_PASS_STATEMENTS')
            ? GRID402_FILE_PASS_STATEMENTS
            : (GRID402_PRIVATE_DIR . '/pass_statements.json');
    }

    private function sanitizeEndpoint(?string $endpoint): string {
        $clean = strtolower(trim((string) $endpoint));
        $clean = preg_replace('/[^a-z0-9_-]/', '', $clean) ?? '';
        if ($clean === '') {
            return 'unknown';
        }
        return substr($clean, 0, 40);
    }

    private function sanitizeRequestId(?string $requestId): string {
        $raw = trim((string) $requestId);
        if ($raw === '' && function_exists('grid402_get_request_id')) {
            $raw = grid402_get_request_id();
        }
        $clean = preg_replace('/[\r\n\t]/', '', $raw) ?? '';
        if ($clean === '') {
            try {
                return 'g402_' . bin2hex(random_bytes(8));
            } catch (Throwable $e) {
                return 'g402_' . substr(md5((string) microtime(true) . mt_rand()), 0, 16);
            }
        }
        return substr($clean, 0, 64);
    }

    private function ensureDir(string $file): void {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    private function statementEntry(array $event): array {
        $allowedOutcomes = ['consumed', 'refunded', 'endpoint_restricted', 'daily_limit_exceeded', 'idempotent_replay', 'topup', 'subscription_renewal'];
        $outcome = strtolower(trim((string) ($event['outcome'] ?? 'consumed')));
        if (!in_array($outcome, $allowedOutcomes, true)) {
            $outcome = 'consumed';
        }

        $creditsDebited = max(0, (int) ($event['credits_debited'] ?? 0));
        $creditsCredited = max(0, (int) ($event['credits_credited'] ?? 0));
        $creditsAfter = max(0, (int) ($event['credits_after'] ?? 0));
        $usdcBaseCredits = $creditsCredited > 0 ? $creditsCredited : $creditsDebited;

        $sanitizedEntry = [
            'ts' => gmdate('Y-m-d\TH:i:s\Z', (int) ($event['ts_epoch'] ?? time())),
            'request_id' => $this->sanitizeRequestId(isset($event['request_id']) ? (string) $event['request_id'] : null),
            'endpoint' => $this->sanitizeEndpoint($event['endpoint'] ?? 'unknown'),
            'credits_debited' => $creditsDebited,
            'credits_after' => $creditsAfter,
            'usdc_equivalent' => number_format($usdcBaseCredits * 0.005, 4, '.', ''),
            'http_status' => (int) ($event['http_status'] ?? 200),
            'outcome' => $outcome,
        ];
        if ($creditsCredited > 0) {
            $sanitizedEntry['credits_credited'] = $creditsCredited;
        }
        return $sanitizedEntry;
    }

    private function appendStatementEntry(string $passId, array $event): bool {
        $file = $this->statementsFile();
        $this->ensureDir($file);

        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return false;
        }

        $ok = false;
        if (flock($fp, LOCK_EX)) {
            $read = grid402_read_locked_json_strict($fp, []);
            if (empty($read['ok'])) {
                flock($fp, LOCK_UN);
                fclose($fp);
                return false;
            }
            $store = $read['data'];
            $list = (isset($store[$passId]) && is_array($store[$passId])) ? $store[$passId] : [];

            $sanitizedEntry = $this->statementEntry($event);

            $list[] = $sanitizedEntry;
            $maxEntries = defined('GRID402_PASS_STATEMENT_MAX_ENTRIES') ? (int) GRID402_PASS_STATEMENT_MAX_ENTRIES : 200;
            if (count($list) > $maxEntries) {
                $list = array_slice($list, -$maxEntries);
            }
            $store[$passId] = $list;

            $ok = grid402_write_locked_json($fp, $store, JSON_UNESCAPED_SLASHES);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
        return $ok;
    }

    private function purgeStatementsForPasses(array $purgedPassIds): void {
        if (empty($purgedPassIds)) {
            return;
        }
        $file = $this->statementsFile();
        if (!is_file($file)) {
            return;
        }
        $fp = @fopen($file, 'c+');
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
            $store = $read['data'];
            $changed = false;
            foreach ($purgedPassIds as $pid) {
                if (isset($store[$pid])) {
                    unset($store[$pid]);
                    $changed = true;
                }
            }
            if ($changed) {
                grid402_write_locked_json($fp, $store, JSON_UNESCAPED_SLASHES);
            }
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    public function issuePass(string $txHash, int $rawUsdcUnits = 50000, bool $isSandbox = false): array {
        return $this->issueConfiguredPass($txHash, $rawUsdcUnits, $isSandbox);
    }

    private function issueConfiguredPass(string $txHash, int $rawUsdcUnits, bool $isSandbox, ?array $exact = null): array {
        $file = $this->passesFile();
        $this->ensureDir($file);

        $creditUnitRaw = defined('GRID402_CREDIT_UNIT_RAW') ? max(1, (int) GRID402_CREDIT_UNIT_RAW) : 5000;
        $validityDays = 180;
        $tier = 'standard';
        if ($isSandbox) {
            $sandboxCap = defined('GRID402_SANDBOX_PASS_CREDITS') ? (int) GRID402_SANDBOX_PASS_CREDITS : 3;
            $credits = max(1, min(3, $sandboxCap));
            $tier = 'sandbox';
            $validityDays = 1 / 24;
        } else {
            if ($rawUsdcUnits < $creditUnitRaw) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Valor mínimo para emissão de Session Pass é %d raw units (%.4f USDC = 1 crédito). Recebido: %d raw units.',
                        $creditUnitRaw,
                        $creditUnitRaw / 1e6,
                        $rawUsdcUnits
                    )
                );
            }
            if ($rawUsdcUnits >= 20000000) {
                $baseCredits = intdiv($rawUsdcUnits, $creditUnitRaw);
                $bonusCredits = intdiv($baseCredits, 2); // +50% bonus (20 USDC -> 4.000 base + 2.000 bonus = 6.000)
                $credits = max(6000, $baseCredits + max(2000, $bonusCredits));
                $tier = 'fleet';
                $validityDays = 365;
            } elseif ($rawUsdcUnits >= 5000000) {
                $baseCredits = intdiv($rawUsdcUnits, $creditUnitRaw);
                $bonusCredits = intdiv($baseCredits, 5); // +20% bonus (5 USDC -> 1.000 base + 200 bonus = 1.200)
                $credits = max(1200, $baseCredits + max(200, $bonusCredits));
                $tier = 'pro';
                $validityDays = 180;
            } elseif ($rawUsdcUnits >= 2000000) {
                $credits = intdiv($rawUsdcUnits, $creditUnitRaw);
                $tier = 'starter';
                $validityDays = 180;
            } else {
                $credits = intdiv($rawUsdcUnits, $creditUnitRaw);
                $tier = 'standard';
                $validityDays = 180;
            }
        }
        $usdcAmount = $isSandbox ? '0.0000 (Sandbox)' : number_format($rawUsdcUnits / 1e6, 4, '.', '');
        if ($exact !== null) {
            $credits = $exact['credits'];
            $validityDays = $exact['validity_days'];
            $tier = $exact['tier'];
            if (!$isSandbox) {
                $usdcAmount = number_format($exact['usdc_amount'], 4, '.', '');
            }
        }
        $now = time();
        $expiresAt = $now + (int) round($validityDays * 86400);

        $rawTxTrimmed = trim($txHash);
        $isSolanaTxInput = (bool) preg_match('/^(?:solana:)?[1-9A-HJ-NP-Za-km-z]{64,90}$/', $rawTxTrimmed);
        if ($isSolanaTxInput) {
            // Assinaturas Solana (Base58) sao case-sensitive: preserva caixa original da assinatura
            $cleanTx = str_starts_with(strtolower($rawTxTrimmed), 'solana:')
                ? ('solana:' . substr($rawTxTrimmed, 7))
                : $rawTxTrimmed;
        } else {
            $cleanTx = strtolower($rawTxTrimmed);
        }

        // Defesa em profundidade (V-01): deduplicação por IP/dia para chamadas sandbox genéricas ('demo'/'sandbox'/vazio)
        if ($isSandbox && ($cleanTx === '' || $cleanTx === 'demo' || $cleanTx === 'sandbox')) {
            $sbxIp = function_exists('grid402_get_trusted_client_ip')
                ? grid402_get_trusted_client_ip()
                : (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
            $sbxIpHmac = substr(hash_hmac('sha256', strtolower(trim($sbxIp)), grid402_pass_secret()), 0, 16);
            $cleanTx = 'sandbox_day:' . gmdate('Y-m-d', $now) . ':' . $sbxIpHmac;
        }

        // Gate anti-passe-fantasma: leitura com LOCK_SH antes de adquirir LOCK_EX em session_passes.json (nunca 2 locks simultaneos)
        $isTestEnv = (php_sapi_name() === 'cli') || function_exists('t_bootstrap') || defined('GRID402_TEST_MODE') || defined('GRID402_TESTING');
        $requireUsedTxGate = false;
        $usedTxGateVerified = true;
        if (!$isTestEnv && !$isSandbox && $cleanTx !== '') {
            $isEvmTx = (bool) preg_match('/^(?:(?:base|arbitrum|polygon|optimism|ethereum|incentiv):)?0x[a-f0-9]{64}$/', $cleanTx);
            if ($isEvmTx || $isSolanaTxInput) {
                $requireUsedTxGate = true;
                $usedTxGateVerified = false;
                $usedTxsFile = defined('GRID402_FILE_USED_TXS') ? GRID402_FILE_USED_TXS : (GRID402_PRIVATE_DIR . '/used_txs.json');
                if (file_exists($usedTxsFile)) {
                    $ufp = @fopen($usedTxsFile, 'r');
                    if ($ufp) {
                        if (flock($ufp, LOCK_SH)) {
                            $txRead = grid402_read_locked_json_strict($ufp, []);
                            flock($ufp, LOCK_UN);
                            if (!empty($txRead['ok'])) {
                                $txs = $txRead['data'];
                                $usedTxGateVerified = isset($txs[$cleanTx])
                                    || ($isSolanaTxInput && !str_starts_with($cleanTx, 'solana:') && isset($txs['solana:' . $cleanTx]))
                                    || ($isSolanaTxInput && str_starts_with($cleanTx, 'solana:') && isset($txs[substr($cleanTx, 7)]))
                                    || isset($txs[strtolower($cleanTx)]);
                            }
                        }
                        fclose($ufp);
                    }
                }
            }
        }

        $fp = fopen($file, 'c+');
        if (!$fp) {
            throw new RuntimeException('Não foi possível acessar o armazenamento de passes de sessão.');
        }

        $record = null;
        $purgedPassIds = [];
        try {
            if (flock($fp, LOCK_EX)) {
                try {
                    $read = grid402_read_locked_json_strict($fp, []);
                    if (empty($read['ok'])) {
                        throw new RuntimeException('Armazenamento de Session Passes corrompido ou ilegivel.');
                    }
                    $store = $read['data'];

                    if ($cleanTx !== '') {
                        foreach ($store as $entry) {
                            if (!is_array($entry)) {
                                continue;
                            }
                            $storedTx = (string) ($entry['tx_hash'] ?? '');
                            if ($storedTx === $cleanTx || (!$isSolanaTxInput && strtolower($storedTx) === $cleanTx)) {
                                $record = grid402_normalize_pass_entry($entry);
                                break;
                            }
                        }
                    }

                    if ($requireUsedTxGate && $record === null && !$usedTxGateVerified) {
                        throw new RuntimeException('Transação não verificada on-chain. O hash ' . $txHash . ' não foi validado contra a blockchain. Emissão de pass negada.');
                    }

                    if ($record === null) {
                        $prefix = $isSandbox ? 'demo' : 'live';
                        $passId = $prefix . bin2hex(random_bytes(6));
                        $hmac = grid402_pass_sign_id($passId);
                        $token = "pass_g402_{$passId}_{$hmac}";

                        $record = [
                            'pass_id' => $passId,
                            'pass_token' => $token,
                            'tier' => $tier,
                            'mode' => $isSandbox ? 'sandbox' : 'production',
                            'tx_hash' => $cleanTx,
                            'usdc_deposited' => $usdcAmount,
                            'credit_scale' => 'v2_5000',
                            'credits_total' => $credits,
                            'credits_remaining' => $credits,
                            'credits_used_today' => 0,
                            'usage_day_utc' => gmdate('Y-m-d', $now),
                            'daily_credit_limit' => $isSandbox && $exact === null ? $credits : null,
                            'locked_limits' => $isSandbox && $exact === null,
                            'allowed_endpoints' => [],
                            'issued_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
                            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expiresAt),
                            'expires_epoch' => $expiresAt,
                            'usage_count' => 0,
                        ];

                        if ($exact !== null && !empty($exact['allowed_endpoints']) && is_array($exact['allowed_endpoints'])) {
                            $cleanEpList = [];
                            foreach ($exact['allowed_endpoints'] as $epItem) {
                                $epClean = strtolower(trim((string) $epItem));
                                if ($epClean !== '') {
                                    $cleanEpList[] = $epClean;
                                }
                            }
                            $record['allowed_endpoints'] = array_values(array_unique($cleanEpList));
                        }
                        if ($exact !== null && isset($exact['locked_limits'])) {
                            $record['locked_limits'] = (bool) $exact['locked_limits'];
                        }

                        // The opening statement belongs to the issuance itself, not to each payment notification.
                        if ($exact !== null && $exact['statement'] !== null) {
                            $record['opening_statement'] = $this->statementEntry([
                                'ts_epoch' => $now,
                                'endpoint' => $exact['statement']['endpoint'],
                                'outcome' => $exact['statement']['outcome'],
                                'credits_credited' => $credits,
                                'credits_after' => $credits,
                                'http_status' => 200,
                            ]);
                        }
                        $cleaned = [];
                        foreach ($store as $k => $v) {
                            if ((int) ($v['expires_epoch'] ?? 0) > ($now - 604800)) {
                                $cleaned[$k] = $v;
                            } else {
                                $purgedPassIds[] = (string) $k;
                            }
                        }
                        $cleaned[$passId] = $record;

                        if (!grid402_write_locked_json($fp, $cleaned)) {
                            throw new RuntimeException('Falha atomica ao persistir armazenamento de Session Pass.');
                        }
                    }
                } finally {
                    flock($fp, LOCK_UN);
                }
            }
        } finally {
            fclose($fp);
        }

        // Limpa extratos órfãos apenas após fechar o lock de session_passes.json
        $this->purgeStatementsForPasses($purgedPassIds);

        return [
            'service' => 'pass',
            'status' => 'ACTIVE',
            'tier' => $record['tier'] ?? 'standard',
            'pass_token' => $record['pass_token'],
            'mode' => $record['mode'],
            'credits_total' => $record['credits_total'],
            'credits_remaining' => $record['credits_remaining'],
            'usdc_deposited' => $record['usdc_deposited'],
            'issued_at' => $record['issued_at'],
            'expires_at' => $record['expires_at'],
            'expires_epoch' => $record['expires_epoch'] ?? 0,
            'validity_days' => $exact['requested_validity_days'] ?? ($isSandbox ? 0 : (int) round($validityDays)),
            'usage_instructions' => [
                'header' => 'X-Payment: ' . $record['pass_token'],
                'credit_rates' => [
                    'standard_0.0050_usdc' => '1 credit (forex, crypto, dns, ssl, asn, cep, indicators, bcb-sgs, inflation-br, macro-br, holidays, workdays, notarize, global-markets, extract, email-verify, vuln-audit, chain-telemetry)',
                    'registry_0.0050_cached_0.0100_fresh' => '1 credit cached / 2 credits ?fresh=1 (cnpj, sanctions)',
                'registry_0.0100_usdc' => '2 credits (lei, abn, simples, prediction-markets, sec-company)',
                    'bundle_0.0150_usdc' => '3 credits (domain-audit, market-snapshot, token-safety)',
                    'ofac_0.0200_usdc' => '4 credits (ofac)',
                    'kyb_bundle_0.0250_usdc' => '5 credits (kyb-audit)',
                    'score360_0.0300_usdc' => '6 credits (compliance)',
                    'dossier360_0.0500_usdc' => '10 credits (dossier)',
                    'batch_dynamic' => 'sum of 1 to 5 sub-service items (POST /api/v1/batch)',
                ],
                'check_balance_url' => GRID402_CANONICAL_DOMAIN . '/api/v1/pass/balance',
                'check_statement_url' => GRID402_CANONICAL_DOMAIN . '/api/v1/pass/statement',
            ],
        ];
    }

    /**
     * Busca um Session Pass existente pelo tx_hash/lock_key (somente leitura LOCK_SH) para idempotência.
     */
    public function findPassByTxHash(string $txHash): ?array {
        $rawTxTrimmed = trim($txHash);
        if ($rawTxTrimmed === '') {
            return null;
        }
        $file = $this->passesFile();
        if (!file_exists($file)) {
            return null;
        }

        $isSolanaTxInput = (bool) preg_match('/^(?:solana:)?[1-9A-HJ-NP-Za-km-z]{64,90}$/', $rawTxTrimmed);
        if ($isSolanaTxInput) {
            $cleanTx = str_starts_with(strtolower($rawTxTrimmed), 'solana:')
                ? ('solana:' . substr($rawTxTrimmed, 7))
                : $rawTxTrimmed;
            $altSolTx = str_starts_with($cleanTx, 'solana:')
                ? substr($cleanTx, 7)
                : ('solana:' . $cleanTx);
        } else {
            $cleanTx = strtolower($rawTxTrimmed);
            $altSolTx = null;
        }

        $fp = @fopen($file, 'r');
        $store = [];
        if ($fp && flock($fp, LOCK_SH)) {
            $store = grid402_read_locked_json($fp, []);
            flock($fp, LOCK_UN);
        }
        if ($fp) {
            fclose($fp);
        }

        foreach ($store as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $storedTx = (string) ($entry['tx_hash'] ?? '');
            if ($storedTx === '') {
                continue;
            }
            if ($isSolanaTxInput) {
                if ($storedTx === $cleanTx || ($altSolTx !== null && $storedTx === $altSolTx)) {
                    return grid402_normalize_pass_entry($entry);
                }
            } else {
                if (strtolower($storedTx) === $cleanTx) {
                    return grid402_normalize_pass_entry($entry);
                }
            }
        }
        return null;
    }

    public function getPassStatus(string $token): array {
        return $this->readPassStatus($token);
    }

    private function readPassStatus(string $token, ?array &$openingStatement = null): array {
        $passId = grid402_pass_verify_token_format($token);
        if ($passId === null) {
            return [
                'ok' => false,
                'valid' => false,
                'code' => 400,
                'error' => 'InvalidPassTokenFormat',
                'message' => 'Formato de token inválido ou assinatura criptográfica HMAC incorreta.',
            ];
        }

        $file = $this->passesFile();
        if (!file_exists($file)) {
            return [
                'ok' => false,
                'valid' => false,
                'code' => 404,
                'error' => 'PassNotFound',
                'message' => 'Passe de sessão não encontrado ou expirado.',
            ];
        }

        $fp = @fopen($file, 'r');
        $store = [];
        if ($fp && flock($fp, LOCK_SH)) {
            $store = grid402_read_locked_json($fp, []);
            flock($fp, LOCK_UN);
        }
        if ($fp) {
            fclose($fp);
        }

        if (!isset($store[$passId])) {
            return [
                'ok' => false,
                'valid' => false,
                'code' => 404,
                'error' => 'PassNotFound',
                'message' => 'Passe de sessão não localizado no registro ativo.',
            ];
        }

        $entry = grid402_normalize_pass_entry($store[$passId]);
        $openingStatement = is_array($entry['opening_statement'] ?? null) ? $entry['opening_statement'] : null;
        $now = time();
        $isExpired = $now > (int) ($entry['expires_epoch'] ?? 0);
        $remaining = (int) ($entry['credits_remaining'] ?? 0);
        $tierLower = strtolower(trim((string) ($entry['tier'] ?? 'standard')));
        $lockedLimits = !empty($entry['locked_limits'])
            || str_starts_with($tierLower, 'promo_')
            || (($entry['mode'] ?? '') === 'sandbox');

        return [
            'ok' => true,
            'valid' => true,
            'pass_id' => $passId,
            'service' => 'pass',
            'tier' => $entry['tier'] ?? 'standard',
            'status' => ($isExpired ? 'EXPIRED' : ($remaining > 0 ? 'ACTIVE' : 'DEPLETED')),
            'active' => (!$isExpired && $remaining > 0),
            'pass_token' => $entry['pass_token'],
            'mode' => $entry['mode'] ?? 'production',
            'credits_total' => (int) ($entry['credits_total'] ?? 0),
            'credits_remaining' => $remaining,
            'credits_used_today' => (int) ($entry['credits_used_today'] ?? 0),
            'daily_credit_limit' => isset($entry['daily_credit_limit']) && $entry['daily_credit_limit'] !== null ? (int) $entry['daily_credit_limit'] : null,
            'locked_limits' => $lockedLimits,
            'allowed_endpoints' => is_array($entry['allowed_endpoints'] ?? null) ? array_values($entry['allowed_endpoints']) : [],
            'usage_count' => (int) ($entry['usage_count'] ?? 0),
            'issued_at' => $entry['issued_at'] ?? null,
            'expires_at' => $entry['expires_at'] ?? null,
            'expires_epoch' => (int) ($entry['expires_epoch'] ?? 0),
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $now),
        ];
    }

    public function updatePassLimits(string $token, ?int $dailyCreditLimit, ?array $allowedEndpoints = null): array {
        $passId = grid402_pass_verify_token_format($token);
        if ($passId === null) {
            return [
                'ok' => false,
                'valid' => false,
                'code' => 400,
                'error' => 'InvalidPassTokenFormat',
                'message' => 'Token de Session Pass inválido.',
            ];
        }

        $file = $this->passesFile();
        if (!file_exists($file)) {
            return [
                'ok' => false,
                'valid' => false,
                'code' => 404,
                'error' => 'PassNotFound',
                'message' => 'Passe de sessão não encontrado.',
            ];
        }

        $fp = fopen($file, 'c+');
        if (!$fp) {
            return ['ok' => false, 'valid' => false, 'code' => 500, 'error' => 'StorageError', 'message' => 'Falha ao acessar armazenamento de passes.'];
        }

        $updated = null;
        $lockedRejected = false;
        try {
            if (flock($fp, LOCK_EX)) {
                try {
                    $read = grid402_read_locked_json_strict($fp, []);
                    if (empty($read['ok'])) {
                        throw new RuntimeException('Armazenamento de Session Passes corrompido ou ilegivel.');
                    }
                    $store = $read['data'];

                    if (isset($store[$passId])) {
                        $entry = grid402_normalize_pass_entry($store[$passId]);
                        $tierLower = strtolower(trim((string) ($entry['tier'] ?? '')));
                        $isLocked = !empty($entry['locked_limits'])
                            || str_starts_with($tierLower, 'promo_')
                            || (($entry['mode'] ?? '') === 'sandbox');
                        if ($isLocked) {
                            $lockedRejected = true;
                        } else {
                            if ($dailyCreditLimit !== null) {
                                $entry['daily_credit_limit'] = $dailyCreditLimit > 0 ? $dailyCreditLimit : null;
                            }
                            if ($allowedEndpoints !== null) {
                                $cleanList = [];
                                foreach ($allowedEndpoints as $ep) {
                                    $epClean = strtolower(trim((string) $ep));
                                    if ($epClean !== '') {
                                        $cleanList[] = $epClean;
                                    }
                                }
                                $entry['allowed_endpoints'] = array_values(array_unique($cleanList));
                            }
                            $store[$passId] = $entry;

                            if (!grid402_write_locked_json($fp, $store)) {
                                throw new RuntimeException('Falha atomica ao persistir armazenamento de Session Pass.');
                            }
                            $updated = $entry;
                        }
                    }
                } finally {
                    flock($fp, LOCK_UN);
                }
            }
        } finally {
            fclose($fp);
        }

        if ($lockedRejected) {
            return [
                'ok' => false,
                'valid' => false,
                'code' => 403,
                'error' => 'PassLimitsLocked',
                'message' => 'Spend Controls de passes promocionais ou sandbox são bloqueados pelo emissor e não podem ser removidos ou alterados.',
            ];
        }

        if ($updated === null) {
            return ['ok' => false, 'valid' => false, 'code' => 404, 'error' => 'PassNotFound', 'message' => 'Passe não encontrado.'];
        }

        return $this->getPassStatus($token);
    }

    public function consumePass(string $token, int $requiredRawUnits = 5000, ?string $endpointId = null, array $auditContext = []): array {
        $passId = grid402_pass_verify_token_format($token);
        if ($passId === null) {
            return [
                'valid' => false,
                'code' => 403,
                'reason' => 'Token de Session Pass inválido ou assinatura HMAC rejeitada pelo Oráculo.',
            ];
        }

        $creditsNeeded = max(1, intdiv($requiredRawUnits, 5000));
        $file = $this->passesFile();
        if (!file_exists($file)) {
            return [
                'valid' => false,
                'code' => 402,
                'reason' => 'Passe de sessão não encontrado. Emita um novo passe em /api/v1/pass.',
            ];
        }

        $fp = fopen($file, 'c+');
        if (!$fp) {
            return [
                'valid' => false,
                'code' => 500,
                'reason' => 'Erro interno ao validar armazenamento de passes.',
            ];
        }

        $result = [
            'valid' => false,
            'code' => 402,
            'reason' => 'Passe não encontrado.',
        ];
        $pendingStatementEvent = null;

        if (flock($fp, LOCK_EX)) {
            $read = grid402_read_locked_json_strict($fp, []);
            if (empty($read['ok'])) {
                flock($fp, LOCK_UN);
                fclose($fp);
                return [
                    'valid' => false,
                    'code' => 500,
                    'reason' => 'Armazenamento de passes corrompido ou ilegivel.',
                ];
            }
            $store = $read['data'];

            if (!isset($store[$passId])) {
                $result = [
                    'valid' => false,
                    'code' => 402,
                    'reason' => 'Passe de sessão não encontrado ou já expurgado.',
                ];
            } else {
                $entry = grid402_normalize_pass_entry($store[$passId]);
                $now = time();
                $expiresEpoch = (int) ($entry['expires_epoch'] ?? 0);
                $remaining = (int) ($entry['credits_remaining'] ?? 0);
                $usedToday = (int) ($entry['credits_used_today'] ?? 0);
                $dailyLimit = isset($entry['daily_credit_limit']) && $entry['daily_credit_limit'] !== null ? (int) $entry['daily_credit_limit'] : null;
                $allowedEndpoints = is_array($entry['allowed_endpoints'] ?? null) ? $entry['allowed_endpoints'] : [];
                $reqId = $auditContext['request_id'] ?? null;
                $loteOperation = $auditContext['lote_operation'] ?? null;
                $loteOperations = $entry['lote_operations'] ?? [];

                if ($now > $expiresEpoch) {
                    $result = [
                        'valid' => false,
                        'code' => 402,
                        'reason' => 'Este Session Pass expirou em ' . ($entry['expires_at'] ?? 'data anterior') . '. Recarregue em /api/v1/pass.',
                    ];
                } elseif (!empty($allowedEndpoints) && $endpointId !== null && $endpointId !== '' && !in_array(strtolower($endpointId), $allowedEndpoints, true)) {
                    $result = [
                        'valid' => false,
                        'code' => 403,
                        'category' => 'endpoint_restricted',
                        'error' => 'PassEndpointRestricted',
                        'reason' => "Este Session Pass possui Spend Control ativo e não está autorizado para o endpoint '{$endpointId}'.",
                        'allowed_endpoints' => $allowedEndpoints,
                    ];
                    $pendingStatementEvent = [
                        'ts_epoch' => $now,
                        'request_id' => $reqId,
                        'endpoint' => $endpointId,
                        'credits_debited' => 0,
                        'credits_after' => $remaining,
                        'http_status' => 403,
                        'outcome' => 'endpoint_restricted',
                    ];
                } elseif ($loteOperation !== null && isset($loteOperations[$loteOperation])) {
                    // O gateway já tentou reproduzir a resposta assinada. Se ela ainda não
                    // existe ou expirou, a operação original continua protegida contra débito.
                    $result = [
                        'valid' => false,
                        'code' => 409,
                        'error' => 'BatchOperationAlreadyDebited',
                        'reason' => 'O débito desta consulta já foi registrado. Não houve nova cobrança.',
                    ];
                } elseif ($dailyLimit !== null && $dailyLimit > 0 && ($usedToday + $creditsNeeded) > $dailyLimit) {
                    $result = [
                        'valid' => false,
                        'code' => 429,
                        'category' => 'daily_limit_exceeded',
                        'error' => 'PassDailyLimitExceeded',
                        'retry_after' => max(60, strtotime('tomorrow 00:00:00 UTC') - $now),
                        'reason' => "Limite diário de gasto (Spend Control) atingido para este Session Pass: usados {$usedToday}/{$dailyLimit} crédito(s) hoje (UTC).",
                        'daily_credit_limit' => $dailyLimit,
                        'credits_used_today' => $usedToday,
                        'credits_remaining' => $remaining,
                    ];
                    $pendingStatementEvent = [
                        'ts_epoch' => $now,
                        'request_id' => $reqId,
                        'endpoint' => $endpointId ?? 'unknown',
                        'credits_debited' => 0,
                        'credits_after' => $remaining,
                        'http_status' => 429,
                        'outcome' => 'daily_limit_exceeded',
                    ];
                } elseif ($remaining < $creditsNeeded) {
                    $result = [
                        'valid' => false,
                        'code' => 402,
                        'reason' => "Saldo insuficiente no Session Pass: restam {$remaining} crédito(s), mas este serviço requer {$creditsNeeded} crédito(s).",
                    ];
                } else {
                    $entry['credits_remaining'] = $remaining - $creditsNeeded;
                    $entry['credits_used_today'] = $usedToday + $creditsNeeded;
                    $entry['usage_count'] = (int) ($entry['usage_count'] ?? 0) + 1;
                    $entry['last_used_at'] = gmdate('Y-m-d\TH:i:s\Z', $now);
                    if ($loteOperations !== [] || $loteOperation !== null) {
                        $loteOperations = array_filter($loteOperations, static fn($expiry) => $expiry > $now);
                        if ($loteOperation !== null) {
                            $loteOperations[$loteOperation] = $auditContext['lote_expires_at'];
                        }
                        $entry['lote_operations'] = $loteOperations;
                    }
                    $store[$passId] = $entry;

                    if (!grid402_write_locked_json($fp, $store)) {
                        flock($fp, LOCK_UN);
                        fclose($fp);
                        throw new RuntimeException('Falha atomica ao persistir armazenamento de Session Pass.');
                    }

                    $isSandbox = (($entry['mode'] ?? '') === 'sandbox');
                    $result = [
                        'valid' => true,
                        'sandbox' => $isSandbox,
                        'source' => $isSandbox ? 'sandbox' : 'pass',
                        'session_pass' => true,
                        'pass_id' => $passId,
                        'tier' => $entry['tier'] ?? 'standard',
                        'pass_activity_class' => grid402_pass_activity_class($entry),
                        'credits_debited' => $creditsNeeded,
                        'credits_total' => (int) $entry['credits_total'],
                        'credits_remaining' => $entry['credits_remaining'],
                        'credits_used_today' => $entry['credits_used_today'],
                        'daily_credit_limit' => $dailyLimit,
                        'code' => 200,
                        'reason' => 'Autenticado instantaneamente via x402 Prepaid Session Pass.',
                    ];
                    $pendingStatementEvent = [
                        'ts_epoch' => $now,
                        'request_id' => $reqId,
                        'endpoint' => $endpointId ?? 'unknown',
                        'credits_debited' => $creditsNeeded,
                        'credits_after' => $entry['credits_remaining'],
                        'http_status' => 200,
                        'outcome' => 'consumed',
                    ];
                }
            }

            flock($fp, LOCK_UN);
        }
        fclose($fp);

        // Mantem ordenamento seguro: grava extrato somente apos fechar o lock de session_passes.json
        if ($pendingStatementEvent !== null) {
            $this->appendStatementEntry($passId, $pendingStatementEvent);
        }

        return $result;
    }

    public function topUpPass(string $token, int $creditsToAdd, int $extendDays, string $idempotencyRef, array $meta = []): array {
        if ($creditsToAdd <= 0) {
            return ['ok' => false, 'code' => 400, 'error' => 'InvalidCreditsAmount', 'message' => 'A quantidade de créditos para recarga deve ser positiva.'];
        }
        $extendDays = max(0, $extendDays);
        $passId = grid402_pass_verify_token_format($token);
        if ($passId === null) {
            return ['ok' => false, 'code' => 400, 'error' => 'InvalidPassToken', 'message' => 'Token de Session Pass inválido ou assinatura HMAC rejeitada.'];
        }

        $file = $this->passesFile();
        if (!file_exists($file)) {
            return ['ok' => false, 'code' => 404, 'error' => 'PassNotFound', 'message' => 'Session Pass não encontrado.'];
        }

        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return ['ok' => false, 'code' => 500, 'error' => 'StorageError', 'message' => 'Falha ao acessar armazenamento de Session Passes.'];
        }

        $cleanRef = substr(trim($idempotencyRef), 0, 128);
        $now = time();
        $out = ['ok' => false, 'code' => 404, 'error' => 'PassNotFound', 'message' => 'Session Pass não encontrado.'];
        $statementEvent = null;

        try {
            if (flock($fp, LOCK_EX)) {
                try {
                    $read = grid402_read_locked_json_strict($fp, []);
                    if (empty($read['ok'])) {
                        throw new RuntimeException('Armazenamento de Session Passes corrompido ou ilegivel.');
                    }
                    $store = $read['data'];
                    if (isset($store[$passId]) && is_array($store[$passId])) {
                        $entry = grid402_normalize_pass_entry($store[$passId]);
                        $topupRefs = isset($entry['topup_refs']) && is_array($entry['topup_refs']) ? $entry['topup_refs'] : [];

                        if ($cleanRef !== '' && isset($topupRefs[$cleanRef]) && is_array($topupRefs[$cleanRef])) {
                            $out = [
                                'ok' => true,
                                'code' => 200,
                                'idempotent' => true,
                                'topup_applied' => true,
                                'pass_id' => $passId,
                                'pass_token' => (string) ($entry['pass_token'] ?? strtolower(trim($token))),
                                'tier' => (string) ($entry['tier'] ?? 'standard'),
                                'credits_added' => (int) ($topupRefs[$cleanRef]['credits'] ?? $creditsToAdd),
                                'credits_total' => (int) ($entry['credits_total'] ?? 0),
                                'credits_remaining' => (int) ($entry['credits_remaining'] ?? 0),
                                'expires_at' => (string) ($entry['expires_at'] ?? ''),
                            ];
                        } else {
                            $entry['credits_total'] = max(0, (int) ($entry['credits_total'] ?? 0)) + $creditsToAdd;
                            $entry['credits_remaining'] = max(0, (int) ($entry['credits_remaining'] ?? 0)) + $creditsToAdd;

                            $currentExp = (int) ($entry['expires_epoch'] ?? 0);
                            if ($currentExp <= 0 && !empty($entry['expires_at'])) {
                                $parsedExp = strtotime((string) $entry['expires_at']);
                                if ($parsedExp !== false) {
                                    $currentExp = (int) $parsedExp;
                                }
                            }
                            $newExp = max($currentExp, $now + ($extendDays * 86400));
                            $entry['expires_epoch'] = $newExp;
                            $entry['expires_at'] = gmdate('Y-m-d\TH:i:s\Z', $newExp);
                            $entry['topups_count'] = (int) ($entry['topups_count'] ?? 0) + 1;
                            $entry['last_topup_at'] = gmdate('Y-m-d\TH:i:s\Z', $now);

                            if ($cleanRef !== '') {
                                $topupRefs[$cleanRef] = [
                                    'credits' => $creditsToAdd,
                                    'ts' => gmdate('Y-m-d\TH:i:s\Z', $now),
                                ];
                                if (count($topupRefs) > 100) {
                                    $topupRefs = array_slice($topupRefs, -100, null, true);
                                }
                                $entry['topup_refs'] = $topupRefs;
                            }

                            $store[$passId] = $entry;
                            if (!grid402_write_locked_json($fp, $store)) {
                                throw new RuntimeException('Falha atomica ao persistir armazenamento de Session Pass.');
                            }

                            $outcome = strtolower(trim((string) ($meta['outcome'] ?? 'topup')));
                            if (!in_array($outcome, ['topup', 'subscription_renewal'], true)) {
                                $outcome = 'topup';
                            }
                            $statementEvent = [
                                'ts_epoch' => $now,
                                'request_id' => $meta['request_id'] ?? null,
                                'endpoint' => (string) ($meta['source'] ?? 'topup'),
                                'credits_debited' => 0,
                                'credits_credited' => $creditsToAdd,
                                'credits_after' => (int) $entry['credits_remaining'],
                                'http_status' => 200,
                                'outcome' => $outcome,
                            ];

                            $out = [
                                'ok' => true,
                                'code' => 200,
                                'idempotent' => false,
                                'topup_applied' => true,
                                'pass_id' => $passId,
                                'pass_token' => (string) ($entry['pass_token'] ?? strtolower(trim($token))),
                                'tier' => (string) ($entry['tier'] ?? 'standard'),
                                'credits_added' => $creditsToAdd,
                                'credits_total' => (int) $entry['credits_total'],
                                'credits_remaining' => (int) $entry['credits_remaining'],
                                'expires_at' => (string) $entry['expires_at'],
                            ];
                        }
                    }
                } finally {
                    flock($fp, LOCK_UN);
                }
            }
        } finally {
            fclose($fp);
        }

        if ($statementEvent !== null) {
            $this->appendStatementEntry($passId, $statementEvent);
        }

        return $out;
    }

    /**
     * Emite um Session Pass com quantidade exata de créditos e validade (usado por assinaturas/pacotes especiais).
     */
    public function issueExactPass(
        string $txHash,
        int $credits,
        int $validityDays,
        string $tier,
        float $usdcAmount = 0.0,
        bool $isSandbox = false,
        ?array $openingStatement = null,
        ?array $allowedEndpoints = null,
        ?bool $lockedLimits = null
    ): array {
        return $this->issueConfiguredPass($txHash, 5000, $isSandbox, [
            'credits' => max(1, $credits),
            'validity_days' => max(1, $validityDays),
            'requested_validity_days' => $validityDays,
            'tier' => $tier,
            'usdc_amount' => $usdcAmount,
            'statement' => $openingStatement,
            'allowed_endpoints' => $allowedEndpoints,
            'locked_limits' => $lockedLimits,
        ]);
    }

    public function refundPass(string $token, int $creditsToRefund, ?string $endpointId = null, array $auditContext = []): bool {
        if ($creditsToRefund <= 0) {
            return false;
        }
        $passId = grid402_pass_verify_token_format($token);
        if ($passId === null) {
            return false;
        }
        $file = $this->passesFile();
        if (!file_exists($file)) {
            return false;
        }
        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return false;
        }
        $refunded = false;
        $creditsAfter = 0;
        $now = time();
        if (flock($fp, LOCK_EX)) {
            $read = grid402_read_locked_json_strict($fp, []);
            if (empty($read['ok'])) {
                flock($fp, LOCK_UN);
                fclose($fp);
                return false;
            }
            $store = $read['data'];
            if (isset($store[$passId]) && is_array($store[$passId])) {
                $entry = grid402_normalize_pass_entry($store[$passId]);
                $maxTotal = max(0, (int) ($entry['credits_total'] ?? 0));
                $currentRem = max(0, (int) ($entry['credits_remaining'] ?? 0));
                $newRem = $maxTotal > 0 ? min($maxTotal, $currentRem + $creditsToRefund) : ($currentRem + $creditsToRefund);
                $entry['credits_remaining'] = $newRem;
                $entry['credits_used_today'] = max(0, (int) ($entry['credits_used_today'] ?? 0) - $creditsToRefund);
                $entry['usage_count'] = max(0, (int) ($entry['usage_count'] ?? 0) - 1);
                if (isset($auditContext['lote_operation'])) {
                    unset($entry['lote_operations'][$auditContext['lote_operation']]);
                }
                $store[$passId] = $entry;

                if (!grid402_write_locked_json($fp, $store)) {
                    flock($fp, LOCK_UN);
                    fclose($fp);
                    throw new RuntimeException('Falha atomica ao persistir armazenamento de Session Pass.');
                }
                $creditsAfter = $newRem;
                $refunded = true;
            }
            flock($fp, LOCK_UN);
        }
        fclose($fp);

        if ($refunded) {
            $this->appendStatementEntry($passId, [
                'ts_epoch' => $now,
                'request_id' => $auditContext['request_id'] ?? null,
                'endpoint' => $endpointId ?? 'unknown',
                'credits_debited' => 0,
                'credits_after' => $creditsAfter,
                'http_status' => (int) ($auditContext['http_status'] ?? 502),
                'outcome' => 'refunded',
            ]);
        }

        return $refunded;
    }

    public function recordStatementEvent(string $token, array $event): bool {
        $passId = grid402_pass_verify_token_format($token);
        if ($passId === null) {
            return false;
        }
        return $this->appendStatementEntry($passId, $event);
    }

    public function getStatement(string $token, array $filters = []): array {
        $openingStatement = null;
        $status = $this->readPassStatus($token, $openingStatement);
        if (empty($status['ok'])) {
            return $status;
        }

        $passId = (string) $status['pass_id'];
        $file = $this->statementsFile();
        $rawEntries = [];

        if (is_file($file)) {
            $fp = @fopen($file, 'r');
            if ($fp && flock($fp, LOCK_SH)) {
                $store = grid402_read_locked_json($fp, []);
                if (isset($store[$passId]) && is_array($store[$passId])) {
                    $rawEntries = $store[$passId];
                }
                flock($fp, LOCK_UN);
            }
            if ($fp) {
                fclose($fp);
            }
        }

        $maxEntries = defined('GRID402_PASS_STATEMENT_MAX_ENTRIES') ? (int) GRID402_PASS_STATEMENT_MAX_ENTRIES : 200;
        if ($openingStatement !== null && count($rawEntries) < $maxEntries) {
            array_unshift($rawEntries, $openingStatement);
        }

        $filterEndpoint = isset($filters['endpoint']) && trim((string) $filters['endpoint']) !== ''
            ? $this->sanitizeEndpoint((string) $filters['endpoint'])
            : null;
        $allowedOutcomes = ['consumed', 'refunded', 'endpoint_restricted', 'daily_limit_exceeded', 'idempotent_replay', 'topup', 'subscription_renewal'];
        $rawOutcome = isset($filters['outcome']) ? strtolower(trim((string) $filters['outcome'])) : '';
        $filterOutcome = ($rawOutcome !== '' && in_array($rawOutcome, $allowedOutcomes, true)) ? $rawOutcome : null;

        $ordered = array_reverse($rawEntries);
        $filtered = [];
        $totalDebited = 0;
        $blockedCount = 0;
        $replayCount = 0;
        $refundedCount = 0;

        foreach ($ordered as $item) {
            if (!is_array($item)) {
                continue;
            }
            if ($filterEndpoint !== null && ($item['endpoint'] ?? '') !== $filterEndpoint) {
                continue;
            }
            if ($filterOutcome !== null && ($item['outcome'] ?? '') !== $filterOutcome) {
                continue;
            }
            $filtered[] = $item;
            $totalDebited += (int) ($item['credits_debited'] ?? 0);
            $out = (string) ($item['outcome'] ?? '');
            if ($out === 'endpoint_restricted' || $out === 'daily_limit_exceeded') {
                $blockedCount++;
            } elseif ($out === 'idempotent_replay') {
                $replayCount++;
            } elseif ($out === 'refunded') {
                $refundedCount++;
            }
        }

        $storedCount = count($rawEntries);

        return [
            'ok' => true,
            'code' => 200,
            'service' => 'pass_statement',
            'pass' => [
                'pass_id' => $passId,
                'tier' => $status['tier'],
                'status' => $status['status'],
                'mode' => $status['mode'],
                'credits_total' => $status['credits_total'],
                'credits_remaining' => $status['credits_remaining'],
                'credits_used_today' => $status['credits_used_today'],
                'daily_credit_limit' => $status['daily_credit_limit'],
                'allowed_endpoints' => $status['allowed_endpoints'],
                'expires_at' => $status['expires_at'],
            ],
            'retention' => [
                'max_entries_per_pass' => $maxEntries,
                'stored_entries' => $storedCount,
                'truncated' => $storedCount >= $maxEntries,
                'retention_notice' => "Stores up to the {$maxEntries} most recent events per pass. Contact contato@grid402.online for extended archival.",
                'support_contact' => 'contato@grid402.online',
            ],
            'filters' => [
                'endpoint' => $filterEndpoint,
                'outcome' => $filterOutcome,
            ],
            'summary' => [
                'returned_entries' => count($filtered),
                'total_credits_debited' => $totalDebited,
                'total_usdc_equivalent' => number_format($totalDebited * 0.005, 4, '.', ''),
                'blocked_count' => $blockedCount,
                'replay_count' => $replayCount,
                'refunded_count' => $refundedCount,
            ],
            'entries' => $filtered,
        ];
    }
}
