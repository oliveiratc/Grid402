# Design Técnico: Grid402 Fase 1 — Lote CSV de CNPJs, Recarga/Assinatura Recorrente e Ferramentas Isca de SEO

## 1. Visão Geral Arquitetural

A solução preserva integralmente a arquitetura **Zero-DB** em PHP 8.1+ (LiteSpeed/Apache na Hostinger), com persistência atômica via arquivos JSON protegidos por `flock(LOCK_EX)` fora do `public_html` (`GRID402_STORAGE_DIR` / `GRID402_PRIVATE_DIR`) e estrita conformidade **Zero-PII** (LGPD/GDPR).

---

## 2. Decisões Técnicas e Trade-offs

### 2.1. Lote CSV de CNPJs (`/lote-cnpj`) — Orquestração no Navegador
- **Decisão:** Todo o parsing do CSV/texto, validação matemática dos dígitos verificadores do CNPJ, deduplicação (até o teto de 500 CNPJs válidos), controle de fila/concorrência (`2–3` requisições simultâneas) e montagem do CSV de exportação (UTF-8 BOM + sanitização anti-CSV-injection) ocorrem no navegador do usuário.
- **Justificativa:**
  1. Evita timeout HTTP/PHP do servidor compartilhado na Hostinger ao processar dezenas/centenas de consultas.
  2. Garante **Zero-PII real**: listas de clientes/fornecedores do usuário nunca são gravadas no servidor.
  3. Reaproveita nativamente o cache de 24h existente em `cnpj.php`/`dossier.php`, o cabeçalho `Idempotency-Key` (janela 300s) e o download binário de PDF individual via `POST /api/v1/dossier/pdf`.
- **Fallback em falhas:** Requisições que retornam HTTP `!= 200` (ex.: 503 upstream) não debitam créditos no servidor e ficam marcadas na tabela para retentativa com um clique em **"Reprocessar falhas"** usando o mesmo `Idempotency-Key`.

### 2.2. Motor Atômico de Recarga (`topUpPass`) em `PassStorageInterface`
- **Contrato (`public_html/services/pass_repository.php` e `services/pass.php`):**
  ```php
  public function topUpPass(
      string $token,
      int $creditsToAdd,
      int $extendDays,
      string $idempotencyRef,
      array $meta = []
  ): array;
  ```
- **Estrutura no registro do passe (`session_passes.json`):**
  - Normaliza o passe para escala `v2_5000` antes de somar.
  - Adiciona lista/mapa limitado `topup_refs` (mantendo últimos 100 refs aplicados) para idempotência O(1) sob `flock(LOCK_EX)`.
  - Soma `credits_total += $creditsToAdd` e `credits_remaining += $creditsToAdd`.
  - Atualiza `expires_at = max((int)($entry['expires_at'] ?? $now), $now + ($extendDays * 86400))` e `expires_at_iso`.
  - Preserva `daily_credit_limit`, `allowed_endpoints`, `tier` (ou promove metadata `last_topup_at` / `topups_count`).
- **Extrato (`pass_statements.json`):**
  - Estende `$allowedOutcomes` para incluir `'topup'` e `'subscription_renewal'`, gravando `credits_debited: 0`, `credits_credited: $creditsToAdd` (opcional informativo) e `credits_after`.

### 2.3. Sinalização Proativa de Saldo Baixo
- **Cálculo:** `threshold = max(20, (int) ceil($creditsTotal * 0.15))`.
- **Emissão em `public_html/index.php`:** Quando o pagamento por Session Pass é aprovado e `credits_remaining <= threshold`:
  - `X-Grid402-Credits-Remaining: <int>`
  - `X-Grid402-Low-Balance: true`
  - `X-Grid402-Topup-Url: https://grid402.online/pass?topup=<token>&method=pix`
  - Em `X-Grid402-Credits-Remaining` sempre é possível enviar o inteiro; nunca gravar o token nem a `Topup-Url` em `requests.jsonl` (`logger.php`).
- **CORS:** Incluir os 3 cabeçalhos em `Access-Control-Expose-Headers` no `.htaccess` e nos headers CORS de `index.php`.

### 2.4. Assinatura Mensal Recorrente BRL (`public_html/services/mp_subscriptions.php`)
- **Planos oficiais:**
  - `pro_monthly`: `R$ 29,00/mês` (`amount_brl: 29.00`, `credits: 1500`, `extend_days: 45`, `raw_usdc_units: 7500000`)
  - `fleet_monthly`: `R$ 99,00/mês` (`amount_brl: 99.00`, `credits: 6000`, `extend_days: 45`, `raw_usdc_units: 30000000`)
- **Persistência Zero-DB (`private_data/mp_subscriptions.json`):**
  ```json
  {
    "subscriptions": {
      "sub_g402_...": {
        "subscription_id": "sub_g402_...",
        "mp_preapproval_id": "2c938084...",
        "plan": "pro_monthly",
        "amount_brl": 29.0,
        "credits_per_cycle": 1500,
        "status": "pending|active|paused|cancelled",
        "pass_token_id": "pass_id_interno",
        "pass_token": "pass_g402_...",
        "payer_email_hash": "hmac_sha256",
        "payer_email_masked": "fi***@empresa.com.br",
        "cycles_paid": 0,
        "last_payment_at": null,
        "created_at": "...",
        "updated_at": "...",
        "sandbox": false
      }
    },
    "processed_payments": {
      "auth_pay_123": { "subscription_id": "...", "credited": 1500, "ts": "..." }
    },
    "mp_index": {
      "2c938084...": "sub_g402_..."
    }
  }
  ```
- **Nota Zero-PII & Segurança:** O e-mail completo é enviado apenas no payload TLS de criação para a API `/preapproval` do Mercado Pago (exigência da API), nunca sendo persistido em texto claro em `mp_subscriptions.json`, `requests.jsonl` nem exposto em `GET /admin?api=stats`. No fluxo de cancelamento (`mp-subscription-cancel`), o cliente deve provar posse do `pass_g402_...` vinculado (validação com `hash_equals`).
- **Integração HTTP & Sandbox:** Reutiliza `grid402_mp_http()` (suportando `$GLOBALS['grid402_mp_http_transport']` nos testes):
  - `POST /preapproval` para criar assinatura (`auto_recurring.frequency = 1`, `frequency_type = 'months'`, `transaction_amount`, `currency_id = 'BRL'`, `external_reference = subscription_id`).
  - `GET /preapproval/{id}` e `GET /authorized_payments/{id}` para verificação ativa no webhook/polling.
  - `PUT /preapproval/{id}` com `{"status": "cancelled"}` no cancelamento.
  - Quando `GRID402_MP_SANDBOX=true`, `mp-subscribe` cria assinatura local simulada e `mp-subscription-sandbox-approve` simula autorização e primeiro ciclo pago; em produção (`GRID402_MP_SANDBOX=false`), `mp-subscription-sandbox-approve` retorna `HTTP 403`.

### 2.5. Rate-Limit Dedicado das Ferramentas Isca (`/api/v1/tools/*`)
- **Arquivo:** `private_data/tools_rate_limit.json` sob `flock(LOCK_EX)`.
- **Chave:** `tool_name + ':' + gmdate('Y-m-d') + ':' + hmac_ip` (usando `grid402_get_trusted_client_ip()`).
- **Regra no `/api/v1/tools/email-check`:** Validar sintaxe RFC antes de incrementar a cota (e-mail inválido retorna `HTTP 400` sem gastar tentativa). Cota diária padrão: `5` consultas/dia (`GRID402_TOOLS_EMAIL_DAILY_LIMIT` sobrescrevível para testes). Nunca persistir o e-mail consultado.

---

## 3. Contratos de API

| Rota | Método | Auth | Request / Query | Response (200) / Erros |
|---|---|---|---|---|
| `/api/v1/pass/mp-pix` | `POST` | Pública | `{ tier, email?, topup_token? }` | `{ ok, order_id, tier, amount_brl, credits, qr_code, qr_code_base64, qr_mime, topup_token? }` / `400`, `404`, `503` |
| `/api/v1/pass/mp-checkout` | `POST` | Pública | `{ tier, email?, topup_token? }` | `{ ok, order_id, checkout_url, topup_token? }` / `400`, `404`, `503` |
| `/api/v1/pass/mp-status` | `GET` | Pública | `?order_id=...&payment_id=...` | `{ ok, status, pass_token, credits_remaining, topup_applied, credits_added, ... }` / `404` |
| `/api/v1/pass/mp-subscribe` | `POST` | Pública | `{ plan, email, topup_token? }` | `{ ok, subscription_id, plan, amount_brl, credits_per_cycle, init_point, sandbox }` / `400`, `404`, `503` |
| `/api/v1/pass/mp-subscription-status` | `GET` | Pública (id) | `?subscription_id=...` | `{ ok, subscription_id, status, plan, cycles_paid, pass_token?, credits_remaining? }` / `404` |
| `/api/v1/pass/mp-subscription-cancel` | `POST` | `pass_g402_...` | `{ subscription_id, pass_token }` | `{ ok, subscription_id, status: "cancelled" }` / `400`, `403`, `404` |
| `/api/v1/pass/mp-subscription-sandbox-approve` | `POST` | Sandbox only | `{ subscription_id }` | `{ ok, status: "active", pass_token, credits_added }` / `403` em prod |
| `/api/v1/tools/anbima-calc` | `GET` | Pública | `?mode=range\|project\|check&start_date=...&end_date=...&days=...` | `{ ok, mode, workdays, calendar_days, target_date, is_workday, holidays_in_range }` / `400` |
| `/api/v1/tools/email-check` | `POST` | Pública (5/dia) | `{ email }` | `{ ok, verdict, deliverability_score, has_mx, has_spf, has_dmarc, disposable, free_provider, quota_remaining_today, quota_limit_per_day }` / `400`, `429` |

---

## 4. Plano de Testes (Sem Rede Real)
- Criar `tests/test_fase1_revenue_expansion.php` utilizando armazenamento isolado em `sys_get_temp_dir()` (`GRID402_PRIVATE_DIR`) e transporte mockado `$GLOBALS['grid402_mp_http_transport']`, cobrindo:
  1. `topUpPass()` soma créditos, estende validade, preserva Spend Controls, garante idempotência por `idempotencyRef` e rejeita tokens inválidos.
  2. Fluxos `mp-pix`, `mp-checkout`, `mp-webhook`, `mp-status` e `pass-emitir` com `topup_token` (e rejeição `400`/`404` pré-gateway).
  3. Cabeçalhos `X-Grid402-Credits-Remaining`, `X-Grid402-Low-Balance` e `X-Grid402-Topup-Url` quando saldo atinge faixa baixa e ausência de token em `requests.jsonl`.
  4. Assinaturas mensais `pro_monthly` / `fleet_monthly`: criação com validação de e-mail, webhook `subscription_authorized_payment` idempotente, bloqueio após cancelamento, validação de posse no cancelamento (`403`) e bloqueio sandbox em produção (`403`).
  5. Endpoints `/api/v1/tools/anbima-calc` e `/api/v1/tools/email-check` (cota 5/dia, HTTP 429, HTTP 400 sem consumir cota e ausência do e-mail em disco).
  6. Renderização SSR e roteamento de `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`, `/pass` atualizado e inclusão de `mp_subscriptions.json` em `backup_manager.php` + `/admin?api=stats`.
