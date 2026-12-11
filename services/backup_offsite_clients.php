<?php
/**
 * Grid402 // Clientes Off-site Gratuitos (Telegram sendDocument + GitHub Private Repo REST API)
 *
 * PHP 8.1+ puro (cURL), sem dependências Composer e sem expor endpoint HTTP.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC') && php_sapi_name() !== 'cli' && basename($_SERVER['PHP_SELF'] ?? '') === 'backup_offsite_clients.php') {
    http_response_code(403);
    exit('Acesso direto proibido.');
}

if (!defined('GRID402_BACKUP_TELEGRAM_MAX_BYTES')) {
    define('GRID402_BACKUP_TELEGRAM_MAX_BYTES', 49 * 1024 * 1024); // Margem segura abaixo dos 50 MB do Telegram Bot API
}

/**
 * Helper interno de leitura de configuração (override -> grid402_env -> getenv).
 */
function grid402_backup_offsite_env(?array $override, string $key, string $default = ''): string {
    if (is_array($override) && array_key_exists($key, $override)) {
        return trim((string) $override[$key]);
    }
    if (function_exists('grid402_env')) {
        return trim((string) grid402_env($key, $default));
    }
    $val = getenv($key);
    return $val !== false ? trim((string) $val) : $default;
}

/**
 * Resolve configuração de envio do snapshot criptografado via Telegram Bot API (sendDocument).
 */
function grid402_backup_telegram_resolve_config(?array $override = null): array {
    $enabledRaw = strtolower(grid402_backup_offsite_env($override, 'GRID402_BACKUP_TELEGRAM_ENABLED', 'true'));
    $enabled = !in_array($enabledRaw, ['0', 'false', 'off', 'no'], true);

    $globalDisable = strtolower(grid402_backup_offsite_env($override, 'GRID402_DISABLE_TELEGRAM', ''));
    if ($globalDisable === '1' || $globalDisable === 'true') {
        $enabled = false;
    }

    $token = grid402_backup_offsite_env($override, 'GRID402_BACKUP_TELEGRAM_BOT_TOKEN', '');
    $chatId = grid402_backup_offsite_env($override, 'GRID402_BACKUP_TELEGRAM_CHAT_ID', '');

    if ($token === '') {
        $token = grid402_backup_offsite_env($override, 'GRID402_TELEGRAM_BOT_TOKEN', '');
    }
    if ($chatId === '') {
        $chatId = grid402_backup_offsite_env($override, 'GRID402_TELEGRAM_CHAT_ID', '');
    }

    if (($token === '' || $chatId === '') && !is_array($override) && function_exists('grid402_resolve_telegram_credentials')) {
        $creds = grid402_resolve_telegram_credentials();
        if ($token === '') {
            $token = trim((string) ($creds['token'] ?? ''));
        }
        if ($chatId === '') {
            $chatId = trim((string) ($creds['chat_id'] ?? ''));
        }
    }

    $configured = $enabled && $token !== '' && $chatId !== '';

    return [
        'enabled' => $enabled,
        'configured' => $configured,
        'token' => $token,
        'chat_id' => $chatId,
    ];
}

/**
 * Envia o artefato .g402bak como documento no Telegram via multipart/form-data.
 */
function grid402_backup_telegram_send_document(
    array $config,
    string $artifactName,
    string $binaryPayload,
    string $caption,
    ?callable $httpTransport = null
): array {
    if (empty($config['configured'])) {
        throw new RuntimeException('Telegram Backup não configurado.');
    }
    if (strlen($binaryPayload) > GRID402_BACKUP_TELEGRAM_MAX_BYTES) {
        throw new RuntimeException('Artefato excede o limite seguro de 49 MB para envio via Telegram.');
    }

    $transport = $httpTransport ?? 'grid402_gcs_default_http_transport';
    $boundary = '----Grid402Bak' . bin2hex(random_bytes(8));
    $safeName = basename(str_replace(['"', "\r", "\n", '\\'], '', $artifactName));

    $eol = "\r\n";
    $body = '';
    $body .= '--' . $boundary . $eol;
    $body .= 'Content-Disposition: form-data; name="chat_id"' . $eol . $eol;
    $body .= (string) $config['chat_id'] . $eol;

    $body .= '--' . $boundary . $eol;
    $body .= 'Content-Disposition: form-data; name="caption"' . $eol . $eol;
    $body .= $caption . $eol;

    $body .= '--' . $boundary . $eol;
    $body .= 'Content-Disposition: form-data; name="document"; filename="' . $safeName . '"' . $eol;
    $body .= 'Content-Type: application/octet-stream' . $eol . $eol;
    $body .= $binaryPayload . $eol;
    $body .= '--' . $boundary . '--' . $eol;

    $url = 'https://api.telegram.org/bot' . (string) $config['token'] . '/sendDocument';
    $resp = $transport(
        'POST',
        $url,
        [
            'Content-Type: multipart/form-data; boundary=' . $boundary,
            'Content-Length: ' . strlen($body),
        ],
        $body,
        30
    );

    $status = (int) ($resp['status'] ?? 0);
    if ($status < 200 || $status >= 300) {
        $errDetail = trim((string) ($resp['error'] ?? ''));
        throw new RuntimeException('Falha ao enviar backup via Telegram (HTTP ' . $status . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
    }

    $decoded = json_decode((string) ($resp['body'] ?? ''), true);
    if (!is_array($decoded) || empty($decoded['ok'])) {
        $desc = is_array($decoded) ? trim((string) ($decoded['description'] ?? '')) : '';
        throw new RuntimeException('Telegram API recusou sendDocument' . ($desc !== '' ? ': ' . $desc : '.'));
    }

    return $decoded;
}

/**
 * Resolve configuração de armazenamento off-site em repositório privado do GitHub.
 */
function grid402_backup_github_resolve_config(?array $override = null): array {
    $repo = grid402_backup_offsite_env($override, 'GRID402_BACKUP_GITHUB_REPO', '');
    $token = grid402_backup_offsite_env($override, 'GRID402_BACKUP_GITHUB_TOKEN', '');
    $branch = grid402_backup_offsite_env($override, 'GRID402_BACKUP_GITHUB_BRANCH', 'main');
    if ($branch === '') {
        $branch = 'main';
    }
    $prefix = trim(grid402_backup_offsite_env($override, 'GRID402_BACKUP_GITHUB_PREFIX', 'storage'), "/ \t\n\r\0\x0B");

    $validRepo = preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo) === 1;
    $configured = $validRepo && $token !== '';

    return [
        'configured' => $configured,
        'repo' => $repo,
        'token' => $token,
        'branch' => $branch,
        'prefix' => $prefix,
    ];
}

/**
 * Cabeçalhos padrão exigidos pela REST API v3 do GitHub.
 */
function grid402_backup_github_headers(string $token, bool $hasBody = false): array {
    $headers = [
        'Authorization: Bearer ' . $token,
        'Accept: application/vnd.github+json',
        'User-Agent: Grid402-Backup/1.0',
        'X-GitHub-Api-Version: 2022-11-28',
    ];
    if ($hasBody) {
        $headers[] = 'Content-Type: application/json';
    }
    return $headers;
}

/**
 * Envia (cria) um arquivo criptografado .g402bak no repositório privado via Contents API.
 */
function grid402_backup_github_upload_file(
    array $config,
    string $artifactName,
    string $binaryPayload,
    ?callable $httpTransport = null
): array {
    if (empty($config['configured'])) {
        throw new RuntimeException('GitHub Backup não configurado.');
    }

    $transport = $httpTransport ?? 'grid402_gcs_default_http_transport';
    $cleanName = basename($artifactName);
    $path = ($config['prefix'] !== '' ? $config['prefix'] . '/' : '') . $cleanName;
    $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));
    $url = 'https://api.github.com/repos/' . $config['repo'] . '/contents/' . $encodedPath;

    $payloadJson = json_encode([
        'message' => 'backup(zero-db): ' . $cleanName,
        'content' => base64_encode($binaryPayload),
        'branch' => (string) $config['branch'],
    ], JSON_UNESCAPED_SLASHES);

    if (!is_string($payloadJson)) {
        throw new RuntimeException('Falha ao serializar payload de upload GitHub.');
    }

    $resp = $transport(
        'PUT',
        $url,
        grid402_backup_github_headers((string) $config['token'], true),
        $payloadJson,
        30
    );

    $status = (int) ($resp['status'] ?? 0);
    if ($status < 200 || $status >= 300) {
        $errDetail = trim((string) ($resp['error'] ?? ''));
        throw new RuntimeException('Falha no upload GitHub (HTTP ' . $status . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
    }

    $decoded = json_decode((string) ($resp['body'] ?? ''), true);
    return is_array($decoded) ? $decoded : ['content' => ['path' => $path]];
}

/**
 * Lista arquivos no prefixo configurado do repositório privado GitHub.
 */
function grid402_backup_github_list_files(array $config, ?callable $httpTransport = null): array {
    if (empty($config['configured'])) {
        throw new RuntimeException('GitHub Backup não configurado.');
    }

    $transport = $httpTransport ?? 'grid402_gcs_default_http_transport';
    $prefix = (string) ($config['prefix'] ?? '');
    $encodedPrefix = $prefix !== ''
        ? '/' . implode('/', array_map('rawurlencode', explode('/', $prefix)))
        : '';
    $url = 'https://api.github.com/repos/' . $config['repo'] . '/contents' . $encodedPrefix . '?ref=' . rawurlencode((string) $config['branch']);

    $resp = $transport(
        'GET',
        $url,
        grid402_backup_github_headers((string) $config['token'], false),
        null,
        15
    );

    $status = (int) ($resp['status'] ?? 0);
    if ($status === 404) {
        return [];
    }
    if ($status < 200 || $status >= 300) {
        $errDetail = trim((string) ($resp['error'] ?? ''));
        throw new RuntimeException('Falha ao listar arquivos no GitHub (HTTP ' . $status . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
    }

    $decoded = json_decode((string) ($resp['body'] ?? ''), true);
    if (!is_array($decoded)) {
        return [];
    }

    $files = [];
    foreach ($decoded as $item) {
        if (is_array($item) && ($item['type'] ?? '') === 'file' && !empty($item['path']) && !empty($item['sha'])) {
            $files[] = [
                'path' => (string) $item['path'],
                'name' => (string) ($item['name'] ?? basename((string) $item['path'])),
                'sha' => (string) $item['sha'],
            ];
        }
    }

    return $files;
}

/**
 * Remove um arquivo antigo do repositório privado GitHub na rotação GFS.
 */
function grid402_backup_github_delete_file(
    array $config,
    string $path,
    string $sha,
    ?callable $httpTransport = null
): bool {
    if (empty($config['configured'])) {
        throw new RuntimeException('GitHub Backup não configurado.');
    }

    $transport = $httpTransport ?? 'grid402_gcs_default_http_transport';
    $encodedPath = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
    $url = 'https://api.github.com/repos/' . $config['repo'] . '/contents/' . $encodedPath;

    $payloadJson = json_encode([
        'message' => 'chore(backup): rotacao GFS remove ' . basename($path),
        'sha' => $sha,
        'branch' => (string) $config['branch'],
    ], JSON_UNESCAPED_SLASHES);

    $resp = $transport(
        'DELETE',
        $url,
        grid402_backup_github_headers((string) $config['token'], true),
        (string) $payloadJson,
        15
    );

    $status = (int) ($resp['status'] ?? 0);
    if ($status === 404) {
        return true;
    }
    if ($status < 200 || $status >= 300) {
        $errDetail = trim((string) ($resp['error'] ?? ''));
        throw new RuntimeException('Falha ao remover backup antigo no GitHub (HTTP ' . $status . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
    }

    return true;
}
