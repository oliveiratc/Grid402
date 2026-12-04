<?php
/**
 * Grid402 // Cliente Google Cloud Storage (PHP puro: JWT RS256 + OAuth2 + cURL)
 *
 * Autentica via Service Account sem dependências Composer e sem expor endpoint HTTP.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC') && php_sapi_name() !== 'cli' && basename($_SERVER['PHP_SELF'] ?? '') === 'gcs_client.php') {
    http_response_code(403);
    exit('Acesso direto proibido.');
}

/**
 * Resolve configurações do GCS a partir de variáveis de ambiente ou override explícito (para testes).
 */
function grid402_gcs_resolve_config(?array $override = null): array {
    $env = function (string $key, string $default = '') use ($override): string {
        if (is_array($override) && array_key_exists($key, $override)) {
            return trim((string) $override[$key]);
        }
        if (function_exists('grid402_env')) {
            return trim((string) grid402_env($key, $default));
        }
        $val = getenv($key);
        return $val !== false ? trim((string) $val) : $default;
    };

    $bucket = $env('GRID402_BACKUP_GCS_BUCKET', '');
    $prefix = trim($env('GRID402_BACKUP_GCS_PREFIX', 'storage/'), "/ \t\n\r\0\x0B");
    if ($prefix !== '') {
        $prefix .= '/';
    }

    $clientEmail = $env('GRID402_BACKUP_GCS_SA_EMAIL', '');
    $privateKey = $env('GRID402_BACKUP_GCS_PRIVATE_KEY', '');
    $saFile = $env('GRID402_BACKUP_GCS_SA_FILE', '');

    if ($saFile !== '' && is_file($saFile) && is_readable($saFile)) {
        $rawSa = @file_get_contents($saFile);
        if (is_string($rawSa) && $rawSa !== '') {
            $parsed = json_decode($rawSa, true);
            if (is_array($parsed)) {
                if ($clientEmail === '' && !empty($parsed['client_email'])) {
                    $clientEmail = trim((string) $parsed['client_email']);
                }
                if ($privateKey === '' && !empty($parsed['private_key'])) {
                    $privateKey = trim((string) $parsed['private_key']);
                }
            }
        }
    }

    if ($privateKey !== '') {
        $privateKey = str_replace(['\\r\\n', '\\n', "\r\n"], "\n", $privateKey);
    }

    $configured = ($bucket !== '' && $clientEmail !== '' && $privateKey !== '');

    return [
        'configured' => $configured,
        'bucket' => $bucket,
        'prefix' => $prefix,
        'client_email' => $clientEmail,
        'private_key' => $privateKey,
    ];
}

/**
 * Codificação Base64URL sem padding conforme RFC 7515/7519.
 */
function grid402_gcs_base64url(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * Constrói e assina um JWT RS256 para troca pelo access_token OAuth2 da Google.
 */
function grid402_gcs_build_jwt(string $clientEmail, string $privateKeyPem, ?int $now = null): string {
    $clientEmail = trim($clientEmail);
    $privateKeyPem = trim($privateKeyPem);
    if ($clientEmail === '' || $privateKeyPem === '') {
        throw new RuntimeException('Credenciais GCS ausentes para assinatura JWT.');
    }

    $iat = $now ?? time();
    $header = grid402_gcs_base64url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = grid402_gcs_base64url((string) json_encode([
        'iss' => $clientEmail,
        'scope' => 'https://www.googleapis.com/auth/devstorage.read_write',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $iat,
        'exp' => $iat + 3600,
    ], JSON_UNESCAPED_SLASHES));

    $signingInput = $header . '.' . $claims;
    $pkey = @openssl_pkey_get_private($privateKeyPem);
    if ($pkey === false) {
        throw new RuntimeException('Chave privada RSA da Service Account GCS inválida.');
    }

    $signature = '';
    $signed = @openssl_sign($signingInput, $signature, $pkey, OPENSSL_ALGO_SHA256);
    if (!$signed || $signature === '') {
        throw new RuntimeException('Falha ao assinar JWT RS256 com openssl_sign.');
    }

    return $signingInput . '.' . grid402_gcs_base64url($signature);
}

/**
 * Transporte HTTP padrão via cURL com validação TLS e timeouts seguros.
 */
function grid402_gcs_default_http_transport(string $method, string $url, array $headers, ?string $body, int $timeoutSec = 30): array {
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'body' => '', 'error' => 'Extensão cURL indisponível no PHP.'];
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return ['status' => 0, 'body' => '', 'error' => 'Não foi possível inicializar cURL.'];
    }

    $opts = [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => max(5, $timeoutSec),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }

    curl_setopt_array($ch, $opts);
    $respBody = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    return [
        'status' => $httpCode,
        'body' => is_string($respBody) ? $respBody : '',
        'error' => $curlErr !== '' ? $curlErr : '',
    ];
}

/**
 * Obtém um access_token OAuth2 de curta duração para a GCS JSON API.
 */
function grid402_gcs_fetch_access_token(array $config, ?callable $httpTransport = null): string {
    if (empty($config['configured'])) {
        throw new RuntimeException('Configuração GCS incompleta.');
    }

    $transport = $httpTransport ?? 'grid402_gcs_default_http_transport';
    $jwt = grid402_gcs_build_jwt((string) $config['client_email'], (string) $config['private_key']);
    $postBody = http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion' => $jwt,
    ]);

    $resp = $transport(
        'POST',
        'https://oauth2.googleapis.com/token',
        ['Content-Type: application/x-www-form-urlencoded'],
        $postBody,
        15
    );

    $status = (int) ($resp['status'] ?? 0);
    if ($status < 200 || $status >= 300) {
        $errDetail = trim((string) ($resp['error'] ?? ''));
        throw new RuntimeException('Falha OAuth2 GCS (HTTP ' . $status . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
    }

    $decoded = json_decode((string) ($resp['body'] ?? ''), true);
    $token = is_array($decoded) ? trim((string) ($decoded['access_token'] ?? '')) : '';
    if ($token === '') {
        throw new RuntimeException('Resposta OAuth2 GCS sem access_token.');
    }

    return $token;
}

/**
 * Realiza upload binário (uploadType=media) para um bucket GCS.
 */
function grid402_gcs_upload_object(array $config, string $objectName, string $binaryPayload, ?callable $httpTransport = null, ?string $accessToken = null): array {
    $transport = $httpTransport ?? 'grid402_gcs_default_http_transport';
    $token = $accessToken ?? grid402_gcs_fetch_access_token($config, $transport);
    $bucket = rawurlencode((string) $config['bucket']);
    $cleanObject = ltrim($objectName, '/');
    $url = 'https://storage.googleapis.com/upload/storage/v1/b/' . $bucket . '/o?uploadType=media&name=' . rawurlencode($cleanObject);

    $resp = $transport(
        'POST',
        $url,
        [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/octet-stream',
            'Content-Length: ' . strlen($binaryPayload),
        ],
        $binaryPayload,
        30
    );

    $status = (int) ($resp['status'] ?? 0);
    if ($status < 200 || $status >= 300) {
        $errDetail = trim((string) ($resp['error'] ?? ''));
        throw new RuntimeException('Falha no upload GCS (HTTP ' . $status . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
    }

    $decoded = json_decode((string) ($resp['body'] ?? ''), true);
    return is_array($decoded) ? $decoded : ['name' => $cleanObject, 'size' => (string) strlen($binaryPayload)];
}

/**
 * Lista objetos no bucket sob um prefixo específico.
 */
function grid402_gcs_list_objects(array $config, string $prefix, ?callable $httpTransport = null, ?string $accessToken = null): array {
    $transport = $httpTransport ?? 'grid402_gcs_default_http_transport';
    $token = $accessToken ?? grid402_gcs_fetch_access_token($config, $transport);
    $bucket = rawurlencode((string) $config['bucket']);
    $url = 'https://storage.googleapis.com/storage/v1/b/' . $bucket . '/o?prefix=' . rawurlencode($prefix);

    $resp = $transport(
        'GET',
        $url,
        ['Authorization: Bearer ' . $token],
        null,
        15
    );

    $status = (int) ($resp['status'] ?? 0);
    if ($status < 200 || $status >= 300) {
        $errDetail = trim((string) ($resp['error'] ?? ''));
        throw new RuntimeException('Falha ao listar objetos GCS (HTTP ' . $status . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
    }

    $decoded = json_decode((string) ($resp['body'] ?? ''), true);
    $items = is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
    $names = [];
    foreach ($items as $item) {
        if (is_array($item) && !empty($item['name'])) {
            $names[] = (string) $item['name'];
        }
    }
    return $names;
}

/**
 * Remove um objeto específico do bucket GCS.
 */
function grid402_gcs_delete_object(array $config, string $objectName, ?callable $httpTransport = null, ?string $accessToken = null): bool {
    $transport = $httpTransport ?? 'grid402_gcs_default_http_transport';
    $token = $accessToken ?? grid402_gcs_fetch_access_token($config, $transport);
    $bucket = rawurlencode((string) $config['bucket']);
    $cleanObject = ltrim($objectName, '/');
    $url = 'https://storage.googleapis.com/storage/v1/b/' . $bucket . '/o/' . rawurlencode($cleanObject);

    $resp = $transport(
        'DELETE',
        $url,
        ['Authorization: Bearer ' . $token],
        null,
        15
    );

    $status = (int) ($resp['status'] ?? 0);
    if ($status === 404) {
        return true;
    }
    if ($status < 200 || $status >= 300) {
        $errDetail = trim((string) ($resp['error'] ?? ''));
        throw new RuntimeException('Falha ao remover objeto GCS (HTTP ' . $status . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
    }

    return true;
}
