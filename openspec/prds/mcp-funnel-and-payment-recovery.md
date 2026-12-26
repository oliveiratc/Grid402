# PRD — Instrumentação do Funil `/mcp` e Recuperação Acionável de Pagamentos M2M (P1.1)

**Data:** 26/12/2026  
**Change OpenSpec:** `mcp-funnel-and-payment-recovery`  
**Skills aplicadas:** `observability-and-instrumentation`, `paywall-upgrade-cro`, `kpi-dashboard-design`, `grid402`, `openspec-propose`

---

## 1. Contexto e Problema

O cruzamento entre Hostinger Analytics (19–25/12/2026), Portal Admin (`/admin`), Google Search Console e Bing Webmaster Tools revelou três pontos cegos e vazamentos no canal M2M:

1. **Cegueira no funil `/mcp`:** `/mcp` é a **2ª rota mais acessada** na Hostinger (`~11%` das visualizações), porém no `/admin` aparece como `MCP Server (/mcp e stdio): 0 (0%)`, sem nenhuma visão de `initialize`, `tools/list`, `tools/call` gratuitos, desafios `402` por tool ou conversões atribuídas ao canal MCP (`channel === 'mcp'`).
2. **Abandono silencioso em `insufficient_funds`:** das 13 falhas reais registradas em `payment_failures.json` (13–23/12), **4 foram `insufficient_funds`** via facilitador `cdp` (`prediction-markets`, `cnpj`, `compliance`, `forex`). Em REST (`index.php`), `upgrade_to_production` é emitido em `400`/`429`, mas **não** em `402 payment_rejected`/`insufficient_funds`. Em `/mcp` (`mcp.php`), `mcp_payment_required_result` omite opções estruturadas de recuperação para `402` e `429`.
3. **Atrito pós-`429` no Sandbox:** há `1.163` usos acumulados de Sandbox (`74%` das origens de pagamento) e **`947` bloqueios HTTP `429`** (`3 req/dia` por IP), sem payload estruturado padronizado de recuperação em `/mcp` e com rótulo legado `all_35_apis_url` em `index.php`.

**Conflito identificado com spec existente:** `openspec/specs/mcp-conversion/spec.md` ainda registra `MCP_AUTO_TRIAL_DAILY_LIMIT = 1` e `37 tools / 35 serviços`, enquanto o código de produção vigente opera com **`MCP_AUTO_TRIAL_DAILY_LIMIT = 0`** e **`38 tools / 36 serviços`**. Decisão confirmada: **manter `MCP_AUTO_TRIAL_DAILY_LIMIT = 0`**, preservando proteção contra abuso e documentando a reconciliação na delta spec.

---

## 2. Objetivos e Métricas de Sucesso

1. Responder às **4 perguntas operacionais** do canal `/mcp` diretamente no `/admin` (Hoje, Últimos 7 dias e Acumulado — fuso `America/Sao_Paulo`):
   - Quantos clientes iniciam `initialize` → listam `tools/list` → chamam ferramentas (`grátis` vs `pagas`)?
   - Quais tools geram mais desafios `HTTP 402` e mais chamadas pagas?
   - Quantas falhas ocorrem por categoria (`insufficient_funds`, `invalid_proof`, `sandbox_rate_limited`, `payment_rejected`, outros)?
   - Qual é a taxa de conversão de chamadas pagáveis → pagas no canal `/mcp`?
2. Fornecer caminho imediato de recuperação sem quebrar clientes x402 v2 / `@x402/mcp` em respostas `402 insufficient_funds` (e demais `payment_rejected`) e `429 sandbox_rate_limited`, tanto em REST quanto em `/mcp`.
3. Persistência 100% **Zero-DB / Zero-PII**, resistente à rotação de 10 MB de `requests.jsonl`, incluída na allowlist de backup criptografado (`backup_manager.php`).

---

## 3. Decisões Arquiteturais Confirmadas

| Decisão | Escolha Aprovada |
|---|---|
| Localização no `/admin` | Seção/card compacto dedicado a `/mcp` dentro da aba **Audiência e Funil** + resumo rápido de 1 linha no **Resumo Executivo** |
| Persistência | Arquivo Zero-DB dedicado **`mcp_metrics.json`** com `flock(LOCK_EX)` atômico (e allowlist de backup Zero-PII) + log estruturado em `requests.jsonl` com `X-Request-Id` |
| Auto-trial no `/mcp` | Manter **`MCP_AUTO_TRIAL_DAILY_LIMIT = 0`** (proteção anti-abuso) |
| Recuperação `402`/`429` | Enriquecer REST (`index.php`) e `/mcp` (`mcp.php`) com objeto estruturado **`recovery_options`** (multi-chain USDC Base/Polygon/Arbitrum/Solana + Session Pass Stripe USD / Pix BRL + RapidAPI), mantendo compatibilidade retroativa com x402 v2 |
| Janelas no card `/mcp` | **Hoje + Últimos 7 dias + Acumulado** (`America/Sao_Paulo`) |

---

## 4. Escopo

### Dentro do escopo
- Novo módulo leve `public_html/services/mcp_metrics.php` (Zero-DB, `flock(LOCK_EX)`, Zero-PII, cardinalidade limitada para nomes de tools/categorias, retenção de 60 dias em séries diárias, janelas `today`, `last_7d`, `total`).
- Instrumentação em `public_html/mcp.php` para: `initialize`, `tools/list`, `tools/call` gratuitas (`grid402_summary`, `grid402_verify`, `grid402_pass_balance`), `tools/call` pagas (desafio `402`, sandbox `200`, falha por categoria, sucesso comercial/pass).
- Inclusão de `mcp_metrics.json` em `grid402_backup_allowlist()` (Zero-PII → também replicado nos backups off-site Telegram/GitHub) e em `config.php` (`GRID402_FILE_MCP_METRICS`).
- Helper compartilhado de `recovery_options` (multi-chain USDC + Session Pass Stripe USD `$5`, Pix Micro `R$ 4,90` e Starter `R$ 12` + RapidAPI) acionado em `insufficient_funds` / `payment_rejected` (`402`) e `sandbox_rate_limited` (`429`) em `index.php` e `mcp.php`.
- Correção do rótulo legado `all_35_apis_url` → `all_36_apis_url` (mantendo alias se necessário? Não — verificar testes antes; se nenhum teste exigir o nome antigo, atualizar ou manter ambos para compatibilidade!).
- Exposição de `mcp_funnel` no endpoint `GET /admin?api=stats`, resumo de 1 linha no **Resumo Executivo** e card compacto **Funil `/mcp`** na aba **Audiência e Funil** (em `admin_cockpit_view.php` + polling JS em `admin.php`).
- Bateria de testes automatizados (unitário + concorrência `flock` + HTTP `/mcp` + REST `402`/`429` + `/admin?api=stats` + backup allowlist).

### Fora do escopo (outras frentes)
- Auditoria/redesign de `pass.php` (Mercado Pago Pix / Stripe Checkout) — **P1.2**.
- SEO PT-BR (`/api-dias-uteis-anbima`, `/api-cnpj`, `/api-sancoes-cgu`) e Bing Site Scan — **P1.3**.
- Novos guias técnicos em inglês, política `Bytespider`/`CCBot` e rate-limit geral de `402` — **P2**.
- Ativar auto-trial gratuito no `/mcp` (mantido em `0` por decisão do usuário).

---

## 5. Riscos e Mitigações

- **Cardinalidade / crescimento de `mcp_metrics.json`:** nomes de tools desconhecidos são agrupados em `_unknown` e chaves de categoria de falha vêm de uma allowlist fixa (`insufficient_funds`, `invalid_proof`, `sandbox_rate_limited`, `expired_authorization`, `replay_detected`, `settlement_unavailable`, `payment_rejected`, `other`). Séries diárias podadas para no máximo 60 dias.
- **Concorrência sob rajadas no `/mcp`:** leitura e gravação usam o mesmo `fopen('c+')` + `flock(LOCK_EX)` + `grid402_read_locked_json` + `ftruncate`/`rewind`/`fwrite`/`fflush` já validado no projeto; nenhum lock duplo simultâneo.
- **Quebra de clientes `@x402/mcp`:** `recovery_options` é **aditivo** (`_meta["grid402/recovery"]` e bloco no texto legível no `/mcp`; campo `recovery_options` + `upgrade_to_production` no JSON REST), preservando integralmente `x402Version`, `accepts[]`, `PAYMENT-REQUIRED` e `_meta["x402/error"]`.
- **Vazamento de PII:** nenhum IP, email, token `pass_g402_*`, assinatura ou payload base64 é salvo em `mcp_metrics.json`.
