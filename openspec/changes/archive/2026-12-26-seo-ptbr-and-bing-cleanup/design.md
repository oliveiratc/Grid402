# Design

## Context

Veja `proposal.md` para motivação e achados do Bing Site Scan (`Grid402 P0 Check`). O projeto usa SSR PHP puro sem frameworks nem fontes externas. Os pontos de entrada são:
- `public_html/index.php:5455` (`<a href="/console">`, enquanto `<section id="console">` está na linha `6095`).
- `public_html/seo_landing.php` (array `$pages` com 12 LPs bilíngues PT-BR/EN + `<script type="application/ld+json">` com `@graph` `SoftwareApplication` + `FAQPage` + `<nav class="crosslinks">`).
- `public_html/includes/guides_catalog.php` (4 guias pilar; 3 sinalizados >70 chars e guia EN citando `"32"` APIs).
- `public_html/dossie_kyb.php`, `public_html/lote_cnpj.php`, `public_html/calculadora_anbima.php`, `public_html/verificador_email.php` (4 ferramentas web com `WebApplication`, sem `BreadcrumbList`).

## Goals / Non-Goals

**Goals:**
- Eliminar `1` erro `4xx` e os `13` avisos `Title too long` do Bing Site Scan.
- Levar as 15 meta descriptions auditadas para a faixa `140–160` caracteres mantendo clareza comercial e CTA.
- Adicionar `BreadcrumbList` em bloco JSON-LD separado (`seo-aeo-schema-generator`) sem quebrar o `@graph` existente.
- Elevar a citabilidade GEO e a distribuição de link equity interno nas 3 LPs PT-BR foco (`seo-geo`, `seo-aeo-internal-linking`) e corrigir idioma dos crosslinks em páginas EN.

**Non-Goals:**
- Reescrever conteúdo completo de artigos ou criar novas rotas.
- Alterar `canonical`, `og:image`, `/growth`, preços ou `sitemap.xml`.
- Adicionar novos links de menu em `nav.php`.

## Decisions

### 1. Tabela de Metadados Calibrados (`title` 50–60 chars, `description` 140–160 chars)
As strings finais serão validadas programaticamente em `tests/test_seo_ptbr_and_bing_cleanup.php` via contagem UTF-8 (`preg_match_all('/./u', ...)`), mantendo a keyword principal nos primeiros 30 chars e marca `| Grid402` ao final:

- **`/api-cnpj`:** Title `API Consulta CNPJ Receita via Pix e Sem Mensal | Grid402` (56) — ou variante natural `API CNPJ Receita Federal via Pix | Grid402` (40→ajustar 50–60!) — validar exatamente na implementação para cair em **`50–60`** chars e description em **`140–160`** chars!
- **Demais 12 URLs sinalizadas + `/api-sancoes-cgu` + `/api-dias-uteis-anbima`:** calibradas uma a uma na implementação e travadas com assert `>=50 && <=60` para `<title>` e `>=140 && <=160` para `<meta name="description">`.
- **`guides_catalog.php:295`:** substituir `32 public-data` por `36 public-data` dentro da description EN ajustada para `140–160` chars.

### 2. Bloco JSON-LD `BreadcrumbList` Separado
Seguindo `seo-aeo-schema-generator`, emitir um `<script type="application/ld+json">` dedicado por página (sem alterar o `@graph` `SoftwareApplication`/`FAQPage` ou `WebApplication` já existente):
- **LPs PT-BR (`seo_landing.php`):** `Início (/) → Catálogo (/catalog) → <nome curto da página>`.
- **LPs EN (`seo_landing.php`):** `Home (/) → Catalog (/catalog) → <nome curto da página>`.
- **Ferramentas PT-BR (`dossie_kyb`, `lote_cnpj`, `calculadora_anbima`, `verificador_email`):** `Início (/) → Catálogo (/catalog) → <nome curto da ferramenta>`.
- helper puro ou inline mínimo com `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` (zero risco de HTML dentro de strings JSON-LD).

### 3. Bloco Direto GEO PT-BR (`40–60` palavras) e Links Contextuais
- Em `seo_landing.php`, suportar campos opcionais `'geo_direct'` (texto objetivo autocontido de `40–60` palavras no padrão *"X é..."* respondendo o que a API faz, preço/Pix, latência `<15ms` e conformidade) e `'contextual_links'` (array `[['text_before', 'href', 'anchor', 'text_after']]`) para as 3 LPs foco:
  - **`api-dias-uteis-anbima`:** links naturais para `/calculadora-dias-uteis-anbima` (`calculadora gratuita de dias úteis ANBIMA`) e `/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api` (`guia técnico de cálculo ANBIMA e boletos`).
  - **`api-cnpj`:** links naturais para `/lote-cnpj` (`consulta de CNPJ em lote CSV`), `/dossie-kyb` (`Dossiê 360º KYB em PDF`) e `/api-sancoes-cgu` (`verificação de sanções CGU CEIS e CNEP`).
  - **`api-sancoes-cgu`:** links naturais para `/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil` (`guia prático de KYB para fornecedores`) e `/dossie-kyb` (`relatório consolidado em PDF`).
- **Crosslinks localizados (`<nav class="crosslinks">`):** renderizar lista EN limpa quando `$isEn === true` (`Technical Guides`, `CNPJ API (Brazil)`, `URL-to-Markdown API`, `Global KYB API`, `Zero-PII Email API`, `Firecrawl Alternative`, `ZeroBounce Alternative`, `Catalog (36 APIs)`, `Session Pass`), mantendo lista PT-BR quando `!$isEn`.

### 4. Correção de `/console` na Home
- `public_html/index.php:5455`: trocar `href="/console"` por `href="#console"`. Nenhuma mudança no ID `<section id="console">` (`linha 6095`) nem nas traduções `hero.btn.console`.

## Risks / Trade-offs

- **[Regressão em testes de SEO existentes]** → Executar `test_organic_campaign_seo_geo.php`, `test_favicon_and_og_preview.php`, `test_revenue_engine_v4.php`, `test_agentkit_integration.php` e `test_e2e_full.php`.
- **[Quebra de JSON-LD por aspas ou tags]** → Sempre usar `json_encode` nativo com `JSON_HEX_TAG` se necessário (ou strings planas sem HTML) e validar `json_decode()` no teste automatizado.
- **[Diferença de contagem de bytes vs chars UTF-8]** → Medir sempre em caracteres UTF-8 (`preg_match_all('/./u', ...)`) no teste PHP para funcionar sem `mbstring`.

## Migration Plan

Mudanças estáticas/SSR em 7 arquivos PHP sem migração de banco/JSON. Publicar junto com o microajuste já pronto em `public_html/pass.php`, gerar zip via `scripts/package_deploy.ps1`, acompanhar CI + deploy e disparar novo Site Scan no Bing para confirmar queda de `1 Error / 13 Warnings` para `0 / 0`.
