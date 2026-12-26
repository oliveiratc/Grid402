# PRD — SEO PT-BR, GEO e Saneamento do Bing Site Scan (P1.3)

**Data:** 26/12/2026  
**Change OpenSpec:** `seo-ptbr-and-bing-cleanup`  
**Skills aplicadas:** `seo-meta-optimizer`, `seo-audit`, `seo-geo`, `seo-aeo-schema-generator`, `seo-aeo-internal-linking`, `grid402`, `openspec-propose`

---

## 1. Contexto e Problema

O **Bing Webmaster Tools → Site Scan (`Grid402 P0 Check`, 62 páginas rastreadas em 26/12/2026)** combinado com a auditoria local (`audit_p13.php`) e os dados do Google Search Console (`api-dias-uteis-anbima` como página #1 com `9` impressões em 7d) revelou 4 frentes concretas de melhoria:

1. **Erro HTTP `4xx` crítico no hero da Home:** `https://grid402.online/console` é o **único** erro `Http 400-499` do Site Scan de 62 páginas — causado por `<a href="/console">` em `public_html/index.php:5455`, quando a seção real está em `<section id="console">` (linha `6095`, âncora `#console`).
2. **Metadados longos em 15 URLs foco:**
   - **13 páginas** com `<title>` acima de 70 chars (`73–89` chars — *Warning: Title too long* no Bing).
   - **14 de 15 páginas** com `<meta name="description">` entre `174–286` chars (acima da faixa ideal `140–160` chars), além do número legado `"32 public-data and compliance APIs"` em `guides_catalog.php:295` (o catálogo real tem **36**).
3. **Ausência de `BreadcrumbList` e blocos diretos GEO:** todas as LPs de `seo_landing.php` e as 4 ferramentas gratuitas (`dossie_kyb.php`, `lote_cnpj.php`, `calculadora_anbima.php`, `verificador_email.php`) não emitem `BreadcrumbList` JSON-LD; e as 3 LPs PT-BR foco (`/api-dias-uteis-anbima`, `/api-cnpj`, `/api-sancoes-cgu`) ainda não trazem bloco direto de resposta citável (`40–60` palavras) otimizado para AI Overviews/GEO.
4. **Linkagem interna e coerência de idioma nos crosslinks:** as 3 LPs PT-BR não destacam links contextuais no corpo para suas ferramentas gratuitas e guias correspondentes (`api-dias-uteis-anbima` ↔ `/calculadora-dias-uteis-anbima` + guia ANBIMA; `api-cnpj` ↔ `/lote-cnpj` + `/dossie-kyb` + `/api-sancoes-cgu`; `api-sancoes-cgu` ↔ guia KYB), e as LPs em inglês exibem rótulos de crosslink em PT-BR.

*(Em paralelo, o microajuste local de `public_html/pass.php` — quebra de linha no endereço do contrato USDC em `390px` e tradução de `Active chain` / placeholder Web3 — já foi aplicado e validado e será publicado junto neste ciclo.)*

---

## 2. Objetivos e Critérios de Sucesso

1. **0 erros `4xx` no próximo Bing Site Scan:** `<a href="#console">` na Home aponta corretamente para `#console`.
2. **0 warnings de `Title too long` nas 13 URLs corrigidas:** todos os `<title>` das 15 páginas foco na faixa **`50–60` chars** (máx. `65` absoluto) e todas as `<meta name="description">` na faixa **`140–160` chars**, com `36` APIs em `guides_catalog.php`.
3. **Dados estruturados completos:** `BreadcrumbList` JSON-LD válido em `<script type="application/ld+json">` separado em todas as LPs de `seo_landing.php` e nas 4 ferramentas web, com URLs absolutas `https://grid402.online/...` e sem tags HTML nos valores.
4. **Citabilidade GEO e navegação interna mais forte:** bloco direto PT-BR (`40–60` palavras) e links contextuais no corpo das 3 LPs PT-BR foco, além de crosslinks traduzidos em EN nas LPs de idioma `en`.

---

## 3. Decisões Confirmadas (Grill-me)

| Decisão | Escolha Aprovada |
|---|---|
| Bing Site Scan (1 erro 4xx + 13 titles) | **Corrigir `href="/console"` → `href="#console"` + encurtar TODOS os 13 titles para `50–60` chars e ajustar meta descriptions das 15 páginas para `140–160` chars** |
| Schema JSON-LD e GEO | **`BreadcrumbList` em todas as LPs de `seo_landing.php` + nas 4 ferramentas gratuitas + blocos diretos GEO PT-BR (`40–60` palavras) nas 3 LPs foco** |
| Linkagem interna | **Links contextuais nas 3 LPs PT-BR (ANBIMA, CNPJ e Sanções CGU) + traduzir labels de crosslinks para EN nas LPs em inglês** |
| Commit do Item 1 (`public_html/pass.php`) | **Publicar junto no commit/deploy da P1.3** |

---

## 4. Escopo

### Dentro do escopo
- `public_html/index.php`: corrigir `href="/console"` → `href="#console"` (linha `5455`).
- `public_html/seo_landing.php`:
  - Encurtar `<title>` (`50–60` chars) e ajustar `<meta name="description">` (`140–160` chars) das LPs afetadas (`api-cnpj`, `api-sancoes-cgu`, `api-dias-uteis-anbima`, `alternativa-api-cnpj-sem-mensalidade`, `alternativa-firecrawl-url-markdown`, `url-to-markdown-api`, `zero-pii-email-verification-api`, `global-kyb-api`).
  - Emitir `<script type="application/ld+json">` separado com `BreadcrumbList` em todas as LPs (`Início` / `Home` → `Catálogo` / `Catalog` → página atual).
  - Adicionar bloco de resposta direta GEO PT-BR (`40–60` palavras) e links contextuais no corpo para `/api-dias-uteis-anbima`, `/api-cnpj` e `/api-sancoes-cgu`.
  - Traduzir labels do `<nav class="crosslinks">` para inglês quando `$isEn === true`.
- `public_html/includes/guides_catalog.php`: encurtar `<title>` (`50–60` chars) e `<meta name="description">` (`140–160` chars) dos 3 guias sinalizados (`como-fazer-kyb-de-fornecedores-e-clientes-no-brasil`, `como-calcular-dias-uteis-anbima-e-boletos-via-api`, `how-ai-agents-pay-for-apis-with-x402-and-mcp`) e atualizar `32` → `36` APIs na descrição EN.
- `public_html/dossie_kyb.php`, `public_html/lote_cnpj.php`, `public_html/calculadora_anbima.php`, `public_html/verificador_email.php`: encurtar `<title>` (`50–60` chars), ajustar `<meta name="description">` (`140–160` chars) e adicionar bloco `<script type="application/ld+json">` separado com `BreadcrumbList`.
- Novo teste automatizado `tests/test_seo_ptbr_and_bing_cleanup.php` validando `href="#console"`, faixas de `<title>`/`<meta description>`, ausência de `32 public-data`, validade JSON-LD `BreadcrumbList`, blocos GEO, links contextuais PT-BR e crosslinks EN.
- Incluir no deploy a microcorreção já pronta em `public_html/pass.php`.

### Fora do escopo
- Criação de novas landing pages ou novos artigos de blog (P2).
- Alteração de preços, APIs REST, checkout ou `sitemap.xml` (já limpo com 39 HTML URLs na P0).
- Mudança no limite de saldo baixo de `public_html/index.php:109` (registrado apenas como observação separada).
- Alteração no rodapé legal ou Google Fonts (zero fontes externas preservado).

---

## 5. Riscos e Mitigações

- **Quebra de testes orgânicos/SEO existentes (`test_organic_campaign_seo_geo.php`, `test_favicon_and_og_preview.php`, `test_revenue_engine_v4.php`):** manter `<h1>`, URLs canônicas, `lang`, `og:image`, links `/growth` e `FAQPage` intactos, validando toda a suíte após edição.
- **Títulos curtos demais perderem palavra-chave principal:** manter a keyword primária nos primeiros 30 caracteres (regra `seo-meta-optimizer`) e medir comprimento exato via PHP UTF-8 (`preg_match_all('/./u', ...)`, sem depender de `mbstring`).
- **Caracteres `&` proibidos em docs/manifestos:** não alterar `README.md`, `mcp/README.md`, `integrations/agentkit/README.md` ou `smithery.yaml`.
