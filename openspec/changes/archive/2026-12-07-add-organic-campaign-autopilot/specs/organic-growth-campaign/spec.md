## ADDED Requirements

### Requirement: Fila Estruturada de 12 Semanas e Estado Idempotente (`automation/organic/`)
O repositório MUST manter `automation/organic/queue.json` com 12 semanas de publicações estruturadas (LinkedIn, X, Farcaster, Dev.to, Hashnode e lembretes seguros Reddit) e `automation/organic/state.json` registrando o histórico por `id` para impedir reenvio de itens já publicados ou despachados.

#### Scenario: Integridade da fila de 12 semanas e bloqueio de duplicidade
- **GIVEN** o motor lendo `automation/organic/queue.json` e `automation/organic/state.json`
- **WHEN** a fila é validada e executada duas vezes para a mesma data
- **THEN** `queue.json` SHALL cobrir todas as 12 semanas (`week` 1 a 12) com IDs únicos e todos os itens `devto`/`hashnode` contendo `canonical_url` sob `https://grid402.online/`
- **AND** itens já marcados como `published` ou `dispatched_telegram` em `state.json` SHALL NOT ser reenviados na segunda execução.

### Requirement: Motor Publicador Modular Multi-Canal com Modo Seguro Reddit e Alertas Telegram
O sistema MUST prover `automation/organic/publish.mjs` e adaptadores Node.js ESM zero-dependências para LinkedIn, X API v2 (OAuth 1.0a + threads), Farcaster Neynar (threads), Dev.to, Hashnode e Reddit-safe (envio no Telegram), com suporte a `--dry-run`, graceful skip quando secret faltar e alerta Telegram em HTTP `401/403`.

#### Scenario: Publicação bem-sucedida em todos os canais oficiais e envio seguro do Reddit
- **GIVEN** itens vencidos na fila para `linkedin`, `x` (thread), `farcaster` (thread), `devto`, `hashnode` e `reddit` com credenciais configuradas
- **WHEN** `node automation/organic/publish.mjs` é executado
- **THEN** cada canal oficial SHALL chamar sua API com os cabeçalhos/assinaturas esperados (incluindo OAuth 1.0a no X, encadeamento de threads no X/Farcaster e `canonical_url` no Dev.to/Hashnode) e gravar `published` em `state.json`
- **AND** o item `reddit` SHALL ser entregue como rascunho pronto no Telegram com link do subreddit (sem postar via bot no Reddit) e gravar `dispatched_telegram` em `state.json`.

#### Scenario: Degradação graciosa sem secret e alerta de token expirado (401/403)
- **GIVEN** um canal sem secret configurado e outro canal cuja API retorna HTTP `401` ou `403`
- **WHEN** `node automation/organic/publish.mjs` é executado
- **THEN** o canal sem secret SHALL registrar `skipped_missing_secret` sem interromper os demais canais
- **AND** o canal com `401/403` SHALL registrar `auth_error` (permitindo retentativa futura) e incluir alerta explícito de renovação de token no boletim do Telegram.

### Requirement: Workflows GitHub Actions Endurecidos para Publicação Diária e Saúde SEO/GEO
O repositório MUST conter `.github/workflows/organic-autopilot.yml` (`17 12 * * 1-5`, commit de `state.json` com `[skip ci]`) e `.github/workflows/organic-seo-health.yml` (ping IndexNow pós-deploy em caminhos SEO + auditoria semanal `23 11 * * 1` via `automation/organic/seo_health.mjs` com boletim Telegram), ambos em `ubuntu-24.04` com `timeout-minutes` e `concurrency` seguros.

#### Scenario: Auditoria SEO/GEO valida produção e reporta no Telegram
- **GIVEN** `automation/organic/seo_health.mjs` apontado para o servidor do site
- **WHEN** executa a verificação completa de saúde SEO/GEO
- **THEN** SHALL verificar HTTP 200 nas rotas principais (`/guias`, LPs e comparativos), XML válido em `/sitemap.xml`, `Allow: /guias` em `/robots.txt` e ausência absoluta de `&` em `/llms.txt`, enviando o resumo estruturado ao Telegram.

#### Scenario: Workflows configurados com hardening e crons validados
- **GIVEN** os arquivos `.github/workflows/organic-autopilot.yml`, `organic-seo-health.yml` e `organic-queue-refill.yml`
- **WHEN** inspecionados
- **THEN** todos SHALL usar `runs-on: ubuntu-24.04`, `timeout-minutes`, `permissions` explícitos, `concurrency` com `cancel-in-progress: false` e expressões `cron` livres de picos à meia-noite (`0 0`).

### Requirement: Auto-Renovação da Fila via Gemini API com Guardrails e Pull Request Automático
O sistema MUST prover `automation/organic/refill_queue.mjs`, `automation/organic/lib/guardrails.mjs` e `.github/workflows/organic-queue-refill.yml` (`37 13 * * 0`) para gerar um novo lote de 4 semanas via Gemini API quando restarem menos de 4 itens pendentes, validando cada item com guardrails anti-alucinação e abrindo Pull Request automático.

#### Scenario: Geração de lote com guardrails bloqueia violações e aceita lote válido
- **GIVEN** uma fila com menos de 4 itens pendentes e resposta da Gemini API
- **WHEN** `refill_queue.mjs` valida o lote retornado por `lib/guardrails.mjs`
- **THEN** lotes contendo promessas de QSA/CPF de sócios, domínios legados (`grid402.com.br`), preços legados (`0.0005`) ou `devto`/`hashnode` sem `canonical_url` SHALL ser rejeitados com erro explícito
- **AND** lotes válidos SHALL ser anexados a `queue.json` com IDs únicos sem sobrescrever itens existentes, prontos para abertura de Pull Request automático.

### Requirement: Guia Operacional de Secrets e Suíte de Testes Automatizados Offline
O repositório MUST documentar todas as variáveis de automação em `.env.example` e `docs/organic-campaign/AUTOPILOT-SETUP.md` (sem credenciais reais) e prover `tests/test_organic_autopilot.mjs` testando todos os adaptadores, guardrails, `seo_health.mjs` e `refill_queue.mjs` via servidores HTTP mock locais.

#### Scenario: Execução completa da suíte offline de testes do Autopilot
- **GIVEN** o ambiente local com Node.js 20+ sem acesso a APIs externas de redes sociais
- **WHEN** o operador executa `node tests/test_organic_autopilot.mjs`
- **THEN** todos os testes de adaptadores, threads, `canonical_url`, graceful skip, alerta `401/403`, idempotência, `seo_health.mjs`, guardrails/refill e workflows YAML SHALL passar com código de saída `0`.
