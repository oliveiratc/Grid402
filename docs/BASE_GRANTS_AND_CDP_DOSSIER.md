# Grid402 // Base Ecosystem Grants & Coinbase Developer Platform (CDP) Dossier

> **Executive Application Package & Technical Pitch for Base Foundation Grants & CDP Agentic Commerce**  
> **Project Name:** Grid402  
> **Canonical Domain:** [https://grid402.online](https://grid402.online)  
> **Network:** Base Mainnet (Chain ID 8453), plus multi-chain x402 v2 settlement on Polygon (137) and Arbitrum (42161) — Solana opt-in ready  
> **Settlement Asset:** USDC (`0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913` on Base)  
> **Oracle Wallet:** `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`  
> **License:** Dual-License — MIT (SDKs, MCP server, integrations, examples) / Proprietary (server gateway)  
> **Contact:** `contato@grid402.online`  
> **Last Updated:** 2026-12-24 (`v3.10.2`)

---

## 1. Executive Summary & Vision

Autonomous AI agents (ElizaOS, CrewAI, LangChain, Coinbase AgentKit, MCP clients) require access to real-world verified data: financial market tickers, corporate registries (Brazil, Global LEI, Australia ASIC, US SEC EDGAR), AML/sanctions screening (OFAC, UN, EU, UK, AU DFAT, CGU CEIS/CNEP), cybersecurity vulnerability audits, token safety telemetry, and network utilities.

Historically, traditional Web2 data providers force agents into human-centric models: mandatory monthly subscriptions, manual KYC onboarding, high minimum commitments ($500+/mo), and brittle API keys.

**Grid402 solves this fundamentally:**
Grid402 is an autonomous, **Zero-DB / Zero-PII**, fail-closed public data and network intelligence oracle anchored on **Base Mainnet**. Operating natively under the **HTTP x402 v2 Payment Required** standard (`exact` EIP-3009 gasless settlement), it allows M2M systems and AI agents to pay on-demand in USDC (`$0.0050` to `$0.0500` per query), via **prepaid Session Passes** (`<15ms` execution with `Spend Controls` and `Idempotency-Key`), or via fiat rails (**Stripe USD** and **Mercado Pago Pix BRL**) for operators without crypto wallets.

---

## 2. Key Metrics & Live Traction

| Metric | Status / Value | Verification / Link |
|---|---|---|
| **Live Microservices** | **35 Active Services** (`34` paid utilities + `/api/v1/verify`, plus free `/status`, `/api/v1/pass/balance`, `/api/v1/pass/statement`, and `POST /api/v1/dossier/pdf`) | `GET https://grid402.online/status` |
| **MCP Server** | **37 Tools** (`grid402-mcp@2.3.2` stdio + hosted Streamable HTTP `/mcp`) | `https://grid402.online/mcp` |
| **Published SDKs** | Node.js/TypeScript `grid402@2.11.0` (npm) & Python `grid402==2.8.0` (PyPI) — 35/35 parity | `npm` / `PyPI` |
| **Blockchain Settlement** | HTTP x402 v2 gasless `exact` (EIP-3009) across Base (`8453`), Polygon (`137`), Arbitrum (`42161`); Solana opt-in ready | `https://grid402.online/.well-known/x402.json` |
| **Fiat Bridge (No-Wallet)** | **Stripe USD** (`$5` / `$15/mo` / `$49/mo`) and **Mercado Pago Pix BRL** (`R$ 4.90`–`R$ 115`, plus `R$ 29/mo` / `R$ 99/mo`) | `https://grid402.online/pass` |
| **Settlement Latency** | `<15ms` (Session Pass) / instant Facilitator `/verify` + `/settle` | CI concurrency & load suite |
| **Reliability & Safety** | **Fail-Closed (`HTTP 503`, zero billing)**, `Idempotency-Key` (300s TTL), `Spend Controls` (`daily_credit_limit`, `allowed_endpoints`), Zero-PII JSON/CSV statement | `https://grid402.online/trust` |
| **Cryptographic Proof** | ECDSA `secp256k1` `_oracle_proof` + signed provenance `_meta` on every valid response | `https://grid402.online/verificar` |
| **Database Architecture** | **Zero-DB**: stateless atomic JSON writes & `flock(LOCK_EX)` file-locked ledgers (`PassStorageInterface`) | Zero SQL overhead, ~88% gross margin |
| **Agent Discovery & Trust** | `llms.txt`, `llms-full.txt`, `openapi.json`, `pricing.json`, `/.well-known/trust.json`, `/.well-known/mcp.json`, `/.well-known/agent-card.json`, `/.well-known/x402.json` | RFC 8615 / RFC 9116 / RFC 9309 |
| **Ecosystem Listings** | `x402scan`, PayAI Bazaar, Glama (`Healthy`), Poncho MCP, PayCensus (EVM + Solana), SealKeeper, x402 Brasil | `https://www.x402scan.com/server/00294038-51ff-4073-ab29-c59fca221a50` |
| **30d On-Chain Snapshot** | Local cache `2026-12-23`: `81` tx / `$0.865 USDC` / `8` unique buyers (last tx `2026-12-21`); refresh live balance from `x402scan` before submitting | `x402scan` / Base RPC |
| **Framework Integrations** | **Coinbase AgentKit** (`integrations/agentkit/`), **ElizaOS** (`integrations/elizaos/`), **n8n Community Node** (`@oliveiratco1/n8n-nodes-grid402`) | GitHub repo |

---

## 3. Why Base & Coinbase CDP?

1. **Natively Aligned with the Base Mission:** Base is onboarding autonomous agents as first-class on-chain economic actors. Grid402 turns Base into the primary settlement rail for verifiable real-world data (KYB, global sanctions, macro/FX, SEC EDGAR, DevSecOps CVE audits, token safety, and web extraction).
2. **Coinbase AgentKit & CDP Synergy:** We maintain `Grid402ActionProvider` for `@coinbase/agentkit` in both TypeScript and Python (`PR #1634`) and support dual-facilitator routing (Coinbase CDP primary on Base when credentials are present, with PayAI fallback).
3. **Bridging Web2 Demand to Base:** Our hybrid Pix BRL / Stripe USD Session Pass funnels non-crypto developers, accounting firms, and automation agencies into the same x402 billing engine and cryptographic verification layer.

---

## 4. Grant Ask & Allocation Breakdown

**Requested Grant:** **$10,000 to $25,000 USDC on Base**  
**Oracle Receiving Wallet:** `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`

### Milestone Roadmap:
- **Milestone 1 (Months 1–2): Open-Source Agent Subsidies & Distribution**
  - Subsidize up to 1,000,000 x402 queries on Base for open-source agents built on Coinbase AgentKit, ElizaOS, CrewAI, and MCP clients, publishing 3–5 verified production case studies.
- **Milestone 2 (Months 2–3): Capped Authorization, Deferred/Batched Settlement & Solana Live**
  - Align with Linux Foundation x402 v2 proposals (capped authorizations and batched settlement) to drive per-query settlement overhead near zero, and enable live Solana 1-Click checkout in production.
- **Milestone 3 (Months 3–4): On-Chain Attestation via EAS (Base) & Multi-Provider Gateway**
  - Integrate Ethereum Attestation Service (EAS) on Base so `_oracle_proof` payloads can be anchored as verifiable on-chain attestations for smart contracts, and open the gateway for third-party APIs (BYO-API) to monetize via x402.

---

## 5. Ready-to-Submit Official Form Answers

### A. Base Ecosystem Grants Application Form

* **Project Name:** Grid402
* **Website / Repo:** `https://grid402.online` / `https://github.com/oliveiratc/Grid402`
* **Short Description (Tagline):**
  > Verifiable open-data, KYB compliance, and DevSecOps hub for autonomous AI agents on Base — 35 APIs, 37 MCP tools, ECDSA oracle proofs, and native HTTP x402 v2 USDC settlement.
* **Problem Solved:**
  > AI agents cannot fill credit card forms or sign 12-month enterprise SaaS contracts. They need instant, permissionless, audit-ready data. Grid402 provides 35 endpoints (global sanctions across 5 registries, GLEIF LEI, Brazil CNPJ/CGU/KYB 360, Australia ASIC ABN, US SEC EDGAR, OSV+CISA KEV vulnerability audits, multi-chain token safety, prediction markets, URL-to-Markdown, Zero-PII email verification, and network audits) settled via gasless x402 v2 USDC on Base, Polygon, and Arbitrum or sub-15ms Session Passes — fail-closed with zero billing on upstream errors.
* **Why Base?**
  > Base provides sub-cent gas fees, instant finality, and the strongest agentic commerce ecosystem (Coinbase CDP, AgentKit, x402 Bazaar, Farcaster).
* **Team & Track Record:**
  > Production PHP 8.1+ / Node.js / Python architecture (`v3.10.2`), Zero-DB atomic concurrency, dual-licensed (MIT SDKs/MCP/integrations), full LGPD/GDPR/EU AI Act legal posture, automated CI test suites, and published packages on npm (`grid402`, `grid402-mcp`) and PyPI (`grid402`).

---

### B. Coinbase Developer Platform (CDP) / Agentic Commerce Bounties

* **Track:** Agentic Commerce & On-Chain Tools
* **Integration Details:**
  > Grid402 ships `Grid402ActionProvider` for `@coinbase/agentkit` in TypeScript and Python covering our core and expanded catalog (`cnpj`, `dossier`, `ofac`, `lei`, `abn`, `sec-company`, `vuln-audit`, `token-safety`, `prediction-markets`, `chain-telemetry`, `bcb-sgs`, `inflation-br`, `macro-br`, `batch`, and more). When an agent receives an HTTP 402 challenge, the wallet provider settles USDC on Base or consumes a prepaid Session Pass in `<15ms`.
* **Live Demo Links:**
  - Landing & Interactive Playground: `https://grid402.online/`
  - Session Pass Portal (Web3 / Stripe USD / Pix BRL): `https://grid402.online/pass`
  - Trust Center & Public Verifier: `https://grid402.online/trust` and `https://grid402.online/verificar`
  - Agent Discovery & Hosted MCP (37 tools): `https://grid402.online/agents` and `https://grid402.online/mcp`
  - AgentKit Provider: `https://github.com/oliveiratc/Grid402/tree/main/integrations/agentkit`
  - ElizaOS Plugin: `https://github.com/oliveiratc/Grid402/tree/main/integrations/elizaos`
  - n8n Community Node: `https://github.com/oliveiratc/Grid402/tree/main/integrations/n8n-nodes-grid402`
