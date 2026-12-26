# Tasks

## 1. Correção de Erro 4xx na Home

- [x] 1.1 Corrigir `href="/console"` para `href="#console"` em `public_html/index.php` (linha `5455`, seção `id="console"` na linha `6095`). Verificar via `php -l public_html/index.php` e busca confirmando ausência de `href="/console"` em `public_html/`.

## 2. Saneamento de Metadados SERP (`title` 50–60 chars, `description` 140–160 chars)

- [x] 2.1 Ajustar `<title>` (`50–60` chars) e `<meta name="description">` (`140–160` chars) das LPs em `public_html/seo_landing.php` (`api-cnpj`, `api-sancoes-cgu`, `api-dias-uteis-anbima`, `alternativa-api-cnpj-sem-mensalidade`, `alternativa-firecrawl-url-markdown`, `url-to-markdown-api`, `zero-pii-email-verification-api`, `global-kyb-api`), mantendo keyword primária no início. Verificar comprimentos UTF-8 exatos no script de auditoria/teste.
- [x] 2.2 Ajustar `<title>` (`50–60` chars) e `<meta name="description">` (`140–160` chars) dos 3 guias sinalizados em `public_html/includes/guides_catalog.php` e atualizar `"32 public-data"` → `"36 public-data"` no guia EN. Verificar via `php -l public_html/includes/guides_catalog.php` e contagem UTF-8.
- [x] 2.3 Ajustar `<title>` (`50–60` chars) e `<meta name="description">` (`140–160` chars) em `public_html/dossie_kyb.php`, `public_html/lote_cnpj.php`, `public_html/calculadora_anbima.php` e `public_html/verificador_email.php` (mantendo `<title>` e `grid402_render_seo_head()` sincronizados). Verificar via `php -l` e contagem UTF-8.

## 3. Dados Estruturados `BreadcrumbList`, GEO e Linkagem Interna

- [x] 3.1 Adicionar `<script type="application/ld+json">` separado com `BreadcrumbList` válido (URLs absolutas `https://grid402.online/...`, sem HTML) em `public_html/seo_landing.php` e nas 4 ferramentas (`dossie_kyb.php`, `lote_cnpj.php`, `calculadora_anbima.php`, `verificador_email.php`). Verificar via `json_decode()` no teste automatizado.
- [x] 3.2 Adicionar bloco direto de resposta GEO PT-BR (`40–60` palavras) e links contextuais no corpo de `/api-dias-uteis-anbima`, `/api-cnpj` e `/api-sancoes-cgu`, e traduzir os labels de `<nav class="crosslinks">` para EN quando `$isEn === true` em `public_html/seo_landing.php`. Verificar no HTML SSR PT-BR e EN.

## 4. Testes, Integração e Empacotamento

- [x] 4.1 Criar `tests/test_seo_ptbr_and_bing_cleanup.php` cobrindo `href="#console"`, faixas `<title>` (`50–60`), `<meta description>` (`140–160`), ausência de `"32 public-data"`, `BreadcrumbList` JSON-LD em todas as LPs e 4 ferramentas, blocos GEO PT-BR, links contextuais e crosslinks EN. Verificar código de saída `0`.
- [x] 4.2 Executar bateria de regressão (`test_organic_campaign_seo_geo.php`, `test_favicon_and_og_preview.php`, `test_revenue_engine_v4.php`, `test_agentkit_integration.php`, `test_e2e_full.php`, `test_pass_checkout_ux.php`, `test_pass_web3_checkout.php`, `test_mercadopago_checkout.php` e `node mcp/test_mcp.mjs`), validar `npx -y @fission-ai/openspec@latest validate seo-ptbr-and-bing-cleanup --strict` e reempacotar via `scripts/package_deploy.ps1`. *(Nota: `test_favicon_and_og_preview.php` apresentou divergência pré-existente `v=3` vs `$ver = 'v=4'` em `seo_head.php:29`; todas as demais suítes passaram com exit `0`.)*

## Workflow follow-up

- Publicar junto com o microajuste já pronto de `public_html/pass.php` (mobile USDC `overflow-wrap: anywhere` + i18n Web3) em commit/push para `main`, acompanhar CI e deploy na Hostinger.
- Reexecutar o Site Scan no Bing Webmaster Tools após o deploy para confirmar `0` erros `4xx` e `0` avisos `Title too long` nas páginas tratadas.
- Arquivar a change `seo-ptbr-and-bing-cleanup` via `openspec-archive-change` e sincronizar a spec `organic-growth-campaign`.
