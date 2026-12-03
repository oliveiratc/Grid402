# Grid402 // Templates Prontos (PLG) e Exemplos de Agentes Autônomos (M2M x402)

Esta pasta reúne templates de adoção imediata (**1-clique**) e exemplos de código para integrar os **31 serviços** do **Grid402** via **Session Pass** (`<15ms`), **x402 v2** (Base / Polygon / Arbitrum / Solana quando habilitada) ou **Modo Sandbox** (`X-Payment: demo`, até 3 chamadas/dia por IP).

---

## 🚀 Templates PLG (Alto Volume / Uso Imediato)

### 1. DeFi Pre-Swap Guardrails (`defi_guardrails.mjs`)
Executa uma checagem determinística pré-swap antes de assinar ou rotear transações DeFi:
1. `GET /api/v1/token-safety` (`0.0150 USDC`) — risco do contrato, honeypot, taxas de transferência e liquidez DEX.
2. `GET /api/v1/chain-telemetry` (`0.0050 USDC`) — saúde do RPC, bloco/slot, gas/priority fee e TVL via DeFiLlama.
3. `GET /api/v1/ofac` (`0.0200 USDC`) — triagem de sanções OFAC SDN / ONU / UE FSFi / UK OFSI / AU DFAT na contraparte.

```bash
# Dry-run (exibe os desafios HTTP 402 sem consumir créditos)
node examples/defi_guardrails.mjs

# Execução completa via Session Pass (recomendado, <15ms)
export GRID402_SESSION_PASS="pass_g402_seu_token"
node examples/defi_guardrails.mjs

# Teste rápido em Sandbox gratuito (3 req/dia por IP)
node examples/defi_guardrails.mjs --demo
```

---

### 2. DevSecOps CI/CD PR Audit (`github_action_vuln_audit.yml`)
Workflow pronto para **GitHub Actions** em Pull Requests que audita dependências (`package.json`, `requirements.txt`, `composer.json`) contra **OSV.dev + CISA KEV** via `GET /api/v1/vuln-audit` (`0.0050 USDC`) usando `secrets.GRID402_SESSION_PASS`.

Como instalar no seu repositório:
1. Copie `examples/github_action_vuln_audit.yml` para `.github/workflows/grid402_vuln_audit.yml`.
2. Crie o secret `GRID402_SESSION_PASS` em **Settings > Secrets and variables > Actions** (Session Pass disponível em `https://grid402.online/pass` via Pix ou USDC).
3. A cada PR com mudança de manifesto, o workflow publica a tabela no *Job Summary* e bloqueia merges com veredito `CRITICAL_KEV` ou `CRITICAL`.

---

### 3. Workflow n8n KYB & FinOps (`n8n_kyb_finops_workflow.json`)
Template JSON importável no **n8n** combinando:
- **FinOps em Lote (`POST /api/v1/batch`):** executa `sec-company` (`0.0100 USDC`) + `prediction-markets` (`0.0100 USDC`) em uma única chamada (2 itens compatíveis com sandbox `demo`; até 5 itens em produção).
- **KYB 360º (`GET /api/v1/dossier`):** consulta Receita Federal CNPJ, Simples/MEI, CGU CEIS/CNEP e veredito determinístico (`APPROVED` / `FLAGGED` / `REJECTED`) (`0.0500 USDC`).

Como usar:
1. No n8n, abra **Menu (`...`) > Import from File** e selecione `examples/n8n_kyb_finops_workflow.json`.
2. Clique em **Execute workflow** para testar com `demo` (Sandbox) ou substitua `x_payment` pelo seu token `pass_g402_...`.

---

## 📁 Demais Exemplos e Workflows Existentes

- **`autonomous_agent.mjs`**: Exemplo completo em **Node.js (ESM)** utilizando `ethers.js` para auto-liquidação on-chain.
- **`autonomous_agent.py`**: Exemplo em **Python** para integração em frameworks como **CrewAI**, **LangChain** e **ElizaOS**.
- **`client_agent.mjs`** e **`client_agent.py`**: Clientes mínimos para consulta gratuita (`/status`) e inspeção do desafio HTTP 402.
- **`langchain_quickstart.py`**: Tool pronta para **LangChain / CrewAI** usando apenas biblioteca padrão Python (`urllib`), com suporte a `GRID402_SESSION_PASS` e `GRID402_SANDBOX`.
- **`sepolia_x402_buyer.mjs`**: Buyer de **homologação em Base Sepolia** — assina EIP-3009 contra o USDC de teste e troca pelo recurso via facilitador público `x402.org`. Chave só via env (`GRID402_TEST_PRIVATE_KEY`). Ver `docs/FACILITATOR_SETUP.md`.
- **`n8n_cnpj_compliance_pix.json`**: Workflow n8n simples de consulta `compliance` (CNPJ + CEIS/CNEP) com verificação ECDSA (`/api/v1/verify`).
- **`examples/n8n/`**: Coleção de workflows n8n especializados (`grid402_b2b_lead_kyb_enrichment_workflow.json`, `grid402_cnpj_compliance_workflow.json`, `grid402_automacao_financeira_pix_workflow.json` e `examples/n8n/README.md`).

---

## ⚡ Como Rodar o Exemplo Node.js (Auto-Liquidação On-Chain)

```bash
# 1. Instale a biblioteca ethers (se ainda não tiver)
npm install ethers

# 2. Executar em modo demonstração (exibe o desafio x402)
node examples/autonomous_agent.mjs

# 3. Executar com auto-pagamento real na Base (envia 0.0100 USDC para CNPJ e desbloqueia os dados)
export AGENT_PRIVATE_KEY="0x_sua_chave_privada_base"
node examples/autonomous_agent.mjs
```

---

## 🐍 Como Rodar os Exemplos Python

```bash
python examples/autonomous_agent.py
python examples/langchain_quickstart.py
```

---

## 💡 Como Funciona o Ciclo M2M x402

1. O agente faz a chamada HTTP padrão: `GET /api/v1/cnpj?cnpj=00000000000191`.
2. O servidor valida a entrada e responde com `HTTP 402 Payment Required`, informando:
   - Carteira de destino do oráculo (Base/EVM): `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`
   - Preço exato em USDC para CNPJ: `0.0100 USDC` (`10000` unidades brutas)
   - Contrato do USDC na Base: `0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913`
3. O agente assina e transmite a transferência ERC-20 na Base Mainnet (ou assina autorização EIP-3009 `PAYMENT-SIGNATURE` via facilitador, ou usa um **Session Pass** `pass_g402_...`).
4. O agente reenvia a requisição adicionando o cabeçalho `X-Payment: <hash_da_transacao_ou_pass>` (ou `PAYMENT-SIGNATURE: <payload_base64>`).
5. O Grid402 audita a transação on-chain / facilitador / Session Pass (anti-replay com lock atômico) e libera a resposta assinada com `HTTP 200 OK`.
