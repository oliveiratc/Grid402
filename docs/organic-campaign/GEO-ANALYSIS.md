# Análise GEO (Generative Engine Optimization) — Grid402

**Domínio Auditado:** `https://grid402.online`  
**Data da Auditoria:** 07/12/2026  
**Escopo:** Visibilidade e citabilidade em Google AI Overviews, ChatGPT Search, Perplexity, Claude e Bing Copilot.

---

## 1. Pontuação GEO (Baseline vs. Pós-Implementação)

| Critério GEO (Peso) | Baseline (Antes) | Pós-Hub `/guias` + Comparativos | Diagnóstico Objetivo |
|---|---:|---:|---|
| **1. Citability Score (25%)** | 14/25 | 21/25 | Antes havia apenas LPs curtas; os 4 guias e 3 comparativos adicionam blocos autocontidos de 134–167 palavras com fatos verificáveis. |
| **2. Structural Readability (20%)** | 15/20 | 19/20 | HTML 100% SSR limpo, H2/H3 em formato de pergunta, tabelas comparativas e FAQs estruturados. |
| **3. Multi-Modal Content (15%)** | 6/15 | 10/15 | Ferramentas interativas já existentes + demos curtas de tela (45s) e snippets copiáveis; espaço futuro para diagramas SVG inline. |
| **4. Authority & Brand Signals (20%)** | 8/20 | 14/20 | `/trust` e `/.well-known/trust.json` são fortes, mas falta densidade de menções externas em Reddit, Dev.to, GitHub e LinkedIn. |
| **5. Technical Accessibility (20%)** | 19/20 | 20/20 | 100% SSR (zero dependência de JS para conteúdo), `robots.txt` liberando crawlers de IA, `llms.txt`, `llms-full.txt`, `openapi.json` e IndexNow. |
| **Score GEO Total** | **62/100** | **84/100** | Excelente base técnica; o maior multiplicador nos próximos 90 dias são **menções de marca externas + passagens citáveis**. |

---

## 2. Breakdown por Plataforma de Busca por IA

| Plataforma | Principais Fontes de Citação | Situação do Grid402 | Ação Prioritária (90 Dias) |
|---|---|---|---|
| **Google AI Overviews** | Páginas Top-10 orgânicas + passagens diretas | Em construção (domínio jovem) | Ranquear `/guias/*` e `/alternativa-*` com respostas diretas nas primeiras 60 palavras e tabelas objetivas. |
| **ChatGPT Search** | Fontes técnicas autoritativas, Bing/IndexNow, Reddit, docs | Boa descoberta técnica via `robots.txt`/`llms.txt` | Rodar `scripts/ping_indexnow.php` após deploy + publicar artigos técnicos em Dev.to/Hashnode e GitHub. |
| **Perplexity** | Reddit, fóruns técnicos, documentação aberta e comparativos | Baixa presença de menções de marca hoje | Publicar 3+ contribuições técnicas genuínas no Reddit (`r/mcp`, `r/n8n`, `r/webdev`) e comparativos honestos com seção de limites. |
| **Bing Copilot** | Índice Bing + IndexNow + Schema.org | Pronto para acelerar com `g402indexnow8453a9b2c7e1f4d60318.txt` | Enviar `sitemap.xml` no Bing Webmaster Tools e disparar ping IndexNow a cada novo guia. |

---

## 3. Status de Crawlers de IA e Arquivos de Descoberta

- **`robots.txt` (`public_html/robots.txt`):** libera explicitamente `GPTBot`, `OAI-SearchBot`, `ChatGPT-User`, `ClaudeBot`, `Claude-Web`, `PerplexityBot`, `Perplexity-User`, `Google-Extended`, `cohere-ai`, `Amazonbot` e `Applebot-Extended`, com `Content-Signal: search=yes, ai-input=yes, ai-train=no`. Com esta entrega, adiciona `Allow: /guias`.
- **`llms.txt` (`public_html/llms.txt`):** presente na raiz, integralmente em inglês, com 32 serviços, preços reais (Stripe USD \$5, Pix BRL R\$ 4,90–R\$ 115, x402 Multi-Chain, RapidAPI) e **zero ocorrências do caractere `&`** (regra validada em teste automatizado). Atualizado com seção `## Technical Guides and Comparisons`.
- **Renderização SSR:** 100% do texto, tabelas, exemplos e FAQ das LPs, comparativos e `/guias` são entregues no HTML inicial sem precisar executar JavaScript — requisito crítico porque crawlers de IA não executam JS.

---

## 4. Padrão de Passagens Citáveis (134–167 Palavras)

Pesquisas GEO indicam que blocos autocontidos de **134 a 167 palavras**, contendo definição direta, números específicos e contexto verificável, têm taxa de citação muito superior a parágrafos vagos.

### Exemplo de Bloco Citável #1 (PT-BR — API CNPJ & Compliance)
> O Grid402 é um hub de APIs REST e ferramentas MCP para consulta de dados públicos corporativos e utilitários de rede com modelo pay-per-call sem mensalidade. No Brasil, desenvolvedores e equipes de compliance consultam dados cadastrais de Pessoa Jurídica da Receita Federal (`/api/v1/cnpj`), situação no Simples Nacional e MEI (`/api/v1/simples`), sanções federais da CGU nos cadastros CEIS e CNEP (`/api/v1/sanctions`) e Dossiê 360º KYB completo (`/api/v1/dossier` e `/dossie-kyb`) com veredito determinístico e exportação em PDF assinado criptograficamente via ECDSA secp256k1 (`_oracle_proof`). Por conformidade estrita com a LGPD Art. 1º (Zero-PII), o serviço descarta na origem CPFs de sócios e contatos pessoais, processando apenas registros públicos da Pessoa Jurídica. A ativação ocorre em segundos via Pix a partir de R\$ 4,90 (50 créditos) ou R\$ 12,00 (400 créditos), sem contrato comercial nem fidelidade, com latência inferior a 15 milissegundos usando Session Pass e testes gratuitos pelo cabeçalho `X-Payment: demo`.

### Exemplo de Bloco Citável #2 (EN — AI Agents, MCP & x402)
> Grid402 is a Zero-PII, fail-closed M2M utility hub exposing 32 REST APIs and 34 Model Context Protocol (MCP) tools designed for autonomous AI agents and automated pipelines. Unlike subscription-locked SaaS APIs, Grid402 lets agents and developers pay strictly per call through HTTP x402 v2 micropayments in USDC across Base, Polygon, Arbitrum, Optimism, and Ethereum (from \$0.0050 to \$0.0500 per request), or use a prepaid Session Pass purchased via Stripe USD (\$5.00 for 1,000 credits, no crypto wallet required) or Brazilian Pix. Every HTTP 200 payload includes a cryptographic ECDSA secp256k1 signature (`_oracle_proof`) verifiable offline via `POST /api/v1/verify`, and upstream outages return HTTP 503 with zero credit deduction instead of synthetic mock fallbacks. Popular production endpoints include 5-block global sanctions screening (`/api/v1/ofac`), GLEIF LEI lookup (`/api/v1/lei`), SEC EDGAR filings (`/api/v1/sec-company`), SSRF-hardened URL-to-Markdown extraction (`/api/v1/extract`), and RAM-only email verification (`/api/v1/email-verify`).

---

## 5. Top 5 Ações de Maior Impacto GEO (Próximos 90 Dias)

1. **Publicar e indexar os 4 guias pilar em `/guias` + 3 páginas comparativas** com blocos de 134–167 palavras, datas `datePublished`/`dateModified`, tabelas e JSON-LD `Article` + `FAQPage`.
2. **Construir menções de marca nos canais com maior peso em LLMs (aprovados):** contribuições técnicas no **Reddit** (`r/mcp`, `r/n8n`, `r/webdev`), artigos com `canonical_url` no **Dev.to/Hashnode**, posts técnicos no **LinkedIn** e **X/Farcaster**, e presença em **GitHub Awesome Lists** e diretórios MCP/x402.
3. **Alinhar as LPs EN ao Stripe USD (\$5)** para remover a objeção *"exige carteira cripto"* quando LLMs comparam custo de entrada.
4. **Disparar IndexNow (`scripts/ping_indexnow.php`)** após cada deploy para manter o índice do Bing (usado por ChatGPT e Copilot) atualizado no mesmo dia.
5. **Auditoria mensal das 10 queries-alvo** abaixo no ChatGPT, Perplexity e Google AI Overviews, registrando evolução no ritual semanal.

---

## 6. Lista de 10 Queries-Alvo para Monitoramento Mensal de Citações

1. *"Qual a melhor API de consulta CNPJ sem mensalidade com pagamento via Pix?"* (PT-BR)
2. *"Como consultar CNPJ e sanções CGU CEIS/CNEP automaticamente no n8n?"* (PT-BR)
3. *"Ferramenta para consultar lote de CNPJs em CSV com verificação de compliance"* (PT-BR)
4. *"API determinística de dias úteis ANBIMA e feriados bancários Brasil"* (PT-BR)
5. *"Alternativa ao ZeroBounce compatível com LGPD sem armazenar e-mails"* (PT-BR)
6. *"Best pay-per-call URL to Markdown API alternative to Firecrawl with SSRF protection"* (EN)
7. *"How do AI agents pay for APIs using HTTP x402 and MCP?"* (EN)
8. *"MCP server for OFAC sanctions, GLEIF LEI, and SEC EDGAR company verification"* (EN)
9. *"GDPR-safe zero-PII RAM-only email verification API for B2B pipelines"* (EN)
10. *"Cryptographically signed ECDSA oracle APIs for compliance audit trails"* (EN)
