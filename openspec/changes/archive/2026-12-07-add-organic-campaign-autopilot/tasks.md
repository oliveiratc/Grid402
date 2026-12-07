## 1. Fila Estruturada de 12 Semanas e Estado Inicial
- [x] 1.1 Criar `automation/organic/queue.json` populado com as 12 semanas completas da campanha (LinkedIn PT-BR, X threads, Farcaster threads, Dev.to, Hashnode com `canonical_url` e lembretes seguros Reddit).
- [x] 1.2 Criar `automation/organic/state.json` inicial estruturado e pronto para persistência idempotente.

## 2. Biblioteca Compartilhada e Guardrails (`automation/organic/lib/`)
- [x] 2.1 Criar `automation/organic/lib/http.mjs` (wrapper `fetch` com timeout, override de endpoints via env para testes e sanitização de logs sem vazar tokens).
- [x] 2.2 Criar `automation/organic/lib/telegram.mjs` (disparo via Telegram Bot API para boletins diários/semanais, alertas `401/403` e lembretes Reddit).
- [x] 2.3 Criar `automation/organic/lib/guardrails.mjs` (validação determinística de schema, IDs únicos, `canonical_url`, bloqueio de QSA/CPF e preços/domínios legados).

## 3. Adaptadores Multi-Canal e Motor Publicador
- [x] 3.1 Criar adaptadores em `automation/organic/adapters/`: `linkedin.mjs`, `x.mjs` (OAuth 1.0a nativo + threads), `farcaster.mjs` (Neynar + threads), `devto.mjs`, `hashnode.mjs` e `reddit_telegram.mjs`.
- [x] 3.2 Criar `automation/organic/publish.mjs` suportando `--dry-run`, `--channel`, `--date`, `--queue`, `--state`, graceful skip, alerta `401/403`, atualização idempotente de `state.json` e resumo no Telegram.

## 4. Auditoria SEO/GEO e Auto-Renovação via Gemini API
- [x] 4.1 Criar `automation/organic/seo_health.mjs` verificando rotas SEO/GEO/Guias, `sitemap.xml`, `robots.txt` e `llms.txt` (zero `&`) e enviando boletim ao Telegram.
- [x] 4.2 Criar `automation/organic/refill_queue.mjs` verificando itens pendentes (`< 4`), chamando a Gemini API, validando via `guardrails.mjs` e anexando o novo lote de 4 semanas em `queue.json`.

## 5. Workflows GitHub Actions e Documentação Operacional
- [x] 5.1 Criar `.github/workflows/organic-autopilot.yml` (`17 12 * * 1-5`, `workflow_dispatch`, commit `[skip ci]` restrito a `state.json`).
- [x] 5.2 Criar `.github/workflows/organic-seo-health.yml` (ping IndexNow pós-deploy em arquivos SEO + cron semanal `23 11 * * 1` rodando `seo_health.mjs`).
- [x] 5.3 Criar `.github/workflows/organic-queue-refill.yml` (cron semanal `37 13 * * 0` rodando `refill_queue.mjs` e abrindo PR automático em `organic-refill/...` + alerta Telegram).
- [x] 5.4 Documentar todas as variáveis em `.env.example` e criar `docs/organic-campaign/AUTOPILOT-SETUP.md`.

## 6. Testes Automatizados Offline e Verificação
- [x] 6.1 Criar `tests/test_organic_autopilot.mjs` cobrindo todos os adaptadores, OAuth 1.0a, threads, `canonical_url`, graceful skip, `401/403`, idempotência, `seo_health.mjs`, `guardrails.mjs`/`refill_queue.mjs`, fila de 12 semanas e validação dos workflows YAML.
- [x] 6.2 Executar `node tests/test_organic_autopilot.mjs` e `php tests/test_organic_campaign_seo_geo.php` confirmando 0 falhas.
