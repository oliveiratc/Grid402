## 1. Sinais M2M na API e MCP (RF01, RF02, RF03)
- [x] 1.1 Criar helper de emissão de headers de retenção (`X-Pass-Remaining`, `X-Pass-Low-Balance`, `X-Pass-Total`, `X-Pass-Topup-Url`, `X-Grid402-Savings-Hint`, `X-Pass-Emit-Url`) e integrá-lo nas respostas `HTTP 200` pagas em `public_html/index.php` sem alterar o corpo JSON.
- [x] 1.2 Atualizar `mcp/tools.mjs` para detectar `X-Pass-Low-Balance: true` na resposta da API e anexar aviso legível de recarga preservando o payload original.
- [x] 1.3 Atualizar `public_html/mcp.php` para emitir o mesmo aviso legível de saldo baixo quando a execução via Session Pass ficar abaixo de 15% (ou <= 5 créditos).

## 2. E-mail Transacional via Resend API (RF04, RF05, RF06, RF09)
- [x] 2.1 Copiar/disponibilizar o template em `public_html/templates/email_session_pass.html` (sincronizado com `docs/templates/email_session_pass.html`) e criar `public_html/services/mailer.php` (PHP cURL puro, timeout 3s/5s, escape HTML, Zero-PII, suporte a transport injetável para testes e modo fail-safe quando `GRID402_RESEND_API_KEY` não estiver configurada).
- [x] 2.2 Integrar disparo idempotente de e-mail pós-aprovação em `public_html/services/mercadopago.php` (`email_status` + `email_sent_at`, sem reenviar em replay de webhook e sem falhar HTTP 200 em caso de erro da Resend).
- [x] 2.3 Integrar disparo idempotente de e-mail na ativação/renovação de assinatura em `public_html/services/mp_subscriptions.php`.
- [x] 2.4 Documentar `GRID402_RESEND_API_KEY` e `GRID402_MAIL_FROM` em `.env.example`.

## 3. Conversão B2B e Observabilidade no /admin (RF07, RF08)
- [x] 3.1 Adicionar banner/CTA contextual de Assinatura Mensal (`Pro R$ 29/mês` / `Fleet R$ 99/mês` → `/pass#monthly-subscriptions`) em `public_html/dossie_kyb.php` e `public_html/lote_cnpj.php`.
- [x] 3.2 Adicionar seção de Funil Real de Checkout BRL, MRR e Canais (x402 vs. Session Pass) em `public_html/admin.php` consumindo `grid402_read_billing_funnel_metrics()` e `metrics.json`, com tratamento de estado vazio.

## 4. Testes e Verificação (RF10)
- [x] 4.1 Criar `tests/test_retention_repurchase_loop.php` cobrindo todos os cenários das delta specs (headers M2M, aviso MCP, Resend sucesso/idempotência/fail-safe/Zero-PII, CTAs HTML e cálculo de funil/MRR no admin).
- [x] 4.2 Adicionar `php tests/test_retention_repurchase_loop.php` em `.github/workflows/ci.yml`.
- [x] 4.3 Executar `php -l`, a nova suíte, suítes de regressão (`test_quickwins_billing.php`, `test_mercadopago_checkout.php`, `test_trend_analyzer.php`) e `node --use-system-ca mcp/test_mcp.mjs`.
