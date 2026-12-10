# Grid402 - SDK Node.js e TypeScript Oficial (`v2.10.0`)

Biblioteca cliente oficial para integração com o ecossistema **Grid402** e consumo de micro-serviços de dados abertos, segurança Web3, mercados globais, compliance KYB/AML e utilitários de rede sob o protocolo **HTTP 402 (x402)** com liquidação USDC e **Session Pass**.

Projetada para agentes autônomos de IA, Coinbase AgentKit, LangChain.js, ElizaOS e aplicações Node.js, Next.js e TypeScript.

---

## Recursos Principais

- **Paridade Global (35 Serviços do Catálogo Grid402):** Segurança de tokens multi-chain (`tokenSafety`), mercados de previsão (`predictionMarkets`), SEC EDGAR (`secCompany`), auditoria de vulnerabilidades OSV + CISA KEV (`vulnAudit`), telemetria multi-chain (`chainTelemetry`), execução em lote (`batch`), verificação de e-mail Zero-PII via `POST` (`emailVerify`), extração Web-to-Markdown (`extract`), KYB 360 (`getDossier360`), OFAC/ONU/EU/UK/AU AML (`getOfac`), GLEIF LEI (`getLei`), Receita Federal (`getCnpj`), ANBIMA, Forex, Cripto, DNS, SSL, ASN e utilitários gratuitos de Session Pass e Proof of Data.
- **Zero-PII por Padrão:** `emailVerify()` envia `POST /api/v1/email-verify` com corpo JSON `{"email": "..."}` — nunca expõe o e-mail em query string.
- **Suporte Híbrido ESM e CJS:** Compatível nativamente com `import` (`grid402.mjs`) e `require` (`grid402.cjs`).
- **Modo Sandbox Gratuito e Session Pass:** Teste sem custos com `sandbox: true` ou execute em `<15ms` com `sessionPass` (`GRID402_SESSION_PASS`).
- **Integração Nativa com Agentes:** Inclui `Grid402ActionProvider` com auto-liquidação USDC na Base.
- **Tipagem TypeScript Estrita:** Definições completas em `grid402.d.ts`.
- **Zero Dependências Externas:** Construído sobre `fetch` e `node:crypto` nativos do Node.js 18+.

---

## Instalação

```bash
npm install grid402
```

---

## Início Rápido

### 1. Consultas em Modo Sandbox ou Session Pass

```javascript
import { Grid402Client } from 'grid402';

// Modo Sandbox gratuito (ou passe { sessionPass: process.env.GRID402_SESSION_PASS })
const client = new Grid402Client({ sandbox: true });

// 1. Auditoria de segurança de token multi-chain (GoPlus + DexScreener)
const safety = await client.tokenSafety('base', '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913');
console.log('Veredito token:', safety.verdict, safety.safety_score);

// 2. Telemetria multi-chain em tempo real (RPC + DeFiLlama TVL)
const telemetry = await client.chainTelemetry({ chain: 'base' });
console.log('Bloco / Latência:', telemetry.block_height, telemetry.rpc_latency_ms);

// 3. Mercados de previsão normalizados (Polymarket + Kalshi)
const markets = await client.predictionMarkets({ q: 'bitcoin', limit: 5 });
console.log('Mercados:', markets.markets?.length);

// 4. SEC EDGAR (perfil corporativo, 10-K/10-Q/8-K e fatos XBRL opcionais)
const sec = await client.secCompany({ ticker: 'AAPL', forms: '10-K,10-Q', limit: 5 });
console.log('SEC CIK:', sec.cik);

// 5. Auditoria de vulnerabilidades (OSV.dev + CISA KEV)
const vuln = await client.vulnAudit('lodash', 'npm', '4.17.20');
console.log('Veredito CVE:', vuln.verdict, 'KEV:', vuln.actively_exploited_kev);

// 6. Verificação de e-mail B2B Zero-PII (POST JSON sem e-mail na URL)
const emailCheck = await client.emailVerify('dev@grid402.online');
console.log('Entregabilidade:', emailCheck);

// 7. Execução em lote (1 a 5 serviços pagos em um único POST; máx. 2 em sandbox)
const batchRes = await client.batch([
  { service: 'dns', params: { domain: 'base.org' } },
  { service: 'chain-telemetry', params: { chain: 'base' } },
]);
console.log('Resumo batch:', batchRes.batch_summary);
```

---

### 2. Uso com CommonJS (`require`)

```javascript
const { Grid402Client } = require('grid402');

const client = new Grid402Client({ sandbox: true });
client.getSummary().then((summary) => {
  console.log('Status do Grid402:', summary.status);
});
```

---

### 3. Tratamento Estruturado de HTTP 402 e Teaser Data

```javascript
import { Grid402Client, PaymentRequiredError } from 'grid402';

const client = new Grid402Client({ sandbox: false });

try {
  const dados = await client.getCnpj('00000000000191');
} catch (err) {
  if (err instanceof PaymentRequiredError) {
    console.log('Preço exigido:', err.priceUsdc, err.token);
    console.log('Carteira recebedora:', err.recipientWallet);
    console.log('Amostra gratuita:', err.previewData);
  }
}
```

---

### 4. Utilização com Coinbase AgentKit e Auto-Liquidação

```javascript
import { Grid402ActionProvider } from 'grid402';

const provider = new Grid402ActionProvider();

const resultado = await provider.queryCnpj('00000000000191', meuWalletProvider);
console.log('Razão Social:', resultado.razao_social);
console.log('Comprovante on-chain:', resultado._x402_settlement);
```

---

### 5. Verificação Criptográfica de Prova de Autenticidade (`_oracle_proof`)

Todas as respostas pagas e de sandbox incluem `_oracle_proof` assinado via ECDSA `secp256k1` pela carteira oficial do Grid402 (`0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`):

```javascript
import { Grid402Client } from 'grid402';

const client = new Grid402Client({ sandbox: true });
const dados = await client.getWorkdays({ startDate: '2026-11-06', endDate: '2026-11-13' });

const verificacao = client.verifyProof(dados);
if (verificacao.valid) {
  console.log('Dados autênticos assinados pelo oráculo Grid402!');
} else {
  console.error('Falha na autenticidade dos dados:', verificacao.error);
}
```

---

## Catálogo Completo de Ferramentas (35 Serviços)

| Método SDK | Endpoint | Descrição | Preço Base (USDC) |
|---|---|---|---|
| `getSummary()` | `GET /status` | Resumo operacional consolidado e saúde dos serviços | Gratuito |
| `getPassBalance(token?)` | `GET /api/v1/pass/balance` | Saldo de créditos e Spend Controls do Session Pass | Gratuito |
| `getPassStatement(token?, filters?)` | `GET /api/v1/pass/statement` | Extrato Zero-PII (últimos 200 lançamentos) | Gratuito |
| `verifyProof(response)` | Local (ECDSA secp256k1) | Validação criptográfica local de `_oracle_proof` | Gratuito |
| `getForex(txHash?)` | `GET /api/v1/forex` | Cotações cambiais PTAX (USD, EUR, GBP → BRL) | 0.0050 |
| `getCrypto(txHash?, symbol?)` | `GET /api/v1/crypto` | Preços spot de BTC, ETH, SOL, USDC e BASE | 0.0050 |
| `getDns(domain, txHash?)` | `GET /api/v1/dns` | Resolução DNS (A, AAAA, MX, TXT, NS, CNAME) | 0.0050 |
| `getSsl(host, txHash?)` | `GET /api/v1/ssl` | Auditoria de certificado TLS/SSL na porta 443 | 0.0050 |
| `getAsn(ip?, txHash?)` | `GET /api/v1/asn` | Telemetria de roteamento BGP, CIDR e ASN | 0.0050 |
| `getCep(code, txHash?)` | `GET /api/v1/cep` | Endereçamento postal brasileiro e código IBGE | 0.0050 |
| `getIndicators(txHash?)` | `GET /api/v1/indicators` | Indicadores BCB/IBGE (Selic, CDI, IPCA) | 0.0050 |
| `getHolidays(year?, txHash?)` | `GET /api/v1/holidays` | Feriados nacionais e bancários (ANBIMA/Febraban) | 0.0050 |
| `getWorkdays(params?, txHash?)` | `GET /api/v1/workdays` | Calculadora de dias úteis financeiros ANBIMA | 0.0050 |
| `notarize(content, txHash?)` | `GET /api/v1/notarize` | Prova de existência SHA-256 + timestamp ECDSA | 0.0050 |
| `getGlobalMarkets(params?, txHash?)` | `GET /api/v1/global-markets` | Calendário de bolsas (US, EU, UK, BR) e 30+ taxas BCE | 0.0050 |
| `extract(url, maxChars?, txHash?)` | `GET /api/v1/extract` | Extrator HTML → Markdown limpo protegido contra SSRF | 0.0050 |
| `emailVerify(emailOrOpts, txHash?)` | `POST /api/v1/email-verify` | Auditoria de e-mail B2B Zero-PII (RFC, MX, SPF, DMARC) | 0.0050 |
| `vulnAudit(optsOrPkg, eco?, ver?, txHash?)` | `GET /api/v1/vuln-audit` | Auditoria de CVEs e pacotes (OSV.dev + CISA KEV) | 0.0050 |
| `chainTelemetry(optsOrProto?, chain?, txHash?)` | `GET /api/v1/chain-telemetry` | Telemetria RPC (bloco/slot, gas, latência) e TVL DeFiLlama | 0.0050 |
| `batch(itemsOrOpts, txHash?)` | `POST /api/v1/batch` | Execução em lote (1–5 itens pagos; soma exata dos itens) | Soma dos itens |
| `getCnpj(cnpj, txHash?)` | `GET /api/v1/cnpj` | Dados cadastrais PJ na Receita Federal (sem PII de sócios) | 0.0100 |
| `getLei(lei, txHash?)` | `GET /api/v1/lei` | Identidade corporativa global ISO 17442 (GLEIF LEI) | 0.0100 |
| `getSanctions(cnpj, txHash?)` | `GET /api/v1/sanctions` | Sanções administrativas CEIS e CNEP (CGU) | 0.0100 |
| `getSimples(cnpj, txHash?)` | `GET /api/v1/simples` | Enquadramento tributário Simples Nacional e SIMEI | 0.0100 |
| `predictionMarkets(optsOrQuery?, limit?, txHash?)` | `GET /api/v1/prediction-markets` | Mercados de previsão normalizados (Polymarket + Kalshi) | 0.0100 |
| `secCompany(optsOrTicker, cik?, txHash?)` | `GET /api/v1/sec-company` | Perfil corporativo, filings e fatos XBRL (SEC EDGAR) | 0.0100 |
| `tokenSafety(optsOrChain, address?, txHash?)` | `GET /api/v1/token-safety` | Auditoria de segurança de tokens e liquidez DEX multi-chain | 0.0150 |
| `getDomainAudit(domain, txHash?)` | `GET /api/v1/domain-audit` | Pacote composto de domínio (DNS + SSL + ASN) | 0.0150 |
| `getMarketSnapshot(txHash?)` | `GET /api/v1/market-snapshot` | Pacote composto PTAX + Cripto + BCB + ANBIMA | 0.0150 |
| `getOfac(target, txHash?)` | `GET /api/v1/ofac` | Triagem de sanções globais (OFAC/UN/EU/UK/AU) e AML Web3 | 0.0200 |
| `getKybAudit(cnpj, txHash?)` | `GET /api/v1/kyb-audit` | Pacote corporativo composto (CNPJ + OFAC/UN + LEI) | 0.0250 |
| `getCompliance(cnpj, txHash?)` | `GET /api/v1/compliance` | Compliance Score 360 consolidado (0–100) | 0.0300 |
| `getDossier360(cnpj, txHash?)` | `GET /api/v1/dossier` | Dossiê KYB 360 completo com veredito determinístico IA | 0.0500 |

> Nota: O catálogo completo da plataforma também inclui `GET /api/v1/abn` (`0.0100` USDC, registro corporativo australiano ASIC ABN/ACN) e `POST /api/v1/verify` (Gratuito, verificação remota de `_oracle_proof`), disponíveis via HTTP direto ou `POST /api/v1/batch`.

---

## Licença

Distribuído sob os termos da licença MIT. Consulte o arquivo `LICENSE` para detalhes.
