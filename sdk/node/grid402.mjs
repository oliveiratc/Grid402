/**
 * Grid402 Client SDK para Node.js, TypeScript e Navegadores (ESM)
 * Biblioteca oficial para micro-servicos de dados abertos e rede sob o protocolo HTTP 402 na Base.
 * 
 * Suporte nativo para Modo Sandbox gratuito, Teaser Data e Coinbase AgentKit.
 */

import crypto from 'node:crypto';

export const DEFAULT_GRID402_URL = 'https://grid402.online';
export const DEFAULT_RAPIDAPI_HOST = 'grid402-open-data-kyb-ai-utilities.p.rapidapi.com';
export const GRID402_ORACLE_WALLET = '0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90';
export const BASE_USDC_CONTRACT = '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913';
export const DEFAULT_ORACLE_PUBKEY = `-----BEGIN PUBLIC KEY-----
MFYwEAYHKoZIzj0CAQYFK4EEAAoDQgAEq8MF77hj4TAO3ktuRu5GPRdXQP9m9JhO
c89Y7XGoNGECnG/UiuoqDB/Y7/2s9ww3J7zJ8mC83Zc/Kd0FeDutaQ==
-----END PUBLIC KEY-----`;

/**
 * Normaliza recursivamente o objeto ordenando chaves e excluindo metadados transientes
 * @param {any} data
 * @returns {any}
 */
export function canonicalizePayload(data) {
  if (data === null || typeof data !== 'object') {
    return data;
  }
  const exclude = ['_oracle_proof', 'sandbox_info', '_x402_settlement'];
  if (Array.isArray(data)) {
    return data.map(item => canonicalizePayload(item));
  }
  const keys = Object.keys(data).filter(k => !exclude.includes(k)).sort();
  const result = {};
  for (const k of keys) {
    result[k] = canonicalizePayload(data[k]);
  }
  return result;
}

/**
 * Calcula o hash SHA-256 do payload canonico
 * @param {any} data
 * @returns {string}
 */
export function computeDataHash(data) {
  const clean = canonicalizePayload(data);
  const json = JSON.stringify(clean);
  const hash = crypto.createHash('sha256').update(json).digest('hex');
  return '0x' + hash;
}

/**
 * Valida a prova de autenticidade criptografica do oraculo Grid402
 * @param {Object} response
 * @param {string} [expectedOracleAddress]
 * @param {string} [oraclePublicKey]
 * @returns {{ valid: boolean, oracleAddress?: string, timestamp?: number, sandbox?: boolean, error?: string, expectedHash?: string, receivedHash?: string }}
 */
export function verifyOracleProof(response, expectedOracleAddress = null, oraclePublicKey = null) {
  if (!response || typeof response !== 'object' || !response._oracle_proof) {
    return { valid: false, error: 'MissingProofBlock' };
  }

  const proof = response._oracle_proof;
  const computedHash = computeDataHash(response);

  if (proof.data_hash !== computedHash) {
    return {
      valid: false,
      error: 'DataHashMismatch',
      expectedHash: computedHash,
      receivedHash: proof.data_hash,
    };
  }

  const expectedAddress = (expectedOracleAddress || GRID402_ORACLE_WALLET).toLowerCase();
  const proofAddress = (proof.oracle_address || '').toLowerCase();
  if (expectedAddress) {
    if (proofAddress !== expectedAddress) {
      return {
        valid: false,
        error: 'OracleAddressMismatch',
        expectedAddress,
        receivedAddress: proofAddress,
      };
    }
  }

  const timestamp = Number(proof.timestamp || 0);
  const isSandbox = Boolean(proof.sandbox);
  const messageToSign = `${computedHash}:${timestamp}:${isSandbox ? 'sandbox' : 'mainnet'}`;

  const sigHex = (proof.signature || '').replace(/^0x/, '');
  if (!sigHex) {
    return { valid: false, error: 'MissingSignature' };
  }

  try {
    const pubKey = oraclePublicKey || DEFAULT_ORACLE_PUBKEY;
    const verifier = crypto.createVerify('sha256');
    verifier.update(messageToSign);
    const isValidSig = verifier.verify(pubKey, Buffer.from(sigHex, 'hex'));

    if (!isValidSig) {
      return { valid: false, error: 'InvalidSignature' };
    }

    return {
      valid: true,
      oracleAddress: proofAddress,
      timestamp,
      sandbox: isSandbox,
    };
  } catch (err) {
    return { valid: false, error: 'VerificationError: ' + err.message };
  }
}

/**
 * Excecao base de erros do Grid402
 */
export class Grid402Error extends Error {
  constructor(message) {
    super(message);
    this.name = 'Grid402Error';
  }
}

/**
 * Excecao lancada quando a requisicao requer micropagamento sob o protocolo x402
 */
export class PaymentRequiredError extends Grid402Error {
  constructor(challenge) {
    const defaultMsg = challenge?.message || 'Pagamento x402 obrigatorio';
    super(defaultMsg);
    this.name = 'PaymentRequiredError';
    this.challenge = challenge || {};
    this.recipientWallet = challenge?.recipient_wallet || GRID402_ORACLE_WALLET;
    this.priceUsdc = challenge?.price_usdc || '0.0050';
    this.network = challenge?.network || 'Base';
    this.chainId = challenge?.chain_id || 8453;
    this.token = challenge?.token || 'USDC';
    this.tokenContract = challenge?.token_contract || BASE_USDC_CONTRACT;
    this.previewData = challenge?.preview_data || null;
    this.paymentDetails = challenge?.payment_details || null;
    this.priceRawUnits = challenge?.price_raw_units ?? (challenge?.price_usdc ? Math.round(Number(challenge.price_usdc) * 1e6) : 5000);
  }
}

/**
 * Excecao lancada em tentativa de reuso de transacao (replay attack)
 */
export class ReplayAttackError extends Grid402Error {
  constructor(message) {
    super(message || 'Replay attack detectado: comprovante ja utilizado');
    this.name = 'ReplayAttackError';
  }
}

function buildQueryString(params = {}) {
  const sp = new URLSearchParams();
  for (const [k, v] of Object.entries(params)) {
    if (v !== undefined && v !== null && v !== '') {
      sp.set(k, String(v));
    }
  }
  const qs = sp.toString();
  return qs ? `?${qs}` : '';
}

const KNOWN_CHAIN_SLUGS = new Set([
  'base', 'ethereum', 'eth', 'mainnet', 'polygon', 'matic',
  'arbitrum', 'arb', 'solana', 'sol',
]);

/**
 * Cliente oficial para consumo dos servicos do Grid402
 */
export class Grid402Client {
  /**
   * @param {Object} [options]
   * @param {string} [options.baseUrl] - URL base da API Grid402
   * @param {boolean} [options.sandbox] - Se true, ativa o Modo Sandbox gratuito de testes
   * @param {string} [options.paymentTxHash] - Hash padrao opcional de transacao na Base
   * @param {number} [options.timeout] - Timeout em milissegundos (padrao: 10000ms)
   * @param {boolean} [options.raiseForPayment] - Se true, lanca PaymentRequiredError no HTTP 402 (padrao: true)
   */
  constructor(options = {}) {
    this.baseUrl = (options.baseUrl || DEFAULT_GRID402_URL).replace(/\/$/, '');
    this.sandbox = Boolean(options.sandbox);
    this.sessionPass = options.sessionPass || (typeof process !== 'undefined' && process.env ? process.env.GRID402_SESSION_PASS : null) || null;
    this.rapidApiKey = options.rapidApiKey || (typeof process !== 'undefined' && process.env ? process.env.GRID402_RAPIDAPI_KEY : null) || null;
    this.rapidApiHost = (
      options.rapidApiHost ||
      (typeof process !== 'undefined' && process.env ? process.env.GRID402_RAPIDAPI_HOST : null) ||
      DEFAULT_RAPIDAPI_HOST
    ).replace(/^https?:\/\//i, '').replace(/\/.*$/, '');
    this.paymentTxHash = options.paymentTxHash || this.sessionPass || null;
    this.timeout = options.timeout || 10000;
    this.raiseForPayment = options.raiseForPayment !== false;
  }

  /**
   * Executa a requisicao HTTP para o endpoint especificado
   * @private
   */
  async _request(endpoint, headers = {}, options = {}) {
    const method = String(options.method || 'GET').toUpperCase();
    const hasBody = options.body !== undefined && options.body !== null && method !== 'GET' && method !== 'HEAD';

    const mergedHeaders = {
      'Accept': 'application/json',
      'User-Agent': 'Grid402-Node-SDK/2.11.0',
      ...(hasBody ? { 'Content-Type': 'application/json' } : {}),
      ...headers,
    };

    const hasExplicitPayment = Boolean(mergedHeaders['X-Payment'] || mergedHeaders['PAYMENT-SIGNATURE'] || this.paymentTxHash);
    const useRapidApiProxy = Boolean(this.rapidApiKey && !hasExplicitPayment);

    let effectiveBaseUrl = this.baseUrl;
    if (useRapidApiProxy) {
      let hostHeader = this.rapidApiHost;
      if (this.baseUrl.includes('.p.rapidapi.com')) {
        try {
          hostHeader = new URL(this.baseUrl).host;
        } catch {
          hostHeader = this.rapidApiHost;
        }
      } else {
        effectiveBaseUrl = `https://${this.rapidApiHost}`;
      }
      if (!mergedHeaders['X-RapidAPI-Key']) {
        mergedHeaders['X-RapidAPI-Key'] = this.rapidApiKey;
      }
      if (!mergedHeaders['X-RapidAPI-Host']) {
        mergedHeaders['X-RapidAPI-Host'] = hostHeader;
      }
    } else if (this.paymentTxHash) {
      if (!mergedHeaders['X-Payment']) {
        mergedHeaders['X-Payment'] = this.paymentTxHash;
      }
    } else if (this.sandbox) {
      if (!mergedHeaders['X-Payment']) {
        mergedHeaders['X-Payment'] = 'demo';
      }
    }

    const url = `${effectiveBaseUrl}${endpoint}`;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), this.timeout);

    const fetchOptions = {
      method,
      headers: mergedHeaders,
      signal: controller.signal,
    };
    if (hasBody) {
      fetchOptions.body = typeof options.body === 'string' ? options.body : JSON.stringify(options.body);
    }

    try {
      const response = await fetch(url, fetchOptions);

      const text = await response.text();
      let data;
      try {
        data = JSON.parse(text);
      } catch {
        data = { error: 'InvalidJSON', message: text };
      }

      if (response.status === 402) {
        if (this.raiseForPayment) {
          throw new PaymentRequiredError(data);
        }
        data.payment_required = true;
        return data;
      }

      if (response.status === 403) {
        if (data.error === 'ReplayAttackDetected') {
          throw new ReplayAttackError(data.message);
        }
      }

      if (!response.ok) {
        throw new Grid402Error(`HTTP ${response.status}: ${data.message || data.error || response.statusText}`);
      }

      return data;
    } catch (err) {
      if (err instanceof Grid402Error) throw err;
      throw new Grid402Error(`Erro de conexao com Grid402: ${err.message}`);
    } finally {
      clearTimeout(timer);
    }
  }

  /**
   * Obtem o resumo operacional gratuito do hub e disponibilidade dos servicos
   * @returns {Promise<Object>}
   */
  async getSummary() {
    return this._request('/status');
  }

  /**
   * Dispara consulta para obter o desafio x402 e parametros da Base
   * @param {string} [endpoint]
   * @returns {Promise<Object>}
   */
  async getChallenge(endpoint = '/api/v1/forex') {
    const prevRaise = this.raiseForPayment;
    this.raiseForPayment = true;
    try {
      await this._request(endpoint);
      throw new Grid402Error('Esperado desafio HTTP 402, mas a rota respondeu sem restricao.');
    } catch (err) {
      if (err instanceof PaymentRequiredError) {
        return err.challenge;
      }
      throw err;
    } finally {
      this.raiseForPayment = prevRaise;
    }
  }

  /**
   * Consulta cotacoes cambiais oficiais em tempo real (USD, EUR, GBP para BRL)
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getForex(paymentTxHash) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    return this._request('/api/v1/forex', headers);
  }

  /**
   * Consulta precos de mercado spot de criptoativos (BTC, ETH, SOL, USDC, BASE)
   * @param {string} [paymentTxHash]
   * @param {string} [symbol]
   * @returns {Promise<Object>}
   */
  async getCrypto(paymentTxHash, symbol) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const query = symbol ? `?symbol=${encodeURIComponent(symbol)}` : '';
    return this._request(`/api/v1/crypto${query}`, headers);
  }

  /**
   * Executa resolucao autoritativa de registros DNS (A, AAAA, MX, TXT, NS, CNAME)
   * @param {string} domain
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getDns(domain, paymentTxHash) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const query = `?domain=${encodeURIComponent(domain)}`;
    return this._request(`/api/v1/dns${query}`, headers);
  }

  /**
   * Inspeciona e valida o certificado TLS e SSL na porta 443 de um host
   * @param {string} host
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getSsl(host, paymentTxHash) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const query = `?host=${encodeURIComponent(host)}`;
    return this._request(`/api/v1/ssl${query}`, headers);
  }

  /**
   * Consulta inteligencia de rede BGP, identificando numero de ASN e organizacao titular
   * @param {string} [ip]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getAsn(ip, paymentTxHash) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const query = ip ? `?ip=${encodeURIComponent(ip)}` : '';
    return this._request(`/api/v1/asn${query}`, headers);
  }

  /**
   * Consulta a base publica de enderecamento postal brasileiro e codigo IBGE por CEP
   * @param {string} code
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getCep(code, paymentTxHash) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const query = `?code=${encodeURIComponent(code)}`;
    return this._request(`/api/v1/cep${query}`, headers);
  }

  /**
   * Consulta dados cadastrais publicos de Pessoa Juridica na Receita Federal por CNPJ
   * @param {string} cnpj
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getCnpj(cnpj, paymentTxHash) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const query = `?cnpj=${encodeURIComponent(cnpj)}`;
    return this._request(`/api/v1/cnpj${query}`, headers);
  }

  /**
   * Consulta indicadores economicos oficiais (Selic, CDI e IPCA) do Banco Central e IBGE
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getIndicators(paymentTxHash) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    return this._request('/api/v1/indicators', headers);
  }

  /**
   * Consulta calendario oficial de feriados nacionais e bancarios (ANBIMA e Febraban)
   * @param {number} [year]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getHolidays(year, paymentTxHash) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const query = year ? `?year=${encodeURIComponent(year)}` : '';
    return this._request(`/api/v1/holidays${query}`, headers);
  }

  /**
   * Calculadora de dias uteis financeiros ANBIMA com contagem de intervalo e projecao de prazos
   * @param {Object} [params]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getWorkdays(params = {}, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const searchParams = new URLSearchParams();
    const startDate = params.startDate || params.start_date;
    const endDate = params.endDate || params.end_date;
    const date = params.date;
    const days = params.days;

    if (startDate) searchParams.append('start_date', startDate);
    if (endDate) searchParams.append('end_date', endDate);
    if (date) searchParams.append('date', date);
    if (days !== undefined) {
      if (days !== null) {
        searchParams.append('days', days);
      }
    }

    const qs = searchParams.toString();
    const query = qs ? `?${qs}` : '';
    return this._request(`/api/v1/workdays${query}`, headers);
  }

  /**
   * Consulta sancoes administrativas nos cadastros CEIS e CNEP (CGU)
   * @param {string} cnpj
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getSanctions(cnpj, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._request(`/api/v1/sanctions?cnpj=${encodeURIComponent(clean)}`, headers);
  }

  /**
   * Consulta enquadramento no Simples Nacional e MEI na Receita Federal
   * @param {string} cnpj
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getSimples(cnpj, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._request(`/api/v1/simples?cnpj=${encodeURIComponent(clean)}`, headers);
  }

  /**
   * Compliance Score 360 consolidado de risco cadastral e integridade (0 a 100)
   * @param {string} cnpj
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getCompliance(cnpj, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._request(`/api/v1/compliance?cnpj=${encodeURIComponent(clean)}`, headers);
  }

  /**
   * Dossie 360 KYB com Veredito Deterministico para IA (APPROVED, FLAGGED, REJECTED)
   * @param {string} cnpj
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async getDossier360(cnpj, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._request(`/api/v1/dossier?cnpj=${encodeURIComponent(clean)}`, headers);
  }

  async getDossier(cnpj, paymentTxHash = null) {
    return this.getDossier360(cnpj, paymentTxHash);
  }

  async getDomainAudit(domain, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    return this._request(`/api/v1/domain-audit?domain=${encodeURIComponent(domain)}`, headers);
  }

  async getKybAudit(cnpj, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._request(`/api/v1/kyb-audit?cnpj=${encodeURIComponent(clean)}`, headers);
  }

  async getMarketSnapshot(paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    return this._request('/api/v1/market-snapshot', headers);
  }

  async getLei(lei, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    return this._request(`/api/v1/lei?lei=${encodeURIComponent(String(lei || '').trim())}`, headers);
  }

  async getOfac(target, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    return this._request(`/api/v1/ofac?target=${encodeURIComponent(String(target || '').trim())}`, headers);
  }

  async notarize(content, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    return this._request(`/api/v1/notarize?content=${encodeURIComponent(String(content || ''))}`, headers);
  }

  async getNotarize(content, paymentTxHash = null) {
    return this.notarize(content, paymentTxHash);
  }

  async getGlobalMarkets(params = {}, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const sp = new URLSearchParams();
    if (params.market) sp.set('market', params.market);
    if (params.base) sp.set('base', params.base);
    if (params.date) sp.set('date', params.date);
    const qs = sp.toString();
    return this._request(`/api/v1/global-markets${qs ? '?' + qs : ''}`, headers);
  }

  async extract(url, maxChars = null, paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    const sp = new URLSearchParams({ url: String(url || '') });
    if (maxChars !== null && maxChars !== undefined) {
      sp.set('max_chars', String(maxChars));
    }
    return this._request(`/api/v1/extract?${sp.toString()}`, headers);
  }

  async getExtract(url, maxChars = null, paymentTxHash = null) {
    return this.extract(url, maxChars, paymentTxHash);
  }

  /**
   * Audita entregabilidade de e-mail B2B Zero-PII via POST /api/v1/email-verify (sem e-mail na URL)
   * @param {string|{ email: string, paymentTxHash?: string }} emailOrOpts
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async emailVerify(emailOrOpts, paymentTxHash = null) {
    const isOpts = Boolean(emailOrOpts && typeof emailOrOpts === 'object');
    const email = String(isOpts ? (emailOrOpts.email || '') : (emailOrOpts || '')).trim();
    const txHash = paymentTxHash || (isOpts ? emailOrOpts.paymentTxHash : null) || null;
    const headers = txHash ? { 'X-Payment': txHash } : {};
    return this._request('/api/v1/email-verify', headers, {
      method: 'POST',
      body: { email },
    });
  }

  async getEmailVerify(emailOrOpts, paymentTxHash = null) {
    return this.emailVerify(emailOrOpts, paymentTxHash);
  }

  /**
   * Auditoria deterministica de seguranca e liquidez DEX de token multi-chain (GoPlus + DexScreener)
   * @param {string|{ chain?: string, address?: string, token?: string, paymentTxHash?: string }} optsOrChain
   * @param {string} [address]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async tokenSafety(optsOrChain, address = null, paymentTxHash = null) {
    const isOpts = Boolean(optsOrChain && typeof optsOrChain === 'object');
    let chain = isOpts ? optsOrChain.chain : optsOrChain;
    let addr = isOpts ? (optsOrChain.address ?? optsOrChain.token) : address;
    if (!isOpts && (address === null || address === undefined) && typeof optsOrChain === 'string') {
      const trimmed = optsOrChain.trim();
      if (/^0x[a-fA-F0-9]{40}$/.test(trimmed) || /^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(trimmed)) {
        addr = trimmed;
        chain = null;
      }
    }
    const txHash = paymentTxHash || (isOpts && typeof address === 'string' ? address : null) || (isOpts ? optsOrChain.paymentTxHash : null) || null;
    const headers = txHash ? { 'X-Payment': txHash } : {};
    const qs = buildQueryString({
      chain: chain ? String(chain).trim() : null,
      address: addr ? String(addr).trim() : null,
    });
    return this._request(`/api/v1/token-safety${qs}`, headers);
  }

  /**
   * Consulta mercados de previsao normalizados (Polymarket + Kalshi)
   * @param {string|{ q?: string, query?: string, source?: string, status?: string, limit?: number, paymentTxHash?: string }} [optsOrQuery]
   * @param {number|string} [limit]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async predictionMarkets(optsOrQuery = null, limit = null, paymentTxHash = null) {
    const isOpts = Boolean(optsOrQuery && typeof optsOrQuery === 'object');
    const q = isOpts ? (optsOrQuery.q ?? optsOrQuery.query) : optsOrQuery;
    const source = isOpts ? optsOrQuery.source : null;
    const status = isOpts ? optsOrQuery.status : null;
    const limitVal = isOpts ? optsOrQuery.limit : limit;
    const txHash = paymentTxHash || (isOpts && typeof limit === 'string' ? limit : null) || (isOpts ? optsOrQuery.paymentTxHash : null) || null;
    const headers = txHash ? { 'X-Payment': txHash } : {};
    const qs = buildQueryString({
      q: q ? String(q).trim() : null,
      source: source ? String(source).trim() : null,
      status: status ? String(status).trim() : null,
      limit: (limitVal !== null && limitVal !== undefined && limitVal !== '') ? limitVal : null,
    });
    return this._request(`/api/v1/prediction-markets${qs}`, headers);
  }

  /**
   * Consulta perfil corporativo, filings (10-K/10-Q/8-K) e fatos XBRL na SEC EDGAR
   * @param {string|{ ticker?: string, cik?: string, forms?: string|string[], limit?: number, includeFacts?: boolean, include_facts?: boolean, paymentTxHash?: string }} optsOrTicker
   * @param {string} [cik]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async secCompany(optsOrTicker, cik = null, paymentTxHash = null) {
    const isOpts = Boolean(optsOrTicker && typeof optsOrTicker === 'object');
    const ticker = isOpts ? optsOrTicker.ticker : optsOrTicker;
    const cikVal = isOpts ? optsOrTicker.cik : cik;
    const formsRaw = isOpts ? optsOrTicker.forms : null;
    const forms = Array.isArray(formsRaw) ? formsRaw.join(',') : formsRaw;
    const limitVal = isOpts ? optsOrTicker.limit : null;
    const includeFacts = isOpts ? (optsOrTicker.includeFacts ?? optsOrTicker.include_facts) : null;
    const txHash = paymentTxHash || (isOpts && typeof cik === 'string' ? cik : null) || (isOpts ? optsOrTicker.paymentTxHash : null) || null;
    const headers = txHash ? { 'X-Payment': txHash } : {};
    const qs = buildQueryString({
      ticker: ticker ? String(ticker).trim() : null,
      cik: cikVal ? String(cikVal).trim() : null,
      forms: forms ? String(forms).trim() : null,
      limit: (limitVal !== null && limitVal !== undefined && limitVal !== '') ? limitVal : null,
      include_facts: (includeFacts !== null && includeFacts !== undefined) ? (includeFacts ? 'true' : 'false') : null,
    });
    return this._request(`/api/v1/sec-company${qs}`, headers);
  }

  /**
   * Auditoria deterministica de vulnerabilidades e exploracao ativa (OSV.dev + CISA KEV)
   * @param {string|{ id?: string, cve?: string, ecosystem?: string, package?: string, pkg?: string, version?: string, paymentTxHash?: string }} optsOrPackage
   * @param {string} [ecosystem]
   * @param {string} [version]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async vulnAudit(optsOrPackage, ecosystem = null, version = null, paymentTxHash = null) {
    const isOpts = Boolean(optsOrPackage && typeof optsOrPackage === 'object');
    let idVal = isOpts ? (optsOrPackage.id ?? optsOrPackage.cve) : null;
    let ecoVal = isOpts ? optsOrPackage.ecosystem : ecosystem;
    let pkgVal = isOpts ? (optsOrPackage.package ?? optsOrPackage.pkg) : optsOrPackage;
    const verVal = isOpts ? optsOrPackage.version : version;
    if (!isOpts && !ecoVal && typeof optsOrPackage === 'string' && /^(CVE-|GHSA-)/i.test(optsOrPackage.trim())) {
      idVal = optsOrPackage.trim();
      pkgVal = null;
    }
    const txHash = paymentTxHash || (isOpts && typeof ecosystem === 'string' ? ecosystem : null) || (isOpts ? optsOrPackage.paymentTxHash : null) || null;
    const headers = txHash ? { 'X-Payment': txHash } : {};
    const qs = buildQueryString({
      id: idVal ? String(idVal).trim() : null,
      ecosystem: ecoVal ? String(ecoVal).trim() : null,
      package: pkgVal ? String(pkgVal).trim() : null,
      version: verVal ? String(verVal).trim() : null,
    });
    return this._request(`/api/v1/vuln-audit${qs}`, headers);
  }

  /**
   * Telemetria multi-chain em tempo real (bloco/slot, gas, latencia RPC e TVL DeFiLlama)
   * @param {string|{ protocol?: string, chain?: string, paymentTxHash?: string }} [optsOrProtocol]
   * @param {string} [chain]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async chainTelemetry(optsOrProtocol = null, chain = null, paymentTxHash = null) {
    const isOpts = Boolean(optsOrProtocol && typeof optsOrProtocol === 'object');
    let protocolVal = isOpts ? optsOrProtocol.protocol : null;
    let chainVal = isOpts ? optsOrProtocol.chain : chain;
    if (!isOpts && typeof optsOrProtocol === 'string' && optsOrProtocol.trim() !== '') {
      const trimmed = optsOrProtocol.trim();
      if ((chain === null || chain === undefined || chain === '') && KNOWN_CHAIN_SLUGS.has(trimmed.toLowerCase())) {
        chainVal = trimmed;
      } else {
        protocolVal = trimmed;
      }
    }
    const txHash = paymentTxHash || (isOpts && typeof chain === 'string' ? chain : null) || (isOpts ? optsOrProtocol.paymentTxHash : null) || null;
    const headers = txHash ? { 'X-Payment': txHash } : {};
    const qs = buildQueryString({
      protocol: protocolVal ? String(protocolVal).trim() : null,
      chain: chainVal ? String(chainVal).trim() : null,
    });
    return this._request(`/api/v1/chain-telemetry${qs}`, headers);
  }

  /**
   * Executa lote de 1 a 5 servicos pagos em chamada unica POST /api/v1/batch
   * @param {Array<{ service: string, params?: Object }>|{ items: Array<{ service: string, params?: Object }>, paymentTxHash?: string }} itemsOrOpts
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async batch(itemsOrOpts, paymentTxHash = null) {
    const isArray = Array.isArray(itemsOrOpts);
    const isOpts = Boolean(!isArray && itemsOrOpts && typeof itemsOrOpts === 'object');
    const items = isArray ? itemsOrOpts : (isOpts && Array.isArray(itemsOrOpts.items) ? itemsOrOpts.items : []);
    const txHash = paymentTxHash || (isOpts ? itemsOrOpts.paymentTxHash : null) || null;
    const headers = txHash ? { 'X-Payment': txHash } : {};
    return this._request('/api/v1/batch', headers, {
      method: 'POST',
      body: { items },
    });
  }

  /**
   * Consulta registro corporativo australiano (ABN/ACN) via ASIC Company Dataset
   * @param {string|{ abn?: string, acn?: string, paymentTxHash?: string }} [optsOrAbn]
   * @param {string} [acn]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async abn(optsOrAbn = null, acn = null, paymentTxHash = null) {
    const isOpts = Boolean(optsOrAbn && typeof optsOrAbn === 'object');
    let abnVal = isOpts ? optsOrAbn.abn : optsOrAbn;
    let acnVal = isOpts ? optsOrAbn.acn : acn;
    if (!isOpts && abnVal && !acnVal && String(abnVal).replace(/\D/g, '').length === 9) {
      acnVal = abnVal;
      abnVal = null;
    }
    const txHash = paymentTxHash || (isOpts && typeof acn === 'string' ? acn : null) || (isOpts ? optsOrAbn.paymentTxHash : null) || null;
    const headers = txHash ? { 'X-Payment': txHash } : {};
    const qs = buildQueryString({
      abn: abnVal ? String(abnVal).replace(/\s+/g, '') : null,
      acn: acnVal ? String(acnVal).replace(/\s+/g, '') : null,
    });
    return this._request(`/api/v1/abn${qs}`, headers);
  }

  async getAbn(optsOrAbn = null, acn = null, paymentTxHash = null) {
    return this.abn(optsOrAbn, acn, paymentTxHash);
  }

  /**
   * Consulta qualquer serie temporal SGS do Banco Central do Brasil
   * @param {number|string|{ series?: number|string, last?: number, start?: string, end?: string, paymentTxHash?: string }} optsOrSeries
   * @param {number} [last]
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async bcbSgs(optsOrSeries, last = null, paymentTxHash = null) {
    const isOpts = Boolean(optsOrSeries && typeof optsOrSeries === 'object');
    const series = isOpts ? optsOrSeries.series : optsOrSeries;
    const lastVal = isOpts ? optsOrSeries.last : last;
    const start = isOpts ? optsOrSeries.start : null;
    const end = isOpts ? optsOrSeries.end : null;
    const txHash = paymentTxHash || (isOpts && typeof last === 'string' ? last : null) || (isOpts ? optsOrSeries.paymentTxHash : null) || null;
    const headers = txHash ? { 'X-Payment': txHash } : {};
    const qs = buildQueryString({
      series: (series !== null && series !== undefined && series !== '') ? String(series).trim() : null,
      last: (lastVal !== null && lastVal !== undefined && lastVal !== '' && typeof lastVal !== 'string') ? lastVal : null,
      start: start ? String(start).trim() : null,
      end: end ? String(end).trim() : null,
    });
    return this._request(`/api/v1/bcb-sgs${qs}`, headers);
  }

  async getBcbSgs(optsOrSeries, last = null, paymentTxHash = null) {
    return this.bcbSgs(optsOrSeries, last, paymentTxHash);
  }

  /**
   * Pacote curado de inflacao e indexadores contratuais (IPCA, INPC, IGP-M, IGP-DI)
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async inflationBr(paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    return this._request('/api/v1/inflation-br', headers);
  }

  async getInflationBr(paymentTxHash = null) {
    return this.inflationBr(paymentTxHash);
  }

  /**
   * Pacote curado macro e credito do Brasil (IBC-Br, TR, reservas, juros medios, inadimplencia SFN)
   * @param {string} [paymentTxHash]
   * @returns {Promise<Object>}
   */
  async macroBr(paymentTxHash = null) {
    const headers = paymentTxHash ? { 'X-Payment': paymentTxHash } : {};
    return this._request('/api/v1/macro-br', headers);
  }

  async getMacroBr(paymentTxHash = null) {
    return this.macroBr(paymentTxHash);
  }
  async getPassBalance(token = null) {
    const t = token || this.sessionPass || this.paymentTxHash || '';
    return this._request(`/api/v1/pass/balance?token=${encodeURIComponent(t)}`);
  }

  async getPassStatement(token = null, filters = {}) {
    const t = token || this.sessionPass || this.paymentTxHash || '';
    const sp = new URLSearchParams({ token: t });
    if (filters.endpoint) sp.set('endpoint', filters.endpoint);
    if (filters.outcome) sp.set('outcome', filters.outcome);
    return this._request(`/api/v1/pass/statement?${sp.toString()}`);
  }

  /**
   * Valida a prova criptografica de oraculo de uma resposta do Grid402
   * @param {Object} response
   * @param {string} [expectedOracleAddress]
   * @returns {{ valid: boolean, oracleAddress?: string, timestamp?: number, sandbox?: boolean, error?: string }}
   */
  verifyProof(response, expectedOracleAddress = null, oraclePublicKey = null) {
    return verifyOracleProof(response, expectedOracleAddress, oraclePublicKey);
  }

  /**
   * Verifica se o hub ou um servico especifico esta operacional
   * @param {string} [serviceName]
   * @returns {Promise<boolean>}
   */
  async isHealthy(serviceName = 'forex') {
    try {
      const summary = await this.getSummary();
      const services = summary.services || {};
      if (services[serviceName]) {
        return services[serviceName].status === 'UP';
      }
      return summary.status === 'OPERATIONAL';
    } catch {
      return false;
    }
  }

  /**
   * Circuit breaker: executa a acao somente se o servico estiver UP
   * @param {string} serviceName
   * @param {Function} action
   * @param {Function} [fallback]
   * @returns {Promise<any>}
   */
  async guard(serviceName, action, fallback) {
    const healthy = await this.isHealthy(serviceName);
    if (healthy) {
      return action();
    }
    if (fallback) {
      return fallback();
    }
    throw new Grid402Error(`Circuito aberto: o servico '${serviceName}' esta indisponivel no momento.`);
  }
}

/**
 * Codifica calldata ABI para ERC-20 transfer(address,uint256) sem dependencias externas.
 */
function encodeErc20TransferData(recipient, rawUnits) {
  const cleanRecipient = String(recipient || '').replace(/^0x/i, '').toLowerCase().padStart(64, '0');
  const amountHex = BigInt(rawUnits).toString(16).padStart(64, '0');
  return `0xa9059cbb${cleanRecipient}${amountHex}`;
}

/**
 * Provedor de acoes compativel com Coinbase Developer Platform (CDP) AgentKit, LangChain.js e ElizaOS
 */
export class Grid402ActionProvider {
  /**
   * @param {Object} [options]
   * @param {string} [options.baseUrl] - URL base da API Grid402
   * @param {boolean} [options.sandbox] - Se true, opera em modo Sandbox sem consumir saldo real
   * @param {string} [options.sessionPass] - Token pass_g402_... opcional para execucao sub-15ms
   */
  constructor(options = {}) {
    this.baseUrl = (options.baseUrl || DEFAULT_GRID402_URL).replace(/\/$/, '');
    this.sandbox = Boolean(options.sandbox);
    this.sessionPass = options.sessionPass || (typeof process !== 'undefined' && process.env ? process.env.GRID402_SESSION_PASS : null) || null;
  }

  /**
   * Envia transferencia USDC usando CDP AgentKit moderno (sendTransaction + ERC-20) ou transfer() legado
   * e aguarda confirmacao on-chain antes do retry.
   * @private
   */
  async _sendAndConfirmUsdc(walletProvider, recipient, priceUsdc, rawUnits, tokenContract) {
    let transferResult;
    if (typeof walletProvider.sendTransaction === 'function') {
      const data = encodeErc20TransferData(recipient, rawUnits);
      transferResult = await walletProvider.sendTransaction({
        to: tokenContract,
        data,
        value: 0n,
      });
    } else if (typeof walletProvider.transfer === 'function') {
      transferResult = await walletProvider.transfer({
        to: recipient,
        amount: priceUsdc,
        assetId: 'usdc',
      });
    } else {
      throw new Error('walletProvider precisa expor sendTransaction() (CDP AgentKit v0.1+) ou transfer().');
    }

    const txHash =
      (typeof transferResult === 'string' ? transferResult : null) ||
      (typeof transferResult?.getTransactionHash === 'function' ? transferResult.getTransactionHash() : null) ||
      transferResult?.transactionHash ||
      transferResult?.hash ||
      String(transferResult);

    // Aguarda confirmacao do bloco antes de enviar X-Payment para o servidor validar receipt
    if (typeof transferResult?.wait === 'function') {
      await transferResult.wait(1);
    } else if (typeof walletProvider.waitForTransactionReceipt === 'function') {
      await walletProvider.waitForTransactionReceipt(txHash);
    } else {
      await new Promise((resolve) => setTimeout(resolve, 2500));
    }

    return txHash;
  }

  /**
   * Executa a chamada com auto-liquidacao de micropagamentos on-chain via wallet_provider ou Session Pass
   * @private
   */
  async _executeWithSettlement(path, params = {}, walletProvider = null, requestOptions = {}) {
    const method = String(requestOptions.method || 'GET').toUpperCase();
    const hasBody = requestOptions.body !== undefined && requestOptions.body !== null && method !== 'GET' && method !== 'HEAD';
    const queryString = buildQueryString(params);
    const url = `${this.baseUrl}${path}${queryString}`;

    const headers = {
      'Accept': 'application/json',
      'User-Agent': 'Grid402-CoinbaseAgentKit-Node/2.10.0',
      ...(hasBody ? { 'Content-Type': 'application/json' } : {}),
    };

    if (this.sessionPass) {
      headers['X-Payment'] = String(this.sessionPass).trim();
    } else if (this.sandbox) {
      headers['X-Payment'] = 'demo';
    }

    const fetchOptions = { method, headers };
    if (hasBody) {
      fetchOptions.body = typeof requestOptions.body === 'string' ? requestOptions.body : JSON.stringify(requestOptions.body);
    }

    // 1. Primeira requisicao
    const response = await fetch(url, fetchOptions);

    if (response.status === 200) {
      return await response.json();
    }

    // 2. Se retornou HTTP 402 Payment Required
    if (response.status === 402) {
      const challenge = await response.json();

      // Se temos walletProvider e nao estamos em sandbox, auto-liquida on-chain na Base
      if (walletProvider && !this.sandbox) {
        const priceUsdc = challenge.price_usdc || '0.0050';
        const rawUnits = challenge.price_raw_units || Math.round(Number(priceUsdc) * 1e6) || 5000;
        const recipient = challenge.recipient_wallet || GRID402_ORACLE_WALLET;
        const tokenContract = challenge.token_contract || BASE_USDC_CONTRACT;

        try {
          const txHash = await this._sendAndConfirmUsdc(walletProvider, recipient, priceUsdc, rawUnits, tokenContract);

          headers['X-Payment'] = txHash;
          const retryOptions = { method, headers };
          if (hasBody) {
            retryOptions.body = fetchOptions.body;
          }
          const retryResponse = await fetch(url, retryOptions);
          const retryRaw = await retryResponse.text();
          let retryData;
          try {
            retryData = JSON.parse(retryRaw);
          } catch {
            retryData = { raw_body: retryRaw };
          }

          if (retryResponse.status === 200) {
            retryData._x402_settlement = {
              settled: true,
              tx_hash: txHash,
              price_usdc: priceUsdc,
              network: 'Base',
              token: 'USDC',
            };
            return retryData;
          }

          return {
            payment_required: retryResponse.status === 402,
            error: `Post-payment request failed with HTTP ${retryResponse.status}`,
            http_status: retryResponse.status,
            server_response: retryData,
            _x402_settlement: {
              settled: false,
              tx_hash: txHash,
              price_usdc: priceUsdc,
              network: 'Base',
              token: 'USDC',
            },
          };
        } catch (payErr) {
          challenge.payment_error = payErr.message || String(payErr);
          challenge.payment_required = true;
          return challenge;
        }
      }

      challenge.payment_required = true;
      return challenge;
    }

    const errText = await response.text();
    try {
      return JSON.parse(errText);
    } catch {
      throw new Grid402Error(`Erro na API Grid402 (HTTP ${response.status}): ${errText}`);
    }
  }

  async getSummary() {
    return this._executeWithSettlement('/status');
  }

  async queryForex(walletProvider = null) {
    return this._executeWithSettlement('/api/v1/forex', {}, walletProvider);
  }

  async queryCrypto(walletProvider = null, symbol = null) {
    const params = symbol ? { symbol } : {};
    return this._executeWithSettlement('/api/v1/crypto', params, walletProvider);
  }

  async queryDns(domain, walletProvider = null) {
    return this._executeWithSettlement('/api/v1/dns', { domain }, walletProvider);
  }

  async querySsl(host, walletProvider = null) {
    return this._executeWithSettlement('/api/v1/ssl', { host }, walletProvider);
  }

  async queryAsn(ip = null, walletProvider = null) {
    const params = ip ? { ip } : {};
    return this._executeWithSettlement('/api/v1/asn', params, walletProvider);
  }

  async queryCep(code, walletProvider = null) {
    return this._executeWithSettlement('/api/v1/cep', { code }, walletProvider);
  }

  async queryCnpj(cnpj, walletProvider = null) {
    return this._executeWithSettlement('/api/v1/cnpj', { cnpj }, walletProvider);
  }

  async queryIndicators(walletProvider = null) {
    return this._executeWithSettlement('/api/v1/indicators', {}, walletProvider);
  }

  async queryHolidays(year = null, walletProvider = null) {
    const params = year ? { year } : {};
    return this._executeWithSettlement('/api/v1/holidays', params, walletProvider);
  }

  async queryWorkdays(params = {}, walletProvider = null) {
    const queryParams = {};
    const startDate = params.startDate || params.start_date;
    const endDate = params.endDate || params.end_date;
    const date = params.date;
    const days = params.days;

    if (startDate) queryParams.start_date = startDate;
    if (endDate) queryParams.end_date = endDate;
    if (date) queryParams.date = date;
    if (days !== undefined) {
      if (days !== null) {
        queryParams.days = days;
      }
    }

    return this._executeWithSettlement('/api/v1/workdays', queryParams, walletProvider);
  }

  async querySanctions(cnpj, walletProvider = null) {
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._executeWithSettlement('/api/v1/sanctions', { cnpj: clean }, walletProvider);
  }

  async querySimples(cnpj, walletProvider = null) {
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._executeWithSettlement('/api/v1/simples', { cnpj: clean }, walletProvider);
  }

  async queryCompliance(cnpj, walletProvider = null) {
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._executeWithSettlement('/api/v1/compliance', { cnpj: clean }, walletProvider);
  }

  async queryDossier360(cnpj, walletProvider = null) {
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._executeWithSettlement('/api/v1/dossier', { cnpj: clean }, walletProvider);
  }

  async queryDomainAudit(domain, walletProvider = null) {
    return this._executeWithSettlement('/api/v1/domain-audit', { domain }, walletProvider);
  }

  async queryKybAudit(cnpj, walletProvider = null) {
    const clean = String(cnpj || '').replace(/\D/g, '');
    return this._executeWithSettlement('/api/v1/kyb-audit', { cnpj: clean }, walletProvider);
  }

  async queryMarketSnapshot(walletProvider = null) {
    return this._executeWithSettlement('/api/v1/market-snapshot', {}, walletProvider);
  }

  async queryLei(lei, walletProvider = null) {
    return this._executeWithSettlement('/api/v1/lei', { lei }, walletProvider);
  }

  async queryOfac(target, walletProvider = null) {
    return this._executeWithSettlement('/api/v1/ofac', { target }, walletProvider);
  }

  async queryNotarize(content, walletProvider = null) {
    return this._executeWithSettlement('/api/v1/notarize', { content }, walletProvider);
  }

  async queryGlobalMarkets(params = {}, walletProvider = null) {
    return this._executeWithSettlement('/api/v1/global-markets', params, walletProvider);
  }

  async queryExtract(url, maxChars = null, walletProvider = null) {
    const params = maxChars ? { url, max_chars: maxChars } : { url };
    return this._executeWithSettlement('/api/v1/extract', params, walletProvider);
  }

  async queryEmailVerify(emailOrOpts, walletProvider = null) {
    const email = String(
      emailOrOpts && typeof emailOrOpts === 'object' ? (emailOrOpts.email || '') : (emailOrOpts || '')
    ).trim();
    return this._executeWithSettlement('/api/v1/email-verify', {}, walletProvider, {
      method: 'POST',
      body: { email },
    });
  }

  async queryTokenSafety(optsOrChain, address = null, walletProvider = null) {
    const isOpts = Boolean(optsOrChain && typeof optsOrChain === 'object');
    const chain = isOpts ? optsOrChain.chain : optsOrChain;
    const addr = isOpts ? (optsOrChain.address ?? optsOrChain.token) : address;
    const wp = walletProvider || (isOpts ? address : null);
    return this._executeWithSettlement('/api/v1/token-safety', { chain, address: addr }, wp);
  }

  async queryPredictionMarkets(optsOrQuery = null, limit = null, walletProvider = null) {
    const isOpts = Boolean(optsOrQuery && typeof optsOrQuery === 'object');
    const q = isOpts ? (optsOrQuery.q ?? optsOrQuery.query) : optsOrQuery;
    const source = isOpts ? optsOrQuery.source : null;
    const status = isOpts ? optsOrQuery.status : null;
    const limitVal = isOpts ? optsOrQuery.limit : limit;
    const wp = walletProvider || (isOpts ? limit : null);
    return this._executeWithSettlement('/api/v1/prediction-markets', { q, source, status, limit: limitVal }, wp);
  }

  async querySecCompany(optsOrTicker, cik = null, walletProvider = null) {
    const isOpts = Boolean(optsOrTicker && typeof optsOrTicker === 'object');
    const ticker = isOpts ? optsOrTicker.ticker : optsOrTicker;
    const cikVal = isOpts ? optsOrTicker.cik : cik;
    const formsRaw = isOpts ? optsOrTicker.forms : null;
    const forms = Array.isArray(formsRaw) ? formsRaw.join(',') : formsRaw;
    const limit = isOpts ? optsOrTicker.limit : null;
    const includeFacts = isOpts ? (optsOrTicker.includeFacts ?? optsOrTicker.include_facts) : null;
    const wp = walletProvider || (isOpts ? cik : null);
    return this._executeWithSettlement('/api/v1/sec-company', {
      ticker,
      cik: cikVal,
      forms,
      limit,
      include_facts: (includeFacts !== null && includeFacts !== undefined) ? (includeFacts ? 'true' : 'false') : null,
    }, wp);
  }

  async queryVulnAudit(optsOrPackage, ecosystem = null, version = null, walletProvider = null) {
    const isOpts = Boolean(optsOrPackage && typeof optsOrPackage === 'object');
    let id = isOpts ? (optsOrPackage.id ?? optsOrPackage.cve) : null;
    const eco = isOpts ? optsOrPackage.ecosystem : ecosystem;
    let pkg = isOpts ? (optsOrPackage.package ?? optsOrPackage.pkg) : optsOrPackage;
    const ver = isOpts ? optsOrPackage.version : version;
    if (!isOpts && !eco && typeof optsOrPackage === 'string' && /^(CVE-|GHSA-)/i.test(optsOrPackage.trim())) {
      id = optsOrPackage.trim();
      pkg = null;
    }
    const wp = walletProvider || (isOpts ? ecosystem : null);
    return this._executeWithSettlement('/api/v1/vuln-audit', { id, ecosystem: eco, package: pkg, version: ver }, wp);
  }

  async queryChainTelemetry(optsOrProtocol = null, chain = null, walletProvider = null) {
    const isOpts = Boolean(optsOrProtocol && typeof optsOrProtocol === 'object');
    let protocol = isOpts ? optsOrProtocol.protocol : null;
    let chainVal = isOpts ? optsOrProtocol.chain : chain;
    if (!isOpts && typeof optsOrProtocol === 'string' && optsOrProtocol.trim() !== '') {
      const trimmed = optsOrProtocol.trim();
      if ((chain === null || chain === undefined || chain === '') && KNOWN_CHAIN_SLUGS.has(trimmed.toLowerCase())) {
        chainVal = trimmed;
      } else {
        protocol = trimmed;
      }
    }
    const wp = walletProvider || (isOpts ? chain : null);
    return this._executeWithSettlement('/api/v1/chain-telemetry', { protocol, chain: chainVal }, wp);
  }

  async queryAbn(optsOrAbn = null, acn = null, walletProvider = null) {
    const isOpts = Boolean(optsOrAbn && typeof optsOrAbn === 'object');
    let abnVal = isOpts ? optsOrAbn.abn : optsOrAbn;
    let acnVal = isOpts ? optsOrAbn.acn : (acn && typeof acn === 'string' ? acn : null);
    if (!isOpts && abnVal && !acnVal && String(abnVal).replace(/\D/g, '').length === 9) {
      acnVal = abnVal;
      abnVal = null;
    }
    const wp = walletProvider || (isOpts ? acn : (acn && typeof acn === 'object' ? acn : null));
    return this._executeWithSettlement('/api/v1/abn', {
      abn: abnVal ? String(abnVal).replace(/\s+/g, '') : null,
      acn: acnVal ? String(acnVal).replace(/\s+/g, '') : null,
    }, wp && typeof wp === 'object' ? wp : null);
  }

  async queryBcbSgs(optsOrSeries, last = null, walletProvider = null) {
    const isOpts = Boolean(optsOrSeries && typeof optsOrSeries === 'object');
    const series = isOpts ? optsOrSeries.series : optsOrSeries;
    const lastVal = isOpts ? optsOrSeries.last : (typeof last === 'number' ? last : null);
    const wp = walletProvider || (isOpts ? last : (last && typeof last === 'object' ? last : null));
    return this._executeWithSettlement('/api/v1/bcb-sgs', {
      series,
      last: lastVal,
      start: isOpts ? optsOrSeries.start : null,
      end: isOpts ? optsOrSeries.end : null,
    }, wp && typeof wp === 'object' ? wp : null);
  }

  async queryInflationBr(walletProvider = null) {
    return this._executeWithSettlement('/api/v1/inflation-br', {}, walletProvider);
  }

  async queryMacroBr(walletProvider = null) {
    return this._executeWithSettlement('/api/v1/macro-br', {}, walletProvider);
  }
  async queryBatch(itemsOrOpts, walletProvider = null) {
    const items = Array.isArray(itemsOrOpts)
      ? itemsOrOpts
      : (itemsOrOpts && Array.isArray(itemsOrOpts.items) ? itemsOrOpts.items : []);
    return this._executeWithSettlement('/api/v1/batch', {}, walletProvider, {
      method: 'POST',
      body: { items },
    });
  }

  // Aliases de conveniencia
  get getCnpj() { return this.queryCnpj; }
  get getCep() { return this.queryCep; }
  get getForex() { return this.queryForex; }
  get getCrypto() { return this.queryCrypto; }
  get getDns() { return this.queryDns; }
  get getSsl() { return this.querySsl; }
  get getAsn() { return this.queryAsn; }
  get getIndicators() { return this.queryIndicators; }
  get getHolidays() { return this.queryHolidays; }
  get getWorkdays() { return this.queryWorkdays; }
  get getSanctions() { return this.querySanctions; }
  get getSimples() { return this.querySimples; }
  get getCompliance() { return this.queryCompliance; }
  get getDossier360() { return this.queryDossier360; }
  get getDossier() { return this.queryDossier360; }
  get getDomainAudit() { return this.queryDomainAudit; }
  get getKybAudit() { return this.queryKybAudit; }
  get getMarketSnapshot() { return this.queryMarketSnapshot; }
  get getLei() { return this.queryLei; }
  get getOfac() { return this.queryOfac; }
  get notarize() { return this.queryNotarize; }
  get getGlobalMarkets() { return this.queryGlobalMarkets; }
  get extract() { return this.queryExtract; }
  get emailVerify() { return this.queryEmailVerify; }
  get tokenSafety() { return this.queryTokenSafety; }
  get predictionMarkets() { return this.queryPredictionMarkets; }
  get secCompany() { return this.querySecCompany; }
  get vulnAudit() { return this.queryVulnAudit; }
  get chainTelemetry() { return this.queryChainTelemetry; }
  get batch() { return this.queryBatch; }
  get abn() { return this.queryAbn; }
  get getAbn() { return this.queryAbn; }
  get bcbSgs() { return this.queryBcbSgs; }
  get getBcbSgs() { return this.queryBcbSgs; }
  get inflationBr() { return this.queryInflationBr; }
  get getInflationBr() { return this.queryInflationBr; }
  get macroBr() { return this.queryMacroBr; }
  get getMacroBr() { return this.queryMacroBr; }
}
