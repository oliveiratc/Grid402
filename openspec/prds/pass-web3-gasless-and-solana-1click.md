# PRD: Web3 Gasless (EIP-3009) e Solana 1-Click no Checkout `/pass`

## 1. Contexto e Problema
Atualmente, a página pública de compra de Session Pass (`/pass`) oferece pagamento Web3 multi-chain via transferência ERC-20 direta (`eth_sendTransaction`) para redes EVM, mas apresenta duas barreiras para usuários finais:
1. **Exigência de gás nativo em L2 EVM**: Usuários que possuem USDC na carteira (Base, Polygon ou Arbitrum), mas não possuem ETH/POL para pagar taxa de gás, não conseguem concluir a compra pela UI — embora o backend (`/api/v1/pass`) já suporte liquidação *gasless* via protocolo x402 v2 (`EIP-3009 TransferWithAuthorization`) através do facilitador PayAI.
2. **Solana sem fluxo 1-Click**: Ao selecionar Solana na UI `/pass`, o sistema apenas orienta o usuário a copiar o endereço manualmente, enviar USDC SPL fora da página e colar a assinatura Base58 de volta, aumentando o atrito e o abandono.

## 2. Objetivos e Métricas de Sucesso
- **Objetivo 1 (EVM Gasless na UI)**: Permitir compra e recarga de Session Pass em **Base, Polygon e Arbitrum** sem exigir gás nativo na carteira do usuário, usando assinatura EIP-712 (`eth_signTypedData_v4`) enviada no header `PAYMENT-SIGNATURE` para `POST /api/v1/pass`.
- **Objetivo 2 (Fallback Transparente)**: Manter fallback automático para `eth_sendTransaction` (fluxo direto com gás + polling em `/api/v1/pass-emitir`) quando:
  - A rede selecionada for **Ethereum** ou **Optimism** (não cobertas pelo facilitador gasless);
  - A assinatura gasless for recusada/não suportada ou falhar na liquidação do facilitador (exceto recusa explícita do usuário na carteira).
- **Objetivo 3 (Solana 1-Click na UI)**: Permitir conexão direta com carteiras Solana (`window.solana` / `window.solflare` / Phantom), construção da transação SPL Token `Transfer` para USDC via `@solana/web3.js` (carregado de `https://cdn.jsdelivr.net`, já permitido na CSP), assinatura na carteira e envio da assinatura Base58 para `/api/v1/pass-emitir` com polling automático.
- **Objetivo 4 (Proxy RPC Solana no Backend)**: Fornecer um endpoint leve gratuito (`GET /api/v1/pass/solana-context?owner=<pubkey>`) que retorna `blockhash`, `lastValidBlockHeight`, `sender_ata`, `recipient_ata` e `ata_exists` usando os RPCs configurados no servidor, evitando erros `403`/`429` e CORS no navegador.

## 3. Escopo
### Entra no escopo
- Novo endpoint `GET /api/v1/pass/solana-context` em `public_html/index.php` (e rota `.htaccess`), protegido por validação estrita de chave pública Base58 e sem expor segredos de RPC.
- Suporte opcional a `topup_token` em `POST /api/v1/pass` (ou repasse seguro quando informado) para que recargas *gasless* na UI `/pass` também funcionem em modo *top-up*.
- Atualização de `connectAndPayWeb3Pass` em `public_html/pass.php`:
  - Fluxo EVM Gasless (`eth_signTypedData_v4` para EIP-3009 `TransferWithAuthorization`) em Base (`8453`), Polygon (`137`) e Arbitrum (`42161`), enviando `PAYMENT-SIGNATURE` em Base64 para `POST /api/v1/pass`.
  - Fallback automático para `eth_sendTransaction` quando a rede não suportar gasless ou quando o provedor/facilitador falhar.
  - Fluxo Solana 1-Click com detecção de `window.phantom?.solana || window.solflare || window.solana`, carregamento sob demanda de `@solana/web3.js` via `cdn.jsdelivr.net`, consulta a `/api/v1/pass/solana-context`, montagem da instrução SPL Transfer (e criação de ATA do destinatário apenas se necessário) e submissão/polling em `/api/v1/pass-emitir`.
- Testes automatizados cobrindo o novo endpoint `solana-context`, `topup_token` em `/api/v1/pass` e integridade do pacote de deploy.

### Fica fora de escopo
- Fluxo Permit2 no navegador (mantido no backend para clientes M2M/SDKs; a UI usa EIP-3009 direto no contrato USDC).
- Compra de pacotes fora das redes já suportadas pelo Grid402.
- Alteração de preços ou regras de crédito do Session Pass (`v2_5000`).

## 4. Riscos e Mitigações
- **Risco**: Wallet do usuário rejeita `eth_signTypedData_v4` por incompatibilidade de `chainId` ou formato.
  - **Mitigação**: Trocar a rede antes via `wallet_switchEthereumChain`; se a carteira retornar erro não-cancelado pelo usuário (ou facilitador falhar por falta de suporte), oferecer/executar fallback para `eth_sendTransaction`. Se o usuário cancelar explicitamente (`code === 4001`), interromper sem abrir segunda popup surpresa.
- **Risco**: CSP bloquear `@solana/web3.js` ou conexão RPC Solana.
  - **Mitigação**: Carregar `@solana/web3.js` exclusivamente de `https://cdn.jsdelivr.net` (já liberado em `script-src` no `.htaccess`) e centralizar chamadas RPC Solana no proxy `GET /api/v1/pass/solana-context` (`'self'`), usando `sendRawTransaction` via backend ou `signAndSendTransaction` da carteira.
- **Risco**: Sub-crédito ou crédito indevido em `POST /api/v1/pass`.
  - **Mitigação**: Manter validação estrita no backend do valor pago (`raw_usdc_units` >= `2000000` Starter, `5000000` Pro, `20000000` Fleet) e reutilizar `grid402_issue_session_pass` / `grid402_topup_session_pass`.
