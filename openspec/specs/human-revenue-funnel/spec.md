# human-revenue-funnel Specification

## Purpose

Maximizar a aquisição orgânica e a conversão de compradores humanos e empresas no Brasil (Pix R$ 12+) por meio do gerador web self-service de Dossiê 360º KYB em PDF, páginas SEO SSR em PT-BR, melhorias de conversão no Hero da home e pacotes operacionais de distribuição paga e prospecção B2B.

## Requirements

### Requirement: Gerador Web Self-Service de Dossiê 360º KYB com PDF (`/dossie-kyb`)
O sistema MUST disponibilizar `GET /dossie-kyb` em PT-BR (SSR) na navbar global, oferecendo amostra real completa, checkout Pix inline (**Micro R$ 4,90** e **Starter R$ 12,00**), persistência unificada de Session Pass, botão principal para download binário `.pdf` via `POST /api/v1/dossier/pdf` e fallback `window.print()`.

#### Scenario: Renderização SSR da página /dossie-kyb em português
- **GIVEN** um visitante acessando `GET /dossie-kyb`
- **WHEN** o servidor responde
- **THEN** retorna HTTP 200 com `<html lang="pt-BR">`, um único `<h1>`, formulário acessível de CNPJ, acesso à amostra real, checkout Pix inline (Micro R$ 4,90 e Starter R$ 12), botão principal de download `.pdf` via `/api/v1/dossier/pdf` e botão fallback `@media print`

#### Scenario: Abertura da amostra real não exibe texto placeholder
- **GIVEN** um visitante sem Session Pass na página `/dossie-kyb`
- **WHEN** aciona a visualização da amostra real de Dossiê 360º KYB
- **THEN** a interface renderiza todos os blocos do relatório completo para o CNPJ exemplo e habilita o download `.pdf` demonstrativo (além da impressão fallback)

#### Scenario: Renderização do QR Code Pix respeita data.qr_mime
- **GIVEN** o endpoint `POST /api/v1/pass/mp-pix` retornando `qr_mime: "image/svg+xml"` e `qr_code_base64`
- **WHEN** `/dossie-kyb` exibe o QR Code gerado
- **THEN** o atributo `src` da imagem SHALL usar `data:image/svg+xml;base64,...` (e `data:image/png;base64,...` quando `qr_mime` for `image/png` ou ausente)

#### Scenario: Consulta direta usando Session Pass existente
- **GIVEN** um usuário na página `/dossie-kyb` com um token `pass_g402_...` válido
- **WHEN** envia o CNPJ com seu token
- **THEN** a interface consulta `GET /api/v1/dossier?cnpj=...`, exibe o veredito (`APPROVED`/`FLAGGED`/`REJECTED`), o score 0–100, os blocos cadastrais e habilita o download `.pdf` oficial autenticado por `_oracle_proof`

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

### Requirement: CTA de Pix no Hero da Home e Auto-Detecção de Idioma PT-BR
A página inicial (`/`) SHALL manter seu HTML SSR em inglês (preservando SEO global e compatibilidade de testes), adicionar botão direto de compra via Pix (`R$ 12 = 400 créditos`) e atalho para `/dossie-kyb` no Hero, e auto-detectar visitantes de idioma `pt*` no navegador via `assets/js/i18n.js` quando nenhuma preferência prévia estiver salva.

#### Scenario: Presença do CTA Pix no Hero da Home
- **GIVEN** um visitante acessando `GET /`
- **WHEN** o HTML SSR da landing page é renderizado
- **THEN** o Hero contém link direto para `/pass?tier=starter&method=pix` e link para `/dossie-kyb`

### Requirement: Pacotes Operacionais de Distribuição Paga e Prospecção B2B (`docs/revenue/`)
O repositório MUST conter a documentação pronta para execução comercial da Onda 2 em `docs/revenue/`, cobrindo `rapidapi-pack.md`, `n8n-creator-submission.md`, `b2b-outbound-playbook.md` e `directory-checklist.md`, garantindo em `b2b-outbound-playbook.md` conformidade com LGPD (LIA, opt-out obrigatório e vedação de coleta abusiva) e ePrivacy / WhatsApp não solicitado.

#### Scenario: Disponibilidade dos pacotes comerciais em docs/revenue/
- **GIVEN** o operador iniciando a Onda 2 de tração comercial
- **WHEN** verifica o diretório `docs/revenue/`
- **THEN** os 4 arquivos (`rapidapi-pack.md`, `n8n-creator-submission.md`, `b2b-outbound-playbook.md` e `directory-checklist.md`) existem e contêm instruções completas, preços coerentes (`R$ 12 / R$ 29 / R$ 115` e `0.0050–0.0500 USDC`) e scripts prontos para uso
- **AND** `b2b-outbound-playbook.md` SHALL conter seção explícita de conformidade LGPD/ePrivacy exigindo base legal de Legítimo Interesse (LIA), identificação do remetente, instrução funcional de opt-out e proibição de scraping abusivo ou spam via WhatsApp/e-mail em massa.

### Requirement: Cópia Única de Endereço e Retry Resiliente no Top-Up Web3 da Home
Em `public_html/index.php`, o fluxo de Top-Up Web3 MUST não duplicar `copyOracleAddress()` nem o ID `btn-copy-oracle`, MUST executar ao menos 5 retries com backoff em `startWeb3Topup()` contra `/api/v1/pass-emitir`, e MUST preservar o link do `txHash` visível e preenchido em `#manual-pass-tx-input` em caso de falha ou timeout.

#### Scenario: Ausência de duplicidade de função copyOracleAddress e ID btn-copy-oracle
- **GIVEN** o HTML e script renderizados de `GET /`
- **WHEN** o documento é inspecionado
- **THEN** SHALL existir exatamente uma definição de `copyOracleAddress` e nenhum ID `btn-copy-oracle` duplicado no DOM

#### Scenario: Falha após envio de transação Web3 preserva txHash e executa retries
- **GIVEN** `startWeb3Topup()` em `public_html/index.php`
- **WHEN** a transação retorna um `txHash` e `/api/v1/pass-emitir` responde pendente nas primeiras tentativas
- **THEN** o cliente realiza pelo menos 5 tentativas com espera incremental e, se ainda falhar, mantém o `txHash` exibido com link do explorer e preenchido em `#manual-pass-tx-input`

### Requirement: Persistência Unificada de Session Pass Entre Páginas
As páginas Home, `/pass`, `/dossie-kyb` e `/payment-dashboard` MUST compartilhar a chave canônica `grid402_active_pass_token` em `localStorage` e o cookie `g402_pass_token` (`path=/; SameSite=Lax`), mantendo leitura fallback das chaves legadas e carregamento automático em `/payment-dashboard` quando `?token=` não for informado.

#### Scenario: Token emitido no `/pass` é reconhecido automaticamente nas demais páginas
- **GIVEN** um Session Pass `pass_g402_...` recém-emitido via Pix, Promo ou Web3 em `/pass` ou na Home
- **WHEN** o usuário navega para `/dossie-kyb`, `/` (Playground) ou `/payment-dashboard` sem query string
- **THEN** todas essas páginas recuperam automaticamente o mesmo token `pass_g402_...` da persistência unificada (`grid402_active_pass_token` / cookie `g402_pass_token`)

### Requirement: Conversão de Bloqueios HTTP 429 e Desafios 402 com Cupom `MCPTRY50` em Inglês
Ao atingir o limite Sandbox (HTTP `429`), as respostas JSON M2M (`index.php`, `x402.php`) MUST orientar canais pagos (`x402`, `/pass`, RapidAPI USD) omitindo Solana com flag desligada e **MUST NOT** anunciar `promo-claim` ou créditos grátis; na UI humana da Home, o botão inline `MCPTRY50` SHALL aparecer apenas enquanto a campanha estiver ativa.

#### Scenario: Resposta HTTP 429 promove MCPTRY50 em inglês e opções de upgrade válidas
- **GIVEN** um IP que excedeu a cota diária de 3 consultas em `X-Payment: demo`
- **WHEN** envia nova requisição `GET /api/v1/forex` com `X-Payment: demo`
- **THEN** o servidor retorna HTTP `429` com JSON em inglês contendo `required_raw_units`, `required_usdc`, `accepts[]`, `upgrade_to_production.rapidapi_credit_card_usd` e `supported_chains` sem `solana` quando a flag estiver desligada
- **AND** a resposta JSON M2M SHALL NOT anunciar `MCPTRY50` nem `/api/v1/pass/promo-claim` para evitar abuso programático por bots

#### Scenario: Botão de cupom MCPTRY50 no card 429 da Home respeita vigência da campanha
- **GIVEN** o HTML SSR da Home (`/`) renderizado com a campanha `MCPTRY50` ativa vs. expirada ou esgotada
- **WHEN** o card `#playground-rate-limit-card` é inspecionado
- **THEN** o botão de resgate inline de `MCPTRY50` SHALL estar presente somente quando `grid402_promo_get_status('MCPTRY50')['is_active'] === true`
- **AND** quando expirada ou esgotada, o card SHALL ocultar o botão de cupom mantendo Pix inline, Session Pass e Cartão USD

### Requirement: Checkout Pix Inline e Reexecução Automática no Card HTTP 429 do Playground
Ao atingir HTTP `429` no Playground da Home (`/`), o card `#playground-rate-limit-card` MUST oferecer checkout **Pix inline** (`Micro R$ 4,90` e `Starter R$ 12,00`), gerar QR Code + Copia e Cola com polling automático, salvar o token aprovado na persistência unificada e reexecutar a consulta automaticamente.

#### Scenario: Card 429 da Home renderiza controles Pix inline sem sair da página
- **GIVEN** um visitante acessando `GET /`
- **WHEN** a página inicial é renderizada
- **THEN** `#playground-rate-limit-card` SHALL conter controles inline para escolher pacote `micro` (`R$ 4,90`) ou `starter` (`R$ 12,00`), e-mail para recibo, geração de QR Code via `POST /api/v1/pass/mp-pix` (`qr_mime`), polling em `/api/v1/pass/mp-status` e chamada automática a `runPlayground()` após aprovação

### Requirement: Geração Binária de PDF 1.4 do Dossiê KYB Autenticada por `_oracle_proof` (`POST /api/v1/dossier/pdf`)
O gateway MUST expor `POST /api/v1/dossier/pdf` sobre gerador **PDF 1.4 nativo em PHP puro** (`public_html/services/dossier_pdf.php`, sem dependências externas), validando `_oracle_proof` com `grid402_verify_oracle_proof()` antes de devolver download `%PDF-1.4` com QR Code vetorial, imprimindo exatamente as bases auditadas reais (`CGU CEIS e CNEP`, sem Acordos de Leniência), o rótulo determinístico e a identificação legal do operador via `.env`.

#### Scenario: Download de PDF válido para Dossiê autenticado por _oracle_proof sem gravar em disco
- **GIVEN** um payload de Dossiê 360º KYB assinado por `grid402_sign_data()` com `_oracle_proof` íntegro
- **WHEN** é enviado via `POST /api/v1/dossier/pdf`
- **THEN** o servidor retorna HTTP `200` com `Content-Type: application/pdf`, `Content-Disposition: attachment` e corpo iniciando com `%PDF-1.4` e terminando com `%%EOF`
- **AND** o PDF inclui cabeçalho Grid402, Classificação Determinística de Regras, score, blocos completos, QR Code vetorial, identificação legal parametrizada e indicação fidedigna `CGU CEIS e CNEP` (sem citar `Acordos de Leniencia`), sem gravar arquivo temporário de dossiê em `private_data/`.

#### Scenario: Rejeição de payload adulterado ou sem assinatura válida do oráculo
- **GIVEN** um payload enviado para `POST /api/v1/dossier/pdf` sem `_oracle_proof` ou com `verdict.score` ou `cnpj` adulterados
- **WHEN** o servidor valida a prova criptográfica
- **THEN** SHALL recusar com HTTP `403` (`InvalidOracleProof`) e SHALL NOT retornar arquivo `application/pdf`.

#### Scenario: Geração de PDF para amostra ilustrativa recebe marcação obrigatória de amostra
- **GIVEN** a requisição `POST /api/v1/dossier/pdf` com o CNPJ de demonstração oficial e indicador de amostra ilustrativa
- **WHEN** o servidor gera o PDF
- **THEN** retorna HTTP `200` com `%PDF-1.4` válido exibindo a marcação `AMOSTRA ILUSTRATIVA` no documento.

### Requirement: Ferramenta Isca SEO — Calculadora Gratuita de Dias Úteis ANBIMA (/calculadora-dias-uteis-anbima)
O sistema SHALL disponibilizar `GET /calculadora-dias-uteis-anbima` (`public_html/calculadora_anbima.php`) 100% SSR em PT-BR integrada a `GET /api/v1/tools/anbima-calc` (reutilizando `services/workdays.php` e `services/holidays.php`, determinística e sem cobrança), com contagem entre datas, projeção `D+N`/`D-N`, feriados bancários e CTA para o **`finance_pack` (`R$ 29,90`)** e `/api-dias-uteis-anbima`.

#### Scenario: Renderização SSR PT-BR e SEO da calculadora ANBIMA
- **GIVEN** um visitante ou crawler acessando `GET /calculadora-dias-uteis-anbima`
- **WHEN** o servidor processa a requisição
- **THEN** retorna HTTP 200 com `<html lang="pt-BR">`, um único `<h1>`, `meta description` exclusiva, canonical, bloco `application/ld+json` (`WebApplication`), formulário acessível para cálculo de intervalo e `D+N`, e link direto para `/pass?tier=finance_pack&method=pix` e `/api-dias-uteis-anbima`

#### Scenario: Endpoint público /api/v1/tools/anbima-calc calcula intervalo e D+N corretamente
- **GIVEN** uma requisição `GET /api/v1/tools/anbima-calc?start_date=2026-12-23&days=5` (ou com `end_date`)
- **WHEN** o endpoint processa o cálculo usando a convenção ANBIMA/Febraban
- **THEN** retorna HTTP 200 JSON determinístico com `workdays`, `target_date` e `holidays_in_range` sem exigir `X-Payment`
- **AND** para datas inválidas retorna HTTP 400 explícito

---

### Requirement: Ferramenta Isca SEO — Verificador Gratuito de E-mail B2B (/verificador-email-b2b)
O sistema SHALL disponibilizar `GET /verificador-email-b2b` (`public_html/verificador_email.php`) 100% SSR em PT-BR integrada a `POST /api/v1/tools/email-check` (`services/email_verify.php` Zero-PII, sem gravar e-mail em disco/logs), com rate-limit dedicado de **5 consultas/dia por IP HMAC** em `tools_rate_limit.json` retornando `quota_remaining_today` e HTTP `429` com CTA Pix/Session Pass.

#### Scenario: Renderização SSR PT-BR e SEO do verificador de e-mail B2B
- **GIVEN** um visitante ou crawler acessando `GET /verificador-email-b2b`
- **WHEN** o servidor processa a requisição
- **THEN** retorna HTTP 200 com `<html lang="pt-BR">`, um único `<h1>`, `meta description` exclusiva, canonical, bloco `application/ld+json` (`WebApplication`), formulário acessível e links para `/pass?tier=starter&method=pix` e `/zero-pii-email-verification-api`

#### Scenario: Verificação gratuita válida retorna auditoria Zero-PII e respeita cota de 5/dia
- **GIVEN** um IP dentro da cota gratuita diária (`< 5` usos hoje)
- **WHEN** envia `POST /api/v1/tools/email-check` com `{"email":"contato@empresa.com.br"}`
- **THEN** retorna HTTP 200 com `verdict`, `deliverability_score`, `has_mx`, `has_spf`, `has_dmarc`, `disposable` e `quota_remaining_today`
- **AND** o endereço de e-mail completo SHALL NOT ser gravado em `tools_rate_limit.json` nem em `requests.jsonl`

#### Scenario: Sexta requisição no mesmo dia retorna HTTP 429 com CTA de conversão
- **GIVEN** um IP que já consumiu 5 verificações válidas no dia UTC corrente em `POST /api/v1/tools/email-check`
- **WHEN** envia uma 6ª requisição válida no mesmo dia
- **THEN** o servidor retorna HTTP 429 com `quota_remaining_today: 0` e URLs de upgrade para `/pass?tier=starter&method=pix` e `/zero-pii-email-verification-api`

#### Scenario: E-mail sintaticamente inválido retorna HTTP 400 sem consumir cota
- **GIVEN** um IP com `5` consultas restantes no dia
- **WHEN** envia `POST /api/v1/tools/email-check` com `{"email":"invalido"}`
- **THEN** retorna HTTP 400 e não decrementa a cota diária do IP

---

### Requirement: Higiene de Conversão no /pass, Navegação, Sitemap e Eventos Umami
A página `/pass` SHALL exibir seletor de recarga (`?topup=`), seção de **Assinatura Mensal BRL**, banner Pix sem instrução de e-mail obrigatório, aceite clickwrap e link atualizado para `"31 APIs"`. As rotas `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`, `/cookies` e `/dpa` MUST constar em `.htaccess`, `router.php`, `tests/router.php` e `sitemap.xml`, e os eventos `umami.track` SHALL NOT enviar `cnpj` ou `order_id`.

#### Scenario: /pass exibe copy atualizada, seletor de recarga e assinaturas mensais
- **GIVEN** um visitante acessando `GET /pass` ou `GET /dossie-kyb`
- **WHEN** o HTML SSR e scripts inline são renderizados
- **THEN** `/pass` contém referência atualizada para `31 APIs`, não instrui preenchimento obrigatório de e-mail no banner Pix, exibe opções de recarga no token existente e cards de assinatura mensal (`R$ 29/mês` e `R$ 99/mês`)
- **AND** nenhum evento `umami.track` em `pass.php` ou `dossie_kyb.php` SHALL enviar `cnpj` ou `order_id` para o Umami Cloud.

#### Scenario: Sitemap e roteadores cobrem todas as novas páginas e ferramentas
- **GIVEN** `public_html/sitemap.xml`, `public_html/.htaccess`, `public_html/router.php` e `tests/router.php`
- **WHEN** inspecionados ou requisitados
- **THEN** listam e roteiam `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`, `/cookies` e `/dpa` com HTTP 200
- **AND** `public_html/includes/nav.php` inclui link acessível para `/lote-cnpj` e os rodapés legais exibem links para `/terms`, `/privacy`, `/cookies`, `/dpa` e `/trust`.

### Requirement: CTA de Assinatura Mensal nos Funis Web B2B
As páginas `public_html/dossie_kyb.php` e `public_html/lote_cnpj.php` MUST exibir um bloco contextual destacando os planos de assinatura mensal (`Pro Mensal R$ 29/mês` e `Fleet Mensal R$ 99/mês`) com link direto para `/pass#monthly-subscriptions`.

#### Scenario: Visitante acessa /dossie-kyb ou /lote-cnpj
- GIVEN um usuário acessando `/dossie-kyb` ou `/lote-cnpj`
- WHEN a página é renderizada
- THEN o HTML MUST conter o CTA de assinatura mensal com menção a `R$ 29` / `R$ 99` e link apontando para `/pass#monthly-subscriptions`

### Requirement: Checkout Cartão USD Nativo via Stripe
O sistema MUST disponibilizar `public_html/services/stripe.php` e as rotas `/api/v1/pass/stripe-checkout`, `/api/v1/pass/stripe-webhook` e `/api/v1/pass/stripe-session-status` para vender Session Passes em USD (`starter_usd` \$5 / 1.000 cr com top-up compatível, `pro_monthly_usd` \$15/mês / 3.500 cr e `fleet_monthly_usd` \$49/mês / 15.000 cr), retornando HTTP `503` fail-safe quando a chave Stripe estiver ausente.

#### Scenario: Criação de checkout Stripe USD e bloqueio de top-up incompatível
- GIVEN `GRID402_STRIPE_SECRET_KEY` configurada e transport Stripe mockado
- WHEN o cliente chama `POST /api/v1/pass/stripe-checkout` com `tier: "starter_usd"` (ou `pro_monthly_usd` / `fleet_monthly_usd`)
- THEN o sistema MUST criar sessão Stripe em `usd` com `statement_descriptor` `GRID402`, registrar ordem `pending` em `stripe_orders.json` e retornar `checkout_url`
- AND se `topup_pass_token` apontar para pass com `locked_limits = true`, o sistema MUST rejeitar com HTTP `400`

#### Scenario: Modo fail-safe sem chave Stripe configurada
- GIVEN `GRID402_STRIPE_SECRET_KEY` vazia no ambiente
- WHEN o cliente chama `POST /api/v1/pass/stripe-checkout`
- THEN o sistema MUST retornar HTTP `503` claro sem erro fatal PHP

### Requirement: Validação HMAC, Idempotência e E-mail Bilíngue no Webhook Stripe
O webhook `POST /api/v1/pass/stripe-webhook` MUST validar `Stripe-Signature` (HMAC-SHA256 com tolerância de 300s e `hash_equals`), processar eventos de forma idempotente em `stripe_orders.json` / `stripe_subscriptions.json` e disparar e-mail em inglês (`lang: "en"`) via `mailer.php` sem gravar PII em logs.

#### Scenario: Webhook Stripe válido, replay idempotente e envio de e-mail em inglês
- GIVEN um payload `checkout.session.completed` ou `invoice.paid` assinado com `Stripe-Signature` válida dentro de 300s
- WHEN `POST /api/v1/pass/stripe-webhook` processa o evento pela primeira vez e depois recebe um replay idêntico
- THEN na primeira execução o sistema MUST emitir/recarregar o Session Pass uma única vez e enviar e-mail em inglês via `mailer.php` (`lang: "en"`, Zero-PII)
- AND no replay o sistema MUST retornar HTTP `200` sem creditar novamente nem enviar e-mail duplicado

#### Scenario: Rejeição de assinatura Stripe inválida ou expirada
- GIVEN um webhook com `Stripe-Signature` adulterada ou timestamp > 300s
- WHEN enviado para `POST /api/v1/pass/stripe-webhook`
- THEN o sistema MUST rejeitar com HTTP `400` sem emitir ou alterar créditos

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

### Requirement: Matriz "Preço Aberto vs. Sob Consulta com CNPJ" em `/comparar-kyb-brasil`
A página `/comparar-kyb-brasil` SHALL exibir uma matriz comparativa entre modelo de preço aberto unitário e gateways fechados "sob consulta com CNPJ" (com data de referência e seção honesta de limites), sem citar concorrentes por nome.

#### Scenario: Comparativo atualizado sem menção nominal a concorrente
- **WHEN** um visitante ou crawler acessa `GET /comparar-kyb-brasil`
- **THEN** o HTML retorna HTTP 200 contendo matriz *"Preço Aberto vs. Sob Consulta com CNPJ"*, data de referência, custo unitário real das novas APIs e SHALL NOT conter o termo `"apibrasil"` ou `"api brasil"`

### Requirement: Inclusão de `/apis-para-lovable` no Roteamento e Sitemap
O roteador (`router.php`, `.htaccess`) e o `public_html/sitemap.xml` SHALL expor a rota `/apis-para-lovable` com URL canônica absoluta e links internos a partir das páginas de conversão.

#### Scenario: Rota e sitemap contemplam /apis-para-lovable
- **WHEN** `public_html/sitemap.xml` e `public_html/router.php` são inspecionados
- **THEN** ambos SHALL conter entrada válida para `/apis-para-lovable`

### Requirement: Rodapé Institucional Público Condicional via Variáveis `.env`
Os rodapés públicos (`index.php`, `pass.php`, `comparar.php`, `apis_lovable.php` e `catalog.php`) SHALL exibir `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC` e `GRID402_LEGAL_ADDRESS` via `grid402_legal_identity()` somente quando preenchidos, ocultando essas linhas quando `is_placeholder` for verdadeiro.

#### Scenario: Rodapé público oculta placeholders quando `.env` está vazio
- **GIVEN** `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC` e `GRID402_LEGAL_ADDRESS` não definidas no ambiente
- **WHEN** o HTML público de `/`, `/pass`, `/comparar-kyb-brasil` ou `/apis-para-lovable` é renderizado
- **THEN** o rodapé SHALL manter marca, contato e link `/trust` e SHALL NOT exibir texto literal `"a configurar no .env"`

#### Scenario: Rodapé público exibe identidade legal quando `.env` está preenchido
- **GIVEN** `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC` e `GRID402_LEGAL_ADDRESS` configuradas no ambiente
- **WHEN** qualquer página pública com o rodapé global é renderizada
- **THEN** o rodapé SHALL exibir os três valores escapados contra XSS
