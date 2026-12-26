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

### Requirement: Fila Estruturada de 12 Semanas e Estado Idempotente (`automation/organic/`)
O repositório MUST manter `automation/organic/queue.json` com 12 semanas de publicações estruturadas (LinkedIn, X, Farcaster, Dev.to, Hashnode e lembretes seguros Reddit) e `automation/organic/state.json` registrando o histórico por `id` para impedir reenvio de itens já publicados ou despachados.

#### Scenario: Integridade da fila de 12 semanas e bloqueio de duplicidade
- **GIVEN** o motor lendo `automation/organic/queue.json` e `automation/organic/state.json`
- **WHEN** a fila é validada e executada duas vezes para a mesma data
- **THEN** `queue.json` SHALL cobrir todas as 12 semanas (`week` 1 a 12) com IDs únicos e todos os itens `devto`/`hashnode` contendo `canonical_url` sob `https://grid402.online/`
- **AND** itens já marcados como `published` ou `dispatched_telegram` em `state.json` SHALL NOT ser reenviados na segunda execução.

### Requirement: Motor Publicador Modular Multi-Canal com Modo Seguro Reddit e Alertas Telegram
O sistema MUST prover `automation/organic/publish.mjs` e adaptadores Node.js ESM zero-dependências para LinkedIn, X API v2 (OAuth 1.0a + threads), Farcaster Neynar (threads), Dev.to, Hashnode e Reddit-safe (envio no Telegram), com suporte a `--dry-run`, graceful skip quando secret faltar e alerta Telegram em HTTP `401/403`.

#### Scenario: Publicação bem-sucedida em todos os canais oficiais e envio seguro do Reddit
- **GIVEN** itens vencidos na fila para `linkedin`, `x` (thread), `farcaster` (thread), `devto`, `hashnode` e `reddit` com credenciais configuradas
- **WHEN** `node automation/organic/publish.mjs` é executado
- **THEN** cada canal oficial SHALL chamar sua API com os cabeçalhos/assinaturas esperados (incluindo OAuth 1.0a no X, encadeamento de threads no X/Farcaster e `canonical_url` no Dev.to/Hashnode) e gravar `published` em `state.json`
- **AND** o item `reddit` SHALL ser entregue como rascunho pronto no Telegram com link do subreddit (sem postar via bot no Reddit) e gravar `dispatched_telegram` em `state.json`.

#### Scenario: Degradação graciosa sem secret e alerta de token expirado (401/403)
- **GIVEN** um canal sem secret configurado e outro canal cuja API retorna HTTP `401` ou `403`
- **WHEN** `node automation/organic/publish.mjs` é executado
- **THEN** o canal sem secret SHALL registrar `skipped_missing_secret` sem interromper os demais canais
- **AND** o canal com `401/403` SHALL registrar `auth_error` (permitindo retentativa futura) e incluir alerta explícito de renovação de token no boletim do Telegram.

### Requirement: Workflows GitHub Actions Endurecidos para Publicação Diária e Saúde SEO/GEO
O repositório MUST conter `.github/workflows/organic-autopilot.yml` (`17 12 * * 1-5`, commit de `state.json` com `[skip ci]`) e `.github/workflows/organic-seo-health.yml` (ping IndexNow pós-deploy em caminhos SEO + auditoria semanal `23 11 * * 1` via `automation/organic/seo_health.mjs` com boletim Telegram), ambos em `ubuntu-24.04` com `timeout-minutes` e `concurrency` seguros.

#### Scenario: Auditoria SEO/GEO valida produção e reporta no Telegram
- **GIVEN** `automation/organic/seo_health.mjs` apontado para o servidor do site
- **WHEN** executa a verificação completa de saúde SEO/GEO
- **THEN** SHALL verificar HTTP 200 nas rotas principais (`/guias`, LPs e comparativos), XML válido em `/sitemap.xml`, `Allow: /guias` em `/robots.txt` e ausência absoluta de `&` em `/llms.txt`, enviando o resumo estruturado ao Telegram.

#### Scenario: Workflows configurados com hardening e crons validados
- **GIVEN** os arquivos `.github/workflows/organic-autopilot.yml`, `organic-seo-health.yml` e `organic-queue-refill.yml`
- **WHEN** inspecionados
- **THEN** todos SHALL usar `runs-on: ubuntu-24.04`, `timeout-minutes`, `permissions` explícitos, `concurrency` com `cancel-in-progress: false` e expressões `cron` livres de picos à meia-noite (`0 0`).

### Requirement: Auto-Renovação da Fila via Gemini API com Guardrails e Pull Request Automático
O sistema MUST prover `automation/organic/refill_queue.mjs`, `automation/organic/lib/guardrails.mjs` e `.github/workflows/organic-queue-refill.yml` (`37 13 * * 0`) para gerar um novo lote de 4 semanas via Gemini API quando restarem menos de 4 itens pendentes, validando cada item com guardrails anti-alucinação e abrindo Pull Request automático.

#### Scenario: Geração de lote com guardrails bloqueia violações e aceita lote válido
- **GIVEN** uma fila com menos de 4 itens pendentes e resposta da Gemini API
- **WHEN** `refill_queue.mjs` valida o lote retornado por `lib/guardrails.mjs`
- **THEN** lotes contendo promessas de QSA/CPF de sócios, domínios legados (`grid402.com.br`), preços legados (`0.0005`) ou `devto`/`hashnode` sem `canonical_url` SHALL ser rejeitados com erro explícito
- **AND** lotes válidos SHALL ser anexados a `queue.json` com IDs únicos sem sobrescrever itens existentes, prontos para abertura de Pull Request automático.

### Requirement: Guia Operacional de Secrets e Suíte de Testes Automatizados Offline
O repositório MUST documentar todas as variáveis de automação em `.env.example` e `docs/organic-campaign/AUTOPILOT-SETUP.md` (sem credenciais reais) e prover `tests/test_organic_autopilot.mjs` testando todos os adaptadores, guardrails, `seo_health.mjs` e `refill_queue.mjs` via servidores HTTP mock locais.

#### Scenario: Execução completa da suíte offline de testes do Autopilot
- **GIVEN** o ambiente local com Node.js 20+ sem acesso a APIs externas de redes sociais
- **WHEN** o operador executa `node tests/test_organic_autopilot.mjs`
- **THEN** todos os testes de adaptadores, threads, `canonical_url`, graceful skip, alerta `401/403`, idempotência, `seo_health.mjs`, guardrails/refill e workflows YAML SHALL passar com código de saída `0`.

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

### Requirement: Guias Canônicos de `x402-guard`, `402guard-sdk` e Endpoints de Maior Margem (`/guias`)
O hub editorial `/guias` SHALL publicar 3 novos guias técnicos SSR (totalizando 7 guias: 4 PT-BR e 3 EN), com metadados SERP otimizados, passagens citáveis para LLMs e 5 FAQs autocontidas por artigo, além de indexação em `sitemap.xml` e `llms.txt`.

#### Scenario: Os 3 novos guias renderizam com estrutura SEO, AEO e GEO completa
- **GIVEN** um visitante ou crawler acessando `/guias/x402-pre-payment-security-guard-for-ai-agents`, `/guias/como-proteger-agentes-ia-com-x402-guard` ou `/guias/ai-agent-token-safety-ofac-and-kyb-api-guide`
- **WHEN** o HTML SSR é renderizado
- **THEN** o servidor SHALL retornar HTTP 200 com `lang` adequado (`en` ou `pt-BR`), `<title>` entre `50` e `60` caracteres, `<meta name="description">` entre `140` e `160` caracteres, único `<h1>`, `rel="canonical"` absoluto, bloco de resposta direta inicial, ao menos uma passagem citável autocontida (`134–167` palavras), tabela comparativa, exemplos de código copiáveis, `5` FAQs com respostas de até `50` palavras e JSON-LD (`Article`, `BreadcrumbList` e `FAQPage`)
- **AND** os guias EN SHALL incluir CTA para `/pass?lang=en&tier=starter_usd` (`$5.00 USD`) e o guia PT-BR SHALL incluir CTA para `/pass?tier=starter&method=pix` (`R$ 12,00`).

#### Scenario: Descoberta e paridade de contagens em `sitemap.xml`, `llms.txt` e guias existentes
- **GIVEN** os arquivos `public_html/sitemap.xml`, `public_html/llms.txt` e `public_html/includes/guides_catalog.php`
- **WHEN** são inspecionados após a mudança
- **THEN** `sitemap.xml` SHALL ser XML válido contendo as 3 novas URLs de `/guias/` (`42` URLs HTML)
- **AND** `llms.txt` SHALL listar os 3 novos guias sem nenhuma ocorrência do caractere literal `&`
- **AND** `guides_catalog.php` SHALL referenciar `36` APIs (removendo menção obsoleta a `35` serviços em `how-ai-agents-pay-for-apis-with-x402-and-mcp`).

### Requirement: Rótulo de Método HTTP Preciso nos Cards da Home
A seção de catálogo da Home (`public_html/index.php`) MUST exibir o método HTTP real de cada serviço listado (`POST` para `x402-guard`, `batch` e `email-verify`, `GET/POST` para `verify` e `GET` para os demais), evitando induzir desenvolvedores ao erro.

#### Scenario: Home exibe `POST` para endpoints que exigem corpo JSON
- **GIVEN** um visitante ou crawler carregando `GET /`
- **WHEN** o HTML SSR dos cards de serviço é renderizado
- **THEN** o card `data-service-card="x402-guard"` SHALL exibir `POST /api/v1/x402-guard`
- **AND** os cards `batch` e `email-verify` SHALL exibir `POST /api/v1/batch` e `POST /api/v1/email-verify`
- **AND** os serviços exclusivamente `GET` SHALL continuar exibindo `GET /api/v1/...`.

### Requirement: Kit de Lançamento Coordenado Onda 2 e Diretórios (`X402-GUARD-LAUNCH-KIT.md`)
O repositório MUST disponibilizar `docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md` consolidando peças prontas bilíngues (EN + PT-BR) distintas das já publicadas em `2026-12-25`, sem métricas fabricadas, sem automação de spam e cobrindo canais manuais e diretórios externos.

#### Scenario: Completude do kit de lançamento EN e PT-BR e do kit de diretórios
- **GIVEN** o operador abrindo `docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md`
- **WHEN** revisa as seções da Onda 2
- **THEN** o arquivo SHALL conter rascunhos prontos para `Show HN`, `TabNews`, `LinkedIn` (onda 2 com fórmulas de gancho), `X` e `Farcaster` manuais, `Reddit` técnico (com nota anti-spam), `Hashnode` com `canonical_url` para os novos `/guias/`, templates de PR para Awesome Lists, outreach curto para newsletters/podcasts, roteiro de demo de 45 segundos e **Directory Update Kit** cobrindo os 13 backlink domains do Bing mais diretórios MCP/x402
- **AND** o documento SHALL NOT conter alegações de QSA/CPF, métricas inventadas, domínios legados ou carteira diferente de `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`.

### Requirement: Atualização e Enfileiramento Seguro da Onda 2 em `automation/organic/queue.json`
Os itens pendentes (não terminais) de `automation/organic/queue.json` MUST refletir `36` APIs e `38` ferramentas MCP, e os novos itens da Onda 2 SHALL ser enfileirados apenas nos canais operacionais (`linkedin`, `hashnode`, `farcaster`, `reddit`), preservando itens já publicados ou despachados.

#### Scenario: Paridade de contagens e ausência de novos itens `x` automáticos
- **GIVEN** `automation/organic/queue.json` e `automation/organic/state.json`
- **WHEN** a fila é validada por `automation/organic/lib/guardrails.mjs`
- **THEN** 100% dos itens SHALL passar na validação dos guardrails sem erros
- **AND** nenhum item previamente marcado como `published` ou `dispatched_telegram` em `state.json` SHALL ter seu texto ou `id` alterado
- **AND** os itens pendentes antigos SHALL NOT conter contagens obsoletas (`32`/`34`/`35`/`37`)
- **AND** os novos itens da Onda 2 SHALL usar apenas canais `linkedin`, `hashnode`, `farcaster` e `reddit` (nenhum item novo de canal `x` enquanto a API estiver indisponível) com `canonical_url` apontando para os novos `/guias/` quando aplicável.
