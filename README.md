<p align="center">
  <img src="public_html/assets/logo-horizontal-transparent.png" alt="Grid402 Logo" width="360">
</p>

<p align="center">
  <strong>English</strong> · <a href="README.pt-BR.md">Português (Brasil)</a>
</p>

<h1 align="center">Grid402 — Verifiable Public Data and x402 Payment Layer for AI Agents</h1>

<p align="center">
  <a href="https://github.com/oliveiratc/Grid402/releases/tag/v3.12.0"><img src="https://img.shields.io/badge/Release-v3.12.0-0052FF" alt="Release v3.12.0"></a>
  <a href="https://github.com/oliveiratc/Grid402/actions"><img src="https://github.com/oliveiratc/Grid402/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://www.npmjs.com/package/grid402-mcp"><img src="https://img.shields.io/npm/dm/grid402-mcp?label=grid402-mcp%20npm" alt="npm grid402-mcp"></a>
  <a href="https://pypi.org/project/grid402/"><img src="https://img.shields.io/pypi/dm/grid402?label=grid402%20PyPI" alt="PyPI grid402"></a>
  <img src="https://img.shields.io/badge/Protocol-HTTP_x402_v2-00F0FF" alt="HTTP x402 v2">
  <img src="https://img.shields.io/badge/SDKs_and_MCP-MIT_License-10B981" alt="MIT License">
</p>

<p align="center">
  <a href="https://glama.ai/mcp/servers/oliveiratc/Grid402"><img src="https://glama.ai/mcp/servers/oliveiratc/Grid402/badges/score.svg" alt="oliveiratc/Grid402 MCP server"></a>
  <a href="https://glama.ai/mcp/connectors/io.github.oliveiratc/grid402"><img src="https://glama.ai/mcp/connectors/io.github.oliveiratc/grid402/badges/score.svg" alt="Grid402 MCP connector"></a>
  <a href="https://x402brasil.com.br/pt/ecossistema"><img src="https://x402brasil.com.br/api/badge/grid402-api.svg" alt="Grid402 Gateway de Créditos Verificado x402 Brasil" height="28"></a>
  <a href="https://x402route.com/status/grid402.online"><img src="https://x402route.com/badge/grid402.online.svg" alt="x402 Router: Verified Live" height="28"></a>
  <a href="https://tryponcho.com/m/grid402.online"><img src="https://img.shields.io/badge/Try_on-Poncho_MCP-7C3AED" alt="Try Grid402 MCP on Poncho"></a>
</p>

<p align="center">
  <strong>36 live public-data, Web3 security (<code>x402-guard</code>), Australian ABN/ACN, SEC EDGAR, vuln-audit, chain-telemetry, token-safety, prediction-market, KYB compliance and network-intelligence APIs</strong> with cryptographic ECDSA <code>secp256k1</code> proofs (<code>_oracle_proof</code>), native <strong>HTTP x402 v2</strong> payments in USDC and <strong>CAUD</strong> (Base, Polygon Permit2, Arbitrum, Solana), sub-15ms <strong>Session Passes</strong> ($5 USD Stripe, Pix top-ups, USDC and monthly subscriptions), no-code <strong>CSV Batch KYB</strong> (up to 500 CNPJs), and a <strong>38-tool MCP Server</strong>.
</p>

<p align="center">
  <a href="https://grid402.online">Live Portal</a> ·
  <a href="https://grid402.online/catalog">API Catalog</a> ·
  <a href="https://grid402.online/lote-cnpj">CSV Batch KYB</a> ·
  <a href="https://grid402.online/dossie-kyb">KYB Dossier</a> ·
  <a href="https://grid402.online/pass">Session Pass</a> ·
  <a href="https://tryponcho.com/m/grid402.online">Try on Poncho</a> ·
  <a href="https://grid402.online/trust">Trust Center (SLA)</a> ·
  <a href="https://grid402.online/.well-known/trust.json">M2M Governance (trust.json)</a> ·
  <a href="https://github.com/oliveiratc/Grid402/releases/tag/v2.1.0">Release v2.1.0 and Demo</a> ·
  <a href="https://grid402.online/llms.txt">llms.txt</a>
</p>

---

## Try It in 10 Seconds (No Signup, No API Key, No Wallet)

Test any endpoint immediately using the built-in Sandbox header (`X-Payment: demo`, up to 3 requests/day per IP):

```bash
curl -s -H "X-Payment: demo" \
  "https://grid402.online/api/v1/dossier?cnpj=00000000000191"
```

Example signed response (truncated):

```json
{
  "cnpj": "00000000000191",
  "legal_name": "BANCO DO BRASIL SA",
  "verdict": "APPROVED",
  "compliance_score": 100,
  "_meta": {
    "service_id": "dossier",
    "upstream_source": "Receita Federal + CGU CEIS/CNEP + Simples Nacional",
    "oracle_wallet": "0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90"
  },
  "_billing": {
    "settlement_tx": "0x...",
    "settlement_network": "base",
    "settlement_caip2": "eip155:8453"
  },
  "_oracle_proof": {
    "oracle_address": "0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90",
    "timestamp": 1796000000,
    "data_hash": "0x...",
    "signature": "0x...",
    "algorithm": "secp256k1-sha256",
    "sandbox": false
  }
}
```

### Add All 45 Tools to Claude, Cursor, or Windsurf

#### Option 1: Remote MCP HTTP (Zero Install — Recommended)

Connect directly to the hosted Streamable HTTP MCP endpoint in Claude, Cursor, Windsurf, or any MCP-compatible client:

```text
https://grid402.online/mcp
```

Example remote MCP config (`mcp.json`):

```json
{
  "mcpServers": {
    "grid402": {
      "url": "https://grid402.online/mcp"
    }
  }
}
```

#### Option 2: Local stdio via `npx`

```bash
npx -y grid402-mcp
```

#### Go From Free Sandbox to Production in 10 Seconds (`claude_desktop_config.json` / Cursor `mcp.json`)

The MCP server runs 3 free Sandbox calls/day automatically. To unlock sub-15ms calls with a prepaid Session Pass (from **$5 USD Card/Apple Pay**, **R$ 4.90 Pix Micro / 50 credits**, R$ 12 Pix Starter, monthly subscriptions, or 2 USDC at [`https://grid402.online/pass`](https://grid402.online/pass)) or autonomous gasless x402 payments (`GRID402_PRIVATE_KEY`), add `env`:

```json
{
  "mcpServers": {
    "grid402": {
      "command": "npx",
      "args": ["-y", "grid402-mcp"],
      "env": {
        "GRID402_SESSION_PASS": "pass_g402_your_token_here",
        "GRID402_PAYMENT_NETWORK": "base"
      }
    }
  }
}
```

---

## Ready-to-Use Recipes (Copy and Paste)

| Use Case | Stack | File |
|---|---|---|
| **B2B Lead + KYB 360 Enrichment (Email Verify + Dossier + Extract)** | n8n (1-click JSON import) | [`examples/n8n/grid402_b2b_lead_kyb_enrichment_workflow.json`](examples/n8n/grid402_b2b_lead_kyb_enrichment_workflow.json) |
| **CNPJ Compliance 360 + CEP Automation** | n8n (no-code workflow) | [`examples/n8n/grid402_cnpj_compliance_workflow.json`](examples/n8n/grid402_cnpj_compliance_workflow.json) |
| **CNPJ Compliance + Pix Session Pass** | n8n | [`examples/n8n_cnpj_compliance_pix.json`](examples/n8n_cnpj_compliance_pix.json) |
| **Claude Desktop / Cursor MCP (45 tools)** | Node.js / MCP stdio + HTTP | [`mcp/README.md`](mcp/README.md) |
| **LangChain and CrewAI Tools** | Python (`@tool` wrappers) | [`examples/langchain_quickstart.py`](examples/langchain_quickstart.py) |
| **Coinbase CDP AgentKit Auto-Pay** | TypeScript and Python | [`integrations/agentkit/README.md`](integrations/agentkit/README.md) |
| **ElizaOS Autonomous Character Plugin** | TypeScript (`grid402-plugin-elizaos`) | [`integrations/elizaos/README.md`](integrations/elizaos/README.md) |
| **Autonomous x402 Buyer Agent** | Node.js / Python | [`examples/autonomous_agent.mjs`](examples/autonomous_agent.mjs) · [`examples/autonomous_agent.py`](examples/autonomous_agent.py) |

---

## No-Code Browser Tools and Free Utilities (v2.1.0)

Operate KYB workflows directly in the browser without writing code, or test our free B2B utilities with zero signup (see the [20s `v2.1.0` launch reel](https://github.com/oliveiratc/Grid402/releases/download/v2.1.0/brag.mp4)):

| Tool | URL | Access | What It Does |
|---|---|---|---|
| **CNPJ CSV Batch** | [`/lote-cnpj`](https://grid402.online/lote-cnpj) | Session Pass (`X-Grid-Pass` / Pix) | Upload up to **500 CNPJs** via CSV in the browser; exports enriched **UTF-8 BOM CSV** and audited **KYB PDF** with `_oracle_proof` |
| **KYB Dossier** | [`/dossie-kyb`](https://grid402.online/dossie-kyb) | Session Pass / Pix | Single-company audited KYB report combining Receita Federal, QSA, Simples Nacional and CGU sanctions |
| **ANBIMA Business Days** | [`/calculadora-dias-uteis-anbima`](https://grid402.online/calculadora-dias-uteis-anbima) | **Free (no signup)** | Banking workday counting and D+N maturity calculator following the official ANBIMA/Febraban holiday calendar |
| **B2B Email Verifier** | [`/verificador-email-b2b`](https://grid402.online/verificador-email-b2b) | **Free (no signup)** | Instant RFC, MX, SPF, DMARC and disposable-domain check for B2B lead qualification |

---

## Why Grid402?

* **Pay-Per-Call HTTP x402 v2 (Gasless Multi-Chain via PayAI):** From `0.0050` to `0.0500 USDC` per call with native gasless settlement (`PAYMENT-SIGNATURE`) in **USDC** (Base, Polygon, Arbitrum, Solana) and **CAUD (Permit2 on Polygon)** — no monthly subscriptions or static API keys required.
* **Sub-15ms Prepaid Session Passes (USDC, Pix Top-Ups and Monthly Plans):** Avoid per-request signing latency. Start from **R$ 4.90 Pix (Micro)** or **R$ 12 Starter** / **6 blockchains**, top up existing passes anytime, or choose recurring **Mercado Pago monthly plans** (`Pro Mensal` / `Fleet Mensal`). Authenticate with `X-Payment: pass_g402_...` or `X-Grid-Pass`, configurable **Spend Controls** (`daily_credit_limit`, `allowed_endpoints`), and `Idempotency-Key` replay safety.
* **Free Teaser Preview on HTTP 402:** Every `402 Payment Required` challenge includes a real truncated `preview` (such as legal name and city for CNPJ, street/district for CEP, or TLS status for SSL) plus `sandbox_test` instructions before any payment is settled.
* **Verifiable Oracle Proofs (`_oracle_proof` + `_meta`):** Every paid response carries upstream provenance metadata and an ECDSA `secp256k1` signature verifiable statelessly via `POST /api/v1/verify`.
* **Zero-DB Architecture and Encrypted Backups:** Ultra-lightweight flat-JSON storage with `flock(LOCK_EX)` concurrency safety, atomic rewrites (`grid402_atomic_write`), and automated encrypted off-site backups, delivering 99.5% target SLA with ~40ms average latency.

---

## Trust, Privacy by Design and Fail-Closed Reliability (v3.9.0)

* **Fail-Closed HTTP 503 with Zero Billing:** Upstream data providers never degrade to synthetic mocks or invented payloads. Any upstream failure returns `HTTP 503` before USDC settlement or Session Pass credit deduction.
* **Privacy by Design (LGPD, GDPR, ePrivacy and CDC):** `POST /api/v1/email-verify` (JSON body) executes strictly in volatile RAM with zero database or disk retention (legacy `GET` query string is deprecated). Operational telemetry hashes IPs using daily rotating salts, and portals enforce strictly necessary cookies only.
* **Explicit Provenance and Legal Fidelity:** Payloads distinguish `official_open_data` (SEC EDGAR, Receita Federal CNPJ, OSV.dev, CISA KEV, OFAC, OpenSanctions, GLEIF, ICANN RDAP) from `third_party_api` enrichments, preserve Brazilian MEI (`213-5`) legal classification, screen both corporate entities and crypto addresses for sanctions, and honor `DomainOptOut` takedowns on `/api/v1/extract`.
* **Machine-Readable Governance and Legal JSON Feeds:** Full compliance, Fail-Closed guarantees, and ECDSA oracle metadata are published at [`/.well-known/trust.json`](https://grid402.online/.well-known/trust.json) (globally advertised via RFC 8288 `Link: rel="describedby"`), alongside structured `?format=json` legal feeds at `/terms?format=json`, `/privacy?format=json`, `/cookies?format=json`, and `/dpa?format=json`.
* **External x402 v2 Protocol Conformance (272/272 Pass):** Independently evaluated by Optitransfer on 18 Dec 2026 using [`x402-conformance v1.7.2`](https://github.com/atsp-protocol/x402-conformance) (`a243103`) across all 34 paid routes (33 `GET` + `POST /api/v1/batch`) — **272/272 unpaid HTTP 402 offer checks passed** (`P1`–`P7`, `P9`), with `0` failures or warnings (reflects unpaid offer checks at `v1.7.2`; details on [`/trust`](https://grid402.online/trust)).

---

## API Catalog (35 Paid and Utility Services)

`1 credit = 0.0050 USDC` (`5,000 raw units` on Base Mainnet).

| Service | Endpoint | Price (USDC / Credits) | Description |
|---|---|---|---|
| **Operational Status** | `GET /status` | Free | Live health, latencies, 30-day uptime and 43 active services |
| **Multi-Service Batch** | `POST /api/v1/batch` | Dynamic item sum (1-5 items) | Bundle multiple paid endpoints in one HTTP request with automatic Session Pass partial refund |
| **Token Safety Audit** | `GET /api/v1/token-safety?address=...` | `0.0150` (3 cr) | Multi-chain GoPlus and DexScreener risk score (0–100), honeypot/tax flags and liquidity (Base/ETH/Polygon/Arbitrum/Solana) |
| **Prediction Markets** | `GET /api/v1/prediction-markets?q=...` | `0.0100` (2 cr) | Normalized odds (0–100%), volume and liquidity from Polymarket Gamma and Kalshi Trade API v2 |
| **SEC EDGAR Company** | `GET /api/v1/sec-company?ticker=...` | `0.0100` (2 cr) | US SEC EDGAR company profile (CIK, SIC, exchanges), filtered 10-K/10-Q/8-K filings and optional bounded XBRL facts |
| **Vuln Audit (OSV + KEV)** | `GET /api/v1/vuln-audit?id=...` | `0.0050` (1 cr) | Deterministic package (npm, PyPI, Go, Maven, Packagist, crates.io) or CVE/GHSA audit combining OSV.dev and CISA KEV |
| **Chain Telemetry** | `GET /api/v1/chain-telemetry?chain=...` | `0.0050` (1 cr) | Real-time RPC block/slot, gas/priority fees and DeFiLlama TVL across Base, Ethereum, Polygon, Arbitrum and Solana |
| **x402 Guard** | `POST /api/v1/x402-guard` | `0.0050` (1 cr) | Stateless non-custodial pre-payment inspection of HTTP 402 v2 challenges: anti-SSRF, canonical Base USDC, payTo pinning, prompt injection and optional local sanctions/token enrichment |
| **KYB 360 Dossier + AI Verdict** | `GET /api/v1/dossier?cnpj=...` | `0.0500` (10 cr) | RFB CNPJ + Simples/MEI + CGU CEIS/CNEP + deterministic AI verdict (`APPROVED` / `FLAGGED` / `REJECTED`) |
| **Compliance Score 360** | `GET /api/v1/compliance?cnpj=...` | `0.0300` (6 cr) | 0–100 corporate risk score cross-checking Federal Revenue and CGU |
| **KYB Global Audit** | `GET /api/v1/kyb-audit?cnpj=...` | `0.0250` (5 cr) | Corporate audit combining Brazil CNPJ + OFAC/UN Sanctions + GLEIF LEI |
| **OFAC / DFAT Sanctions and AML** | `GET /api/v1/ofac?target=...` | `0.0200` (4 cr) | 5-block screening: US OFAC SDN, UN, EU FSFi, UK OFSI and Australia DFAT (entities only) plus Base Web3 AML |
| **Domain Audit Bundle** | `GET /api/v1/domain-audit?domain=...` | `0.0150` (3 cr) | Consolidated DNS + SSL/TLS + BGP/ASN security audit in one call |
| **Market Snapshot** | `GET /api/v1/market-snapshot` | `0.0150` (3 cr) | Macro bundle: Forex + Crypto + Selic/CDI/IPCA + ANBIMA calendar |
| **Australia ABN / ACN (ASIC)** | `GET /api/v1/abn?abn=...` | `0.0100` (2 cr) | Australian company register lookup via official ASIC Company Dataset (data.gov.au, CC BY 3.0 AU) |
| **Brazil CNPJ Lookup** | `GET /api/v1/cnpj?cnpj=...` | `0.0050` (1 cr) cached / `0.0100` (2 cr) `?fresh=1` | Legal name, registration status, CNAE and official Receita Federal data |
| **Simples Nacional and MEI** | `GET /api/v1/simples?cnpj=...` | `0.0100` (2 cr) | Tax regime classification (Simples Nacional and SIMEI) |
| **Brazil Sanctions (5 Lists: CGU/MTE)** | `GET /api/v1/sanctions?cnpj=...` | `0.0050` (1 cr) cached / `0.0100` (2 cr) `?fresh=1` | CEIS, CNEP, CEPIM, Leniency Agreements (CGU) and Slave Labor List (MTE) |
| **Global LEI Identity** | `GET /api/v1/lei?lei=...` | `0.0100` (2 cr) | ISO 17442 global legal entity registry via GLEIF (200+ jurisdictions; also accepts Incentiv `eip155:24101` `incentiv-eoa-tx`) |
| **Commercial Forex** | `GET /api/v1/forex` | `0.0050` (1 cr) | Live USD, EUR and GBP rates to BRL |
| **Global Markets and ECB FX** | `GET /api/v1/global-markets` | `0.0050` (1 cr) | US/EU/UK/BR exchange status and 30+ ECB FX rates |
| **Crypto Spot Prices** | `GET /api/v1/crypto` | `0.0050` (1 cr) | Live spot prices and 24h change for BTC, ETH, SOL, USDC and BASE |
| **BCB / IBGE Macro Indicators** | `GET /api/v1/indicators` | `0.0050` (1 cr) | Official Selic, CDI and 12-month IPCA rates |
| **BCB SGS Time-Series** | `GET /api/v1/bcb-sgs?series=432` | `0.0050` (1 cr) | Any Banco Central SGS time-series (last 1..120 pts or 5y range) |
| **Brazil Inflation Bundle** | `GET /api/v1/inflation-br` | `0.0050` (1 cr) | IPCA, INPC, IGP-M and IGP-DI monthly and 12m compounded rates |
| **Brazil Macro and Credit** | `GET /api/v1/macro-br` | `0.0050` (1 cr) | IBC-Br, TR, International Reserves, Credit Rate and SFN Delinquency |
| **National Holidays (BR)** | `GET /api/v1/holidays?year=...` | `0.0050` (1 cr) | National and ANBIMA/Febraban banking holiday calendar |
| **ANBIMA Business Days** | `GET /api/v1/workdays` | `0.0050` (1 cr) | Banking workday counting and D+N maturity projection |
| **Brazil Postal Code (CEP)** | `GET /api/v1/cep?code=...` | `0.0050` (1 cr) | Street, neighborhood, city, state and official IBGE municipality code |
| **DNS Resolution** | `GET /api/v1/dns?domain=...` | `0.0050` (1 cr) | A, AAAA, MX, TXT, NS and CNAME records with query latency |
| **SSL/TLS Inspector** | `GET /api/v1/ssl?host=...` | `0.0050` (1 cr) | Issuer, expiration, remaining days and cipher suite |
| **ASN and BGP Intelligence** | `GET /api/v1/asn?ip=...` | `0.0050` (1 cr) | ASN number, BGP prefix, owner organization and country |
| **Web-to-Markdown Extractor** | `GET /api/v1/extract?url=...` | `0.0050` (1 cr) | SSRF-hardened HTML-to-Markdown extraction for LLMs and RAG |
| **B2B Email Verification** | `POST /api/v1/email-verify` | `0.0050` (1 cr) | RAM-only RFC, MX, SPF, DMARC, disposable domain check and 0–100 score (Zero-PII logged; legacy GET deprecated) |
| **SHA-256 Notarization** | `GET /api/v1/notarize?content=...` | `0.0050` (1 cr) | Cryptographic timestamp and ECDSA proof of existence |
| **Prepaid Session Pass** | `GET /api/v1/pass` | `2 / 5 / 20 USDC` | Issue sub-15ms prepaid pass (400 / 1,200 / 6,000 credits) |
| **Pass Balance and Statement** | `GET /api/v1/pass/balance` | Free | Check remaining credits, Spend Controls and CSV/JSON statement |
| **Oracle Proof Verifier** | `POST /api/v1/verify` | Free | Stateless mathematical verification of `_oracle_proof` signatures |

---

## Payment Modes

| Mode | Header / Flow | Best For | Latency |
|---|---|---|---|
| **Sandbox (Free)** | `X-Payment: demo` (3 req/day per IP) | Testing, CI/CD, trying endpoints | `< 40ms` |
| **Session Pass (Prepaid)** | `X-Payment: pass_g402_<id>_<hmac>` | Production apps, n8n, MCP, high-frequency agents | **`< 15ms`** |
| **x402 v2 Gasless** | `PAYMENT-SIGNATURE` (Base, Polygon, Arbitrum, Solana) | Autonomous Web3 agents with wallets | ~1–2s |
| **On-Chain TxHash** | `X-Payment: 0x...` or `arbitrum:0x...` / `polygon:0x...` / `solana:<sig>` | Direct wallet transfers | ~1–3s |

### Session Pass Packages (`https://grid402.online/pass`)

Prepaid passes (new issuance or instant top-up on an existing token):
* **Micro:** `R$ 4.90` (Pix) -> **50 credits** (90 days validity)
* **Starter:** `2.00 USDC` or `R$ 12` (Pix) -> **400 credits** (180 days validity)
* **Pro:** `5.00 USDC` or `R$ 29` (Pix) -> **1,200 credits** (1,000 base + 20% bonus, 180 days validity)
* **Fleet:** `20.00 USDC` or `R$ 115` (Pix) -> **6,000 credits** (4,000 base + 50% bonus, 365 days validity)

Recurring monthly subscriptions (Mercado Pago):
* **Pro Monthly (`Pro Mensal`):** `R$ 29/month` -> **1,500 credits/month**
* **Fleet Monthly (`Fleet Mensal`):** `R$ 99/month` -> **6,000 credits/month**

Official recipient wallets:
* **EVM (Base, Arbitrum, Polygon, Optimism, Ethereum):** `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`
* **Solana Mainnet (SPL USDC):** `CSgJyQTwehb3vF2vbsDMdUuBPdcuvx1vdEEhGvVCCF8C`

---

## Framework Integrations

### 1. MCP Server (Remote HTTP `https://grid402.online/mcp` + `npx -y grid402-mcp`)
Connect directly via Streamable HTTP (`https://grid402.online/mcp`), or configure stdio in Claude Desktop / Cursor using a Session Pass (get a pass at `https://grid402.online/pass`):

```json
{
  "mcpServers": {
    "grid402": {
      "command": "npx",
      "args": ["-y", "grid402-mcp"],
      "env": {
        "GRID402_SESSION_PASS": "pass_g402_your_token_here"
      }
    }
  }
}
```

Also available via [PayAPI Market](https://payapi.market/api/grid402-brazil-public-data-network-oracle) (`https://payapi.market/mcp`) and public Streamable HTTP MCP (`https://grid402.online/mcp`).

### 2. Coinbase CDP AgentKit (M2M Auto-Settlement)

```typescript
import { AgentKit, CdpWalletProvider } from "@coinbase/agentkit";
import { Grid402ActionProvider } from "./integrations/agentkit/grid402_action_provider";

const walletProvider = await CdpWalletProvider.configureWithWallet();
const agentKit = await AgentKit.from({
  walletProvider,
  actionProviders: [new Grid402ActionProvider()]
});
```

Full TypeScript and Python guides: [`integrations/agentkit/README.md`](integrations/agentkit/README.md).

### 3. ElizaOS Plugin (`grid402-plugin-elizaos`)

```typescript
import { grid402Plugin } from "grid402-plugin-elizaos";

export const character = {
  name: "CryptoComplianceAgent",
  plugins: [grid402Plugin],
  settings: {
    secrets: {
      GRID402_PASS_TOKEN: "pass_g402_live..."
    }
  }
};
```

See [`integrations/elizaos/README.md`](integrations/elizaos/README.md).

### 4. Python SDK / LangChain and CrewAI

```bash
pip install grid402
```

```python
from examples.langchain_quickstart import Grid402Client

client = Grid402Client(use_sandbox=True)
forex = client.get_forex()
print("USD/BRL:", forex["rates"]["USD"]["bid"])
```

See [`examples/langchain_quickstart.py`](examples/langchain_quickstart.py).

---

## Verified Directories and Ecosystem Badges

<details>
<summary>Click to view all verified listings (x402scan, x402 Brasil, Glama, PayAPI Market, PayCensus, SealKeeper, RapidAPI, mcptry, Wellknown)</summary>

<br>

[![PayAPI Market](https://img.shields.io/badge/PayAPI_Market-Verified-10B981?logo=checkmarx)](https://payapi.market/api/grid402-brazil-public-data-network-oracle)
[![x402scan](https://img.shields.io/badge/x402scan-Verified_Server_(43_APIs)-00F0FF)](https://www.x402scan.com/server/00294038-51ff-4073-ab29-c59fca221a50)
[![Grid402 Gateway de Créditos Verificado x402 Brasil](https://x402brasil.com.br/api/badge/grid402-api.svg)](https://x402brasil.com.br/pt/ecossistema)
[![Glama](https://img.shields.io/badge/Glama-Verified_MCP_(45_Tools)-0052FF)](https://glama.ai/mcp/connectors/io.github.oliveiratc/grid402)
[![PayCensus Trust](https://img.shields.io/badge/PayCensus_Trust-Multi--Chain_Verified-10B981)](https://paycensus.com/s/0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90.html)
[![SealKeeper](https://img.shields.io/badge/SealKeeper-Verified_Owner_(45_Tools)-10B981)](https://sealkeeper.run/agents/grid402.online/grid402-online)
[![RapidAPI](https://img.shields.io/badge/RapidAPI-3_Live_APIs-0055DA?logo=rapidapi)](https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities)
[![mcptry](https://mcptry.com/badge/io.github.oliveiratc/grid402)](https://mcptry.com/servers/io.github.oliveiratc/grid402)
[![Wellknown](https://wellknown.network/agents/grid402-mcp/badge.svg)](https://wellknown.network/agents/grid402-mcp)
[![Brand](https://img.shields.io/badge/Brand_Guide-Visual_Identity-0052FF)](MANUAL_DE_MARCA.md)

[![Grid402 — Brazil Public Data and Network Oracle MCP server](public_html/assets/mcprush-card.svg)](https://mcprush.com/to/grid402-brazil-public-data-network-oracle-mcp?ref=badge)

</details>

---

## Repository Structure and Local Tests

```text
├── smithery.yaml            # Legacy Smithery.ai MCP manifest (accounts/proxy retired Oct 2026)
├── mcp/                     # Official MCP server package (grid402-mcp, 45 tools)
├── sdk/                     # Official JavaScript/TypeScript SDK (npm: grid402)
├── python/                  # Official Python SDK (PyPI: grid402)
├── integrations/            # Coinbase CDP AgentKit and ElizaOS plugins
├── examples/                # Ready-to-run n8n, LangChain, Node and Python recipes
├── public_html/             # Production gateway (PHP 8.1+ Zero-DB, x402, OpenAPI, llms.txt)
├── docs/                    # Architecture and Base Grants / CDP dossier
└── tests/                   # Automated maturity, concurrency, E2E and integration suites
```

**Pre-payment agent firewall (MIT):** protect autonomous `fetch` clients calling `POST /api/v1/x402-guard` (or any x402 v2 endpoint) with [`402guard-sdk`](https://www.npmjs.com/package/402guard-sdk) and [`402guard-core`](https://www.npmjs.com/package/402guard-core) ([source on GitHub](https://github.com/oliveiratc/402guard)).

Run the local test suites (PHP 8.1+ and Node.js):

```powershell
php scripts/verify_storage_integrity.php
php tests/test_maturity_and_m2m_controls.php
php tests/test_concurrency_and_load.php
php tests/test_session_pass_statement.php
php tests/test_agentkit_integration.php
node mcp/test_mcp.mjs
```

---

## Non-Custodial Security and M2M Key Hygiene

* **Zero Key Custody:** The Grid402 gateway never requests or stores client private keys or seed phrases.
* **Isolated Agent Budgets:** When using `GRID402_PRIVATE_KEY` in `grid402-mcp` or AgentKit, always use a dedicated operational wallet funded strictly with your automation budget.
* **Spend Controls via Session Pass:** To eliminate private key exposure in agent runtimes, issue a `pass_g402_...` token with `daily_credit_limit` and `allowed_endpoints`, and monitor usage via `GET /api/v1/pass/balance`.

---

## Dual Licensing

| Layer / Directory | License | Scope |
|---|---|---|
| **SDKs, MCP Server and Integrations** (`python/`, `mcp/`, `sdk/`, `integrations/`, `examples/`) | **MIT License** | Free commercial and open-source use in AI agents, forks and SaaS products |
| **Gateway and Server Platform** (`public_html/`) | **Proprietary (All Rights Reserved)** | HTTP x402 gateway, ECDSA oracle signer, Session Pass engine, web portal and admin panel |
| **Underlying Public Data** | **Public Domain / CC0 / LAI** | Official public registries and open IETF network protocols |

Institutional dossier: [`docs/BASE_GRANTS_AND_CDP_DOSSIER.md`](docs/BASE_GRANTS_AND_CDP_DOSSIER.md) · Terms: [`LICENSE`](LICENSE) · AI Discovery: [`public_html/llms.txt`](public_html/llms.txt).

---

## Community and Contributions

* **Like what we are building?** Give this repository a **Star** so more AI and automation builders can find it.
* **Need a new public data endpoint?** Open a thread in [GitHub Discussions](https://github.com/oliveiratc/Grid402/discussions) with the upstream source and use case.
* **Built an n8n, Make, LangGraph or CrewAI template?** PRs adding new recipes to `examples/` (MIT licensed) are very welcome.

© 2026 **Grid402 Network Intelligence**.

## Horizonte 1: Novas APIs Regulatorias e Utilitarios BR (43 servicos / 45 tools MCP)

- `GET /api/v1/tcu-inidoneos?cnpj=...` (1 cr cached / 2 cr fresh): TCU art. 46 (Entity-Only, Zero-PII)
- `GET /api/v1/cvm-participants?cnpj=...` (1 cr cached / 2 cr fresh): Companhias abertas CVM (dados.cvm.gov.br)
- `GET /api/v1/bcb-proibidos?cnpj=...` (1 cr cached / 2 cr fresh): BCB Olinda QGP e QGI (Entity-Only, CPFs descartados)
- `GET/POST /api/v1/cnj-extract` (1 cr): Extrator e validador Modulo 97-10 de numeros CNJ em RAM (zero retention)
- `GET /api/v1/monetary-correction` (1 cr): Correcao monetaria composta oficial BCB SGS (ipca, inpc, igpm, igpdi, selic, tr)
- `GET /api/v1/ddd-anatel` (1 cr): Consulta PGCN Anatel por DDD, UF ou municipio com codigos IBGE
- Guia para builders: `/apis-para-lovable` (Lovable, Cursor, Bolt, v0 e n8n)
