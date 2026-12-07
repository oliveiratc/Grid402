# Design Técnico: Motor de Automação da Campanha Orgânica (Autopilot)

## 1. Estrutura de Arquivos (`automation/organic/`)

```text
automation/organic/
├── queue.json                 # Fila estruturada de 12 semanas (LinkedIn, X, Farcaster, Dev.to, Hashnode, Reddit-safe)
├── state.json                 # Estado idempotente persistido no repositório (commitado com [skip ci])
├── lib/
│   ├── http.mjs               # Wrapper fetch com timeout, sanitização de logs e base URLs sobreescrevíveis p/ testes
│   ├── telegram.mjs           # Envio para Telegram Bot API (boletins, alertas 401/403 e lembretes Reddit)
│   └── guardrails.mjs         # Validação determinística anti-alucinação para fila e lotes gerados pela Gemini API
├── adapters/
│   ├── linkedin.mjs           # LinkedIn Posts API (/rest/posts) via OAuth Bearer + author URN
│   ├── x.mjs                  # X API v2 (/2/tweets) com OAuth 1.0a HMAC-SHA1 nativo (node:crypto) + threads
│   ├── farcaster.mjs          # Neynar API v2 (/v2/farcaster/cast) + threads encadeadas por parent hash
│   ├── devto.mjs              # Dev.to REST API (/api/articles) preservando canonical_url
│   ├── hashnode.mjs           # Hashnode GraphQL API (publishPost) preservando originalArticleURL
│   └── reddit_telegram.mjs    # Modo seguro Reddit: envia post completo + subreddit + link de submissão no Telegram
├── publish.mjs                # Orquestrador CLI (--dry-run, --channel, --date, --queue, --state)
├── seo_health.mjs             # Auditoria SEO/GEO de produção (rotas 200, sitemap XML, robots.txt, llms.txt sem &)
└── refill_queue.mjs           # Auto-renovação da fila via Gemini API (<4 pendentes) com guardrails determinísticos
```

## 2. Máquina de Estados e Idempotência (`state.json`)

Cada entrada em `state.json.items[id]` registra:
- `status`:
  - `published` — publicado com sucesso na API oficial (nunca reenviado);
  - `dispatched_telegram` — lembrete seguro do Reddit enviado ao Telegram (nunca reenviado);
  - `skipped_missing_secret` — secret do canal ausente (permite publicação futura assim que o secret for cadastrado);
  - `auth_error` — API retornou HTTP `401` ou `403` (dispara alerta no Telegram e permite retentativa após renovação do token);
  - `failed` — erro transitório de rede/HTTP `429`/`5xx` (permite retentativa na próxima execução).
- `channel`, `external_id`, `external_url`, `updated_at`, `error` (mensagem sanitizada, nunca contendo tokens).

## 3. Contratos dos Adaptadores e Testabilidade Offline

- **Override de Endpoints para Testes:** a variável de ambiente opcional `GRID402_AUTOPILOT_ENDPOINTS_JSON` permite apontar qualquer adaptador (`linkedin`, `x`, `farcaster`, `devto`, `hashnode`, `telegram`, `gemini`, `site`) para um servidor `http://127.0.0.1:<porta>` durante `tests/test_organic_autopilot.mjs`, garantindo 100% de cobertura sem chamadas externas.
- **OAuth 1.0a nativo para X API v2 (`adapters/x.mjs`):** assina `POST /2/tweets` usando `node:crypto` (`createHmac('sha1', ...)`), `oauth_nonce`, `oauth_timestamp` e encoding RFC 3986 sem nenhuma dependência externa. Para threads (`payload.posts` array), envia o primeiro tweet e encadeia os seguintes via `reply: { in_reply_to_tweet_id }`.
- **Threads no Farcaster (`adapters/farcaster.mjs`):** envia o primeiro cast via `POST /v2/farcaster/cast` com `x-api-key` e `signer_uuid`, encadeando os seguintes via `parent: previousHash`.
- **Canonical URL obrigatória (`adapters/devto.mjs` e `adapters/hashnode.mjs`):** todo artigo técnico exige `canonical_url` começando com `https://grid402.online/guias/` (validado por `guardrails.mjs`).

## 4. Workflows GitHub Actions e Validação `cron-doctor`

Todas as expressões `cron` foram validadas com `cron-doctor` (`valid: true`, sem picos à meia-noite `0 0`, sem armadilhas de OR-semantics):

| Workflow | Trigger | Cron (UTC → BRT) | Permissões |
|---|---|---|---|
| `organic-autopilot.yml` | `schedule` + `workflow_dispatch` | `17 12 * * 1-5` (09:17 BRT seg–sex) | `contents: write` (restrito a `state.json` com `[skip ci]`) |
| `organic-seo-health.yml` | `push` (paths SEO em `public_html/`) + `schedule` + `workflow_dispatch` | `23 11 * * 1` (08:23 BRT segundas) | `contents: read` |
| `organic-queue-refill.yml` | `schedule` + `workflow_dispatch` | `37 13 * * 0` (10:37 BRT domingos) | `contents: write`, `pull-requests: write` |

- `concurrency`: cada workflow define `group: ${{ github.workflow }}` com `cancel-in-progress: false` para impedir escrita concorrente em `state.json`.
- `runs-on: ubuntu-24.04` e `timeout-minutes: 10` em todos os jobs.

## 5. Guardrails Determinísticos de Auto-Renovação (`lib/guardrails.mjs`)

Antes de gravar qualquer lote gerado pela Gemini API em `queue.json` (no PR `organic-refill/*`), `validateQueueBatch(items, existingIds)` bloqueia automaticamente se:
- Houver ID duplicado, canal fora da lista permitida (`linkedin`, `x`, `farcaster`, `devto`, `hashnode`, `reddit`) ou data inválida (`YYYY-MM-DD`);
- Qualquer texto sugerir retorno de QSA ou CPF de sócios (ex.: `/\bretorna\w*\s+(qsa|cpf)/i`, `/\binclui\s+(qsa|cpf\s+d[eo]s?\s+s[oó]cios)/i`);
- Algum artigo `devto`/`hashnode` não tiver `canonical_url` iniciando em `https://grid402.online/`;
- Alguma URL contiver domínios legados (`grid402.com.br`) ou preços legados (`0.0005`).
