# Grid402 - SDK Python Oficial (v2.7.0)

Biblioteca Python oficial para consumo dos **35 servicos** do ecossistema **Grid402** e liquidacao autonoma de micropagamentos sob o protocolo HTTP x402 (Base, Polygon, Arbitrum e Solana) ou Session Pass pre-pago.

Projetada especificamente para agentes autonomos de inteligencia artificial, frameworks como Coinbase AgentKit, LangChain, CrewAI e desenvolvedores que buscam APIs abertas sem contas, cadastros ou cartoes de credito.

---

## Recursos Principais

- **Ecossistema Grid402 (35 Servicos):** Suporte direto aos metodos tipados (`token_safety`, `prediction_markets`, `sec_company`, `vuln_audit`, `chain_telemetry`, `batch`, `email_verify` via `POST` Zero-PII, `extract`, `dossier`, `ofac`, `lei`, `notarize`, `global_markets`, `cnpj`, `cep`, `forex`, `crypto`, `dns`, `ssl`, `asn`, `indicators`, `holidays`, `workdays`, `sanctions`, `simples`, `compliance`, `domain_audit`, `kyb_audit`, `market_snapshot`, `pass` e `summary`) com liquidacao HTTP x402 (`0.0050` a `0.0500 USDC` ou via Session Pass `1 credito = 0.0050 USDC`).
- **Privacy by Design (Zero-PII):** `email_verify(email)` envia `POST /api/v1/email-verify` com corpo JSON `{"email": email}` exclusivamente em RAM, sem expor o e-mail em URLs ou query strings.
- **Gestao Segura de Carteiras:** Nunca armazene chaves privadas no codigo; utilize carteiras dedicadas de agente com limite de saldo (Spend Controls) ou `X-Payment: pass_g402_...` (via `session_pass` ou env `GRID402_SESSION_PASS`).
- **Zero Cadastro e Zero Friccao:** Sem necessidade de chaves de API estaticas ou contratos mensais.
- **Modo Sandbox Gratuito:** Teste e homologue localmente sem custos informando `sandbox=True`.
- **Integracao Nativa com IA:** Compativel com Coinbase Developer Platform (CDP) AgentKit, LangChain e CrewAI via `Grid402ActionProvider`.
- **Validacao Estrita Pydantic e Prova Criptografica:** Schemas tipados compativeis com PEP 561 (`py.typed`) e verificacao local ECDSA `secp256k1` (`verify_proof`).
- **Arquitetura Resiliente:** Construido com a biblioteca padrao do Python para maxima leveza e portabilidade.

---

## Instalacao

Instale o pacote diretamente do PyPI:

```bash
pip install grid402
```

Para desenvolvimento local a partir do repositorio:

```bash
pip install -e ./python
```

---

## Inicio Rapido

### 1. Consultas em Modo Sandbox (Sem Custo)

Ideal para testes locais, ambientes de integracao continua e desenvolvimento:

```python
from grid402 import Grid402Client

# Inicializa o cliente apontando para o ambiente de testes gratuito
client = Grid402Client(sandbox=True)

# Consulta cadastral de Pessoa Juridica na Receita Federal
cnpj_data = client.get_cnpj("00.000.000/0001-91")
print("Razao Social:", cnpj_data.get("razao_social"))

# Auditoria de seguranca de token multi-chain (Base, ETH, Polygon, Arbitrum, Solana)
safety = client.token_safety("base", "0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913")
print("Veredito Token Safety:", safety.get("verdict"))

# Mercados preditivos normalizados (Polymarket + Kalshi)
markets = client.prediction_markets(query="bitcoin", limit=5)
print("Mercados:", len(markets.get("markets", [])))

# SEC EDGAR (perfil + filings 10-K/10-Q/8-K)
sec = client.sec_company(ticker="AAPL")
print("CIK:", sec.get("cik"))

# Auditoria de vulnerabilidades (OSV.dev + CISA KEV)
vulns = client.vuln_audit("lodash", ecosystem="npm", version="4.17.20")
print("Veredito Vuln Audit:", vulns.get("verdict"))

# Telemetria on-chain (RPC + DeFiLlama TVL)
telemetry = client.chain_telemetry(chain="base")
print("Bloco atual:", telemetry.get("block_number"))

# Auditoria de e-mail B2B Zero-PII via POST JSON
email_res = client.email_verify("contato@grid402.online")
print("Entregavel:", email_res.get("score"))

# Execucao em lote (POST /api/v1/batch com 1 a 5 servicos)
batch_res = client.batch([
    {"service": "dns", "params": {"domain": "base.org"}},
    {"service": "chain-telemetry", "params": {"chain": "base"}},
])
print("Itens processados:", batch_res.get("results"))
```

---

### 2. Tratamento Estruturado de HTTP 402

Quando chamado sem comprovante de pagamento, o Grid402 retorna uma resposta estruturada contendo o desafio com pre-visualizacao parcial dos dados (teaser data):

```python
from grid402 import Grid402Client, Grid402PaymentRequiredError

# Cliente com raise_for_payment ativado
client = Grid402Client(raise_for_payment=True)

try:
    dados = client.get_cnpj("00000000000191")
except Grid402PaymentRequiredError as erro:
    print("Desafio recebido:")
    print("Valor exigido:", erro.price_usdc, erro.token)
    print("Carteira recebedora:", erro.recipient)
    print("Rede:", erro.network)
    print("Dados parciais (amostra gratuita):", erro.preview_data)
```

---

### 3. Utilizacao com Coinbase AgentKit e Auto-Liquidacao

Agentes autonomos equipados com carteiras CDP na rede Base podem liquidar chamadas M2M (Machine-to-Machine) de forma transparente:

```python
from grid402 import Grid402ActionProvider

# Provedor compativel com Coinbase AgentKit
provider = Grid402ActionProvider()

# Ao fornecer a instancia de carteira CDP do agente (wallet_provider),
# o provedor detecta o 402, transfere o USDC e repassa os dados completos
resultado = provider.query_cnpj("00000000000191", wallet_provider=meu_wallet_provider)
print("Dados completos:", resultado)
print("Comprovante on-chain:", resultado.get("_x402_settlement"))
```

---

### 4. Schemas Tipados Pydantic

Para fluxos de trabalho tipados e validacao antecipada:

```python
from grid402 import CnpjInput, CepInput, DnsInput, SslInput, AsnInput, HolidaysInput, WorkdaysInput

# Validacao de entrada antes do envio
payload_cnpj = CnpjInput(cnpj="00.000.000/0001-91")
payload_cep = CepInput(code="01310100")
payload_dns = DnsInput(domain="base.org")
payload_holidays = HolidaysInput(year=2026)
payload_workdays = WorkdaysInput(start_date="2026-11-06", days=5)
```

---

### 5. Verificacao Criptografica de Prova de Autenticidade (Proof of Data)

Todas as respostas de dados pagas e em sandbox trazem uma prova matematica de oraculo (`_oracle_proof`) assinada via ECDSA secp256k1 pela carteira oficial do Grid402 (`0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`).

O SDK permite verificar matematicamente a integridade dos dados e a autenticidade do emissor em menos de 5 milissegundos sem chamadas de rede adicionais:

```python
from grid402 import Grid402Client

client = Grid402Client(sandbox=True)
dados = client.get_workdays(start_date="2026-11-06", days=5)

# Validacao matematica local e instantanea
verificacao = client.verify_proof(dados)

if verificacao.valid:
    print("Dados autenticos assinados pelo oraculo Grid402!")
    print("Endereco do oraculo:", verificacao.oracle_address)
    print("Carimbo temporal:", verificacao.timestamp)
else:
    print("Falha na autenticidade dos dados:", verificacao.error)
```

---

## Catalogo Completo de Ferramentas (35 Servicos)

`1 credito = 0.0050 USDC` (`5.000 raw units` na Base Mainnet).

| Metodo (`Grid402Client` / `Grid402ActionProvider`) | Rota da API | Descricao | Preco Base (USDC) |
|---|---|---|---|
| `get_summary()` | `GET /status` | Resumo operacional consolidado, latencias e 35 servicos ativos | Gratuito |
| `batch(items)` / `query_batch(items)` | `POST /api/v1/batch` | Execucao em lote de 1 a 5 servicos em uma chamada com estorno parcial | Soma dinamica |
| `token_safety(chain, address)` | `GET /api/v1/token-safety` | Score de seguranca e liquidez DEX multi-chain (GoPlus + DexScreener) | 0.0150 (3 cr) |
| `prediction_markets(query?, limit?)` | `GET /api/v1/prediction-markets` | Probabilidades normalizadas (0-100%) na Polymarket Gamma e Kalshi v2 | 0.0100 (2 cr) |
| `sec_company(ticker?, cik?)` | `GET /api/v1/sec-company` | Perfil SEC EDGAR (CIK, SIC, bolsas), filings 10-K/10-Q/8-K e fatos XBRL | 0.0100 (2 cr) |
| `vuln_audit(package?, ecosystem?, version?, id?)` | `GET /api/v1/vuln-audit` | Auditoria de vulnerabilidades OSV.dev + CISA KEV por pacote ou CVE/GHSA | 0.0050 (1 cr) |
| `chain_telemetry(protocol?, chain?)` | `GET /api/v1/chain-telemetry` | Bloco/slot RPC ao vivo, gas/priority fees e TVL DeFiLlama multi-chain | 0.0050 (1 cr) |
| `get_dossier_360(cnpj)` / `get_dossier(cnpj)` | `GET /api/v1/dossier` | Dossie KYB 360 completo com veredito deterministico para IA | 0.0500 (10 cr) |
| `get_compliance(cnpj)` | `GET /api/v1/compliance` | Score de Compliance 360 (0 a 100) cruzando Receita Federal e CGU | 0.0300 (6 cr) |
| `get_kyb_audit(cnpj)` | `GET /api/v1/kyb-audit` | Bundle KYB global: CNPJ + sancoes OFAC/ONU + GLEIF LEI | 0.0250 (5 cr) |
| `get_ofac(target)` | `GET /api/v1/ofac` | Triagem de sancoes globais (OFAC SDN, ONU, UE, UK, AU) e AML Web3 | 0.0200 (4 cr) |
| `get_domain_audit(domain)` | `GET /api/v1/domain-audit` | Auditoria consolidada de dominio (DNS + TLS/SSL + BGP/ASN) | 0.0150 (3 cr) |
| `get_market_snapshot()` | `GET /api/v1/market-snapshot` | Panorama macro unico: PTAX FX + Cripto + Selic/CDI/IPCA + ANBIMA | 0.0150 (3 cr) |
| `get_cnpj(cnpj)` | `GET /api/v1/cnpj` | Dados cadastrais publicos de PJ na Receita Federal (sem PII de socios) | 0.0100 (2 cr) |
| `get_simples(cnpj)` | `GET /api/v1/simples` | Enquadramento tributario no Simples Nacional e MEI (SIMEI) | 0.0100 (2 cr) |
| `get_sanctions(cnpj)` | `GET /api/v1/sanctions` | Sancoes administrativas nos cadastros CEIS e CNEP da CGU | 0.0100 (2 cr) |
| `get_lei(lei)` | `GET /api/v1/lei` | Identidade corporativa internacional ISO 17442 via GLEIF (200+ paises) | 0.0100 (2 cr) |
| `get_forex()` | `GET /api/v1/forex` | Cotacoes cambiais oficiais de USD, EUR e GBP para BRL (PTAX) | 0.0050 (1 cr) |
| `get_global_markets(market?, base?, date?)` | `GET /api/v1/global-markets` | Calendario de bolsas (US, EU, UK, BR) e 30+ taxas de cambio BCE | 0.0050 (1 cr) |
| `get_crypto(symbol?)` | `GET /api/v1/crypto` | Precos spot em tempo real de BTC, ETH, SOL, USDC e BASE | 0.0050 (1 cr) |
| `get_indicators()` | `GET /api/v1/indicators` | Indicadores macroeconomicos oficiais (Selic, CDI e IPCA) | 0.0050 (1 cr) |
| `get_holidays(year?)` | `GET /api/v1/holidays` | Calendario oficial de feriados nacionais e bancarios ANBIMA/Febraban | 0.0050 (1 cr) |
| `get_workdays(start_date?, end_date?, days?, date?)` | `GET /api/v1/workdays` | Calculadora de dias uteis financeiros e projecao de vencimentos ANBIMA | 0.0050 (1 cr) |
| `get_cep(code)` | `GET /api/v1/cep` | Consulta de logradouro postal brasileiro e codigo IBGE por CEP | 0.0050 (1 cr) |
| `get_dns(domain)` | `GET /api/v1/dns` | Resolucao DNS autoritativa (A, AAAA, MX, TXT, NS e CNAME) | 0.0050 (1 cr) |
| `get_ssl(host)` | `GET /api/v1/ssl` | Inspecao e auditoria de certificado TLS e SSL na porta 443 | 0.0050 (1 cr) |
| `get_asn(ip?)` | `GET /api/v1/asn` | Inteligencia de roteamento BGP, bloco alocado e numero ASN | 0.0050 (1 cr) |
| `extract(url, max_chars?)` | `GET /api/v1/extract` | Extrator anti-SSRF de paginas web HTML para Markdown limpo (LLMs/RAG) | 0.0050 (1 cr) |
| `email_verify(email)` | `POST /api/v1/email-verify` | Auditoria de e-mail B2B Zero-PII em RAM (RFC, MX, SPF, DMARC, score) | 0.0050 (1 cr) |
| `notarize(content)` | `GET /api/v1/notarize` | Carimbo do tempo criptografico SHA-256 assinado via ECDSA secp256k1 | 0.0050 (1 cr) |
| `query_pass(status?)` (`Grid402ActionProvider`) | `GET /api/v1/pass` | Emissao e consulta de Session Pass pre-pago (400 / 1.200 / 6.000 cr) | 2 / 5 / 20 USDC |

### Utilitarios Gratuitos de Suporte

- `get_pass_balance(token?)` -> `GET /api/v1/pass/balance`: consulta saldo de creditos e Spend Controls do Session Pass.
- `get_pass_statement(token?, endpoint?, outcome?)` -> `GET /api/v1/pass/statement`: extrato Zero-PII dos ultimos 200 eventos do Session Pass.
- `verify_proof(response)` -> validacao matematica local da assinatura `_oracle_proof` (ou remota via `Grid402ActionProvider.verify_proof()` em `POST /api/v1/verify`).

---

## Licenca

Distribuido sob os termos da licenca MIT. Consulte o arquivo `LICENSE` para detalhes.
