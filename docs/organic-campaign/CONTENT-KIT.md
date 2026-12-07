# Kit de Conteúdos Prontos — Semanas 1 a 4 · Grid402

> Todas as peças abaixo seguem o tom de voz do [MANUAL_DE_MARCA.md](../../MANUAL_DE_MARCA.md) (direto, técnico, sem enrolação, sem promessas inexistentes de QSA/CPF e com preços reais verificados). Revise o link final e publique conforme o [CONTENT-CALENDAR.md](CONTENT-CALENDAR.md).

---

## 1. LinkedIn (PT-BR) — 8 Posts Prontos (2 por Semana)

### Post 1 (Semana 1) — Fim da mensalidade de R\$ 300+ para consultar CNPJ
```text
Pagar R$ 300 a R$ 1.200/mês de franquia mínima para consultar 80 CNPJs por mês não faz sentido técnico nem financeiro.

A maioria dos times que automatizam onboarding B2B no Brasil cai na mesma armadilha:
- API pública gratuita → bloqueia por rate-limit na hora em que o cliente mais precisa.
- Bureau tradicional → contrato anual, cadastro burocrático e mensalidade fixa mesmo nos meses parados.

No Grid402, desenhamos o caminho do meio: pay-per-call real sem mensalidade e sem criar conta.
- Pix de R$ 12 = 400 créditos (200 consultas CNPJ ou 40 Dossiês 360º KYB).
- Pix Micro de R$ 4,90 = 50 créditos (5 Dossiês 360º completos).
- Zero-PII (LGPD Art. 1º): trafegamos apenas dados públicos da Pessoa Jurídica, descartando CPF de sócios na origem.
- Assinatura criptográfica ECDSA secp256k1 (_oracle_proof) em toda resposta HTTP 200.

Publicamos um comparativo honesto (inclusive explicando quando o Grid402 NÃO é a melhor escolha):
https://grid402.online/alternativa-api-cnpj-sem-mensalidade

Se você quiser testar agora sem pagar nada, basta enviar o header `X-Payment: demo`.
```

### Post 2 (Semana 1) — Dossiê 360º KYB em PDF com prova criptográfica
```text
Antes de fechar contrato com um fornecedor ou liberar crédito B2B, quantas abas você abre?
1. Receita Federal (situação cadastral e CNAE)
2. Simples Nacional / MEI
3. CGU CEIS (empresas inidôneas/suspensas)
4. CGU CNEP (empresas punidas na Lei Anticorrupção)

Unificamos tudo isso em 1 clique no Dossiê 360º KYB do Grid402:
- Veredito determinístico (APPROVED / FLAGGED / REJECTED) com score 0–100.
- Download de PDF 1.4 oficial autenticado com assinatura ECDSA secp256k1 e QR Code de verificação.
- Sem mensalidade: R$ 4,90 no Pix gera 5 dossiês completos (menos de R$ 1 por empresa auditada).
- Amostra real liberada na página para você inspecionar antes de pagar 1 centavo.

Teste a amostra agora: https://grid402.online/dossie-kyb
```

### Post 3 (Semana 2) — Como consultar CNPJ + CGU automaticamente no n8n
```text
Se você constrói automações no n8n para clientes B2B, aqui vai um fluxo que economiza horas de triagem manual toda semana:

Novo lead ou fornecedor entra no formulário/CRM
  → Nó Grid402 consulta `/api/v1/dossier?cnpj=...`
  → Recebe Receita Federal + Simples/MEI + Sanções CGU (CEIS/CNEP) + Veredito em 1 chamada HTTP
  → Nó Switch decide: APPROVED segue para proposta, FLAGGED/REJECTED alerta o compliance.

Você pode usar o node comunitário `@oliveiratco1/n8n-nodes-grid402` ou um HTTP Request simples com `X-Payment: pass_g402_...`.
No Starter Pass Pix (R$ 12), cada consulta cadastral sai por R$ 0,06 — sem contrato e com latência <15ms.

Escrevemos o guia completo passo a passo (com JSON e cURL copiáveis):
https://grid402.online/guias/como-consultar-cnpj-e-cgu-no-n8n
```

### Post 4 (Semana 2) — Por que adotamos Zero-PII (LGPD Art. 1º) nas APIs de CNPJ e E-mail
```text
Muita gente pergunta por que o Grid402 não retorna CPF de sócios (QSA) na consulta de CNPJ e por que nossa API de verificação de e-mail nunca grava o e-mail em disco.

Decisão de arquitetura: Privacy by Design.
- A LGPD (Art. 1º) protege dados de pessoas naturais. Dados cadastrais de Pessoa Jurídica + sanções federais públicas (CEIS/CNEP) resolvem 90% dos fluxos de onboarding, antifraude e homologação sem expor PII nos seus logs e bancos de dados.
- Na verificação de e-mail (`/api/v1/email-verify`), todo o processamento (sintaxe RFC, MX, SPF, DMARC, domínio descartável) ocorre em RAM volátil e o retorno traz apenas o hash SHA-256 + sinais técnicos DNS.

Menos dado pessoal trafegando na sua esteira = menos passivo jurídico e auditoria muito mais simples.

Detalhes completos da nossa governança em: https://grid402.online/trust
```

### Post 5 (Semana 3) — Lote CSV de até 500 CNPJs sem subir planilha para servidor
```text
BPOs financeiros, escritórios contábeis e times de compras têm um problema clássico: receber uma planilha com 100 ou 400 CNPJs e precisar validar quais estão ativos, no Simples Nacional ou com sanção na CGU.

Criamos o `/lote-cnpj` com uma regra clara de privacidade:
- Seu arquivo CSV NÃO é enviado nem gravado no nosso servidor.
- O navegador lê a planilha, extrai e valida os dígitos verificadores localmente, remove duplicados e mostra uma prévia gratuita dos 3 primeiros CNPJs.
- Você escolhe modo Cadastral (2 créditos/CNPJ) ou Dossiê 360º KYB (10 créditos/CNPJ) e exporta o CSV pronto para Excel (UTF-8 com proteção contra CSV Injection) + PDF individual de qualquer linha.

Experimente com a prévia gratuita de 3 CNPJs: https://grid402.online/lote-cnpj
```

### Post 6 (Semana 3) — Alternativa ao ZeroBounce compatível com LGPD e paga via Pix
```text
Validar lista de e-mails B2B antes de disparar onboarding ou CRM não deveria exigir cartão internacional em dólar nem entregar sua base inteira para servidores de terceiros.

No Grid402 você tem dois caminhos:
1. Ferramenta web gratuita (`/verificador-email-b2b`): até 5 verificações/dia sem cadastro, checando MX, SPF, DMARC, domínio descartável e score 0–100.
2. API `POST /api/v1/email-verify`: processamento 100% em RAM volátil (Zero-PII / Zero-Retention), pagando via Pix R$ 12 (400 verificações = R$ 0,03 cada) ou Stripe $5 (1.000 verificações).

Comparativo honesto entre validadores tradicionais e verificação DNS Zero-PII:
https://grid402.online/alternativa-zerobounce-zero-pii
```

### Post 7 (Semana 4) — Chega de planilha manual de feriados ANBIMA
```text
Todo fim de ano é a mesma rotina em ERPs, sistemas de cobrança e tesourarias: atualizar manualmente a tabela de feriados bancários (Carnaval, Sexta-Feira Santa, Corpus Christi, Dia da Consciência Negra) para não errar vencimento de boleto nem cálculo D+N.

No Grid402, o cálculo de dias úteis ANBIMA/Febraban é 100% matemático e determinístico (algoritmo de Meeus cobrindo 1900 a 2100), respondendo em <15ms sem depender de scraper externo.

- Precisa testar rápido? Use nossa calculadora gratuita: https://grid402.online/calculadora-dias-uteis-anbima
- Precisa automatizar no ERP ou n8n? Guia completo com código em Python, cURL e n8n:
  https://grid402.online/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api
```

### Post 8 (Semana 4) — Bastidores: 32 APIs em PHP Zero-DB + prova ECDSA + programa `/growth`
```text
Construímos o Grid402 fugindo de over-engineering: PHP 8.1+ puro, Zero-DB, HTML 100% SSR (sem fontes externas nem cookies de anúncios), 32 APIs M2M, 34 ferramentas MCP e assinatura criptográfica ECDSA secp256k1 em todas as respostas.

Uma lição importante dos últimos meses: não adianta ter x402 on-chain perfeito se o desenvolvedor brasileiro não tem USDC na carteira. Hoje o mesmo Session Pass funciona com Pix BRL (a partir de R$ 4,90), Stripe USD ($5) e x402 Multi-Chain.

E se você indica o Grid402 para outros devs ou integra em um projeto público, o programa `/growth` credita +25 créditos por indicação e +100 créditos para builders:
https://grid402.online/growth
```

---

## 2. X / Twitter e Farcaster — 6 Threads / Posts Prontos

### Thread 1 (EN — Semana 1 · `/base`, `/ai-agents`, `/dev`)
```text
1/ We built Grid402 so AI agents and dev pipelines can consume 32 public-data & network APIs without SaaS lock-in.

Today we removed the biggest friction for non-crypto devs:
You can now grab a $5 USD Stripe Starter Pass (1,000 credits, no wallet needed) — alongside gasless HTTP x402 v2 USDC on Base, Polygon, Arbitrum, Optimism & Ethereum.

2/ What's inside (32 REST APIs + 34 MCP tools):
- Global KYB: 5-block sanctions (OFAC SDN, UN, EU, UK, AU DFAT), GLEIF LEI, SEC EDGAR, AU ABN, Brazil CNPJ/CGU
- AI/RAG utilities: SSRF-hardened URL-to-Markdown ($0.005/page), RAM-only Zero-PII Email Verify
- Markets & Web3: Token Safety, Prediction Markets (Polymarket/Kalshi), CVE/OSV Audit, Forex, DNS/SSL/ASN

3/ Every HTTP 200 payload carries an ECDSA secp256k1 `_oracle_proof` verifiable offline via `POST /api/v1/verify`.
Upstream down? Fail-closed HTTP 503 with zero billing — never synthetic mock fallbacks.

4/ Try it in 10 seconds via MCP or cURL:
`npx -y grid402-mcp` (3 free daily trial calls)
Docs for agents: https://grid402.online/llms.txt
Full guide: https://grid402.online/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp
```

### Post 2 (PT-BR — Semana 1 · X)
```text
Precisa validar 50 ou 500 CNPJs (Receita Federal + Simples/MEI + Sanções CGU CEIS/CNEP) sem pagar mensalidade?

No Grid402 `/lote-cnpj`:
- Seu CSV fica 100% no navegador (nada gravado no servidor)
- Prévia grátis dos 3 primeiros CNPJs
- Exporta CSV pronto p/ Excel + PDF individual assinado com ECDSA
- Paga só pelo uso via Pix (a partir de R$ 4,90)

Teste: https://grid402.online/lote-cnpj
```

### Thread 3 (EN — Semana 2 · X + Farcaster `/dev`)
```text
1/ Paying $19–$83/mo for a URL-to-Markdown subscription just to feed occasional web pages into an LLM/RAG pipeline is overkill.

We built `GET /api/v1/extract` at Grid402:
- $0.0050/page (1 credit)
- $5 Stripe Starter Pass = 1,000 pages (180-day TTL) or pay-per-call via x402 USDC
- Zero-Retention & SSRF-hardened (blocks localhost, RFC1918, 169.254.169.254 before billing)

2/ Works directly inside Claude Desktop / Cursor / Windsurf via `npx -y grid402-mcp` (`grid402_extract`), Python SDK, Node SDK, or cURL.

Honest comparison (including when Firecrawl/Browserless IS a better fit, like JS-heavy SPAs):
https://grid402.online/alternativa-firecrawl-url-markdown
```

### Thread 4 (EN — Semana 3 · X + Farcaster `/ai-agents`)
```text
1/ Automated KYB shouldn't require a 3-week enterprise sales cycle.

Grid402 exposes official public corporate registries through one uniform, ECDSA-signed JSON & MCP interface:
- `/api/v1/ofac` ($0.02): US OFAC SDN + UN + EU + UK OFSI + AU DFAT + Web3 AML
- `/api/v1/lei` ($0.01): GLEIF ISO 17442 (200+ jurisdictions)
- `/api/v1/sec-company` ($0.01): SEC EDGAR filings & XBRL facts
- `/api/v1/abn` ($0.01): Australian ASIC ABN/ACN
- `/api/v1/dossier` ($0.05): Brazil RFB + CGU 360º KYB

2/ Strictly Zero-PII (GDPR Recital 14 & LGPD Art. 1), pay with $5 Stripe Pass or x402 USDC.
Explore: https://grid402.online/global-kyb-api
```

### Post 5 (EN — Semana 3 · X)
```text
Why send raw customer emails to third-party data brokers just to check MX/SPF/DMARC and disposable domains?

`POST /api/v1/email-verify` on Grid402 runs 100% in volatile RAM:
- Zero disk logs, zero DB retention
- Returns only `email_hash_sha256` + technical DNS signals + 0–100 deliverability score
- $0.005/check ($5 Stripe Pass = 1,000 checks)

Docs: https://grid402.online/zero-pii-email-verification-api
```

### Thread 6 (PT-BR/EN — Semana 4 · Build in Public + `/growth`)
```text
1/ Mês 1 estruturando crescimento 100% orgânico do Grid402 (zero Ads, PHP Zero-DB, 32 APIs + 34 MCP tools).

O que colocamos no ar:
- Hub `/guias` otimizado para SEO + GEO (blocos citáveis p/ LLMs)
- 3 comparativos honestos (com seção "quando NÃO usar o Grid402")
- Stripe USD $5 nas páginas EN + Pix BRL a partir de R$ 4,90 no Brasil

2/ Se você é dev, cria templates n8n ou constrói agentes MCP, nosso programa `/growth` paga +25 créditos por indicação e +100 créditos para builders ativos:
https://grid402.online/growth
```

---

## 3. Reddit (EN) — 3 Posts Técnicos com Conduta Anti-Spam

> **Regra de ouro no Reddit:** nunca poste propaganda seca nem repita o mesmo texto em vários subreddits. Compartilhe arquitetura real, código aberto, trade-offs e responda todas as dúvidas técnicas nos comentários. Só inclua link quando permitido pelas regras do subreddit (ou no final como referência transparente de *"I built this"*).

### Post Reddit #1 (Semana 2 — `r/mcp`)
- **Título:** `Architecture notes: Exposing 34 public-data & compliance tools over Streamable HTTP MCP with fail-closed upstream handling and x402/prepaid auth`
- **Corpo:**
  ```markdown
  I've been building a remote Streamable HTTP MCP server (`grid402-mcp`, 34 tools covering SEC EDGAR, GLEIF LEI, 5-block OFAC/UN/EU/UK/DFAT sanctions, OSV/CISA KEV CVE audits, SSRF-hardened URL-to-Markdown, and RAM-only email DNS checks) and wanted to share three design choices that solved real headaches with autonomous agents:

  1. **Never return synthetic fallbacks on upstream outages.** Early on, agents would happily hallucinate decisions if an upstream API timed out and returned partial/cached garbage. We enforced strict fail-closed HTTP 503 with zero billing whenever an official registry fails.
  2. **Don't force wallet private keys in `claude_desktop_config.json`.** Almost no developer wants to paste an EVM private key into a local JSON config just to test an MCP tool. Supporting both gasless HTTP x402 v2 micropayments AND a simple prepaid bearer token (`GRID402_SESSION_PASS`, plus 3 free daily sandbox calls via `X-Payment: demo`) dramatically reduced setup friction.
  3. **Signed responses for auditability.** Every HTTP 200 payload includes an ECDSA secp256k1 signature (`_oracle_proof`) over canonical JSON + UTC timestamp so downstream pipelines can prove what the tool actually returned.

  Full technical write-up on how HTTP 402 + MCP settlement works in practice: https://grid402.online/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp

  Happy to answer questions on MCP JSON-RPC error formatting (`_meta["x402/error"]`), SSRF filtering, or zero-DB PHP rate-limiting.
  ```

### Post Reddit #2 (Semana 4 — `r/n8n`)
- **Título:** `How we built a Zero-PII company compliance & sanctions check workflow in n8n (no monthly API subscription)`
- **Corpo:**
  ```markdown
  A recurring pain point for small automation agencies is automating B2B vendor/client onboarding (company registry + government sanctions screening) without paying $100–$300/mo in fixed API subscriptions when a client only runs 50–200 checks a month.

  We put together an open n8n workflow template (and community node `@oliveiratco1/n8n-nodes-grid402`) that:
  - Validates the company tax ID format locally before making any billable call;
  - Queries official corporate registry + federal sanctions lists in a single HTTP Request node;
  - Routes `APPROVED` / `FLAGGED` / `REJECTED` via a Switch node and attaches an ECDSA cryptographic proof to the audit log;
  - Runs strictly Zero-PII (strips personal shareholder IDs at ingestion).

  You can test the exact JSON workflow with `X-Payment: demo` (3 free calls/day per IP, no signup). Walkthrough & JSON template (PT-BR guide with cURL/n8n snippets): https://grid402.online/guias/como-consultar-cnpj-e-cgu-no-n8n

  Curious how others here handle pay-per-use external APIs inside client n8n instances without managing dozens of monthly SaaS seats.
  ```

### Post Reddit #3 (Semana 5 — `r/LocalLLaMA` ou `r/webdev`)
- **Título:** `Lessons from hardening a stateless URL-to-Markdown endpoint against SSRF for LLM/RAG agents`
- **Corpo:**
  ```markdown
  If you let an LLM agent call a "fetch URL and convert to Markdown" tool, SSRF is the #1 footgun — especially DNS rebinding, IPv6-mapped IPv4 addresses, redirects to `169.254.169.254`, and non-HTTP schemes.

  Here's the defense checklist we ended up implementing in our stateless PHP extractor (`/api/v1/extract`):
  1. Reject non-`http`/`https` schemes and embedded credentials before DNS resolution.
  2. Resolve all A/AAAA records first and block loopback, RFC1918 private ranges, link-local, multicast, and cloud metadata IPs — and re-validate on every redirect hop.
  3. Enforce strict response byte caps + timeouts so large binaries can't OOM the worker.
  4. Honor `robots.txt` / opt-out lists and run strictly stateless (zero disk retention of fetched pages).
  5. Strip `<script>`, `<style>`, navbars, and boilerplate HTML to cut LLM token usage significantly.

  We also wrote up an honest trade-off comparison between lightweight stateless extractors ($0.005/page) vs headless-browser scrapers like Firecrawl/Browserless (which you still need for heavy client-rendered SPAs): https://grid402.online/alternativa-firecrawl-url-markdown

  What other SSRF edge cases have bitten you when giving web-fetch tools to agents?
  ```

---

## 4. Artigos Prontos para Dev.to / Hashnode (com `canonical_url`)

### Artigo #1 (EN — Semana 2 · Dev.to & Hashnode)
```markdown
---
title: How AI Agents Pay for APIs Automatically Using HTTP x402 and MCP
published: true
description: A practical architecture guide to connecting autonomous AI agents to 34 MCP tools using HTTP 402 micropayments, prepaid Session Passes, and ECDSA signed responses.
tags: ai, mcp, webdev, api
canonical_url: https://grid402.online/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp
---

Autonomous AI agents can reason, browse, and write code — yet they still hit a wall whenever they need live, reliable external data: signup forms, credit cards, CAPTCHAs, and $49/month SaaS subscriptions.

In this guide, we walk through how **HTTP 402 (`x402 v2`)** and **Model Context Protocol (MCP)** work together so agents and developers can consume 32 public-data and compliance APIs strictly pay-per-call — either on-chain with USDC (Base, Polygon, Arbitrum, Optimism, Ethereum) or via a $5 USD Stripe Session Pass with zero crypto wallet required.

*(Publicar o corpo completo do guia `/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp`, preservando a `canonical_url` acima para consolidar autoridade SEO no domínio principal `grid402.online`.)*
```

### Artigo #2 (PT-BR — Semana 4 · Dev.to & Hashnode)
```markdown
---
title: Como Consultar CNPJ e Sanções CGU (CEIS/CNEP) no n8n Sem Mensalidade
published: true
description: Passo a passo completo com HTTP Request, node comunitário n8n, Python e cURL para automatizar KYB de fornecedores e clientes com pagamento via Pix e conformidade LGPD Zero-PII.
tags: n8n, brasil, api, automation
canonical_url: https://grid402.online/guias/como-consultar-cnpj-e-cgu-no-n8n
---

Automatizar a validação de CNPJ e a checagem de sanções federais (CEIS e CNEP da CGU) no n8n evita cadastro de fornecedores inaptos ou sancionados — mas esbarra em dois extremos: APIs gratuitas que bloqueiam por rate-limit ou bureaus corporativos com franquia mensal elevada.

Neste tutorial, mostramos como montar um fluxo completo no n8n usando o Grid402 com testes grátis (`X-Payment: demo`) e produção via Pix a partir de R$ 12 (400 créditos), sem armazenar dados pessoais de sócios (Zero-PII / LGPD Art. 1º) e com assinatura criptográfica ECDSA em cada resposta.

*(Publicar o corpo completo do guia `/guias/como-consultar-cnpj-e-cgu-no-n8n`, preservando a `canonical_url` acima para garantir que o Google credite o ranqueamento principal ao `grid402.online`.)*
```

---

## 5. Roteiros de Demos Curtas de Tela (45 Segundos — Uso Nativo no LinkedIn, X/Farcaster, Dev.to e Product Hunt)

### Demo 1 (Semana 1) — n8n Consultando CNPJ + CGU em 1 Chamada
- **0–8s (Gancho):** Tela do n8n aberta. Texto na tela: *"Validar CNPJ + Sanções CGU no n8n sem pagar mensalidade?"*
- **8–28s (Execução real):** Mostrar nó HTTP Request apontando para `https://grid402.online/api/v1/dossier?cnpj=00000000000191` com header `X-Payment: demo` (ou token mascarado). Clicar em **Test Step**. Mostrar JSON retornando `situacao_cadastral`, `simples`, `sanctions`, `verdict: APPROVED` e `_oracle_proof`.
- **28–38s (Diferencial):** Destacar no nó Switch o roteamento automático por `verdict`. Texto: *"R\$ 12 no Pix = 400 créditos. Zero-PII (LGPD)."*
- **38–45s (CTA):** Mostrar `grid402.online/api-n8n-cnpj` e `grid402.online/guias/como-consultar-cnpj-e-cgu-no-n8n`.

### Demo 2 (Semana 3) — Lote CSV de CNPJs Client-Side + PDF
- **0–8s (Gancho):** Planilha com 20 CNPJs. Texto: *"Precisa auditar uma planilha de CNPJs sem subir arquivo para terceiros?"*
- **8–28s (Execução real):** Abrir `grid402.online/lote-cnpj`, arrastar o CSV, mostrar validação local automática + prévia gratuita dos 3 primeiros CNPJs + barra de progresso rodando.
- **28–38s (Saída):** Clicar em **Exportar CSV Excel** e abrir o **PDF assinado** de uma linha com QR Code ECDSA.
- **38–45s (CTA):** Texto: *"Teste grátis os 3 primeiros CNPJs agora em grid402.online/lote-cnpj"*.

### Demo 3 (Semana 4) — Claude Desktop + `npx -y grid402-mcp`
- **0–8s (Gancho):** Terminal/Claude Desktop. Texto: *"Give Claude 34 live compliance & web tools in 15 seconds."*
- **8–28s (Execução real):** Mostrar snippet `npx -y grid402-mcp`, pedir no Claude: *"Check OFAC sanctions and GLEIF LEI for Apple, then extract clean markdown from grid402.online"*. Mostrar as tools rodando e devolvendo JSON assinado.
- **28–38s (Pagamento sem atrito):** Mostrar `grid402.online/pass?lang=en&tier=starter_usd` — *"3 free calls/day, then \$5 Stripe Pass or x402 USDC."*
- **38–45s (CTA):** Mostrar `grid402.online/agents` e `grid402.online/llms.txt`.

---

## 6. Checklist Consolidado de Diretórios e Lançamento (Semanas 1–7)

- [ ] **x402 Ecosystem / x402 Bazaar** (`https://www.x402.org/ecosystem`) — submeter com `llms.txt` e `openapi.json`.
- [ ] **Base Ecosystem Directory** (`https://www.base.org/ecosystem`) — usar formulário já preparado em `DIVULGACAO.md`.
- [ ] **Diretórios MCP:** confirmar listagem atualizada (`34 tools`) no **Smithery.ai**, **Glama.ai**, **PulseMCP** e **mcp.so**.
- [ ] **GitHub Awesome Lists:** abrir PRs limpos (1 linha descritiva e factual) em `awesome-base`, `awesome-mcp-servers` e `awesome-n8n`.
- [ ] **Gerenciadores de Pacotes:** confirmar versões atuais publicadas no **npm** (`grid402`, `grid402-mcp`, `@oliveiratco1/n8n-nodes-grid402`) e **PyPI** (`grid402`).
- [ ] **Product Hunt (Semana 7):** preparar página com tagline *"32 Zero-PII Data & KYB APIs for AI Agents & n8n — Pay per Call via Stripe \$5, Pix, or x402"*, 4 screenshots limpos (Home, `/dossie-kyb`, `/lote-cnpj`, `/agents`), Demo 3 (45s) e primeiro comentário técnico do maker.
