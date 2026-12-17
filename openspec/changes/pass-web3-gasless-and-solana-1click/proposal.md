# Proposta: Web3 Gasless (EIP-3009) e Solana 1-Click no Checkout `/pass`

## Resumo
Habilitar pagamento **Web3 Gasless** (via `eth_signTypedData_v4` EIP-3009 e `POST /api/v1/pass`) para Base, Polygon e Arbitrum diretamente na UI `/pass` com fallback automático para transferência on-chain (`eth_sendTransaction`), e adicionar **Solana 1-Click** (Phantom/Solflare) com `@solana/web3.js` via jsDelivr e endpoint proxy `/api/v1/pass/solana-context` no backend.

## Motivação
1. Usuários com USDC sem ETH/POL em L2 EVM não conseguiam concluir a compra na UI `/pass`, apesar de o backend já liquidar x402 v2 gasless.
2. Usuários Solana precisavam copiar o endereço manualmente e colar a assinatura Base58 fora da página.

## Escopo
- `public_html/.htaccess`: roteamento de `api/v1/pass/solana-context` (e `solana-send` se necessário, ou `signAndSendTransaction` direto via carteira + fallback RPC no backend).
- `public_html/index.php`:
  - Handler gratuito `GET /api/v1/pass/solana-context` retornando `blockhash`, `lastValidBlockHeight`, `sender_ata`, `recipient_ata`, `ata_exists` e `mint`.
  - Suporte a `topup_token` em `POST /api/v1/pass` quando informado pelo checkout gasless.
- `public_html/pass.php`:
  - Fluxo EVM Gasless EIP-3009 (`eth_signTypedData_v4`) para `base`, `polygon` e `arbitrum`, com fallback para `eth_sendTransaction`.
  - Fluxo Solana 1-Click (`window.phantom?.solana || window.solflare || window.solana`) carregando `@solana/web3.js` sob demanda via `cdn.jsdelivr.net`.
- `tests/`: cobertura automatizada para `solana-context` e `topup_token` em `/api/v1/pass`.

## Fora de Escopo
- Permit2 no navegador, novos pacotes de preços ou alterações no protocolo x402 M2M.
