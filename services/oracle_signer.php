<?php
/**
 * Grid402 // Servico de Assinatura Criptografica de Oraculo (Proof of Data)
 * 
 * Atribui autenticidade e garantia matematica de integridade as respostas tecnicas do Grid402
 * utilizando ECDSA sobre a curva secp256k1 no formato OpenSSL DER (secp256k1-sha256, nao ecrecover/EIP-191 nativo de smart contract).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    http_response_code(403);
    die('Acesso direto proibido.');
}

// Chaves determinísticas padrão para testes locais e desenvolvimento
if (!defined('GRID402_DEFAULT_ORACLE_PUBKEY')) {
    define('GRID402_DEFAULT_ORACLE_PUBKEY', "-----BEGIN PUBLIC KEY-----\nMFYwEAYHKoZIzj0CAQYFK4EEAAoDQgAEZh7FI41OltM2/P7miW0L/D0OE6FzEQRk\n2YJoMPEXO/mKiZ6oSi5l9MCIvS/W7IoIpe3z1EV9rYVEsADOgHHkJw==\n-----END PUBLIC KEY-----");
}

if (!defined('GRID402_DEFAULT_ORACLE_PRIVKEY')) {
    define('GRID402_DEFAULT_ORACLE_PRIVKEY', "-----BEGIN PRIVATE KEY-----\nMIGEAgEAMBAGByqGSM49AgEGBSuBBAAKBG0wawIBAQQgbx7yBcDIEAJOTpIxrSji\nFuMG+zevhna+MX1NMJ1+yZ+hRANCAARmHsUjjU6W0zb8/uaJbQv8PQ4ToXMRBGTZ\ngmgw8Rc7+YqJnqhKLmX0wIi9L9bsigil7fPURX2thUSwAM6AceQn\n-----END PRIVATE KEY-----");
}

/**
 * Normaliza recursivamente o array para canonização determinística
 */
function grid402_canonicalize_payload(array $data): array {
    $exclude = ['_oracle_proof', 'sandbox_info', '_x402_settlement'];
    $clean = [];
    foreach ($data as $key => $val) {
        if (in_array($key, $exclude, true)) {
            continue;
        }
        if (is_array($val)) {
            $clean[$key] = grid402_canonicalize_payload($val);
        } else {
            $clean[$key] = $val;
        }
    }
    if (!empty($clean) && array_keys($clean) !== range(0, count($clean) - 1)) {
        ksort($clean);
    }
    return $clean;
}

/**
 * Serializa os dados em JSON canônico determinístico
 */
function grid402_canonical_json(array $data): string {
    $clean = grid402_canonicalize_payload($data);
    return (string) json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * Calcula o hash SHA-256 do payload canônico
 */
function grid402_compute_data_hash(array $data): string {
    $json = grid402_canonical_json($data);
    return '0x' . hash('sha256', $json);
}

/**
 * Extrai e normaliza o binding criptográfico de liquidação on-chain / x402
 * a partir do array de validação, rejeitando sandbox, Session Pass, RapidAPI
 * e payloads brutos não liquidados.
 *
 * @param array<string, mixed> $validation
 * @return array{settlement_tx: string, settlement_network: string, settlement_caip2: string}|null
 */
function grid402_extract_settlement_binding(array $validation, ?string $fallbackTx = null): ?array {
    if (!empty($validation['sandbox']) || !empty($validation['session_pass'])) {
        return null;
    }

    $source = strtolower(trim((string) ($validation['source'] ?? '')));
    if (in_array($source, ['sandbox', 'mcp_sandbox', 'facilitator_verify_only', 'pass', 'rapidapi'], true)) {
        return null;
    }

    $rawTx = trim((string) ($validation['settlement_tx'] ?? $fallbackTx ?? ''));
    if ($rawTx === '') {
        return null;
    }

    $normalizedTx = '';
    $prefixNet = '';
    $isSolana = false;

    if (preg_match('/^(?:([a-z0-9_:-]+):)?(0x[a-f0-9]{64})$/i', $rawTx, $m) === 1) {
        $prefixNet = strtolower(trim((string) ($m[1] ?? '')));
        $normalizedTx = strtolower($m[2]);
    } else {
        $solCandidate = $rawTx;
        if (preg_match('/^(solana(?::[A-Za-z0-9]+)?|sol):(.+)$/i', $rawTx, $sm) === 1) {
            $prefixNet = strtolower(trim($sm[1]));
            $solCandidate = trim($sm[2]);
        }
        // Assinatura Solana em Base58 e estritamente case-sensitive
        if (preg_match('/^[1-9A-HJ-NP-Za-km-z]{64,96}$/', $solCandidate) === 1) {
            $normalizedTx = $solCandidate;
            $isSolana = true;
        } else {
            return null;
        }
    }

    $rawNet = trim((string) ($validation['network'] ?? ''));
    if ($rawNet === '' && $prefixNet !== '') {
        $rawNet = $prefixNet;
    }

    $slug = '';
    if ($rawNet !== '' && function_exists('grid402_normalize_network_slug')) {
        $resolved = grid402_normalize_network_slug($rawNet);
        if (is_string($resolved) && $resolved !== '') {
            $slug = $resolved;
        }
    }

    if ($slug === '' && $rawNet !== '') {
        $netLower = strtolower($rawNet);
        if (str_starts_with($netLower, 'solana')) {
            $slug = 'solana';
        } else {
            $slugMap = [
                'base' => 'base',
                'base-mainnet' => 'base',
                'eip155:8453' => 'base',
                '8453' => 'base',
                'arbitrum' => 'arbitrum',
                'arb' => 'arbitrum',
                'arbitrum-one' => 'arbitrum',
                'arb1' => 'arbitrum',
                'eip155:42161' => 'arbitrum',
                '42161' => 'arbitrum',
                'polygon' => 'polygon',
                'matic' => 'polygon',
                'polygon-pos' => 'polygon',
                'eip155:137' => 'polygon',
                '137' => 'polygon',
                'optimism' => 'optimism',
                'op' => 'optimism',
                'op-mainnet' => 'optimism',
                'eip155:10' => 'optimism',
                '10' => 'optimism',
                'ethereum' => 'ethereum',
                'eth' => 'ethereum',
                'mainnet' => 'ethereum',
                'eip155:1' => 'ethereum',
                '1' => 'ethereum',
                'incentiv' => 'incentiv',
                'eip155:24101' => 'incentiv',
                '24101' => 'incentiv',
                'sol' => 'solana',
            ];
            $slug = $slugMap[$netLower] ?? '';
        }
    }

    if ($slug === '') {
        $slug = $isSolana ? 'solana' : 'base';
    }

    $caip2 = '';
    if (function_exists('grid402_supported_networks')) {
        $nets = grid402_supported_networks();
        if (!empty($nets[$slug]['caip2'])) {
            $caip2 = (string) $nets[$slug]['caip2'];
        }
    }
    if ($caip2 === '') {
        $caip2Map = [
            'base' => 'eip155:8453',
            'arbitrum' => 'eip155:42161',
            'polygon' => 'eip155:137',
            'optimism' => 'eip155:10',
            'ethereum' => 'eip155:1',
            'incentiv' => 'eip155:24101',
            'solana' => 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp',
        ];
        $caip2 = $caip2Map[$slug] ?? '';
    }

    return [
        'settlement_tx' => $normalizedTx,
        'settlement_network' => $slug,
        'settlement_caip2' => $caip2,
    ];
}

/**
 * Assina o payload e anexa o bloco _oracle_proof
 */
function grid402_sign_data(array &$data, bool $isSandbox = false): void {
    if (isset($data['error']) || isset($data['payment_required']) || (isset($data['code']) && $data['code'] !== 200)) {
        return;
    }

    $timestamp = time();
    $dataHash = grid402_compute_data_hash($data);
    $messageToSign = $dataHash . ':' . $timestamp . ':' . ($isSandbox ? 'sandbox' : 'mainnet');

    $envPrivKey = (string) (getenv('GRID402_ORACLE_PRIVATE_KEY') ?: (defined('GRID402_ORACLE_PRIVATE_KEY') ? GRID402_ORACLE_PRIVATE_KEY : ''));
    if ($envPrivKey === '') {
        // Em ambiente de teste/sandbox local, permite fallback estritamente controlado
        $isLocalDev = (defined('GRID402_ENV') && GRID402_ENV === 'development') || (defined('GRID402_TESTING') && GRID402_TESTING);
        if ($isLocalDev || $isSandbox) {
            $privKeyPem = GRID402_DEFAULT_ORACLE_PRIVKEY;
        } else {
            // Em produção sem chave configurada, não assina com chave padrão vazando autenticidade forjada
            return;
        }
    } else {
        $privKeyPem = $envPrivKey;
    }
    // .env guarda PEMs em linha unica com \n literal (parser nao suporta multilinha)
    $privKeyPem = (string) str_replace('\\n', "\n", $privKeyPem);
    $oracleWallet = defined('GRID402_ORACLE_WALLET') ? GRID402_ORACLE_WALLET : '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90';

    $signatureHex = '';
    $pkey = openssl_pkey_get_private($privKeyPem);
    if ($pkey) {
        $sigBinary = '';
        if (openssl_sign($messageToSign, $sigBinary, $pkey, OPENSSL_ALGO_SHA256)) {
            $signatureHex = '0x' . bin2hex($sigBinary);
        }
    }

    if ($signatureHex === '') {
        return;
    }

    $data['_oracle_proof'] = [
        'oracle_address' => strtolower($oracleWallet),
        'timestamp' => $timestamp,
        'data_hash' => $dataHash,
        'signature' => $signatureHex,
        'algorithm' => 'secp256k1-sha256',
        'sandbox' => $isSandbox
    ];
}

/**
 * Valida a prova de oráculo diretamente no PHP
 */
function grid402_verify_oracle_proof(array $data, ?string $pubKeyPem = null): array {
    if (empty($data['_oracle_proof']) || !is_array($data['_oracle_proof'])) {
        return ['valid' => false, 'error' => 'MissingProofBlock'];
    }

    $proof = $data['_oracle_proof'];
    $declaredAddress = strtolower(trim((string) ($proof['oracle_address'] ?? '')));
    $expectedAddress = defined('GRID402_ORACLE_WALLET') ? strtolower(trim((string) GRID402_ORACLE_WALLET)) : '';
    if ($expectedAddress !== '' && $declaredAddress === '') {
        return [
            'valid' => false,
            'error' => 'OracleAddressMissing',
            'expected_address' => $expectedAddress,
        ];
    }
    if ($expectedAddress !== '' && $declaredAddress !== $expectedAddress) {
        return [
            'valid' => false,
            'error' => 'OracleAddressMismatch',
            'expected_address' => $expectedAddress,
            'received_address' => $declaredAddress
        ];
    }

    $dataHash = grid402_compute_data_hash($data);

    if (($proof['data_hash'] ?? '') !== $dataHash) {
        return [
            'valid' => false,
            'error' => 'DataHashMismatch',
            'expected_hash' => $dataHash,
            'received_hash' => $proof['data_hash'] ?? null
        ];
    }

    $timestamp = (int)($proof['timestamp'] ?? 0);
    $isSandbox = !empty($proof['sandbox']);
    $messageToSign = $dataHash . ':' . $timestamp . ':' . ($isSandbox ? 'sandbox' : 'mainnet');

    $sigHex = (string)($proof['signature'] ?? '');
    if (str_starts_with($sigHex, '0x')) {
        $sigHex = substr($sigHex, 2);
    }
    $sigBinary = hex2bin($sigHex);
    if ($sigBinary === false) {
        return ['valid' => false, 'error' => 'InvalidSignatureHex'];
    }

    $pubKey = $pubKeyPem ?: ((defined('GRID402_ORACLE_PUBLIC_KEY') && GRID402_ORACLE_PUBLIC_KEY !== '') ? GRID402_ORACLE_PUBLIC_KEY : (getenv('GRID402_ORACLE_PUBLIC_KEY') ?: ''));
    if ($pubKey === '') {
        // Deriva dinamicamente da chave privada do oráculo se disponível
        $privKeyForDerive = (string) (getenv('GRID402_ORACLE_PRIVATE_KEY') ?: (defined('GRID402_ORACLE_PRIVATE_KEY') ? GRID402_ORACLE_PRIVATE_KEY : ''));
        if ($privKeyForDerive !== '') {
            $pkRes = openssl_pkey_get_private(str_replace('\\n', "\n", $privKeyForDerive));
            if ($pkRes) {
                $details = openssl_pkey_get_details($pkRes);
                if (!empty($details['key'])) {
                    $pubKey = $details['key'];
                }
            }
        }
    }
    if ($pubKey === '') {
        $isLocalDev = (defined('GRID402_ENV') && GRID402_ENV === 'development') || (defined('GRID402_TESTING') && GRID402_TESTING);
        if ($isLocalDev || $isSandbox) {
            $pubKey = GRID402_DEFAULT_ORACLE_PUBKEY;
        } else {
            return ['valid' => false, 'error' => 'OraclePublicKeyNotConfigured'];
        }
    }
    $pubKey = (string) str_replace('\\n', "\n", (string) $pubKey);
    $res = openssl_verify($messageToSign, $sigBinary, $pubKey, OPENSSL_ALGO_SHA256);

    if ($res !== 1) {
        return ['valid' => false, 'error' => 'InvalidSignature'];
    }

    $response = [
        'valid' => true,
        'oracle_address' => $proof['oracle_address'] ?? null,
        'timestamp' => $timestamp,
        'sandbox' => $isSandbox,
        'settlement_bound' => false,
    ];

    if (
        isset($data['_billing'])
        && is_array($data['_billing'])
        && isset($data['_billing']['settlement_tx'])
        && is_string($data['_billing']['settlement_tx'])
        && trim($data['_billing']['settlement_tx']) !== ''
    ) {
        $response['settlement_bound'] = true;
        $response['settlement_tx'] = trim($data['_billing']['settlement_tx']);
        if (
            isset($data['_billing']['settlement_network'])
            && is_string($data['_billing']['settlement_network'])
            && trim($data['_billing']['settlement_network']) !== ''
        ) {
            $response['settlement_network'] = trim($data['_billing']['settlement_network']);
        }
        if (
            isset($data['_billing']['settlement_caip2'])
            && is_string($data['_billing']['settlement_caip2'])
            && trim($data['_billing']['settlement_caip2']) !== ''
        ) {
            $response['settlement_caip2'] = trim($data['_billing']['settlement_caip2']);
        }
    }

    return $response;
}

