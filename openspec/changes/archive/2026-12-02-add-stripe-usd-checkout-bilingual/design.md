# Design Técnico: Checkout Cartão USD Nativo (Stripe), E-mail Bilíngue e /pass Internacionalizado

## 1. Serviço Stripe Checkout USD (`public_html/services/stripe.php`)
- **Stack:** PHP 8.1+ com cURL puro (`application/x-www-form-urlencoded` exigido pela REST API da Stripe), zero dependências Composer, timeouts rigorosos (`CURLOPT_CONNECTTIMEOUT => 4`, `CURLOPT_TIMEOUT => 10`).
- **Injeção para testes:** suporta `$GLOBALS['grid402_stripe_transport']` (callable retornando `['http_code' => int, 'body' => string, 'error' => string]`) e envio de e-mail via `grid402_mailer_send_session_pass` (que já aceita `$GLOBALS['grid402_mailer_transport']`).
- **Tiers USD:**
  - `starter_usd`: `amount_cents = 500` ($5.00), `credits = 1000`, `ttl_days = 180`, `mode = 'payment'`, aceita `topup_pass_token` (rejeitando tokens com `locked_limits = true` como `finance_pack` com HTTP `400`).
  - `pro_monthly_usd`: `amount_cents = 1500` ($15.00/mês), `credits = 3500`, `ttl_days = 45` (cumulativo), `mode = 'subscription'`, `interval = 'month'`.
  - `fleet_monthly_usd`: `amount_cents = 4900` ($49.00/mês), `credits = 15000`, `ttl_days = 45` (cumulativo), `mode = 'subscription'`, `interval = 'month'`.
- **Statement Descriptor:** envia `payment_intent_data[statement_descriptor]=GRID402` (avulso) e `subscription_data[description]=Grid402 Session Pass` (assinatura).
- **Endpoints (`public_html/index.php` + `.htaccess`):**
  - `POST /api/v1/pass/stripe-checkout`: valida `tier`, `topup_pass_token` opcional e `customer_email` opcional; retorna `503` claro se `GRID402_STRIPE_SECRET_KEY` estiver vazia; cria sessão na Stripe (`https://api.stripe.com/v1/checkout/sessions`), salva ordem `pending` em `stripe_orders.json` e devolve `{ checkout_url, session_id }`.
  - `POST /api/v1/pass/stripe-webhook`: lê corpo bruto (`php://input`), valida header `Stripe-Signature` (`t=<unix>,v1=<hex>`) com tolerância máxima de `300s` e `hash_equals(hash_hmac('sha256', "$t.$rawBody", $secret), $v1)`; rejeita inválidas/expiradas com `400`.
    - `checkout.session.completed`: se `mode === 'payment'`, finaliza ordem avulsa/top-up idempotentemente (`stripe_orders.json`); se `mode === 'subscription'`, registra assinatura em `stripe_subscriptions.json` e aplica créditos iniciais caso `payment_status === 'paid'` (idempotente por `invoice` / `session_id`).
    - `invoice.paid`: localiza assinatura por `subscription_id` em `stripe_subscriptions.json`, checa se `invoice_id` já foi processado (`processed_invoices`), aplica top-up cumulativo de créditos (+45d) ou emite o Session Pass inicial e dispara e-mail EN idempotente.
    - `customer.subscription.deleted`: marca assinatura como `canceled` em `stripe_subscriptions.json` (sem apagar créditos já pagos).
  - `GET /api/v1/pass/stripe-session-status?session_id=cs_...`: consulta `stripe_orders.json` / `stripe_subscriptions.json` (e opcionalmente sincroniza sessão na Stripe se ainda estiver `pending`) devolvendo status e o token `pass_g402_...` emitido para exibição imediata na UI.

## 2. E-mail Transacional Bilíngue (`mailer.php` + `email_session_pass_en.html`)
- Criar `public_html/templates/email_session_pass_en.html` com mesmo layout dark/neon e placeholders (`{{customer_name}}`, `{{amount_display}}`, `{{pass_token}}`, `{{credits_total}}`, `{{tier}}`, `{{expires_at}}`).
- `grid402_mailer_send_session_pass(array $payload, ?callable $transport = null)`: aceita `$payload['lang']` (`'pt-BR'` padrão ou `'en'`). Quando `'en'`, seleciona `email_session_pass_en.html` e assunto `"Your Grid402 Session Pass is ready — {{tier}}"`.
- Zero-PII: `stripe.php` limpa `customer_email` de `stripe_orders.json` após o envio e nunca grava e-mail em logs.

## 3. Internacionalização de `/pass` (`public_html/pass.php`)
- Adicionar atributos `data-i18n` em `#monthly-subscriptions` (títulos, descrições, botões, FAQ/notas).
- Criar seção **Cartão Internacional / Apple Pay (USD)** (`#stripe-usd-section`) com os cards `Starter $5`, `Pro Monthly $15/mo` e `Fleet Monthly $49/mo` e opção de top-up no Starter.
- Ordem de exibição por idioma (`applyLang(lang)`):
  - `pt`: prioriza Mercado Pago (Pix + Assinatura BRL) + USDC, mantendo Stripe USD acessível se usuário alternar.
  - `en`: prioriza Stripe Checkout USD + USDC, ocultando ou secundarizando Pix/MP BRL e rebaixando RapidAPI para link discreto de alternativa.
- Retorno `?stripe_session_id=cs_...`: JS consulta `/api/v1/pass/stripe-session-status` com polling curto (até 5 tentativas) e exibe o card de sucesso com o token `pass_g402_...` pronto para copiar.

## 4. Painel `/admin` & MCP
- `public_html/services/trend_analyzer.php`: `grid402_read_billing_funnel_metrics()` lê também `stripe_orders.json` e `stripe_subscriptions.json`, retornando bloco `stripe_usd` (`orders_total`, `orders_approved`, `orders_pending`, `conversion_rate`, `revenue_usd`, `active_subscriptions`, `mrr_usd`) com zeros honestos quando vazio.
- `public_html/admin.php`: renderiza cards USD (Vendas USD, Conversão USD %, Assinaturas USD Ativas, MRR USD) ao lado dos cards BRL na seção **Funil de Checkout BRL/USD, MRR & Canais**.
- `mcp/tools.mjs`: `CHECKOUT_OPTIONS` destaca o checkout cartão USD nativo (`$5`, `$15/mo`, `$49/mo`) em `https://grid402.online/pass` sem empurrar o agente apenas para RapidAPI.
