# Grid402 Client SDKs

Bibliotecas oficiais de integração cliente (zero dependências externas) para agentes autônomos de IA e sistemas M2M consumirem o catálogo completo do **Grid402** sob o protocolo **HTTP 402 (x402)** com suporte a micropagamentos USDC, Session Pass, RapidAPI e verificação criptográfica local (`_oracle_proof`).

---

## 🟢 Node.js / TypeScript SDK (`sdk/node/`, v2.10.0)

Suporte nativo a **ESM** (`grid402.mjs`), **CommonJS** (`grid402.cjs`) e **TypeScript** (`grid402.d.ts`), sem dependências externas no Node.js 18+.

### Instalação e Uso

```bash
npm install grid402
```

```javascript
import { Grid402Client, PaymentRequiredError } from 'grid402';

// Use sandbox: true para testes gratuitos ou sessionPass / paymentTxHash em produção
const client = new Grid402Client({ sandbox: true });

// 1. Resumo operacional gratuito dos serviços
const summary = await client.getSummary();
console.log('Status do hub:', summary.status);

// 2. Segurança de tokens multi-chain e telemetria RPC
const safety = await client.tokenSafety('base', '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913');
const telemetry = await client.chainTelemetry({ chain: 'base' });

// 3. Mercados globais, SEC EDGAR, vulnerabilidades e batch
const markets = await client.predictionMarkets({ q: 'bitcoin', limit: 5 });
const sec = await client.secCompany({ ticker: 'AAPL', forms: '10-K,10-Q' });
const vuln = await client.vulnAudit('lodash', 'npm', '4.17.20');

// 4. Verificação de e-mail Zero-PII (POST JSON, sem e-mail na URL)
const emailAudit = await client.emailVerify('dev@grid402.online');

// 5. Execução em lote (1 a 5 serviços pagos em um único POST)
const batchRes = await client.batch([
  { service: 'dns', params: { domain: 'base.org' } },
  { service: 'forex', params: {} },
]);

// 6. Fluxo de desafio HTTP 402
try {
  const prodClient = new Grid402Client();
  await prodClient.getForex();
} catch (err) {
  if (err instanceof PaymentRequiredError) {
    console.log(`Preço: ${err.priceUsdc} USDC | Carteira: ${err.recipientWallet}`);
  }
}
```

Consulte a documentação completa e a tabela dos serviços em [`sdk/node/README.md`](node/README.md).

---

## 🐍 Python SDK (`python/`, v2.7.0)

O pacote oficial Python reside em [`python/`](../python/) com modelos tipados, `Grid402Client`, `Grid402ActionProvider` (Coinbase AgentKit) e verificação ECDSA `secp256k1` para todos os serviços do catálogo Grid402.

```bash
pip install grid402
```

```python
from grid402 import Grid402Client, Grid402PaymentRequiredError

client = Grid402Client(sandbox=True)

# Consultas de mercado, segurança Web3, compliance e auditoria
forex = client.get_forex()
safety = client.token_safety("base", "0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913")
email = client.email_verify("dev@grid402.online")  # POST Zero-PII
```

Consulte [`python/README.md`](../python/README.md) para a lista completa de métodos e exemplos.
