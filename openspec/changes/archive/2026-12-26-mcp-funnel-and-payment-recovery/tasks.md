# Tasks

## 1. Fundação Zero-DB e Backup do Funil `/mcp`

- [x] 1.1 Definir `GRID402_FILE_MCP_METRICS` em `public_html/config.php` (`GRID402_PRIVATE_DIR . '/mcp_metrics.json'`) e verificar sintaxe com `php -l public_html/config.php`.
- [x] 1.2 Implementar `public_html/services/mcp_metrics.php` com gravação atômica via `fopen('c+')` + `flock(LOCK_EX)` + `grid402_read_locked_json()`, allowlist fechada de categorias de falha e tools (desconhecidas → `_unknown`), normalização de `insufficient_funds`, poda de 60 dias (`America/Sao_Paulo`), resumo `today` / `last_7d` / `total` (com zeros honestos quando ausente) e testes unitários/concorrência em `tests/test_mcp_funnel_and_recovery.php`.
- [x] 1.3 Incluir `'mcp_metrics.json'` em `grid402_backup_allowlist()` (`public_html/services/backup_manager.php`), mantendo-o fora de `grid402_backup_pii_files()`, e verificar via asserção em `tests/test_mcp_funnel_and_recovery.php`.

## 2. Helper Compartilhado e Recuperação Acionável (`402` / `429`)

- [x] 2.1 Criar `public_html/services/payment_recovery.php` com `grid402_build_payment_recovery_options()` (multi-chain USDC respeitando flags Solana, Session Pass Stripe USD `$5`, Pix Micro `R$ 4,90` e Starter `R$ 12`, RapidAPI e `retry_after_seconds` em `429`) e validar todos os cenários (`insufficient_funds`, `sandbox_rate_limited`, `invalid_proof`, `payment_rejected`) em `tests/test_mcp_funnel_and_recovery.php`.
- [x] 2.2 Integrar `recovery_options` e `upgrade_to_production` em `public_html/index.php` para respostas `402` com falha recuperável (`insufficient_funds` / `payment_rejected` após prova enviada) e `429` (`sandbox_rate_limited`), corrigir `all_35_apis_url` para `all_36_apis_url` (checagem prévia em testes) e validar via chamadas HTTP locais em `tests/test_mcp_funnel_and_recovery.php`.

## 3. Instrumentação e Recuperação no Servidor `/mcp`

- [x] 3.1 Instrumentar `public_html/mcp.php` para registrar `initialize`, `tools/list`, `tools/call` gratuitas (`grid402_summary`, `grid402_verify`, `grid402_pass_balance`), desafios `402`, execuções `sandbox`, falhas por categoria normalizada e conversões pagas (`paid_ok`) em `mcp_metrics.json` + logs estruturados Zero-PII (`requests.jsonl`) com `X-Request-Id`, sem alterar `MCP_AUTO_TRIAL_DAILY_LIMIT = 0`.
- [x] 3.2 Atualizar `mcp_payment_required_result()` em `public_html/mcp.php` para emitir `_meta["grid402/recovery"]` e seção textual `Recovery:` em `insufficient_funds`, `payment_rejected`, `invalid_proof` e `sandbox_rate_limited` (`429`), preservando `_meta["x402/error"]`, `PAYMENT-REQUIRED` e `preview`, e verificar via testes HTTP locais em `tests/test_mcp_funnel_and_recovery.php` + `node mcp/test_mcp.mjs`.

## 4. Cockpit `/admin` (`mcp_funnel` + UI + Polling)

- [x] 4.1 Expor `mcp_funnel` (`today`, `last_7d`, `total`, `top_tools`, `failure_categories`, `available`, `updated_at`) em `GET /admin?api=stats` e no render inicial de `public_html/admin.php`, garantindo resposta HTTP 200 com zeros honestos quando `mcp_metrics.json` não existe e verificar em `tests/test_mcp_funnel_and_recovery.php`.
- [x] 4.2 Adicionar o card compacto de 1 linha `#mcp-summary-card` no **Resumo Executivo** (`#tab-resumo`) e o painel dedicado `#panel-mcp-funnel` na aba **Audiência e Funil** (`#tab-audiencia`) em `public_html/includes/admin_cockpit_view.php` com alternância `Hoje` / `Últimos 7 dias` / `Acumulado`, 6 KPIs, tabela de top tools, breakdown de falhas e atualização dinâmica no polling JS de `admin.php`; verificar acessibilidade semântica e ausência de erro PHP/JS.

## 5. Verificação Integrada e Empacotamento

- [x] 5.1 Executar a bateria completa (`php -l`, `tests/test_mcp_funnel_and_recovery.php`, `tests/test_maturity_and_m2m_controls.php`, `tests/test_concurrency_and_load.php`, `tests/test_session_pass_statement.php`, `tests/test_agentkit_integration.php`, `tests/test_e2e_full.php`, `node mcp/test_mcp.mjs`, `npx -y @fission-ai/openspec@latest validate --all --strict`) e gerar `dist/grid402_hostinger_deploy.zip` via `scripts/package_deploy.ps1`.
- [x] 5.2 Garantir ausência de PII e de segredos em `mcp_metrics.json`, `requests.jsonl` e respostas de erro `402`/`429` (checagem direta nos outputs de teste).

## Workflow follow-up

- Apresentar o diff e evidências dos testes ao usuário após a implementação.
- Após validação final (e deploy quando solicitado), arquivar a change `mcp-funnel-and-payment-recovery` com `openspec archive`.
