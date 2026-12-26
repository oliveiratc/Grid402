# Kit de Lançamento Onda 2 — `x402-guard` e `402guard-sdk` (EN + PT-BR)

> **Contexto operacional (`2026-12-26`):** Em `2026-12-25` já foram publicados 2 posts no LinkedIn (PT-BR) e 2 artigos no Dev.to (EN) anunciando o `POST /api/v1/x402-guard` e o `402guard-sdk` (MIT). Este kit traz a **Onda 2** com ângulos inéditos para **capturar tráfego internacional (EN) e nacional (PT-BR)** e converter em Session Pass (`$5.00 USD` Stripe / `R$ 12,00` Pix) e endpoints de maior margem (`token-safety`, `ofac`, `kyb-audit`, `dossier`).
>
> **Status dos canais automáticos:**
> - **LinkedIn / Dev.to:** publicação automática via GitHub Actions operacional.
> - **Hashnode / Farcaster / Reddit:** despacho seguro de rascunhos para o Telegram (`dispatched_telegram`).
> - **X / Twitter:** API automática indisponível (`HTTP 402 credits depleted` e `OAuth2 refresh HTTP 400` desde `2026-12-24`). Usar as threads deste arquivo para **postagem manual**.
>
> **Regras de conformidade:** Zero alegações de retorno de QSA/CPF de sócios, zero métricas ou depoimentos inventados, carteira oficial única `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`, catálogo canônico de **36 APIs** e **38 ferramentas MCP (`v2.3.2`)**.

---

## 1. Arquitetura ORB da Onda 2

| Tipo | Ativos / Canais | Papel no Funil |
|---|---|---|
| **Owned** | `/guias/x402-pre-payment-security-guard-for-ai-agents` (EN)<br>`/guias/como-proteger-agentes-ia-com-x402-guard` (PT-BR)<br>`/guias/ai-agent-token-safety-ofac-and-kyb-api-guide` (EN)<br>`/catalog?service=x402-guard` · `/verificar` · `/pass` | Consolidação SEO/AEO/GEO, prova técnica ao vivo (`X-Payment: demo` / `HTTP 400 SSRF_BLOCKED`) e checkout `$5` Stripe / `R$ 12` Pix. |
| **Rented** | Show HN, TabNews, LinkedIn Onda 2, X manual, Farcaster, Reddit técnico, Hashnode (`canonical_url`) | Descoberta rápida com ângulos diferentes de `25/12` (demo ao vivo, prejuízo de loop caro, compliance de maior ticket). |
| **Borrowed** | Awesome Lists (PRs GitHub), newsletters/podcasts dev, 13 domínios de backlink do Bing + diretórios MCP/x402 | Autoridade externa, backlinks dofollow/citabilidade em LLMs e conversão de tráfego qualificado. |

---

## 2. Mercado Internacional (EN)

### 2.1 Show HN (`news.ycombinator.com/submit`)

- **Título (<=80 chars):** `Show HN: 402guard-sdk (MIT) – Guardrails before AI agents pay HTTP 402 APIs`
- **URL:** `https://github.com/oliveiratc/402guard`
- **Primeiro comentário do maker (colar logo após enviar):**

```text
Hey HN, I built 402guard-core (0 runtime deps, MIT) and 402guard-sdk (MIT) because autonomous AI agents calling HTTP 402 (x402 v2) endpoints can lose money in milliseconds if they blindly sign whatever PAYMENT-REQUIRED header comes back.

Three concrete failure modes I wanted to block before a wallet signs anything:
1. Non-canonical token contracts posing as Base USDC (0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913) or swapped payTo addresses.
2. Obfuscated SSRF URLs (decimal/hex/octal IPs like http://2130706433/internal) and xn-- punycode lookalikes.
3. Prompt injection inside resource.description plus runaway retry loops (enforced with atomic per-call, hourly, and daily spend caps).

The SDK is 100% provider-agnostic and works completely offline with zero network calls or fees. You can also optionally point guardUrl at a remote inspection endpoint; I run one at POST https://grid402.online/api/v1/x402-guard ($0.0050 USDC / 1 credit, fail-closed by default, returns ECDSA secp256k1 _oracle_proof and explicit enrichment_warnings if the local sanctions index is unavailable rather than claiming an address is clean).

You can test the pre-paywall SSRF block with zero funds:
curl -i -X POST "https://grid402.online/api/v1/x402-guard" -H "Content-Type: application/json" -d '{"targetUrl":"http://2130706433/internal","challenge":{"x402Version":2,"accepts":[{"scheme":"exact","network":"eip155:8453","asset":"0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913","amount":"1000","payTo":"0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90"}]}}'
(returns HTTP 400 SSRF_BLOCKED before hitting the 402 paywall).

Write-up with architecture and full check matrix: https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents

Would love feedback on edge cases in HTTP 402 challenge parsing, EIP-3009 policy pinning, or SSRF obfuscation patterns we might be missing.
```

---

### 2.2 Hashnode EN — Guia 1 (`x402-guard` + `402guard-sdk`)

- **Canonical URL:** `https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents`
- **Tags:** `x402`, `security`, `ai-agents`, `opensource`
- **Título:** `How to Protect Autonomous AI Agents from Malicious HTTP x402 v2 Challenges`
- **Resumo / corpo:** reutilizar o conteúdo técnico do guia canônico `https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents` (2 camadas: `402guard-sdk` MIT offline + `POST /api/v1/x402-guard` remoto com `failOpen: false`, tabela de códigos e teste real `score 100/100`, `ALLOW`, `140 ms`). Encerrar com CTA para `https://grid402.online/pass?lang=en&tier=starter_usd`.

### 2.3 Hashnode EN — Guia 2 (Funil de maior margem: `token-safety` / `OFAC` / `KYB`)

- **Canonical URL:** `https://grid402.online/guias/ai-agent-token-safety-ofac-and-kyb-api-guide`
- **Tags:** `ai-agents`, `mcp`, `compliance`, `web3`
- **Título:** `High-Trust Compliance APIs for AI Agents: Token Safety, OFAC, LEI, and KYB`
- **Resumo / corpo:** explicar a progressão natural depois do `x402-guard` (`$0.0050`): `token-safety` (`$0.0150`), `ofac` 5 blocos (`$0.0200`), `kyb-audit` (`$0.0250`), `dossier` (`$0.0500`) e `POST /api/v1/batch` com estorno parcial automático em HTTP 503. CTA para `$5.00 USD` Stripe Starter Pass (1.000 créditos).

---

### 2.4 X / Twitter Thread EN (Manual — 4 tweets, cada um <= 280 chars)

```text
Tweet 1/4
If your AI agent signs HTTP 402 (x402 v2) challenges blindly, one bad endpoint can swap USDC, sneak in an obfuscated SSRF URL, or drain its budget in a loop.

We built a 2-layer fix (MIT + hosted, non-custodial):
```

```text
Tweet 2/4
Layer 1 (free, offline, MIT): 402guard-sdk + 402guard-core (0 deps).
Enforces per-call/hour/day spend caps, canonical Base USDC, payTo pinning, static anti-SSRF, punycode checks, and prompt-injection blocking before any wallet call.
npm i 402guard-sdk
```

```text
Tweet 3/4
Layer 2 (optional, $0.0050/call): POST /api/v1/x402-guard on Grid402.
Pre-paywall SSRF block (HTTP 400 at $0 cost), 64 KB cap (HTTP 413), optional local sanctions lookup, and ECDSA secp256k1 _oracle_proof. Live check scored 100/100, ALLOW, 140 ms.
```

```text
Tweet 4/4
Works with 36 APIs and 38 MCP tools (token-safety $0.015, 5-block OFAC $0.02, KYB dossier $0.05).
Test free (X-Payment: demo) or grab a $5 USD Stripe Pass (1,000 credits, no wallet needed):
https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents
```

---

### 2.5 Farcaster Casts EN (Manual ou fila Telegram)

- **Canal `/base`:**
  ```text
  Built a 2-layer security gate for Base AI agents paying HTTP 402 (x402 v2) APIs:
  1) 402guard-sdk (MIT, offline spend caps + canonical Base USDC + anti-SSRF + prompt injection)
  2) POST /api/v1/x402-guard ($0.0050, fail-closed, ECDSA _oracle_proof)

  Full guide + live cURL SSRF block test: https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents
  ```
- **Canal `/ai-agents`:**
  ```text
  Beyond payment guards: pair POST /api/v1/x402-guard ($0.005) with /token-safety ($0.015), 5-block /ofac ($0.02), and /dossier ($0.05) across 36 APIs & 38 MCP tools. $5 Stripe Pass = 1,000 credits (no wallet needed): https://grid402.online/guias/ai-agent-token-safety-ofac-and-kyb-api-guide
  ```

---

### 2.6 Reddit Técnico EN (Envio manual seguro via Telegram — Regra anti-spam)

> **Conduta obrigatória:** nunca repetir o mesmo texto em múltiplos subreddits nem fazer propaganda seca. Compartilhar o problema técnico real, o código MIT e responder às dúvidas nos comentários.

- **Subreddit 1:** `r/mcp`
  - **Título:** `Hardening autonomous agents that pay HTTP 402 (x402 v2) APIs: lessons from building 402guard-sdk (MIT) and pre-paywall SSRF checks`
  - **Corpo:** focar nos 3 riscos concretos (IP ofuscado decimal/hex/octal, `prompt injection` em `resource.description`, `payTo` dinâmico não fixado) + honest defaults (`sanctions_checked: false` em vez de falso positivo limpo) + link de referência no fim para `https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents`.
- **Subreddit 2:** `r/webdev` ou `r/netsec`
  - **Título:** `Blocking decimal, hex, and octal IP SSRF payloads before an API paywall triggers (HTTP 400 vs 402)`
  - **Corpo:** explicar o parser estrito `http://2130706433/internal`, validação antes da cobrança, teto de 64 KB (`HTTP 413`) e convidar feedback sobre vetores de bypass.

---

### 2.7 LinkedIn EN (`F15 Explain-to-Kids` — sem em-dash, sem clichés IA, link no 1º comentário)

- **Sugestão de horário:** terça a quinta, 08h00–09h30 EST / BRT.
- **Meta:** Salvamentos + comentários técnicos.

```text
Imagine giving a new intern your company card with one rule:
"Pay any invoice that arrives in under 100 milliseconds."

That is what autonomous AI agents do with HTTP 402 APIs if you skip pre-payment validation.

In plain English, an x402 v2 challenge guard asks 5 questions before the wallet signs $0.0050:

1. Is this real Base USDC (0x8335...2913) or a fake token contract?
2. Does payTo match the vendor you meant to pay?
3. Is the price under your cap ($0.50 default per call)?
4. Is targetUrl hiding an internal IP like http://2130706433/internal?
5. Is resource.description smuggling prompt injection to hijack the agent?

We shipped both layers so teams can pick their own trust model:
Layer 1: 402guard-sdk and 402guard-core (MIT, offline, 0 runtime deps in core).
Layer 2: hosted POST /api/v1/x402-guard ($0.0050 USDC, signed ECDSA receipt, 140 ms live check).

All 36 Grid402 APIs now sit at 0 warnings on x402scan, with 38 MCP tools indexed on Glama, SealKeeper, and mcptry.

Full technical guide and the curl command to trigger a free HTTP 400 SSRF block are in the first comment.

What hard limit do you put on AI agents before they can spend real money?

#AIAgents #Web3Security
```
- **1º comentário:** `Guide + live curl test (plus $5 USD Stripe Pass option for non-crypto teams): https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents`

---

### 2.8 Outreach: Awesome Lists (Templates de PR factuais — 1 linha)

- **`awesome-x402` / listas do ecossistema Base:**
  ```markdown
  - [402guard](https://github.com/oliveiratc/402guard) - MIT-licensed client-side spend caps, canonical Base USDC verification, anti-SSRF, and prompt-injection guardrails for HTTP x402 v2 AI agents.
  - [Grid402](https://grid402.online/catalog?service=x402-guard) - 36 Zero-PII pay-per-call APIs (including `POST /api/v1/x402-guard`, token safety, 5-block OFAC, SEC EDGAR, and KYB dossiers) with 38 MCP tools and ECDSA proofs.
  ```
- **`awesome-mcp-servers` (verificar se já existe antes de abrir PR):**
  ```markdown
  - [grid402-mcp](https://github.com/oliveiratc/grid402) - Remote Streamable HTTP (`/mcp`) and stdio MCP server (`v2.3.2`) exposing 38 typed tools for x402 pre-payment security, token safety, 5-block OFAC sanctions, GLEIF LEI, SEC EDGAR, and Zero-PII utilities.
  ```
- **`awesome-n8n`:**
  ```markdown
  - [@oliveiratco1/n8n-nodes-grid402](https://grid402.online/api-n8n-cnpj) - Community node for Zero-PII Brazil CNPJ, CGU sanctions (CEIS/CNEP), ANBIMA workdays, and KYB dossiers with pay-per-call Pix or x402 billing.
  ```

### 2.9 Pitch Curto para Newsletters / Podcasts Dev (AI Agents, MCP, Base)

```text
Subject: Open-source MIT guardrails for AI agents paying HTTP 402 (x402 v2) APIs

Hi [Name],

I read your recent issue on [specific topic/issue reference]. Thought this might be a useful practical note for your readers building autonomous agents.

We just open-sourced 402guard-core (0 runtime deps, MIT) and 402guard-sdk (MIT) to stop agents from blindly signing malicious HTTP 402 v2 challenges: canonical Base USDC validation, payTo pinning, static anti-SSRF (catching decimal/hex/octal IPs), prompt-injection heuristics, and atomic per-call/hour/day spend caps, all offline with zero lock-in.

We also published a full technical write-up with runnable curl tests (including a zero-cost HTTP 400 SSRF block) and paired it with optional remote ECDSA-signed inspection at Grid402 (36 APIs, 38 MCP tools, $5 USD Stripe Pass or x402 USDC):
https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents

No sponsorship ask at all, just sharing in case it fits a future tooling roundup.

Best,
Thiago Campos
Grid402 Network Intelligence | contato@grid402.online
```

---

## 3. Mercado Nacional (PT-BR)

### 3.1 TabNews (`tabnews.com.br/publicar`)

- **Título:** `Como bloqueamos SSRF ofuscado, USDC falso e prompt injection antes de agentes de IA pagarem APIs HTTP 402`
- **Corpo (direto, técnico, sem hype):**

```markdown
Quando comecei a deixar agentes de IA consumirem APIs pagas via protocolo **HTTP 402 (`x402 v2`)**, surgiu um risco real: o agente recebe um cabeçalho `PAYMENT-REQUIRED` de um servidor desconhecido e precisa decidir em milissegundos se assina o pagamento ou aborta.

Sem validação prévia, três ataques simples funcionam:
1. Trocar o contrato do USDC canônico na Base (`0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913`) ou alterar o endereço `payTo`.
2. Embutir URL interna ofuscada para SSRF (como `http://2130706433/internal` em notação decimal, hex ou octal) ou domínio punycode `xn--`.
3. Colocar *prompt injection* dentro de `resource.description` tentando redirecionar fundos ou vazar segredos.

Para resolver sem obrigar ninguém a depender de um único servidor, separei em **2 camadas**:

- **Camada 1 (open-source MIT, offline):** `402guard-core` (0 dependências em runtime) e `402guard-sdk` no npm (`npm install 402guard-sdk`). Impõem teto atômico por chamada/hora/dia, validam USDC canônico, `payTo`, anti-SSRF estático, punycode e *prompt injection* totalmente no cliente.
- **Camada 2 (opcional, remota):** `POST /api/v1/x402-guard` no Grid402 (`$0.0050 USDC` ou `1 crédito` no Pix Starter de R$ 12). Roda checagem anti-SSRF e teto de `64 KB` **antes do paywall** (bloqueia com `HTTP 400 SSRF_BLOCKED` ou `HTTP 413` com cobrança zero), permite `enrich: true` no índice local de sanções (retornando `sanctions_checked: false` quando indisponível em vez de fingir que a carteira está limpa) e assina o payload com ECDSA `secp256k1` (`_oracle_proof`).

### Teste rápido sem gastar nada (cURL)

```bash
curl -i -X POST "https://grid402.online/api/v1/x402-guard" \
  -H "Content-Type: application/json" \
  -d '{"targetUrl":"http://2130706433/internal","challenge":{"x402Version":2,"accepts":[{"scheme":"exact","network":"eip155:8453","asset":"0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913","amount":"1000","payTo":"0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90"}]}}'
```

Retorna `HTTP 400` (`SSRF_BLOCKED`) antes mesmo de cobrar. No teste cruzado em produção com o validador gratuito do x402 Brasil, o resultado foi nota **100/100**, veredito **ALLOW** e **140 ms** de latência.

### Trade-offs e links
- Guia completo PT-BR: https://grid402.online/guias/como-proteger-agentes-ia-com-x402-guard
- Código MIT (`402guard`): https://github.com/oliveiratc/402guard
- Quem usa n8n ou Python sem cripto pode testar com `X-Payment: demo` (3 req/dia) ou Pix sem mensalidade.

Alguém aqui já está operando agentes pagando APIs sozinhos em produção? Que trava de orçamento vocês estão usando?
```

---

### 3.2 LinkedIn PT-BR Onda 2 (2 posts distintos de `25/12`)

#### Post A — Fórmula `F8 Paid-vs-Free Reversal` (Meta: Salvamentos · sem em-dash · link no 1º comentário)

```text
Você não precisa pagar nenhum serviço para travar o gasto de um agente de IA.

Liberei o núcleo inteiro grátis sob licença MIT no npm (402guard-sdk).

Antes de um agente assinar qualquer pagamento HTTP 402, ele precisa barrar 5 falhas básicas:

1. Contrato falso no lugar do USDC canônico na Base.
2. Endereço recebedor payTo trocado no meio do caminho.
3. Valor acima do teto por chamada ($0.50 padrão), hora ou dia.
4. SSRF disfarçado em IP decimal, hex ou octal (ex: http://2130706433/internal).
5. Prompt injection escondido dentro de resource.description.

No 402guard-sdk, essas 5 travas rodam 100% offline e sem taxa.

E quando você quer prova auditável com assinatura ECDSA secp256k1 e consulta local de sanções (enrich: true), basta apontar para o nosso POST /api/v1/x402-guard:
1 crédito ($0.0050 ou cerca de R$ 0,03 no Pix Starter de R$ 12).

O mesmo token ainda abre todas as 36 APIs do Grid402 (token-safety, OFAC em 5 blocos, CNPJ/CGU e Dossiê 360º KYB).

Deixei o guia completo em PT-BR e o teste cURL gratuito no primeiro comentário.

Qual é o teto diário máximo que você deixaria um agente gastar sem aprovação humana?

#InteligenciaArtificial #x402
```
- **1º comentário:** `Guia PT-BR + teste cURL que bloqueia SSRF antes do paywall: https://grid402.online/guias/como-proteger-agentes-ia-com-x402-guard`

#### Post B — Fórmula `F15 Explain-to-Kids` / Funil Técnico (Meta: Comentários e alcance · link no 1º comentário)

```text
Se um desenvolvedor tentar testar GET /api/v1/x402-guard hoje, vai encontrar o aviso certo na Home agora.

Corrigimos um detalhe pequeno que gera dor de cabeça grande: os cards de endpoints que exigem corpo JSON agora mostram POST claramente na tela principal (x402-guard, batch e email-verify).

Quando você junta 36 APIs Zero-PII com 38 ferramentas MCP, detalhe técnico bobo faz diferença na hora do dev testar em 30 segundos.

O resumo do que você já testa sem cartão e sem carteira cripto:
1. Modo sandbox grátis com X-Payment: demo (3 req/dia por IP).
2. Starter Pass Pix de R$ 12 (400 créditos válidos por 180 dias).
3. Verificador público ECDSA em /verificar sem guardar payload no servidor.

Se quiser ver o passo a passo de segurança para agentes autônomos e como ligar x402-guard com token-safety, OFAC e Dossiê KYB, deixei o link no primeiro comentário.

Você prefere começar testando por cURL, SDK Node ou direto no n8n?

#APIs #n8n
```
- **1º comentário:** `Guia PT-BR: https://grid402.online/guias/como-proteger-agentes-ia-com-x402-guard | Catálogo com 36 APIs: https://grid402.online/catalog`

---

### 3.3 X / Twitter PT-BR (Manual — 2 tweets <= 280 chars)

```text
Tweet 1/2
Seu agente de IA paga APIs HTTP 402 sozinho? Antes de assinar, trave USDC falso, payTo trocado, SSRF ofuscado (http://2130706433/internal) e prompt injection.

Camada 1 grátis e MIT: npm i 402guard-sdk (offline, sem taxa).
```

```text
Tweet 2/2
Camada 2 opcional: POST /api/v1/x402-guard ($0.0050 ou 1 crédito no Pix R$ 12 = 400 créditos). Bloqueia SSRF com HTTP 400 antes de cobrar e devolve prova ECDSA.

Guia PT-BR: https://grid402.online/guias/como-proteger-agentes-ia-com-x402-guard
```

---

### 3.4 Hashnode PT-BR (`canonical_url`)

- **Canonical URL:** `https://grid402.online/guias/como-proteger-agentes-ia-com-x402-guard`
- **Tags:** `seguranca`, `ia`, `api`, `brasil`
- **Título:** `Como Proteger Agentes de IA Contra Desafios HTTP x402 v2 Maliciosos`
- **Corpo:** publicar o texto integral do guia PT-BR preservando `canonical_url` e CTA para `https://grid402.online/pass?tier=starter&method=pix`.

---

### 3.5 Mensagem Segura para Comunidades Dev / n8n (Telegram, Discord, WhatsApp)

```text
Pessoal, compartilhando um pacote open-source MIT que publiquei para quem está mexendo com agentes de IA pagando APIs via HTTP 402 (x402 v2):

- 402guard-sdk (offline, grátis): trava gasto por chamada/hora/dia, USDC falso, SSRF ofuscado e prompt injection antes do pagamento.
- Guia PT-BR com exemplo cURL que bloqueia SSRF antes de cobrar (e opção remota com Pix R$ 12 sem precisar de cripto): https://grid402.online/guias/como-proteger-agentes-ia-com-x402-guard

Se alguém testar em fluxo com n8n ou Claude/Cursor, me diz se sentiu falta de alguma regra.
```

---

## 4. Roteiro de Demo Gravada de 45 Segundos (EN e PT-BR)

| Tempo | Tela | Áudio / Legenda EN | Áudio / Legenda PT-BR |
|---|---|---|---|
| **0–8s** | Terminal limpo | *"An AI agent gets an HTTP 402 challenge. Should it pay or abort?"* | *"Um agente recebe um desafio HTTP 402. Ele paga ou bloqueia?"* |
| **8–22s** | Colar `curl` com `http://2130706433/internal` em `POST /api/v1/x402-guard` → aparece `HTTP 400 SSRF_BLOCKED` | *"Obfuscated decimal IP blocked before the paywall triggers. Zero cost."* | *"IP decimal ofuscado barrado antes do paywall. Custo zero."* |
| **22–34s** | Snippet `createGuardedFetch` (`402guard-sdk` MIT) + print real `score 100/100 / ALLOW / 140 ms` | *"MIT local spend caps offline, plus optional signed remote inspection ($0.0050)."* | *"Travas locais MIT grátis + inspeção remota assinada ($0.0050 ou Pix R$ 12)."* |
| **34–45s** | Abrir `/guias/x402-pre-payment-security-guard-for-ai-agents` e `/pass` (`$5` Stripe / `R$ 12` Pix) | *"36 APIs, 38 MCP tools, $5 Stripe Pass. No crypto wallet required."* | *"36 APIs, 38 tools MCP, Starter Pix R$ 12 sem precisar de cripto."* |

---

## 5. Directory Update Kit (13 Domínios do Bing + Diretórios MCP/x402)

### 5.1 Textos Canônicos Copiar-e-Colar

- **Tagline EN (<= 90 chars):** `36 Zero-PII APIs and 38 MCP tools with x402-guard, $5 Stripe Pass, and ECDSA proofs`
- **Descrição curta EN (<= 260 chars):** `Grid402 exposes 36 fail-closed public-data, compliance, and Web3 security APIs (including POST /api/v1/x402-guard, token-safety, 5-block OFAC, SEC EDGAR, and KYB dossiers) plus 38 MCP tools v2.3.2. Pay per call via x402 v2 USDC, $5 USD Stripe Pass, or Pix BRL.`
- **Descrição longa EN (para listagens completas):**
  > Grid402 (`https://grid402.online`) is a Zero-PII, fail-closed M2M utility hub exposing **36 live APIs** and **38 typed MCP tools (`v2.3.2`)** with ECDSA `secp256k1` signed proofs (`_oracle_proof`) and HTTP 503 zero-billing protection. New flagship endpoint: **`POST /api/v1/x402-guard`** (`0.0050 USDC` on Base) for stateless pre-payment inspection of HTTP 402 v2 challenges (anti-SSRF, canonical Base USDC, `payTo` pinning, prompt injection, and optional local sanctions enrichment), paired with MIT-licensed **`402guard-sdk`**. Other high-trust endpoints include `token-safety` (`$0.015`), 5-block `ofac` (`$0.020`), `lei` (GLEIF), `sec-company` (SEC EDGAR), `kyb-audit` (`$0.025`), and `dossier` (`$0.050`). No crypto wallet required: test free via `X-Payment: demo` (3 req/day) or buy a **$5.00 USD Stripe Starter Pass** (1,000 credits, 180-day TTL) or **R$ 12 Pix** (400 credits). Collector wallet: `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`. Verified `36/36` on x402scan with `0 warnings`.
- **Descrição curta PT-BR (<= 240 chars):** `36 APIs Zero-PII e 38 ferramentas MCP v2.3.2: x402-guard, CNPJ, sanções CGU, OFAC 5 blocos, dias úteis ANBIMA e Dossiê 360º KYB. Pix a partir de R$ 4,90/R$ 12, Stripe USD $5 ou HTTP x402 v2, com prova ECDSA.`
- **Links de referência oficiais:**
  - Site: `https://grid402.online`
  - Catálogo: `https://grid402.online/catalog`
  - Guia EN `x402-guard`: `https://grid402.online/guias/x402-pre-payment-security-guard-for-ai-agents`
  - Guia PT-BR `x402-guard`: `https://grid402.online/guias/como-proteger-agentes-ia-com-x402-guard`
  - `llms.txt`: `https://grid402.online/llms.txt`
  - `openapi.json`: `https://grid402.online/openapi.json`
  - MCP Server Card: `https://grid402.online/.well-known/mcp/server-card.json`
  - Remote MCP: `https://grid402.online/mcp`
  - npm `grid402-mcp`: `npx -y grid402-mcp`
  - npm `402guard-sdk`: `https://www.npmjs.com/package/402guard-sdk`
  - GitHub `402guard`: `https://github.com/oliveiratc/402guard`

### 5.2 Checklist — 13 Domínios de Backlink (Bing Webmaster Tools) + Ecossistema MCP/x402

| Domínio / Diretório | Origem | O que revisar / atualizar |
|---|---|---|
| `bestmcp.it` | Bing (2 links) | Confirmar contagem **38 tools MCP v2.3.2**, `x402-guard` e `$5` Stripe Pass. |
| `creahive.com` | Bing (2 links) | Atualizar descrição para **36 APIs** + link para `/guias/x402-pre-payment-security-guard-for-ai-agents`. |
| `rapidapi.com` | Bing (1 link) | Validar título/descrição destacando `x402-guard` / compliance e rotas ativas. |
| `github.io` | Bing (1 link) | Conferir se o README/página linkada reflete `36` APIs e `38` tools MCP. |
| `ncnodes.com` | Bing (1 link) | Conferir listagem do node `@oliveiratco1/n8n-nodes-grid402` + menção a R$ 12 Pix e `x402-guard`. |
| `ai-point.uz` | Bing (1 link) | Se editável, atualizar descrição para `36` APIs / `38` MCP tools. |
| `mcpworld.com` | Bing (1 link) | Reenviar/atualizar metadados (`v2.3.2`, `38` tools, `$5` Stripe Pass). |
| `codomix.com` | Bing (1 link) | Conferir se há link quebrado ou descrição antiga (<36 APIs). |
| `npm.io` | Bing (1 link) | Espelho do npm: garantir README atualizado em `grid402-mcp`, `grid402`, `402guard-sdk` e `402guard-core` (sem `&` nos docs validados). |
| `trendshift.io` | Bing (1 link) | Conferir descrição do repo GitHub (`402guard` MIT + `Grid402`). |
| `x402station.io` | Bing (1 link) | Atualizar/destacar `POST /api/v1/x402-guard` (`$0.0050`), `36/36` no x402scan e `$5` Stripe Pass. |
| `mcprating.io` | Bing (1 link) | Conferir listagem de `grid402-mcp` (`v2.3.2`, `38` tools, remote `/mcp`). |
| `linkedin.com` | Bing (1 link) | Atualizar seção *Em Destaque* do perfil com os novos guias EN/PT-BR e `402guard-sdk`. |
| **Smithery.ai / PulseMCP / mcp.so** | Ecossistema MCP | Confirmar `v2.3.2` / `38` tools + `x402-guard`. |
| **Glama / SealKeeper / mcptry** | Ecossistema MCP | Já indexados com `38` tools em `25/12` — conferir presença de `x402-guard`. |
| **x402scan** | Ecossistema x402 | Já validado `36/36` com `0 warnings` (`https://www.x402scan.com/server/00294038-51ff-4073-ab29-c59fca221a50`). |
| **x402 Ecosystem / Base Ecosystem** | Diretórios oficiais | Submeter `POST /api/v1/x402-guard` + `402guard-sdk` (MIT) com `llms.txt` e `openapi.json`. |
