# Adicionar Campanha de Tráfego Orgânico SEO/GEO, Hub /guias e Growth Loops

## Por quê

Conforme especificado em `openspec/prds/campanha-trafego-organico-seo-geo.md`, o Grid402 já dispõe de 32 APIs M2M, 34 ferramentas MCP, checkout Pix BRL (a partir de R$ 4,90), Stripe USD (a partir de US$ 5), x402 Multi-Chain, 4 ferramentas web interativas e programa `/growth`, mas encontra-se em estágio inicial de tráfego orgânico e vendas. Faltam um plano orgânico unificado de 90 dias (SEO + GEO + conteúdo + growth loops), cobertura de fundo de funil (páginas comparativas e LPs de KYB/Lote/n8n), alinhamento das LPs em inglês ao Stripe USD ($5), um hub editorial SSR Zero-DB (`/guias`) e conexão ativa das páginas de entrada ao loop de indicação `/growth`.

## O que muda

- **Pacote estratégico e kit operacional (`docs/organic-campaign/`):** criação de 6 documentos em PT-BR (`SEO-STRATEGY.md`, `GEO-ANALYSIS.md`, `COMPETITOR-ANALYSIS.md`, `CONTENT-CALENDAR.md`, `GROWTH-LOOPS.md` e `CONTENT-KIT.md`) calibrados para estratégia 70% PT-BR / 30% EN e operação solo de 5–10h/semana nos canais aprovados (Google/GEO, LinkedIn, X/Farcaster, Reddit, Dev.to/Hashnode, GitHub/Diretórios).
- **Expansão de `public_html/seo_landing.php`:** inclusão de 3 novas LPs transacionais PT-BR (`/api-dossie-kyb`, `/api-lote-cnpj`, `/api-n8n-cnpj`), 3 páginas comparativas de fundo de funil (`/alternativa-api-cnpj-sem-mensalidade`, `/alternativa-firecrawl-url-markdown`, `/alternativa-zerobounce-zero-pii`) e atualização das 3 LPs EN existentes para destacar o **Stripe USD Starter Pass ($5 / 1.000 créditos)**.
- **Novo hub editorial SSR Zero-DB (`/guias` e `/guias/<slug>`):** criação de `public_html/guides.php` e `public_html/includes/guides_catalog.php` com índice filtrável e 4 artigos pilar iniciais (3 PT-BR + 1 EN) otimizados para SEO e citabilidade em LLMs (passagens de 134–167 palavras, JSON-LD `Article`, `BreadcrumbList` e `FAQPage`).
- **Loop orgânico `/growth`, roteamento, descoberta IA e testes:** criação do partial `public_html/includes/organic_growth_banner.php` integrado às LPs, guias e 4 ferramentas web; atualização sincronizada de `public_html/includes/nav.php`, `public_html/.htaccess`, `public_html/router.php`, `public_html/sitemap.xml`, `public_html/robots.txt`, `public_html/llms.txt` (sem `&`); utilitário CLI `scripts/ping_indexnow.php`; e suíte `tests/test_organic_campaign_seo_geo.php`.

## Impacto

- **Specs afetadas:**
  - `organic-growth-campaign` *(nova spec)*
  - `human-revenue-funnel` *(delta `MODIFIED` + `ADDED`)*
  - `agent-discovery` *(delta `ADDED`)*
- **Código e arquivos afetados:**
  - `docs/organic-campaign/` *(6 novos arquivos)*
  - `public_html/seo_landing.php`
  - `public_html/guides.php` *(novo)*
  - `public_html/includes/guides_catalog.php` *(novo)*
  - `public_html/includes/organic_growth_banner.php` *(novo)*
  - `public_html/includes/nav.php`
  - `public_html/dossie_kyb.php`, `public_html/lote_cnpj.php`, `public_html/calculadora_anbima.php`, `public_html/verificador_email.php`
  - `public_html/.htaccess`, `public_html/router.php`, `public_html/sitemap.xml`, `public_html/robots.txt`, `public_html/llms.txt`
  - `scripts/ping_indexnow.php` *(novo)*
  - `tests/test_organic_campaign_seo_geo.php` *(novo)*
- **Fora de escopo:** mídia paga (Ads), canais fora da lista aprovada (YouTube/TikTok/Instagram), banco SQL, cookies de rastreamento, fontes externas ou alegações de QSA/CPF.
