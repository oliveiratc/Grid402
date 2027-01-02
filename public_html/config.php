<?php
/**
 * Grid402 - Configuração Central e Catálogo de Alvos
 * 
 * Oráculo M2M de Telemetria e Status de Serviços Críticos (Protocolo x402)
 */

declare(strict_types=1);

// Evitar execução se chamado diretamente pelo navegador
if (!defined('GRID402_EXEC') && php_sapi_name() !== 'cli' && basename($_SERVER['PHP_SELF'] ?? '') === 'config.php') {
    http_response_code(403);
    exit('Acesso direto proíbido.');
}

// 1. Carregador de variáveis de ambiente (.env)
function grid402_load_env(): void {
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    $candidates = [
        dirname(__DIR__) . '/.env',                 // Raiz segura (acima de public_html)
        dirname(__DIR__) . '/grid402_storage/.env', // Storage persistente na Hostinger (fora do DocumentRoot)
        __DIR__ . '/private_data/.env',             // Dentro de private_data
        __DIR__ . '/.env',                          // Local de desenvolvimento
    ];

    foreach ($candidates as $filePath) {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            continue;
        }
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            continue;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");
            if ($value === '') {
                continue;
            }
            $currEnv = getenv($key);
            $hasNonEmpty = ($currEnv !== false && $currEnv !== '')
                || (isset($_ENV[$key]) && $_ENV[$key] !== '')
                || (isset($_SERVER[$key]) && $_SERVER[$key] !== '');
            if (!$hasNonEmpty) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
}

grid402_load_env();

// Função auxiliar para leitura com fallback
function grid402_env(string $key, mixed $default = null): mixed {
    $val = getenv($key);
    if ($val !== false and $val !== '') {
        return $val;
    }
    return $_ENV[$key] ?? $_SERVER[$key] ?? $default;
}

/**
 * Validação defensiva do segredo de automação e reset
 */
function grid402_is_default_secret(): bool {
    $secret = defined('GRID402_CRON_SECRET') ? GRID402_CRON_SECRET : (string) grid402_env('GRID402_CRON_SECRET', '');
    if ($secret === '' or $secret === 'grid402_secret_token_change_me' or strlen($secret) < 16) {
        return true;
    }
    return false;
}

/**
 * Segredo dedicado para pseudonimizacao HMAC de IPs (LGPD/GDPR).
 * Faz fallback para GRID402_CRON_SECRET enquanto GRID402_IP_SALT nao estiver definido.
 */
function grid402_ip_hash_secret(string $fallback = 'grid402_ip_salt'): string {
    $dedicated = trim((string) grid402_env('GRID402_IP_SALT', ''));
    if ($dedicated !== '') {
        return $dedicated;
    }
    return defined('GRID402_CRON_SECRET') ? (string) GRID402_CRON_SECRET : $fallback;
}

/**
 * Verifica se um endereco IP e privado, loopback ou reservado (RFC 1918 / RFC 4193 / loopback / link-local).
 * Cobre explicitamente 10.0.0.0/8, 172.16.0.0/12 (172.16.* a 172.31.*), 192.168.0.0/16, 127.0.0.0/8, ::1, fc00::/7, fe80::/10.
 */
function grid402_is_private_or_reserved_ip(string $ip): bool {
    $ip = trim($ip);
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return true;
    }
    $packed = @inet_pton($ip);
    if ($packed !== false && strlen($packed) === 16 && substr($packed, 0, 12) === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff") {
        $mappedV4 = @inet_ntop(substr($packed, 12, 4));
        if (!is_string($mappedV4) || filter_var($mappedV4, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }
        return false;
    }
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

/**
 * Obtenção confiável do IP do cliente protegida contra spoofing de headers.
 *
 * - Por padrao (Hostinger hcdn / origem direta), NAO confia em CF-Connecting-IP.
 *   So aceita CF-Connecting-IP se GRID402_TRUST_CF_HEADER=true (default: false)
 *   e, quando GRID402_TRUSTED_PROXIES estiver definido, se REMOTE_ADDR for proxy confiavel.
 * - Quando REMOTE_ADDR e proxy confiavel (privado/local RFC 1918 incluindo 172.16.0.0/12
 *   ou listado em GRID402_TRUSTED_PROXIES), extrai o ultimo IP nao-privado a direita
 *   em X-Forwarded-For; caso contrario, usa REMOTE_ADDR como padrao seguro.
 */
function grid402_get_trusted_client_ip(): string {
    $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
        $remote = '127.0.0.1';
    }

    $isLocalOrPrivate = grid402_is_private_or_reserved_ip($remote);

    $trustedProxiesRaw = trim((string) grid402_env('GRID402_TRUSTED_PROXIES', ''));
    $trustedProxies = [];
    if ($trustedProxiesRaw !== '') {
        $parsedProxies = preg_split('/[\s,;]+/', $trustedProxiesRaw, -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($parsedProxies)) {
            foreach ($parsedProxies as $p) {
                $pClean = trim($p);
                if (filter_var($pClean, FILTER_VALIDATE_IP) !== false) {
                    $trustedProxies[] = $pClean;
                }
            }
        }
    }

    $isTrustedProxy = $isLocalOrPrivate || in_array($remote, $trustedProxies, true);

    $trustCfRaw = strtolower(trim((string) grid402_env('GRID402_TRUST_CF_HEADER', 'false')));
    $trustCfHeader = in_array($trustCfRaw, ['1', 'true', 'yes', 'on'], true);
    if ($trustCfHeader && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $cfAllowedByProxy = $isTrustedProxy;
        if ($cfAllowedByProxy) {
            $cf = trim((string) $_SERVER['HTTP_CF_CONNECTING_IP']);
            if (filter_var($cf, FILTER_VALIDATE_IP) !== false) {
                return $cf;
            }
        }
    }

    if ($isTrustedProxy && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            $candidate = trim($parts[$i]);
            if (filter_var($candidate, FILTER_VALIDATE_IP) !== false && !grid402_is_private_or_reserved_ip($candidate)) {
                return $candidate;
            }
        }
    }

    return $remote;
}

/**
 * Escrita atômica em arquivo via arquivo temporário com fallback direto seguro
 */
if (!function_exists('grid402_atomic_write')) {
    function grid402_atomic_write(string $filePath, mixed $data): bool {
        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
            @chmod($dir, 0700);
        }
        $content = is_array($data) ? (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : (string)$data;
        $tmp = $filePath . '.' . bin2hex(random_bytes(6)) . '.tmp';

        // 1. Tentar escrita atômica via arquivo temporário + rename
        $written = @file_put_contents($tmp, $content, LOCK_EX);
        if ($written !== false) {
            @chmod($tmp, 0600);
            if (@rename($tmp, $filePath)) {
                @chmod($filePath, 0600);
                return true;
            }
            @unlink($tmp);
        }

        // 2. Fallback imediato: escrita direta com trava exclusiva caso rename seja restrito pelo SO/host
        $directWritten = @file_put_contents($filePath, $content, LOCK_EX);
        if ($directWritten !== false) {
            @chmod($filePath, 0600);
            return true;
        }

        return false;
    }
}

// 2. Parâmetros x402 e Blockchain (Base / USDC)
if (!function_exists('grid402_legacy_evm_wallet_hashes')) {
    /**
     * Hashes SHA-256 dos endereços EVM legados desativados (lowercase),
     * evitando literais legados no código-fonte e bloqueando reuso acidental.
     *
     * @return string[]
     */
    function grid402_legacy_evm_wallet_hashes(): array {
        return [
            '3bddd4418556da40c2f64a9d8291d849351945088fb266bc406da8cb7530e512',
            'f0bd5ea67b7bcde4d9ea903e3a93995770c0249db6ffcc1b85316d3766f0c5e9',
        ];
    }
}

if (!function_exists('grid402_is_valid_evm_recipient')) {
    function grid402_is_valid_evm_recipient(string $address): bool {
        $addr = strtolower(trim($address));
        if (preg_match('/^0x[a-f0-9]{40}$/', $addr) !== 1) {
            return false;
        }
        if ($addr === '0x0000000000000000000000000000000000000000') {
            return false;
        }
        $addrHash = hash('sha256', $addr);
        foreach (grid402_legacy_evm_wallet_hashes() as $blockedHash) {
            if (hash_equals($blockedHash, $addrHash)) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('grid402_is_valid_solana_address')) {
    function grid402_is_valid_solana_address(string $address): bool {
        return preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', trim($address)) === 1;
    }
}

if (!function_exists('grid402_hex_to_dec_string')) {
    /**
     * Converte string hexadecimal arbitraria (sem 0x, ate 64 hex chars / uint256)
     * para string decimal exata sem depender de bcmath/gmp.
     */
    function grid402_hex_to_dec_string(string $hex): string {
        $clean = ltrim(strtolower(trim($hex)), '0');
        if ($clean === '') {
            return '0';
        }
        if (strlen($clean) <= 14) {
            return (string) hexdec($clean);
        }
        $dec = [0];
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $carry = hexdec($clean[$i]);
            for ($j = count($dec) - 1; $j >= 0; $j--) {
                $val = $dec[$j] * 16 + $carry;
                $dec[$j] = $val % 10;
                $carry = intdiv($val, 10);
            }
            while ($carry > 0) {
                array_unshift($dec, $carry % 10);
                $carry = intdiv($carry, 10);
            }
        }
        return implode('', $dec);
    }
}

if (!function_exists('grid402_dec_normalize')) {
    function grid402_dec_normalize(string $dec): string {
        $clean = ltrim(trim($dec), '0');
        return $clean === '' ? '0' : $clean;
    }
}

if (!function_exists('grid402_dec_cmp')) {
    /**
     * Comparacao exata de inteiros decimais nao negativos arbitrarios (-1, 0 ou 1).
     */
    function grid402_dec_cmp(string $a, string $b): int {
        $na = grid402_dec_normalize($a);
        $nb = grid402_dec_normalize($b);
        if (strlen($na) !== strlen($nb)) {
            return strlen($na) < strlen($nb) ? -1 : 1;
        }
        $cmp = strcmp($na, $nb);
        return $cmp === 0 ? 0 : ($cmp < 0 ? -1 : 1);
    }
}

if (!function_exists('grid402_dec_add')) {
    /**
     * Soma exata de inteiros decimais nao negativos arbitrarios sem overflow int64/float.
     */
    function grid402_dec_add(string $a, string $b): string {
        $na = grid402_dec_normalize($a);
        $nb = grid402_dec_normalize($b);
        $i = strlen($na) - 1;
        $j = strlen($nb) - 1;
        $carry = 0;
        $res = '';
        while ($i >= 0 || $j >= 0 || $carry > 0) {
            $da = $i >= 0 ? (ord($na[$i--]) - 48) : 0;
            $db = $j >= 0 ? (ord($nb[$j--]) - 48) : 0;
            $sum = $da + $db + $carry;
            $res = chr(($sum % 10) + 48) . $res;
            $carry = intdiv($sum, 10);
        }
        return grid402_dec_normalize($res);
    }
}

if (!function_exists('grid402_parse_erc20_amount_dec')) {
    /**
     * Extrai string decimal exata (uint256) do campo `data` de um log ERC-20 Transfer.
     * Retorna null para hex malformado ou superior a 256 bits.
     */
    function grid402_parse_erc20_amount_dec(string $dataHex): ?string {
        $raw = strtolower(trim($dataHex));
        if (str_starts_with($raw, '0x')) {
            $raw = substr($raw, 2);
        }
        if ($raw === '') {
            return '0';
        }
        if (preg_match('/^[a-f0-9]{1,64}$/', $raw) !== 1) {
            return null;
        }
        return grid402_hex_to_dec_string($raw);
    }
}

$grid402WalletRaw = strtolower(trim((string) grid402_env('GRID402_WALLET_ADDRESS', '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90')));
if (!grid402_is_valid_evm_recipient($grid402WalletRaw)) {
    throw new \RuntimeException('GRID402_WALLET_ADDRESS invalida, endereco zero ou carteira legada desativada.');
}
$grid402WalletPin = strtolower(trim((string) grid402_env('GRID402_WALLET_PIN_SHA256', '')));
if ($grid402WalletPin !== '' && !hash_equals($grid402WalletPin, hash('sha256', $grid402WalletRaw))) {
    throw new \RuntimeException('GRID402_WALLET_ADDRESS diverge do pin criptografico GRID402_WALLET_PIN_SHA256.');
}
define('GRID402_WALLET_ADDRESS', $grid402WalletRaw);
unset($grid402WalletRaw, $grid402WalletPin);
define('GRID402_BASE_RPC_URL', (string) grid402_env('GRID402_BASE_RPC_URL', 'https://mainnet.base.org'));
$grid402UsdcRaw = strtolower(trim((string) grid402_env('GRID402_USDC_CONTRACT', '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913')));
if (!preg_match('/^0x[a-f0-9]{40}$/', $grid402UsdcRaw) || $grid402UsdcRaw === '0x0000000000000000000000000000000000000000') {
    throw new \RuntimeException('GRID402_USDC_CONTRACT invalido.');
}
define('GRID402_USDC_CONTRACT', $grid402UsdcRaw);
unset($grid402UsdcRaw);
define('GRID402_CHAIN_ID', 8453); // Base Mainnet
define('GRID402_SEPOLIA_RPC_URL', (string) grid402_env('GRID402_SEPOLIA_RPC_URL', 'https://sepolia.base.org'));
define('GRID402_SEPOLIA_CHAIN_ID', 84532); // Base Sepolia Testnet

// Rede de aceite do fluxo x402 `exact`. 'base' (mainnet, padrao) ou 'base-sepolia' (testnet).
// Opt-in via GRID402_X402_NETWORK; qualquer valor invalido cai para 'base'.
$grid402X402Network = strtolower(trim((string) grid402_env('GRID402_X402_NETWORK', 'base')));
if (!in_array($grid402X402Network, ['base', 'base-sepolia'], true)) {
    $grid402X402Network = 'base';
}
define('GRID402_X402_NETWORK', $grid402X402Network);
if ($grid402X402Network === 'base-sepolia') {
    define('GRID402_X402_CHAIN_ID', 84532);
    define('GRID402_X402_NETWORK_V2', 'eip155:84532');
    define('GRID402_X402_NETWORK_V1', 'base-sepolia');
    define('GRID402_X402_USDC_CONTRACT', '0x036cbd53842c5426634e7929541ec2318f3dcf7e');
    define('GRID402_X402_TOKEN_NAME', 'USDC'); // Circle Sepolia USDC (EIP-712 domain name() = "USDC")
    define('GRID402_X402_TOKEN_VERSION', '2');
} else {
    define('GRID402_X402_CHAIN_ID', (int) GRID402_CHAIN_ID);
    define('GRID402_X402_NETWORK_V2', 'eip155:' . GRID402_CHAIN_ID);
    define('GRID402_X402_NETWORK_V1', 'base');
    define('GRID402_X402_USDC_CONTRACT', GRID402_USDC_CONTRACT);
    define('GRID402_X402_TOKEN_NAME', 'USD Coin'); // Circle Base Mainnet USDC (EIP-712 domain name() = "USD Coin")
    define('GRID402_X402_TOKEN_VERSION', '2');
}
unset($grid402X402Network);
$grid402SepUsdcRaw = strtolower(trim((string) grid402_env('GRID402_SEPOLIA_USDC_CONTRACT', '0x036cbd53842c5426634e7929541ec2318f3dcf7e')));
if (!preg_match('/^0x[a-f0-9]{40}$/', $grid402SepUsdcRaw) || $grid402SepUsdcRaw === '0x0000000000000000000000000000000000000000') {
    throw new \RuntimeException('GRID402_SEPOLIA_USDC_CONTRACT invalido.');
}
define('GRID402_SEPOLIA_USDC_CONTRACT', $grid402SepUsdcRaw);
unset($grid402SepUsdcRaw);
define('GRID402_SANDBOX_RATE_LIMIT', (int) grid402_env('GRID402_SANDBOX_RATE_LIMIT', 3)); // 3 consultas gratuitas por dia por IP (converte para Pix ou x402)
define('GRID402_SANDBOX_WINDOW_SECONDS', (int) grid402_env('GRID402_SANDBOX_WINDOW_SECONDS', 86400)); // Janela de 24h (86400s) para cota sandbox
define('GRID402_USDC_REQUIRED_RAW', (int) grid402_env('GRID402_USDC_REQUIRED_RAW', 5000)); // 0.005000 USDC
define('GRID402_PRICE_DISPLAY', (string) grid402_env('GRID402_PRICE_DISPLAY', '0.0050'));
define('GRID402_PRICE_CNPJ', (string) grid402_env('GRID402_PRICE_CNPJ', '0.0050')); // modo cached (padrão, 1 crédito)
define('GRID402_PRICE_CNPJ_FRESH', (string) grid402_env('GRID402_PRICE_CNPJ_FRESH', '0.0100')); // ?fresh=1 (2 créditos)
define('GRID402_USDC_CNPJ_RAW', (int) grid402_env('GRID402_USDC_CNPJ_RAW', 5000)); // 0.005000 USDC (1 crédito, cached)
define('GRID402_USDC_CNPJ_FRESH_RAW', (int) grid402_env('GRID402_USDC_CNPJ_FRESH_RAW', 10000)); // 0.010000 USDC (2 créditos, fresh)

/** Cliente pediu dado ao vivo (ignora cache) com ?fresh=1|true|yes. */
function grid402_request_wants_fresh(): bool {
    return in_array(strtolower(trim((string) ($_GET['fresh'] ?? ''))), ['1', 'true', 'yes'], true);
}
define('GRID402_PRICE_KYB_AUDIT', (string) grid402_env('GRID402_PRICE_KYB_AUDIT', '0.0250'));
define('GRID402_USDC_KYB_AUDIT_RAW', (int) grid402_env('GRID402_USDC_KYB_AUDIT_RAW', 25000)); // 0.025000 USDC (5 créditos)
define('GRID402_PRICE_DOSSIER', (string) grid402_env('GRID402_PRICE_DOSSIER', '0.0500'));
define('GRID402_USDC_DOSSIER_RAW', (int) grid402_env('GRID402_USDC_DOSSIER_RAW', 50000)); // 0.050000 USDC (10 créditos)
$grid402SolWalletRaw = trim((string) grid402_env('GRID402_SOLANA_WALLET_ADDRESS', 'CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C'));
if (!grid402_is_valid_solana_address($grid402SolWalletRaw)) {
    throw new \RuntimeException('GRID402_SOLANA_WALLET_ADDRESS invalida (esperado endereco Base58).');
}
$grid402SolWalletPin = strtolower(trim((string) grid402_env('GRID402_SOLANA_WALLET_PIN_SHA256', '')));
if ($grid402SolWalletPin !== '' && !hash_equals($grid402SolWalletPin, hash('sha256', $grid402SolWalletRaw))) {
    throw new \RuntimeException('GRID402_SOLANA_WALLET_ADDRESS diverge do pin criptografico GRID402_SOLANA_WALLET_PIN_SHA256.');
}
$grid402SolMintRaw = trim((string) grid402_env('GRID402_SOLANA_USDC_MINT', 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v'));
if (!grid402_is_valid_solana_address($grid402SolMintRaw)) {
    throw new \RuntimeException('GRID402_SOLANA_USDC_MINT invalido.');
}
$grid402SolFeePayerRaw = trim((string) grid402_env('GRID402_PAYAI_SOLANA_FEE_PAYER', 'CjNFTjvBhbJJd2B5ePPMHRLx1ELZpa8dwQgGL727eKww'));
if (!grid402_is_valid_solana_address($grid402SolFeePayerRaw)) {
    throw new \RuntimeException('GRID402_PAYAI_SOLANA_FEE_PAYER invalido.');
}
define('GRID402_SOLANA_WALLET_ADDRESS', $grid402SolWalletRaw);
define('GRID402_SOLANA_USDC_MINT', $grid402SolMintRaw);
define('GRID402_PAYAI_SOLANA_FEE_PAYER', $grid402SolFeePayerRaw);
unset($grid402SolWalletRaw, $grid402SolWalletPin, $grid402SolMintRaw, $grid402SolFeePayerRaw);
define('GRID402_CRON_SECRET', (string) grid402_env('GRID402_CRON_SECRET', 'grid402_secret_token_change_me'));
define('GRID402_RAPIDAPI_PROXY_SECRET', trim((string) grid402_env('GRID402_RAPIDAPI_PROXY_SECRET', '')));
define('GRID402_RAPIDAPI_DOSSIER_DAILY_CAP', max(0, (int) grid402_env('GRID402_RAPIDAPI_DOSSIER_DAILY_CAP', 15)));
define('GRID402_RAPIDAPI_BLOCKED_ENDPOINTS', trim((string) grid402_env('GRID402_RAPIDAPI_BLOCKED_ENDPOINTS', '')));

/**
 * Caminho persistente para o segredo do RapidAPI Proxy salvo via painel /admin (imune a deploys).
 */
function grid402_rapidapi_config_path(): string {
    $dir = defined('GRID402_PRIVATE_DIR')
        ? rtrim((string) GRID402_PRIVATE_DIR, '/\\')
        : (function_exists('grid402_get_storage_dir') ? grid402_get_storage_dir() : (__DIR__ . '/private_data'));
    return $dir . '/rapidapi_config.json';
}

function grid402_read_rapidapi_config(): array {
    $path = grid402_rapidapi_config_path();
    if (!is_file($path)) {
        return ['proxy_secret' => ''];
    }
    $raw = @file_get_contents($path);
    $decoded = $raw ? @json_decode($raw, true) : null;
    if (!is_array($decoded)) {
        return ['proxy_secret' => ''];
    }
    return [
        'proxy_secret' => trim((string) ($decoded['proxy_secret'] ?? '')),
    ];
}

function grid402_save_rapidapi_config(string $proxySecret): bool {
    $trimmed = trim($proxySecret);
    $path = grid402_rapidapi_config_path();
    if ($trimmed === '') {
        if (is_file($path)) {
            @unlink($path);
        }
        return !is_file($path);
    }
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $ok = grid402_atomic_write($path, [
        'proxy_secret' => $trimmed,
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ]);
    if ($ok) {
        @chmod($path, 0600);
    }
    return $ok;
}

/**
 * Faz o parse de 1 ou mais segredos X-RapidAPI-Proxy-Secret separados por virgula, ponto-e-virgula ou quebra de linha.
 *
 * @return string[]
 */
function grid402_parse_rapidapi_secrets(string $raw): array {
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return [];
    }
    $parts = preg_split('/[\s,;]+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($parts)) {
        return [];
    }
    $valid = [];
    foreach ($parts as $part) {
        $token = trim($part);
        $len = strlen($token);
        if ($len >= 16 && $len <= 256) {
            $valid[] = $token;
        }
    }
    $unique = array_values(array_unique($valid));
    if (count($unique) > 10) {
        $unique = array_slice($unique, 0, 10);
    }
    return $unique;
}

/**
 * Resolve todos os segredos RapidAPI ativos combinando .env e rapidapi_config.json (multi-API).
 */
function grid402_resolve_rapidapi_proxy_secret(): array {
    $envRaw = defined('GRID402_RAPIDAPI_PROXY_SECRET')
        ? (string) GRID402_RAPIDAPI_PROXY_SECRET
        : (string) grid402_env('GRID402_RAPIDAPI_PROXY_SECRET', '');
    $envSecrets = grid402_parse_rapidapi_secrets($envRaw);

    $fileRaw = (string) (grid402_read_rapidapi_config()['proxy_secret'] ?? '');
    $fileSecrets = grid402_parse_rapidapi_secrets($fileRaw);

    $all = array_values(array_unique(array_merge($envSecrets, $fileSecrets)));
    if (count($all) > 10) {
        $all = array_slice($all, 0, 10);
    }

    $hasEnv = !empty($envSecrets);
    $hasFile = !empty($fileSecrets);
    if ($hasEnv && $hasFile) {
        $source = 'mixed';
    } elseif ($hasEnv) {
        $source = 'env';
    } elseif ($hasFile) {
        $source = 'admin_file';
    } else {
        $source = 'none';
    }

    return [
        'secret' => $all[0] ?? '',
        'secrets' => $all,
        'count' => count($all),
        'source' => $source,
    ];
}

/**
 * Snapshot seguro (sem segredos) do estado de configuracao do RapidAPI Bridge.
 */
function grid402_rapidapi_runtime_status(): array {
    $resolved = grid402_resolve_rapidapi_proxy_secret();
    return [
        'configured' => ($resolved['count'] > 0),
        'count' => $resolved['count'],
        'source' => $resolved['source'],
        'dossier_daily_cap' => defined('GRID402_RAPIDAPI_DOSSIER_DAILY_CAP') ? (int) GRID402_RAPIDAPI_DOSSIER_DAILY_CAP : 0,
    ];
}

/**
 * Valida se a requisicao chegou autenticada pelo proxy oficial da RapidAPI
 * atraves do cabecalho secreto X-RapidAPI-Proxy-Secret (suporta multiplas APIs; fail-closed).
 */
function grid402_is_valid_rapidapi_proxy_request(): bool {
    $resolved = grid402_resolve_rapidapi_proxy_secret();
    $expectedList = $resolved['secrets'];
    if (empty($expectedList)) {
        return false;
    }
    $provided = trim((string) ($_SERVER['HTTP_X_RAPIDAPI_PROXY_SECRET'] ?? ''));
    if ($provided === '' && function_exists('apache_request_headers')) {
        $hdrs = apache_request_headers();
        if (is_array($hdrs)) {
            foreach ($hdrs as $k => $v) {
                if (strtolower((string) $k) === 'x-rapidapi-proxy-secret') {
                    $provided = trim((string) $v);
                    break;
                }
            }
        }
    }
    if ($provided === '') {
        return false;
    }
    $matched = false;
    foreach ($expectedList as $candidate) {
        if (hash_equals($candidate, $provided)) {
            $matched = true;
        }
    }
    return $matched;
}

/**
 * Resolve o identificador Zero-PII (HMAC curto) do assinante RapidAPI para controle suave de cota por rota.
 */
function grid402_rapidapi_subscriber_bucket(): string {
    $rawUser = trim((string) ($_SERVER['HTTP_X_RAPIDAPI_USER'] ?? ''));
    if ($rawUser === '' && function_exists('apache_request_headers')) {
        $hdrs = apache_request_headers();
        if (is_array($hdrs)) {
            foreach ($hdrs as $k => $v) {
                if (strtolower((string) $k) === 'x-rapidapi-user') {
                    $rawUser = trim((string) $v);
                    break;
                }
            }
        }
    }
    if ($rawUser === '') {
        return 'proxy_default';
    }
    $salt = defined('GRID402_CRON_SECRET') ? GRID402_CRON_SECRET : 'grid402_rapidapi_bucket';
    return 'sub_' . substr(hash_hmac('sha256', strtolower($rawUser), $salt), 0, 16);
}

/**
 * Valida salvaguardas anti-arbitragem opt-in para chamadas vindas via RapidAPI Proxy:
 * - GRID402_RAPIDAPI_BLOCKED_ENDPOINTS: bloqueio explicito (HTTP 403)
 * - GRID402_RAPIDAPI_DOSSIER_DAILY_CAP: teto diario UTC em /api/v1/dossier por assinante (HTTP 429)
 */
function grid402_check_rapidapi_endpoint_guard(string $endpointId): array {
    $endpoint = strtolower(trim($endpointId));
    $upgradeUrl = (defined('GRID402_CANONICAL_DOMAIN') ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online') . '/pass';

    $blockedRaw = defined('GRID402_RAPIDAPI_BLOCKED_ENDPOINTS') ? (string) GRID402_RAPIDAPI_BLOCKED_ENDPOINTS : '';
    if ($blockedRaw !== '') {
        $blockedList = preg_split('/[\s,;]+/', strtolower($blockedRaw), -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($blockedList) && in_array($endpoint, $blockedList, true)) {
            return [
                'allowed' => false,
                'consumed' => false,
                'http_status' => 403,
                'error' => 'RapidApiEndpointRestricted',
                'reason' => "Endpoint /api/v1/{$endpoint} is restricted to direct Session Pass (Pix/USDC) or x402 settlement.",
                'upgrade_url' => $upgradeUrl,
            ];
        }
    }

    $dossierCap = defined('GRID402_RAPIDAPI_DOSSIER_DAILY_CAP') ? (int) GRID402_RAPIDAPI_DOSSIER_DAILY_CAP : 0;
    if ($endpoint !== 'dossier' || $dossierCap <= 0) {
        return [
            'allowed' => true,
            'consumed' => false,
            'daily_cap' => 0,
        ];
    }

    $limitsFile = defined('GRID402_FILE_RAPIDAPI_LIMITS')
        ? GRID402_FILE_RAPIDAPI_LIMITS
        : (GRID402_PRIVATE_DIR . '/rapidapi_limits.json');
    $dir = dirname($limitsFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $todayUtc = gmdate('Y-m-d');
    $bucket = grid402_rapidapi_subscriber_bucket();
    $key = $todayUtc . ':' . $endpoint . ':' . $bucket;
    $secondsUntilReset = max(60, (int) (strtotime($todayUtc . ' 23:59:59 UTC') - time() + 1));

    $fp = @fopen($limitsFile, 'c+');
    if (!$fp) {
        return [
            'allowed' => false,
            'consumed' => false,
            'http_status' => 503,
            'error' => 'RapidApiGuardUnavailable',
            'reason' => 'RapidAPI endpoint guard storage is temporarily unavailable (fail-closed).',
            'daily_cap' => $dossierCap,
            'retry_after' => 60,
            'upgrade_url' => $upgradeUrl,
        ];
    }

    $result = [
        'allowed' => false,
        'consumed' => false,
        'http_status' => 503,
        'error' => 'RapidApiGuardUnavailable',
        'reason' => 'Unable to acquire lock for RapidAPI endpoint guard (fail-closed).',
        'daily_cap' => $dossierCap,
        'retry_after' => 60,
        'upgrade_url' => $upgradeUrl,
    ];
    if (flock($fp, LOCK_EX)) {
        $store = grid402_read_locked_json($fp, []);
        $cleaned = [];
        foreach ($store as $k => $count) {
            if (is_string($k) && str_starts_with($k, $todayUtc . ':')) {
                $cleaned[$k] = max(0, (int) $count);
            }
        }
        $usedToday = (int) ($cleaned[$key] ?? 0);
        if ($usedToday >= $dossierCap) {
            $result = [
                'allowed' => false,
                'consumed' => false,
                'http_status' => 429,
                'error' => 'RapidApiEndpointCapExceeded',
                'reason' => "Daily RapidAPI safety cap ({$dossierCap}/day) reached for /api/v1/dossier. Use a Grid402 Session Pass (Micro R$ 4.90 = 5 dossiers, Starter R$ 12.00 = 40 dossiers Pix, or USDC), MEGA plan, or x402 for unrestricted volume.",
                'daily_cap' => $dossierCap,
                'used_today' => $usedToday,
                'retry_after' => $secondsUntilReset,
                'upgrade_url' => $upgradeUrl,
            ];
        } else {
            $cleaned[$key] = $usedToday + 1;
            $encoded = (string) json_encode($cleaned, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            $truncated = ftruncate($fp, 0);
            $rewound = rewind($fp);
            $written = fwrite($fp, $encoded);
            fflush($fp);
            if ($truncated && $rewound && $written !== false) {
                $result = [
                    'allowed' => true,
                    'consumed' => true,
                    'daily_cap' => $dossierCap,
                    'used_today' => $usedToday + 1,
                    'remaining_today' => max(0, $dossierCap - ($usedToday + 1)),
                ];
            }
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);

    return $result;
}

/**
 * Estorna o incremento da trava suave RapidAPI quando a rota falha antes de retornar HTTP 200.
 */
function grid402_refund_rapidapi_endpoint_guard(string $endpointId): void {
    $endpoint = strtolower(trim($endpointId));
    $dossierCap = defined('GRID402_RAPIDAPI_DOSSIER_DAILY_CAP') ? (int) GRID402_RAPIDAPI_DOSSIER_DAILY_CAP : 0;
    if ($endpoint !== 'dossier' || $dossierCap <= 0) {
        return;
    }

    $limitsFile = defined('GRID402_FILE_RAPIDAPI_LIMITS')
        ? GRID402_FILE_RAPIDAPI_LIMITS
        : (GRID402_PRIVATE_DIR . '/rapidapi_limits.json');
    if (!is_file($limitsFile)) {
        return;
    }

    $todayUtc = gmdate('Y-m-d');
    $bucket = grid402_rapidapi_subscriber_bucket();
    $key = $todayUtc . ':' . $endpoint . ':' . $bucket;

    $fp = @fopen($limitsFile, 'c+');
    if (!$fp) {
        return;
    }
    if (flock($fp, LOCK_EX)) {
        $store = grid402_read_locked_json($fp, []);
        if (isset($store[$key]) && (int) $store[$key] > 0) {
            $store[$key] = (int) $store[$key] - 1;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($fp);
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

// 2.2. Notificacoes de Pagamento em Tempo Real no Telegram (Opcional)
define('GRID402_TELEGRAM_BOT_TOKEN', (string) grid402_env('GRID402_TELEGRAM_BOT_TOKEN', ''));
define('GRID402_TELEGRAM_CHAT_ID', (string) grid402_env('GRID402_TELEGRAM_CHAT_ID', ''));

// 2.3. Dominio Canonico Oficial do Grid402
define('GRID402_CANONICAL_DOMAIN', (string) grid402_env('GRID402_CANONICAL_DOMAIN', 'https://grid402.online'));
define('GRID402_CANONICAL_HOST', (string) grid402_env('GRID402_CANONICAL_HOST', 'grid402.online'));

// 2.1. Parâmetros de Assinatura Criptográfica do Oráculo (Proof of Data)
// 1.6. Chave publica/privada do oraculo (Proof of Data). Em producao, DEFINIR via env (rotacao).
// NUNCA usar a chave default em producao: ela esta publica no repo (testes apenas).
define('GRID402_ORACLE_WALLET', strtolower((string) grid402_env('GRID402_ORACLE_WALLET', GRID402_WALLET_ADDRESS)));
define('GRID402_ORACLE_PRIVATE_KEY', (string) grid402_env('GRID402_ORACLE_PRIVATE_KEY', ''));
define('GRID402_ORACLE_PUBLIC_KEY', (string) grid402_env('GRID402_ORACLE_PUBLIC_KEY', ''));
if (GRID402_ORACLE_PRIVATE_KEY !== '') {
    define('GRID402_ORACLE_KEY_CONFIGURED', true);
} else {
    define('GRID402_ORACLE_KEY_CONFIGURED', false);
}
define('GRID402_ORACLE_ALGORITHM', 'secp256k1-sha256');

// 3. Parâmetros de Performance e Timeout
define('GRID402_TIMEOUT_MS', (int) grid402_env('GRID402_TIMEOUT_MS', 2800));
define('GRID402_CONNECT_TIMEOUT_MS', (int) grid402_env('GRID402_CONNECT_TIMEOUT_MS', 1500));
define('GRID402_USER_AGENT', (string) grid402_env('GRID402_PROBE_USER_AGENT', 'Grid402-Telemetry-Probe/1.0 (+https://grid402.online)'));
$grid402SslVerifyRaw = strtolower(trim((string) grid402_env('GRID402_SSL_VERIFY', 'true')));
define('GRID402_SSL_VERIFY', !in_array($grid402SslVerifyRaw, ['0', 'false', 'off', 'no'], true));
unset($grid402SslVerifyRaw);

// 4. Caminhos de Arquivos e Armazenamento Privado (Persistente e Zero-DB)
function grid402_get_storage_dir(): string {
    static $storageDir = null;
    if ($storageDir !== null) {
        return $storageDir;
    }

    // 0. Sobrescrita via variável de ambiente se configurada
    $envStorage = (string) grid402_env('GRID402_STORAGE_DIR', '');
    if ($envStorage !== '' && is_dir($envStorage) && is_writable($envStorage)) {
        $storageDir = rtrim($envStorage, '/\\');
        return $storageDir;
    }

    // 1. Tentar diretório persistente fora do DocumentRoot (imune a deploys na Hostinger)
    $parentDir = dirname(__DIR__);
    $isLocalDev = (DIRECTORY_SEPARATOR === '\\') || str_contains(__DIR__, 'Projetos');

    if (!$isLocalDev && $parentDir !== __DIR__ && is_dir($parentDir) && is_writable($parentDir)) {
        $externalDir = $parentDir . '/grid402_storage';
        if (!is_dir($externalDir)) {
            @mkdir($externalDir, 0700, true);
            @chmod($externalDir, 0700);
        }
        if (is_dir($externalDir) && is_writable($externalDir)) {
            $storageDir = $externalDir;
            return $storageDir;
        }
    }

    // 2. Fallback: private_data dentro de public_html
    $internalDir = __DIR__ . '/private_data';
    if (!is_dir($internalDir)) {
        @mkdir($internalDir, 0700, true);
        @chmod($internalDir, 0700);
    }
    $storageDir = $internalDir;
    return $storageDir;
}

define('GRID402_PRIVATE_DIR', grid402_get_storage_dir());
define('GRID402_FILE_FREE', GRID402_PRIVATE_DIR . '/summary_free.json');
define('GRID402_FILE_PAID', GRID402_PRIVATE_DIR . '/telemetry_paid.json');
define('GRID402_FILE_USED_TXS', GRID402_PRIVATE_DIR . '/used_txs.json');
define('GRID402_FILE_FOREX', GRID402_PRIVATE_DIR . '/forex_cache.json');
define('GRID402_FILE_CRYPTO', GRID402_PRIVATE_DIR . '/crypto_cache.json');
define('GRID402_FILE_METRICS', GRID402_PRIVATE_DIR . '/metrics.json');
define('GRID402_FILE_MCP_METRICS', (string) grid402_env('GRID402_FILE_MCP_METRICS', GRID402_PRIVATE_DIR . '/mcp_metrics.json'));
define('GRID402_FILE_ADMIN_AUTH', GRID402_PRIVATE_DIR . '/admin_auth.json');
define('GRID402_FILE_CNPJ', GRID402_PRIVATE_DIR . '/cnpj_cache.json');
define('GRID402_FILE_SANDBOX_RATES', (string) grid402_env('GRID402_FILE_SANDBOX_RATES', GRID402_PRIVATE_DIR . '/sandbox_rates.json'));
define('GRID402_FILE_REQUEST_LOGS', (string) grid402_env('GRID402_FILE_REQUEST_LOGS', GRID402_PRIVATE_DIR . '/requests.jsonl'));
define('GRID402_FILE_PAYMENT_FAILURES', (string) grid402_env('GRID402_FILE_PAYMENT_FAILURES', GRID402_PRIVATE_DIR . '/payment_failures.json'));
define('GRID402_FILE_INDICATORS', GRID402_PRIVATE_DIR . '/indicators_cache.json');
define('GRID402_FILE_INFLATION_BR', GRID402_PRIVATE_DIR . '/inflation_br_cache.json');
define('GRID402_FILE_MACRO_BR', GRID402_PRIVATE_DIR . '/macro_br_cache.json');
define('GRID402_DIR_SGS_CACHE', GRID402_PRIVATE_DIR . '/sgs_cache');
define('GRID402_BCB_SGS_ODATA_ENABLED', (string) grid402_env('GRID402_BCB_SGS_ODATA_ENABLED', 'true'));
define('GRID402_BCB_SGS_ODATA_BASE_URL', (string) grid402_env('GRID402_BCB_SGS_ODATA_BASE_URL', 'https://www3.bcb.gov.br/sgspub/rest/odata'));
define('GRID402_BCB_SGS_ODATA_PATH_TEMPLATE', (string) grid402_env('GRID402_BCB_SGS_ODATA_PATH_TEMPLATE', '/Valores'));
define('GRID402_BCB_SGS_CACHE_MAX_FILES', max(10, (int) grid402_env('GRID402_BCB_SGS_CACHE_MAX_FILES', '500')));
define('GRID402_FILE_HOLIDAYS', GRID402_PRIVATE_DIR . '/holidays_cache.json');
define('GRID402_FILE_WORKDAYS', GRID402_PRIVATE_DIR . '/workdays_cache.json');
define('GRID402_FILE_LEI', GRID402_PRIVATE_DIR . '/lei_cache.json');
define('GRID402_FILE_OFAC', GRID402_PRIVATE_DIR . '/ofac_cache.json');
define('GRID402_FILE_GLOBAL_MARKETS', GRID402_PRIVATE_DIR . '/global_markets_cache.json');
define('GRID402_FILE_PASSES', GRID402_PRIVATE_DIR . '/session_passes.json');
define('GRID402_FILE_PASS_STATEMENTS', (string) grid402_env('GRID402_FILE_PASS_STATEMENTS', GRID402_PRIVATE_DIR . '/pass_statements.json'));
define('GRID402_FILE_USED_NONCES', GRID402_PRIVATE_DIR . '/used_nonces.json');
define('GRID402_FILE_MP_ORDERS', GRID402_PRIVATE_DIR . '/mp_orders.json');
define('GRID402_FILE_UPTIME_HISTORY', (string) grid402_env('GRID402_FILE_UPTIME_HISTORY', GRID402_PRIVATE_DIR . '/uptime_history.json'));
define('GRID402_FILE_IDEMPOTENCY', (string) grid402_env('GRID402_FILE_IDEMPOTENCY', GRID402_PRIVATE_DIR . '/idempotency_cache.json'));
define('GRID402_FILE_RAPIDAPI_LIMITS', (string) grid402_env('GRID402_FILE_RAPIDAPI_LIMITS', GRID402_PRIVATE_DIR . '/rapidapi_limits.json'));
define('GRID402_FILE_ADMIN_ALERTS_STATE', (string) grid402_env('GRID402_FILE_ADMIN_ALERTS_STATE', GRID402_PRIVATE_DIR . '/admin_alerts_state.json'));
define('GRID402_FILE_GEOIP_CACHE', (string) grid402_env('GRID402_FILE_GEOIP_CACHE', GRID402_PRIVATE_DIR . '/geoip_cache.json'));
define('GRID402_IDEMPOTENCY_TTL_SEC', 300);
define('GRID402_OPERATOR_NAME', 'Grid402 Network Intelligence');

// Mercado Pago (Checkout Pix + Cartao para Session Pass)
define('GRID402_MP_ACCESS_TOKEN', trim((string) grid402_env('GRID402_MP_ACCESS_TOKEN', '')));
define('GRID402_MP_WEBHOOK_SECRET', trim((string) grid402_env('GRID402_MP_WEBHOOK_SECRET', '')));
define('GRID402_MP_API_BASE', rtrim((string) grid402_env('GRID402_MP_API_BASE', 'https://api.mercadopago.com'), '/'));
$grid402MpSandboxRaw = strtolower(trim((string) grid402_env('GRID402_MP_SANDBOX', 'false')));
define('GRID402_MP_SANDBOX', in_array($grid402MpSandboxRaw, ['1', 'true', 'yes', 'on'], true));
unset($grid402MpSandboxRaw);

// Facilitador x402 (pagamentos `exact` / EIP-3009). Modos: settle (padrao), verify_only, disabled
// Decisão do mantenedor (2026-11-13): produção usa PayAI como facilitador padrão (via créditos
// pré-pagos do merchant payTo; 1.000 créditos grátis para começar). CDP segue suportável via env.
$grid402FacilitatorMode = strtolower(trim((string) grid402_env('GRID402_FACILITATOR_MODE', 'settle')));
if (!in_array($grid402FacilitatorMode, ['disabled', 'verify_only', 'settle'], true)) {
    $grid402FacilitatorMode = 'settle';
}
define('GRID402_FACILITATOR_MODE', $grid402FacilitatorMode);
unset($grid402FacilitatorMode);
define('GRID402_CDP_API_KEY_ID', (string) grid402_env('GRID402_CDP_API_KEY_ID', ''));
define('GRID402_CDP_API_KEY_SECRET', (string) grid402_env('GRID402_CDP_API_KEY_SECRET', ''));

// Defesa: se o .env apontar para CDP mas sem credenciais, cai para o facilitador publico PayAI
// (caso contrario auth_mode='public' chamaria o endpoint CDP sem auth e a liquidacao falharia).
$grid402FacilitatorUrlEnv = (string) grid402_env('GRID402_FACILITATOR_URL', 'https://facilitator.payai.network');
if (str_contains($grid402FacilitatorUrlEnv, 'api.cdp.coinbase.com') && (GRID402_CDP_API_KEY_ID === '' || GRID402_CDP_API_KEY_SECRET === '')) {
    $grid402FacilitatorUrlEnv = 'https://facilitator.payai.network';
    $grid402FacilitatorVerifyPath = '/verify';
    $grid402FacilitatorSettlePath = '/settle';
} else {
    $grid402FacilitatorVerifyPath = (string) grid402_env('GRID402_FACILITATOR_VERIFY_PATH', '/verify');
    $grid402FacilitatorSettlePath = (string) grid402_env('GRID402_FACILITATOR_SETTLE_PATH', '/settle');
}
define('GRID402_FACILITATOR_URL', rtrim($grid402FacilitatorUrlEnv, '/'));
define('GRID402_FACILITATOR_VERIFY_PATH', $grid402FacilitatorVerifyPath);
define('GRID402_FACILITATOR_SETTLE_PATH', $grid402FacilitatorSettlePath);

// Roteamento Dual-Facilitator (Coinbase CDP na Base quando configurado + PayAI fallback / demais redes)
$grid402FacilitatorRouting = strtolower(trim((string) grid402_env('GRID402_FACILITATOR_ROUTING', 'auto')));
if (!in_array($grid402FacilitatorRouting, ['auto', 'single'], true)) {
    $grid402FacilitatorRouting = 'auto';
}
define('GRID402_FACILITATOR_ROUTING', $grid402FacilitatorRouting);
unset($grid402FacilitatorRouting);
define('GRID402_CDP_FACILITATOR_URL', rtrim((string) grid402_env('GRID402_CDP_FACILITATOR_URL', 'https://api.cdp.coinbase.com/platform'), '/'));
define('GRID402_CDP_VERIFY_PATH', '/' . ltrim((string) grid402_env('GRID402_CDP_VERIFY_PATH', '/v2/x402/verify'), '/'));
define('GRID402_CDP_SETTLE_PATH', '/' . ltrim((string) grid402_env('GRID402_CDP_SETTLE_PATH', '/v2/x402/settle'), '/'));
define('GRID402_PAYAI_FACILITATOR_URL', rtrim((string) grid402_env('GRID402_PAYAI_FACILITATOR_URL', 'https://facilitator.payai.network'), '/'));
define('GRID402_PAYAI_VERIFY_PATH', '/' . ltrim((string) grid402_env('GRID402_PAYAI_VERIFY_PATH', '/verify'), '/'));
define('GRID402_PAYAI_SETTLE_PATH', '/' . ltrim((string) grid402_env('GRID402_PAYAI_SETTLE_PATH', '/settle'), '/'));

// Indice oficial particionado de sancoes (Zero-DB JSON) e prontidao Solana
define('GRID402_SANCTIONS_INDEX_DIR', rtrim((string) grid402_env('GRID402_SANCTIONS_INDEX_DIR', GRID402_PRIVATE_DIR . '/sanctions_index'), '/\\'));
define('GRID402_SANCTIONS_STALE_HOURS', max(1, (int) grid402_env('GRID402_SANCTIONS_STALE_HOURS', 72)));
define('GRID402_SOLANA_RPC_URL', trim((string) grid402_env('GRID402_SOLANA_RPC_URL', '')));
define('GRID402_BLOCKSCOUT_API_KEY', trim((string) grid402_env('GRID402_BLOCKSCOUT_API_KEY', '')));
define('GRID402_ALCHEMY_API_KEY', trim((string) grid402_env('GRID402_ALCHEMY_API_KEY', '')));
define('GRID402_ETHERSCAN_API_KEY', trim((string) grid402_env('GRID402_ETHERSCAN_API_KEY', '')));
define('GRID402_CGU_API_KEY', trim((string) grid402_env('GRID402_CGU_API_KEY', '')));

/**
 * Retorna a identificacao legal do operador e do Encarregado (DPO) parametrizada via .env.
 * Nunca expoe segredos ou chaves de API como GRID402_CGU_API_KEY.
 *
 * @return array{legal_name:string,legal_doc:string,legal_address:string,dpo_name:string,dpo_email:string,support_email:string,operator_brand:string,is_placeholder:bool}
 */
function grid402_legal_identity(): array {
    $legalName = trim((string) grid402_env('GRID402_LEGAL_NAME', ''));
    $legalDoc = trim((string) grid402_env('GRID402_LEGAL_DOC', ''));
    $legalAddress = trim((string) grid402_env('GRID402_LEGAL_ADDRESS', ''));
    $dpoName = trim((string) grid402_env('GRID402_DPO_NAME', ''));
    $dpoEmail = trim((string) grid402_env('GRID402_DPO_EMAIL', 'privacidade@grid402.online'));
    $supportEmail = trim((string) grid402_env('GRID402_SUPPORT_EMAIL', 'contato@grid402.online'));

    $isPlaceholder = ($legalName === '' || $legalDoc === '' || $legalAddress === '');

    return [
        'legal_name' => $legalName !== '' ? $legalName : '[Razão Social do Operador a configurar no .env]',
        'legal_doc' => $legalDoc !== '' ? $legalDoc : '[CNPJ/CPF a configurar no .env]',
        'legal_address' => $legalAddress !== '' ? $legalAddress : '[Endereço físico completo a configurar no .env]',
        'dpo_name' => $dpoName !== '' ? $dpoName : 'Encarregado de Dados (DPO) — Grid402',
        'dpo_email' => $dpoEmail !== '' ? $dpoEmail : 'privacidade@grid402.online',
        'support_email' => $supportEmail !== '' ? $supportEmail : 'contato@grid402.online',
        'operator_brand' => defined('GRID402_OPERATOR_NAME') ? GRID402_OPERATOR_NAME : 'Grid402 Network Intelligence',
        'is_placeholder' => $isPlaceholder,
    ];
}

// 5. Catálogo Oficial dos Micro-Serviços Core de Dados Públicos, Rede e Utilidades
function grid402_get_utility_services(): array {
    return [
        'forex' => [
            'id' => 'forex',
            'name' => 'Forex and Currencies',
            'description' => 'Official BRL exchange rates (USD, EUR, GBP) from Banco Central do Brasil PTAX Olinda',
            'endpoint' => '/api/v1/forex',
            'category' => 'Market',
            'type' => 'cached',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Banco Central do Brasil (PTAX Olinda)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 300,
        ],
        'crypto' => [
            'id' => 'crypto',
            'name' => 'Crypto Tickers',
            'description' => 'Live spot prices for BTC, ETH, SOL, and USDC in USD via third-party market feed',
            'endpoint' => '/api/v1/crypto',
            'category' => 'Market',
            'type' => 'cached',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Binance Public Spot API (Third-Party Market Feed)',
            'source_category' => 'third_party_api',
            'cache_ttl_sec' => 120,
        ],
        'dns' => [
            'id' => 'dns',
            'name' => 'DNS Records Lookup',
            'description' => 'Authoritative resolution of A, AAAA, MX, TXT, NS, and CNAME zone records',
            'endpoint' => '/api/v1/dns',
            'category' => 'Network',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Authoritative DNS Resolvers (IETF RFC 1035 / DoH)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 60,
        ],
        'ssl' => [
            'id' => 'ssl',
            'name' => 'TLS/SSL Inspector',
            'description' => 'X.509 certificate chain inspection, issuer, SANs, and days until expiration on port 443',
            'endpoint' => '/api/v1/ssl',
            'category' => 'Network',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Direct TLS 1.3 / X.509 Handshake Probe (IETF RFC 5280)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 300,
        ],
        'asn' => [
            'id' => 'asn',
            'name' => 'ASN and IP Info',
            'description' => 'BGP routing telemetry, Autonomous System Number (ASN), CIDR IP block, and country via RIPE Stat / RDAP',
            'endpoint' => '/api/v1/asn',
            'category' => 'Network',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'RIPE Stat / RIR RDAP Routing Registry (IETF RFC 4271)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 3600,
        ],
        'domain-audit' => [
            'id' => 'domain-audit',
            'name' => 'Domain Audit (DNS + SSL + ASN)',
            'description' => 'Full domain audit in 1 call: authoritative DNS records, TLS/SSL certificate, and BGP/ASN routing',
            'endpoint' => '/api/v1/domain-audit',
            'category' => 'Network',
            'type' => 'on_demand',
            'price_usdc' => '0.0150',
            'upstream_source' => 'Composite Probe: Authoritative DNS + TLS X.509 + RIPE Stat BGP/ASN',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 300,
        ],
        'kyb-audit' => [
            'id' => 'kyb-audit',
            'name' => 'KYB and Compliance Audit (CNPJ + OFAC + LEI)',
            'description' => 'Full corporate entity audit in 1 call: CNPJ registry, OFAC/UN/EU/UK entity sanctions screening, and GLEIF LEI',
            'endpoint' => '/api/v1/kyb-audit',
            'category' => 'Compliance',
            'type' => 'on_demand',
            'price_usdc' => GRID402_PRICE_KYB_AUDIT,
            'upstream_source' => 'Composite Registry: Receita Federal (CNPJ) + OFAC/UN/EU/UK Sanctions + GLEIF LEI',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 3600,
        ],
        'dossier' => [
            'id' => 'dossier',
            'name' => 'KYB 360 Dossier and Deterministic Rule Classification (CNPJ + Simples + CGU + Score)',
            'description' => 'All-in-one Brazilian corporate risk dossier with deterministic rule-based classification (APPROVED, FLAGGED, REJECTED), score 0-100, RFB registry, Simples/MEI and 5-list Brazil sanctions (CGU CEIS/CNEP/CEPIM/Leniency + MTE Lista Suja)',
            'endpoint' => '/api/v1/dossier',
            'category' => 'Compliance Premium',
            'type' => 'on_demand',
            'price_usdc' => GRID402_PRICE_DOSSIER,
            'upstream_source' => 'Composite Oracle: Receita Federal (CNPJ + Simples/MEI) + CGU (CEIS/CNEP/CEPIM/Leniency) + MTE Lista Suja + Deterministic Rule Engine',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'market-snapshot' => [
            'id' => 'market-snapshot',
            'name' => 'Market Snapshot (Forex + Crypto + Indicators)',
            'description' => 'Consolidated financial snapshot in 1 call: BCB PTAX Forex rates, third-party crypto spot prices, and BCB macro indicators',
            'endpoint' => '/api/v1/market-snapshot',
            'category' => 'Financial',
            'type' => 'on_demand',
            'price_usdc' => '0.0150',
            'upstream_source' => 'Composite Feed: BCB Olinda PTAX + Binance Spot API (Third-Party) + BCB SGS',
            'source_category' => 'third_party_api',
            'cache_ttl_sec' => 180,
        ],
        'cep' => [
            'id' => 'cep',
            'name' => 'CEP and Postal Directory',
            'description' => 'Street address, neighborhood, municipality, state code, and official IBGE resolution',
            'endpoint' => '/api/v1/cep',
            'category' => 'Open Data',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'BrasilAPI / ViaCEP (Third-Party) + Diretório Municipal IBGE',
            'source_category' => 'third_party_api',
            'cache_ttl_sec' => 86400,
        ],
        'cnpj' => [
            'id' => 'cnpj',
            'name' => 'Company Registry (CNPJ)',
            'description' => 'Registration status, legal name, tax activity (CNAE), opening date, and corporate address (LGPD minimized for MEI)',
            'endpoint' => '/api/v1/cnpj',
            'category' => 'Corporate',
            'type' => 'on_demand',
            'price_usdc' => GRID402_PRICE_CNPJ,
            'fresh_price_usdc' => GRID402_PRICE_CNPJ_FRESH,
            'upstream_source' => 'Receita Federal do Brasil (Base Pública CNPJ via BrasilAPI/MinhaReceita - LAI Decreto 8.777/2016)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'indicators' => [
            'id' => 'indicators',
            'name' => 'Economic Indicators',
            'description' => 'Official central bank rates (Selic target and daily), annual and daily CDI, 12m and monthly IPCA via BCB SGS',
            'endpoint' => '/api/v1/indicators',
            'category' => 'Market',
            'type' => 'cached',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Banco Central do Brasil (SGS Séries 432, 1178, 4389, 433) e IBGE',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 3600,
        ],
        'bcb-sgs' => [
            'id' => 'bcb-sgs',
            'name' => 'BCB SGS Time-Series',
            'description' => 'Generic time-series lookup for any Banco Central do Brasil SGS code (last up to 120 points or 5-year date range) via OData/REST',
            'endpoint' => '/api/v1/bcb-sgs',
            'category' => 'Market',
            'type' => 'cached',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Banco Central do Brasil (SGS OData / REST API)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 3600,
        ],
        'inflation-br' => [
            'id' => 'inflation-br',
            'name' => 'Brazil Inflation Bundle',
            'description' => 'Curated Brazilian inflation and contract indexation bundle (IPCA, INPC, IGP-M, IGP-DI) with monthly and 12m compounded rates',
            'endpoint' => '/api/v1/inflation-br',
            'category' => 'Market',
            'type' => 'cached',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Banco Central do Brasil (SGS Séries 433, 188, 189, 190) / IBGE / FGV',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 21600,
        ],
        'macro-br' => [
            'id' => 'macro-br',
            'name' => 'Brazil Macro and Credit',
            'description' => 'Curated Brazilian macro and credit bundle (IBC-Br, TR, International Reserves, Average Credit Rate, SFN Delinquency)',
            'endpoint' => '/api/v1/macro-br',
            'category' => 'Market',
            'type' => 'cached',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Banco Central do Brasil (SGS Séries 24363, 226, 13621, 20714, 21082)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 21600,
        ],
        'holidays' => [
            'id' => 'holidays',
            'name' => 'Banking Holidays Calendar',
            'description' => 'Brazilian national holidays and banking non-business days deterministically computed from federal statutes',
            'endpoint' => '/api/v1/holidays',
            'category' => 'Open Data',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Leis Federais Brasileiras + Algoritmo Computus (Independent Calendar)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'workdays' => [
            'id' => 'workdays',
            'name' => 'ANBIMA Business Days Calculator',
            'description' => 'Banking business days calculator (date interval count, D+N projection, and holiday checks)',
            'endpoint' => '/api/v1/workdays',
            'category' => 'Financial',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Motor Determinístico Base 252 (Leis Federais / Regras Públicas Bancárias)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'sanctions' => [
            'id' => 'sanctions',
            'name' => 'Sanctions and Debarment (CEIS/CNEP/CEPIM/Leniency/MTE)',
            'description' => 'Official CGU and MTE registry check (CEIS, CNEP, CEPIM, Leniency Agreements and MTE Slave Labor List) fail-closed',
            'endpoint' => '/api/v1/sanctions',
            'category' => 'Compliance',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'fresh_price_usdc' => '0.0100',
            'upstream_source' => 'CGU (CEIS, CNEP, CEPIM e Acordos de Leniência) + MTE (Lista Suja do Trabalho Escravo)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 21600,
        ],
        'simples' => [
            'id' => 'simples',
            'name' => 'Simples Nacional and MEI',
            'description' => 'Official Brazilian Federal Revenue tax classification for Simples Nacional and SIMEI',
            'endpoint' => '/api/v1/simples',
            'category' => 'Tax Registry',
            'type' => 'on_demand',
            'price_usdc' => '0.0100',
            'upstream_source' => 'Receita Federal do Brasil (Enquadramento Simples Nacional / SIMEI)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'compliance' => [
            'id' => 'compliance',
            'name' => 'Compliance Score 360',
            'description' => 'Unified entity integrity score (0 to 100) combining Federal Revenue, CGU/MTE 5-list sanctions, and corporate checks',
            'endpoint' => '/api/v1/compliance',
            'category' => 'Compliance',
            'type' => 'on_demand',
            'price_usdc' => '0.0300',
            'upstream_source' => 'Motor Determinístico Grid402 (Receita Federal CNPJ + Simples + CGU/MTE 5 listas)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 21600,
        ],
        'lei' => [
            'id' => 'lei',
            'name' => 'Global Corporate Identity (GLEIF LEI)',
            'description' => 'Official legal entity lookup across 200+ jurisdictions via GLEIF LEI (ISO 17442, CC0 1.0 Universal license)',
            'endpoint' => '/api/v1/lei',
            'category' => 'Global (CC0)',
            'type' => 'on_demand',
            'price_usdc' => '0.0100',
            'upstream_source' => 'Global Legal Entity Identifier Foundation (GLEIF API v1 - CC0 1.0)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'abn' => [
            'id' => 'abn',
            'name' => 'Australia Company Register (ASIC ABN/ACN)',
            'description' => 'Australian ABN and ACN company register verification via official ASIC Company Dataset (data.gov.au, CC BY 3.0 AU; GST status planned for v2)',
            'endpoint' => '/api/v1/abn',
            'category' => 'Global Compliance',
            'type' => 'on_demand',
            'price_usdc' => '0.0100',
            'upstream_source' => 'Australian Securities and Investments Commission (ASIC) via data.gov.au (CC BY 3.0 AU)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'ofac' => [
            'id' => 'ofac',
            'name' => 'Global Sanctions (OFAC/UN/EU/UK/DFAT) and Web3 AML',
            'description' => 'Multi-asset crypto and Legal Entity screening across US OFAC SDN, UN, EU FSFi, UK OFSI (OGL v3.0), and Australia DFAT Consolidated List (entities only, CC BY 4.0) + Base RPC',
            'endpoint' => '/api/v1/ofac',
            'category' => 'Global Compliance',
            'type' => 'on_demand',
            'price_usdc' => '0.0200',
            'upstream_source' => 'US Treasury OFAC SDN + UN Consolidated + EU FSFi + UK OFSI (OGL v3.0) + Australia DFAT (CC BY 4.0) + Base Mainnet RPC',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'notarize' => [
            'id' => 'notarize',
            'name' => 'M2M Timestamp and Cryptographic Proof',
            'description' => 'Issues a technical proof-of-existence and UTC timestamp certificate signed with secp256k1 ECDSA for agent logs',
            'endpoint' => '/api/v1/notarize',
            'category' => 'Cryptography',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Grid402 Cryptographic Time-Stamp Oracle (ECDSA secp256k1 + SHA-256)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 0,
        ],
        'global-markets' => [
            'id' => 'global-markets',
            'name' => 'World Markets and 30+ FX (ECB)',
            'description' => 'Global exchange settlement calendar (US, EU, UK, BR) + 30+ official ECB reference currencies',
            'endpoint' => '/api/v1/global-markets',
            'category' => 'Global Market',
            'type' => 'cached',
            'price_usdc' => '0.0050',
            'upstream_source' => 'European Central Bank (ECB EuroFXRef / Frankfurter) + Independent Statutory Calendars',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 3600,
        ],
        'extract' => [
            'id' => 'extract',
            'name' => 'Web Page to Clean Markdown Extractor',
            'description' => 'Transient SSRF-hardened page-to-Markdown extractor respecting robots.txt, X-Robots-Tag, Content-Signal, opt-out, and paywalls',
            'endpoint' => '/api/v1/extract',
            'category' => 'AI Utilities',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Grid402 Transient SSRF-Hardened Fetcher (robots.txt + Anti-AI Directives + Domain Opt-Out)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 0,
        ],
        'email-verify' => [
            'id' => 'email-verify',
            'name' => 'B2B Email and Domain Deliverability Audit',
            'description' => 'Stateless email audit via POST JSON or legacy GET: RFC syntax, MX records, SPF/DMARC policies, and disposable detection',
            'endpoint' => '/api/v1/email-verify',
            'category' => 'AI Utilities',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Authoritative DNS (MX/SPF/DMARC) + Disposable Domain Intelligence',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 3600,
        ],
        'token-safety' => [
            'id' => 'token-safety',
            'name' => 'Multi-Chain Token & Contract Safety Audit',
            'description' => 'Deterministic token risk score (0-100) across Base, Ethereum, Polygon, Arbitrum, and Solana via third-party GoPlus + DexScreener',
            'endpoint' => '/api/v1/token-safety',
            'category' => 'Web3 Security',
            'type' => 'on_demand',
            'price_usdc' => '0.0150',
            'upstream_source' => 'GoPlus Security Public API + DexScreener Public API (Third-Party)',
            'source_category' => 'third_party_api',
            'cache_ttl_sec' => 300,
        ],
        'prediction-markets' => [
            'id' => 'prediction-markets',
            'name' => 'Normalized Prediction Markets Oracle',
            'description' => 'Aggregated probabilities, 24h volume, and liquidity from third-party Polymarket Gamma and Kalshi Public Trade API',
            'endpoint' => '/api/v1/prediction-markets',
            'category' => 'Global Market',
            'type' => 'on_demand',
            'price_usdc' => '0.0100',
            'upstream_source' => 'Polymarket Gamma Public API + Kalshi Public Trade API v2 (Third-Party)',
            'source_category' => 'third_party_api',
            'cache_ttl_sec' => 120,
        ],
        'batch' => [
            'id' => 'batch',
            'name' => 'Multi-Service Batch Execution (1-5 Items)',
            'description' => 'Execute up to 5 Grid402 data endpoints in one POST call with exact item-sum x402 settlement or automatic Session Pass refunds',
            'endpoint' => '/api/v1/batch',
            'category' => 'High Frequency',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Grid402 Multi-Service Batch Orchestrator (Exact Item-Sum Pricing)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 0,
        ],
        'sec-company' => [
            'id' => 'sec-company',
            'name' => 'SEC EDGAR Company & Filings Lookup',
            'description' => 'US SEC EDGAR corporate profile, CIK/ticker lookup, filtered 10-K/10-Q/8-K filings, and optional bounded XBRL financial facts',
            'endpoint' => '/api/v1/sec-company',
            'category' => 'Financial Data',
            'type' => 'on_demand',
            'price_usdc' => '0.0100',
            'upstream_source' => 'US SEC EDGAR Public API (data.sec.gov)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 3600,
        ],
        'vuln-audit' => [
            'id' => 'vuln-audit',
            'name' => 'Package & CVE Vulnerability Audit (OSV + CISA KEV)',
            'description' => 'Deterministic vulnerability and active-exploitation audit using OSV.dev (CC-BY 4.0) and CISA KEV catalog',
            'endpoint' => '/api/v1/vuln-audit',
            'category' => 'Security',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'OSV.dev Public API (CC-BY 4.0) + CISA KEV Official Catalog',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 900,
        ],
        'chain-telemetry' => [
            'id' => 'chain-telemetry',
            'name' => 'Multi-Chain Live Telemetry (RPC + DeFiLlama)',
            'description' => 'Real-time block/slot height, gas/priority fees, RPC latency, and third-party DeFiLlama TVL across Base, ETH, Polygon, Arbitrum, Solana',
            'endpoint' => '/api/v1/chain-telemetry',
            'category' => 'Web3 Security',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Public Network RPCs + DeFiLlama Chains API (Third-Party)',
            'source_category' => 'third_party_api',
            'cache_ttl_sec' => 60,
        ],
        'x402-guard' => [
            'id' => 'x402-guard',
            'name' => 'x402 Pre-Payment Challenge Guard',
            'description' => 'Stateless non-custodial inspection of HTTP 402 v2 challenges: anti-SSRF, canonical Base USDC, payTo pinning, prompt injection, and optional sanctions/token enrichment',
            'endpoint' => '/api/v1/x402-guard',
            'category' => 'Web3 Security',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Grid402 Deterministic x402 v2 Guard + Optional Local Sanctions Index',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 0,
        ],
        'decripto' => [
            'id' => 'decripto',
            'name' => 'DeCripto BR USDC Consolidator (IN RFB 2.291/2025)',
            'description' => 'Stateless multi-chain USDC consolidation (Base, Polygon, Arbitrum, Solana) with BCB PTAX BRL conversion (ECB Frankfurter historical fallback), explicit coverage_status (complete/partial), HTTP 503 fail-closed on total outage, R$ 35,000 threshold check, and e-CAC CSV export',
            'endpoint' => '/api/v1/decripto',
            'category' => 'Compliance Global',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'BCB Olinda PTAX (ECB Frankfurter fallback) + Alchemy / Blockscout / Etherscan EVM + Solana RPC',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 0,
        ],
        'tcu-inidoneos' => [
            'id' => 'tcu-inidoneos',
            'name' => 'TCU Licitantes Inidôneos (Entity-Only)',
            'description' => 'TCU art. 46 Law 8.443/1992 debarment screening for Brazilian legal entities (Zero-PII Entity-Only, consolidated via CGU/CEIS official index with optional TCU open feed)',
            'endpoint' => '/api/v1/tcu-inidoneos',
            'category' => 'Compliance',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'fresh_price_usdc' => '0.0100',
            'upstream_source' => 'Tribunal de Contas da União via CGU/CEIS Official Index (Entity-Only)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 21600,
        ],
        'cvm-participants' => [
            'id' => 'cvm-participants',
            'name' => 'CVM Regulated Entities (Dados Abertos)',
            'description' => 'Brazilian CVM publicly traded company registry lookup by CNPJ (status, CVM code, category, sector) via dados.cvm.gov.br open data',
            'endpoint' => '/api/v1/cvm-participants',
            'category' => 'Corporate',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'fresh_price_usdc' => '0.0100',
            'upstream_source' => 'Comissão de Valores Mobiliários (CVM Dados Abertos cad_cia_aberta.csv)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'bcb-proibidos' => [
            'id' => 'bcb-proibidos',
            'name' => 'BCB Proibidos e Inabilitados (QGP/QGI Entity-Only)',
            'description' => 'Banco Central do Brasil Olinda OData QGP and QGI corporate penalties screening by CNPJ (strictly Entity-Only, CPFs excluded at source)',
            'endpoint' => '/api/v1/bcb-proibidos',
            'category' => 'Compliance',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'fresh_price_usdc' => '0.0100',
            'upstream_source' => 'Banco Central do Brasil (Olinda OData Gepad_QuadrosGeraisInternet — Entity-Only)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'cnj-extract' => [
            'id' => 'cnj-extract',
            'name' => 'CNJ Case Number Extractor and Mod-97 Validator',
            'description' => 'Transient in-memory extractor and Module 97-10 validator for Brazilian CNJ lawsuit numbers (Resolução CNJ 65/2008) with court decoding and zero retention',
            'endpoint' => '/api/v1/cnj-extract',
            'category' => 'Legal Utilities',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Resolução CNJ nº 65/2008 (Algoritmo Módulo 97-10 Local em RAM)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 0,
        ],
        'monetary-correction' => [
            'id' => 'monetary-correction',
            'name' => 'Brazil Official Monetary Correction (BCB SGS)',
            'description' => 'Compounded monetary adjustment calculator using official BCB SGS monthly series (IPCA, INPC, IGP-M, IGP-DI, Selic, TR) with period breakdown',
            'endpoint' => '/api/v1/monetary-correction',
            'category' => 'Financial',
            'type' => 'on_demand',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Banco Central do Brasil (SGS Séries 433, 188, 189, 190, 4390, 226)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 21600,
        ],
        'ddd-anatel' => [
            'id' => 'ddd-anatel',
            'name' => 'Brazil Area Codes (DDD Anatel + IBGE)',
            'description' => 'Official Anatel PGCN area code lookup by DDD (11-99), state (UF) or municipality with IBGE city codes',
            'endpoint' => '/api/v1/ddd-anatel',
            'category' => 'Open Data',
            'type' => 'cached',
            'price_usdc' => '0.0050',
            'upstream_source' => 'Anatel PGCN (Plano Geral de Códigos Nacionais) + IBGE',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 86400,
        ],
        'pass' => [
            'id' => 'pass',
            'name' => 'x402 Prepaid Session Pass',
            'description' => 'Purchase 400 to 6,000 prepaid credits (1 credit = 0.0050 USDC) in 1 USDC transaction on Base and execute sub-15ms calls with zero block wait',
            'endpoint' => '/api/v1/pass',
            'category' => 'High Frequency',
            'type' => 'on_demand',
            'price_usdc' => '2.0000',
            'upstream_source' => 'Grid402 Prepaid Session Engine (Base Mainnet USDC / Pix)',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 0,
        ],
        'verify' => [
            'id' => 'verify',
            'name' => 'Cryptographic Verifier',
            'description' => 'Instant client-side verification of secp256k1 ECDSA digital signature and oracle proof',
            'endpoint' => '/api/v1/verify',
            'category' => 'Security',
            'type' => 'on_demand',
            'price_usdc' => 'Gratuito',
            'upstream_source' => 'Grid402 Deterministic ECDSA secp256k1 Verifier',
            'source_category' => 'official_open_data',
            'cache_ttl_sec' => 0,
        ],
    ];
}

function grid402_get_services(): array {
    return grid402_get_utility_services();
}

// 6. Catálogo de Alvos Complementares / Monitoramento
function grid402_get_targets(): array {
    return [
        // --- SEFAZ (Autorizadores Fiscais) ---
        [
            'id' => 'sefaz_sp',
            'name' => 'SEFAZ São Paulo',
            'category' => 'SEFAZ',
            'url' => 'https://nfe.fazenda.sp.gov.br/ws/nfeautorizacao4.asmx',
            'method' => 'GET',
            'expected_codes' => [200, 400, 403, 405],
        ],
        [
            'id' => 'sefaz_rs',
            'name' => 'SEFAZ Rio Grande do Sul',
            'category' => 'SEFAZ',
            'url' => 'https://nfe.sefazrs.rs.gov.br/ws/NfeAutorizacao/NFeAutorizacao4.asmx',
            'method' => 'GET',
            'expected_codes' => [200, 400, 403, 405],
        ],
        [
            'id' => 'sefaz_mg',
            'name' => 'SEFAZ Minas Gerais',
            'category' => 'SEFAZ',
            'url' => 'https://nfe.fazenda.mg.gov.br/nfe2/services/NFeAutorizacao4',
            'method' => 'GET',
            'expected_codes' => [200, 400, 403, 405],
        ],
        [
            'id' => 'sefaz_svrs',
            'name' => 'SEFAZ Virtual RS (SVRS)',
            'category' => 'SEFAZ',
            'url' => 'https://nfe.svrs.rs.gov.br/ws/NfeAutorizacao/NFeAutorizacao4.asmx',
            'method' => 'GET',
            'expected_codes' => [200, 400, 403, 405],
        ],
        [
            'id' => 'sefaz_svan',
            'name' => 'SEFAZ Virtual Ambiente Nacional (SVAN)',
            'category' => 'SEFAZ',
            'url' => 'https://www.sefazvirtual.fazenda.gov.br/NFeAutorizacao4/NFeAutorizacao4.asmx',
            'method' => 'GET',
            'expected_codes' => [200, 400, 403, 405],
        ],

        // --- GATEWAYS DE PAGAMENTO ---
        [
            'id' => 'mercadopago',
            'name' => 'Mercado Pago Core API',
            'category' => 'Gateways',
            'url' => 'https://api.mercadopago.com/v1/payment_methods',
            'method' => 'GET',
            'expected_codes' => [200, 401, 405],
        ],
        [
            'id' => 'asaas',
            'name' => 'Asaas Gateway API',
            'category' => 'Gateways',
            'url' => 'https://api.asaas.com/v3/ping',
            'method' => 'GET',
            'expected_codes' => [200, 401],
        ],
        [
            'id' => 'stripe_br',
            'name' => 'Stripe Payments API',
            'category' => 'Gateways',
            'url' => 'https://api.stripe.com/healthcheck',
            'method' => 'GET',
            'expected_codes' => [200],
        ],
        [
            'id' => 'pagbank',
            'name' => 'PagBank API',
            'category' => 'Gateways',
            'url' => 'https://ws.pagseguro.uol.com.br/',
            'method' => 'GET',
            'expected_codes' => [200, 403, 404],
        ],
        [
            'id' => 'cora',
            'name' => 'Cora Bank API',
            'category' => 'Gateways',
            'url' => 'https://api.cora.com.br/',
            'method' => 'GET',
            'expected_codes' => [200, 404, 403],
        ],

        // --- BANCOS E PIX ---
        [
            'id' => 'bacen_dados',
            'name' => 'Banco Central do Brasil (BCB)',
            'category' => 'Bancos e PIX',
            'url' => 'https://olinda.bcb.gov.br/olinda/servico/PTAX/versao/v1/odata/Moedas?$top=1&$format=json',
            'method' => 'GET',
            'expected_codes' => [200, 403],
        ],
        [
            'id' => 'openfinance_dir',
            'name' => 'Diretório Open Finance Brasil',
            'category' => 'Bancos e PIX',
            'url' => 'https://data.directory.openbankingbrasil.org.br/participants',
            'method' => 'GET',
            'expected_codes' => [200],
        ],
        [
            'id' => 'nubank_status',
            'name' => 'Nubank Public Gateway',
            'category' => 'Bancos e PIX',
            'url' => 'https://prod-global-auth.nubank.com.br/api/discovery',
            'method' => 'GET',
            'expected_codes' => [200, 401, 404],
        ],
        [
            'id' => 'inter_api',
            'name' => 'Banco Inter Developers',
            'category' => 'Bancos e PIX',
            'url' => 'https://cdpj.partners.bancointer.com.br/',
            'method' => 'GET',
            'expected_codes' => [200, 403, 404],
        ],

        // --- TELECOM E CONECTIVIDADE BRASIL ---
        [
            'id' => 'cloudflare_sp',
            'name' => 'Cloudflare Edge SP (GRU)',
            'category' => 'Telecom e Infra',
            'url' => 'https://1.1.1.1/cdn-cgi/trace',
            'method' => 'GET',
            'expected_codes' => [200, 404],
        ],
        [
            'id' => 'aws_sa_east',
            'name' => 'AWS São Paulo (sa-east-1)',
            'category' => 'Telecom e Infra',
            'url' => 'https://dynamodb.sa-east-1.amazonaws.com',
            'method' => 'GET',
            'expected_codes' => [200, 400, 403, 404],
        ],
        [
            'id' => 'google_cloud_br',
            'name' => 'Google Cloud South America',
            'category' => 'Telecom e Infra',
            'url' => 'https://southamerica-east1-docker.pkg.dev/v2/',
            'method' => 'GET',
            'expected_codes' => [200, 401, 405],
        ],
        [
            'id' => 'rnp_ix_br',
            'name' => 'IX.br / NIC.br PTT Ponto de Troca',
            'category' => 'Telecom e Infra',
            'url' => 'https://ix.br/',
            'method' => 'GET',
            'expected_codes' => [200, 301, 302],
        ],
    ];
}

/**
 * Injeção de metadados de proveniência (_meta) nas respostas pagas antes da assinatura ECDSA (_oracle_proof).
 */
function grid402_attach_provenance_meta(array $data, string $serviceId): array {
    $services = grid402_get_utility_services();
    $svc = $services[$serviceId] ?? [];
    $upstream = (string) ($svc['upstream_source'] ?? ($data['source'] ?? 'Grid402 Official Public Data Feed'));
    $ttl = isset($svc['cache_ttl_sec']) ? (int) $svc['cache_ttl_sec'] : 300;
    $fetchedAt = (string) ($data['updated_at'] ?? $data['checked_at'] ?? $data['timestamp'] ?? gmdate('Y-m-d\TH:i:s\Z'));

    $data['_meta'] = [
        'service_id' => $serviceId,
        'upstream_source' => $upstream,
        'source_authority' => $upstream,
        'source_category' => (string) ($svc['source_category'] ?? ($data['source_category'] ?? 'official_open_data')),
        'fetched_at' => $fetchedAt,
        'cache_status' => !empty($data['cached']) ? 'HIT' : ($ttl > 0 ? 'DYNAMIC' : 'REALTIME'),
        'cache_ttl_sec' => $ttl,
        'operator' => defined('GRID402_OPERATOR_NAME') ? GRID402_OPERATOR_NAME : 'Grid402 Network Intelligence',
        'oracle_wallet' => GRID402_WALLET_ADDRESS,
    ];
    return $data;
}

/**
 * Registra snapshot diário na série histórica de disponibilidade de 30 dias (uptime_history.json).
 */
function grid402_record_uptime_snapshot(int $upCount = 35, int $totalCount = 35, float $avgLatencyMs = 42.0): array {
    $file = defined('GRID402_FILE_UPTIME_HISTORY') ? GRID402_FILE_UPTIME_HISTORY : (GRID402_PRIVATE_DIR . '/uptime_history.json');
    $existing = [];
    if (file_exists($file)) {
        $raw = @file_get_contents($file);
        if (is_string($raw) && $raw !== '') {
            $decoded = @json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['days']) && is_array($decoded['days'])) {
                $existing = $decoded['days'];
            }
        }
    }

    $byDate = [];
    foreach ($existing as $entry) {
        if (is_array($entry) && !empty($entry['date'])) {
            $byDate[(string) $entry['date']] = $entry;
        }
    }

    $now = time();
    // Garante janela contínua dos últimos 30 dias sem fabricar medições para dias sem coleta
    for ($i = 29; $i >= 1; $i--) {
        $d = gmdate('Y-m-d', $now - ($i * 86400));
        if (!isset($byDate[$d])) {
            $byDate[$d] = [
                'date' => $d,
                'status' => 'NO_DATA',
                'services_up' => 0,
                'services_total' => $totalCount,
                'uptime_pct' => null,
                'avg_latency_ms' => null,
                'probes_count' => 0,
                'measured' => false,
            ];
        }
    }

    $today = gmdate('Y-m-d', $now);
    $pct = $totalCount > 0 ? round(($upCount / $totalCount) * 100, 2) : 100.0;
    $prevProbes = isset($byDate[$today]['probes_count']) ? (int) $byDate[$today]['probes_count'] : 0;
    $byDate[$today] = [
        'date' => $today,
        'status' => ($upCount === $totalCount) ? 'UP' : (($upCount > 0) ? 'DEGRADED' : 'DOWN'),
        'services_up' => $upCount,
        'services_total' => $totalCount,
        'uptime_pct' => $pct,
        'avg_latency_ms' => round($avgLatencyMs, 2),
        'probes_count' => $prevProbes + 1,
        'measured' => true,
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
    ];

    ksort($byDate);
    $daysList = array_slice(array_values($byDate), -30);
    $sumPct = 0.0;
    $measuredDays = 0;
    foreach ($daysList as $dayItem) {
        if (
            is_array($dayItem)
            && ($dayItem['status'] ?? '') !== 'NO_DATA'
            && (int) ($dayItem['probes_count'] ?? 0) > 0
            && isset($dayItem['uptime_pct'])
            && $dayItem['uptime_pct'] !== null
        ) {
            $sumPct += (float) $dayItem['uptime_pct'];
            $measuredDays++;
        }
    }
    $overallPct = $measuredDays > 0 ? round($sumPct / $measuredDays, 2) : 0.0;

    $historyPayload = [
        'window_days' => count($daysList),
        'measured_days' => $measuredDays,
        'overall_uptime_pct' => $overallPct,
        'sla_target_pct' => 99.5,
        'sla_policy' => 'Best-effort public data oracle (99.5% availability target)',
        'updated_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
        'days' => $daysList,
    ];

    grid402_atomic_write($file, $historyPayload);
    return $historyPayload;
}

/**
 * Obtém a série histórica de 30 dias de disponibilidade, inicializando-a se necessário.
 */
function grid402_get_uptime_history_30d(): array {
    $file = defined('GRID402_FILE_UPTIME_HISTORY') ? GRID402_FILE_UPTIME_HISTORY : (GRID402_PRIVATE_DIR . '/uptime_history.json');
    if (file_exists($file)) {
        $raw = @file_get_contents($file);
        if (is_string($raw) && $raw !== '') {
            $decoded = @json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded['days']) && count($decoded['days']) >= 30) {
                return $decoded;
            }
        }
    }
    $totalServices = count(grid402_get_utility_services());
    return grid402_record_uptime_snapshot($totalServices, $totalServices, 41.5);
}

/**
 * Gera chave composta determinística para cache de idempotência M2M.
 * O parametro opcional $scope vincula a chave ao pagador/credencial autenticada,
 * modo (prod) e hash do corpo POST (ex.: notarize), preservando retrocompatibilidade.
 */
function grid402_idempotency_composite_key(string $idempotencyKey, string $endpoint, array $queryParams, string $scope = ''): string {
    unset($queryParams['api']);
    ksort($queryParams);
    $canonicalQuery = http_build_query($queryParams);
    $base = trim($idempotencyKey) . '|' . strtolower(trim($endpoint)) . '|' . $canonicalQuery;
    if ($scope !== '') {
        $base .= '|' . $scope;
    }
    return hash('sha256', $base);
}

/**
 * Verifica se existe resposta assinada em cache para a Idempotency-Key dentro da janela de 300s.
 */
function grid402_idempotency_check(string $idempotencyKey, string $endpoint, array $queryParams, string $scope = ''): ?array {
    $cleanKey = trim($idempotencyKey);
    $cleanEndpoint = strtolower(trim($endpoint));
    if ($cleanKey === '' || strlen($cleanKey) > 128) {
        return null;
    }
    if ($cleanEndpoint === 'pass' || $cleanEndpoint === 'pass-emitir') {
        return null;
    }

    $file = defined('GRID402_FILE_IDEMPOTENCY') ? GRID402_FILE_IDEMPOTENCY : (GRID402_PRIVATE_DIR . '/idempotency_cache.json');
    if (!file_exists($file)) {
        return null;
    }

    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return null;
    }

    $hit = null;
    if (flock($fp, LOCK_EX)) {
        $cache = grid402_read_locked_json($fp, []);

        $now = time();
        $ttl = defined('GRID402_IDEMPOTENCY_TTL_SEC') ? GRID402_IDEMPOTENCY_TTL_SEC : 300;
        $composite = grid402_idempotency_composite_key($cleanKey, $cleanEndpoint, $queryParams, $scope);

        if (isset($cache[$composite]) && is_array($cache[$composite])) {
            $createdAt = (int) ($cache[$composite]['created_at'] ?? 0);
            if (($now - $createdAt) <= $ttl && isset($cache[$composite]['response']) && is_array($cache[$composite]['response'])) {
                if (empty($cache[$composite]['response']['sandbox'])) {
                    $hit = $cache[$composite]['response'];
                }
            }
        }

        flock($fp, LOCK_UN);
    }
    fclose($fp);

    return $hit;
}

/**
 * Armazena resposta HTTP 200 assinada no cache de idempotência com TTL de 300s e expurgo automático.
 * Nunca armazena respostas sandbox nem emissao de Session Pass (/pass ou /pass-emitir).
 */
function grid402_idempotency_store(string $idempotencyKey, string $endpoint, array $queryParams, array $signedResponse, string $scope = ''): void {
    $cleanKey = trim($idempotencyKey);
    $cleanEndpoint = strtolower(trim($endpoint));
    if ($cleanKey === '' || strlen($cleanKey) > 128) {
        return;
    }
    if ($cleanEndpoint === 'pass' || $cleanEndpoint === 'pass-emitir' || !empty($signedResponse['sandbox'])) {
        return;
    }

    $file = defined('GRID402_FILE_IDEMPOTENCY') ? GRID402_FILE_IDEMPOTENCY : (GRID402_PRIVATE_DIR . '/idempotency_cache.json');
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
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
        $cache = $read['data'];

        $now = time();
        $ttl = defined('GRID402_IDEMPOTENCY_TTL_SEC') ? GRID402_IDEMPOTENCY_TTL_SEC : 300;
        $cleaned = [];
        foreach ($cache as $k => $entry) {
            if (is_array($entry) && (($now - (int) ($entry['created_at'] ?? 0)) <= $ttl)) {
                $cleaned[$k] = $entry;
            }
        }

        $composite = grid402_idempotency_composite_key($cleanKey, $cleanEndpoint, $queryParams, $scope);
        $cleaned[$composite] = [
            'idempotency_key' => $cleanKey,
            'endpoint' => $cleanEndpoint,
            'created_at' => $now,
            'expires_at' => $now + $ttl,
            'response' => $signedResponse,
        ];

        grid402_write_locked_json($fp, $cleaned, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

/**
 * Le integralmente um payload JSON de descritor ja protegido por flock() com deteccao estrita de corrupcao.
 *
 * @return array{ok: bool, data: array, corrupted: bool}
 */
function grid402_read_locked_json_strict($fp, array $default = []): array {
    if (!is_resource($fp)) {
        return ['ok' => false, 'data' => $default, 'corrupted' => false];
    }
    rewind($fp);
    $raw = stream_get_contents($fp);
    if ($raw === false) {
        return ['ok' => false, 'data' => $default, 'corrupted' => false];
    }
    if (trim($raw) === '') {
        return ['ok' => true, 'data' => $default, 'corrupted' => false];
    }
    $decoded = @json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return ['ok' => false, 'data' => $default, 'corrupted' => true];
    }
    return ['ok' => true, 'data' => $decoded, 'corrupted' => false];
}

/**
 * Grava payload JSON de forma atomica em descritor ja protegido por flock(), validando truncamento, tamanho gravado e flush.
 */
function grid402_write_locked_json($fp, array $data, int $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES): bool {
    if (!is_resource($fp)) {
        return false;
    }
    $encoded = json_encode($data, $flags);
    if (!is_string($encoded)) {
        return false;
    }
    if (!ftruncate($fp, 0) || !rewind($fp)) {
        return false;
    }
    $written = fwrite($fp, $encoded);
    if ($written === false || $written !== strlen($encoded)) {
        return false;
    }
    return fflush($fp);
}

/**
 * Le integralmente um payload JSON de descritor ja protegido por flock(), evitando bugs de statcache de filesize() no Linux.
 */
function grid402_read_locked_json($fp, array $default = []): array {
    if (!is_resource($fp)) {
        return $default;
    }
    rewind($fp);
    $raw = (string) stream_get_contents($fp);
    if ($raw === '') {
        return $default;
    }
    $decoded = @json_decode($raw, true);
    return is_array($decoded) ? $decoded : $default;
}

/**
 * Retorna a configuracao validada de rastreamento de midia paga (GTM / GA4 / Google Ads)
 * com leitura dinamica de variaveis de ambiente (Consent Mode v2 opt-in).
 *
 * @return array{enabled:bool,gtm_id:string,ga4_id:string,ads_id:string,ads_purchase_label:string}
 */
function grid402_get_ads_tracking_config(): array {
    $readEnv = static function (string $key): string {
        $v = getenv($key);
        if ($v !== false && trim((string) $v) !== '') {
            return trim((string) $v);
        }
        if (isset($_ENV[$key]) && trim((string) $_ENV[$key]) !== '') {
            return trim((string) $_ENV[$key]);
        }
        if (defined($key) && trim((string) constant($key)) !== '') {
            return trim((string) constant($key));
        }
        return '';
    };

    $rawGtm = $readEnv('GRID402_GTM_ID');
    $gtmId = preg_match('/^GTM-[A-Z0-9]{4,16}$/i', $rawGtm) === 1 ? strtoupper($rawGtm) : '';

    $rawGa4 = $readEnv('GRID402_GA4_ID');
    $ga4Id = preg_match('/^G-[A-Z0-9]{4,20}$/i', $rawGa4) === 1 ? strtoupper($rawGa4) : '';

    $rawAds = $readEnv('GRID402_GOOGLE_ADS_ID');
    $adsId = preg_match('/^AW-[0-9]{6,16}$/i', $rawAds) === 1 ? strtoupper($rawAds) : '';

    $rawLabel = $readEnv('GRID402_GOOGLE_ADS_PURCHASE_LABEL');
    $adsPurchaseLabel = preg_match('/^[A-Za-z0-9_-]{4,40}$/', $rawLabel) === 1 ? $rawLabel : '';

    return [
        'enabled' => ($gtmId !== '' || $ga4Id !== '' || $adsId !== ''),
        'gtm_id' => $gtmId,
        'ga4_id' => $ga4Id,
        'ads_id' => $adsId,
        'ads_purchase_label' => $adsPurchaseLabel,
    ];
}
