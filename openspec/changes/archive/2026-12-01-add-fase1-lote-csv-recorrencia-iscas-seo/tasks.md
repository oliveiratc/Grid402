# Tasks — Fase 1: Lote CSV de CNPJs, Recarga/Assinatura Recorrente e Ferramentas Isca de SEO

## 1. Motor de Recarga (topUpPass) e Alerta de Saldo Baixo
- [x] 1.1 Adicionar assinatura `topUpPass()` em `PassStorageInterface` e implementar em `JsonFlockPassRepository` (`public_html/services/pass_repository.php`) com `flock(LOCK_EX)`, idempotência via `topup_refs`, extensão de `expires_at`, preservação de Spend Controls e suporte aos outcomes `'topup'` e `'subscription_renewal'` em `pass_statements.json`.
- [x] 1.2 Expor helper `grid402_topup_session_pass()` em `public_html/services/pass.php`.
- [x] 1.3 Emitir cabeçalhos proativos `X-Grid402-Credits-Remaining`, `X-Grid402-Low-Balance: true` e `X-Grid402-Topup-Url` no consumo de Session Pass em `public_html/index.php` (sem gravar token/URL em `requests.jsonl`), adicionar em `Access-Control-Expose-Headers` (`.htaccess` e `index.php`) e exibir alerta + botão 1-clique de recarga em `public_html/payment_dashboard.php`.

## 2. Recarga no Mesmo Token via Pix, Cartão MP e Web3
- [x] 2.1 Estender `public_html/services/mercadopago.php` (`grid402_mp_create_pix`, `grid402_mp_create_checkout_pro`, `grid402_mp_handle_webhook`, `grid402_mp_get_order_status`, `grid402_mp_sandbox_approve`) para validar e aceitar `topup_token` opcional antes de chamar o MP e aplicar `grid402_topup_session_pass()` na confirmação.
- [x] 2.2 Repassar `topup_token` nas rotas `/api/v1/pass/mp-*` e implementar suporte a `topup_token` em `case 'pass-emitir'` (Web3) em `public_html/index.php`.

## 3. Assinatura Mensal Recorrente BRL (Mercado Pago Preapproval)
- [x] 3.1 Criar `public_html/services/mp_subscriptions.php` com planos `pro_monthly` (R$ 29/mês · 1.500 cr) e `fleet_monthly` (R$ 99/mês · 6.000 cr), persistência Zero-DB em `mp_subscriptions.json` (Zero-PII: `payer_email_hash` e `payer_email_masked`), integração Preapproval via `grid402_mp_http()`, suporte a modo sandbox e notificação no Telegram.
- [x] 3.2 Registrar rotas `/api/v1/pass/mp-subscribe`, `/api/v1/pass/mp-subscription-status`, `/api/v1/pass/mp-subscription-cancel` e `/api/v1/pass/mp-subscription-sandbox-approve` em `public_html/index.php` e tratar eventos `subscription_preapproval` e `subscription_authorized_payment` no webhook fail-closed.

## 4. Página Self-Service de Lote CSV de CNPJs (/lote-cnpj)
- [x] 4.1 Criar `public_html/lote_cnpj.php` (100% SSR PT-BR, SEO JSON-LD, WCAG AA) com upload `.csv`/`.txt` e textarea, parser/validador/deduplicador local de até 500 CNPJs, seleção de modo (`cnpj` 2 cr / `dossier` 10 cr), prévia gratuita dos 3 primeiros CNPJs via desafio 402 e cálculo automático de déficit/pacote Pix inline (emissão ou `topup_token`).
- [x] 4.2 Implementar fila progressiva no navegador (`2–3` paralelas com `Idempotency-Key`), pausa/retomada, botão "Reprocessar falhas", download CSV UTF-8 BOM com neutralização OWASP, resumo imprimível `@media print` A4, download de PDF individual por linha e eventos Umami (`batch_csv_start`, `batch_csv_complete`).

## 5. Ferramentas Isca Gratuitas de SEO (/calculadora-dias-uteis-anbima e /verificador-email-b2b)
- [x] 5.1 Implementar endpoint `GET /api/v1/tools/anbima-calc` em `public_html/index.php` (reutilizando `services/workdays.php` e `services/holidays.php`) e criar `public_html/calculadora_anbima.php` (SSR PT-BR, JSON-LD `WebApplication`, cURL/n8n, evento Umami e CTA para `finance_pack`).
- [x] 5.2 Implementar rate-limit Zero-PII (`private_data/tools_rate_limit.json`, 5/dia por IP HMAC) + endpoint `POST /api/v1/tools/email-check` em `public_html/index.php` (reutilizando `services/email_verify.php`) e criar `public_html/verificador_email.php` (SSR PT-BR, JSON-LD `WebApplication`, contador de cota, evento Umami e CTA Pix/n8n).

## 6. Higiene no /pass, Roteamento, Navegação, Sitemap, Backup e /admin
- [x] 6.1 Atualizar `public_html/pass.php` com seletor de Recarga (`?topup=`), seção de Assinaturas Mensais (`R$ 29/mês` e `R$ 99/mês`), remoção de menção de e-mail obrigatório no banner Pix, atualização `"Browse all 31 APIs"` e eventos Umami (`pass_topup_start`, `mp_subscribe_start`).
- [x] 6.2 Registrar novas rotas públicas e de API em `public_html/.htaccess`, `public_html/router.php`, `tests/router.php`, `public_html/sitemap.xml` e adicionar `/lote-cnpj` em `public_html/includes/nav.php`.
- [x] 6.3 Incluir `mp_subscriptions.json` na allowlist de `public_html/services/backup_manager.php` e expor bloco sanitizado `subscriptions` em `metrics.php` / `admin.php` / `admin_cockpit_view.php`.

## 7. Testes Automatizados e Verificação contra as Specs
- [x] 7.1 Criar `tests/test_fase1_revenue_expansion.php` cobrindo todos os cenários das 5 delta specs (recarga, saldo baixo, assinaturas MP, lote CSV, ferramentas isca SEO, backup e `/admin`).
- [x] 7.2 Executar a nova suíte e os testes existentes (`tests/test_mercadopago_checkout.php`, `tests/test_session_pass_statement.php`, `tests/test_revenue_engine_v4.php`, `tests/test_backup_manager.php`, etc.) garantindo 100% de aprovação sem regressões.
