# Design

## Context

Veja `proposal.md` para motivação e escopo. O Grid402 roda em PHP 8.1+ (LiteSpeed Hostinger) com armazenamento **Zero-DB** em `GRID402_PRIVATE_DIR` e travamento exclusivo via `flock(LOCK_EX)`. Atualmente:
- `public_html/mcp.php` responde `initialize`, `tools/list` e `tools/call` gratuitas (`grid402_summary`, `grid402_verify`, `grid402_pass_balance`) sem registrar qualquer métrica; apenas chamadas pagas acionam `grid402_record_telemetry()` e `grid402_log_request()`.
- `public_html/index.php` já monta o objeto `upgrade_to_production` em `400` e `429` (`sandbox_rate_limited`), mas omite esse bloco em `402` (`insufficient_funds` / `payment_rejected`) e ainda usa a chave legada `all_35_apis_url`.
- `public_html/mcp.php` (`mcp_payment_required_result`) não emite opções estruturadas de recuperação (`recovery_options`) em falhas `insufficient_funds` ou `sandbox_rate_limited` (`429`).
- `public_html/admin.php` e `public_html/includes/admin_cockpit_view.php` não exibem o funil `/mcp`, embora o card `#x402scan-summary-card` no Resumo Executivo e os painéis da aba Audiência e Funil já forneçam o padrão visual exato.

## Goals / Non-Goals

**Goals:**
- Persistir o funil `/mcp` em `mcp_metrics.json` com Zero-PII, `flock(LOCK_EX)` atômico e resistência à rotação de `requests.jsonl` (10 MB).
- Fornecer 4–6 KPIs objetivos no `/admin` seguindo hierarquia `Hoje` / `Últimos 7 dias` / `Acumulado`, com taxa de conversão (`paid_calls_ok / (paid_calls_ok + challenges_402 + payment_failures)`), top tools e breakdown de falhas.
- Compartilhar um único helper puro (`public_html/services/payment_recovery.php`) entre `index.php` e `mcp.php` para emitir `recovery_options` consistentes em `402` (`insufficient_funds` / `payment_rejected`) e `429` (`sandbox_rate_limited`), sem quebrar clientes x402 v2 existentes.
- Reconciliar a spec `mcp-conversion` com o comportamento real em produção (`MCP_AUTO_TRIAL_DAILY_LIMIT = 0`, 38 tools / 36 serviços).

**Non-Goals:**
- Alterar `MCP_AUTO_TRIAL_DAILY_LIMIT` (permanece `0`).
- Rastrear sessões/IPs individuais em `mcp_metrics.json` (proibido por Zero-PII e cardinalidade).
- Alterar fluxos de checkout `pass.php` (escopo P1.2) ou SEO PT-BR (escopo P1.3).

## Decisions

### 1. Arquivo Zero-DB dedicado `mcp_metrics.json` (em vez de ler apenas `requests.jsonl`)
- **Decisão:** criar `GRID402_FILE_MCP_METRICS` (default `GRID402_PRIVATE_DIR . '/mcp_metrics.json'`) e gerenciá-lo via `public_html/services/mcp_metrics.php` usando `fopen('c+')` + `flock(LOCK_EX)` + `grid402_read_locked_json()` + `ftruncate`/`rewind`/`fwrite`/`fflush`.
- **Schema compactado e cardinalidade limitada:**
  ```json
  {
    "version": 1,
    "updated_at": "2026-12-26T03:00:00Z",
    "totals": {
      "initialize": 0,
      "tools_list": 0,
      "free_calls": 0,
      "paid_calls_ok": 0,
      "challenges_402": 0,
      "sandbox_calls": 0,
      "payment_failures": 0
    },
    "failure_categories": {
      "insufficient_funds": 0,
      "invalid_proof": 0,
      "sandbox_rate_limited": 0,
      "expired_authorization": 0,
      "replay_detected": 0,
      "settlement_unavailable": 0,
      "payment_rejected": 0,
      "other": 0
    },
    "tools": {
      "grid402_cnpj": { "free": 0, "challenges_402": 0, "paid_ok": 0, "sandbox": 0, "failures": 0 }
    },
    "daily": {
      "2026-12-26": {
        "initialize": 0,
        "tools_list": 0,
        "free_calls": 0,
        "paid_calls_ok": 0,
        "challenges_402": 0,
        "sandbox_calls": 0,
        "payment_failures": 0,
        "failure_categories": {}
      }
    }
  }
  ```
- **Racional:** `requests.jsonl` rotaciona em 10 MB (~poucos dias de alta varredura 402), perdendo o acumulado histórico e exigindo varredura linear a cada polling `/admin?api=stats`. Com `mcp_metrics.json`, a leitura do `/admin` é `O(1)` (`< 2 ms`) e resistente à rotação.
- **Poda e cardinalidade:** `daily` mantém no máximo 60 dias (`America/Sao_Paulo`). Nomes de tools são validados contra uma allowlist derivada das 38 tools conhecidas (`grid402_*`); qualquer valor fora dela é mapeado para `_unknown`. Categorias de falha usam allowlist fechada de 8 chaves (`insufficient_funds`, `invalid_proof`, `sandbox_rate_limited`, `expired_authorization`, `replay_detected`, `settlement_unavailable`, `payment_rejected`, `other`).
- **Normalização de falha:** `grid402_mcp_normalize_failure_category(string $category, string $reason, int $httpCode)` detecta `insufficient_funds` mesmo quando o facilitador envia `category: 'payment_rejected'` com `reason` contendo `insufficient_funds`, `insufficient balance` ou `insufficient funds`!
- **Backup:** adicionar `'mcp_metrics.json'` em `grid402_backup_allowlist()` (`backup_manager.php`), fora de `grid402_backup_pii_files()` (Zero-PII).

### 2. Helper compartilhado `public_html/services/payment_recovery.php`
- **Decisão:** extrair `grid402_build_payment_recovery_options(string $service, int $rawCost, int $statusCode, string $category, string $reason, ?int $retryAfter = null): array` e reutilizá-lo em `index.php` e `mcp.php`.
- **Estrutura retornada (aditiva, estável para agentes M2M):**
  - `reason_category`: `insufficient_funds` | `sandbox_rate_limited` | `invalid_proof` | `payment_rejected` | `other`
  - `http_status`: `402` | `429` | `400`
  - `retry_after_seconds`: inteiro opcional (em `429`)
  - `summary`: mensagem concisa e acionável em inglês (adequada para LLMs/agentes)
  - `recommended_actions`: lista ordenada com `id`, `label`, `type` (`switch_chain` | `session_pass_pix` | `session_pass_stripe` | `rapidapi` | `retry_proof`), `url` (quando aplicável) e `details`
  - `supported_chains`: lista dinâmica respeitando `grid402_is_solana_x402_enabled()` / `grid402_is_solana_public_enabled()`
  - `pricing_shortcuts`: `micro_pix_brl` (`R$ 4,90` / `50` créditos), `starter_pix_brl` (`R$ 12,00` / `400` créditos), `starter_stripe_usd` (`$5.00 USD` / `1,000` créditos) e `rapidapi_url`
- **REST (`index.php`):**
  - Passa a emitir `upgrade_to_production` e `recovery_options` não apenas em `400`/`429`, mas também em `402` quando `$isRecoverableFailure` (`insufficient_funds` ou `payment_rejected` após prova enviada — nunca inflando desafios 402 sem prova!).
  - Corrige `all_35_apis_url` → adiciona `all_36_apis_url` (e mantém `all_35_apis_url` temporariamente como alias? Não — vamos checar se algum teste referencia `all_35_apis_url` durante a implementação; se não, substituir diretamente).
- **MCP (`mcp.php`):**
  - `mcp_payment_required_result($id, $service, $rawCost, $reason = null, ?array $recovery = null)` mantém 100% do contrato atual (`_meta["x402/error"]`, `PAYMENT-REQUIRED`, `preview`), adiciona `_meta["grid402/recovery"]` quando `$recovery !== null` e acrescenta um bloco curto `Recovery:` no texto de resposta.
  - Em `mcpFailPayment`, calcula `$normalizedCategory` e envia `$recovery` para `insufficient_funds`, `payment_rejected` (`402`), `sandbox_rate_limited` (`429`) e `invalid_proof` (`400`).

### 3. UI e API do `/admin`
- **API `GET /admin?api=stats`:** inclui chave top-level `mcp_funnel` retornada por `grid402_get_mcp_funnel_summary()`, contendo:
  - `today`, `last_7d`, `total` (cada um com `initialize`, `tools_list`, `free_calls`, `paid_calls_ok`, `challenges_402`, `sandbox_calls`, `payment_failures`, `conversion_rate_pct`, `discovery_to_call_pct`)
  - `top_tools` (top 10 ordenados por `challenges_402 + paid_ok + free + failures`, excluindo zeradas)
  - `failure_categories` (`total` e `last_7d`)
  - `available` (`bool` — `true` se `mcp_metrics.json` existir, `false` se zeros honestos)
  - `updated_at`
- **Resumo Executivo (`#tab-resumo`):** card compacto `#mcp-summary-card` logo abaixo de `#x402scan-summary-card` exibindo 1 linha para os últimos 7 dias (`init · list · free · 402 · paid · conv%`) + botão/link para abrir a aba Audiência e Funil.
- **Audiência e Funil (`#tab-audiencia`):** painel `#panel-mcp-funnel` com alternador de janela (`Hoje`, `Últimos 7 dias`, `Acumulado` — padrão `Últimos 7 dias`), grade compacta de 6 KPIs (`initialize`, `tools/list`, `calls grátis`, `desafios 402`, `calls pagas`, `conversão 402→pago`), tabela compacta de Top Tools e tabela/lista de Falhas por Categoria (com destaque para `insufficient_funds` e `sandbox_rate_limited`), atualizado no polling JS existente de `GET /admin?api=stats`.

### 4. Logs estruturados Zero-PII em `requests.jsonl`
- Além do `mcp_metrics.json`, `mcp.php` registra `grid402_log_request()` com `service` = `mcp_initialize`, `mcp_tools_list`, `mcp_free_<tool>` (com `payment_source: 'free'`, `status: 200`, `method: 'POST'`) para permitir correlação por `X-Request-Id` sem afetar contadores financeiros de `metrics.json`.

## Risks / Trade-offs

- **[Contenção em `mcp_metrics.json` sob pico no `/mcp`]** → Seção crítica mínima (apenas incremento inteiro em array em memória + `ftruncate`/`fwrite` de poucos KB, `<1 ms`), zero lock aninhado com `metrics.json` ou `requests.jsonl`. Se `fopen`/`flock` falhar, falha silenciosa segura (nunca derruba a chamada MCP).
- **[Dupla contagem entre `metrics.json` e `mcp_metrics.json`]** → `mcp_metrics.json` é estritamente isolado para o canal `/mcp` (não soma em `metrics.json` nem em receita USDC); `initialize`, `tools/list` e `free_calls` não chamam `grid402_record_telemetry()`.
- **[Quebra de testes que comparam `mcp_payment_required_result` ou `grid402_backup_allowlist`]** → Todos os novos campos em JSON são estritamente aditivos; `tasks.md` inclui rodar toda a suíte PHP + Node MCP + OpenSpec strict.
- **[`mcp_metrics.json` inexistente logo após deploy]** → `grid402_get_mcp_funnel_summary()` retorna zeros honestos com `available: false` até o primeiro evento `/mcp`, sem HTTP 500 ou warnings PHP.

## Migration Plan

1. Deploy aditivo via `main` → CI → `deploy` (Hostinger), sem necessidade de migração manual: `mcp_metrics.json` é criado automaticamente no primeiro request ao `/mcp`.
2. Verificar no `/admin` (após primeiras requisições em produção) os KPIs `Hoje`/`7d`/`Acumulado` e o funcionamento do próximo backup diário incluindo `mcp_metrics.json`.
3. Rollback simples: reverter o commit na `main` (o arquivo `mcp_metrics.json` eventual fica inerte e não interfere em nenhum outro módulo).
