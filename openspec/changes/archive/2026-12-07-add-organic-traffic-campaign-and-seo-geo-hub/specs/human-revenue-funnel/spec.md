## MODIFIED Requirements

### Requirement: Páginas SEO de Alta Intenção em PT-BR e Sitemap Atualizado
O sistema MUST disponibilizar 6 landing pages transacionais 100% SSR em PT-BR (`/api-cnpj`, `/api-sancoes-cgu`, `/api-dias-uteis-anbima`, `/api-dossie-kyb`, `/api-lote-cnpj` e `/api-n8n-cnpj`) via `.htaccess` e `router.php`, com JSON-LD, exemplos práticos e CTA Pix, mantendo todas elas, os comparativos, `/guias` e `/pass` listados em `public_html/sitemap.xml`.

#### Scenario: Acesso às 3 landing pages SEO PT-BR
- **GIVEN** um crawler do Google ou visitante acessando `/api-cnpj`, `/api-sancoes-cgu` ou `/api-dias-uteis-anbima`
- **WHEN** a requisição HTTP GET é processada
- **THEN** cada rota responde HTTP 200 com `<html lang="pt-BR">`, `<title>` e `<meta name="description">` únicos, único `<h1>`, bloco `application/ld+json` válido e link direto para `/pass?tier=starter&method=pix`.

#### Scenario: Acesso às 3 novas landing pages SEO transacionais PT-BR
- **GIVEN** um crawler do Google ou visitante acessando `/api-dossie-kyb`, `/api-lote-cnpj` ou `/api-n8n-cnpj`
- **WHEN** a requisição HTTP GET é processada
- **THEN** cada rota SHALL responder HTTP 200 com `<html lang="pt-BR">`, `<title>` e `<meta name="description">` únicos, único `<h1>`, `rel="canonical"` absoluto, bloco `application/ld+json` válido (`SoftwareApplication` e `FAQPage`), exemplos em `curl -sL`, Python e n8n, e CTA direto para `/pass` via Pix e ferramenta correspondente.

#### Scenario: Cobertura completa no sitemap.xml
- **GIVEN** o arquivo `public_html/sitemap.xml`
- **WHEN** inspecionado
- **THEN** contém entradas válidas para `/pass`, `/dossie-kyb`, `/lote-cnpj`, `/api-cnpj`, `/api-sancoes-cgu`, `/api-dias-uteis-anbima`, `/api-dossie-kyb`, `/api-lote-cnpj`, `/api-n8n-cnpj`, `/alternativa-api-cnpj-sem-mensalidade`, `/alternativa-firecrawl-url-markdown`, `/alternativa-zerobounce-zero-pii`, `/guias` e os 4 artigos pilar em `/guias/<slug>`.

## ADDED Requirements

### Requirement: Páginas Comparativas de Fundo de Funil (Alternativas e X vs Y)
O sistema MUST disponibilizar 3 páginas comparativas 100% SSR em `public_html/seo_landing.php` (modo `comparison`), roteadas via `.htaccess` e `router.php`: `/alternativa-api-cnpj-sem-mensalidade` (PT-BR), `/alternativa-firecrawl-url-markdown` (EN) e `/alternativa-zerobounce-zero-pii` (PT-BR), com tabela comparativa objetiva, bloco GEO, seção de limites e JSON-LD.

#### Scenario: Renderização completa das 3 páginas comparativas SSR
- **GIVEN** um visitante ou crawler acessando `/alternativa-api-cnpj-sem-mensalidade`, `/alternativa-firecrawl-url-markdown` ou `/alternativa-zerobounce-zero-pii`
- **WHEN** a requisição HTTP GET é processada
- **THEN** cada rota SHALL responder HTTP 200 com `<title>`, `<meta name="description">` e `rel="canonical"` únicos, único `<h1>`, tabela comparativa `<table>` com critérios verificáveis, bloco citável GEO autocontido, seção honesta de limites/quando não usar o Grid402 e JSON-LD válido (`SoftwareApplication` + `FAQPage`).

### Requirement: Atualização Comercial das Landing Pages EN para Stripe USD ($5)
As 3 landing pages SSR em inglês em `public_html/seo_landing.php` (`/url-to-markdown-api`, `/global-kyb-api` e `/zero-pii-email-verification-api`) MUST destacar o Stripe USD Starter Pass (`$5.00 USD / 1,000 credits`) com CTA para `/pass?lang=en&tier=starter_usd` ao lado de x402 USDC e RapidAPI, atualizando o JSON-LD `Offer`.

#### Scenario: Presença do CTA Stripe USD ($5) nas LPs EN
- **GIVEN** um desenvolvedor internacional acessando `/url-to-markdown-api`, `/global-kyb-api` ou `/zero-pii-email-verification-api`
- **WHEN** o HTML SSR e o JSON-LD da página são renderizados
- **THEN** a página SHALL exibir CTA clicável apontando para `/pass?lang=en&tier=starter_usd` destacando `$5` / `1,000 credits` sem exigir carteira cripto
- **AND** o JSON-LD `SoftwareApplication.offers` SHALL declarar `priceCurrency: "USD"` e `price: "5.00"`.
