/**
 * Tipos e Interfaces do Plugin Grid402 para ElizaOS
 */

export interface Grid402PluginConfig {
  baseUrl?: string;
  passToken?: string;
  sandbox?: boolean;
}

export interface Grid402Response<T = any> {
  success?: boolean;
  status: string | number;
  timestamp: string;
  data?: T;
  _oracle_proof?: {
    signature: string;
    signer: string;
    hash: string;
  };
  [key: string]: any;
}

export interface ForexResult {
  base: string;
  rates: Record<string, number>;
  source: string;
  timestamp: string;
}

export interface CryptoResult {
  tickers: Record<string, {
    price_usd: number;
    price_brl?: number;
    change_24h_pct?: number;
  }>;
  timestamp: string;
}

export interface SanctionsResult {
  target: string;
  sanctioned: boolean;
  risk_level: 'LOW' | 'MEDIUM' | 'HIGH' | 'CRITICAL';
  compliance_decision: 'APPROVE_TRANSACTION' | 'MANUAL_REVIEW' | 'BLOCK_TRANSACTION';
  matched_lists: string[];
}

export interface LeiResult {
  lei: string;
  legal_name: string;
  status: string;
  jurisdiction: string;
}

export interface CnpjResult {
  cnpj: string;
  razao_social: string;
  situacao_cadastral: string;
  cnae_principal: string;
  uf: string;
}

export interface Grid402RequestOptions {
  method?: 'GET' | 'POST';
  body?: Record<string, any>;
  headers?: Record<string, string>;
}

export interface BatchItem {
  service: string;
  params?: Record<string, any>;
}

export interface TokenSafetyResult {
  chain: string;
  address: string;
  risk_score: number;
  verdict: 'SAFE' | 'CAUTION' | 'HIGH_RISK' | 'CRITICAL';
  is_honeypot?: boolean;
  liquidity_usd?: number;
}

export interface PredictionMarketsResult {
  count: number;
  markets: Array<{
    source: string;
    question: string;
    yes_probability?: number;
    volume_24h_usd?: number;
    liquidity_usd?: number;
  }>;
}

export interface SecCompanyResult {
  cik: string;
  ticker?: string;
  name: string;
  filings?: Array<{ form: string; filing_date: string; accession_number?: string }>;
}

export interface VulnAuditResult {
  verdict: string;
  vulnerability_count: number;
  cisa_kev_count?: number;
  vulnerabilities?: Array<{ id: string; severity?: string; in_cisa_kev?: boolean }>;
}

export interface ChainTelemetryResult {
  chain: string;
  block_height?: number | string;
  tvl_usd?: number;
  rpc_latency_ms?: number;
}

export interface BatchResult {
  batch_summary?: {
    total_items: number;
    succeeded: number;
    failed: number;
    total_credits_charged?: number;
  };
  results: Array<Record<string, any>>;
}

