# Delta Spec: human-revenue-funnel

## ADDED Requirements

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
A página `/pass` SHALL exibir seletor de recarga (`?topup=`), seção de **Assinatura Mensal BRL**, banner Pix sem instrução de e-mail obrigatório e link atualizado para `"31 APIs"`. As novas rotas MUST constar em `.htaccess`, `router.php`, `tests/router.php` e `sitemap.xml`, com atalho `/lote-cnpj` em `includes/nav.php` e eventos Umami nos novos fluxos.

#### Scenario: /pass exibe copy atualizada, seletor de recarga e assinaturas mensais
- **GIVEN** um visitante acessando `GET /pass`
- **WHEN** o HTML SSR é renderizado
- **THEN** contém referência atualizada para `31 APIs`, não instrui preenchimento obrigatório de e-mail no banner Pix, exibe opções de recarga no token existente e cards de assinatura mensal (`R$ 29/mês` e `R$ 99/mês`)

#### Scenario: Sitemap e roteadores cobrem todas as novas páginas e ferramentas
- **GIVEN** `public_html/sitemap.xml`, `public_html/.htaccess`, `public_html/router.php` e `tests/router.php`
- **WHEN** inspecionados ou requisitados
- **THEN** listam e roteiam `/lote-cnpj`, `/calculadora-dias-uteis-anbima` e `/verificador-email-b2b` com HTTP 200
- **AND** `public_html/includes/nav.php` inclui link acessível para `/lote-cnpj`
