# Design Técnico: Paridade Global (31 Serviços), Templates PLG e Prontidão Solana x402

## 1. Node/TS SDK (`sdk/node/`) — `2.9.0 → 2.10.0`
- **Arquivos:** `sdk/node/package.json`, `sdk/node/grid402.mjs`, `sdk/node/grid402.cjs`, `sdk/node/grid402.d.ts`, `sdk/node/README.md`, `sdk/README.md`, `sdk/node/test_sdk.mjs`, `sdk/node/test_cjs.cjs`.
- **Contratos de métodos adicionados (mantendo 100% de retrocompatibilidade):**
  - `tokenSafety(optsOrChain, address?)` → `GET /api/v1/token-safety?chain=...&address=...`
  - `predictionMarkets(optsOrQuery?, limit?)` → `GET /api/v1/prediction-markets?query=...&limit=...`
  - `secCompany(optsOrTicker, cik?)` → `GET /api/v1/sec-company?ticker=...&cik=...`
  - `vulnAudit(optsOrPackage, ecosystem?, version?)` → `GET /api/v1/vuln-audit?package=...&ecosystem=...&version=...`
  - `chainTelemetry(optsOrProtocol?, chain?)` → `GET /api/v1/chain-telemetry?protocol=...&chain=...`
  - `batch(itemsOrOpts)` → `POST /api/v1/batch` com JSON `{ items: [...] }`
  - `emailVerify(emailOrOpts)`: mantém assinatura externa idêntica, mas envia `POST /api/v1/email-verify` com JSON `{ email }` (Zero-PII, sem e-mail em query string).
- Atualizar `User-Agent` para `Grid402-Node-SDK/2.10.0` em `.mjs` e `.cjs`.

## 2. Python SDK (`python/`) — `2.6.0 → 2.7.0` + Remoção de `sdk/python/`
- **Arquivos:** `python/pyproject.toml`, `python/grid402/__init__.py`, `python/grid402/client.py`, `python/grid402/agentkit.py`, `python/README.md`, `python/tests/test_sdk.py`.
- **Remoção do legado:** excluir integralmente `sdk/python/` e atualizar todas as menções em `DIVULGACAO.md`, `DIVULGACAO_BASE_FARCASTER.md` e quaisquer outros docs/scripts para apontar exclusivamente para `python/`.
- **Contratos em `Grid402Client` (`client.py`) e `agentkit.py`:**
  - `token_safety(chain, address)` → `GET /api/v1/token-safety`
  - `prediction_markets(query=None, limit=None)` → `GET /api/v1/prediction-markets`
  - `sec_company(ticker=None, cik=None)` → `GET /api/v1/sec-company`
  - `vuln_audit(package, ecosystem="npm", version=None)` → `GET /api/v1/vuln-audit`
  - `chain_telemetry(protocol=None, chain=None)` → `GET /api/v1/chain-telemetry`
  - `batch(items)` → `POST /api/v1/batch` com JSON `{ "items": items }`
  - `email_verify(email)` → `POST /api/v1/email-verify` com JSON `{ "email": email }` (Zero-PII).
- Atualizar `User-Agent` para `Grid402-Python-SDK/2.7.0`.

## 3. Integrações (`integrations/`)
- **`integrations/n8n-nodes-grid402/` (`1.0.2 → 1.1.0`):**
  - Adicionar operações `tokenSafety`, `predictionMarkets`, `secCompany`, `vulnAudit`, `chainTelemetry` e `batch` no node `Grid402`, e migrar `emailVerify` para `POST` com body JSON `{ email }`.
  - Atualizar `dist/` via build TypeScript e ampliar `test_n8n_node.cjs`.
- **`integrations/elizaos/` (`1.0.1 → 1.1.0`):**
  - Adicionar métodos correspondentes em `src/client.ts` e 6 novas actions em `src/actions/` (`tokenSafety`, `predictionMarkets`, `chainTelemetry`, `secCompany`, `vulnAudit`, `batch`), exportando todas no plugin em `src/index.ts`.
  - Gerar `dist/` via `npm run build` e validar importação/actions.
- **`integrations/agentkit/`:**
  - Atualizar `grid402_action_provider.py`, `grid402_action_provider.ts` e `integrations/agentkit/README.md` com os 6 novos serviços e `POST /api/v1/email-verify`.

## 4. Templates PLG (`examples/`)
1. **`examples/defi_guardrails.mjs`** (e instruções): executa `token-safety` + `chain-telemetry` + `ofac` em fluxo pré-swap usando Session Pass ou x402.
2. **`examples/github_action_vuln_audit.yml`**: workflow GitHub Actions pronto para PRs consultando `/api/v1/vuln-audit` (OSV + CISA KEV) via `GRID402_SESSION_PASS`.
3. **`examples/n8n_kyb_finops_workflow.json`**: workflow n8n importável usando `batch` + `dossier` (KYB) e `sec-company` + `prediction-markets` (FinOps).
4. Atualizar `examples/README.md` documentando os 3 templates + workflows existentes e corrigindo o preço do CNPJ para `0.0100 USDC`.

## 5. Prontidão Solana x402 (`scripts/check_solana_readiness.php`)
- **Somente leitura e seguro:** nunca imprime segredos/chaves privadas nem assina transações.
- **Verificações executadas:**
  1. Resolve `GRID402_SOLANA_WALLET` (padrão oficial `CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C`), `GRID402_SOLANA_USDC_MINT` (`EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v`) e `GRID402_SOLANA_RPC_URL` (com fallback público controlado).
  2. Consulta `getBalance` no RPC Solana e valida saldo SOL > 0.
  3. Consulta `getTokenAccountsByOwner` (com `mint = EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v`) e valida existência da ATA SPL USDC.
  4. Valida a construção do desafio `402` quando `GRID402_SOLANA_X402_ENABLED=true`, confirmando presença da rede `solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp`.
  5. Aceita transport RPC injetável (`$rpcTransport` ou flag `--json` / biblioteca testável) para testes offline determinísticos em `tests/test_solana_readiness.php`.
- Documentar comando `php scripts/check_solana_readiness.php` e passos de ativação em `.env.example` e guia Solana (`docs/FACILITATOR_SETUP.md`).
