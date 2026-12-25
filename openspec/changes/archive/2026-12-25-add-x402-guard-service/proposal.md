# Adicionar Micro-Serviço `x402-guard` no Grid402

## Por quê
O Grid402 já concentra cobrança M2M na Base Mainnet (`eip155:8453`, `1 crédito = 5.000 raw = $0,0050 USDC`), `Session Pass` (USDC + Pix Mercado Pago + Stripe), `Idempotency-Key`, Spend Controls, assinatura de oráculo ECDSA `secp256k1` (`_meta` + `_oracle_proof`), além de inteligência real pronta (`token_safety.php`, `domain_audit.php`, `ssl.php`, `sanctions_index.php` e `ofac.php`).

O projeto **402Guard** criou o motor determinístico pré-pagamento para desafios HTTP `402` v2 (anti-SSRF, USDC canônico, `domain mismatch`, `payTo` dinâmico e *prompt injection*) e o SDK cliente MIT (`@402guard/sdk`). Trazer o núcleo de inspeção para dentro do Grid402 como o endpoint `POST /api/v1/x402-guard` (Caminho A do plano de 30 dias aprovado) evita manter uma 3ª stack (Node/Express) em produção e entrega um veredito assinado (`_oracle_proof`) enriquecido com auditoria real de token, domínio e sanções.

## O que muda
- Novo micro-serviço `public_html/services/x402_guard.php` (`POST /api/v1/x402-guard`, com suporte opcional a `GET` apenas para desafio/teaser 402 informativo), tarifa oficial **`1 crédito` (`5.000 raw = 0.0050 USDC`)**, aceitando `Session Pass`, `PAYMENT-SIGNATURE` (PayAI gasless), TxHash on-chain, `Idempotency-Key` e modo sandbox `demo` (5 req/h por IP).
- Reaproveitamento interno opcional (fail-safe quando não disponível em modo `demo`/offline):
  - `token_safety.php` quando `asset` não for USDC canônico e o cliente solicitar enriquecimento (`enrich=true`);
  - `sanctions_index.php` / `ofac.php` para checar o endereço `payTo` (propaga política segura conforme `enrich` e ambiente);
  - `domain_audit.php` / `ssl.php` para reputação do domínio de origem quando disponível em cache/consulta rápida.
- Emissão de `_meta` e `_oracle_proof` (por referência via `grid402_sign_data`) em todas as respostas HTTP 200.
- Atualização de paridade no catálogo, `collector.php`, `index.php`, `catalog.php`, `trust.php`, servidor MCP (`37 -> 38` tools com `grid402_x402_guard` em `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs` e `public_html/mcp.php`), `openapi.json`, `llms.txt`, `llms-full.txt` e `README.md` (sem o caractere `&` nos 4 arquivos de documentação/Smithery).

### Fora do escopo
- Custódia de chaves privadas ou assinatura de transações pelo cliente.
- Reescrever `@402guard/sdk` (o SDK permanece em TypeScript/Node MIT como cliente agnóstico).
- Alteração da carteira canônica (`0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`).
- Criação de banco SQL (permanece 100% Zero-DB).

## Impacto
- Specs afetadas: `open-data-utilities` (delta `ADDED`) e `mcp-server` (delta `ADDED`).
- Arquivos afetados: `public_html/services/x402_guard.php`, `public_html/config.php`, `public_html/collector.php`, `public_html/index.php`, `public_html/catalog.php`, `public_html/trust.php`, `public_html/mcp.php`, `public_html/openapi.json`, `public_html/llms.txt`, `public_html/llms-full.txt`, `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs`, `README.md` e testes de homologação.
