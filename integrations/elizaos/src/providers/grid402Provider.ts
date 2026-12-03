/**
 * Provider de Contexto do Grid402 para o Runtime do ElizaOS
 */

import { DEFAULT_GRID402_BASE_URL, resolveGrid402PassToken } from '../client.js';

export const grid402Provider = {
  get: async (runtime: any, _message: any, _state?: any) => {
    const passToken = resolveGrid402PassToken(runtime);
    const hasPass = Boolean(passToken && passToken.startsWith('pass_g402_'));

    return `[Grid402 Network Intelligence Context]
Hub: Grid402 (M2M Open Data & Network Utilities Oracle)
Endpoint Base: ${DEFAULT_GRID402_BASE_URL}
Network: Base Mainnet (Chain ID 8453)
Settlement Protocol: HTTP x402 in USDC (0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913)
Session Pass Status: ${hasPass ? 'ACTIVE (Fast-track <15ms latency)' : 'NOT_CONFIGURED (Requires x402 on-chain or Sandbox mode)'}
Active Endpoints Available: Token Safety (/token-safety), Prediction Markets (/prediction-markets), SEC EDGAR (/sec-company), Vuln Audit OSV+KEV (/vuln-audit), Chain Telemetry (/chain-telemetry), Multi-Service Batch (POST /batch), Zero-PII Email Verify (POST /email-verify), Forex (USD/EUR/BRL), Crypto Tickers, Global Markets (ECB), OFAC/UN/EU/UK/DFAT Sanctions, GLEIF LEI Worldwide, CNPJ & KYB 360 Dossier, CEP, DNS, SSL, BGP/ASN, Workdays, Indicators (Selic/CDI/IPCA).`;
  }
};

