# Spec Delta

## ADDED Requirements

### Requirement: Saneamento de Metadados SERP, Linkagem Interna e GEO nas LPs e Ferramentas
As páginas públicas auditadas em `seo_landing.php`, `guides_catalog.php`, `dossie_kyb.php`, `lote_cnpj.php`, `calculadora_anbima.php` e `verificador_email.php` SHALL manter `<title>` entre `50` e `60` caracteres (máximo `65` em casos de marca), `<meta name="description">` entre `140` e `160` caracteres, contagem atualizada de `36` APIs e link da Home (`/` ) apontando para `#console` sem gerar erro HTTP `4xx`.

#### Scenario: Home corrige link âncora do console sem erro 4xx
- **GIVEN** um crawler ou visitante carregando `GET /`
- **WHEN** o HTML SSR da seção hero é renderizado
- **THEN** o botão `Console & SDKs` SHALL apontar para `href="#console"` (correspondendo à seção `id="console"` na mesma página) e não para `/console`

#### Scenario: Os 13 titles sinalizados pelo Bing e as 15 meta descriptions atendem limites SERP
- **GIVEN** as 13 URLs sinalizadas em `Title too long` no Bing Site Scan mais `/api-sancoes-cgu` e `/api-dias-uteis-anbima`
- **WHEN** o HTML SSR de cada página é inspecionado
- **THEN** cada `<title>` SHALL possuir no máximo `60` caracteres (faixa alvo `50–60`) preservando a palavra-chave principal nos primeiros 30 caracteres
- **AND** cada `<meta name="description">` SHALL possuir entre `140` e `160` caracteres
- **AND** o guia `/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp` SHALL referenciar `36` APIs (e não `32`)

### Requirement: Dados Estruturados `BreadcrumbList`, Blocos Diretos GEO e Crosslinks por Idioma
Todas as LPs de `seo_landing.php` e as 4 ferramentas web (`dossie_kyb.php`, `lote_cnpj.php`, `calculadora_anbima.php`, `verificador_email.php`) SHALL emitir JSON-LD `BreadcrumbList` válido em bloco `<script type="application/ld+json">` separado. As 3 LPs PT-BR foco SHALL incluir bloco de resposta direta GEO (`40–60` palavras) e links contextuais no corpo, enquanto LPs em inglês SHALL exibir rótulos de crosslinks em inglês.

#### Scenario: BreadcrumbList JSON-LD válido em LPs e ferramentas gratuitas
- **GIVEN** uma requisição HTTP GET a qualquer LP de `seo_landing.php` ou a `/dossie-kyb`, `/lote-cnpj`, `/calculadora-dias-uteis-anbima` e `/verificador-email-b2b`
- **WHEN** os blocos `<script type="application/ld+json">` são parseados
- **THEN** SHALL existir um bloco separado contendo `"@type": "BreadcrumbList"` com itens ordenados (`position` 1..N) e URLs absolutas iniciando em `https://grid402.online/` sem tags HTML nos valores

#### Scenario: LPs PT-BR foco expõem resposta direta GEO e links contextuais para ferramentas e guias
- **GIVEN** um visitante ou crawler acessando `/api-dias-uteis-anbima`, `/api-cnpj` ou `/api-sancoes-cgu`
- **WHEN** o HTML SSR é renderizado
- **THEN** cada página SHALL conter bloco direto de resposta GEO em português (`40–60` palavras)
- **AND** `/api-dias-uteis-anbima` SHALL linkar contextualmente para `/calculadora-dias-uteis-anbima` e `/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api`
- **AND** `/api-cnpj` SHALL linkar para `/lote-cnpj`, `/dossie-kyb` e `/api-sancoes-cgu`
- **AND** `/api-sancoes-cgu` SHALL linkar para `/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil` e `/dossie-kyb`

#### Scenario: LPs em inglês exibem rótulos de crosslinks localizados em inglês
- **GIVEN** um visitante acessando `/url-to-markdown-api`, `/global-kyb-api`, `/zero-pii-email-verification-api` ou `/alternativa-firecrawl-url-markdown`
- **WHEN** o bloco `<nav class="crosslinks">` é renderizado
- **THEN** os rótulos visíveis dos links internos SHALL estar em inglês (sem termos em português como `Guias Técnicos`, `Alternativa CNPJ` ou `Dossiê 360º KYB`)
