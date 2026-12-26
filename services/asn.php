<?php
/**
 * Grid402 - Micro-serviço de ASN e Inteligência de Roteamento BGP (/api/v1/asn)
 * Fontes oficiais abertas: RIPE Stat Data API (primária) e RIR RDAP (fallback).
 * Sem ipapi.co e sem fallback sintético hardcoded.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/../config.php';

/**
 * Executa HTTP GET para RIPE Stat / RIR RDAP com suporte a transporte mockado para testes.
 *
 * @return array{ok:bool,status:int,body:string,error:?string}
 */
function grid402_asn_http_get(string $url, int $timeoutSec = 4): array {
    $transport = $GLOBALS['grid402_asn_http_transport'] ?? null;
    if (is_callable($transport)) {
        return $transport($url, $timeoutSec);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_USERAGENT => 'Grid402-ASN/2.0 (+https://grid402.online)',
        CURLOPT_SSL_VERIFYPEER => defined('GRID402_SSL_VERIFY') ? (bool) GRID402_SSL_VERIFY : true,
        CURLOPT_SSL_VERIFYHOST => (defined('GRID402_SSL_VERIFY') && !GRID402_SSL_VERIFY) ? 0 : 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        'ok' => ($httpCode === 200 && is_string($raw) && $raw !== ''),
        'status' => $httpCode,
        'body' => is_string($raw) ? $raw : '',
        'error' => $err !== '' ? $err : ($httpCode !== 200 ? "HTTP {$httpCode}" : null),
    ];
}

function grid402_service_asn(?string $ip = null): array {
    $ip = trim((string) $ip);
    if ($ip === '') {
        $ip = function_exists('grid402_get_trusted_client_ip')
            ? grid402_get_trusted_client_ip()
            : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return [
            'success' => false,
            'error' => 'InvalidIP',
            'message' => 'O parâmetro ip deve ser um endereço IPv4 ou IPv6 válido.',
            'code' => 400,
        ];
    }

    // Proteção contra SSRF e IPs privados/reservados/loopback
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return [
            'success' => false,
            'error' => 'ForbiddenIP',
            'message' => 'Consultas de ASN não são permitidas para endereços IP privados, locais ou reservados.',
            'code' => 403,
        ];
    }

    $asnFormatted = null;
    $prefix = null;
    $org = null;
    $countryCode = null;
    $rir = null;
    $sourceUsed = null;

    // 1. Primária oficial: RIPE Stat (network-info + as-overview + rir)
    $netInfoResp = grid402_asn_http_get('https://stat.ripe.net/data/network-info/data.json?resource=' . rawurlencode($ip), 4);
    if (!empty($netInfoResp['ok'])) {
        $netJson = @json_decode((string) $netInfoResp['body'], true);
        $asns = is_array($netJson['data']['asns'] ?? null) ? $netJson['data']['asns'] : [];
        $prefixRaw = trim((string) ($netJson['data']['prefix'] ?? ''));
        if (!empty($asns)) {
            $asnNum = preg_replace('/[^0-9]/', '', (string) $asns[0]);
            if ($asnNum !== '') {
                $asnFormatted = 'AS' . $asnNum;
                $prefix = $prefixRaw !== '' ? $prefixRaw : null;
                $sourceUsed = 'RIPE Stat API (stat.ripe.net)';

                // Enriquece titular do AS e RIR sem falhar se dados secundários estiverem ausentes
                $asOvResp = grid402_asn_http_get('https://stat.ripe.net/data/as-overview/data.json?resource=' . rawurlencode($asnFormatted), 3);
                if (!empty($asOvResp['ok'])) {
                    $asOvJson = @json_decode((string) $asOvResp['body'], true);
                    $holder = trim((string) ($asOvJson['data']['holder'] ?? ''));
                    if ($holder !== '') {
                        $org = $holder;
                    }
                }
                $rirResp = grid402_asn_http_get('https://stat.ripe.net/data/rir/data.json?resource=' . rawurlencode($ip), 3);
                if (!empty($rirResp['ok'])) {
                    $rirJson = @json_decode((string) $rirResp['body'], true);
                    $rirs = is_array($rirJson['data']['rirs'] ?? null) ? $rirJson['data']['rirs'] : [];
                    if (!empty($rirs[0]) && is_array($rirs[0])) {
                        $cc = strtoupper(trim((string) ($rirs[0]['country'] ?? '')));
                        if (preg_match('/^[A-Z]{2}$/', $cc)) {
                            $countryCode = $cc;
                        }
                        $rir = strtoupper(trim((string) ($rirs[0]['rir'] ?? ''))) ?: null;
                    }
                }
            }
        }
    }

    // 2. Fallback oficial: RIR RDAP (rdap.org / rdap.db.ripe.net)
    if ($asnFormatted === null && $org === null) {
        $rdapResp = grid402_asn_http_get('https://rdap.db.ripe.net/ip/' . rawurlencode($ip), 4);
        if (empty($rdapResp['ok'])) {
            $rdapResp = grid402_asn_http_get('https://rdap.org/ip/' . rawurlencode($ip), 4);
        }
        if (!empty($rdapResp['ok'])) {
            $rdap = @json_decode((string) $rdapResp['body'], true);
            if (is_array($rdap)) {
                $name = trim((string) ($rdap['name'] ?? ''));
                $handle = trim((string) ($rdap['handle'] ?? ''));
                $cc = strtoupper(trim((string) ($rdap['country'] ?? '')));
                $cidr0 = is_array($rdap['cidr0_cidrs'] ?? null) ? ($rdap['cidr0_cidrs'][0] ?? null) : null;
                if (is_array($cidr0) && !empty($cidr0['v4prefix']) && isset($cidr0['length'])) {
                    $prefix = $cidr0['v4prefix'] . '/' . $cidr0['length'];
                } elseif (is_array($cidr0) && !empty($cidr0['v6prefix']) && isset($cidr0['length'])) {
                    $prefix = $cidr0['v6prefix'] . '/' . $cidr0['length'];
                } elseif ($handle !== '') {
                    $prefix = $handle;
                }
                if ($name !== '' || $prefix !== null) {
                    $org = $name !== '' ? $name : 'RIR Allocated Network';
                    $asnFormatted = !empty($rdap['arin_originas0_originautnums'][0])
                        ? ('AS' . preg_replace('/[^0-9]/', '', (string) $rdap['arin_originas0_originautnums'][0]))
                        : 'UNANNOUNCED';
                    if (preg_match('/^[A-Z]{2}$/', $cc)) {
                        $countryCode = $cc;
                    }
                    $sourceUsed = 'RIR RDAP Registry (RFC 7483)';
                }
            }
        }
    }

    // Fail-closed: nunca retorna dados sintéticos hardcoded (ex: Cloudflare / AS13335 / São Paulo)
    if ($asnFormatted === null && $org === null) {
        return [
            'success' => false,
            'service' => 'asn',
            'ip' => $ip,
            'error' => 'UpstreamUnavailable',
            'message' => 'RIPE Stat and RIR RDAP routing registries are temporarily unavailable. No synthetic data generated and no fee charged.',
            'code' => 503,
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    $ptr = !is_callable($GLOBALS['grid402_asn_http_transport'] ?? null) ? @gethostbyaddr($ip) : false;

    return [
        'success' => true,
        'service' => 'asn',
        'ip' => $ip,
        'ip_version' => str_contains($ip, ':') ? 'IPv6' : 'IPv4',
        'asn' => $asnFormatted,
        'prefix' => $prefix,
        'org' => $org ?? $asnFormatted,
        'rir' => $rir,
        'country_code' => $countryCode,
        'reverse_dns' => (is_string($ptr) && $ptr !== '' && $ptr !== $ip) ? $ptr : null,
        'source' => $sourceUsed ?? 'RIPE Stat / RIR RDAP',
        'source_category' => 'official_open_data',
        'legal_license' => 'Open Internet Routing Telemetry (IETF RFC 4271 BGP / RIR RDAP RFC 7483)',
        'data_protection_compliance' => 'Network-level ASN/CIDR routing metadata only — No third-party GeoIP subscriber lookup',
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ];
}
