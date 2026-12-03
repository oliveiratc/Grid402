## 1. Serviço Stripe USD, Endpoints e E-mail Bilíngue (RF01, RF02, RF03, RF04, RF05, RF09)
- [x] 1.1 Criar `public_html/services/stripe.php` (PHP cURL puro, 3 tiers USD `starter_usd`/`pro_monthly_usd`/`fleet_monthly_usd`, `statement_descriptor=GRID402`, validação HMAC `Stripe-Signature`, idempotência em `stripe_orders.json`/`stripe_subscriptions.json`, bloqueio de top-up em passes incompatíveis e modo fail-safe `503`).
- [x] 1.2 Expor `POST /api/v1/pass/stripe-checkout`, `POST /api/v1/pass/stripe-webhook` e `GET /api/v1/pass/stripe-session-status` em `public_html/index.php` e `public_html/.htaccess`.
- [x] 1.3 Criar `public_html/templates/email_session_pass_en.html` e adicionar suporte a `lang: 'pt-BR' | 'en'` em `public_html/services/mailer.php`, integrando envio EN em `stripe.php` (Zero-PII).
- [x] 1.4 Documentar `GRID402_STRIPE_SECRET_KEY`, `GRID402_STRIPE_WEBHOOK_SECRET`, `GRID402_STRIPE_CURRENCY` e URLs opcionais em `.env.example`.

## 2. Internacionalização de `/pass` e Fluxo Pós-Checkout (RF06)
- [x] 2.1 Adicionar `data-i18n` completo em `#monthly-subscriptions` e construir `#stripe-usd-section` em `public_html/pass.php` com prioridades por idioma (`PT-BR`: MP BRL + USDC; `EN`: Stripe USD + USDC, RapidAPI secundário) e retorno `?stripe_session_id=...`.

## 3. Painel USD no `/admin` e `CHECKOUT_OPTIONS` no MCP (RF07, RF08)
- [x] 3.1 Estender `grid402_read_billing_funnel_metrics()` (`public_html/services/trend_analyzer.php`) e a seção de funil em `public_html/admin.php` para exibir vendas, conversão, assinaturas ativas e MRR em USD ao lado do BRL.
- [x] 3.2 Atualizar `CHECKOUT_OPTIONS` em `mcp/tools.mjs` destacando cartão USD nativo (`$5`, `$15/mo`, `$49/mo`) em `https://grid402.online/pass`.

## 4. Testes Automatizados e CI (RF10)
- [x] 4.1 Criar `tests/test_stripe_usd_checkout.php` cobrindo criação de checkout, top-up incompatível, HMAC `Stripe-Signature` (válida, inválida, expirada), idempotência `checkout.session.completed`/`invoice.paid`, e-mail EN, `/pass` i18n e métricas USD no `/admin`.
- [x] 4.2 Adicionar `php tests/test_stripe_usd_checkout.php` em `.github/workflows/ci.yml` e executar toda a suíte PHP + `node --use-system-ca mcp/test_mcp.mjs`.
