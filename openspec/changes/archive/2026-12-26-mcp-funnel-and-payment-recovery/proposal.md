# Proposal

## Why

O `/mcp` é a segunda rota mais acessada do Grid402 na Hostinger (`~11%`), mas aparece zerado no `/admin` por falta de telemetria dedicada para `initialize`, `tools/list`, ferramentas gratuitas e funil `402 -> pago` por tool. Ao mesmo tempo, falhas reais de pagamento (`insufficient_funds` via facilitador `cdp`: 4 das 13 falhas recentes) e bloqueios pós-`429` no Sandbox (`947` acumulados) carecem de opções estruturadas e acionáveis de recuperação no `/mcp` e em `402 insufficient_funds` no REST.

## What Changes

- **Instrumentação Zero-DB do funil `/mcp`**: criar `public_html/services/mcp_metrics.php` (armazenado em `mcp_metrics.json` com `flock(LOCK_EX)` atômico e Zero-PII) e instrumentar `public_html/mcp.php` para contabilizar `initialize`, `tools/list`, `tools/call` gratuitas (`grid402_summary`, `grid402_verify`, `grid402_pass_balance`), desafios `402`, execuções `sandbox`, falhas por categoria fixa e conversões pagas (`channel === 'mcp'`) por tool e por dia (`America/Sao_Paulo`, retenção de 60 dias).
- **Backup Zero-PII**: incluir `mcp_metrics.json` em `grid402_backup_allowlist()` (`public_html/services/backup_manager.php`), mantendo-o fora de `grid402_backup_pii_files()`.
- **Recuperação estruturada de pagamento (`402` e `429`) em REST e `/mcp`**: criar helper compartilhado `grid402_build_payment_recovery_options()` para emitir opções aditivas de recuperação (`recovery_options` no REST e `_meta["grid402/recovery"]` + orientação legível no `/mcp`) quando houver `insufficient_funds` / `payment_rejected` (`402`) ou `sandbox_rate_limited` (`429`), mantendo `MCP_AUTO_TRIAL_DAILY_LIMIT = 0` e preservando integralmente o contrato `x402 v2` / `@x402/mcp`.
- **Reconciliação de baseline da spec `mcp-conversion`**: atualizar a especificação de `mcp-conversion` para refletir `MCP_AUTO_TRIAL_DAILY_LIMIT = 0` e a paridade real de **38 tools / 36 serviços** (resolvendo divergência com a spec antiga que citava `1` e `37 tools / 35 serviços`).
- **Observabilidade `/mcp` no cockpit `/admin`**: expor `mcp_funnel` (recortes **Hoje**, **Últimos 7 dias** e **Acumulado**) em `GET /admin?api=stats`, adicionar resumo compacto de 1 linha no **Resumo Executivo** e seção dedicada **Funil `/mcp`** na aba **Audiência e Funil** (KPIs, taxa de conversão, top tools `402`/pagas e breakdown de falhas).

## Capabilities

### New Capabilities
- *(nenhuma — todas as capacidades evoluem specs já existentes)*

### Modified Capabilities
- `mcp-conversion`: reconciliar `MCP_AUTO_TRIAL_DAILY_LIMIT = 0` e `38 tools / 36 serviços`, e exigir opções acionáveis de recuperação (`grid402/recovery` + alternativas multi-chain/Session Pass/RapidAPI) em respostas `402` (`insufficient_funds` / `payment_rejected`) e `429` (`sandbox_rate_limited`), além de registro de funil MCP.
- `admin-dashboard`: exigir exposição de `mcp_funnel` (`today`, `last_7d`, `total`) em `GET /admin?api=stats`, resumo de 1 linha no Resumo Executivo e card compacto dedicado **Funil `/mcp`** dentro da aba Audiência e Funil com cardinalidade limitada e Zero-PII.
- `zero-db-backup`: incluir `mcp_metrics.json` (Zero-PII) na allowlist de backup criptografado `grid402_backup_allowlist()`.

## Impact

- **Arquivos novos:** `public_html/services/mcp_metrics.php`, `public_html/services/payment_recovery.php` (ou helper em `config.php`/`x402.php` — detalhado em `design.md`), `tests/test_mcp_funnel_and_recovery.php`.
- **Arquivos alterados:** `public_html/config.php`, `public_html/mcp.php`, `public_html/index.php`, `public_html/services/backup_manager.php`, `public_html/admin.php`, `public_html/includes/admin_cockpit_view.php`, `public_html/logger.php` (se necessário para registro estruturado de `initialize`/`tools/list`/free tools).
- **APIs / Compatibilidade:** somente campos aditivos em JSON `402`/`429` e `/admin?api=stats`; zero breaking change em x402 v2, `@x402/mcp`, RapidAPI ou Session Pass.
- **Privacidade / Segurança:** Zero-PII estrito em `mcp_metrics.json` e `requests.jsonl` (nenhum IP bruto, email, token, assinatura ou payload base64).
