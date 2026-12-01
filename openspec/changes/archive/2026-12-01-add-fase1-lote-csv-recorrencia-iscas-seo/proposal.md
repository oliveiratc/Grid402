# Proposta: Grid402 Fase 1 — Lote CSV de CNPJs, Recarga/Assinatura Recorrente e Ferramentas Isca de SEO

## Por quê

Referência: [`openspec/prds/fase1-lote-csv-recorrencia-iscas-seo.md`](../../prds/fase1-lote-csv-recorrencia-iscas-seo.md).

Embora o Grid402 já possua 31 micro-serviços estáveis e checkout Pix/Cartão operacional, o faturamento em BRL ainda esbarra em três gargalos: (1) consultas corporativas em `/dossie-kyb` acontecem apenas 1 CNPJ por vez, limitando o ticket médio B2B; (2) não há recarga (`top-up`) no mesmo token `pass_g402_...`, sinalização proativa de saldo baixo nem assinatura mensal recorrente em BRL, gerando churn técnico quando os créditos acabam; e (3) faltam ferramentas interativas gratuitas focadas em buscas de alta intenção no Google Brasil para capturar tráfego orgânico diário e convertê-lo para `finance_pack`, Session Pass e automações.

## O que muda

- **Nova página self-service de Lote CSV de CNPJs (`/lote-cnpj` -> `public_html/lote_cnpj.php`):** higienização e enriquecimento em lote de até **500 CNPJs válidos** orquestrado no navegador (Zero-PII no servidor, sem timeout PHP), com prévia gratuita dos 3 primeiros CNPJs, escolha entre modo Cadastral (`2 cr/CNPJ`) ou Dossiê 360º KYB (`10 cr/CNPJ`), sugestão automática de pacote e Pix inline quando faltar saldo, processamento progressivo com `Idempotency-Key` e exportação CSV UTF-8 BOM (anti-CSV-injection), resumo imprimível e PDF individual por linha.
- **Motor atômico de recarga (`topUpPass`) e fluxo no mesmo token:** extensão de `PassStorageInterface` / `JsonFlockPassRepository` com `topUpPass()` sob `flock(LOCK_EX)` e idempotência por `idempotencyRef`, suporte a `topup_token` em Pix, Cartão Mercado Pago e Web3 (`/api/v1/pass-emitir`), UI `/pass?topup=pass_g402_...` e cabeçalhos HTTP proativos de saldo baixo (`X-Grid402-Credits-Remaining`, `X-Grid402-Low-Balance`, `X-Grid402-Topup-Url`) + CTA em 1 clique no `/payment-dashboard`.
- **Assinatura mensal recorrente BRL via Mercado Pago Preapproval (`public_html/services/mp_subscriptions.php`):** persistência Zero-DB em `mp_subscriptions.json` com planos cumulativos `pro_monthly` (**R$ 29/mês · 1.500 cr/mês**) e `fleet_monthly` (**R$ 99/mês · 6.000 cr/mês**), endpoints `mp-subscribe`, `mp-subscription-status`, `mp-subscription-cancel` e `mp-subscription-sandbox-approve` (bloqueado em produção), além de suporte no webhook fail-closed para `subscription_preapproval` e `subscription_authorized_payment`.
- **Duas ferramentas isca gratuitas 100% SSR em PT-BR:**
  - `/calculadora-dias-uteis-anbima` (`public_html/calculadora_anbima.php` + `GET /api/v1/tools/anbima-calc`): calculadora determinística local com CTA para o `finance_pack` (`R$ 29,90 = 10.000 cálculos`).
  - `/verificador-email-b2b` (`public_html/verificador_email.php` + `POST /api/v1/tools/email-check`): auditoria Zero-PII (MX/SPF/DMARC/descartável) com rate-limit dedicado de 5/dia por IP HMAC e CTA para Pix/n8n.
- **Higiene de conversão, roteamento, backup e observabilidade:** ajustes no `/pass` (e-mail opcional no banner Pix, contador atualizado para `31 APIs`, seletor de recarga e assinaturas), novas rotas em `.htaccess`, `router.php`, `tests/router.php` e `sitemap.xml`, atalho `/lote-cnpj` em `includes/nav.php`, eventos Umami, inclusão de `mp_subscriptions.json` na allowlist de `backup_manager.php` e resumo sanitizado de assinaturas/recargas no `/admin`.

## Capacidades

### New Capabilities
- `cnpj-csv-batch`: Interface self-service `/lote-cnpj` de higienização e enriquecimento em lote de até 500 CNPJs via navegador (Zero-PII), com prévia gratuita, Pix inline dimensionado e exportação CSV UTF-8 BOM / resumo imprimível / PDF individual.

### Modified Capabilities
- `mercadopago-checkout`: Inclusão de recarga (`topUpPass`) no mesmo token `pass_g402_...` (Pix, Cartão MP e Web3), sinalização proativa de saldo baixo e assinatura mensal recorrente cumulativa via Mercado Pago Preapproval (`pro_monthly` e `fleet_monthly`).
- `human-revenue-funnel`: Inclusão das 2 ferramentas isca gratuitas de SEO em PT-BR (`/calculadora-dias-uteis-anbima` e `/verificador-email-b2b`), higiene de conversão em `/pass`, atalho `/lote-cnpj` na navegação, atualização de roteamento/sitemap e eventos Umami.
- `zero-db-backup`: Inclusão de `mp_subscriptions.json` na allowlist crítica de backup criptografado em `backup_manager.php`.
- `admin-dashboard`: Exposição sanitizada de métricas de assinaturas mensais e recargas em `GET /admin?api=stats` e visualização no cockpit `/admin`.

## Impacto

- **Arquivos novos previstos:** `public_html/lote_cnpj.php`, `public_html/services/mp_subscriptions.php`, `public_html/calculadora_anbima.php`, `public_html/verificador_email.php`, `tests/test_fase1_revenue_expansion.php` (e eventuais helpers de rate-limit para ferramentas isca).
- **Arquivos modificados previstos:** `public_html/services/pass_repository.php`, `public_html/services/pass.php`, `public_html/services/mercadopago.php`, `public_html/services/backup_manager.php`, `public_html/index.php`, `public_html/pass.php`, `public_html/payment_dashboard.php`, `public_html/includes/nav.php`, `public_html/admin.php`, `public_html/includes/admin_cockpit_view.php`, `public_html/metrics.php`, `public_html/.htaccess`, `public_html/router.php`, `tests/router.php`, `public_html/sitemap.xml`.
- **Fora de escopo (explicitamente reservado):** Checkout USD próprio via Stripe Checkout (será tratado na Fase 2), login com senha, banco SQL/workers assíncronos e emissão automática de NF-e.
- **Riscos e cuidados:**
  - *Rate-limit de upstreams de CNPJ em lotes de 500 itens:* mitigado com concorrência máxima de 2–3 requisições no navegador, cache de 24h existente, `Idempotency-Key` e zero cobrança em HTTP != 200.
  - *Duplicidade de créditos em webhooks/polling:* mitigado com `flock(LOCK_EX)` e deduplicação estrita por `idempotencyRef` / `authorized_payment_id`.
  - *Exposição de PII:* nenhum CSV de lote ou e-mail do verificador gratuito é gravado em texto claro em disco ou logs; assinaturas armazenam apenas `payer_email_hash` e `payer_email_masked`.
