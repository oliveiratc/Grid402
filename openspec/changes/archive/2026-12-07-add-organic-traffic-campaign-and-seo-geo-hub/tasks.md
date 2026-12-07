## 1. Documentação Estratégica da Campanha (`docs/organic-campaign/`)
- [x] 1.1 Criar `docs/organic-campaign/SEO-STRATEGY.md` com clusters 70/30 (PT-BR/EN), keywords por estágio de compra, mapa anti-canibalização, Schema.org e roadmap de 90 dias.
- [x] 1.2 Criar `docs/organic-campaign/GEO-ANALYSIS.md` com pontuação GEO atual do `grid402.online`, breakdown por plataforma (Google AIO, ChatGPT, Perplexity, Bing), análise de crawlers/`llms.txt`, passagens citáveis (134–167 palavras) e plano de menções externas.
- [x] 1.3 Criar `docs/organic-campaign/COMPETITOR-ANALYSIS.md` comparando Grid402 de forma honesta com alternativas Brasil (CNPJ/KYB/CGU) e globais (Firecrawl, ZeroBounce, OpenSanctions) e destacando lacunas orgânicas.
- [x] 1.4 Criar `docs/organic-campaign/CONTENT-CALENDAR.md` com calendário editorial de 12 semanas (5–10h/semana) balanceando conteúdo Searchable e Shareable apenas nos canais aprovados.
- [x] 1.5 Criar `docs/organic-campaign/GROWTH-LOOPS.md` com funil AARRR para estágio inicial, 3 loops orgânicos (Ferramentas Gratuitas, Badges/Templates n8n e `/growth` 25/100 créditos + K-factor) e ritual semanal de acompanhamento.

## 2. Kit de Conteúdos Prontos para Publicação (`docs/organic-campaign/CONTENT-KIT.md`)
- [x] 2.1 Redigir em `docs/organic-campaign/CONTENT-KIT.md` o lote das 4 primeiras semanas: 8 posts LinkedIn PT-BR, 6 threads/posts X+Farcaster (EN/PT-BR), 3 posts técnicos Reddit anti-spam, 2 artigos Dev.to/Hashnode com instrução de `canonical_url` para `/guias/...`, 3 roteiros curtos de demo de tela (45s) e checklist consolidado de diretórios (Awesome Lists, MCP directories, x402 Bazaar, Base Ecosystem, Product Hunt).

## 3. Expansão de Landing Pages SEO e Comparativos (`public_html/seo_landing.php`)
- [x] 3.1 Adicionar as 3 novas LPs transacionais PT-BR em `public_html/seo_landing.php`: `/api-dossie-kyb`, `/api-lote-cnpj` e `/api-n8n-cnpj` com exemplos (`curl -sL`, Python, n8n), FAQ e JSON-LD.
- [x] 3.2 Implementar suporte ao modo `comparison` em `public_html/seo_landing.php` e adicionar as 3 páginas comparativas: `/alternativa-api-cnpj-sem-mensalidade` (PT-BR), `/alternativa-firecrawl-url-markdown` (EN) e `/alternativa-zerobounce-zero-pii` (PT-BR) com tabela objetiva, bloco citável GEO e seção honesta de limites.
- [x] 3.3 Atualizar as 3 LPs EN existentes (`/url-to-markdown-api`, `/global-kyb-api`, `/zero-pii-email-verification-api`) para destacar o Stripe USD Starter Pass (`$5.00 USD / 1,000 credits`, link `/pass?lang=en&tier=starter_usd`) na copy e no JSON-LD `Offer`.

## 4. Hub Editorial SSR Zero-DB (`/guias`)
- [x] 4.1 Criar `public_html/includes/guides_catalog.php` contendo os 4 artigos pilar iniciais completos (3 PT-BR + 1 EN) com definição inicial, passagens citáveis de 134–167 palavras, H2/H3 em pergunta, tabela resumo, exemplos de código, FAQ e links relacionados.
- [x] 4.2 Criar `public_html/guides.php` renderizando o índice `/guias` (filtro por idioma/categoria, JSON-LD `CollectionPage`), os artigos `/guias/<slug>` (JSON-LD `Article` + `BreadcrumbList` + `FAQPage`) e resposta HTTP 404 estilizada para slugs inválidos.

## 5. Loop Orgânico `/growth` e Navegação Global
- [x] 5.1 Criar `public_html/includes/organic_growth_banner.php` com card de indicação `/growth` (`+25`/`+100` créditos), links contextuais para `/guias`/comparativos e eventos Umami sem PII.
- [x] 5.2 Integrar `organic_growth_banner.php` em `public_html/seo_landing.php`, `public_html/guides.php`, `public_html/dossie_kyb.php`, `public_html/lote_cnpj.php`, `public_html/calculadora_anbima.php` e `public_html/verificador_email.php`.
- [x] 5.3 Adicionar link `Guias` (`/guias`) em `public_html/includes/nav.php` preservando layout responsivo e compatibilidade com os testes existentes.

## 6. Roteamento, Sitemap, Descoberta IA e IndexNow
- [x] 6.1 Registrar todas as novas rotas (`/guias`, `/guias/<slug>`, 3 LPs e 3 comparativos) em `public_html/.htaccess` e `public_html/router.php`.
- [x] 6.2 Atualizar `public_html/sitemap.xml` com todas as novas URLs canônicas, adicionar `Allow: /guias` em `public_html/robots.txt` e atualizar `public_html/llms.txt` (em inglês e estritamente sem `&`).
- [x] 6.3 Criar `scripts/ping_indexnow.php` lendo a chave do arquivo `public_html/g402indexnow8453a9b2c7e1f4d60318.txt` e suportando `--dry-run`.

## 7. Testes Automatizados e Verificação de Regressão
- [x] 7.1 Criar `tests/test_organic_campaign_seo_geo.php` cobrindo todas as novas rotas (200/404, canonical, único H1, JSON-LD, ausência de fontes externas, Stripe USD $5, banner `/growth`, `sitemap.xml`, `llms.txt` sem `&`, `--dry-run` do IndexNow e integridade dos 6 arquivos em `docs/organic-campaign/`).
- [x] 7.2 Executar `tests/test_organic_campaign_seo_geo.php` e rodar regressão em `tests/test_agent_discovery.php`, `tests/test_responsive_navigation.php`, `tests/test_conversion_acceleration.php`, `tests/test_fase1_revenue_expansion.php`, `tests/test_growth.php` e `tests/test_favicon_and_og_preview.php`.
