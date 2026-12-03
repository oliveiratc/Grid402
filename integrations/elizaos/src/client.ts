/**
 * Cliente HTTP para a API Grid402 com suporte a Session Pass e x402
 */

import {
  BatchItem,
  BatchResult,
  ChainTelemetryResult,
  Grid402PluginConfig,
  Grid402RequestOptions,
  Grid402Response,
  PredictionMarketsResult,
  SecCompanyResult,
  TokenSafetyResult,
  VulnAuditResult,
} from './types.js';

export const DEFAULT_GRID402_BASE_URL = 'https://grid402.online';
export const GRID402_ORACLE_WALLET = '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90';
export const BASE_USDC_CONTRACT = '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913';

export function resolveGrid402PassToken(runtime?: any): string | undefined {
  return (
    runtime?.getSetting?.('GRID402_SESSION_PASS') ||
    runtime?.getSetting?.('GRID402_PASS_TOKEN') ||
    process.env.GRID402_SESSION_PASS ||
    process.env.GRID402_PASS_TOKEN ||
    undefined
  );
}

export class Grid402Client {
  private baseUrl: string;
  private passToken?: string;
  private sandbox: boolean;

  constructor(config?: Grid402PluginConfig) {
    this.baseUrl = (config?.baseUrl || process.env.GRID402_API_URL || process.env.GRID402_BASE_URL || DEFAULT_GRID402_BASE_URL).replace(/\/$/, '');
    this.passToken = config?.passToken || process.env.GRID402_SESSION_PASS || process.env.GRID402_PASS_TOKEN;
    this.sandbox = config?.sandbox ?? (process.env.GRID402_SANDBOX === 'true');
  }

  /**
   * Executa consulta a um endpoint do Grid402 (GET com query params ou POST JSON)
   */
  public async request<T = any>(
    endpoint: string,
    params: Record<string, string | number | boolean | undefined> = {},
    options: Grid402RequestOptions = {}
  ): Promise<Grid402Response<T>> {
    const url = new URL(endpoint.startsWith('/') ? endpoint : `/${endpoint}`, this.baseUrl);

    for (const [key, val] of Object.entries(params)) {
      if (val !== undefined && val !== null && val !== '') {
        url.searchParams.set(key, String(val));
      }
    }

    const method = options.method || (options.body !== undefined ? 'POST' : 'GET');
    const headers: Record<string, string> = {
      'Accept': 'application/json',
      'User-Agent': 'Grid402-ElizaOS-Plugin/1.1.0',
      ...(options.headers || {}),
    };

    if (options.body !== undefined) {
      headers['Content-Type'] = 'application/json';
    }

    if (this.passToken) {
      headers['X-Payment'] = this.passToken.trim();
    } else if (this.sandbox) {
      headers['X-Payment'] = 'demo';
    }

    const fetchOptions: RequestInit = {
      method,
      headers,
    };
    if (options.body !== undefined) {
      fetchOptions.body = JSON.stringify(options.body);
    }

    const resp = await fetch(url.toString(), fetchOptions);

    const data = await resp.json() as Grid402Response<T>;

    if (resp.status === 402) {
      throw new Error(`[Grid402 402 Payment Required] Saldo insuficiente ou transação necessária na Base Mainnet. Adquira ou recarregue seu Session Pass em https://grid402.online/pass e configure GRID402_SESSION_PASS.`);
    }

    if (!resp.ok && resp.status !== 200) {
      throw new Error(`[Grid402 Error ${resp.status}] ${data.message || data.error || 'Falha na consulta'}`);
    }

    return data;
  }

  /**
   * Auditoria de e-mail corporativo Zero-PII via POST /api/v1/email-verify (sem e-mail na URL)
   */
  public async emailVerify(email: string): Promise<Grid402Response> {
    return this.request('/api/v1/email-verify', {}, {
      method: 'POST',
      body: { email: String(email || '').trim() },
    });
  }

  /**
   * Auditoria multi-chain de segurança de token e liquidez DEX (/api/v1/token-safety)
   */
  public async tokenSafety(
    optsOrChain: string | { chain?: string; address: string },
    address?: string
  ): Promise<Grid402Response<TokenSafetyResult>> {
    let chain: string | undefined;
    let addr: string | undefined;
    if (typeof optsOrChain === 'object' && optsOrChain !== null) {
      chain = optsOrChain.chain;
      addr = optsOrChain.address;
    } else if (address !== undefined) {
      chain = optsOrChain;
      addr = address;
    } else {
      addr = optsOrChain;
    }
    return this.request<TokenSafetyResult>('/api/v1/token-safety', {
      address: addr,
      chain,
    });
  }

  /**
   * Mercados de previsão normalizados Polymarket + Kalshi (/api/v1/prediction-markets)
   */
  public async predictionMarkets(
    optsOrQuery?: string | { q?: string; query?: string; source?: string; status?: string; limit?: number },
    limit?: number
  ): Promise<Grid402Response<PredictionMarketsResult>> {
    const opts = typeof optsOrQuery === 'object' && optsOrQuery !== null
      ? optsOrQuery
      : { q: optsOrQuery, limit };
    return this.request<PredictionMarketsResult>('/api/v1/prediction-markets', {
      q: opts.q ?? opts.query,
      source: opts.source,
      status: opts.status,
      limit: opts.limit,
    });
  }

  /**
   * Perfil corporativo, filings 10-K/10-Q/8-K e fatos XBRL na SEC EDGAR (/api/v1/sec-company)
   */
  public async secCompany(
    optsOrTicker?: string | { ticker?: string; cik?: string; forms?: string; limit?: number; include_facts?: boolean },
    cik?: string
  ): Promise<Grid402Response<SecCompanyResult>> {
    const opts = typeof optsOrTicker === 'object' && optsOrTicker !== null
      ? optsOrTicker
      : { ticker: optsOrTicker, cik };
    return this.request<SecCompanyResult>('/api/v1/sec-company', {
      ticker: opts.ticker,
      cik: opts.cik,
      forms: opts.forms,
      limit: opts.limit,
      include_facts: opts.include_facts !== undefined ? String(opts.include_facts) : undefined,
    });
  }

  /**
   * Auditoria de vulnerabilidades OSV.dev + CISA KEV (/api/v1/vuln-audit)
   */
  public async vulnAudit(
    optsOrPackage: string | { package?: string; ecosystem?: string; version?: string; id?: string },
    ecosystem?: string,
    version?: string
  ): Promise<Grid402Response<VulnAuditResult>> {
    const opts = typeof optsOrPackage === 'object' && optsOrPackage !== null
      ? optsOrPackage
      : (/^(CVE|GHSA)-/i.test(optsOrPackage)
        ? { id: optsOrPackage }
        : { package: optsOrPackage, ecosystem: ecosystem || 'npm', version });
    return this.request<VulnAuditResult>('/api/v1/vuln-audit', {
      id: opts.id,
      ecosystem: opts.id && !opts.package ? undefined : opts.ecosystem,
      package: opts.package,
      version: opts.version,
    });
  }

  /**
   * Telemetria multi-chain RPC + DeFiLlama TVL (/api/v1/chain-telemetry)
   */
  public async chainTelemetry(
    optsOrChain?: string | { chain?: string; protocol?: string },
    chain?: string
  ): Promise<Grid402Response<ChainTelemetryResult>> {
    const resolvedChain = typeof optsOrChain === 'object' && optsOrChain !== null
      ? (optsOrChain.chain || 'base')
      : (chain || optsOrChain || 'base');
    return this.request<ChainTelemetryResult>('/api/v1/chain-telemetry', {
      chain: resolvedChain,
    });
  }

  /**
   * Execução multi-serviço em lote via POST /api/v1/batch (1 a 5 itens)
   */
  public async batch(
    itemsOrOpts: BatchItem[] | { items: BatchItem[]; idempotencyKey?: string }
  ): Promise<Grid402Response<BatchResult>> {
    const items = Array.isArray(itemsOrOpts) ? itemsOrOpts : (itemsOrOpts?.items || []);
    const idempotencyKey = !Array.isArray(itemsOrOpts) ? itemsOrOpts?.idempotencyKey : undefined;
    const headers: Record<string, string> = {};
    if (idempotencyKey) {
      headers['Idempotency-Key'] = idempotencyKey;
    }
    return this.request<BatchResult>('/api/v1/batch', {}, {
      method: 'POST',
      body: { items },
      headers,
    });
  }
}

