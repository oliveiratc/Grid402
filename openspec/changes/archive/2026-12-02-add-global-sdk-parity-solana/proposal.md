# Adicionar Paridade Global de 31 Serviços nos SDKs/Integrações, Templates PLG e Prontidão Solana x402

## Por quê
Conforme detalhado no PRD [`openspec/prds/paridade-global-sdks-integracoes-solana.md`](../../prds/paridade-global-sdks-integracoes-solana.md), o canal global de agentes (x402/USDC e integrações AI/Dev) concentra os pagantes atuais, mas sofre com três gargalos:
1. Os 6 serviços mais recentes e de maior demanda global (`token-safety`, `prediction-markets`, `sec-company`, `vuln-audit`, `chain-telemetry`, `batch`) não existem nos SDKs Node/Python nem em `n8n`, `elizaos` e `agentkit`, e `emailVerify` / `email_verify` ainda usa `GET` (depreciado por Zero-PII/LGPD).
2. A duplicação entre `python/` (v2.6.0) e `sdk/python/` (v2.3.0 legado) gera risco de publicação e uso de pacote obsoleto.
3. A rede Solana x402 (`solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp`) segue desativada por falta de validação pré-voo automatizada de saldo SOL, ATA SPL USDC e desafio `402`.

## O que muda
- **Node/TS SDK (`sdk/node/`):** bump minor `2.9.0 → 2.10.0`, adição dos 6 novos métodos (`tokenSafety`, `predictionMarkets`, `secCompany`, `vulnAudit`, `chainTelemetry`, `batch`), migração de `emailVerify` para `POST /api/v1/email-verify` e atualização de `grid402.d.ts`, `sdk/node/README.md` e `sdk/README.md`.
- **Python SDK (`python/`):** bump minor `2.6.0 → 2.7.0`, adição dos 6 novos métodos (`token_safety`, `prediction_markets`, `sec_company`, `vuln_audit`, `chain_telemetry`, `batch`), migração de `email_verify` para `POST /api/v1/email-verify`, atualização de `python/README.md` e **remoção total de `sdk/python/` legado** com limpeza das referências no repositório e CI.
- **Integrações (`integrations/`):** paridade dos 31 serviços + `POST /email-verify` em `n8n-nodes-grid402` (`1.0.2 → 1.1.0`), `elizaos` (`1.0.1 → 1.1.0`) e `agentkit`.
- **Templates PLG (`examples/`):** entrega de 3 templates 1-clique (DeFi Guardrails, DevSecOps CI/CD e KYB/FinOps em n8n) e correção do `examples/README.md` (incluindo preço do CNPJ `0.0100 USDC`).
- **Solana x402 (`scripts/check_solana_readiness.php`):** validador CLI somente leitura de saldo SOL, ATA SPL USDC e desafio `402` + guia de ativação segura de `GRID402_SOLANA_X402_ENABLED=true`.

## Impacto
- **Specs afetadas:** `node-sdk`, `python-sdk`, `agent-discovery`, `x402-exact-settlement`.
- **Código afetado:** `sdk/node/*`, `sdk/README.md`, `python/*`, remoção de `sdk/python/*`, `integrations/n8n-nodes-grid402/*`, `integrations/elizaos/*`, `integrations/agentkit/*`, `examples/*`, `scripts/check_solana_readiness.php`, `.env.example`, `.github/workflows/ci.yml`, `DIVULGACAO.md`, `DIVULGACAO_BASE_FARCASTER.md`, `tests/test_solana_readiness.php`.
- **Fora de escopo:** execução manual de `npm publish` / `twine upload`, Checkout Cartão USD (Pilar 2B) e Planos B2B/Anuais + `stale-if-error` CGU (Pilar 2C).
