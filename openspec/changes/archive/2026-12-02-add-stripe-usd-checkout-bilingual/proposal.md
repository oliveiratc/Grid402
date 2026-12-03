# Adicionar Checkout Cartão USD Nativo (Stripe), E-mail Bilíngue e /pass Internacionalizado

## Por quê
Conforme alinhado no PRD [`openspec/prds/checkout-stripe-usd-e-pass-bilingue.md`](../../prds/checkout-stripe-usd-e-pass-bilingue.md), visitantes globais (`EN`) em `/pass` sem carteira USDC são hoje redirecionados para fora do site (RapidAPI), causando perda de 20% de comissão, perda do e-mail/relacionamento do comprador e impossibilidade de vender top-up ou assinatura recorrente própria do Session Pass (`pass_g402_...`). Além disso, `#monthly-subscriptions` em `/pass` está hardcoded em PT-BR/BRL.

## O que muda
- **Checkout Cartão USD Nativo (Stripe Brasil — CPF/PJ):** novo serviço `public_html/services/stripe.php` (PHP cURL puro) suportando `starter_usd` ($5 / 1.000 cr / top-up), `pro_monthly_usd` ($15/mês / 3.500 cr cumulativos) e `fleet_monthly_usd` ($49/mês / 15.000 cr cumulativos), com `statement_descriptor` `GRID402`, validação HMAC `Stripe-Signature`, idempotência (`stripe_orders.json` / `stripe_subscriptions.json`) e modo fail-safe (`503`) sem chave.
- **E-mail Transacional Bilíngue (`mailer.php`):** novo template `public_html/templates/email_session_pass_en.html` e parâmetro `lang` (`pt-BR` / `en`) para enviar e-mail em inglês nas compras/renovações Stripe USD (mantendo português no Mercado Pago).
- **Internacionalização de `/pass`:** atributos `data-i18n` em `#monthly-subscriptions` e nos blocos de pagamento, priorizando Mercado Pago (BRL) + USDC em `PT-BR` e Stripe USD + USDC em `EN` (com RapidAPI apenas secundário), além de exibição do token no retorno `?stripe_session_id=...`.
- **Funil & MRR USD no `/admin` e `CHECKOUT_OPTIONS` no MCP:** painel `/admin` passa a somar checkouts USD, conversão e MRR USD reais ao lado do BRL; `mcp/tools.mjs` destaca o checkout cartão USD nativo em `/pass`.

## Impacto
- **Specs afetadas:** `human-revenue-funnel`, `i18n`, `admin-dashboard`, `mcp-server`.
- **Código afetado:** `public_html/services/stripe.php` (novo), `public_html/templates/email_session_pass_en.html` (novo), `public_html/services/mailer.php`, `public_html/index.php`, `public_html/.htaccess`, `public_html/pass.php`, `public_html/services/trend_analyzer.php`, `public_html/admin.php`, `mcp/tools.mjs`, `.env.example`, `.github/workflows/ci.yml`, `tests/test_stripe_usd_checkout.php` (novo).
- **Fora de escopo:** substituir Mercado Pago em BRL, Stripe Customer Billing Portal e Pilar 2C (`business_monthly` BRL, anuais, `stale-if-error` CGU).
