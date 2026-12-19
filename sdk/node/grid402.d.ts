export declare const DEFAULT_GRID402_URL: string;
export declare const GRID402_ORACLE_WALLET: string;
export declare const BASE_USDC_CONTRACT: string;

export interface ServiceSummary {
    name: string;
    description: string;
    status: 'UP' | 'DEGRADED' | 'DOWN';
    latency_ms?: number;
    price?: string;
    endpoint: string;
    category?: string;
}

export interface SummaryResponse {
    protocol: 'x402';
    network: 'Base';
    chain_id: number;
    status: 'OPERATIONAL' | 'DEGRADED' | 'DOWN';
    timestamp: string;
    services: Record<string, ServiceSummary>;
    rates_sample?: Record<string, any>;
    crypto_sample?: Record<string, any>;
    notice?: string;
}

export interface X402Challenge {
    error?: string;
    message: string;
    protocol: 'x402';
    network: 'Base';
    chain_id: number;
    token: string;
    token_contract: string;
    price_usdc: string;
    price_raw_units?: number;
    recipient_wallet: string;
    preview_data?: Record<string, any>;
    payment_details?: Record<string, any>;
    action_required?: string;
    docs?: string;
    payment_required?: boolean;
}

export interface ForexResponse {
    service: string;
    status: string;
    base: string;
    timestamp: string;
    rates: Record<string, {
        code: string;
        name: string;
        bid: number;
        ask: number;
        high?: number;
        low?: number;
        pctChange: number;
        timestamp?: string;
    }>;
    sandbox?: boolean;
}

export interface CryptoResponse {
    service: string;
    status: string;
    network: string;
    chain_id: number;
    timestamp: string;
    tickers: Record<string, {
        symbol: string;
        name: string;
        price_usd: number;
        timestamp?: string;
    }>;
    sandbox?: boolean;
}

export interface DnsResponse {
    success: boolean;
    domain: string;
    timestamp: string;
    records: {
        A?: string[];
        AAAA?: string[];
        MX?: Array<{ host: string; pri: number }>;
        TXT?: string[];
        NS?: string[];
        CNAME?: string[];
    };
    sandbox?: boolean;
    error?: string;
}

export interface SslResponse {
    success: boolean;
    host: string;
    port: number;
    timestamp: string;
    certificate?: {
        common_name: string;
        issuer: string;
        valid_from: string;
        valid_to: string;
        days_remaining: number;
        is_valid: boolean;
        subject_alt_names: string[];
    };
    sandbox?: boolean;
    error?: string;
}

export interface AsnResponse {
    success: boolean;
    ip: string;
    timestamp: string;
    asn?: string;
    org?: string;
    country?: string;
    cidr?: string;
    sandbox?: boolean;
    error?: string;
}

export interface CepResponse {
    success: boolean;
    cep: string;
    logradouro?: string;
    bairro?: string;
    cidade?: string;
    uf?: string;
    ibge?: string;
    ddd?: string;
    sandbox?: boolean;
    error?: string;
}

export interface CnpjResponse {
    success: boolean;
    cnpj: string;
    razao_social: string;
    nome_fantasia?: string;
    situacao_cadastral?: string;
    data_inicio_atividade?: string;
    cnae_fiscal?: string;
    cnae_fiscal_descricao?: string;
    logradouro?: string;
    numero?: string;
    municipio?: string;
    uf?: string;
    capital_social?: number;
    sandbox?: boolean;
    error?: string;
}

export interface IndicatorsResponse {
    status: string;
    service: string;
    timestamp: string;
    indicators: {
        selic_target: number;
        selic_daily: number;
        cdi_annual: number;
        cdi_daily: number;
        ipca_12m: number;
        ipca_monthly: number;
        reference_date: string;
        ipca_reference_month: string;
    };
    source: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
}

export interface HolidayItem {
    date: string;
    name: string;
    type: 'national' | 'banking' | 'religious' | string;
    day_of_week: string;
    is_banking_holiday: boolean;
}

export interface HolidaysResponse {
    status: string;
    service: string;
    year: number;
    total_holidays: number;
    holidays: HolidayItem[];
    source: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
}

export interface AbnParams {
    abn?: string;
    acn?: string;
    paymentTxHash?: string;
}

export interface BcbSgsParams {
    series: number | string;
    last?: number;
    start?: string;
    end?: string;
    paymentTxHash?: string;
}
export interface WorkdaysParams {
    startDate?: string;
    endDate?: string;
    days?: number;
    date?: string;
    start_date?: string;
    end_date?: string;
}

export interface WorkdaysResponse {
    status: string;
    service: string;
    mode: 'range' | 'projection' | 'check' | string;
    convention: string;
    start_date?: string;
    end_date?: string;
    target_date?: string;
    workdays?: number;
    calendar_days?: number;
    start_is_workday?: boolean;
    end_is_workday?: boolean;
    target_is_workday?: boolean;
    is_workday?: boolean;
    day_type?: 'workday' | 'weekend' | 'holiday' | string;
    description?: string;
    holiday_name?: string | null;
    next_workday?: string;
    holidays_in_range?: Array<{ date: string; name: string }>;
    holidays_in_projection?: Array<{ date: string; name: string }>;
    tariff_usdc: string;
    sandbox?: boolean;
    error?: string;
}

export interface SanctionItem {
    cadastro?: string;
    motivo?: string;
    orgao_sancionador?: string;
    data_inicio?: string;
    data_fim?: string | null;
    abrangencia?: string;
    processo?: string;
}

export interface SanctionsResponse {
    status: string;
    service: string;
    cnpj: string;
    has_sanctions: boolean;
    total_sanctions: number;
    sanctions?: SanctionItem[];
    sources?: string[];
    risk_level?: string;
    tariff_usdc: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
}

export interface SimplesResponse {
    status: string;
    service: string;
    cnpj: string;
    optante_simples: boolean;
    data_opcao_simples?: string | null;
    data_exclusao_simples?: string | null;
    optante_simei: boolean;
    data_opcao_simei?: string | null;
    data_exclusao_simei?: string | null;
    regime_tributario?: string;
    situacao_simples?: string;
    situacao_simei?: string;
    tariff_usdc: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
}

export interface ComplianceFactors {
    cadastral_status?: string;
    has_sanctions?: boolean;
    total_sanctions?: number;
    tax_regime?: string;
    is_mei?: boolean;
    has_qsa?: boolean;
    is_matrix?: boolean;
}

export interface ComplianceResponse {
    status: string;
    service: string;
    cnpj: string;
    compliance_score: number;
    risk_tier: 'BAIXO' | 'MEDIO' | 'ALTO' | 'CRITICO' | string;
    summary: string;
    razao_social?: string;
    nome_fantasia?: string | null;
    situacao_cadastral?: string;
    optante_simples?: boolean;
    optante_simei?: boolean;
    has_sanctions?: boolean;
    total_sanctions?: number;
    sanctions?: SanctionItem[];
    factors?: ComplianceFactors;
    checked_sources?: string[];
    tariff_usdc: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
}

export interface Dossier360Response {
    status: string;
    service: string;
    cnpj: string;
    integrity_score: number;
    verdict: {
        decision: 'APPROVED' | 'FLAGGED' | 'REJECTED' | string;
        risk_level: 'LOW' | 'MEDIUM' | 'HIGH' | 'CRITICAL' | string;
        flags: string[];
        summary_for_ai: string;
    };
    company: Record<string, any>;
    tax_regime: Record<string, any>;
    sanctions: Record<string, any>;
    tariff_usdc: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
}

export interface EmailVerifyOptions {
    email: string;
    paymentTxHash?: string;
}

export interface TokenSafetyParams {
    chain?: 'base' | 'ethereum' | 'polygon' | 'arbitrum' | 'solana' | string;
    address?: string;
    token?: string;
    paymentTxHash?: string;
}

export interface TokenSafetyResponse {
    success?: boolean;
    status?: string;
    service: string;
    chain?: string;
    address?: string;
    safety_score?: number;
    verdict?: 'SAFE' | 'CAUTION' | 'HIGH_RISK' | 'CRITICAL' | string;
    risks?: Record<string, any>;
    liquidity?: Record<string, any>;
    tariff_usdc?: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
    [key: string]: any;
}

export interface PredictionMarketsParams {
    q?: string;
    query?: string;
    source?: 'all' | 'polymarket' | 'kalshi' | string;
    status?: 'active' | 'closed' | string;
    limit?: number;
    paymentTxHash?: string;
}

export interface PredictionMarketsResponse {
    success?: boolean;
    status?: string;
    service: string;
    markets?: Array<Record<string, any>>;
    total?: number;
    tariff_usdc?: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
    [key: string]: any;
}

export interface SecCompanyParams {
    ticker?: string;
    cik?: string;
    forms?: string | string[];
    limit?: number;
    includeFacts?: boolean;
    include_facts?: boolean;
    paymentTxHash?: string;
}

export interface SecCompanyResponse {
    success?: boolean;
    status?: string;
    service: string;
    cik?: string;
    ticker?: string;
    name?: string;
    filings?: Array<Record<string, any>>;
    facts?: Record<string, any>;
    facts_status?: string;
    tariff_usdc?: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
    [key: string]: any;
}

export interface VulnAuditParams {
    id?: string;
    cve?: string;
    ecosystem?: 'npm' | 'PyPI' | 'Go' | 'Maven' | 'Packagist' | 'crates.io' | 'NuGet' | 'RubyGems' | string;
    package?: string;
    pkg?: string;
    version?: string;
    paymentTxHash?: string;
}

export interface VulnAuditResponse {
    success?: boolean;
    status?: string;
    service: string;
    verdict?: 'CLEAN' | 'LOW' | 'MODERATE' | 'HIGH' | 'CRITICAL' | 'CRITICAL_KEV' | string;
    actively_exploited_kev?: boolean;
    vulnerabilities?: Array<Record<string, any>>;
    tariff_usdc?: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
    [key: string]: any;
}

export interface ChainTelemetryParams {
    protocol?: string;
    chain?: 'base' | 'ethereum' | 'polygon' | 'arbitrum' | 'solana' | string;
    paymentTxHash?: string;
}

export interface ChainTelemetryResponse {
    success?: boolean;
    status?: string;
    service: string;
    chain?: string;
    block_height?: number;
    slot?: number;
    rpc_latency_ms?: number;
    tvl_usd?: number;
    tariff_usdc?: string;
    cached?: boolean;
    sandbox?: boolean;
    error?: string;
    [key: string]: any;
}

export interface BatchItem {
    service: string;
    params?: Record<string, any>;
}

export interface BatchOptions {
    items: BatchItem[];
    paymentTxHash?: string;
}

export interface BatchResponse {
    success?: boolean;
    status?: string;
    service: string;
    results?: Array<Record<string, any>>;
    batch_summary?: {
        total_items?: number;
        succeeded?: number;
        failed?: number;
        credits_charged?: number;
        credits_refunded?: number;
        [key: string]: any;
    };
    sandbox?: boolean;
    error?: string;
    [key: string]: any;
}

export interface OracleProof {
    oracle_address: string;
    timestamp: number;
    data_hash: string;
    signature: string;
    algorithm: string;
    sandbox: boolean;
}

export interface OracleVerificationResult {
    valid: boolean;
    oracleAddress?: string;
    timestamp?: number;
    sandbox?: boolean;
    error?: string;
    expectedHash?: string;
    receivedHash?: string;
}

export interface SettlementReceipt {
    settled: boolean;
    tx_hash: string;
    price_usdc: string;
    network: string;
    token: string;
}

export declare class Grid402Error extends Error {}

export declare class PaymentRequiredError extends Grid402Error {
    challenge: X402Challenge;
    recipientWallet: string;
    priceUsdc: string;
    network: string;
    chainId: number;
    token: string;
    tokenContract: string;
    previewData: Record<string, any> | null;
    paymentDetails: Record<string, any> | null;
}

export declare class ReplayAttackError extends Grid402Error {}

export interface Grid402Options {
    baseUrl?: string;
    sandbox?: boolean;
    sessionPass?: string;
    rapidApiKey?: string;
    paymentTxHash?: string;
    timeout?: number;
    raiseForPayment?: boolean;
}

export declare class Grid402Client {
    baseUrl: string;
    sandbox: boolean;
    sessionPass: string | null;
    rapidApiKey: string | null;
    paymentTxHash: string | null;
    timeout: number;
    raiseForPayment: boolean;

    constructor(options?: Grid402Options);

    getSummary(): Promise<SummaryResponse>;
    getChallenge(endpoint?: string): Promise<X402Challenge>;
    getForex(paymentTxHash?: string): Promise<ForexResponse>;
    getCrypto(paymentTxHash?: string, symbol?: string): Promise<CryptoResponse>;
    getDns(domain: string, paymentTxHash?: string): Promise<DnsResponse>;
    getSsl(host: string, paymentTxHash?: string): Promise<SslResponse>;
    getAsn(ip?: string, paymentTxHash?: string): Promise<AsnResponse>;
    getCep(code: string, paymentTxHash?: string): Promise<CepResponse>;
    getCnpj(cnpj: string, paymentTxHash?: string): Promise<CnpjResponse>;
    getIndicators(paymentTxHash?: string): Promise<IndicatorsResponse>;
    getHolidays(year?: number, paymentTxHash?: string): Promise<HolidaysResponse>;
    getWorkdays(params?: WorkdaysParams, paymentTxHash?: string): Promise<WorkdaysResponse>;
    getSanctions(cnpj: string, paymentTxHash?: string): Promise<SanctionsResponse>;
    getSimples(cnpj: string, paymentTxHash?: string): Promise<SimplesResponse>;
    getCompliance(cnpj: string, paymentTxHash?: string): Promise<ComplianceResponse>;
    getDossier360(cnpj: string, paymentTxHash?: string): Promise<Dossier360Response>;
    getDossier(cnpj: string, paymentTxHash?: string): Promise<Dossier360Response>;
    getDomainAudit(domain: string, paymentTxHash?: string): Promise<Record<string, any>>;
    getKybAudit(cnpj: string, paymentTxHash?: string): Promise<Record<string, any>>;
    getMarketSnapshot(paymentTxHash?: string): Promise<Record<string, any>>;
    getLei(lei: string, paymentTxHash?: string): Promise<Record<string, any>>;
    getOfac(target: string, paymentTxHash?: string): Promise<Record<string, any>>;
    notarize(content: string, paymentTxHash?: string): Promise<Record<string, any>>;
    getNotarize(content: string, paymentTxHash?: string): Promise<Record<string, any>>;
    getGlobalMarkets(params?: { market?: string; base?: string; date?: string }, paymentTxHash?: string): Promise<Record<string, any>>;
    extract(url: string, maxChars?: number | null, paymentTxHash?: string): Promise<Record<string, any>>;
    getExtract(url: string, maxChars?: number | null, paymentTxHash?: string): Promise<Record<string, any>>;
    emailVerify(emailOrOpts: string | EmailVerifyOptions, paymentTxHash?: string): Promise<Record<string, any>>;
    getEmailVerify(emailOrOpts: string | EmailVerifyOptions, paymentTxHash?: string): Promise<Record<string, any>>;
    tokenSafety(optsOrChain: string | TokenSafetyParams, address?: string, paymentTxHash?: string): Promise<TokenSafetyResponse>;
    predictionMarkets(optsOrQuery?: string | PredictionMarketsParams, limit?: number | string, paymentTxHash?: string): Promise<PredictionMarketsResponse>;
    secCompany(optsOrTicker: string | SecCompanyParams, cik?: string, paymentTxHash?: string): Promise<SecCompanyResponse>;
    vulnAudit(optsOrPackage: string | VulnAuditParams, ecosystem?: string, version?: string, paymentTxHash?: string): Promise<VulnAuditResponse>;
    chainTelemetry(optsOrProtocol?: string | ChainTelemetryParams, chain?: string, paymentTxHash?: string): Promise<ChainTelemetryResponse>;
    batch(itemsOrOpts: BatchItem[] | BatchOptions, paymentTxHash?: string): Promise<BatchResponse>;
    abn(optsOrAbn?: string | AbnParams, acn?: string, paymentTxHash?: string): Promise<Record<string, any>>;
    getAbn(optsOrAbn?: string | AbnParams, acn?: string, paymentTxHash?: string): Promise<Record<string, any>>;
    bcbSgs(optsOrSeries: number | string | BcbSgsParams, last?: number, paymentTxHash?: string): Promise<Record<string, any>>;
    getBcbSgs(optsOrSeries: number | string | BcbSgsParams, last?: number, paymentTxHash?: string): Promise<Record<string, any>>;
    inflationBr(paymentTxHash?: string): Promise<Record<string, any>>;
    getInflationBr(paymentTxHash?: string): Promise<Record<string, any>>;
    macroBr(paymentTxHash?: string): Promise<Record<string, any>>;
    getMacroBr(paymentTxHash?: string): Promise<Record<string, any>>;
    getPassBalance(token?: string): Promise<Record<string, any>>;
    getPassStatement(token?: string, filters?: { endpoint?: string; outcome?: string }): Promise<Record<string, any>>;
    verifyProof(response: Record<string, any>, expectedOracleAddress?: string, oraclePublicKey?: string): OracleVerificationResult;
    isHealthy(serviceName?: string): Promise<boolean>;
    guard<T>(serviceName: string, action: () => Promise<T> | T, fallback?: () => Promise<T> | T): Promise<T>;
}

export interface ActionProviderOptions {
    baseUrl?: string;
    sandbox?: boolean;
    sessionPass?: string;
}

export interface WalletProvider {
    transfer?(params: { to: string; amount: string; assetId: string }): Promise<any>;
    sendTransaction?(params: { to: string; data: string; value: bigint }): Promise<any>;
    waitForTransactionReceipt?(txHash: string): Promise<any>;
}

export declare class Grid402ActionProvider {
    baseUrl: string;
    sandbox: boolean;
    sessionPass: string | null;

    constructor(options?: ActionProviderOptions);

    getSummary(): Promise<SummaryResponse>;
    queryForex(walletProvider?: WalletProvider): Promise<ForexResponse>;
    queryCrypto(walletProvider?: WalletProvider, symbol?: string): Promise<CryptoResponse>;
    queryDns(domain: string, walletProvider?: WalletProvider): Promise<DnsResponse>;
    querySsl(host: string, walletProvider?: WalletProvider): Promise<SslResponse>;
    queryAsn(ip?: string, walletProvider?: WalletProvider): Promise<AsnResponse>;
    queryCep(code: string, walletProvider?: WalletProvider): Promise<CepResponse>;
    queryCnpj(cnpj: string, walletProvider?: WalletProvider): Promise<CnpjResponse>;
    queryIndicators(walletProvider?: WalletProvider): Promise<IndicatorsResponse>;
    queryHolidays(year?: number, walletProvider?: WalletProvider): Promise<HolidaysResponse>;
    queryWorkdays(params?: WorkdaysParams, walletProvider?: WalletProvider): Promise<WorkdaysResponse>;
    querySanctions(cnpj: string, walletProvider?: WalletProvider): Promise<SanctionsResponse>;
    querySimples(cnpj: string, walletProvider?: WalletProvider): Promise<SimplesResponse>;
    queryCompliance(cnpj: string, walletProvider?: WalletProvider): Promise<ComplianceResponse>;
    queryDossier360(cnpj: string, walletProvider?: WalletProvider): Promise<Dossier360Response>;
    queryDomainAudit(domain: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryKybAudit(cnpj: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryMarketSnapshot(walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryLei(lei: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryOfac(target: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryNotarize(content: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryGlobalMarkets(params?: { market?: string; base?: string; date?: string }, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryExtract(url: string, maxChars?: number | null, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryEmailVerify(emailOrOpts: string | EmailVerifyOptions, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryTokenSafety(optsOrChain: string | TokenSafetyParams, address?: string | WalletProvider, walletProvider?: WalletProvider): Promise<TokenSafetyResponse>;
    queryPredictionMarkets(optsOrQuery?: string | PredictionMarketsParams, limit?: number | WalletProvider, walletProvider?: WalletProvider): Promise<PredictionMarketsResponse>;
    querySecCompany(optsOrTicker: string | SecCompanyParams, cik?: string | WalletProvider, walletProvider?: WalletProvider): Promise<SecCompanyResponse>;
    queryVulnAudit(optsOrPackage: string | VulnAuditParams, ecosystem?: string | WalletProvider, version?: string, walletProvider?: WalletProvider): Promise<VulnAuditResponse>;
    queryChainTelemetry(optsOrProtocol?: string | ChainTelemetryParams, chain?: string | WalletProvider, walletProvider?: WalletProvider): Promise<ChainTelemetryResponse>;
    queryBatch(itemsOrOpts: BatchItem[] | BatchOptions, walletProvider?: WalletProvider): Promise<BatchResponse>;
    queryAbn(optsOrAbn?: string | AbnParams, acn?: string | WalletProvider, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryBcbSgs(optsOrSeries: number | string | BcbSgsParams, last?: number | WalletProvider, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryInflationBr(walletProvider?: WalletProvider): Promise<Record<string, any>>;
    queryMacroBr(walletProvider?: WalletProvider): Promise<Record<string, any>>;

    abn(optsOrAbn?: string | AbnParams, acn?: string | WalletProvider, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    getAbn(optsOrAbn?: string | AbnParams, acn?: string | WalletProvider, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    bcbSgs(optsOrSeries: number | string | BcbSgsParams, last?: number | WalletProvider, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    getBcbSgs(optsOrSeries: number | string | BcbSgsParams, last?: number | WalletProvider, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    inflationBr(walletProvider?: WalletProvider): Promise<Record<string, any>>;
    getInflationBr(walletProvider?: WalletProvider): Promise<Record<string, any>>;
    macroBr(walletProvider?: WalletProvider): Promise<Record<string, any>>;
    getMacroBr(walletProvider?: WalletProvider): Promise<Record<string, any>>;    getCnpj(cnpj: string, walletProvider?: WalletProvider): Promise<CnpjResponse>;
    getCep(code: string, walletProvider?: WalletProvider): Promise<CepResponse>;
    getForex(walletProvider?: WalletProvider): Promise<ForexResponse>;
    getCrypto(walletProvider?: WalletProvider, symbol?: string): Promise<CryptoResponse>;
    getDns(domain: string, walletProvider?: WalletProvider): Promise<DnsResponse>;
    getSsl(host: string, walletProvider?: WalletProvider): Promise<SslResponse>;
    getAsn(ip?: string, walletProvider?: WalletProvider): Promise<AsnResponse>;
    getIndicators(walletProvider?: WalletProvider): Promise<IndicatorsResponse>;
    getHolidays(year?: number, walletProvider?: WalletProvider): Promise<HolidaysResponse>;
    getWorkdays(params?: WorkdaysParams, walletProvider?: WalletProvider): Promise<WorkdaysResponse>;
    getSanctions(cnpj: string, walletProvider?: WalletProvider): Promise<SanctionsResponse>;
    getSimples(cnpj: string, walletProvider?: WalletProvider): Promise<SimplesResponse>;
    getCompliance(cnpj: string, walletProvider?: WalletProvider): Promise<ComplianceResponse>;
    getDossier360(cnpj: string, walletProvider?: WalletProvider): Promise<Dossier360Response>;
    getDossier(cnpj: string, walletProvider?: WalletProvider): Promise<Dossier360Response>;
    getDomainAudit(domain: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    getKybAudit(cnpj: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    getMarketSnapshot(walletProvider?: WalletProvider): Promise<Record<string, any>>;
    getLei(lei: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    getOfac(target: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    notarize(content: string, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    getGlobalMarkets(params?: { market?: string; base?: string; date?: string }, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    extract(url: string, maxChars?: number | null, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    emailVerify(emailOrOpts: string | EmailVerifyOptions, walletProvider?: WalletProvider): Promise<Record<string, any>>;
    tokenSafety(optsOrChain: string | TokenSafetyParams, address?: string | WalletProvider, walletProvider?: WalletProvider): Promise<TokenSafetyResponse>;
    predictionMarkets(optsOrQuery?: string | PredictionMarketsParams, limit?: number | WalletProvider, walletProvider?: WalletProvider): Promise<PredictionMarketsResponse>;
    secCompany(optsOrTicker: string | SecCompanyParams, cik?: string | WalletProvider, walletProvider?: WalletProvider): Promise<SecCompanyResponse>;
    vulnAudit(optsOrPackage: string | VulnAuditParams, ecosystem?: string | WalletProvider, version?: string, walletProvider?: WalletProvider): Promise<VulnAuditResponse>;
    chainTelemetry(optsOrProtocol?: string | ChainTelemetryParams, chain?: string | WalletProvider, walletProvider?: WalletProvider): Promise<ChainTelemetryResponse>;
    batch(itemsOrOpts: BatchItem[] | BatchOptions, walletProvider?: WalletProvider): Promise<BatchResponse>;
}

export declare function verifyOracleProof(
    response: Record<string, any>,
    expectedOracleAddress?: string,
    oraclePublicKey?: string
): OracleVerificationResult;
