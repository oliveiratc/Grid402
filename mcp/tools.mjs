/**
 * Grid402 MCP Server - Catálogo de Ferramentas e Despachador HTTP
 */

import { settleX402Payment } from './x402_payer.mjs';

export const DEFAULT_ENDPOINT = process.env.GRID402_ENDPOINT || process.env.GRID402_API_URL || 'https://grid402.online';

/**
 * Definições formais das 45 ferramentas no padrão MCP (43 serviços pagos + summary + pass_balance + verify)
 */
export const MCP_TOOLS_DEFINITIONS = [
  {
    name: 'grid402_summary',
    description: 'Get consolidated live health, latency and 30-day uptime summary for all 35 Grid402 public-data services (free, no x402 charge).',
    inputSchema: {
      type: 'object',
      properties: {},
      required: [],
    },
  },
  {
    name: 'grid402_forex',
    description: 'Get official commercial fiat exchange rates (USD, EUR, GBP to BRL) with daily percentage change and ECDSA oracle proof (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash (0x..., polygon:0x..., arbitrum:0x..., solana:<sig>), x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_crypto',
    description: 'Get real-time spot prices and 24h changes for BTC, ETH, SOL, USDC and BASE in USD and BRL (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_dns',
    description: 'Resolve authoritative DNS records (A, AAAA, MX, TXT, NS, CNAME) for any domain with query latency (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        domain: {
          type: 'string',
          description: 'Target domain name to resolve (e.g. "github.com", "base.org").',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: ['domain'],
    },
  },
  {
    name: 'grid402_ssl',
    description: 'Inspect and validate port 443 TLS/SSL certificate (issuer, validity, SANs, cipher suite and days until expiration) (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        host: {
          type: 'string',
          description: 'Target hostname or domain to inspect on port 443 (e.g. "base.org", "google.com").',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: ['host'],
    },
  },
  {
    name: 'grid402_asn',
    description: 'Query BGP routing intelligence: ASN number, allocated IP prefix, organization/ISP and country for any IPv4/IPv6 address (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        ip: {
          type: 'string',
          description: 'IPv4 or IPv6 address to inspect (e.g. "1.1.1.1"). Defaults to requester IP if omitted.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_domain_audit',
    description: 'Consolidated domain security and infrastructure audit (DNS + TLS/SSL + BGP/ASN) with risk score in a single call (0.0150 USDC / 3 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        domain: {
          type: 'string',
          description: 'Target domain name to audit (e.g. "base.org").',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0150 USDC on Base, Polygon, Arbitrum or Solana), Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['domain'],
    },
  },
  {
    name: 'grid402_kyb_audit',
    description: 'Global corporate KYB audit in one call: Brazil Receita Federal CNPJ + US OFAC/UN Sanctions + GLEIF ISO 17442 LEI (0.0250 USDC / 5 credits). Includes signed _meta provenance and _oracle_proof ECDSA.',
    inputSchema: {
      type: 'object',
      properties: {
        cnpj: {
          type: 'string',
          description: '14-digit Brazilian CNPJ number (e.g. "00000000000191").',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0250 USDC on Base, Polygon, Arbitrum or Solana), Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['cnpj'],
    },
  },
  {
    name: 'grid402_get_dossier_360',
    description: 'Premium 360-degree Brazil KYB Dossier with deterministic AI verdict (APPROVED, FLAGGED, REJECTED), 0-100 risk score, Receita Federal CNPJ, Simples Nacional/MEI and CGU CEIS/CNEP sanctions (0.0500 USDC / 10 credits = 5 dossiers on a R$ 4.90 Micro Session Pass). Includes per-source _meta provenance and _oracle_proof ECDSA signature.',
    inputSchema: {
      type: 'object',
      properties: {
        cnpj: {
          type: 'string',
          description: '14-digit Brazilian CNPJ number (with or without mask, e.g. "00000000000191").',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0500 USDC on Base, Polygon, Arbitrum or Solana), Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['cnpj'],
    },
  },
  {
    name: 'grid402_market_snapshot',
    description: 'Consolidated financial and macro market snapshot in one call: Forex + Crypto Spot + Brazil Selic/CDI/IPCA + ANBIMA calendar (0.0150 USDC / 3 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0150 USDC on Base, Polygon, Arbitrum or Solana), Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_cep',
    description: 'Lookup Brazilian postal code (CEP) returning street, neighborhood, city, state and official IBGE municipality code (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        code: {
          type: 'string',
          description: '8-digit Brazilian CEP postal code (e.g. "01310100").',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: ['code'],
    },
  },
  {
    name: 'grid402_cnpj',
    description: 'Lookup official Brazil Receita Federal CNPJ corporate registry data (legal name, trade name, active status, CNAE, address and share capital) (cached default 0.0050 USDC / 1 credit; live ?fresh=1 0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        cnpj: {
          type: 'string',
          description: '14-digit Brazilian CNPJ number with or without punctuation (e.g. "00000000000191").',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0100 USDC on Base, Polygon, Arbitrum or Solana), Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['cnpj'],
    },
  },
  {
    name: 'grid402_indicators',
    description: 'Get official Brazil Central Bank (BCB) and IBGE macro indicators: Selic target/daily, annual/daily CDI and 12-month IPCA inflation (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_bcb_sgs',
    description: 'Query any Banco Central do Brasil SGS time-series by numeric code (last 1..120 points or 5-year YYYY-MM-DD range) via OData/REST (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        series: {
          type: 'integer',
          description: 'Positive integer BCB SGS series code (e.g. 432 for Selic Meta, 189 for IGP-M).',
        },
        last: {
          type: 'integer',
          description: 'Optional last N points (1 to 120, default 12).',
        },
        start: {
          type: 'string',
          description: 'Optional start date (YYYY-MM-DD). Must be paired with end (max 5 years).',
        },
        end: {
          type: 'string',
          description: 'Optional end date (YYYY-MM-DD). Must be paired with start.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: ['series'],
    },
  },
  {
    name: 'grid402_inflation_br',
    description: 'Curated Brazilian inflation and contract indexation bundle: IPCA, INPC, IGP-M and IGP-DI monthly and 12m compounded rates (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_macro_br',
    description: 'Curated Brazilian macro and credit bundle: IBC-Br, TR, International Reserves, Average Credit Rate and SFN Delinquency (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_holidays',
    description: 'Get official Brazil national and ANBIMA/Febraban banking holidays calendar for any year including movable holidays (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        year: {
          type: 'integer',
          description: '4-digit calendar year between 1900 and 2100 (e.g. 2026). Defaults to current year.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_workdays',
    description: 'Calculate Brazilian ANBIMA banking business days, D+N settlement maturity dates, or check if a date is a banking business day (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        start_date: {
          type: 'string',
          description: 'Start date in YYYY-MM-DD format for interval counting or D+N projection.',
        },
        end_date: {
          type: 'string',
          description: 'End date in YYYY-MM-DD format for business-day interval counting.',
        },
        days: {
          type: 'integer',
          description: 'Integer business days to project (positive for future, negative for past).',
        },
        date: {
          type: 'string',
          description: 'Single date in YYYY-MM-DD format to check whether it is a banking business day.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0050 USDC on Base, Polygon, Arbitrum or Solana), Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_sanctions',
    description: 'Check 5 official Brazil sanctions registries (CGU CEIS, CNEP, CEPIM, Leniency Agreements and MTE Slave Labor List) for a given CNPJ (cached default 0.0050 USDC / 1 credit; live ?fresh=1 0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        cnpj: {
          type: 'string',
          description: '14-digit Brazilian CNPJ number to check against CEIS, CNEP, CEPIM, Leniency Agreements and MTE Lista Suja.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0100 USDC on Base, Polygon, Arbitrum or Solana), x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: ['cnpj'],
    },
  },
  {
    name: 'grid402_simples',
    description: 'Check Brazil Simples Nacional and SIMEI (MEI) tax regime enrollment status for a CNPJ (0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        cnpj: {
          type: 'string',
          description: '14-digit Brazilian CNPJ number for tax regime verification.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0100 USDC on Base, Polygon, Arbitrum or Solana), x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: ['cnpj'],
    },
  },
  {
    name: 'grid402_compliance',
    description: 'Compute consolidated Brazil Compliance Score 360 (0-100) and approval status for a CNPJ cross-checking Receita Federal and CGU (0.0300 USDC / 6 credits). Includes signed _meta provenance and _oracle_proof ECDSA.',
    inputSchema: {
      type: 'object',
      properties: {
        cnpj: {
          type: 'string',
          description: '14-digit Brazilian CNPJ number for 360 compliance scoring.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0300 USDC on Base, Polygon, Arbitrum or Solana), x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: ['cnpj'],
    },
  },
  {
    name: 'grid402_lei',
    description: 'Lookup Global Legal Entity Identifier (ISO 17442) corporate identity via GLEIF across 200+ jurisdictions (0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        lei: {
          type: 'string',
          description: '20-character ISO 17442 LEI code (e.g. "5493006MHB84DD0ZWV18") or legal entity name.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0100 USDC on Base, Polygon, Arbitrum or Solana), Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['lei'],
    },
  },
  {
    name: 'grid402_abn',
    description: 'Australian corporate ABN and ACN register lookup via official ASIC Company Dataset on data.gov.au (CC BY 3.0 AU, corporate entities only; GST status planned for v2) (0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        abn: {
          type: 'string',
          description: '11-digit Australian Business Number (e.g. "53004085616"). Provide abn or acn.',
        },
        acn: {
          type: 'string',
          description: '9-digit Australian Company Number (e.g. "004085616"). Provide abn or acn.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0100 USDC on Base, Polygon, Arbitrum or Solana), Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_ofac',
    description: 'Screen EVM wallet addresses (0x...), LEI codes or legal entities against US Treasury OFAC SDN, UN, EU FSFi, UK OFSI and Australia DFAT Consolidated List (entities only, CC BY 4.0) + Base Mainnet AML risk (0.0200 USDC / 4 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        target: {
          type: 'string',
          description: 'EVM wallet address (0x...), LEI code or legal entity name to screen against OFAC/UN/EU/UK/DFAT lists.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof (0.0200 USDC on Base, Polygon, Arbitrum or Solana), Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['target'],
    },
  },
  {
    name: 'grid402_notarize',
    description: 'Create an M2M cryptographic timestamp and SHA-256 proof-of-existence signed with ECDSA secp256k1 (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        content: {
          type: 'string',
          description: 'Text payload or 64-char hex SHA-256 hash to timestamp and notarize.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: ['content'],
    },
  },
  {
    name: 'grid402_global_markets',
    description: 'Query global exchange settlement calendars (US NYSE/Fed, EU TARGET2, UK LSE, BR B3) and 30+ European Central Bank (ECB) FX reference rates (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        market: {
          type: 'string',
          description: 'Market code: US, EU, UK or BR (default: US).',
        },
        base: {
          type: 'string',
          description: 'Base currency for ECB FX reference rates (default: USD).',
        },
        date: {
          type: 'string',
          description: 'Optional target date in YYYY-MM-DD format.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional payment proof: Multi-Chain USDC tx hash, x402 base64 payload, Session Pass token (pass_g402_...), or "demo" for Sandbox.',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_extract',
    description: 'SSRF-hardened web page URL to clean LLM-ready Markdown extractor for RAG and AI agents, returning title, metadata and absolute links (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        url: {
          type: 'string',
          description: 'Public HTTP or HTTPS web page URL to fetch and convert to clean Markdown.',
        },
        max_chars: {
          type: 'integer',
          description: 'Optional max output character length (500 to 25000; default: 12000).',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional USDC tx hash, Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['url'],
    },
  },
  {
    name: 'grid402_email_verify',
    description: 'Zero-PII B2B email deliverability and risk audit: RFC syntax, DNS MX, SPF, DMARC, disposable domain detection, free provider and role-based score (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        email: {
          type: 'string',
          description: 'Corporate or business email address to audit without persisting PII.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional USDC tx hash, Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['email'],
    },
  },
  {
    name: 'grid402_token_safety',
    description: 'Multi-Chain token security & DEX liquidity audit across Base, Ethereum, Polygon, Arbitrum and Solana via public GoPlus Security + DexScreener APIs, returning deterministic score (0-100), verdict (SAFE/CAUTION/HIGH_RISK/CRITICAL), honeypot/tax flags and signed proof (0.0150 USDC / 3 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        address: {
          type: 'string',
          description: 'Token contract/mint address (EVM 0x... 40 hex chars or Solana Base58).',
        },
        chain: {
          type: 'string',
          description: 'Optional chain: base, ethereum, polygon, arbitrum, or solana (auto-detected for Solana Base58).',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional USDC tx hash, Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['address'],
    },
  },
  {
    name: 'grid402_prediction_markets',
    description: 'Normalized public prediction market odds (0-100% implied probability), 24h volume and liquidity aggregated from Polymarket Gamma and Kalshi Public Trade API v2 with graceful degradation (0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        q: {
          type: 'string',
          description: 'Optional keyword search filter (e.g. "bitcoin", "fed", "election").',
        },
        source: {
          type: 'string',
          description: 'Market source filter: all (default), polymarket, or kalshi.',
        },
        status: {
          type: 'string',
          description: 'Market status filter: active (default) or closed.',
        },
        limit: {
          type: 'integer',
          description: 'Maximum normalized markets to return (1 to 20, default 10).',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional USDC tx hash, Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_sec_company',
    description: 'Query US SEC EDGAR public company profile (CIK, SIC, exchanges, fiscal year end), filtered 10-K/10-Q/8-K filings and optional bounded XBRL financial facts (0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        ticker: {
          type: 'string',
          description: 'US stock ticker symbol (e.g. "AAPL", "MSFT"). Provide ticker or cik.',
        },
        cik: {
          type: 'string',
          description: 'SEC Central Index Key (1 to 10 digits, e.g. "0000320193"). Provide ticker or cik.',
        },
        forms: {
          type: 'string',
          description: 'Optional comma-separated SEC form types to filter (e.g. "10-K,10-Q,8-K").',
        },
        limit: {
          type: 'integer',
          description: 'Maximum filings to return (1 to 25, default 10).',
        },
        include_facts: {
          type: 'boolean',
          description: 'Optional boolean to fetch US-GAAP XBRL metrics (subject to 8 MB response guard).',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional USDC tx hash, Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_vuln_audit',
    description: 'Deterministic vulnerability and active-exploitation audit combining OSV.dev and CISA KEV by package (ecosystem + package + version) or CVE/GHSA ID (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        ecosystem: {
          type: 'string',
          description: 'Package ecosystem (npm, PyPI, Go, Maven, Packagist, crates.io, NuGet, RubyGems) for package mode.',
        },
        package: {
          type: 'string',
          description: 'Package name to audit (e.g. "lodash", "requests").',
        },
        version: {
          type: 'string',
          description: 'Optional specific package version to narrow vulnerability matching.',
        },
        id: {
          type: 'string',
          description: 'Direct vulnerability ID (e.g. "CVE-2021-44228" or "GHSA-..."). Use id OR ecosystem + package.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional USDC tx hash, Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_chain_telemetry',
    description: 'Real-time blockchain RPC telemetry (block/slot, gas/priority fees, RPC latency) combined with DeFiLlama TVL across Base, Ethereum, Polygon, Arbitrum and Solana (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        chain: {
          type: 'string',
          description: 'Target network: base (default), ethereum, polygon, arbitrum or solana.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional USDC tx hash, Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_x402_guard',
    description: 'Stateless non-custodial pre-payment inspection of HTTP 402 v2 challenges: anti-SSRF, canonical Base USDC, payTo pinning, price ceiling, prompt injection, and optional local sanctions/token enrichment (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        paymentRequiredHeader: {
          type: 'string',
          description: 'Optional Base64 PAYMENT-REQUIRED v2 header.',
        },
        challenge: {
          type: 'object',
          description: 'Optional decoded x402 v2 PaymentRequired JSON object.',
        },
        targetUrl: {
          type: 'string',
          description: 'Optional target URL being requested by the agent.',
        },
        policy: {
          type: 'object',
          description: 'Optional policy (maxAmountAtomic, expectedPayTo, trustedPayTo, blocklistDomains, blocklistPayTo).',
        },
        enrich: {
          type: 'boolean',
          description: 'Optional enrichment with local sanctions index and token-safety.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional USDC tx hash, Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_batch',
    description: 'Execute 1 to 5 paid Grid402 data services in a single HTTP POST call (max 2 items in sandbox/demo). Dynamically priced as the exact sum of item fees, with automatic Session Pass partial refund on sub-item failures.',
    inputSchema: {
      type: 'object',
      properties: {
        items: {
          type: 'array',
          description: 'List of 1 to 5 sub-requests: [{"service":"dns","params":{"domain":"base.org"}}]. Recursive/admin services (batch, pass, verify, summary) are blocked.',
          items: {
            type: 'object',
            properties: {
              service: {
                type: 'string',
                description: 'Paid data service slug (e.g. dns, token-safety, prediction-markets, cnpj, extract, email-verify).',
              },
              params: {
                type: 'object',
                description: 'Query/parameters object passed to the sub-service.',
              },
            },
            required: ['service'],
          },
        },
        idempotency_key: {
          type: 'string',
          description: 'Optional Idempotency-Key header for safe retries without duplicate billing (300s TTL).',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional USDC tx hash, Session Pass token (pass_g402_...), or "demo".',
        },
      },
      required: ['items'],
    },
  },
  {
    name: 'grid402_pass',
    description: 'Issue an x402 prepaid Session Pass (Starter 2 USDC = 400 credits/180d, Pro 5 USDC = 1,200 credits/180d, Fleet 20 USDC = 6,000 credits/365d; 1 credit = 0.0050 USDC) or check pass status.',
    inputSchema: {
      type: 'object',
      properties: {
        status: {
          type: 'string',
          description: 'Optional existing pass_g402_... token for free balance and status lookup.',
        },
        payment_tx_hash: {
          type: 'string',
          description: 'Optional Multi-Chain USDC payment proof (Base, Polygon, Arbitrum, Optimism, Ethereum or Solana) to issue a new Session Pass.',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_pass_balance',
    description: 'Free real-time lookup of Session Pass credit balance, expiration and Spend Controls (daily_credit_limit, credits_used_today, allowed_endpoints).',
    inputSchema: {
      type: 'object',
      properties: {
        token: {
          type: 'string',
          description: 'Session Pass token (pass_g402_...) to inspect (or uses GRID402_SESSION_PASS env var).',
        },
      },
      required: [],
    },
  },
  {
    name: 'grid402_verify',
    description: 'Stateless cryptographic verification of an _oracle_proof ECDSA secp256k1 signature on any Grid402 API response (free).',
    inputSchema: {
      type: 'object',
      properties: {
        payload: {
          type: 'string',
          description: 'Serialized JSON API response containing the _oracle_proof block to verify.',
        },
      },
      required: ['payload'],
    },
  },
  {
    name: 'grid402_decripto_consolidate',
    description: 'Stateless DeCripto (IN RFB 2.291/2025) USDC consolidation across Base, Polygon, Arbitrum, and Solana with BCB PTAX BRL conversion (ECB Frankfurter historical fallback), explicit coverage_status (complete/partial), HTTP 503 fail-closed on total outage, and R$ 35,000 threshold check.',
    inputSchema: {
      type: 'object',
      properties: {
        wallets: {
          type: 'array',
          items: { type: 'string' },
          description: 'List of EVM (0x...) or Solana wallet addresses.',
        },
        period: {
          type: 'string',
          description: 'Monthly period in YYYY-MM format.',
        },
        profile: {
          type: 'string',
          enum: ['PF', 'PJ'],
          description: 'Taxpayer profile: PF or PJ (default: PF).',
        },
        networks: {
          type: 'array',
          items: { type: 'string', enum: ['base', 'polygon', 'arbitrum', 'solana'] },
          description: 'Optional subset of networks to query.',
        },
      },
      required: ['wallets', 'period'],
    },
  },
  {
    name: 'grid402_tcu_inidoneos',
    description: 'TCU art. 46 Law 8.443/1992 debarment screening for Brazilian legal entities (Zero-PII Entity-Only via CGU/CEIS official index; cached 0.0050 USDC / 1 credit, live ?fresh=1 0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        cnpj: { type: 'string', description: '14-digit Brazilian CNPJ number.' },
        fresh: { type: 'boolean', description: 'Optional live refresh bypass (2 credits).' },
        payment_tx_hash: { type: 'string', description: 'Optional Base txHash or Session Pass token.' },
      },
      required: ['cnpj'],
    },
  },
  {
    name: 'grid402_cvm_participants',
    description: 'CVM publicly traded company registry lookup by CNPJ via dados.cvm.gov.br (cached 0.0050 USDC / 1 credit, live ?fresh=1 0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        cnpj: { type: 'string', description: '14-digit Brazilian CNPJ number.' },
        fresh: { type: 'boolean', description: 'Optional live refresh bypass (2 credits).' },
        payment_tx_hash: { type: 'string', description: 'Optional Base txHash or Session Pass token.' },
      },
      required: ['cnpj'],
    },
  },
  {
    name: 'grid402_bcb_proibidos',
    description: 'BCB Olinda OData QGP and QGI corporate penalties screening by CNPJ (strictly Entity-Only, CPFs excluded; cached 0.0050 USDC / 1 credit, live ?fresh=1 0.0100 USDC / 2 credits).',
    inputSchema: {
      type: 'object',
      properties: {
        cnpj: { type: 'string', description: '14-digit Brazilian CNPJ number.' },
        fresh: { type: 'boolean', description: 'Optional live refresh bypass (2 credits).' },
        payment_tx_hash: { type: 'string', description: 'Optional Base txHash or Session Pass token.' },
      },
      required: ['cnpj'],
    },
  },
  {
    name: 'grid402_cnj_extract',
    description: 'Transient in-memory extractor and Module 97-10 validator for Brazilian CNJ lawsuit numbers (Resolução CNJ 65/2008) with court decoding and zero retention (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        text: { type: 'string', description: 'Raw text up to 50 KB to extract and validate CNJ numbers in RAM.' },
        payment_tx_hash: { type: 'string', description: 'Optional Base txHash or Session Pass token.' },
      },
      required: ['text'],
    },
  },
  {
    name: 'grid402_monetary_correction',
    description: 'Compounded Brazilian official monetary adjustment via BCB SGS (ipca, inpc, igpm, igpdi, selic, tr) between YYYY-MM-DD dates (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        amount: { type: 'number', description: 'Positive initial BRL amount.' },
        index: { type: 'string', enum: ['ipca', 'inpc', 'igpm', 'igpdi', 'selic', 'tr'], description: 'Official BCB SGS index.' },
        start_date: { type: 'string', description: 'Start date (YYYY-MM-DD).' },
        end_date: { type: 'string', description: 'End date (YYYY-MM-DD).' },
        payment_tx_hash: { type: 'string', description: 'Optional Base txHash or Session Pass token.' },
      },
      required: ['amount', 'index', 'start_date', 'end_date'],
    },
  },
  {
    name: 'grid402_ddd_anatel',
    description: 'Official Anatel PGCN area code lookup by DDD (11-99), state (UF) or municipality with IBGE codes (0.0050 USDC / 1 credit).',
    inputSchema: {
      type: 'object',
      properties: {
        ddd: { type: 'string', description: '2-digit Brazilian area code (e.g. 11).' },
        uf: { type: 'string', description: '2-letter Brazilian state code (e.g. SP).' },
        municipio: { type: 'string', description: 'Municipality name search (e.g. Campinas).' },
        payment_tx_hash: { type: 'string', description: 'Optional Base txHash or Session Pass token.' },
      },
      required: [],
    },
  },
];

/**
 * Despachante de requisição HTTP com liquidação automática de desafio x402
 */
export const CHECKOUT_OPTIONS = {
  credit_card_usd: {
    portal_url: 'https://grid402.online/pass',
    starter_1000_credits: 'https://grid402.online/pass?tier=starter_usd ($5.00 USD via Card / Apple Pay = 1,000 credits, 180 days)',
    pro_monthly_3500_credits: 'https://grid402.online/pass?tier=pro_monthly_usd ($15/mo USD subscription = 3,500 credits/mo)',
    fleet_monthly_15000_credits: 'https://grid402.online/pass?tier=fleet_monthly_usd ($49/mo USD subscription = 15,000 credits/mo)',
    how_to_use: 'Direct USD card checkout at https://grid402.online/pass ($5 Starter / $15/mo Pro / $49/mo Fleet). Set GRID402_SESSION_PASS=pass_g402_... or Authorization: Bearer pass_g402_... for <15ms calls without a private key.',
  },
  pix_instant_brl: {
    micro_50_credits: 'https://grid402.online/pass?tier=micro&autopix=1 (R$ 4.90 via Pix = 50 credits, 90 days)',
    starter_400_credits: 'https://grid402.online/pass?tier=starter&autopix=1 (R$ 12.00 via Pix = 400 credits, 180 days)',
    pro_1200_credits: 'https://grid402.online/pass?tier=pro&autopix=1 (R$ 29.00 via Pix = 1,200 credits, 180 days)',
    fleet_6000_credits: 'https://grid402.online/pass?tier=fleet&autopix=1 (R$ 115.00 via Pix = 6,000 credits, 365 days)',
    how_to_use: 'Purchase a Session Pass via Pix and set GRID402_SESSION_PASS=pass_g402_... or Authorization: Bearer pass_g402_... for <15ms calls.',
  },
  web3_multichain_usdc: {
    networks: 'Base, Polygon, Arbitrum, and Solana SPL USDC',
    how_to_use: 'Set GRID402_PRIVATE_KEY (EVM) or GRID402_SOLANA_PRIVATE_KEY (Solana) and GRID402_PAYMENT_NETWORK=base|polygon|arbitrum|solana.',
  },
  rapidapi_credit_card_usd: {
    note: 'RapidAPI marketplace alternative (prefer direct credit_card_usd at https://grid402.online/pass).',
    plans: 'PRO $9.90/mo (1,500 calls) | ULTRA $29.00/mo (6,000 calls) | MEGA $79.00/mo (25,000 calls)',
    all_35_apis: 'https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities',
    web_markdown_email_network: 'https://rapidapi.com/oliveiratc/api/grid402-web-to-markdown-email-verify-network-utilities',
    brazil_kyb_cnpj_anbima: 'https://rapidapi.com/oliveiratc/api/brazil-kyb-cnpj-cgu-sanctions-anbima-workdays-api',
  },
};

export function isTruthyEnvFlag(value) {
  return ['1', 'true', 'yes', 'on'].includes(String(value || '').trim().toLowerCase());
}

/**
 * Resolve autoTrial (default: false; opt-in explícito via options.autoTrial, GRID402_AUTO_TRIAL=1 ou GRID402_DEMO=1).
 */
export function resolveAutoTrialEnabled(env = process.env, options = {}) {
  if (options.autoTrial !== undefined) {
    return Boolean(options.autoTrial);
  }
  return isTruthyEnvFlag(env?.GRID402_AUTO_TRIAL) || isTruthyEnvFlag(env?.GRID402_DEMO);
}

/**
 * Extrai aviso legível de saldo baixo do Session Pass a partir dos headers HTTP da API.
 * Retorna null quando o header X-Pass-Low-Balance não for "true".
 */
export function buildLowBalanceNotice(headers) {
  if (!headers || typeof headers.get !== 'function') {
    return null;
  }
  const lowBalance = String(headers.get('x-pass-low-balance') || '').trim().toLowerCase();
  if (lowBalance !== 'true') {
    return null;
  }
  const rawRemaining = headers.get('x-pass-remaining') ?? headers.get('x-pass-credits-remaining');
  const parsedRemaining = rawRemaining !== null && rawRemaining !== '' ? Number.parseInt(String(rawRemaining), 10) : null;
  const creditsRemaining = Number.isFinite(parsedRemaining) ? parsedRemaining : null;
  const rawTotal = headers.get('x-pass-total');
  const parsedTotal = rawTotal !== null && rawTotal !== '' ? Number.parseInt(String(rawTotal), 10) : null;
  const creditsTotal = Number.isFinite(parsedTotal) ? parsedTotal : null;
  const topupUrl = String(headers.get('x-pass-topup-url') || 'https://grid402.online/pass').trim() || 'https://grid402.online/pass';

  const remainingLabel = creditsRemaining !== null
    ? (creditsRemaining === 1 ? 'resta 1 crédito' : `restam ${creditsRemaining} créditos`)
    : 'saldo baixo';

  return {
    low_balance: true,
    credits_remaining: creditsRemaining,
    ...(creditsTotal !== null ? { credits_total: creditsTotal } : {}),
    topup_url: topupUrl,
    warning: `Aviso de saldo baixo no Session Pass: ${remainingLabel}. Recarregue em ${topupUrl} para evitar interrupções.`,
  };
}

export async function executeGrid402Request(service, rawParams = {}, options = {}) {
  // Valida e filtra propriedades estritamente contra o schema da ferramenta MCP
  const toolDef = MCP_TOOLS_DEFINITIONS.find(t => t.name === `grid402_${service}` || t.name === service);
  const allowedProps = toolDef?.inputSchema?.properties ? Object.keys(toolDef.inputSchema.properties) : null;
  const params = {};
  if (allowedProps && Array.isArray(allowedProps)) {
    for (const key of allowedProps) {
      if (rawParams && Object.prototype.hasOwnProperty.call(rawParams, key)) {
        params[key] = rawParams[key];
      }
    }
  } else {
    Object.assign(params, rawParams || {});
  }

  const endpoint = (options.endpoint || DEFAULT_ENDPOINT).replace(/\/$/, '');
  if (!endpoint.startsWith('https://') && !endpoint.startsWith('http://127.0.0.1') && !endpoint.startsWith('http://localhost')) {
    throw new Error(`Endpoint inseguro rejeitado: ${endpoint}. Grid402 requer conexão HTTPS.`);
  }
  const paymentNetwork = options.network || params.payment_network || process.env.GRID402_PAYMENT_NETWORK || null;
  const solanaPrivateKey = options.solanaPrivateKey || process.env.GRID402_SOLANA_PRIVATE_KEY || null;
  const privateKey = options.privateKey
    || (String(paymentNetwork || '').toLowerCase() === 'solana' && solanaPrivateKey ? solanaPrivateKey : null)
    || process.env.GRID402_PRIVATE_KEY
    || solanaPrivateKey
    || null;
  const preferredRpc = options.rpcUrl || process.env.GRID402_RPC_URL || process.env.GRID402_BASE_RPC_URL || null;

  let path = '';
  const queryParams = new URLSearchParams();

  switch (service) {
    case 'summary':
      path = '/status';
      break;
    case 'forex':
      path = '/api/v1/forex';
      break;
    case 'crypto':
      path = '/api/v1/crypto';
      break;
    case 'dns':
      path = '/api/v1/dns';
      if (params.domain) queryParams.set('domain', params.domain);
      break;
    case 'ssl':
      path = '/api/v1/ssl';
      if (params.host) queryParams.set('host', params.host);
      break;
    case 'asn':
      path = '/api/v1/asn';
      if (params.ip) queryParams.set('ip', params.ip);
      break;
    case 'domain-audit':
    case 'domain_audit':
      path = '/api/v1/domain-audit';
      if (params.domain) queryParams.set('domain', params.domain);
      break;
    case 'kyb-audit':
    case 'kyb_audit':
      path = '/api/v1/kyb-audit';
      if (params.cnpj) queryParams.set('cnpj', params.cnpj);
      break;
    case 'dossier':
    case 'get_dossier_360':
      path = '/api/v1/dossier';
      if (params.cnpj) queryParams.set('cnpj', params.cnpj);
      break;
    case 'market-snapshot':
    case 'market_snapshot':
      path = '/api/v1/market-snapshot';
      break;
    case 'cep':
      path = '/api/v1/cep';
      if (params.code) queryParams.set('code', params.code);
      break;
    case 'cnpj':
      path = '/api/v1/cnpj';
      if (params.cnpj) queryParams.set('cnpj', params.cnpj);
      break;
    case 'indicators':
      path = '/api/v1/indicators';
      break;
    case 'bcb-sgs':
      path = '/api/v1/bcb-sgs';
      if (params.series !== undefined && params.series !== null) queryParams.set('series', String(params.series));
      if (params.last !== undefined && params.last !== null) queryParams.set('last', String(params.last));
      if (params.start) queryParams.set('start', params.start);
      if (params.end) queryParams.set('end', params.end);
      break;
    case 'inflation-br':
      path = '/api/v1/inflation-br';
      break;
    case 'macro-br':
      path = '/api/v1/macro-br';
      break;
    case 'holidays':
      path = '/api/v1/holidays';
      if (params.year) queryParams.set('year', params.year);
      break;
    case 'workdays':
      path = '/api/v1/workdays';
      if (params.start_date || params.startDate) queryParams.set('start_date', params.start_date || params.startDate);
      if (params.end_date || params.endDate) queryParams.set('end_date', params.end_date || params.endDate);
      if (params.days !== undefined) {
        if (params.days !== null) {
          queryParams.set('days', params.days);
        }
      }
      if (params.date) queryParams.set('date', params.date);
      break;
    case 'sanctions':
      path = '/api/v1/sanctions';
      if (params.cnpj) queryParams.set('cnpj', params.cnpj);
      break;
    case 'simples':
      path = '/api/v1/simples';
      if (params.cnpj) queryParams.set('cnpj', params.cnpj);
      break;
    case 'compliance':
      path = '/api/v1/compliance';
      if (params.cnpj) queryParams.set('cnpj', params.cnpj);
      break;
    case 'lei':
      path = '/api/v1/lei';
      if (params.lei) queryParams.set('lei', params.lei);
      break;
    case 'abn':
      path = '/api/v1/abn';
      if (params.abn) queryParams.set('abn', params.abn);
      if (params.acn) queryParams.set('acn', params.acn);
      break;
    case 'ofac':
      path = '/api/v1/ofac';
      if (params.target) queryParams.set('target', params.target);
      break;
    case 'notarize':
      path = '/api/v1/notarize';
      if (params.content) queryParams.set('content', params.content);
      break;
    case 'global-markets':
    case 'global_markets':
      path = '/api/v1/global-markets';
      if (params.market) queryParams.set('market', params.market);
      if (params.base) queryParams.set('base', params.base);
      if (params.date) queryParams.set('date', params.date);
      break;
    case 'extract':
      path = '/api/v1/extract';
      if (params.url) queryParams.set('url', params.url);
      if (params.max_chars !== undefined && params.max_chars !== null) queryParams.set('max_chars', String(params.max_chars));
      break;
    case 'email-verify':
    case 'email_verify':
      path = '/api/v1/email-verify';
      break;
    case 'token-safety':
    case 'token_safety':
      path = '/api/v1/token-safety';
      if (params.address) queryParams.set('address', params.address);
      if (params.chain) queryParams.set('chain', params.chain);
      break;
    case 'prediction-markets':
    case 'prediction_markets':
      path = '/api/v1/prediction-markets';
      if (params.q) queryParams.set('q', params.q);
      if (params.source) queryParams.set('source', params.source);
      if (params.status) queryParams.set('status', params.status);
      if (params.limit !== undefined && params.limit !== null) queryParams.set('limit', String(params.limit));
      break;
    case 'sec-company':
    case 'sec_company':
      path = '/api/v1/sec-company';
      if (params.ticker) queryParams.set('ticker', params.ticker);
      if (params.cik) queryParams.set('cik', params.cik);
      if (params.forms) queryParams.set('forms', params.forms);
      if (params.limit !== undefined && params.limit !== null) queryParams.set('limit', String(params.limit));
      if (params.include_facts !== undefined && params.include_facts !== null) queryParams.set('include_facts', String(params.include_facts));
      break;
    case 'vuln-audit':
    case 'vuln_audit':
      path = '/api/v1/vuln-audit';
      if (params.ecosystem) queryParams.set('ecosystem', params.ecosystem);
      if (params.package) queryParams.set('package', params.package);
      if (params.version) queryParams.set('version', params.version);
      if (params.id) queryParams.set('id', params.id);
      break;
    case 'chain-telemetry':
    case 'chain_telemetry':
      path = '/api/v1/chain-telemetry';
      if (params.chain) queryParams.set('chain', params.chain);
      break;
    case 'x402-guard':
    case 'x402_guard':
      path = '/api/v1/x402-guard';
      break;
    case 'decripto':
    case 'decripto_consolidate':
      path = '/api/v1/decripto';
      break;
    case 'tcu-inidoneos':
    case 'tcu_inidoneos':
      path = '/api/v1/tcu-inidoneos';
      if (params.cnpj) queryParams.set('cnpj', params.cnpj);
      if (params.fresh) queryParams.set('fresh', '1');
      break;
    case 'cvm-participants':
    case 'cvm_participants':
      path = '/api/v1/cvm-participants';
      if (params.cnpj) queryParams.set('cnpj', params.cnpj);
      if (params.fresh) queryParams.set('fresh', '1');
      break;
    case 'bcb-proibidos':
    case 'bcb_proibidos':
      path = '/api/v1/bcb-proibidos';
      if (params.cnpj) queryParams.set('cnpj', params.cnpj);
      if (params.fresh) queryParams.set('fresh', '1');
      break;
    case 'cnj-extract':
    case 'cnj_extract':
      path = '/api/v1/cnj-extract';
      break;
    case 'monetary-correction':
    case 'monetary_correction':
      path = '/api/v1/monetary-correction';
      if (params.amount !== undefined) queryParams.set('amount', String(params.amount));
      if (params.index) queryParams.set('index', params.index);
      if (params.start_date) queryParams.set('start_date', params.start_date);
      if (params.end_date) queryParams.set('end_date', params.end_date);
      break;
    case 'ddd-anatel':
    case 'ddd_anatel':
      path = '/api/v1/ddd-anatel';
      if (params.ddd) queryParams.set('ddd', params.ddd);
      if (params.uf) queryParams.set('uf', params.uf);
      if (params.municipio) queryParams.set('municipio', params.municipio);
      break;
    case 'batch':
      path = '/api/v1/batch';
      break;
    case 'pass':
      path = '/api/v1/pass';
      if (params.status) queryParams.set('status', params.status);
      break;
    case 'pass-balance':
    case 'pass_balance':
      path = '/api/v1/pass/balance';
      if (params.token) queryParams.set('token', params.token);
      break;
    case 'verify':
      path = '/api/v1/verify';
      break;
    default:
      throw new Error(`Servico desconhecido: ${service}`);
  }

  // Verificacao de oraculo via POST sem estado
  if (service === 'verify') {
    const postPayload = typeof params.payload === 'string' ? params.payload : JSON.stringify(params.payload || params);
    const verifyRes = await fetch(`${endpoint}/api/v1/verify`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'User-Agent': 'Grid402-MCP-Server/2.4.0',
      },
      body: postPayload,
    });
    return await verifyRes.json();
  }

  const queryString = queryParams.toString();
  const url = `${endpoint}${path}${queryString ? '?' + queryString : ''}`;
  const isBatchPost = service === 'batch';
  const isEmailVerifyPost = service === 'email-verify' || service === 'email_verify';
  const isGuardPost = service === 'x402-guard' || service === 'x402_guard';
  const isDecriptoPost = service === 'decripto' || service === 'decripto_consolidate';
  const isCnjPost = service === 'cnj-extract' || service === 'cnj_extract';
  const isJsonPost = isBatchPost || isEmailVerifyPost || isGuardPost || isDecriptoPost || isCnjPost;
  const postBodyStr = isBatchPost
    ? JSON.stringify({ items: Array.isArray(params.items) ? params.items : [] })
    : (isEmailVerifyPost
      ? JSON.stringify({ email: params.email || '' })
      : (isGuardPost
        ? JSON.stringify({
          ...(params.paymentRequiredHeader !== undefined ? { paymentRequiredHeader: params.paymentRequiredHeader } : {}),
          ...(params.challenge !== undefined ? { challenge: params.challenge } : {}),
          ...(params.targetUrl !== undefined ? { targetUrl: params.targetUrl } : {}),
          ...(params.policy !== undefined ? { policy: params.policy } : {}),
          ...(params.enrich !== undefined ? { enrich: Boolean(params.enrich) } : {}),
        })
        : (isDecriptoPost
          ? JSON.stringify({
            wallets: Array.isArray(params.wallets) ? params.wallets : params.wallets,
            period: params.period,
            ...(params.profile !== undefined ? { profile: params.profile } : {}),
            ...(params.networks !== undefined ? { networks: params.networks } : {}),
          })
          : (isCnjPost
            ? JSON.stringify({ text: String(params.text ?? '') })
            : undefined))));

  const headers = {
    'Accept': 'application/json',
    'User-Agent': 'Grid402-MCP-Server/2.4.0',
    'X-Grid402-Channel': 'mcp',
  };
  if (isJsonPost) {
    headers['Content-Type'] = 'application/json';
  }

  if (params.idempotency_key) {
    headers['Idempotency-Key'] = String(params.idempotency_key);
  }

  const isPassService = service === 'pass';
  const isExplicitlyNotSandbox = process.env.GRID402_SANDBOX === 'false' || process.env.GRID402_SANDBOX === '0';
  const isExplicitSandbox = isTruthyEnvFlag(process.env.GRID402_SANDBOX) || isTruthyEnvFlag(process.env.GRID402_DEMO);
  const autoTrialEnabled = resolveAutoTrialEnabled(process.env, options);
  const useAutoTrial = Boolean(
    !isPassService &&
    autoTrialEnabled &&
    !params.payment_tx_hash &&
    !process.env.GRID402_SESSION_PASS &&
    !privateKey &&
    !isExplicitlyNotSandbox
  );

  if (params.payment_tx_hash) {
    const manualProof = String(params.payment_tx_hash).trim();
    const manualLower = manualProof.toLowerCase();
    if (isPassService && (manualLower === 'demo' || manualLower === 'sandbox' || manualLower.startsWith('pass_g402_'))) {
      return {
        payment_required: true,
        error: 'PassPaymentModeForbidden',
        message: 'grid402_pass requires real USDC payment (x402 or on-chain txHash). Sandbox/demo mode and existing Session Passes cannot be used to issue a new pass.',
        checkout_options: CHECKOUT_OPTIONS,
      };
    }
    headers['X-Payment'] = manualProof;
  } else if (process.env.GRID402_SESSION_PASS && !isPassService) {
    headers['X-Payment'] = process.env.GRID402_SESSION_PASS.trim();
  } else if (!isPassService && (isExplicitSandbox || useAutoTrial)) {
    headers['X-Payment'] = 'demo';
  }

  // 1. Primeira tentativa de requisição
  const fetchInit = isJsonPost
    ? { method: 'POST', headers, body: postBodyStr, redirect: 'error' }
    : { headers, redirect: 'error' };
  const response = await fetch(url, fetchInit);

  if (response.status === 200) {
    const data = await response.json();
    const lowBalanceNotice = buildLowBalanceNotice(response.headers);
    if (data && typeof data === 'object' && !Array.isArray(data)) {
      const enriched = { ...data };
      if (lowBalanceNotice) {
        enriched._pass_low_balance_notice = lowBalanceNotice;
      }
      if (useAutoTrial) {
        const rem = data?.sandbox_info?.quota_remaining_today ?? null;
        enriched._trial_upgrade_notice = {
          mode: 'FREE_DAILY_TRIAL (3 queries/day per IP)',
          remaining_free_queries_today: rem,
          upgrade_credit_card_usd: CHECKOUT_OPTIONS.credit_card_usd.starter_1000_credits,
          upgrade_instant_pix_brl: CHECKOUT_OPTIONS.pix_instant_brl.starter_400_credits,
          upgrade_rapidapi_usd: CHECKOUT_OPTIONS.rapidapi_credit_card_usd.all_35_apis,
          upgrade_session_pass_portal: 'https://grid402.online/pass',
        };
      }
      return enriched;
    }
    return data;
  }

  // 1.1 Se atingiu o limite diário de 3 consultas grátis do Sandbox (HTTP 429), devolve paywall estruturado com links Pix, RapidAPI e Web3
  if (response.status === 429) {
    const limitData = await response.json().catch(() => ({}));
    return {
      ...limitData,
      payment_required: true,
      error: limitData.error || 'SandboxRateLimitExceeded',
      message: limitData.message || 'Your daily free sandbox quota (3 requests/day) has been reached. Continue immediately with x402 USDC payment, a prepaid Session Pass (USDC or Pix/Card), or RapidAPI:',
      checkout_options: CHECKOUT_OPTIONS,
    };
  }

  // 2. Se retornou 402 Payment Required
  if (response.status === 402) {
    const challenge = await response.json();

    // Bloqueia auto-liquidação on-chain com fundos reais se estiver em Sandbox, se forneceu payment_tx_hash ou Session Pass
    const hasExistingSessionPass = Boolean(process.env.GRID402_SESSION_PASS);
    const hasManualProof = Boolean(params.payment_tx_hash);
    const allowAutoSettle = privateKey && !isExplicitSandbox && !hasManualProof && !hasExistingSessionPass;

    // Se temos uma chave privada configurada (EVM ou Solana) e não estamos em modo Sandbox ou com passe ativo, tenta pagamento Multi-Chain automático
    if (allowAutoSettle) {
      try {
        const paymentResult = await settleX402Payment(challenge, privateKey, preferredRpc, {
          network: paymentNetwork,
          gasless: options.gasless,
        });

        // Refaz a requisição com o comprovante Multi-Chain (Base, Polygon, Arbitrum ou Solana)
        const proofValue = paymentResult.paymentHeader || paymentResult.txHash;
        if (paymentResult.mode === 'x402_gasless') {
          headers['PAYMENT-SIGNATURE'] = proofValue;
        }
        headers['X-Payment'] = proofValue;
        if (paymentResult.network && paymentResult.network !== 'base') {
          headers['X-Payment-Network'] = paymentResult.network;
        }
        const retryFetchInit = isJsonPost
          ? { method: 'POST', headers, body: postBodyStr, redirect: 'error' }
          : { headers, redirect: 'error' };
        const retryResponse = await fetch(url, retryFetchInit);

        if (retryResponse.status === 200) {
          const data = await retryResponse.json();
          return {
            ...data,
            _x402_settlement: {
              status: paymentResult.mode === 'x402_gasless' ? 'SETTLED_VIA_FACILITATOR' : 'CONFIRMED_ON_CHAIN',
              network: paymentResult.networkName || 'Base',
              tx_hash: paymentResult.txHash,
              block_number: paymentResult.blockNumber,
              amount_usdc: paymentResult.amountUsdc,
            },
          };
        }

        // Nunca mascarar erro pós-pagamento com mensagem genérica de 402
        const retryRawBody = await retryResponse.text().catch(() => '');
        let retryParsedBody = retryRawBody;
        try {
          retryParsedBody = retryRawBody ? JSON.parse(retryRawBody) : null;
        } catch {
          // mantém texto bruto
        }
        return {
          payment_required: retryResponse.status === 402,
          payment_attempted: true,
          error: `Post-payment request failed with HTTP ${retryResponse.status}`,
          http_status: retryResponse.status,
          tx_hash: paymentResult.txHash,
          network: paymentResult.networkName || paymentResult.network || 'Base',
          settlement_mode: paymentResult.mode,
          amount_usdc: paymentResult.amountUsdc,
          server_response: retryParsedBody,
        };
      } catch (payError) {
        return {
          payment_required: true,
          error: `Falha na liquidação automática do pagamento x402: ${payError.message}`,
          challenge,
        };
      }
    }

    // Se não há chave privada ou session pass configurados, retorna o desafio de pagamento estruturado com checkout Cartão USD nativo, Pix BRL, RapidAPI e Web3
    return {
      payment_required: true,
      message: 'Esta consulta requer micropagamento em USDC Multi-Chain (Base, Polygon, Arbitrum ou Solana), Session Pass pré-pago (Cartão USD / Apple Pay ou Pix BRL) ou assinatura RapidAPI.',
      challenge,
      checkout_options: CHECKOUT_OPTIONS,
      instructions: 'Opções de acesso imediato: (1) Cartão Internacional / Apple Pay em USD direto em https://grid402.online/pass ($5 Starter = 1.000 cr | $15/mo Pro = 3.500 cr/mês | $49/mo Fleet = 15.000 cr/mês) e defina GRID402_SESSION_PASS=pass_g402_...; (2) Pix BRL em 10s (Micro R$ 4,90 = 50 cr ou Starter R$ 12 = 400 cr): https://grid402.online/pass?tier=micro&autopix=1; (3) Auto-liquidação x402 Multi-Chain: defina GRID402_PRIVATE_KEY (Base/Polygon/Arbitrum) ou GRID402_SOLANA_PRIVATE_KEY (Solana SPL USDC); (4) Alternativa RapidAPI ($9.90/mês): https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities; (5) Teste grátis (3/dia): defina GRID402_SANDBOX=true.',
    };
  }

  const errText = await response.text();
  try {
    return JSON.parse(errText);
  } catch {
    throw new Error(`Erro na API Grid402 (HTTP ${response.status}): ${errText}`);
  }
}
