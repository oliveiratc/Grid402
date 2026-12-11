# Proposta: Otimização de Conversão, Onboarding e Descoberta MCP

## Contexto e Problema
A auditoria de produção e dos diretórios MCP identificou que o canal MCP (`MCP Server (/mcp e stdio)`) está com **0%** de chamadas pagas (`0` eventos), apesar de o hub já registrar pagamentos reais via HTTP REST (`Facilitador x402: 87`), `Session Pass` e `RapidAPI`. Os principais gargalos encontrados são:
1. **Bloqueio seco no `/mcp` hospedado:** `MCP_AUTO_TRIAL_DAILY_LIMIT = 0` e ausência de `preview` no `PaymentRequired` impedem o usuário/agente de ver valor antes de pagar.
2. **Atrito no onboarding com Session Pass:** `pass.php` e `agents.php` não exibem o snippet pronto para Remote MCP (`url` + `Authorization: Bearer pass_g402_...`).
3. **Descoberta desatualizada e links quebrados:** o Official MCP Registry está travado na `v1.9.1`, a aba Smithery na home aponta para um slug `404`, e metadados (`glama.json`, `mcp/package.json`, `mcp/README.md`, `mcp.php`, `mcp.json`, `docs/AGENT_MARKETPLACE_SUBMISSIONS.md`) divergem entre 32, 33, 34 e 37 tools/serviços ou citam `GRID402_BASE_URL` (inexistente).
4. **Paywall do `grid402-mcp` (`stdio`):** `CHECKOUT_OPTIONS` mistura textos em português em respostas globais.

## Objetivos
- Destravar o "momento aha" no `/mcp` hospedado com **1 chamada grátis/dia por IP** + **preview truncado** no desafio `402`.
- Reduzir o tempo até a primeira chamada autenticada no Remote MCP com snippets copy-paste em `/pass` e `/agents`, substituindo a aba quebrada da Smithery na home por **Remote MCP (Zero Install)**.
- Padronizar `CHECKOUT_OPTIONS` do `grid402-mcp` em inglês (mantendo menção clara ao Pix BRL), alinhar todas as contagens para **37 tools / 35 serviços**, atualizar `server.json` (`2.3.1`), rodar toda a suíte de testes e gerar `dist/grid402_hostinger_deploy.zip`.

## Fora de Escopo
- Alteração de preços, carteiras canônicas ou regras criptográficas de `_oracle_proof`.
- Criação de novos micro-serviços de dados além dos 35 existentes.
