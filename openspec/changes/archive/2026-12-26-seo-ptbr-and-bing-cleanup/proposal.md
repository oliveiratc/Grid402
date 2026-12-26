# Proposal

## Why

O Site Scan do Bing Webmaster Tools (`Grid402 P0 Check`, 62 páginas rastreadas em 26/12/2026) detectou `1` erro `Http 400-499` na Home (`/console` apontando para rota inexistente em vez da âncora `#console`) e `13` avisos `Title too long` (`73–89` chars). Além disso, 14 de 15 páginas foco excedem `160` chars na meta description (incluindo referência legada a `"32"` APIs em um guia), faltam `BreadcrumbList` nas LPs e ferramentas gratuitas, e as 3 LPs PT-BR prioritárias (`/api-dias-uteis-anbima` — #1 no GSC, `/api-cnpj` e `/api-sancoes-cgu`) carecem de blocos diretos GEO e links contextuais mais fortes.

## What Changes

- Corrigir o link do hero na Home (`public_html/index.php:5455`) de `href="/console"` para `href="#console"`, eliminando o único erro `4xx` reportado pelo Bing Site Scan.
- Encurtar todos os 13 `<title>` sinalizados pelo Bing para a faixa `50–60` caracteres (keyword primária no início) e ajustar as `<meta name="description">` das 15 URLs foco para `140–160` caracteres, atualizando `"32"` → `"36"` APIs no guia EN (`guides_catalog.php`).
- Adicionar `BreadcrumbList` JSON-LD em bloco `<script type="application/ld+json">` separado (URLs absolutas `https://grid402.online/...`) em todas as LPs de `seo_landing.php` e nas 4 ferramentas (`dossie_kyb.php`, `lote_cnpj.php`, `calculadora_anbima.php`, `verificador_email.php`).
- Inserir bloco direto de resposta GEO PT-BR (`40–60` palavras) e links contextuais no corpo das 3 LPs foco (`/api-dias-uteis-anbima` ↔ calculadora + guia ANBIMA; `/api-cnpj` ↔ `/lote-cnpj` + `/dossie-kyb` + `/api-sancoes-cgu`; `/api-sancoes-cgu` ↔ guia KYB) e traduzir os rótulos do `<nav class="crosslinks">` para inglês nas LPs em inglês.
- Incluir na publicação desta change o microajuste já testado localmente em `public_html/pass.php` (quebra de linha `overflow-wrap: anywhere` no contrato USDC em `390px` e tradução de rótulos Web3 em PT-BR).

## Capabilities

### New Capabilities

*(Nenhuma nova capability criada — todas as melhorias evoluem capabilities existentes.)*

### Modified Capabilities

- `organic-growth-campaign`: adiciona requisito de saneamento de metadados (`<title>` 50–60 chars, `<meta description>` 140–160 chars, `36` APIs), `BreadcrumbList` JSON-LD, blocos diretos GEO PT-BR, linkagem interna contextual, crosslinks localizados em EN e correção de links âncora internos (`#console`).

## Impact

- **Código afetado:** `public_html/index.php` (1 link âncora), `public_html/seo_landing.php`, `public_html/includes/guides_catalog.php`, `public_html/dossie_kyb.php`, `public_html/lote_cnpj.php`, `public_html/calculadora_anbima.php`, `public_html/verificador_email.php` (mais o microajuste pendente de `public_html/pass.php` no commit).
- **Testes:** novo `tests/test_seo_ptbr_and_bing_cleanup.php` + reexecução de `test_organic_campaign_seo_geo.php`, `test_favicon_and_og_preview.php`, `test_revenue_engine_v4.php`, `test_agentkit_integration.php`, `test_e2e_full.php` e suíte `/pass`.
- **Backend / APIs / Segurança:** nenhuma alteração em endpoints JSON, preços, pagamentos ou `.env`. Zero fontes externas preservado.
- **Deploy:** empacotamento via `scripts/package_deploy.ps1` e reexecução recomendada do Site Scan no Bing após o deploy.
