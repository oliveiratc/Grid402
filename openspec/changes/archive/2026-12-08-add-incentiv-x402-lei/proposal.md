# Proposal: Suporte Incentiv Mainnet (`eip155:24101`, scheme `incentiv-eoa-tx`) no `/api/v1/lei`

## Problema
A plataforma Incentiv (https://incentiv.io) quer disponibilizar os registros corporativos assinados do Grid402 para seus agentes de compras, começando pelo endpoint `/api/v1/lei` ($0.0100 USDC), utilizando a rede **Incentiv Mainnet (`eip155:24101`)**, scheme `incentiv-eoa-tx` e facilitador hospedado em `https://x402.incentiv.io`.

## Solução Proposta
Adicionar suporte ao scheme `incentiv-eoa-tx` na rede `eip155:24101` restrito ao endpoint `/api/v1/lei`:
1. Anunciar a oferta `incentiv-eoa-tx` em `accepts[]` no desafio HTTP 402 **apenas quando `$serviceName === 'lei'`** (preservando inalterado o `accepts[]` dos demais endpoints e mantendo a contagem esperada pelos testes de descoberta/Bazaar).
2. Aceitar e validar payloads `x402Version: 2` com `scheme: "incentiv-eoa-tx"`, `network: "eip155:24101"` e asset USDC `0x16e43840d8D79896A389a3De85aB0B0210C05685` (`amount >= requiredRawUnits`), roteando `/verify` e `/settle` para `https://x402.incentiv.io` (sem autenticação).
3. Aplicar anti-replay atômico por hash da transação assinada / liquidada (`incentiv:<tx_hash>`) e bloquear explicitamente o uso de `incentiv-eoa-tx` em `/api/v1/pass` e `/api/v1/pass-emitir` e em qualquer endpoint diferente de `/api/v1/lei`.
4. Mapear `eip155:24101` -> `incentiv` / `eip155:24101` no `oracle_signer.php` para que `_billing.settlement_tx` e `_billing.settlement_network` sejam assinados dentro do `_oracle_proof`.

## O que fica fora de escopo
- Ativação de `incentiv-eoa-tx` nos demais 30 endpoints ou emissão de Session Pass via Incentiv.
- Alterações em preços ou no contrato da API `/api/v1/lei`.
