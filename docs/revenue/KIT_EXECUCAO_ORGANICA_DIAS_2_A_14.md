# Grid402 // Kit de Execução Orgânica & Agenda Automática (Dias 2 a 14)

> **Status de Produção:** Todas as novas rotas (`/dossie-kyb?solicitar=1`, `/verificar`, `/diagnostico-dominio`, `/api/v1/tools/domain-check`, `/lote-cnpj`) já estão publicadas e validadas em `https://grid402.online` (`35/35 UP`).  
> **Orçamento:** R$ 0,00 / US$ 0,00 (`R3`).  
> **Conformidade:** Todas as abordagens diretas seguem integralmente [`docs/legal/LIA.md`](../legal/LIA.md) (B2B corporativo, sem scraping, opt-out imediato).

---

## 1. Calendário Automático no GitHub Actions (`Organic Campaign Autopilot`)

O workflow [`.github/workflows/organic-autopilot.yml`](../../.github/workflows/organic-autopilot.yml) executa automaticamente **de segunda a sexta às 09h17 BRT (`12:17 UTC`)** lendo [`automation/organic/queue.json`](../../automation/organic/queue.json) e registrando o status em [`automation/organic/state.json`](../../automation/organic/state.json).

### 1.1 Posts das Alavancas de Faturamento Rápido (`A1`–`A5`) Agendados Agora

| Data (09h17 BRT) | ID na Fila | Canal | Modo de Execução Atual | Alavanca / Foco |
|---|---|---|---|---|
| **17/12/2026 (Hoje)** | `w13-li-kyb-reverso` | **LinkedIn** | **Automático (API ativa)** | **A1:** Homologação Reversa (`/dossie-kyb`) + Verificador `/verificar` |
| **17/12/2026 (Hoje)** | `w13-x-verificar` | **X (Twitter)** | Requer secrets `X_API_*` no GitHub *(ou copiar abaixo)* | **A1 + A2:** Verificador ECDSA `/verificar` + `/diagnostico-dominio` |
| **18/12/2026** | `w13-devto-domain-audit` | **Dev.to** | **Automático (API ativa)** | **A2 + A4:** Diagnóstico Express SSL/DMARC + ECDSA + `$5` Stripe Pass |
| **21/12/2026** | `w13-rd-devops-gate` | **Reddit (`r/devops`)** | **Automático → Telegram** *(chega pronto no bot)* | **A4 + A2:** PR Gate OSV/CISA KEV `$0.005/pkg` + `/diagnostico-dominio` |
| **22/12/2026** | `w14-li-lote-recorrente` | **LinkedIn** | **Automático (API ativa)** | **A3 + A2:** `/lote-cnpj` Recorrente (R$ 29 / R$ 99) + export n8n |
| **23/12/2026** | `w14-li-diagnostico-dominio` | **LinkedIn** | **Automático (API ativa)** | **A2:** Diagnóstico Express de Domínio/SSL/DMARC para agências e TI |
| **23/12/2026** | `w14-fc-domain-check` | **Farcaster** | Requer secrets `NEYNAR_*` no GitHub *(ou copiar abaixo)* | **A2 + A1:** `/diagnostico-dominio` + `/verificar` + `$5` Stripe / x402 |
| **24/12/2026** | `w14-hashnode-kyb-verificar` | **Hashnode** | **Automático** *(se `HASHNODE_TOKEN` configurado)* | **A1:** Artigo técnico Homologação Reversa + ECDSA Zero-DB |
| **28/12/2026** | `w14-x-growth-pix` | **X (Twitter)** | Requer secrets `X_API_*` no GitHub *(ou copiar abaixo)* | **A5 + A6:** `X-Payment: demo` + `/verificar` + programa `/growth` |
| **29/12/2026** | `w14-rd-n8n-kit-agencia` | **Reddit (`r/n8n`)** | **Automático → Telegram** *(chega pronto no bot)* | **A5 + A3:** 3 templates nativos n8n + export `/lote-cnpj` + `/growth` |

> **Como ativar publicação automática também no X e Farcaster:** basta adicionar os secrets `X_API_KEY`, `X_API_SECRET`, `X_ACCESS_TOKEN`, `X_ACCESS_TOKEN_SECRET` (X) e `NEYNAR_API_KEY`, `NEYNAR_SIGNER_UUID` (Farcaster) em **GitHub → Settings → Secrets and variables → Actions**. Enquanto não forem adicionados, o motor pula com segurança (`skipped_missing_secret`) e você pode copiar os textos da Seção 3 abaixo.

---

## 2. Materiais Prontos para Submissão Manual (Dia 2 — Canais sem API Pública)

### 2.1 n8n Creators (`https://n8n.io/creators/` — Perfil `oliveiratc`)
Os 3 workflows JSON já estão prontos no repositório (`examples/n8n/`), usando apenas nós nativos HTTP Request (sem community node obrigatório) e sem tokens reais:
1. **KYB & Due Diligence:** [`examples/n8n/grid402_cnpj_compliance_workflow.json`](../../examples/n8n/grid402_cnpj_compliance_workflow.json)
   - **Título:** `Automated Brazilian KYB & Supplier Due Diligence (CNPJ + CGU Sanctions + AI Verdict)`
   - **Categorias:** `Finance & Accounting`, `SecOps`, `Sales`
   - **CTA no Setup:** Testar com `X-Payment: demo` (3 req/dia) · Produção via Pix R$ 12 (`https://grid402.online/pass?tier=starter&method=pix`) ou gerador visual `https://grid402.online/dossie-kyb`.
2. **Qualificação de Leads B2B:** [`examples/n8n/grid402_b2b_lead_kyb_enrichment_workflow.json`](../../examples/n8n/grid402_b2b_lead_kyb_enrichment_workflow.json)
   - **Título:** `AI Lead Qualification: Zero-PII Email Deliverability Audit + Website Markdown Extractor`
   - **Categorias:** `AI`, `Marketing`, `Sales`
   - **CTA no Setup:** Apenas 2 créditos/lead (`email-verify` + `extract`) — R$ 12 no Pix processa 200 leads completos.
3. **Financeiro ANBIMA & PTAX:** [`examples/n8n/grid402_automacao_financeira_pix_workflow.json`](../../examples/n8n/grid402_automacao_financeira_pix_workflow.json)
   - **Título:** `Brazilian Banking Workdays (ANBIMA D+N) & Official BCB PTAX / Selic Financial Sync`
   - **Categorias:** `Finance & Accounting`, `IT Ops`
   - **CTA no Setup:** `workdays` (1 crédito) + `market-snapshot` (3 créditos) em `https://grid402.online/pass?tier=starter&method=pix`.

### 2.2 Show HN (Hacker News — `https://news.ycombinator.com/submit` — Dia 8)
- **Title:** `Show HN: Grid402 – Zero-DB PHP API hub with ECDSA-signed payloads, $5 Stripe Pass, and HTTP x402`
- **URL:** `https://grid402.online/diagnostico-dominio`
- **Primeiro comentário (postar logo após submeter):**
  > Hi HN! I built Grid402 (https://grid402.online), a Zero-DB / Zero-PII PHP 8.1+ API hub exposing 35 data, compliance, and security endpoints plus 37 MCP tools (`npx -y grid402-mcp`).
  >
  > A few design choices I wanted to share for feedback:
  > - **Fail-closed billing (HTTP 503):** if an upstream source fails, the request returns 503 with zero credit deduction.
  > - **Cryptographic provenance:** every HTTP 200 payload and generated PDF carries an ECDSA `secp256k1` `_oracle_proof` that anyone can verify offline or in-browser at https://grid402.online/verificar (no dossier stored server-side).
  > - **No $49–$200/seat lock-in:** we added a free SSRF-hardened Domain/SSL/SPF/DMARC checker (3/day) and a GitHub Action PR vulnerability gate (`examples/github_action_vuln_audit.yml`, OSV + CISA KEV at $0.005/pkg) backed by a $5 Stripe Starter Pass (1,000 credits, no crypto wallet required) or gasless HTTP x402 USDC.
  >
  > Happy to dive into the `flock`-based atomic JSON storage, SSRF DNS resolution hardening, or x402 v2 payment flow in the comments.

### 2.3 Checklist Rápido de Diretórios MCP & RapidAPI (Dia 2)
- [ ] Conferir `grid402-mcp` (`v2.3.1`, 37 tools) em `mcp.so`, Glama, Smithery e x402scan (detalhes em [`docs/revenue/directory-checklist.md`](directory-checklist.md)).
- [ ] Conferir listing RapidAPI com OpenAPI atualizado em [`docs/revenue/rapidapi-pack.md`](rapidapi-pack.md).

---

## 3. Textos Prontos para X e Farcaster (Copiar se Secrets Não Estiverem no GitHub)

### X — Thread 1 (17/12 — Verificador ECDSA + Diagnóstico de Domínio)
- **Tweet 1:**
  > 1/ Every Grid402 PDF and HTTP 200 payload ships an ECDSA secp256k1 `_oracle_proof`. Anyone can now verify JSON payloads and PDF QR hashes in-browser with Zero-DB storage at https://grid402.online/verificar
- **Tweet 2:**
  > 2/ Need fast B2B domain hygiene? Run 3 free Domain + SSL + SPF/DMARC checks/day at https://grid402.online/diagnostico-dominio or unlock 333 full `/api/v1/domain-audit` calls with a $5 Stripe Starter Pass.

### Farcaster — Cast `/dev` ou `/base` (23/12)
> Shipped two Zero-DB web funnels on Grid402: free Domain + SSL + SPF/DMARC diagnostics (https://grid402.online/diagnostico-dominio) and a public ECDSA secp256k1 `_oracle_proof` verifier for PDFs and JSON payloads (https://grid402.online/verificar). Upgrade anytime via $5 Stripe Pass or x402 USDC.

### X — Post 2 (28/12 — Programa `/growth`)
> Building n8n, MCP, or AgentKit integrations on Grid402? Test free with `X-Payment: demo`, verify `_oracle_proof` at https://grid402.online/verificar, and claim +25 referral or +100 builder credits at https://grid402.online/growth

---

## 4. Roteiros B2B Diretos (Conformidade `LIA.md` — Dias 4 a 13)

Todos os roteiros completos de **LinkedIn DM (Homologação Reversa)**, **WhatsApp Comercial Autorizado**, **E-mail B2B com `List-Unsubscribe`** e **Comunidades n8n Brasil** estão centralizados na Seção 4.3 de [`docs/revenue/ALAVANCAS_FATURAMENTO_RAPIDO.md`](ALAVANCAS_FATURAMENTO_RAPIDO.md#43-roteiros-práticos-prontos-para-uso-conformidade-liamd).
