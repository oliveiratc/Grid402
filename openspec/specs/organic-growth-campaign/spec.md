# organic-growth-campaign Specification

## Purpose
TBD - created by archiving change add-organic-traffic-campaign-and-seo-geo-hub. Update Purpose after archive.

## Requirements

### Requirement: Pacote Estratégico Mestre e Kit de Conteúdos da Campanha Orgânica (`docs/organic-campaign/`)
O repositório MUST disponibilizar `docs/organic-campaign/` com 6 documentos operacionais em português do Brasil (`SEO-STRATEGY.md`, `GEO-ANALYSIS.md`, `COMPETITOR-ANALYSIS.md`, `CONTENT-CALENDAR.md`, `GROWTH-LOOPS.md` e `CONTENT-KIT.md`), calibrados para 70% PT-BR / 30% EN, estágio inicial e operação solo de 5–10h/semana nos canais aprovados.

#### Scenario: Presença e completude dos 6 documentos estratégicos e do kit pronto
- **GIVEN** o operador acessando o diretório `docs/organic-campaign/` no repositório
- **WHEN** verifica os arquivos versionados da campanha orgânica
- **THEN** todos os 6 arquivos (`SEO-STRATEGY.md`, `GEO-ANALYSIS.md`, `COMPETITOR-ANALYSIS.md`, `CONTENT-CALENDAR.md`, `GROWTH-LOOPS.md` e `CONTENT-KIT.md`) SHALL existir e conter conteúdo completo em português do Brasil
- **AND** `CONTENT-CALENDAR.md` SHALL cobrir 12 semanas (90 dias) respeitando 5–10h/semana nos canais aprovados (Google/GEO, LinkedIn, X/Farcaster, Reddit, Dev.to/Hashnode e GitHub/Diretórios), sem incluir canal próprio no YouTube, TikTok, Instagram ou mídia paga
- **AND** `CONTENT-KIT.md` SHALL conter peças prontas para as 4 primeiras semanas (posts LinkedIn PT-BR, threads X/Farcaster, posts técnicos Reddit com regras anti-spam, artigos Dev.to/Hashnode com instrução de `canonical_url` para `/guias/...`, roteiros de demo de tela de 45s e checklist de diretórios)
- **AND** nenhum documento SHALL conter alegações falsas de QSA/CPF de sócios ou métricas fictícias de clientes.

### Requirement: Hub Editorial SSR Zero-DB (`/guias` e `/guias/<slug>`)
O sistema MUST disponibilizar o hub editorial 100% SSR em PHP Zero-DB (`public_html/guides.php` e `public_html/includes/guides_catalog.php`) roteado em `/guias` e `/guias/<slug>` via `.htaccess` e `router.php`, publicando 4 artigos pilar iniciais (3 PT-BR e 1 EN) otimizados para SEO e GEO.

#### Scenario: Acesso ao índice editorial `/guias`
- **GIVEN** um visitante ou crawler acessando `GET /guias`
- **WHEN** o servidor renderiza a página
- **THEN** SHALL retornar HTTP 200 com `<html lang="pt-BR">`, um único `<h1>`, `rel="canonical"` para `https://grid402.online/guias`, JSON-LD `CollectionPage` válido, links para os 4 artigos pilar (`/guias/como-consultar-cnpj-e-cgu-no-n8n`, `/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil`, `/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api` e `/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp`), atalhos para LPs/comparativos/ferramentas gratuitas e zero carregamento de fontes externas.

#### Scenario: Leitura de um guia pilar otimizado para SEO e GEO
- **GIVEN** um visitante ou crawler de IA acessando `GET /guias/como-consultar-cnpj-e-cgu-no-n8n` ou `GET /guias/how-ai-agents-pay-for-apis-with-x402-and-mcp`
- **WHEN** o servidor renderiza o artigo SSR
- **THEN** SHALL retornar HTTP 200 com `lang` correspondente (`pt-BR` ou `en`), `<title>` e `<meta name="description">` únicos, único `<h1>`, `rel="canonical"` absoluto, bloco de definição inicial, passagens citáveis autocontidas (134–167 palavras), tabela resumo, exemplos de código copiáveis, seção FAQ, metadados `datePublished`/`dateModified` e JSON-LD válido contendo `Article`, `BreadcrumbList` e `FAQPage`.

#### Scenario: Tratamento HTTP 404 amigável para guia inexistente
- **GIVEN** um visitante acessando `GET /guias/artigo-inexistente-xyz`
- **WHEN** o slug não existe em `guides_catalog.php`
- **THEN** o servidor SHALL retornar HTTP 404 com página HTML estilizada no padrão Grid402 e links de retorno para `/guias`, `/catalog` e `/`.

### Requirement: Loop Orgânico `/growth` e Linkagem Interna Cruzada
O sistema MUST disponibilizar `public_html/includes/organic_growth_banner.php` integrado em `seo_landing.php`, `guides.php` e nas 4 ferramentas web (`dossie_kyb.php`, `lote_cnpj.php`, `calculadora_anbima.php`, `verificador_email.php`), promovendo `/growth` (`+25`/`+100` créditos) e `/guias`, além de incluir `Guias` em `public_html/includes/nav.php`.

#### Scenario: Presença do loop `/growth` nas ferramentas gratuitas, LPs e guias
- **GIVEN** um visitante acessando `/dossie-kyb`, `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`, `/api-dossie-kyb` ou `/guias/como-consultar-cnpj-e-cgu-no-n8n`
- **WHEN** o HTML SSR é renderizado
- **THEN** a página SHALL conter link visível para `/growth` explicando a recompensa em créditos (`25` / `100`) e links internos contextuais para o hub `/guias` sem coletar PII nem injetar cookies de rastreamento.

#### Scenario: Link `Guias` disponível na navegação global responsiva
- **GIVEN** um visitante acessando páginas que utilizam `grid402_render_public_nav()`
- **WHEN** o cabeçalho de navegação é renderizado
- **THEN** SHALL incluir o item de menu apontando para `/guias` mantendo o comportamento responsivo mobile e a compatibilidade com os testes de navegação existentes.

### Requirement: Utilitário CLI Seguro de Ping IndexNow (`scripts/ping_indexnow.php`)
O repositório SHALL disponibilizar `scripts/ping_indexnow.php` lendo a chave IndexNow dinamicamente de `public_html/g402indexnow8453a9b2c7e1f4d60318.txt` (sem chaves hardcoded), extraindo as URLs de `public_html/sitemap.xml` e suportando `--dry-run`.

#### Scenario: Execução segura em modo `--dry-run`
- **GIVEN** o operador executando `php scripts/ping_indexnow.php --dry-run`
- **WHEN** o script processa `public_html/sitemap.xml` e o arquivo de chave IndexNow
- **THEN** SHALL encerrar com código 0 imprimindo JSON válido contendo `host: "grid402.online"`, `keyLocation` e `urlList` com as novas rotas `/guias`, LPs e comparativos, sem disparar requisições HTTP externas.
