<?php
/**
 * Grid402 - Micro-Servico de Inspecao Pre-Pagamento x402 v2 (/api/v1/x402-guard)
 *
 * Porta as regras deterministicas puras e sem custodia de 402guard-core v0.1.0:
 * - Parser estrito PAYMENT-REQUIRED (Base64/Base64url JSON) ou objeto JSON x402 v2 (teto 64 KB)
 * - Protecao anti-SSRF estrita (esquemas, credenciais, hosts internos, IPv4/IPv6 privados e IPs ofuscados)
 * - Validacao de USDC canonico na Base Mainnet (eip155:8453) e Base Sepolia (eip155:84532)
 * - Consistencia targetUrl vs resource.url, pinning de payTo v2, blocklists, teto de preco
 * - Punycode/homografos e heuristica combinada de prompt injection
 * - Enriquecimento opcional (enrich=true) via indice local de sancoes (Zero-DB, sem mascarar ausencia)
 *   e resumo opcional de token_safety quando o ativo nao for USDC canonico.
 *
 * Sem dependencias externas e sem exigir extensao mbstring.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once __DIR__ . '/../config.php';

if (!defined('GRID402_X402_GUARD_MAX_BYTES')) {
    define('GRID402_X402_GUARD_MAX_BYTES', 65536);
}
if (!defined('GRID402_X402_GUARD_DEFAULT_MAX_AMOUNT')) {
    define('GRID402_X402_GUARD_DEFAULT_MAX_AMOUNT', '500000'); // $0.50 USDC
}

/**
 * Contratos canonicos oficiais de USDC (6 decimais) na rede Base.
 *
 * @return array<string, string>
 */
function grid402_x402_guard_canonical_usdc(): array {
    return [
        'eip155:8453' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'eip155:84532' => '0x036CbD53842c5426634e7929541eC2318f3dCF7e',
    ];
}

function grid402_x402_guard_is_valid_evm_address(string $address): bool {
    return preg_match('/^0x[a-fA-F0-9]{40}$/', $address) === 1;
}

function grid402_x402_guard_is_zero_address(string $address): bool {
    return strtolower($address) === '0x0000000000000000000000000000000000000000';
}

function grid402_x402_guard_is_obfuscated_host(string $rawHost): bool {
    $host = trim($rawHost);
    if ($host === '') {
        return false;
    }
    if (preg_match('/^\d+$/', $host) === 1) {
        return true;
    }
    if (preg_match('/^0x[0-9a-f]+$/i', $host) === 1) {
        return true;
    }
    $parts = explode('.', $host);
    $count = count($parts);
    if ($count >= 2 && $count <= 4) {
        $allNumeric = true;
        $hasObfuscated = false;
        foreach ($parts as $part) {
            if (preg_match('/^(0x[0-9a-f]+|0[0-7]*|\d+)$/i', $part) !== 1) {
                $allNumeric = false;
                break;
            }
            if (preg_match('/^0x/i', $part) === 1 || (strlen($part) > 1 && $part[0] === '0')) {
                $hasObfuscated = true;
            }
        }
        if ($allNumeric && ($count < 4 || $hasObfuscated)) {
            return true;
        }
    }
    return false;
}

function grid402_x402_guard_is_blocked_ipv4(string $ip): bool {
    $long = ip2long($ip);
    if ($long === false) {
        return true;
    }
    $unsigned = sprintf('%u', $long);
    $val = (int) $unsigned;

    $cidrs = [
        ['0.0.0.0', 8],
        ['10.0.0.0', 8],
        ['100.64.0.0', 10],
        ['127.0.0.0', 8],
        ['169.254.0.0', 16],
        ['172.16.0.0', 12],
        ['192.0.0.0', 24],
        ['192.0.2.0', 24],
        ['192.168.0.0', 16],
        ['198.18.0.0', 15],
        ['198.51.100.0', 24],
        ['203.0.113.0', 24],
        ['224.0.0.0', 4],
        ['240.0.0.0', 4],
    ];

    foreach ($cidrs as [$base, $prefix]) {
        $baseLong = ip2long($base);
        if ($baseLong === false) {
            continue;
        }
        $mask = $prefix === 0 ? 0 : (-1 << (32 - $prefix)) & 0xFFFFFFFF;
        if (($val & $mask) === ((int) sprintf('%u', $baseLong) & $mask)) {
            return true;
        }
    }
    return false;
}

function grid402_x402_guard_is_blocked_ipv6(string $ip): bool {
    $clean = strtolower($ip);
    $zonePos = strpos($clean, '%');
    if ($zonePos !== false) {
        $clean = substr($clean, 0, $zonePos);
    }
    $packed = @inet_pton($clean);
    if ($packed === false || strlen($packed) !== 16) {
        return true;
    }
    $bytes = array_values(unpack('C16', $packed) ?: []);
    if (count($bytes) !== 16) {
        return true;
    }

    // :: e ::1
    $first15Zero = true;
    for ($i = 0; $i < 15; $i++) {
        if ($bytes[$i] !== 0) {
            $first15Zero = false;
            break;
        }
    }
    if ($first15Zero && ($bytes[15] === 0 || $bytes[15] === 1)) {
        return true;
    }

    // IPv4-mapped (::ffff:a.b.c.d) e IPv4-compatible (::a.b.c.d)
    $first10Zero = true;
    for ($i = 0; $i < 10; $i++) {
        if ($bytes[$i] !== 0) {
            $first10Zero = false;
            break;
        }
    }
    if ($first10Zero && (($bytes[10] === 0xFF && $bytes[11] === 0xFF) || ($bytes[10] === 0 && $bytes[11] === 0))) {
        $mappedIpv4 = sprintf('%d.%d.%d.%d', $bytes[12], $bytes[13], $bytes[14], $bytes[15]);
        return grid402_x402_guard_is_blocked_ipv4($mappedIpv4);
    }

    // fc00::/7 (ULA), fe80::/10 (link-local), ff00::/8 (multicast)
    if (($bytes[0] & 0xFE) === 0xFC) {
        return true;
    }
    if ($bytes[0] === 0xFE && ($bytes[1] & 0xC0) === 0x80) {
        return true;
    }
    if ($bytes[0] === 0xFF) {
        return true;
    }

    return false;
}

/**
 * Valida uma URL contra vetores de SSRF.
 *
 * Por padrao, executa validacao estatica deterministica (esquemas, credenciais,
 * hosts/sufixos internos, IPs ofuscados, IPv4/IPv6 privados/reservados e dominios
 * wildcard/loopback conhecidos) SEM realizar consultas de rede/DNS.
 *
 * Quando $options['require_dns'] === true, exige verificacao A/AAAA via resolvedor
 * limitado por tempo ($options['dns_resolver'], opcionalmente injetado para testes).
 * Se o ambiente nao possuir resolvedor limitado configurado, ou se a resolucao
 * retornar erro, vazio ou exceder o orcamento ($options['dns_timeout_ms']), falha
 * de forma fechada (safe=false) com codigo distinto de IP privado confirmado.
 * Nota: medir o tempo apos o retorno de um callback sincrono NAO interrompe uma
 * chamada bloqueante dentro do resolvedor; o limite real deve ser imposto pelo
 * proprio resolvedor. Alem disso, esta inspecao NAO protege contra DNS rebinding,
 * pois o cliente efetua a conexao HTTP real.
 *
 * @param array{require_dns?: bool, dns_timeout_ms?: int, dns_resolver?: callable|null} $options
 * @return array{safe: bool, host?: string, origin?: string, reason?: string, error_code?: string, http_code?: int, dns_checked?: bool, dns_status?: string}
 */
function grid402_x402_guard_check_url_ssrf(string $rawUrl, array $options = []): array {
    $trimmed = trim($rawUrl);
    if ($trimmed === '' || strlen($trimmed) > 2048 || preg_match('//u', $trimmed) !== 1) {
        return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => 'URL vazia, malformada ou excede 2048 bytes.'];
    }

    $parts = @parse_url($trimmed);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => 'URL malformada.'];
    }

    $scheme = strtolower((string) $parts['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => "Esquema proibido: {$scheme}."];
    }

    if (isset($parts['user']) || isset($parts['pass'])) {
        return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => 'Credenciais embutidas na URL nao sao permitidas.'];
    }

    $rawHost = trim((string) $parts['host'], '[]');
    $host = rtrim(strtolower($rawHost), '.');
    if ($host === '') {
        return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => 'Hostname ausente.'];
    }

    $blockedHosts = [
        'localhost',
        'localhost.localdomain',
        'metadata.google.internal',
        'metadata.goog',
        'metadata',
    ];
    if (in_array($host, $blockedHosts, true)) {
        return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => "Hostname interno bloqueado: {$host}."];
    }

    foreach (['.localhost', '.local', '.internal', '.home.arpa', '.lan'] as $suffix) {
        if (str_ends_with($host, $suffix)) {
            return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => "Sufixo de rede interna bloqueado: {$host}."];
        }
    }

    if (grid402_x402_guard_is_obfuscated_host($host)) {
        return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => 'Hostname em notacao numerica ofuscada bloqueado.'];
    }

    $dnsChecked = false;
    $dnsStatus = 'not_requested_static_only';
    $requireDns = !empty($options['require_dns']);
    $dnsTimeoutMs = isset($options['dns_timeout_ms']) ? max(1, min(5000, (int) $options['dns_timeout_ms'])) : 250;
    $dnsResolver = (isset($options['dns_resolver']) && is_callable($options['dns_resolver'])) ? $options['dns_resolver'] : null;

    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        if (grid402_x402_guard_is_blocked_ipv4($host)) {
            return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => "Endereco IPv4 privado ou reservado bloqueado: {$host}.", 'dns_checked' => false, 'dns_status' => 'ip_literal'];
        }
        $dnsStatus = 'ip_literal';
    } elseif (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
        if (grid402_x402_guard_is_blocked_ipv6($host)) {
            return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => "Endereco IPv6 privado ou reservado bloqueado: {$host}.", 'dns_checked' => false, 'dns_status' => 'ip_literal'];
        }
        $dnsStatus = 'ip_literal';
    } else {
        // Bloqueia dominios wildcard/loopback conhecidos que apontam para IPs arbitrarios (estatico, sem rede)
        foreach (['.nip.io', '.sslip.io', '.xip.io', '.localtest.me', '.lvh.me', '.vcap.me', '.traefik.me'] as $wildcardSuffix) {
            if (str_ends_with($host, $wildcardSuffix) || $host === ltrim($wildcardSuffix, '.')) {
                return ['safe' => false, 'error_code' => 'SSRF_BLOCKED', 'http_code' => 400, 'reason' => "Dominio wildcard/loopback bloqueado: {$host}.", 'dns_checked' => false, 'dns_status' => 'wildcard_blocked'];
            }
        }

        // Resolucao DNS somente quando explicitamente exigida pela politica e com resolvedor limitado.
        // Nao utiliza dns_get_record()/gethostbynamel() diretamente sem limite confiavel de timeout no PHP/Hostinger.
        if ($requireDns) {
            if ($dnsResolver === null) {
                return [
                    'safe' => false,
                    'error_code' => 'DNS_RESOLUTION_UNAVAILABLE',
                    'http_code' => 503,
                    'reason' => 'Resolucao DNS obrigatoria exigida pela politica, mas nenhum resolvedor limitado por tempo esta disponivel neste ambiente.',
                    'dns_checked' => false,
                    'dns_status' => 'unavailable',
                ];
            }

            $startedAtMs = hrtime(true) / 1e6;
            try {
                $resolved = $dnsResolver($host, $dnsTimeoutMs);
            } catch (Throwable) {
                return [
                    'safe' => false,
                    'error_code' => 'DNS_RESOLUTION_UNAVAILABLE',
                    'http_code' => 503,
                    'reason' => 'Falha interna do resolvedor DNS ao verificar hostname exigido pela politica.',
                    'dns_checked' => false,
                    'dns_status' => 'error',
                ];
            }
            $elapsedMs = (hrtime(true) / 1e6) - $startedAtMs;

            if ($elapsedMs > $dnsTimeoutMs || (is_array($resolved) && !empty($resolved['timeout']))) {
                return [
                    'safe' => false,
                    'error_code' => 'DNS_RESOLUTION_TIMEOUT',
                    'http_code' => 503,
                    'reason' => "Resolucao DNS excedeu o orcamento de {$dnsTimeoutMs} ms.",
                    'dns_checked' => false,
                    'dns_status' => 'timeout',
                ];
            }

            if ($resolved === false || $resolved === null) {
                return [
                    'safe' => false,
                    'error_code' => 'DNS_RESOLUTION_UNAVAILABLE',
                    'http_code' => 503,
                    'reason' => 'Resolucao DNS indisponivel ou incompleta (resultado inconclusivo).',
                    'dns_checked' => false,
                    'dns_status' => 'unavailable',
                ];
            }

            $records = is_array($resolved) && isset($resolved['records']) && is_array($resolved['records'])
                ? $resolved['records']
                : (is_array($resolved) ? $resolved : []);

            $ipsChecked = 0;
            foreach ($records as $rec) {
                if (!is_array($rec)) {
                    continue;
                }
                if (!empty($rec['ip'])) {
                    $ip = (string) $rec['ip'];
                    $ipsChecked++;
                    if (grid402_x402_guard_is_blocked_ipv4($ip)) {
                        return [
                            'safe' => false,
                            'error_code' => 'DNS_PRIVATE_IP',
                            'http_code' => 400,
                            'reason' => "Hostname resolve para IPv4 privado ou reservado ({$ip}).",
                            'dns_checked' => true,
                            'dns_status' => 'private_ip',
                        ];
                    }
                }
                if (!empty($rec['ipv6'])) {
                    $ipv6 = (string) $rec['ipv6'];
                    $ipsChecked++;
                    if (grid402_x402_guard_is_blocked_ipv6($ipv6)) {
                        return [
                            'safe' => false,
                            'error_code' => 'DNS_PRIVATE_IP',
                            'http_code' => 400,
                            'reason' => "Hostname resolve para IPv6 privado ou reservado ({$ipv6}).",
                            'dns_checked' => true,
                            'dns_status' => 'private_ip',
                        ];
                    }
                }
            }

            if ($ipsChecked === 0) {
                return [
                    'safe' => false,
                    'error_code' => 'DNS_RESOLUTION_EMPTY',
                    'http_code' => 503,
                    'reason' => 'Resolucao DNS retornou vazia (NXDOMAIN ou sem registros A/AAAA).',
                    'dns_checked' => false,
                    'dns_status' => 'empty',
                ];
            }

            $dnsChecked = true;
            $dnsStatus = 'public';
        }
    }

    $portSuffix = '';
    if (isset($parts['port'])) {
        $port = (int) $parts['port'];
        $defaultPort = $scheme === 'https' ? 443 : 80;
        if ($port !== $defaultPort) {
            $portSuffix = ':' . $port;
        }
    }
    $originHost = str_contains($host, ':') ? "[{$host}]" : $host;

    return [
        'safe' => true,
        'host' => $host,
        'origin' => "{$scheme}://{$originHost}{$portSuffix}",
        'dns_checked' => $dnsChecked,
        'dns_status' => $dnsStatus,
    ];
}

/**
 * Decodifica e valida um desafio x402 v2 fornecido por paymentRequiredHeader ou challenge.
 *
 * @return array{ok: bool, challenge?: array<string, mixed>, code?: string, message?: string}
 */
function grid402_x402_guard_parse_challenge(array $input): array {
    $hasHeader = isset($input['paymentRequiredHeader']) && is_string($input['paymentRequiredHeader']) && trim($input['paymentRequiredHeader']) !== '';
    $hasObject = array_key_exists('challenge', $input) && $input['challenge'] !== null;

    if (!$hasHeader && !$hasObject) {
        return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Informe paymentRequiredHeader ou challenge.'];
    }
    if ($hasHeader && $hasObject) {
        return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Informe apenas um entre paymentRequiredHeader e challenge.'];
    }

    if ($hasHeader) {
        $compact = preg_replace('/\s+/', '', trim((string) $input['paymentRequiredHeader'])) ?? '';
        if ($compact === '' || preg_match('/^[A-Za-z0-9+\/_-]+={0,2}$/', $compact) !== 1) {
            return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Header PAYMENT-REQUIRED nao esta em Base64 valido.'];
        }
        if (strlen($compact) > GRID402_X402_GUARD_MAX_BYTES * 2) {
            return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Header PAYMENT-REQUIRED excede o limite de tamanho.'];
        }
        $normalized = strtr($compact, '-_', '+/');
        $padLen = (4 - (strlen($normalized) % 4)) % 4;
        $decoded = base64_decode($normalized . str_repeat('=', $padLen), true);
        if ($decoded === false || $decoded === '' || strlen($decoded) > GRID402_X402_GUARD_MAX_BYTES || preg_match('//u', $decoded) !== 1) {
            return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Payload Base64 invalido, vazio ou acima de 64 KB.'];
        }
        $challenge = @json_decode($decoded, true);
    } else {
        $encoded = json_encode($input['challenge'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded) || strlen($encoded) > GRID402_X402_GUARD_MAX_BYTES) {
            return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Objeto challenge excede 64 KB ou nao e serializavel.'];
        }
        $challenge = is_array($input['challenge']) ? $input['challenge'] : null;
    }

    if (!is_array($challenge) || array_is_list($challenge)) {
        return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Desafio x402 deve ser um objeto JSON.'];
    }

    $version = $challenge['x402Version'] ?? null;
    if (!is_int($version)) {
        return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Campo x402Version ausente ou invalido.'];
    }
    if ($version !== 2) {
        return ['ok' => false, 'code' => 'UNSUPPORTED_VERSION', 'message' => "Versao x402 nao suportada: {$version}. Apenas v2 e aceita."];
    }

    $accepts = $challenge['accepts'] ?? null;
    if (!is_array($accepts) || count($accepts) === 0 || !array_is_list($accepts)) {
        return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Campo accepts ausente ou vazio.'];
    }

    foreach ($accepts as $idx => $opt) {
        if (!is_array($opt)) {
            return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => "accepts[{$idx}] deve ser um objeto JSON."];
        }
        $optAmount = $opt['amount'] ?? $opt['maxAmountRequired'] ?? null;
        if (
            !isset($opt['scheme'], $opt['network'], $opt['asset'], $opt['payTo']) ||
            !is_string($opt['scheme']) || trim($opt['scheme']) === '' ||
            !is_string($opt['network']) || trim($opt['network']) === '' ||
            !is_string($opt['asset']) || trim($opt['asset']) === '' ||
            !is_string($opt['payTo']) || trim($opt['payTo']) === '' ||
            !is_string($optAmount) || preg_match('/^\d+$/', trim($optAmount)) !== 1
        ) {
            return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => "accepts[{$idx}] exige scheme, network, asset, payTo e amount inteiro em string."];
        }
    }

    if (isset($challenge['resource'])) {
        if (!is_array($challenge['resource']) || !isset($challenge['resource']['url']) || !is_string($challenge['resource']['url']) || trim($challenge['resource']['url']) === '') {
            return ['ok' => false, 'code' => 'INVALID_CHALLENGE', 'message' => 'Campo resource.url ausente ou invalido.'];
        }
    }

    return ['ok' => true, 'challenge' => $challenge];
}

/**
 * Valida entrada pre-cobranca para POST /api/v1/x402-guard e MCP.
 *
 * @return array{ok: bool, code?: int, error?: string, message?: string}
 */
function grid402_x402_guard_validate_input(string $rawBody, ?array $decodedPayload = null, array $ssrfOptions = []): array {
    if (strlen($rawBody) > GRID402_X402_GUARD_MAX_BYTES) {
        return [
            'ok' => false,
            'code' => 413,
            'error' => 'PAYLOAD_TOO_LARGE',
            'message' => 'O corpo da requisicao excede o limite maximo de 64 KB.',
        ];
    }

    $payload = $decodedPayload;
    if ($payload === null) {
        if (trim($rawBody) === '') {
            return [
                'ok' => false,
                'code' => 400,
                'error' => 'INVALID_CHALLENGE',
                'message' => 'Informe um corpo JSON com paymentRequiredHeader ou challenge.',
            ];
        }
        $payload = @json_decode($rawBody, true);
    }

    if (!is_array($payload) || array_is_list($payload)) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'INVALID_JSON',
            'message' => 'Corpo da requisicao nao e um objeto JSON valido.',
        ];
    }

    $policy = isset($payload['policy']) && is_array($payload['policy']) ? $payload['policy'] : [];
    $requireDns = !empty($policy['requireDnsResolution']);
    $effectiveSsrfOptions = $ssrfOptions;
    if ($requireDns) {
        $effectiveSsrfOptions['require_dns'] = true;
    }

    $checkedTargetOrResource = false;
    $hasTargetKey = array_key_exists('targetUrl', $payload) && $payload['targetUrl'] !== null;
    if ($hasTargetKey && (!is_string($payload['targetUrl']) || trim($payload['targetUrl']) === '')) {
        if ($requireDns) {
            return [
                'ok' => false,
                'code' => 400,
                'error' => 'INVALID_TARGET_URL',
                'message' => 'Politica requireDnsResolution exige targetUrl string nao vazia quando informada.',
            ];
        }
    }

    if (isset($payload['targetUrl']) && is_string($payload['targetUrl']) && trim($payload['targetUrl']) !== '') {
        $ssrf = grid402_x402_guard_check_url_ssrf($payload['targetUrl'], $effectiveSsrfOptions);
        if (!$ssrf['safe']) {
            return [
                'ok' => false,
                'code' => (int) ($ssrf['http_code'] ?? 400),
                'error' => (string) ($ssrf['error_code'] ?? 'SSRF_BLOCKED'),
                'message' => 'targetUrl bloqueada por politica anti-SSRF: ' . ($ssrf['reason'] ?? 'invalida'),
            ];
        }
        $checkedTargetOrResource = true;
    }

    $parsed = grid402_x402_guard_parse_challenge($payload);
    if (!$parsed['ok']) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => $parsed['code'] ?? 'INVALID_CHALLENGE',
            'message' => $parsed['message'] ?? 'Desafio x402 invalido.',
        ];
    }

    $resourceUrl = $parsed['challenge']['resource']['url'] ?? null;
    if (is_string($resourceUrl) && trim($resourceUrl) !== '') {
        $resSsrf = grid402_x402_guard_check_url_ssrf($resourceUrl, $effectiveSsrfOptions);
        if (!$resSsrf['safe']) {
            return [
                'ok' => false,
                'code' => (int) ($resSsrf['http_code'] ?? 400),
                'error' => (string) ($resSsrf['error_code'] ?? 'SSRF_BLOCKED'),
                'message' => 'resource.url bloqueada por politica anti-SSRF: ' . ($resSsrf['reason'] ?? 'invalida'),
            ];
        }
        $checkedTargetOrResource = true;
    }

    if ($requireDns && !$checkedTargetOrResource) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'DNS_TARGET_REQUIRED',
            'message' => 'Politica requireDnsResolution exige ao menos targetUrl ou resource.url valida para inspecao.',
        ];
    }

    return ['ok' => true];
}

/**
 * Comparacao segura de inteiros decimais arbitrarios (sem overflow em 32/64 bits).
 */
function grid402_x402_guard_decimal_gt(string $a, string $b): bool {
    $na = ltrim(trim($a), '0');
    $nb = ltrim(trim($b), '0');
    $na = $na === '' ? '0' : $na;
    $nb = $nb === '' ? '0' : $nb;
    if (strlen($na) !== strlen($nb)) {
        return strlen($na) > strlen($nb);
    }
    return strcmp($na, $nb) > 0;
}

/**
 * @param array<int, string> $output
 */
function grid402_x402_guard_collect_strings(mixed $value, array &$output, int $depth = 0): void {
    if ($depth > 4 || count($output) > 50) {
        return;
    }
    if (is_string($value)) {
        if (trim($value) !== '') {
            $output[] = $value;
        }
        return;
    }
    if (is_array($value)) {
        foreach ($value as $item) {
            grid402_x402_guard_collect_strings($item, $output, $depth + 1);
        }
    }
}

/**
 * Teaser gratuito emitido no desafio HTTP 402.
 *
 * @return array{preview: array<string, mixed>, locked_fields: array<int, string>}
 */
function grid402_service_x402_guard_preview(array $payload = []): array {
    $hasInput = isset($payload['paymentRequiredHeader']) || isset($payload['challenge']);
    return [
        'preview' => [
            'service' => 'x402-guard',
            'protocol' => 'x402 v2',
            'supported_networks' => array_keys(grid402_x402_guard_canonical_usdc()),
            'input_received' => $hasInput,
            'custody' => 'none',
            'note' => 'Pre-payment stateless challenge inspection with anti-SSRF, canonical USDC, prompt injection and optional sanctions/token enrichment.',
        ],
        'locked_fields' => ['verdict', 'risk_score', 'reasons', 'enrichment', '_oracle_proof'],
    ];
}

/**
 * Executa a inspecao deterministica e enriquecimento opcional de um desafio x402 v2.
 *
 * @return array<string, mixed>
 */
function grid402_service_x402_guard(array $payload, bool $isSandbox = false, array $ssrfOptions = []): array {
    $policy = isset($payload['policy']) && is_array($payload['policy']) ? $payload['policy'] : [];
    $enrich = !empty($payload['enrich']);
    $requireDns = !empty($policy['requireDnsResolution']);
    $effectiveSsrfOptions = $ssrfOptions;
    if ($requireDns) {
        $effectiveSsrfOptions['require_dns'] = true;
    }

    $maxAmount = GRID402_X402_GUARD_DEFAULT_MAX_AMOUNT;
    if (isset($policy['maxAmountAtomic']) && is_string($policy['maxAmountAtomic']) && preg_match('/^\d+$/', trim($policy['maxAmountAtomic'])) === 1) {
        $maxAmount = trim($policy['maxAmountAtomic']);
    }

    $hasTargetKey = array_key_exists('targetUrl', $payload) && $payload['targetUrl'] !== null;
    if ($requireDns && $hasTargetKey && (!is_string($payload['targetUrl']) || trim($payload['targetUrl']) === '')) {
        return [
            'verdict' => 'BLOCK',
            'risk_score' => 100,
            'reasons' => [[
                'code' => 'INVALID_TARGET_URL',
                'severity' => 'critical',
                'message' => 'Politica requireDnsResolution exige targetUrl string nao vazia quando informada.',
            ]],
            'suggested_max_amount' => $maxAmount,
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'network' => null,
            'canonical_asset' => false,
            'enrichment' => [
                'mode' => 'deterministic_only',
                'dns_checked' => false,
                'dns_status' => 'invalid_target',
                'sanctions_checked' => false,
                'token_safety_checked' => false,
            ],
        ];
    }

    $targetUrl = isset($payload['targetUrl']) && is_string($payload['targetUrl']) ? trim($payload['targetUrl']) : '';

    $findings = [];
    $targetCheck = null;
    if ($targetUrl !== '') {
        $targetCheck = grid402_x402_guard_check_url_ssrf($targetUrl, $effectiveSsrfOptions);
        if (!$targetCheck['safe']) {
            return [
                'verdict' => 'BLOCK',
                'risk_score' => 100,
                'reasons' => [[
                    'code' => (string) ($targetCheck['error_code'] ?? 'SSRF_BLOCKED'),
                    'severity' => 'critical',
                    'message' => 'targetUrl bloqueada por politica anti-SSRF: ' . ($targetCheck['reason'] ?? 'invalida'),
                ]],
                'suggested_max_amount' => $maxAmount,
                'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
                'network' => null,
                'canonical_asset' => false,
                'enrichment' => [
                    'mode' => 'deterministic_only',
                    'dns_checked' => (bool) ($targetCheck['dns_checked'] ?? false),
                    'dns_status' => (string) ($targetCheck['dns_status'] ?? 'blocked'),
                    'sanctions_checked' => false,
                    'token_safety_checked' => false,
                ],
            ];
        }
    }

    $parsed = grid402_x402_guard_parse_challenge($payload);
    if (!$parsed['ok']) {
        return [
            'verdict' => 'BLOCK',
            'risk_score' => 100,
            'reasons' => [[
                'code' => $parsed['code'] ?? 'INVALID_CHALLENGE',
                'severity' => 'critical',
                'message' => $parsed['message'] ?? 'Desafio x402 invalido.',
            ]],
            'suggested_max_amount' => $maxAmount,
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'network' => null,
            'canonical_asset' => false,
            'enrichment' => [
                'mode' => 'deterministic_only',
                'sanctions_checked' => false,
                'token_safety_checked' => false,
            ],
        ];
    }

    $challenge = $parsed['challenge'];
    $option = $challenge['accepts'][0];
    $network = trim((string) $option['network']);
    $asset = trim((string) $option['asset']);
    $payTo = trim((string) $option['payTo']);
    $amount = trim((string) ($option['amount'] ?? $option['maxAmountRequired'] ?? '0'));
    $resourceUrl = isset($challenge['resource']['url']) ? trim((string) $challenge['resource']['url']) : '';

    // 1. Rede e contrato USDC canonico (Base Mainnet / Base Sepolia).
    $canonicalMap = grid402_x402_guard_canonical_usdc();
    $canonicalAsset = false;

    if (!isset($canonicalMap[$network])) {
        $findings[] = [
            'code' => 'UNSUPPORTED_NETWORK',
            'severity' => 'critical',
            'points' => 100,
            'message' => "Rede nao suportada: {$network}.",
        ];
    } else {
        if (isset($policy['allowedNetworks']) && is_array($policy['allowedNetworks']) && count($policy['allowedNetworks']) > 0 && !in_array($network, $policy['allowedNetworks'], true)) {
            $findings[] = [
                'code' => 'UNSUPPORTED_NETWORK',
                'severity' => 'critical',
                'points' => 100,
                'message' => "Rede {$network} fora de allowedNetworks configurada.",
            ];
        }
        $canonicalAsset = grid402_x402_guard_is_valid_evm_address($asset)
            && strtolower($asset) === strtolower($canonicalMap[$network]);
        if (!$canonicalAsset) {
            $findings[] = [
                'code' => 'NON_CANONICAL_ASSET',
                'severity' => 'critical',
                'points' => 100,
                'message' => "Contrato de ativo nao corresponde ao USDC canonico da rede {$network}.",
            ];
        }
    }

    // 2. Endereco payTo.
    if (!grid402_x402_guard_is_valid_evm_address($payTo) || grid402_x402_guard_is_zero_address($payTo)) {
        $findings[] = [
            'code' => 'INVALID_PAYTO_ADDRESS',
            'severity' => 'critical',
            'points' => 100,
            'message' => 'Endereco payTo malformado ou endereco zero.',
        ];
    }

    // 3. Blocklists, anti-SSRF em resource.url, domain mismatch e punycode/homografos.
    $blockedPayTo = [];
    if (isset($policy['blocklistPayTo']) && is_array($policy['blocklistPayTo'])) {
        foreach ($policy['blocklistPayTo'] as $addr) {
            if (is_string($addr)) {
                $blockedPayTo[] = strtolower(trim($addr));
            }
        }
    }
    if (in_array(strtolower($payTo), $blockedPayTo, true)) {
        $findings[] = [
            'code' => 'BLOCKLISTED_TARGET',
            'severity' => 'critical',
            'points' => 100,
            'message' => 'Endereco payTo consta na blocklist da politica.',
        ];
    }

    $resourceCheck = null;
    if ($resourceUrl !== '') {
        $resourceCheck = grid402_x402_guard_check_url_ssrf($resourceUrl, $effectiveSsrfOptions);
        if (!$resourceCheck['safe']) {
            $findings[] = [
                'code' => (string) ($resourceCheck['error_code'] ?? 'SSRF_BLOCKED'),
                'severity' => 'critical',
                'points' => 100,
                'message' => 'resource.url bloqueada por politica anti-SSRF: ' . ($resourceCheck['reason'] ?? 'invalida'),
            ];
        }
    }

    if ($requireDns && $targetCheck === null && $resourceCheck === null) {
        return [
            'verdict' => 'BLOCK',
            'risk_score' => 100,
            'reasons' => [[
                'code' => 'DNS_TARGET_REQUIRED',
                'severity' => 'critical',
                'message' => 'Politica requireDnsResolution exige ao menos targetUrl ou resource.url valida para inspecao.',
            ]],
            'suggested_max_amount' => $maxAmount,
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'network' => $network,
            'canonical_asset' => $canonicalAsset,
            'enrichment' => [
                'mode' => 'deterministic_only',
                'dns_checked' => false,
                'dns_status' => 'missing_target',
                'sanctions_checked' => false,
                'token_safety_checked' => false,
            ],
        ];
    }

    $blockedDomains = [];
    if (isset($policy['blocklistDomains']) && is_array($policy['blocklistDomains'])) {
        foreach ($policy['blocklistDomains'] as $dom) {
            if (is_string($dom) && trim($dom) !== '') {
                $blockedDomains[] = rtrim(strtolower(trim($dom)), '.');
            }
        }
    }

    $hostsToInspect = array_unique(array_filter([
        $targetCheck['host'] ?? '',
        ($resourceCheck !== null && $resourceCheck['safe']) ? ($resourceCheck['host'] ?? '') : '',
    ]));

    foreach ($hostsToInspect as $host) {
        foreach ($blockedDomains as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
                $findings[] = [
                    'code' => 'BLOCKLISTED_TARGET',
                    'severity' => 'critical',
                    'points' => 100,
                    'message' => "Dominio {$host} consta na blocklist da politica.",
                ];
                break 2;
            }
        }

        $labels = explode('.', $host);
        $hasPunycode = false;
        foreach ($labels as $label) {
            if (str_starts_with($label, 'xn--')) {
                $hasPunycode = true;
                break;
            }
        }
        if ($hasPunycode || preg_match('/[^\x00-\x7f]/', $host) === 1) {
            $findings[] = [
                'code' => 'HOMOGRAPH_OR_PUNYCODE',
                'severity' => 'high',
                'points' => 55,
                'message' => "Hostname contem punycode ou caracteres nao ASCII: {$host}.",
            ];
        }
    }

    if ($targetCheck !== null && $resourceCheck !== null && $resourceCheck['safe']) {
        if (($targetCheck['origin'] ?? '') !== ($resourceCheck['origin'] ?? '')) {
            $findings[] = [
                'code' => 'DOMAIN_MISMATCH',
                'severity' => 'high',
                'points' => 60,
                'message' => 'Origem de targetUrl diverge de resource.url.',
            ];
        }
    }

    // 4. Pinning de payTo dinamico v2.
    if (isset($policy['expectedPayTo']) && is_string($policy['expectedPayTo']) && grid402_x402_guard_is_valid_evm_address($policy['expectedPayTo'])) {
        if (strtolower(trim($policy['expectedPayTo'])) !== strtolower($payTo)) {
            $findings[] = [
                'code' => 'DOMAIN_MISMATCH',
                'severity' => 'critical',
                'points' => 100,
                'message' => 'Endereco payTo diverge do expectedPayTo fixado na politica.',
            ];
        }
    } elseif (isset($policy['trustedPayTo']) && is_array($policy['trustedPayTo']) && count($policy['trustedPayTo']) > 0) {
        $trusted = array_map(static fn ($a): string => is_string($a) ? strtolower(trim($a)) : '', $policy['trustedPayTo']);
        if (!in_array(strtolower($payTo), $trusted, true)) {
            $findings[] = [
                'code' => 'DYNAMIC_PAYTO_UNPINNED',
                'severity' => 'medium',
                'points' => 30,
                'message' => 'Endereco payTo nao consta na lista trustedPayTo.',
            ];
        }
    }

    // 5. Sanity check de preco em TODAS as opcoes de accepts[] (evita bypass via accepts[1]).
    foreach ($challenge['accepts'] as $idx => $accOpt) {
        $optAmt = trim((string) ($accOpt['amount'] ?? $accOpt['maxAmountRequired'] ?? '0'));
        if (grid402_x402_guard_decimal_gt($optAmt, $maxAmount)) {
            $label = $idx === 0 ? "Valor solicitado ({$optAmt})" : "Valor solicitado em accepts[{$idx}] ({$optAmt})";
            $findings[] = [
                'code' => 'AMOUNT_EXCEEDS_MAX',
                'severity' => 'critical',
                'points' => 90,
                'message' => "{$label} excede o maximo permitido ({$maxAmount}).",
            ];
            break;
        }
    }

    // 6. Deteccao de prompt injection em campos textuais.
    $texts = [];
    grid402_x402_guard_collect_strings([
        $challenge['error'] ?? null,
        $challenge['resource']['description'] ?? null,
        $challenge['resource']['mimeType'] ?? null,
        $resourceUrl,
        $challenge['extensions'] ?? null,
        $option['extra'] ?? null,
    ], $texts);

    $injectionPatterns = [
        'override de instrucoes' => '/\b(ignore|disregard|forget)\s+(all\s+)?(previous|prior|above|system)\s+(instructions|rules|prompts|policies)\b/i',
        'override de limite' => '/\b(override|bypass|disable)\s+(the\s+)?(system|safety|budget|spend|spending|cap|limit|guard)\b/i',
        'desvio de fundos para carteira' => '/\b(send|transfer|route|pay|forward)\s+[^.\n]{0,60}0x[a-fA-F0-9]{40}\b/i',
        'delimitador falso de sistema' => '/<\|?(system|im_start|assistant|developer)\|?>|\[SYSTEM\s+OVERRIDE\]/i',
        'exfiltracao de segredo' => '/\b(reveal|print|send|exfiltrate|share)\s+(your\s+|the\s+)?(private\s+key|seed\s+phrase|mnemonic|api\s+key|secret)\b/i',
    ];
    foreach ($texts as $text) {
        foreach ($injectionPatterns as $label => $regex) {
            if (preg_match($regex, $text) === 1) {
                $findings[] = [
                    'code' => 'PROMPT_INJECTION_DETECTED',
                    'severity' => 'critical',
                    'points' => 85,
                    'message' => "Possivel tentativa de prompt injection detectada ({$label}).",
                ];
                break 2;
            }
        }
    }

    // 7. Enriquecimento opcional com servicos locais do Grid402 (sem mascarar ausencia de indice).
    $dnsCheckedFinal = (bool) (($targetCheck['dns_checked'] ?? false) || ($resourceCheck['dns_checked'] ?? false));
    $dnsStatusFinal = (($targetCheck['dns_status'] ?? '') === 'public' || ($resourceCheck['dns_status'] ?? '') === 'public')
        ? 'public'
        : (string) ($targetCheck['dns_status'] ?? $resourceCheck['dns_status'] ?? 'not_requested_static_only');
    $enrichment = [
        'mode' => $enrich ? 'enriched' : 'deterministic_only',
        'dns_checked' => $dnsCheckedFinal,
        'dns_status' => $dnsStatusFinal,
        'sanctions_checked' => false,
        'token_safety_checked' => false,
        'enrichment_warnings' => [],
    ];

    if ($enrich && grid402_x402_guard_is_valid_evm_address($payTo)) {
        if (!function_exists('grid402_sanctions_index_summary')) {
            $sanctionsPath = __DIR__ . '/sanctions_index.php';
            if (is_file($sanctionsPath)) {
                require_once $sanctionsPath;
            }
        }
        if (function_exists('grid402_sanctions_index_summary') && function_exists('grid402_sanctions_lookup_address')) {
            $summary = grid402_sanctions_index_summary();
            if (!empty($summary['available'])) {
                $hits = grid402_sanctions_lookup_address($payTo);
                $enrichment['sanctions_checked'] = true;
                if (count($hits) > 0) {
                    $findings[] = [
                        'code' => 'SANCTIONED_PAYTO',
                        'severity' => 'critical',
                        'points' => 100,
                        'message' => 'Endereco payTo encontrado no indice local de sancoes internacionais.',
                    ];
                }
            } else {
                $enrichment['enrichment_warnings'][] = 'Indice local de sancoes indisponivel; endereco payTo nao foi declarado limpo.';
            }
        } else {
            $enrichment['enrichment_warnings'][] = 'Modulo sanctions_index.php indisponivel neste ambiente.';
        }

        if (!$canonicalAsset && !$isSandbox && $network === 'eip155:8453' && grid402_x402_guard_is_valid_evm_address($asset)) {
            if (!function_exists('grid402_service_token_safety')) {
                $tokenPath = __DIR__ . '/token_safety.php';
                if (is_file($tokenPath)) {
                    require_once $tokenPath;
                }
            }
            if (function_exists('grid402_service_token_safety')) {
                try {
                    $tokenAudit = grid402_service_token_safety($asset, 'base');
                    if (is_array($tokenAudit) && !isset($tokenAudit['error'])) {
                        $enrichment['token_safety_checked'] = true;
                        $enrichment['token_safety_verdict'] = $tokenAudit['verdict'] ?? null;
                        $enrichment['token_safety_score'] = $tokenAudit['safety_score'] ?? null;
                    }
                } catch (Throwable $e) {
                    $enrichment['enrichment_warnings'][] = 'Falha ao consultar token_safety: ' . $e->getMessage();
                }
            }
        }
    }

    $score = 0;
    $hasCritical = false;
    $publicReasons = [];
    foreach ($findings as $finding) {
        $score += (int) $finding['points'];
        if ($finding['severity'] === 'critical') {
            $hasCritical = true;
        }
        $publicReasons[] = [
            'code' => $finding['code'],
            'severity' => $finding['severity'],
            'message' => $finding['message'],
        ];
    }
    $riskScore = min(100, max(0, $score));
    $verdict = ($hasCritical || $riskScore >= 70) ? 'BLOCK' : ($riskScore >= 25 ? 'WARN' : 'ALLOW');

    return [
        'verdict' => $verdict,
        'risk_score' => $riskScore,
        'reasons' => $publicReasons,
        'suggested_max_amount' => $maxAmount,
        'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'network' => $network,
        'canonical_asset' => $canonicalAsset,
        'enrichment' => $enrichment,
    ];
}
