# Spec Delta

## ADDED Requirements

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
