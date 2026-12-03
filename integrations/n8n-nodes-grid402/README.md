# @oliveiratco1/n8n-nodes-grid402 ⚡

Conector oficial de **Community Node para n8n** do **Grid402** (`https://grid402.online`) — Hub de 31 Micro-Serviços de Dados Públicos Abertos, KYB Brasil (Receita Federal CNPJ, Simples/MEI, Sanções CGU CEIS/CNEP, Dossiê 360º com Veredito IA), Segurança Web3 (Token Safety, Chain Telemetry), SEC EDGAR, Auditoria CVE/OSV, Mercados Preditivos, Execução em Lote (Batch), Dias Úteis Bancários ANBIMA, Extração Web-to-Markdown e Verificação Zero-PII de E-mails Corporativos (via `POST`).

100% em conformidade com a **LGPD (Art. 1º)**, **GDPR (Recital 14)** e **Lei de Acesso à Informação (Lei nº 12.527/2011 - LAI)**: processa exclusivamente registros públicos de Pessoas Jurídicas e fatos técnicos de rede, com descarte estrito de dados pessoais (Zero-PII e Zero-Retention) e assinatura criptográfica de autenticidade (`_oracle_proof` ECDSA `secp256k1`).

---

## 🚀 Como Instalar no seu n8n

No painel do seu n8n:
1. Vá em **Settings** → **Community Nodes** → **Install**.
2. Digite **`@oliveiratco1/n8n-nodes-grid402`** e clique em **Install**.

---

## 🔑 Como Autenticar (Teste Grátis ou Pix Instantâneo em 10s)

1. **Modo Sandbox Gratuito (Zero Configuração):**
   - Funciona imediatamente após instalar com **3 consultas grátis por dia** (`X-Payment: demo`).
2. **Session Pass Pré-Pago (`<15ms`, Pix, Cartão ou Multi-Chain USDC):**
   - Adquira um passe instantâneo a partir de **R$ 12,00 (400 créditos)** em:
     👉 `https://grid402.online/pass?tier=starter&autopix=1`
   - Cole o token `pass_g402_...` gerado na credencial **Grid402 API** dentro do n8n.

---

## 🛠️ Operações Incluídas (31 Operações: Micro-Serviços + Gestão de Saldo)

- **KYB Brasil e Compliance Corporativo (Zero-PII):**
  - `Dossiê 360º KYB Brasil + Veredito IA` (`APPROVED`, `FLAGGED`, `REJECTED` + Score 0-100 + Receita Federal + Simples/MEI + CGU CEIS/CNEP)
  - `Consultar CNPJ Receita Federal`
  - `Simples Nacional e MEI por CNPJ`
  - `Sanções CGU CEIS e CNEP por CNPJ`
  - `Compliance Score 360 por CNPJ`
  - `Auditoria KYB Global (CNPJ + OFAC + GLEIF LEI)`
- **Web3 Security, DeFi Guardrails e Telemetria Multi-Chain:**
  - `Auditoria de Segurança de Token Multi-Chain` (`token-safety`: score 0-100, veredito, honeypot e liquidez DEX via GoPlus + DexScreener em Base, Ethereum, Polygon, Arbitrum e Solana)
  - `Telemetria Multi-Chain` (`chain-telemetry`: bloco/slot, gas/priority fees, latência RPC e TVL DeFiLlama)
- **Mercados Financeiros, SEC EDGAR, Previsões e DevSecOps:**
  - `Empresa & Filings SEC EDGAR EUA` (`sec-company`: CIK/Ticker, formulários 10-K/10-Q/8-K e fatos XBRL opcionais)
  - `Mercados de Previsão Normalizados` (`prediction-markets`: Polymarket + Kalshi)
  - `Auditoria de Vulnerabilidades OSV + CISA KEV` (`vuln-audit`: pacotes npm/PyPI/Go/Maven/Packagist/crates.io ou IDs CVE/GHSA)
- **Automação B2B, Batch, IA e RAG:**
  - `Execução em Lote Multi-Serviço (POST /api/v1/batch)` (1 a 5 consultas em 1 chamada, cobrança exata por item e estorno automático no Session Pass em falhas)
  - `Verificar E-mail Corporativo B2B Zero-PII (POST /api/v1/email-verify)` (Sintaxe RFC, MX, SPF, DMARC, disposable e score 0-100 via JSON body sem query string)
  - `Extrair Site para Markdown Limpo / RAG` (Conversão anti-SSRF de páginas web para Markdown)
- **Financeiro, Calendário Bancário ANBIMA e Endereçamento:**
  - `Dias Úteis Bancários ANBIMA (D+N)`
  - `Feriados Nacionais e Bancários ANBIMA`
  - `Indicadores BCB (Selic, CDI e IPCA)`
  - `Câmbio PTAX BCB (USD, EUR, GBP para BRL)`
  - `Preços Cripto Spot (BTC, ETH, SOL, USDC)`
  - `Panorama Financeiro Consolidado (Market Snapshot)`
  - `Mercados Globais e 30+ Moedas BCE`
  - `Consultar CEP Brasileiro + Código IBGE`
- **Rede, Segurança e Identidade Global:**
  - `Resolução DNS Autoritativa`, `Inspeção TLS/SSL`, `Inteligência BGP/ASN`, `Auditoria Completa de Domínio`, `GLEIF LEI`, `OFAC SDN / ONU` e `Notarização Criptográfica SHA-256 + ECDSA`.

---

## 📦 Workflows Prontos para Importar no n8n (Copiar / Importar JSON)

No n8n, clique em **Workflows → Import from URL** (ou baixe o `.json` e use **Import from File**):

1. **Enriquecimento B2B + Dossiê KYB 360º (`email-verify` + `dossier` + `extract`):**
   - Arquivo: [`examples/n8n/grid402_b2b_lead_kyb_enrichment_workflow.json`](https://github.com/oliveiratc/Grid402/blob/main/examples/n8n/grid402_b2b_lead_kyb_enrichment_workflow.json)
   - Valida o e-mail corporativo (Zero-PII), consulta o Dossiê 360º com Veredito IA (`APPROVED`/`FLAGGED`/`REJECTED`) e extrai o site do lead em Markdown limpo.
2. **Compliance CNPJ + Endereçamento CEP (`compliance` + `cep`):**
   - Arquivo: [`examples/n8n/grid402_cnpj_compliance_workflow.json`](https://github.com/oliveiratc/Grid402/blob/main/examples/n8n/grid402_cnpj_compliance_workflow.json)
   - Cruza Receita Federal + Sanções CGU (CEIS/CNEP) + consulta CEP com código IBGE.

Licença MIT • Grid402 Network Intelligence (`https://grid402.online`)
