<?php
/**
 * Grid402 - Ferramenta Gratuita de Diagnóstico Express de Domínio, SSL e Entregabilidade (/api/v1/tools/domain-check)
 *
 * Combina checagem de DNS (A, AAAA, MX, SPF, DMARC) e handshake TLS/SSL (porta 443)
 * com proteção estrita pré-cota contra SSRF, Fail-Closed (HTTP 503 sem consumo de cota)
 * e rate-limit Zero-PII por IP HMAC (default 3 consultas/dia via GRID402_TOOLS_DOMAIN_DAILY_LIMIT).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}

require_once dirname(__DIR__) . '/config.php';
require_once __DIR__ . '/tools_rate_limit.php';

/**
 * Normaliza e valida o parâmetro ?domain= com proteção pré-cota anti-XSS e detecção de IP literal / localhost.
 *
 * @return array{
 *   ok:bool,
 *   domain?:string,
 *   code?:int,
 *   error?:string,
 *   message?:string
 * }
 */
function grid402_domain_tool_normalize_and_validate(string $rawDomain): array {
    $domain = strtolower(trim($rawDomain));
    if ($domain === '') {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidDomain',
            'message' => 'Informe um domínio FQDN válido no parâmetro ?domain= (ex: ?domain=grid402.online).',
        ];
    }

    // Remove esquema (http://, https://, etc.)
    $domain = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $domain);
    // Remove path, query e fragmento
    $domain = explode('/', $domain, 2)[0];
    $domain = explode('?', $domain, 2)[0];
    $domain = explode('#', $domain, 2)[0];
    $domain = trim($domain);

    // Rejeita credenciais embutidas (user@host)
    if (str_contains($domain, '@')) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidDomain',
            'message' => 'Formato de domínio inválido.',
        ];
    }

    // Suporte a IPv6 literal entre colchetes ([::1]:443)
    if (preg_match('/^\[([^\]]+)\](?::\d{1,5})?$/', $domain, $v6Match)) {
        $ipCandidate = trim($v6Match[1]);
        if (filter_var($ipCandidate, FILTER_VALIDATE_IP) !== false) {
            if (grid402_is_private_or_reserved_ip($ipCandidate)) {
                return [
                    'ok' => false,
                    'code' => 403,
                    'error' => 'ForbiddenHost',
                    'message' => 'O host informado aponta para endereço IP privado, loopback ou reservado (SSRF bloqueado).',
                ];
            }
            return [
                'ok' => false,
                'code' => 400,
                'error' => 'InvalidDomain',
                'message' => 'Informe um nome de domínio FQDN válido em vez de endereço IP.',
            ];
        }
    }

    // Remove porta opcional (ex: grid402.online:443)
    if (substr_count($domain, ':') === 1 && preg_match('/^([^:]+):(\d{1,5})$/', $domain, $portMatch)) {
        $domain = $portMatch[1];
    }

    $domain = rtrim(trim($domain), '.');

    if ($domain === '') {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidDomain',
            'message' => 'Informe um domínio FQDN válido no parâmetro ?domain=.',
        ];
    }

    // Bloqueio explícito pré-cota para localhost e sufixos locais/internos (anti-SSRF)
    if (
        $domain === 'localhost'
        || $domain === 'localdomain'
        || $domain === 'ip6-localhost'
        || $domain === 'ip6-loopback'
        || str_ends_with($domain, '.localhost')
        || str_ends_with($domain, '.localdomain')
        || str_ends_with($domain, '.local')
        || str_ends_with($domain, '.internal')
    ) {
        return [
            'ok' => false,
            'code' => 403,
            'error' => 'ForbiddenHost',
            'message' => 'Host local ou interno bloqueado por política anti-SSRF.',
        ];
    }

    // Bloqueio para literais IPv4 / IPv6 privados/reservados
    if (filter_var($domain, FILTER_VALIDATE_IP) !== false) {
        if (grid402_is_private_or_reserved_ip($domain)) {
            return [
                'ok' => false,
                'code' => 403,
                'error' => 'ForbiddenHost',
                'message' => 'Endereço IP privado, loopback ou reservado bloqueado por política anti-SSRF.',
            ];
        }
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidDomain',
            'message' => 'Informe um nome de domínio FQDN válido (ex: grid402.online) em vez de endereço IP.',
        ];
    }

    // Validação estrita de FQDN RFC 1035
    if (
        strlen($domain) > 253
        || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9]{2,59})$/i', $domain)
    ) {
        return [
            'ok' => false,
            'code' => 400,
            'error' => 'InvalidDomain',
            'message' => 'O parâmetro domain deve ser um FQDN válido (ex: ?domain=grid402.online).',
        ];
    }

    return [
        'ok' => true,
        'domain' => $domain,
    ];
}

/**
 * Extrai todos os IPs (A / AAAA / resolved_ips) de um resultado de probe e verifica se algum é privado/reservado.
 *
 * @return string[]
 */
function grid402_domain_tool_collect_probe_ips(array $probe): array {
    $ips = [];
    $candidates = [];

    foreach (['resolved_ips', 'a_records', 'aaaa_records', 'ips'] as $listKey) {
        if (!empty($probe[$listKey]) && is_array($probe[$listKey])) {
            foreach ($probe[$listKey] as $item) {
                if (is_string($item)) {
                    $candidates[] = $item;
                } elseif (is_array($item)) {
                    $candidates[] = (string) ($item['ip'] ?? $item['ipv6'] ?? '');
                }
            }
        }
    }

    if (!empty($probe['ip']) && is_string($probe['ip'])) {
        $candidates[] = $probe['ip'];
    }

    if (!empty($probe['dns']) && is_array($probe['dns'])) {
        foreach (['A', 'AAAA', 'a', 'aaaa'] as $recType) {
            if (!empty($probe['dns'][$recType]) && is_array($probe['dns'][$recType])) {
                foreach ($probe['dns'][$recType] as $rec) {
                    if (is_string($rec)) {
                        $candidates[] = $rec;
                    } elseif (is_array($rec)) {
                        $candidates[] = (string) ($rec['ip'] ?? $rec['ipv6'] ?? '');
                    }
                }
            }
        }
    }

    foreach ($candidates as $ip) {
        $clean = trim($ip);
        if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_IP) !== false && !in_array($clean, $ips, true)) {
            $ips[] = $clean;
        }
    }

    return $ips;
}

/**
 * Resolve apenas registros A e AAAA do domínio para validação pré-cota anti-SSRF.
 *
 * @return array{ips:string[],ipv4:string[],ipv6:string[],dns_error:bool}
 */
function grid402_domain_tool_resolve_ips(string $domain): array {
    $ipv4 = [];
    $ipv6 = [];
    $aFailed = false;
    $aaaaFailed = false;

    $aRecords = @dns_get_record($domain, DNS_A);
    if ($aRecords === false) {
        $aFailed = true;
    } elseif (is_array($aRecords)) {
        foreach ($aRecords as $rec) {
            $ip = trim((string) ($rec['ip'] ?? ''));
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && !in_array($ip, $ipv4, true)) {
                $ipv4[] = $ip;
            }
        }
    }

    // Fallback gethostbynamel para capturar entradas locais (/etc/hosts) caso dns_get_record não retorne A
    if (empty($ipv4)) {
        $hostIps = @gethostbynamel($domain);
        if (is_array($hostIps)) {
            foreach ($hostIps as $ip) {
                $ip = trim((string) $ip);
                if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && !in_array($ip, $ipv4, true)) {
                    $ipv4[] = $ip;
                }
            }
        }
    }

    $aaaaRecords = @dns_get_record($domain, DNS_AAAA);
    if ($aaaaRecords === false) {
        $aaaaFailed = true;
    } elseif (is_array($aaaaRecords)) {
        foreach ($aaaaRecords as $rec) {
            $ip = trim((string) ($rec['ipv6'] ?? ''));
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false && !in_array($ip, $ipv6, true)) {
                $ipv6[] = $ip;
            }
        }
    }

    return [
        'ips' => array_values(array_unique(array_merge($ipv4, $ipv6))),
        'ipv4' => $ipv4,
        'ipv6' => $ipv6,
        'dns_error' => ($aFailed && $aaaaFailed && empty($ipv4) && empty($ipv6)),
    ];
}

/**
 * Executa sondagem real DNS (MX, SPF, DMARC) + TLS/SSL na porta 443 usando apenas IP público já validado.
 *
 * @param array{ips:string[],ipv4:string[],ipv6:string[],dns_error:bool} $ipResolution
 */
function grid402_domain_tool_probe_live(string $domain, array $ipResolution): array {
    $hasA = !empty($ipResolution['ipv4']);
    $hasAAAA = !empty($ipResolution['ipv6']);

    $mxRaw = @dns_get_record($domain, DNS_MX);
    $txtRaw = @dns_get_record($domain, DNS_TXT);
    $dmarcRaw = @dns_get_record('_dmarc.' . $domain, DNS_TXT);

    $dnsFailedCount = 0;
    if ($ipResolution['dns_error']) {
        $dnsFailedCount++;
    }
    if ($mxRaw === false) {
        $dnsFailedCount++;
    }
    if ($txtRaw === false) {
        $dnsFailedCount++;
    }
    if ($dmarcRaw === false) {
        $dnsFailedCount++;
    }

    $hasMx = is_array($mxRaw) && count($mxRaw) > 0;

    $hasSpf = false;
    if (is_array($txtRaw)) {
        foreach ($txtRaw as $rec) {
            $txt = trim((string) ($rec['txt'] ?? ($rec['entries'][0] ?? '')));
            if (stripos($txt, 'v=spf1') === 0) {
                $hasSpf = true;
                break;
            }
        }
    }

    $hasDmarc = false;
    if (is_array($dmarcRaw)) {
        foreach ($dmarcRaw as $rec) {
            $txt = trim((string) ($rec['txt'] ?? ($rec['entries'][0] ?? '')));
            if (stripos($txt, 'v=DMARC1') === 0) {
                $hasDmarc = true;
                break;
            }
        }
    }

    // Handshake SSL na porta 443 usando estritamente o IP público já validado (anti-DNS-rebinding)
    $sslValid = false;
    $sslDaysRemaining = null;
    $sslIssuer = null;
    $sslAttempted = false;
    $sslConnected = false;

    $targetIp = $ipResolution['ipv4'][0] ?? ($ipResolution['ipv6'][0] ?? null);
    if ($targetIp !== null && !grid402_is_private_or_reserved_ip($targetIp)) {
        $sslAttempted = true;
        $connectHost = str_contains($targetIp, ':') ? "[{$targetIp}]" : $targetIp;
        $ctx = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => false,
                'verify_peer_name' => false,
                'SNI_enabled' => true,
                'peer_name' => $domain,
            ],
        ]);
        $errno = 0;
        $errstr = '';
        $client = @stream_socket_client(
            "ssl://{$connectHost}:443",
            $errno,
            $errstr,
            3.0,
            STREAM_CLIENT_CONNECT,
            $ctx
        );
        if ($client) {
            $sslConnected = true;
            $params = stream_context_get_params($client);
            fclose($client);
            $cert = $params['options']['ssl']['peer_certificate'] ?? null;
            if ($cert) {
                $certInfo = @openssl_x509_parse($cert);
                if (is_array($certInfo)) {
                    $validFromTs = (int) ($certInfo['validFrom_time_t'] ?? 0);
                    $validToTs = (int) ($certInfo['validTo_time_t'] ?? 0);
                    $now = time();
                    $isExpired = ($now > $validToTs);
                    $sslValid = (!$isExpired && $now >= $validFromTs);
                    $sslDaysRemaining = max(0, (int) floor(($validToTs - $now) / 86400));
                    $issuerRaw = (string) ($certInfo['issuer']['O'] ?? ($certInfo['issuer']['CN'] ?? 'Unknown'));
                    $sslIssuer = $issuerRaw !== '' ? $issuerRaw : 'Unknown';
                }
            }
        }
    }

    // Fail-closed: só considera indisponibilidade de rede se todas as consultas DNS falharam e SSL não conectou
    $allDnsErrored = ($dnsFailedCount >= 4);
    $unavailable = ($allDnsErrored && (!$sslAttempted || !$sslConnected));

    return [
        'unavailable' => $unavailable,
        'resolved_ips' => $ipResolution['ips'],
        'has_a_record' => $hasA,
        'has_aaaa_record' => $hasAAAA,
        'has_mx' => $hasMx,
        'has_spf' => $hasSpf,
        'has_dmarc' => $hasDmarc,
        'ssl_valid' => $sslValid,
        'ssl_days_remaining' => $sslDaysRemaining,
        'ssl_issuer' => $sslIssuer,
    ];
}

/**
 * Calcula deterministicamente health_score (0..100), verdict e findings a partir do resultado da sondagem.
 *
 * @return array{
 *   health_score:int,
 *   verdict:string,
 *   summary:array<string,mixed>,
 *   findings:array<int,array{severity:string,code:string,message:string}>
 * }
 */
function grid402_tools_domain_evaluate(array $probe): array {
    $sslArr = is_array($probe['ssl'] ?? null) ? $probe['ssl'] : [];
    $certArr = is_array($sslArr['certificate'] ?? null) ? $sslArr['certificate'] : $sslArr;

    $hasA = array_key_exists('has_a_record', $probe)
        ? (bool) $probe['has_a_record']
        : (!empty($probe['a_records']) || !empty($probe['dns']['A']));
    $hasMx = array_key_exists('has_mx', $probe)
        ? (bool) $probe['has_mx']
        : (!empty($probe['mx_records']) || !empty($probe['dns']['MX']));
    $hasSpf = (bool) ($probe['has_spf'] ?? false);
    $hasDmarc = (bool) ($probe['has_dmarc'] ?? false);

    $sslValid = array_key_exists('ssl_valid', $probe)
        ? (bool) $probe['ssl_valid']
        : (bool) ($certArr['is_valid'] ?? false);
    $sslDaysRaw = $probe['ssl_days_remaining'] ?? ($certArr['days_remaining'] ?? null);
    $sslDays = ($sslDaysRaw !== null && $sslDaysRaw !== '') ? max(0, (int) $sslDaysRaw) : null;
    $sslIssuerRaw = $probe['ssl_issuer'] ?? ($certArr['issuer'] ?? null);
    $sslIssuer = ($sslIssuerRaw !== null && trim((string) $sslIssuerRaw) !== '') ? trim((string) $sslIssuerRaw) : null;

    $score = 100;
    $findings = [];

    if (!$hasA) {
        $score -= 25;
        $findings[] = [
            'severity' => 'CRITICAL',
            'code' => 'NO_A_RECORD',
            'message' => 'Registro DNS A ausente; o domínio não resolve para um endereço IPv4 público.',
        ];
    }

    if (!$sslValid) {
        $score -= 30;
        $findings[] = [
            'severity' => 'CRITICAL',
            'code' => 'SSL_INVALID',
            'message' => 'Certificado SSL/TLS ausente, expirado ou inacessível na porta 443.',
        ];
    } elseif ($sslDays !== null && $sslDays <= 30) {
        $score -= 15;
        $findings[] = [
            'severity' => 'WARNING',
            'code' => 'SSL_EXPIRING',
            'message' => "Certificado SSL/TLS expira em {$sslDays} dias; programe a renovação imediata.",
        ];
    }

    if (!$hasMx) {
        $score -= 15;
        $findings[] = [
            'severity' => 'WARNING',
            'code' => 'NO_MX_RECORD',
            'message' => 'Nenhum registro MX encontrado; o domínio não está configurado para receber e-mails.',
        ];
    }

    if (!$hasSpf) {
        $score -= 15;
        $findings[] = [
            'severity' => 'WARNING',
            'code' => 'MISSING_SPF',
            'message' => 'Política SPF (v=spf1) ausente no DNS TXT; risco de rejeição e falhas de entrega.',
        ];
    }

    if (!$hasDmarc) {
        $score -= 15;
        $findings[] = [
            'severity' => 'WARNING',
            'code' => 'MISSING_DMARC',
            'message' => 'Registro DMARC (_dmarc) ausente; risco de spoofing e queda em spam.',
        ];
    }

    $score = max(0, min(100, $score));

    if ($score < 60 || !$sslValid) {
        $verdict = 'CRITICAL';
    } elseif ($score < 90) {
        $verdict = 'ATTENTION';
    } else {
        $verdict = 'HEALTHY';
    }

    return [
        'health_score' => $score,
        'verdict' => $verdict,
        'summary' => [
            'ssl_valid' => $sslValid,
            'ssl_days_remaining' => $sslDays,
            'ssl_issuer' => $sslIssuer,
            'has_a_record' => $hasA,
            'has_mx' => $hasMx,
            'has_spf' => $hasSpf,
            'has_dmarc' => $hasDmarc,
        ],
        'findings' => $findings,
    ];
}

/**
 * Executa o fluxo completo de /api/v1/tools/domain-check em memória e retorna status, headers e payload.
 * Projetado para funcionar tanto via HTTP (index.php) quanto em testes in-process sem chamadas de rede ou exit().
 *
 * @return array{status:int,headers:array<string,string>,payload:?array<string,mixed>}
 */
function grid402_tools_domain_check_execute(
    array $params = [],
    ?string $clientIp = null,
    ?callable $probeOverride = null,
    ?string $method = null
): array {
    $httpMethod = strtoupper(trim((string) ($method ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET'))));
    $baseHeaders = [
        'Content-Type' => 'application/json; charset=utf-8',
        'Cache-Control' => 'no-store',
    ];

    if ($httpMethod === 'OPTIONS') {
        return [
            'status' => 204,
            'headers' => ['Cache-Control' => 'no-store'],
            'payload' => null,
        ];
    }

    if ($httpMethod !== 'GET') {
        return [
            'status' => 405,
            'headers' => array_merge($baseHeaders, ['Allow' => 'GET']),
            'payload' => [
                'ok' => false,
                'code' => 405,
                'error' => 'MethodNotAllowed',
                'message' => 'Use GET em /api/v1/tools/domain-check.',
            ],
        ];
    }

    $rawDomain = (string) ($params['domain'] ?? '');
    $validation = grid402_domain_tool_normalize_and_validate($rawDomain);
    if (empty($validation['ok'])) {
        $errCode = (int) ($validation['code'] ?? 400);
        return [
            'status' => $errCode,
            'headers' => $baseHeaders,
            'payload' => [
                'ok' => false,
                'code' => $errCode,
                'error' => (string) ($validation['error'] ?? 'InvalidDomain'),
                'message' => (string) ($validation['message'] ?? 'Domínio inválido.'),
            ],
        ];
    }

    $domain = (string) $validation['domain'];
    $probeFn = $probeOverride ?? (is_callable($GLOBALS['grid402_tools_domain_probe'] ?? null) ? $GLOBALS['grid402_tools_domain_probe'] : null);

    $preProbe = null;
    $ipResolution = null;

    // Checagem anti-SSRF pré-cota (A e AAAA)
    if ($probeFn !== null) {
        $preProbe = (array) $probeFn($domain);
        if (!empty($preProbe['ssrf_blocked'])) {
            return [
                'status' => 403,
                'headers' => $baseHeaders,
                'payload' => [
                    'ok' => false,
                    'code' => 403,
                    'error' => 'ForbiddenHost',
                    'message' => 'O domínio resolve para endereço IP privado, loopback ou reservado (SSRF bloqueado).',
                ],
            ];
        }
        $probeIps = grid402_domain_tool_collect_probe_ips($preProbe);
        foreach ($probeIps as $resolvedIp) {
            if (grid402_is_private_or_reserved_ip($resolvedIp)) {
                return [
                    'status' => 403,
                    'headers' => $baseHeaders,
                    'payload' => [
                        'ok' => false,
                        'code' => 403,
                        'error' => 'ForbiddenHost',
                        'message' => 'O domínio resolve para endereço IP privado, loopback ou reservado (SSRF bloqueado).',
                    ],
                ];
            }
        }
    } else {
        $ipResolution = grid402_domain_tool_resolve_ips($domain);
        foreach ($ipResolution['ips'] as $resolvedIp) {
            if (grid402_is_private_or_reserved_ip($resolvedIp)) {
                return [
                    'status' => 403,
                    'headers' => $baseHeaders,
                    'payload' => [
                        'ok' => false,
                        'code' => 403,
                        'error' => 'ForbiddenHost',
                        'message' => 'O domínio resolve para endereço IP privado, loopback ou reservado (SSRF bloqueado).',
                    ],
                ];
            }
        }
    }

    // Verifica cota antes de sondar (sem consumir ainda para não debitar em falha 503)
    $dailyLimit = max(1, (int) grid402_env('GRID402_TOOLS_DOMAIN_DAILY_LIMIT', '3'));
    $resolvedClientIp = $clientIp ?? (function_exists('grid402_get_trusted_client_ip')
        ? grid402_get_trusted_client_ip()
        : (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));

    $ratePre = grid402_tools_rate_limit_check('domain_check', $resolvedClientIp, $dailyLimit, false);
    if (empty($ratePre['allowed'])) {
        $retryAfter = (int) ($ratePre['retry_after'] ?? 3600);
        return [
            'status' => 429,
            'headers' => array_merge($baseHeaders, ['Retry-After' => (string) $retryAfter]),
            'payload' => [
                'ok' => false,
                'code' => 429,
                'error' => 'DailyLimitExceeded',
                'message' => "Limite gratuito de {$dailyLimit} diagnósticos de domínio por dia atingido. Ative o Starter Pass via Pix (R$ 12 = 133 auditorias completas) ou Stripe USD (\$5 = 333 auditorias).",
                'quota_remaining_today' => 0,
                'quota_limit_per_day' => $dailyLimit,
                'upgrade_urls' => [
                    'pix_micro' => '/pass?tier=micro&method=pix',
                    'pix_starter' => '/pass?tier=starter&method=pix',
                    'stripe_usd' => '/pass?tier=starter_usd&lang=en',
                    'api_endpoint' => '/api/v1/domain-audit',
                ],
            ],
        ];
    }

    // Executa sondagem real ou usa resultado injetado
    $probe = $preProbe !== null
        ? $preProbe
        : grid402_domain_tool_probe_live($domain, $ipResolution ?? ['ips' => [], 'ipv4' => [], 'ipv6' => [], 'dns_error' => true]);

    $bothUnavailable = !empty($probe['unavailable'])
        || (!empty($probe['dns_unavailable']) && !empty($probe['ssl_unavailable']));

    if ($bothUnavailable) {
        return [
            'status' => 503,
            'headers' => $baseHeaders,
            'payload' => [
                'ok' => false,
                'code' => 503,
                'error' => 'UpstreamUnavailable',
                'message' => 'Falha temporária de conectividade DNS/TLS com o domínio de destino. Nenhum crédito da sua cota diária foi consumido.',
            ],
        ];
    }

    // Consome 1 unidade de cota apenas após confirmação de execução válida
    $rate = grid402_tools_rate_limit_check('domain_check', $resolvedClientIp, $dailyLimit, true);
    if (empty($rate['allowed'])) {
        $retryAfter = (int) ($rate['retry_after'] ?? 3600);
        return [
            'status' => 429,
            'headers' => array_merge($baseHeaders, ['Retry-After' => (string) $retryAfter]),
            'payload' => [
                'ok' => false,
                'code' => 429,
                'error' => 'DailyLimitExceeded',
                'message' => "Limite gratuito de {$dailyLimit} diagnósticos de domínio por dia atingido. Ative o Starter Pass via Pix (R$ 12 = 133 auditorias completas) ou Stripe USD (\$5 = 333 auditorias).",
                'quota_remaining_today' => 0,
                'quota_limit_per_day' => $dailyLimit,
                'upgrade_urls' => [
                    'pix_micro' => '/pass?tier=micro&method=pix',
                    'pix_starter' => '/pass?tier=starter&method=pix',
                    'stripe_usd' => '/pass?tier=starter_usd&lang=en',
                    'api_endpoint' => '/api/v1/domain-audit',
                ],
            ],
        ];
    }

    $evaluation = grid402_tools_domain_evaluate($probe);

    return [
        'status' => 200,
        'headers' => $baseHeaders,
        'payload' => [
            'ok' => true,
            'domain' => $domain,
            'health_score' => $evaluation['health_score'],
            'verdict' => $evaluation['verdict'],
            'summary' => $evaluation['summary'],
            'findings' => $evaluation['findings'],
            'locked_insights' => [
                'bgp_asn_routing',
                'full_dns_zone_records',
                'spf_dmarc_raw_policies',
                'ecdsa_oracle_proof',
            ],
            'quota_remaining_today' => (int) $rate['remaining'],
            'quota_limit_per_day' => (int) $rate['limit'],
            'upgrade_cta' => [
                'pix_starter_url' => '/pass?tier=starter&method=pix',
                'pix_micro_url' => '/pass?tier=micro&method=pix',
                'stripe_usd_url' => '/pass?tier=starter_usd&lang=en',
                'full_api_endpoint' => '/api/v1/domain-audit',
                'credits_per_full_audit' => 3,
            ],
        ],
    ];
}

/**
 * Handler HTTP para /api/v1/tools/domain-check (usado pelo roteador em index.php).
 */
function grid402_handle_tools_domain_check(): void {
    if (function_exists('grid402_emit_api_cors_headers')) {
        grid402_emit_api_cors_headers();
    } else {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Payment, x-payment, X-Session-Pass, Idempotency-Key, X-Request-Id');
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    $result = grid402_tools_domain_check_execute($_GET);
    http_response_code((int) $result['status']);
    foreach ($result['headers'] as $hdrName => $hdrVal) {
        header($hdrName . ': ' . $hdrVal);
    }

    if ($result['payload'] !== null) {
        echo json_encode($result['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}
