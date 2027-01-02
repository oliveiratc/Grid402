<?php
/**
 * Grid402 // Serviço de Backup Automático Zero-DB (AES-256-GCM + GFS + GCS)
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC') && php_sapi_name() !== 'cli' && basename($_SERVER['PHP_SELF'] ?? '') === 'backup_manager.php') {
    http_response_code(403);
    exit('Acesso direto proibido.');
}

require_once __DIR__ . '/gcs_client.php';
require_once __DIR__ . '/backup_offsite_clients.php';

if (!defined('GRID402_BACKUP_MAGIC')) {
    define('GRID402_BACKUP_MAGIC', 'G402BAK1');
}
if (!defined('GRID402_BACKUP_STALE_HOURS')) {
    define('GRID402_BACKUP_STALE_HOURS', 28);
}
if (!defined('GRID402_BACKUP_DAILY_KEEP')) {
    define('GRID402_BACKUP_DAILY_KEEP', 7);
}
if (!defined('GRID402_BACKUP_WEEKLY_KEEP')) {
    define('GRID402_BACKUP_WEEKLY_KEEP', 4);
}
if (!defined('GRID402_BACKUP_ALERT_COOLDOWN_SEC')) {
    define('GRID402_BACKUP_ALERT_COOLDOWN_SEC', 43200); // 12h
}

/**
 * Allowlist estrita dos arquivos críticos de estado, finanças e auditoria.
 */
function grid402_backup_allowlist(): array {
    return [
        'session_passes.json',
        'pass_statements.json',
        'mp_orders.json',
        'mp_subscriptions.json',
        'used_txs.json',
        'used_nonces.json',
        'payment_failures.json',
        'pass_reengagement_queue.json',
        'admin_auth.json',
        'admin_recovery_rate.json',
        'metrics.json',
        'mcp_metrics.json',
        'first_topup_promo.json',
        'growth.json',
        'trends_history.json',
        'uptime_history.json',
        'monitor_state.json',
        'requests.jsonl',
        'requests.jsonl.1',
    ];
}

/**
 * Lista estrita dos arquivos da allowlist que contêm dados pessoais / hashes vinculáveis (PII).
 * Estes arquivos permanecem restritos ao backup Local e Google Cloud Storage (GCS) e NUNCA
 * são enviados ao Telegram nem ao repositório GitHub (segregação LGPD/GDPR).
 *
 * @return string[]
 */
function grid402_backup_pii_files(): array {
    return [
        'growth.json',
        'mp_subscriptions.json',
        'mp_orders.json',
        'pass_reengagement_queue.json',
    ];
}

/**
 * Resolve o diretório de storage Zero-DB ativo.
 */
function grid402_backup_resolve_storage_dir(?string $storageDir = null): string {
    if ($storageDir !== null && trim($storageDir) !== '') {
        return rtrim(trim($storageDir), '/\\');
    }
    if (defined('GRID402_PRIVATE_DIR')) {
        return rtrim((string) GRID402_PRIVATE_DIR, '/\\');
    }
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'private_data';
}

/**
 * Verifica se um caminho está localizado dentro de public_html.
 */
function grid402_backup_is_inside_public_html(string $path): bool {
    $normPath = strtolower(str_replace('\\', '/', $path));
    $publicHtml = strtolower(str_replace('\\', '/', dirname(__DIR__)));
    $publicHtml = rtrim($publicHtml, '/') . '/';
    return str_starts_with(rtrim($normPath, '/') . '/', $publicHtml);
}

/**
 * Garante um arquivo .htaccess restritivo quando o diretório estiver sob public_html.
 */
function grid402_backup_ensure_htaccess(string $dir): void {
    $htaccessPath = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($htaccessPath)) {
        $rules = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
        @file_put_contents($htaccessPath, $rules, LOCK_EX);
    }
}

/**
 * Resolve e prepara o diretório local de backups fora do DocumentRoot quando possível.
 */
function grid402_get_backup_dir(?string $storageDir = null, ?string $overrideBackupDir = null): string {
    $envDir = $overrideBackupDir !== null
        ? trim($overrideBackupDir)
        : (function_exists('grid402_env') ? trim((string) grid402_env('GRID402_BACKUP_DIR', '')) : trim((string) (getenv('GRID402_BACKUP_DIR') ?: '')));

    $resolvedStorage = grid402_backup_resolve_storage_dir($storageDir);

    if ($envDir !== '') {
        $backupDir = rtrim($envDir, '/\\');
    } elseif (!grid402_backup_is_inside_public_html($resolvedStorage)) {
        $backupDir = dirname($resolvedStorage) . DIRECTORY_SEPARATOR . 'grid402_backups';
    } else {
        $backupDir = $resolvedStorage . DIRECTORY_SEPARATOR . 'backups';
    }

    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0700, true);
    }
    if (!is_dir($backupDir)) {
        throw new RuntimeException('Não foi possível criar o diretório de backup local.');
    }

    if (grid402_backup_is_inside_public_html($backupDir)) {
        grid402_backup_ensure_htaccess($backupDir);
    }

    return $backupDir;
}

/**
 * Valida e decodifica a chave de criptografia AES-256-GCM (32 bytes exatos).
 */
function grid402_backup_parse_encryption_key(?string $rawKey = null): string {
    $keyStr = $rawKey !== null
        ? trim($rawKey)
        : (function_exists('grid402_env') ? trim((string) grid402_env('GRID402_BACKUP_ENCRYPTION_KEY', '')) : trim((string) (getenv('GRID402_BACKUP_ENCRYPTION_KEY') ?: '')));

    if ($keyStr === '') {
        throw new RuntimeException('Variável GRID402_BACKUP_ENCRYPTION_KEY não configurada.');
    }

    if (str_starts_with($keyStr, 'base64:')) {
        $decoded = base64_decode(substr($keyStr, 7), true);
        if (!is_string($decoded) || strlen($decoded) !== 32) {
            throw new RuntimeException('GRID402_BACKUP_ENCRYPTION_KEY (base64:) deve decodificar para exatamente 32 bytes.');
        }
        return $decoded;
    }

    if (preg_match('/^[0-9a-fA-F]{64}$/', $keyStr) === 1) {
        $decoded = hex2bin($keyStr);
        if (!is_string($decoded) || strlen($decoded) !== 32) {
            throw new RuntimeException('GRID402_BACKUP_ENCRYPTION_KEY hexadecimal inválida.');
        }
        return $decoded;
    }

    throw new RuntimeException('GRID402_BACKUP_ENCRYPTION_KEY inválida (use 64 caracteres hex ou base64:... de 32 bytes).');
}

/**
 * Grava arquivo atomicamente no mesmo diretório via arquivo temporário + rename().
 */
function grid402_backup_write_atomic(string $targetPath, string $contents): bool {
    $dir = dirname($targetPath);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
        return false;
    }
    try {
        $suffix = bin2hex(random_bytes(6));
    } catch (Throwable $e) {
        $suffix = (string) mt_rand(100000, 999999);
    }
    $tmpPath = $targetPath . '.tmp.' . $suffix;
    $written = @file_put_contents($tmpPath, $contents, LOCK_EX);
    if ($written === false) {
        @unlink($tmpPath);
        return false;
    }
    @chmod($tmpPath, 0600);
    if (!@rename($tmpPath, $targetPath)) {
        @unlink($tmpPath);
        return false;
    }
    @chmod($targetPath, 0600);
    return true;
}

/**
 * Lê conteúdo de arquivo sob trava compartilhada (flock LOCK_SH).
 */
function grid402_backup_read_file_locked(string $path): string {
    $fp = @fopen($path, 'rb');
    if ($fp === false) {
        throw new RuntimeException('Não foi possível abrir o arquivo para backup: ' . basename($path));
    }
    try {
        if (!@flock($fp, LOCK_SH)) {
            throw new RuntimeException('Não foi possível obter trava compartilhada em: ' . basename($path));
        }
        clearstatcache(true, $path);
        $size = filesize($path);
        $data = ($size === 0) ? '' : stream_get_contents($fp);
        if (!is_string($data)) {
            throw new RuntimeException('Falha ao ler conteúdo de: ' . basename($path));
        }
        return $data;
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}

/**
 * Coleta arquivos da allowlist, valida UTF-8/JSON e gera payload compactado com manifesto SHA-256.
 * Quando $excludePii = true, exclui arquivos listados em grid402_backup_pii_files() (bundle Zero-PII).
 */
function grid402_backup_build_bundle(string $storageDir, ?DateTimeImmutable $now = null, bool $excludePii = false): array {
    if (!is_dir($storageDir)) {
        throw new RuntimeException('Diretório de storage não encontrado para backup.');
    }
    if (!function_exists('gzencode')) {
        throw new RuntimeException('Extensão zlib (gzencode) não disponível no PHP.');
    }

    $dt = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $manifestFiles = [];
    $filesB64 = [];
    $piiLookup = $excludePii ? array_flip(grid402_backup_pii_files()) : [];

    foreach (grid402_backup_allowlist() as $filename) {
        if ($excludePii && isset($piiLookup[$filename])) {
            continue;
        }
        $fullPath = rtrim($storageDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($fullPath)) {
            continue;
        }

        $raw = grid402_backup_read_file_locked($fullPath);
        if (str_ends_with($filename, '.json')) {
            if (preg_match('//u', $raw) !== 1) {
                throw new RuntimeException('Codificação UTF-8 inválida em arquivo crítico: ' . $filename);
            }
            if (trim($raw) !== '') {
                json_decode($raw, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new RuntimeException('JSON malformado em arquivo crítico (' . $filename . '): ' . json_last_error_msg());
                }
            }
        }

        $mtime = @filemtime($fullPath);
        $manifestFiles[] = [
            'name' => $filename,
            'size' => strlen($raw),
            'sha256' => hash('sha256', $raw),
            'mtime' => $mtime !== false ? gmdate('c', $mtime) : null,
        ];
        $filesB64[$filename] = base64_encode($raw);
    }

    if (empty($manifestFiles)) {
        throw new RuntimeException('Nenhum arquivo da allowlist encontrado no storage para backup.');
    }

    $manifest = [
        'schema_version' => 1,
        'format' => 'grid402-zero-db-bundle',
        'pii_segregated' => $excludePii,
        'created_at' => $dt->setTimezone(new DateTimeZone('UTC'))->format('c'),
        'files' => $manifestFiles,
    ];

    $bundleJson = json_encode([
        'manifest' => $manifest,
        'files_b64' => $filesB64,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (!is_string($bundleJson)) {
        throw new RuntimeException('Falha ao serializar pacote de backup.');
    }

    $compressed = gzencode($bundleJson, 6);
    if (!is_string($compressed)) {
        throw new RuntimeException('Falha ao compactar pacote de backup com gzencode.');
    }

    return [
        'manifest' => $manifest,
        'compressed' => $compressed,
        'files_count' => count($manifestFiles),
    ];
}

/**
 * Criptografa payload compactado em formato versionado G402BAK1 (AES-256-GCM).
 */
function grid402_backup_encrypt_payload(string $compressedBytes, string $binaryKey): string {
    if (strlen($binaryKey) !== 32) {
        throw new RuntimeException('Chave binária de backup deve ter 32 bytes.');
    }
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $compressedBytes,
        'aes-256-gcm',
        $binaryKey,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        GRID402_BACKUP_MAGIC,
        16
    );
    if (!is_string($ciphertext) || strlen($tag) !== 16) {
        throw new RuntimeException('Falha ao criptografar pacote de backup com AES-256-GCM.');
    }

    return GRID402_BACKUP_MAGIC . $iv . $tag . $ciphertext;
}

/**
 * Descriptografa artefato .g402bak, valida tag GCM, manifesto e 100% dos hashes SHA-256.
 */
function grid402_backup_decrypt_and_verify(string $encryptedBytes, string $binaryKey): array {
    if (strlen($binaryKey) !== 32) {
        throw new RuntimeException('Chave binária de backup deve ter 32 bytes.');
    }
    $magicLen = strlen(GRID402_BACKUP_MAGIC);
    $minLen = $magicLen + 12 + 16 + 1;
    if (strlen($encryptedBytes) < $minLen) {
        throw new RuntimeException('Arquivo de backup truncado ou inválido.');
    }

    $magic = substr($encryptedBytes, 0, $magicLen);
    if (!hash_equals(GRID402_BACKUP_MAGIC, $magic)) {
        throw new RuntimeException('Cabeçalho de backup inválido (esperado ' . GRID402_BACKUP_MAGIC . ').');
    }

    $iv = substr($encryptedBytes, $magicLen, 12);
    $tag = substr($encryptedBytes, $magicLen + 12, 16);
    $ciphertext = substr($encryptedBytes, $magicLen + 28);

    $compressed = openssl_decrypt(
        $ciphertext,
        'aes-256-gcm',
        $binaryKey,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        GRID402_BACKUP_MAGIC
    );
    if (!is_string($compressed)) {
        throw new RuntimeException('Falha na autenticação AES-256-GCM: chave incorreta ou arquivo adulterado.');
    }

    $bundleJson = @gzdecode($compressed);
    if (!is_string($bundleJson)) {
        throw new RuntimeException('Falha ao descompactar payload interno do backup.');
    }

    $bundle = json_decode($bundleJson, true);
    if (!is_array($bundle) || !is_array($bundle['manifest'] ?? null) || !is_array($bundle['files_b64'] ?? null)) {
        throw new RuntimeException('Estrutura do manifesto interno inválida.');
    }

    $manifest = $bundle['manifest'];
    $manifestFiles = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
    $filesB64 = $bundle['files_b64'];
    $verifiedFiles = [];

    foreach ($manifestFiles as $entry) {
        if (!is_array($entry)) {
            throw new RuntimeException('Entrada inválida no manifesto do backup.');
        }
        $name = (string) ($entry['name'] ?? '');
        $expectedHash = (string) ($entry['sha256'] ?? '');
        $expectedSize = (int) ($entry['size'] ?? -1);

        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, '..')) {
            throw new RuntimeException('Nome de arquivo inseguro no manifesto: ' . $name);
        }
        if (!isset($filesB64[$name]) || !is_string($filesB64[$name])) {
            throw new RuntimeException('Arquivo listado no manifesto ausente no pacote: ' . $name);
        }

        $raw = base64_decode($filesB64[$name], true);
        if (!is_string($raw)) {
            throw new RuntimeException('Payload base64 corrompido para: ' . $name);
        }
        if (strlen($raw) !== $expectedSize || !hash_equals($expectedHash, hash('sha256', $raw))) {
            throw new RuntimeException('Divergência de integridade SHA-256 no arquivo: ' . $name);
        }

        $verifiedFiles[$name] = $raw;
    }

    return [
        'manifest' => $manifest,
        'files' => $verifiedFiles,
    ];
}

/**
 * Seleciona os nomes de artefatos excedentes conforme política GFS (7 diários + 4 semanais).
 */
function grid402_backup_select_gfs_deletions(
    array $artifactNames,
    int $keepDaily = GRID402_BACKUP_DAILY_KEEP,
    int $keepWeekly = GRID402_BACKUP_WEEKLY_KEEP
): array {
    $daily = [];
    $weekly = [];

    foreach ($artifactNames as $fullName) {
        $base = basename(str_replace('\\', '/', (string) $fullName));
        if (preg_match('/^grid402_daily_(\d{8}_\d{6})\.g402bak$/', $base, $m) === 1) {
            $daily[] = ['key' => $m[1], 'full' => (string) $fullName];
        } elseif (preg_match('/^grid402_weekly_(\d{8}_\d{6})\.g402bak$/', $base, $m) === 1) {
            $weekly[] = ['key' => $m[1], 'full' => (string) $fullName];
        }
    }

    usort($daily, static fn(array $a, array $b): int => strcmp($b['key'], $a['key']));
    usort($weekly, static fn(array $a, array $b): int => strcmp($b['key'], $a['key']));

    $toDelete = [];
    foreach (array_slice($daily, max(0, $keepDaily)) as $item) {
        $toDelete[] = $item['full'];
    }
    foreach (array_slice($weekly, max(0, $keepWeekly)) as $item) {
        $toDelete[] = $item['full'];
    }

    return $toDelete;
}

/**
 * Aplica rotação GFS nos arquivos locais e retorna contagem mantida.
 */
function grid402_backup_rotate_local(
    string $backupDir,
    int $keepDaily = GRID402_BACKUP_DAILY_KEEP,
    int $keepWeekly = GRID402_BACKUP_WEEKLY_KEEP
): array {
    $entries = @scandir($backupDir) ?: [];
    $artifacts = array_values(array_filter($entries, static fn(string $n): bool => str_ends_with($n, '.g402bak')));
    $deletions = grid402_backup_select_gfs_deletions($artifacts, $keepDaily, $keepWeekly);

    $deleted = 0;
    foreach ($deletions as $name) {
        $target = rtrim($backupDir, '/\\') . DIRECTORY_SEPARATOR . basename($name);
        if (is_file($target) && @unlink($target)) {
            $deleted++;
        }
    }

    return [
        'kept' => max(0, count($artifacts) - $deleted),
        'deleted' => $deleted,
    ];
}

/**
 * Caminho do arquivo de status e estado de cooldown de alerta.
 */
function grid402_backup_status_path(?string $storageDir = null): string {
    return grid402_backup_resolve_storage_dir($storageDir) . DIRECTORY_SEPARATOR . 'backup_status.json';
}

function grid402_backup_alert_state_path(?string $storageDir = null): string {
    return grid402_backup_resolve_storage_dir($storageDir) . DIRECTORY_SEPARATOR . 'backup_alert_state.json';
}

/**
 * Dispara alerta de backup no Telegram com suporte a cooldown anti-spam.
 */
function grid402_backup_maybe_send_alert(string $alertId, string $title, string $detail, string $action, ?string $storageDir = null, ?DateTimeImmutable $now = null, bool $useCooldown = false): bool {
    if (!function_exists('grid402_send_telegram_admin_alert')) {
        return false;
    }

    $dt = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $statePath = grid402_backup_alert_state_path($storageDir);

    if ($useCooldown && is_file($statePath)) {
        $rawState = @file_get_contents($statePath);
        $state = is_string($rawState) ? json_decode($rawState, true) : null;
        $lastSent = (int) ($state[$alertId] ?? 0);
        if ($lastSent > 0 && ($dt->getTimestamp() - $lastSent) < GRID402_BACKUP_ALERT_COOLDOWN_SEC) {
            return false;
        }
    }

    $sent = grid402_send_telegram_admin_alert([
        'id' => $alertId,
        'title' => $title,
        'detail' => $detail,
        'action' => $action,
    ]);

    if ($sent) {
        $existing = [];
        if (is_file($statePath)) {
            $decoded = json_decode((string) @file_get_contents($statePath), true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }
        $existing[$alertId] = $dt->getTimestamp();
        grid402_backup_write_atomic($statePath, (string) json_encode($existing, JSON_PRETTY_PRINT));
    }

    return $sent;
}

/**
 * Sanitiza mensagens de erro para nunca expor caminhos completos nem segredos no /admin.
 */
function grid402_backup_sanitize_error(string $message): string {
    $clean = preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/=]+/i', 'Bearer [REDACTED]', $message) ?? $message;
    $clean = preg_replace('/bot[0-9]+:[A-Za-z0-9_-]+/', 'bot[REDACTED]', $clean) ?? $clean;
    $clean = preg_replace('/(gh[pousr]_|github_pat_)[A-Za-z0-9_]+/', '[REDACTED_GH_TOKEN]', $clean) ?? $clean;
    $clean = preg_replace('/[A-Za-z]:\\\\[^\s\'"]+/', '[PATH]', $clean) ?? $clean;
    $clean = preg_replace('/\/home\/[^\s\'"]+/', '[PATH]', $clean) ?? $clean;
    return substr(trim($clean), 0, 260);
}

/**
 * Lê backup_status.json de forma segura, avalia frescor (> 28h) e retorna resumo sanitizado para o /admin.
 */
function grid402_get_backup_health(?string $storageDir = null, ?DateTimeImmutable $now = null, bool $notifyStale = false): array {
    $dt = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $statusPath = grid402_backup_status_path($storageDir);

    $default = [
        'status' => 'never',
        'last_run_at' => null,
        'last_success_at' => null,
        'age_hours' => null,
        'is_stale' => false,
        'stale_threshold_hours' => GRID402_BACKUP_STALE_HOURS,
        'artifact_name' => null,
        'tier' => null,
        'size_bytes' => 0,
        'files_count' => 0,
        'local_ok' => false,
        'telegram_ok' => false,
        'telegram_configured' => false,
        'github_ok' => false,
        'github_configured' => false,
        'gcs_ok' => false,
        'gcs_configured' => false,
        'retention' => ['local_kept' => 0, 'github_kept' => 0, 'gcs_kept' => 0],
        'error' => '',
    ];

    if (!is_file($statusPath)) {
        return $default;
    }

    $raw = @file_get_contents($statusPath);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        return array_merge($default, ['status' => 'failed', 'error' => 'Arquivo backup_status.json ilegível.']);
    }

    $lastSuccessAt = !empty($data['last_success_at']) ? (string) $data['last_success_at'] : null;
    $ageHours = null;
    $isStale = false;

    if ($lastSuccessAt !== null) {
        try {
            $successDt = new DateTimeImmutable($lastSuccessAt);
            $diffSec = max(0, $dt->getTimestamp() - $successDt->getTimestamp());
            $ageHours = round($diffSec / 3600, 1);
            if ($ageHours > GRID402_BACKUP_STALE_HOURS) {
                $isStale = true;
            }
        } catch (Throwable $e) {
            $ageHours = null;
        }
    }

    $rawStatus = (string) ($data['status'] ?? 'never');
    $effectiveStatus = $rawStatus;
    if ($isStale && ($rawStatus === 'ok' || $rawStatus === 'degraded')) {
        $effectiveStatus = 'stale';
    }

    if ($notifyStale && $isStale) {
        grid402_backup_maybe_send_alert(
            'backup_stale',
            'Backup Zero-DB atrasado (> ' . GRID402_BACKUP_STALE_HOURS . 'h)',
            'Último backup bem-sucedido há ' . number_format((float) $ageHours, 1, ',', '.') . 'h.',
            'Verifique o Cron backup_storage.php na Hostinger e os logs de execução.',
            $storageDir,
            $dt,
            true
        );
    }

    return [
        'status' => $effectiveStatus,
        'last_run_at' => !empty($data['last_run_at']) ? (string) $data['last_run_at'] : null,
        'last_success_at' => $lastSuccessAt,
        'age_hours' => $ageHours,
        'is_stale' => $isStale,
        'stale_threshold_hours' => GRID402_BACKUP_STALE_HOURS,
        'artifact_name' => !empty($data['artifact_name']) ? basename((string) $data['artifact_name']) : null,
        'tier' => !empty($data['tier']) ? (string) $data['tier'] : null,
        'size_bytes' => (int) ($data['size_bytes'] ?? 0),
        'files_count' => (int) ($data['files_count'] ?? 0),
        'local_ok' => (bool) ($data['local_ok'] ?? false),
        'telegram_ok' => (bool) ($data['telegram_ok'] ?? false),
        'telegram_configured' => (bool) ($data['telegram_configured'] ?? false),
        'github_ok' => (bool) ($data['github_ok'] ?? false),
        'github_configured' => (bool) ($data['github_configured'] ?? false),
        'gcs_ok' => (bool) ($data['gcs_ok'] ?? false),
        'gcs_configured' => (bool) ($data['gcs_configured'] ?? false),
        'retention' => [
            'local_kept' => (int) ($data['retention']['local_kept'] ?? 0),
            'github_kept' => (int) ($data['retention']['github_kept'] ?? 0),
            'gcs_kept' => (int) ($data['retention']['gcs_kept'] ?? 0),
        ],
        'error' => grid402_backup_sanitize_error((string) ($data['error'] ?? '')),
    ];
}

/**
 * Executa o ciclo completo de backup: coleta, criptografia, gravação local, GFS local, destinos off-site e status.
 */
function grid402_run_backup(array $options = []): array {
    $dt = ($options['now'] ?? null) instanceof DateTimeImmutable
        ? $options['now']->setTimezone(new DateTimeZone('UTC'))
        : new DateTimeImmutable('now', new DateTimeZone('UTC'));

    $storageDir = grid402_backup_resolve_storage_dir($options['storage_dir'] ?? null);
    $statusPath = grid402_backup_status_path($storageDir);
    $notify = array_key_exists('notify', $options) ? (bool) $options['notify'] : true;

    $prevLastSuccess = null;
    if (is_file($statusPath)) {
        $prevData = json_decode((string) @file_get_contents($statusPath), true);
        if (is_array($prevData) && !empty($prevData['last_success_at'])) {
            $prevLastSuccess = (string) $prevData['last_success_at'];
        }
    }

    $tier = ($dt->format('w') === '0') ? 'weekly' : 'daily';
    $artifactName = 'grid402_' . $tier . '_' . $dt->format('Ymd_His') . '.g402bak';
    $runAt = $dt->format('c');

    $telegramConfig = grid402_backup_telegram_resolve_config($options['telegram_config'] ?? null);
    $githubConfig = grid402_backup_github_resolve_config($options['github_config'] ?? null);
    $gcsConfig = grid402_gcs_resolve_config($options['gcs_config'] ?? null);
    $httpTransport = $options['http_transport'] ?? null;

    $result = [
        'schema_version' => 1,
        'status' => 'failed',
        'last_run_at' => $runAt,
        'last_success_at' => $prevLastSuccess,
        'artifact_name' => $artifactName,
        'tier' => $tier,
        'size_bytes' => 0,
        'files_count' => 0,
        'sha256' => '',
        'local_ok' => false,
        'telegram_ok' => false,
        'telegram_configured' => (bool) $telegramConfig['configured'],
        'github_ok' => false,
        'github_configured' => (bool) $githubConfig['configured'],
        'gcs_ok' => false,
        'gcs_configured' => (bool) $gcsConfig['configured'],
        'pii_segregated_offsite' => [
            'local' => false,
            'gcs' => false,
            'telegram' => true,
            'github' => true,
        ],
        'retention' => ['local_kept' => 0, 'github_kept' => 0, 'gcs_kept' => 0],
        'error' => '',
    ];

    $encryptedPayload = '';
    $encryptedZeroPiiPayload = '';
    try {
        $binaryKey = grid402_backup_parse_encryption_key($options['encryption_key'] ?? null);
        $backupDir = grid402_get_backup_dir($storageDir, $options['backup_dir'] ?? null);
        $bundle = grid402_backup_build_bundle($storageDir, $dt, false);
        $encryptedPayload = grid402_backup_encrypt_payload($bundle['compressed'], $binaryKey);

        if ($telegramConfig['configured'] || $githubConfig['configured']) {
            $zeroPiiBundle = grid402_backup_build_bundle($storageDir, $dt, true);
            $encryptedZeroPiiPayload = grid402_backup_encrypt_payload($zeroPiiBundle['compressed'], $binaryKey);
        }

        $localArtifactPath = rtrim($backupDir, '/\\') . DIRECTORY_SEPARATOR . $artifactName;
        if (!grid402_backup_write_atomic($localArtifactPath, $encryptedPayload)) {
            throw new RuntimeException('Falha ao gravar artefato de backup local atomicamente.');
        }

        $localRot = grid402_backup_rotate_local($backupDir);

        $result['local_ok'] = true;
        $result['size_bytes'] = strlen($encryptedPayload);
        $result['files_count'] = (int) $bundle['files_count'];
        $result['sha256'] = hash('sha256', $encryptedPayload);
        $result['retention']['local_kept'] = (int) $localRot['kept'];
    } catch (Throwable $e) {
        $result['status'] = 'failed';
        $result['error'] = grid402_backup_sanitize_error($e->getMessage());
        grid402_backup_write_atomic($statusPath, (string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        if ($notify) {
            grid402_backup_maybe_send_alert(
                'backup_failed',
                'Falha no Backup Local Zero-DB',
                $result['error'],
                'Verifique GRID402_BACKUP_ENCRYPTION_KEY, espaço em disco e integridade dos JSONs.',
                $storageDir,
                $dt,
                false
            );
        }
        return $result;
    }

    $offsiteErrors = [];

    // 1. Off-site gratuito via Telegram sendDocument (somente pacote Zero-PII)
    if ($telegramConfig['configured']) {
        try {
            $kb = number_format(strlen($encryptedZeroPiiPayload) / 1024, 1, ',', '.');
            $caption = "Grid402 Backup ({$tier} Zero-PII) · {$kb} KB · SHA256: " . substr(hash('sha256', $encryptedZeroPiiPayload), 0, 12);
            grid402_backup_telegram_send_document($telegramConfig, $artifactName, $encryptedZeroPiiPayload, $caption, $httpTransport);
            $result['telegram_ok'] = true;
        } catch (Throwable $e) {
            $result['telegram_ok'] = false;
            $offsiteErrors[] = 'Telegram: ' . grid402_backup_sanitize_error($e->getMessage());
        }
    }

    // 2. Off-site gratuito via Repositório Privado GitHub + rotação GFS (somente pacote Zero-PII)
    if ($githubConfig['configured']) {
        try {
            grid402_backup_github_upload_file($githubConfig, $artifactName, $encryptedZeroPiiPayload, $httpTransport);

            $remoteGhFiles = grid402_backup_github_list_files($githubConfig, $httpTransport);
            $ghArtifacts = [];
            $ghMap = [];
            foreach ($remoteGhFiles as $ghItem) {
                if (str_ends_with($ghItem['name'], '.g402bak')) {
                    $ghArtifacts[] = $ghItem['path'];
                    $ghMap[$ghItem['path']] = $ghItem['sha'];
                }
            }
            $toDeleteGh = grid402_backup_select_gfs_deletions($ghArtifacts);
            foreach ($toDeleteGh as $ghPath) {
                if (isset($ghMap[$ghPath])) {
                    grid402_backup_github_delete_file($githubConfig, $ghPath, $ghMap[$ghPath], $httpTransport);
                }
            }

            $result['github_ok'] = true;
            $result['retention']['github_kept'] = max(0, count($ghArtifacts) - count($toDeleteGh));
        } catch (Throwable $e) {
            $result['github_ok'] = false;
            $offsiteErrors[] = 'GitHub: ' . grid402_backup_sanitize_error($e->getMessage());
        }
    }

    // 3. Off-site opcional via Google Cloud Storage
    if ($gcsConfig['configured']) {
        try {
            $token = grid402_gcs_fetch_access_token($gcsConfig, $httpTransport);
            $objectName = $gcsConfig['prefix'] . $artifactName;
            grid402_gcs_upload_object($gcsConfig, $objectName, $encryptedPayload, $httpTransport, $token);

            $remoteObjects = grid402_gcs_list_objects($gcsConfig, $gcsConfig['prefix'], $httpTransport, $token);
            $remoteArtifacts = array_values(array_filter($remoteObjects, static fn(string $n): bool => str_ends_with($n, '.g402bak')));
            $toDeleteRemote = grid402_backup_select_gfs_deletions($remoteArtifacts);
            foreach ($toDeleteRemote as $remoteName) {
                grid402_gcs_delete_object($gcsConfig, $remoteName, $httpTransport, $token);
            }

            $result['gcs_ok'] = true;
            $result['retention']['gcs_kept'] = max(0, count($remoteArtifacts) - count($toDeleteRemote));
        } catch (Throwable $e) {
            $result['gcs_ok'] = false;
            $offsiteErrors[] = 'GCS: ' . grid402_backup_sanitize_error($e->getMessage());
        }
    }

    $result['last_success_at'] = $runAt; // Backup local validado foi concluído
    if (!empty($offsiteErrors)) {
        $result['status'] = 'degraded';
        $result['error'] = grid402_backup_sanitize_error(implode(' | ', $offsiteErrors));

        if ($notify) {
            grid402_backup_maybe_send_alert(
                'backup_offsite_failed',
                'Backup Local OK, mas Destino Off-site Falhou',
                $result['error'],
                'Verifique credenciais de backup off-site (Telegram / GitHub / GCS) no .env.',
                $storageDir,
                $dt,
                false
            );
        }
    } else {
        $result['status'] = 'ok';
    }

    grid402_backup_write_atomic($statusPath, (string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    return $result;
}
