## 1. Node/TS SDK (RF01)
- [x] 1.1 Adicionar `tokenSafety`, `predictionMarkets`, `secCompany`, `vulnAudit`, `chainTelemetry` e `batch`, migrar `emailVerify` para `POST /api/v1/email-verify` e atualizar versão/User-Agent para `2.10.0` em `sdk/node/grid402.mjs`, `sdk/node/grid402.cjs` e `sdk/node/package.json`.
- [x] 1.2 Atualizar tipagens em `sdk/node/grid402.d.ts` e documentações em `sdk/node/README.md` e `sdk/README.md`.
- [x] 1.3 Ampliar e executar `sdk/node/test_sdk.mjs` e `sdk/node/test_cjs.cjs` cobrindo os 6 novos métodos e `POST /email-verify`.

## 2. Python SDK e remoção de `sdk/python` legado (RF02)
- [x] 2.1 Adicionar `token_safety`, `prediction_markets`, `sec_company`, `vuln_audit`, `chain_telemetry` e `batch`, migrar `email_verify` para `POST` e atualizar versão/User-Agent para `2.7.0` em `python/grid402/client.py`, `python/grid402/agentkit.py`, `python/grid402/__init__.py` e `python/pyproject.toml`.
- [x] 2.2 Atualizar `python/README.md` e ampliar/executar `python/tests/test_sdk.py`.
- [x] 2.3 Remover `sdk/python/` legado e atualizar todas as referências restantes no repositório (`DIVULGACAO.md`, `DIVULGACAO_BASE_FARCASTER.md`, etc.).

## 3. Integrações n8n, ElizaOS e AgentKit (RF03, RF04, RF05)
- [x] 3.1 Atualizar `integrations/n8n-nodes-grid402` (`1.0.2 → 1.1.0`) com os 6 novos serviços + `POST /email-verify`, gerar build (`npm run build`) e atualizar/rodar `test_n8n_node.cjs`.
- [x] 3.2 Atualizar `integrations/elizaos` (`1.0.1 → 1.1.0`) com as 6 novas actions, exportar em `src/index.ts`, gerar build (`npm run build`) e validar.
- [x] 3.3 Atualizar `integrations/agentkit` (`grid402_action_provider.py`, `grid402_action_provider.ts` e `README.md`) com os 6 novos serviços + `POST /email-verify` e validar.

## 4. Templates PLG em `examples/` (RF06, RF07, RF08)
- [x] 4.1 Criar `examples/defi_guardrails.mjs` (`token-safety` + `chain-telemetry` + `ofac`).
- [x] 4.2 Criar `examples/github_action_vuln_audit.yml` (`vuln-audit` para PRs CI/CD).
- [x] 4.3 Criar `examples/n8n_kyb_finops_workflow.json` (`batch` + `dossier` / `sec-company` + `prediction-markets`) e atualizar `examples/README.md` (incluindo preço CNPJ `0.0100 USDC`).

## 5. Prontidão Solana x402, Testes e CI (RF09, RF10, RF11)
- [x] 5.1 Criar `scripts/check_solana_readiness.php` (somente leitura: SOL > 0, ATA SPL USDC, desafio `402` com `solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp`).
- [x] 5.2 Atualizar `.env.example` e `docs/FACILITATOR_SETUP.md` com instruções de pré-voo e ativação Solana x402, e executar `php scripts/check_solana_readiness.php` contra a carteira oficial.
- [x] 5.3 Criar `tests/test_solana_readiness.php` (incluindo teste de desafio `402` com `GRID402_SOLANA_X402_ENABLED=true`), garantir cobertura no `.github/workflows/ci.yml` e rodar toda a bateria de testes.
