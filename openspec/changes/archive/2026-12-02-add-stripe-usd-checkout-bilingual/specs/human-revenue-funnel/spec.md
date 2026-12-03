## ADDED Requirements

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
