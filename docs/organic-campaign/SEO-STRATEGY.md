# Estratégia de SEO — Grid402 (Plano 90 Dias + Visão 12 Meses)

**Domínio:** `https://grid402.online`  
**Arquitetura:** PHP 8.1+ SSR Zero-DB (Hostinger) · Privacy by Design  
**Divisão Estratégica:** **70% PT-BR** (Brasil B2B, automação n8n, compliance/KYB, Pix sem mensalidade) / **30% EN** (AI Agents, MCP, x402, Global KYB, URL-to-Markdown, Stripe USD \$5)  
**Estágio Atual:** Inicial (validação de tração orgânica e primeiras vendas recorrentes)  

---

## 1. Diagnóstico e Posicionamento Orgânico

O Grid402 oferece **32 APIs M2M** e **34 ferramentas MCP** com liquidação sob demanda via **Pix BRL** (Micro R\$ 4,90 a Fleet R\$ 115), **Stripe USD** (Starter \$5 / 1.000 créditos), **x402 v2 Multi-Chain** (USDC/CAUD) e **RapidAPI USD**.

Em busca orgânica, tentar competir em termos genéricos de commodity (*"free crypto api"*, *"dns lookup online"*) gera tráfego desqualificado e concorrência desproporcional. O foco desta estratégia é **alta intenção comercial e dor regulatória/operacional real**:
- **No Brasil (70%):** Consulta CNPJ da Receita Federal sem mensalidade, Dossiê 360º KYB em PDF com assinatura ECDSA, Lote CSV até 500 CNPJs, Sanções CGU (CEIS/CNEP), Dias Úteis ANBIMA e automação no n8n.
- **Global (30%):** URL-to-Markdown SSRF-hardened para RAG/LLMs, Verificação de E-mail B2B Zero-PII (RAM-only), Global KYB (OFAC 5 blocos, GLEIF LEI, SEC EDGAR, ABN) e pagamentos M2M para agentes via MCP e x402.

---

## 2. Arquitetura de 4 Clusters Temáticos

```text
grid402.online
├── Cluster 1 (PT-BR) — Automação n8n, CNPJ e Compliance
│   ├── Pilar: /guias/como-consultar-cnpj-e-cgu-no-n8n
│   ├── LPs Transacionais: /api-cnpj · /api-sancoes-cgu · /api-n8n-cnpj
│   └── Comparativo: /alternativa-api-cnpj-sem-mensalidade
│
├── Cluster 2 (PT-BR) — KYB 360º, Homologação e Lote CSV
│   ├── Pilar: /guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil
│   ├── LPs Transacionais: /api-dossie-kyb · /api-lote-cnpj
│   └── Ferramentas Interativas: /dossie-kyb · /lote-cnpj
│
├── Cluster 3 (PT-BR) — Financeiro, ANBIMA e Higienização B2B
│   ├── Pilar: /guias/como-calcular-dias-uteis-anbima-e-boletos-via-api
│   ├── LP Transacional: /api-dias-uteis-anbima
│   ├── Comparativo: /alternativa-zerobounce-zero-pii
│   └── Ferramentas Interativas: /calculadora-dias-uteis-anbima · /verificador-email-b2b
│
└── Cluster 4 (EN) — AI Agents, MCP, x402 e Global Utilities
    ├── Pilar: /guias/how-ai-agents-pay-for-apis-with-x402-and-mcp
    ├── LPs Transacionais: /url-to-markdown-api · /global-kyb-api · /zero-pii-email-verification-api
    ├── Comparativo: /alternativa-firecrawl-url-markdown
    └── Hubs Técnicos: /agents · /catalog · /trust · /llms.txt
```

---

## 3. Matriz de Palavras-Chave por Estágio de Compra

*(Demanda classificada qualitativamente para validação real no Google Search Console — sem volumes inventados.)*

| Palavra-chave / Consulta | Idioma | Estágio | Intenção | Rota Alvo | Prioridade |
|---|---|---|---|---|---|
| `api cnpj sem mensalidade pix` | PT-BR | Decision | Transacional | `/api-cnpj` | P0 |
| `alternativa api cnpj sem mensalidade` | PT-BR | Consideration | Comercial | `/alternativa-api-cnpj-sem-mensalidade` | P0 |
| `consultar cnpj em lote csv` | PT-BR | Decision | Transacional | `/lote-cnpj` / `/api-lote-cnpj` | P0 |
| `dossie kyb cnpj cgu pdf` | PT-BR | Decision | Transacional | `/dossie-kyb` / `/api-dossie-kyb` | P0 |
| `como consultar cnpj e cgu no n8n` | PT-BR | Implementation | Tutorial | `/guias/como-consultar-cnpj-e-cgu-no-n8n` | P0 |
| `api cnpj n8n` | PT-BR | Decision | Transacional | `/api-n8n-cnpj` | P0 |
| `api sancoes cgu ceis cnep` | PT-BR | Decision | Transacional | `/api-sancoes-cgu` | P1 |
| `como fazer kyb de fornecedores no brasil` | PT-BR | Awareness | Informacional | `/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil` | P1 |
| `calculadora dias uteis anbima d+n` | PT-BR | Implementation | Ferramenta | `/calculadora-dias-uteis-anbima` | P1 |
| `como calcular dias uteis anbima via api` | PT-BR | Implementation | Tutorial | `/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api` | P1 |
| `alternativa zerobounce lgpd` | PT-BR | Consideration | Comercial | `/alternativa-zerobounce-zero-pii` | P1 |
| `verificar email b2b mx spf dmarc gratis` | PT-BR | Implementation | Ferramenta | `/verificador-email-b2b` | P1 |
| `firecrawl alternative pay per page` | EN | Consideration | Comercial | `/alternativa-firecrawl-url-markdown` | P0 |
| `url to markdown api ssrf safe` | EN | Decision | Transacional | `/url-to-markdown-api` | P1 |
| `how ai agents pay for apis x402 mcp` | EN | Awareness | Informacional | `/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp` | P1 |
| `global kyb api gleif lei ofac` | EN | Decision | Transacional | `/global-kyb-api` | P1 |
| `zero pii email verification api gdpr` | EN | Decision | Transacional | `/zero-pii-email-verification-api` | P2 |

---

## 4. Mapa Anti-Canibalização e Linkagem Interna

Para evitar que duas páginas disputem a mesma consulta no Google:
1. **Ferramentas Interativas (`/dossie-kyb`, `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`):** capturam buscas de uso imediato ("calculadora", "gerar dossiê", "verificar e-mail grátis").
2. **LPs Transacionais (`/api-*`):** capturam buscas técnicas de integração e preço ("api cnpj", "api n8n cnpj", "api lote cnpj").
3. **Comparativos (`/alternativa-*`):** capturam buscas de avaliação/troca de fornecedor ("alternativa X", "X vs Y", "sem mensalidade").
4. **Guias (`/guias/*`):** capturam buscas de aprendizado e tutorial passo a passo ("como consultar...", "como fazer...", "how ai agents...").

**Regra de Linkagem Interna:**
- Todo **Guia** aponta para sua **LP Transacional**, **Ferramenta Gratuita** e **Comparativo** correspondentes + banner `/growth`.
- Toda **Ferramenta Gratuita** aponta para a **LP de API** correspondente + `/guias` + `/growth`.
- Todo **Comparativo** aponta para o teste grátis (`X-Payment: demo` ou ferramenta), checkout `/pass` e `/guias`.

---

## 5. Mapa de Schema.org (JSON-LD)

| Tipo de Página | Schemas JSON-LD Emitidos |
|---|---|
| LPs Transacionais (`/api-*`, `/url-to-markdown-api`, `/global-kyb-api`, `/zero-pii-email-verification-api`) | `SoftwareApplication` (com `Offer` BRL Pix ou USD Stripe `$5.00`) + `FAQPage` |
| Páginas Comparativas (`/alternativa-*`) | `SoftwareApplication` + `FAQPage` |
| Índice `/guias` | `CollectionPage` + `BreadcrumbList` |
| Artigos `/guias/<slug>` | `Article` (`datePublished`, `dateModified`, `author`, `publisher`) + `BreadcrumbList` + `FAQPage` |
| Ferramentas Interativas (`/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`) | `WebApplication` |

---

## 6. Roadmap de Implementação SEO (4 Fases)

- **Fase 1 — Fundação (Semanas 1–4):** Publicar 3 novas LPs PT-BR, 3 comparativos, hub `/guias` com 4 artigos pilar, atualizar LPs EN para Stripe \$5, sincronizar `sitemap.xml`/`robots.txt`/`llms.txt`, rodar `scripts/ping_indexnow.php` e submeter sitemap no Google Search Console e Bing Webmaster Tools.
- **Fase 2 — Expansão (Semanas 5–8):** Cross-posting em Dev.to e Hashnode com `canonical_url` para `/guias/...`, publicação de 2 novos artigos satélite baseados nas primeiras impressões do GSC e ativação de diretórios (Awesome Lists, MCP directories, x402 Bazaar, Base Ecosystem).
- **Fase 3 — Escala (Semanas 9–12):** Refinar títulos/meta descriptions de páginas com impressões altas e CTR baixo no GSC, expandir blocos citáveis GEO e adicionar páginas satélite de cauda longa (ex.: `/guias/validacao-simples-nacional-mei-api`, `/guias/verificacao-ofac-aml-agentes-ia`).
- **Fase 4 — Autoridade (Meses 4–12):** Estudos originais com dados agregados anônimos do ecossistema, cobertura em newsletters técnicas e consolidação de backlinks orgânicos via SDKs (`npm`/`PyPI`/`n8n-nodes-grid402`) e Badges SVG.

---

## 7. Metas de KPIs (Estágio Inicial — 90 Dias)

| Métrica | Baseline | 30 Dias | 60 Dias | 90 Dias |
|---|---:|---:|---:|---:|
| URLs SEO/GEO/Guias indexadas (Google/Bing) | ~10 | ≥ 20 | ≥ 24 | ≥ 30 |
| Sessões orgânicas mensais (Umami + GSC) | Incipiente | 150–300 | 500–900 | 1.200–2.000 |
| Usos mensais de ferramentas gratuitas + Sandbox | Incipiente | ≥ 40 | ≥ 120 | ≥ 300 |
| Session Passes vendidos via tráfego orgânico/mês | 0–2 | 3–8 | 10–20 | 25–45 |
| Core Web Vitals (LCP / CLS em SSR puro) | Sem fontes externas | LCP < 2.0s / CLS < 0.05 | LCP < 2.0s / CLS < 0.05 | LCP < 1.8s / CLS < 0.05 |
