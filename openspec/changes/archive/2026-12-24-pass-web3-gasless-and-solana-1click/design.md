# Design Técnico: Web3 Gasless e Solana 1-Click (`/pass`)

## 1. EVM Gasless (EIP-3009 `TransferWithAuthorization`)
- **Redes habilitadas na UI**: `base` (`eip155:8453`, `USD Coin` v2), `polygon` (`eip155:137`, `USD Coin` v2) e `arbitrum` (`eip155:42161`, `USD Coin` v2).
- **Assinatura EIP-712 no browser**:
  - `domain`: `{ name: 'USD Coin', version: '2', chainId: <int>, verifyingContract: cfg.usdc_contract }`
  - `types`: `TransferWithAuthorization` (`from`, `to`, `value`, `validAfter`, `validBefore`, `nonce`)
  - `message`: `from = accounts[0]`, `to = cfg.recipient`, `value = String(amountRaw)`, `validAfter = String(now - 60)`, `validBefore = String(now + 900)`, `nonce = '0x' + 32 random bytes`.
- **Submissão x402 v2**:
  - Monta objeto `{ x402Version: 2, accepted: { scheme: 'exact', network: cfg.caip2, asset: cfg.usdc_contract, payTo: cfg.recipient, amount: String(amountRaw), maxTimeoutSeconds: 900, extra: { name: 'USD Coin', version: '2' } }, payload: { signature, authorization: message } }`, codifica em Base64 e envia para `POST /api/v1/pass` no header `PAYMENT-SIGNATURE` (e `topup_token` opcional no corpo JSON).
- **Fallback**:
  - Se `selectedPassChain` não for `base|polygon|arbitrum` (ex.: `ethereum`, `optimism`), executa direto `eth_sendTransaction`.
  - Se `eth_signTypedData_v4` não for suportado ou `POST /api/v1/pass` falhar (e não for cancelamento `4001` do usuário), exibe status claro e cai automaticamente para `eth_sendTransaction` + polling `/api/v1/pass-emitir`.

## 2. Solana 1-Click (Phantom / Solflare)
- **Carregamento sob demanda**: script `@solana/web3.js` (`1.95.8` IIFE) carregado dinamicamente de `https://cdn.jsdelivr.net/npm/@solana/web3.js@1.95.8/lib/index.iife.min.js` apenas quando o usuário clicar em pagar com Solana (sem impactar o carregamento inicial de `/pass`).
- **Backend Proxy `GET /api/v1/pass/solana-context?owner=<base58>`**:
  - Valida `owner` via `grid402_is_valid_solana_signature` / regex Base58 (`^[1-9A-HJ-NP-Za-km-z]{32,44}$`).
  - Consulta os RPCs Solana configurados no servidor (`grid402_solana_rpc_urls()` ou `GRID402_SOLANA_RPC_URL` + `https://api.mainnet-beta.solana.com`):
    - `getLatestBlockhash` (`commitment: finalized`)
    - `getTokenAccountsByOwner` para `owner` com `mint = GRID402_SOLANA_USDC_MINT` (retorna a conta SPL de maior saldo ou primeira disponível)
    - `getTokenAccountsByOwner` para `GRID402_SOLANA_WALLET_ADDRESS` com `mint = GRID402_SOLANA_USDC_MINT` (retorna `recipient_ata` se existir).
- **Transação no browser**:
  - Monta instrução `Transfer` (índice `3` do `TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA` com `amount` u64 little-endian) usando `sender_ata` -> `recipient_ata` e `owner` como signer.
  - Chama `provider.signAndSendTransaction(tx)` na carteira Solana (`window.phantom?.solana || window.solflare || window.solana`).
  - Captura `{ signature }`, preenche `#pass-mc-tx-input` e faz polling em `POST /api/v1/pass-emitir` (`chain: 'solana'`).

## 3. Suporte a `topup_token` em `POST /api/v1/pass`
- Quando `POST /api/v1/pass` receber `topup_token` (via body JSON ou query `?topup_token=`), repassa para `grid402_issue_session_pass($passTxRef, $rawUnitsPaid, false, null, $topupToken)` (validando antes com `grid402_pass_verify_token_format` / `grid402_get_session_pass_status`).
