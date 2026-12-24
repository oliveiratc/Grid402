# pass-web3-checkout Specification

## Purpose

TBD - created by archiving change pass-web3-gasless-and-solana-1click. Update Purpose after archive.

## Requirements

### Requirement: EVM Gasless Checkout via EIP-3009 on `/pass`
The `/pass` checkout UI SHALL support gasless USDC Session Pass purchases and top-ups on Base, Polygon, and Arbitrum using `eth_signTypedData_v4` (EIP-3009 `TransferWithAuthorization`) submitted via `PAYMENT-SIGNATURE` to `POST /api/v1/pass`.

#### Scenario: Gasless purchase succeeds on Base, Polygon, or Arbitrum
- **WHEN** a user selects `base`, `polygon`, or `arbitrum`, accepts the clickwrap consent, and signs the EIP-3009 `TransferWithAuthorization` typed data in their EVM wallet
- **THEN** `/pass` sends the Base64-encoded x402 v2 payload in `PAYMENT-SIGNATURE` to `POST /api/v1/pass` and displays the issued or topped-up `pass_g402_...` token upon `HTTP 200`

#### Scenario: Automatic fallback to direct on-chain transfer
- **WHEN** the user selects `ethereum` or `optimism`, OR the wallet/facilitator fails gasless settlement without explicit user cancellation (`code !== 4001`)
- **THEN** `/pass` falls back to `eth_sendTransaction` (ERC-20 `transfer`) and polls `POST /api/v1/pass-emitir` for confirmation

#### Scenario: User explicitly cancels signature in wallet
- **WHEN** the user rejects the EIP-712 signature prompt (`error.code === 4001`)
- **THEN** `/pass` aborts the checkout cleanly and does NOT trigger a fallback `eth_sendTransaction` prompt

### Requirement: Backend `topup_token` Support on `POST /api/v1/pass`
`POST /api/v1/pass` SHALL accept an optional `topup_token` parameter to credit an existing active Session Pass when paid via x402 gasless settlement.

#### Scenario: Gasless top-up credits existing Session Pass
- **WHEN** `POST /api/v1/pass` receives a valid x402 payment together with a valid `topup_token`
- **THEN** the existing Session Pass receives the purchased credits without issuing a duplicate token

### Requirement: Solana 1-Click Checkout and Backend RPC Context Proxy
The platform SHALL provide `GET /api/v1/pass/solana-context` for safe browser-side Solana transaction assembly and `/pass` SHALL support 1-click SPL USDC transfer via Phantom/Solflare.

#### Scenario: Solana context proxy validates owner and returns blockhash and ATAs
- **WHEN** `GET /api/v1/pass/solana-context?owner=<valid_base58_pubkey>` is requested
- **THEN** the server returns `HTTP 200` with `blockhash`, `lastValidBlockHeight`, `mint`, `sender_ata`, and `recipient_ata` without exposing RPC secrets

#### Scenario: Solana context proxy rejects invalid owner
- **WHEN** `GET /api/v1/pass/solana-context` is called with a missing or invalid Base58 `owner`
- **THEN** the server returns `HTTP 400` with `InvalidSolanaAddress`

#### Scenario: Solana 1-Click sends SPL transfer and polls `/api/v1/pass-emitir`
- **WHEN** a user selects `solana`, accepts the clickwrap consent, and approves `signAndSendTransaction` in Phantom or Solflare
- **THEN** `/pass` submits the returned Base58 signature to `POST /api/v1/pass-emitir` with `chain: "solana"` and displays the issued Session Pass
