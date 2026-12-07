# Adicionar Motor de Automação da Campanha Orgânica (Autopilot)

## Why

Conforme definido em `openspec/prds/automacao-campanha-organica-autopilot.md`, a campanha de tráfego orgânico do Grid402 já possui estratégia, hub `/guias`, comparativos e kit de conteúdos, mas ainda exige execução manual recorrente. Automatizar a publicação diária em canais oficiais, o ping IndexNow pós-deploy, a auditoria semanal SEO/GEO e a renovação da fila via Gemini API garante constância orgânica contínua sem servidor adicional e sem expor o domínio a banimentos anti-spam.

## What Changes

- **Fila estruturada de 12 semanas e estado idempotente (`automation/organic/`):** criação de `queue.json` (12 semanas completas alinhadas ao calendário orgânico) e `state.json` (histórico auditável que impede duplicidade de publicações).
- **Motor publicador modular em Node.js ESM puro (`automation/organic/publish.mjs` + `adapters/*.mjs` + `lib/*.mjs`):** adaptadores sem dependências npm para LinkedIn, X/Twitter (OAuth 1.0a nativo + threads), Farcaster Neynar (threads), Dev.to (`canonical_url`), Hashnode GraphQL (`originalArticleURL`), Reddit em modo seguro via Telegram e boletim/alertas `401/403` no Telegram.
- **Auditoria SEO/GEO, IndexNow automático e auto-renovação Gemini (`automation/organic/seo_health.mjs`, `refill_queue.mjs`, `lib/guardrails.mjs`):** monitoramento semanal da saúde SEO/GEO em produção e renovação automática da fila via Gemini API sob guardrails abrindo Pull Request.
- **3 workflows GitHub Actions endurecidos (`.github/workflows/organic-autopilot.yml`, `organic-seo-health.yml`, `organic-queue-refill.yml`):** expressões `cron` validadas pelo `cron-doctor`, `ubuntu-24.04`, `timeout-minutes: 10`, `concurrency` seguro e commits de estado com `[skip ci]`.
- **Documentação de secrets e testes offline:** guia `docs/organic-campaign/AUTOPILOT-SETUP.md`, atualização de `.env.example` e suíte `tests/test_organic_autopilot.mjs` com servidores HTTP mock locais.

## Impact

- **Specs afetadas:** `organic-growth-campaign` *(delta `ADDED`)*
- **Arquivos criados/modificados:**
  - `automation/organic/` *(fila, estado, biblioteca, adaptadores, publicador, auditoria SEO e refill Gemini)*
  - `.github/workflows/organic-autopilot.yml`, `.github/workflows/organic-seo-health.yml`, `.github/workflows/organic-queue-refill.yml`
  - `docs/organic-campaign/AUTOPILOT-SETUP.md` e `.env.example`
  - `tests/test_organic_autopilot.mjs`
- **Fora de escopo:** bot postando automaticamente no Reddit, publicação de texto de IA sem Pull Request, credenciais hardcoded e mídia paga.
