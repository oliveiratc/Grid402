# PRD: Motor de Automação da Campanha Orgânica (Autopilot) do Grid402

**Status:** Aprovado  
**Data:** 2026-12-07  
**Autor:** Thiago Campos + Agente  

---

## 1. Contexto e problema

O **Grid402** (`https://grid402.online`) já conta com a infraestrutura editorial e estratégica da campanha orgânica (hub `/guias`, 6 LPs PT-BR, 3 LPs EN com Stripe USD \$5, 3 páginas comparativas, loop `/growth`, `sitemap.xml`, `llms.txt`, calendário de 12 semanas e kit de conteúdos em `docs/organic-campaign/`).

No entanto, a execução semanal (publicar posts em LinkedIn, X/Twitter, Farcaster, Dev.to e Hashnode, enviar alertas de Reddit, disparar IndexNow após mudanças de SEO, auditar a saúde das páginas em produção e renovar a fila após 12 semanas) ainda depende de ação manual recorrente. O objetivo desta iniciativa é transformar a campanha orgânica em um **motor 100% automatizado via GitHub Actions + Node.js nativo + Telegram**, com **modo modular por secret**, **idempotência auditável** e **proteção anti-banimento** para o domínio `grid402.online`.

---

## 2. Objetivos

- **Automatizar a publicação diária multi-canal:** executar de segunda a sexta (`17 12 * * 1-5` UTC = 09:17 BRT) via GitHub Actions com adaptadores oficiais para **LinkedIn**, **X/Twitter** (com threads), **Farcaster** (Neynar, com threads), **Dev.to** e **Hashnode** (preservando `canonical_url` para `/guias/...`), além de envio seguro de lembrete pronto para **Reddit** no Telegram.
- **Garantir idempotência e operação sem infra extra:** manter fila estruturada de 12 semanas em `automation/organic/queue.json` e estado persistido em `automation/organic/state.json` (commitado automaticamente com `[skip ci]`), assegurando zero duplicidade de publicações.
- **Automatizar SEO/GEO e IndexNow:** disparar IndexNow automaticamente em pushes de arquivos SEO na `main` e rodar auditoria semanal de produção (`23 11 * * 1` UTC = 08:23 BRT) com boletim no Telegram.
- **Auto-renovar a fila com segurança via Gemini API:** monitorar semanalmente (`37 13 * * 0` UTC = 10:37 BRT) e, quando restarem `< 4` itens pendentes (com `GEMINI_API_KEY` configurado), gerar novo lote de 4 semanas validado por guardrails determinísticos e abrir um **Pull Request automático** avisando no Telegram.
- **Garantir confiabilidade 100% testável offline:** validar todos os adaptadores, guardrails, idempotência e workflows com servidores HTTP mock locais (`tests/test_organic_autopilot.mjs`) sem depender de chamadas reais a APIs externas.

---

## 3. Não objetivos (fora do escopo)

- **Bot automático postando direto no Reddit:** explicitamente proibido pelo risco elevado de banimento da conta e do domínio `grid402.online` em subreddits técnicos (`r/mcp`, `r/n8n`, `r/webdev`).
- **Publicação automática de texto gerado por IA sem revisão:** o job de auto-renovação via Gemini API abre sempre um **Pull Request** protegido por guardrails, nunca publica direto na rede social sem merge.
- **Credenciais ou tokens no código-fonte:** todo segredo reside exclusivamente em GitHub Secrets / variáveis de ambiente locais fora do Git.
- **Automação clandestina por browser headless / scraping de redes sociais:** todos os canais utilizam exclusivamente APIs oficiais.
- **Mídia paga (Google/Meta/LinkedIn Ads)** ou canais fora da estratégia aprovada (YouTube/TikTok/Instagram).

---

## 4. Público-alvo e personas

1. **Operador Solo do Grid402:** configura os GitHub Secrets uma única vez (podendo ativar canal por canal gradualmente), acompanha o resumo de execuções e eventuais alertas de token expirado (`401/403`) no Telegram e aprova PRs mensais de renovação da fila.
2. **Audiências Orgânicas (PT-BR 70% / EN 30%):** recebem publicações consistentes e pontuais em LinkedIn, X/Twitter, Farcaster, Dev.to e Hashnode sem repetições acidentais nem links quebrados.

---

## 5. Histórias de usuário

- **HU01 (Publicação diária automática):** Como operador do Grid402, quero que o GitHub Actions leia `automation/organic/queue.json` de segunda a sexta às 09:17 BRT, publique automaticamente todos os itens vencidos nos canais com secret configurado e registre cada publicação em `automation/organic/state.json` para nunca duplicar.
- **HU02 (Modo modular e alerta de token expirado):** Como operador ativando um canal de cada vez, quero que canais sem secret configurado sejam pulados graciosamente (`skipped_missing_secret`) sem quebrar os outros canais, e que qualquer retorno HTTP `401/403` dispare alerta explícito no Telegram avisando qual token precisa ser renovado.
- **HU03 (Reddit seguro via Telegram):** Como operador evitando banimento no Reddit, quero receber no Telegram na data agendada o post técnico completo, título, subreddit-alvo e link direto de submissão, marcado em `state.json` como `dispatched_telegram`.
- **HU04 (SEO/GEO e IndexNow automático):** Como operador publicando novos guias ou LPs na `main`, quero que o IndexNow seja disparado automaticamente e que toda segunda-feira às 08:23 BRT um job audite todas as rotas SEO/GEO em produção (`200`, `sitemap.xml`, `robots.txt`, `llms.txt` sem `&`) enviando o resumo no Telegram.
- **HU05 (Auto-renovação segura da fila):** Como operador que não quer deixar a campanha parar após 12 semanas, quero que o job dominical detecte `< 4` itens pendentes, gere um lote de 4 semanas via Gemini API sob guardrails (sem QSA/CPF, preços oficiais, links válidos) e abra um Pull Request automático avisando no Telegram.
- **HU06 (Simulação segura):** Como operador testando o motor antes de ligar os secrets, quero acionar `workflow_dispatch` com `dry_run=true` (ou `node automation/organic/publish.mjs --dry-run`) e validar exatamente o que seria publicado sem enviar nada às redes.

---

## 6. Requisitos funcionais

| ID | Requisito | Prioridade |
|---|---|---|
| **RF01** | **Fila Estruturada de 12 Semanas (`automation/organic/queue.json`) e Estado Idempotente (`automation/organic/state.json`):** Criar fila JSON validada cobrindo as 12 semanas da campanha (LinkedIn PT-BR, threads X/Twitter, threads Farcaster, artigos Dev.to e Hashnode com `canonical_url` para `/guias/...`, e lembretes seguros Reddit), cada item com `id` único, `week`, `scheduled_for` (`YYYY-MM-DD`), `channel`, `lang` e `payload`. `state.json` registra `id`, `channel`, `status` (`published`, `dispatched_telegram`, `skipped_missing_secret`, `auth_error`, `failed`), `external_id`, `published_at` e `error`, bloqueando reenvio apenas de itens já concluídos (`published` ou `dispatched_telegram`). | Must |
| **RF02** | **Motor Publicador Modular ESM Zero-Dependências (`automation/organic/publish.mjs` + `adapters/*.mjs` + `lib/*.mjs`):** Implementar adaptadores puros em Node.js 20+ (usando `fetch` e `node:crypto` nativos): `linkedin.mjs` (Posts API `/rest/posts`), `x.mjs` (X API v2 com OAuth 1.0a HMAC-SHA1 nativo e encadeamento de threads), `farcaster.mjs` (Neynar API v2 com encadeamento via `parent`), `devto.mjs` (`/api/articles` com `canonical_url`), `hashnode.mjs` (GraphQL `publishPost` com `originalArticleURL`), `reddit_telegram.mjs` (envio pronto no Telegram) e `lib/telegram.mjs` (boletim consolidado + alertas `401/403`). Suportar flags `--dry-run`, `--channel=<canal>`, `--date=YYYY-MM-DD` e override de base URLs para testes offline. | Must |
| **RF03** | **Auditoria SEO/GEO e IndexNow Automático (`automation/organic/seo_health.mjs` + `.github/workflows/organic-seo-health.yml`):** Workflow acionado em `push` na `main` (quando alterar `public_html/sitemap.xml`, `public_html/guides.php`, `public_html/includes/guides_catalog.php` ou `public_html/seo_landing.php`) executando `php scripts/ping_indexnow.php`, e em `schedule: '23 11 * * 1'` (+ `workflow_dispatch`) executando `seo_health.mjs` para verificar HTTP 200 nas rotas SEO/GEO/Guias, XML válido em `sitemap.xml`, `Allow: /guias` em `robots.txt` e zero `&` em `llms.txt`, enviando o relatório no Telegram. | Must |
| **RF04** | **Workflow Publicador Diário Endurecido (`.github/workflows/organic-autopilot.yml`):** Configurar `schedule: '17 12 * * 1-5'` e `workflow_dispatch` (`dry_run`, `channel`, `force_date`), `runs-on: ubuntu-24.04`, `timeout-minutes: 10`, `concurrency` com `cancel-in-progress: false`, `permissions: { contents: write }` e commit automático restrito a `automation/organic/state.json` com mensagem contendo `[skip ci]` apenas quando o arquivo mudar. | Must |
| **RF05** | **Auto-Renovação da Fila via Gemini API com Guardrails (`automation/organic/refill_queue.mjs` + `lib/guardrails.mjs` + `.github/workflows/organic-queue-refill.yml`):** Workflow em `schedule: '37 13 * * 0'` (+ `workflow_dispatch` com `force_refill` e `dry_run`) que verifica quantos itens pendentes restam em `queue.json`; quando `< 4` (ou `force_refill=true`) e `GEMINI_API_KEY` existir, solicita novo lote de 4 semanas via Gemini REST API, valida cada item com `lib/guardrails.mjs` (rejeitando `QSA`, `CPF de sócio`, links fora de `https://grid402.online`, IDs duplicados ou schema inválido), grava o lote em branch `organic-refill/<data>`, abre Pull Request automático via GitHub CLI/API e notifica no Telegram. | Must |
| **RF06** | **Documentação de Configuração e Variáveis (`.env.example` + `docs/organic-campaign/AUTOPILOT-SETUP.md`):** Documentar todas as variáveis de ambiente / GitHub Secrets (`LINKEDIN_ACCESS_TOKEN`, `LINKEDIN_AUTHOR_URN`, `X_API_KEY`, `X_API_SECRET`, `X_ACCESS_TOKEN`, `X_ACCESS_TOKEN_SECRET`, `NEYNAR_API_KEY`, `NEYNAR_SIGNER_UUID`, `DEVTO_API_KEY`, `HASHNODE_TOKEN`, `HASHNODE_PUBLICATION_ID`, `GEMINI_API_KEY`, `GRID402_TELEGRAM_BOT_TOKEN`, `GRID402_TELEGRAM_CHAT_ID`), passo a passo de obtenção, renovação de tokens e execução de `--dry-run`. | Must |
| **RF07** | **Suíte de Testes Offline (`tests/test_organic_autopilot.mjs`):** Validar com servidores HTTP mock locais (`node:http`) todos os 6 adaptadores (incluindo assinatura OAuth 1.0a e encadeamento de threads no X/Farcaster), `canonical_url` no Dev.to/Hashnode, envio Reddit→Telegram, graceful skip sem secret, alerta `401/403`, idempotência de `state.json`, auditoria `seo_health.mjs`, guardrails + mock Gemini de `refill_queue.mjs`, integridade da fila de 12 semanas e validação das 3 expressões `cron` e arquivos YAML. | Must |

---

## 7. Requisitos não funcionais

- **Zero dependências externas novas:** Node.js 20+ nativo (`fetch`, `node:crypto`, `node:http`, `node:fs`), mantendo `package.json` leve e execução instantânea no runner `ubuntu-24.04`.
- **Segurança de Credenciais:** nenhum token, chave ou cabeçalho `Authorization` é impresso em stdout, stderr, `state.json` ou mensagens do Telegram; commits automáticos tocam apenas `automation/organic/state.json` ou branch de PR `organic-refill/*`.
- **Tolerância a Falhas e Idempotência:** falha de rede ou HTTP `401/403/429/500` em um canal registra o status no `state.json` (permitindo retentativa futura) sem interromper a publicação dos demais canais na mesma execução.
- **Agendamento Saudável (`cron-doctor`):** todas as expressões `cron` evitam picos à meia-noite (`0 0`), datas impossíveis e semântica OR indevida.
- **Privacidade e Marca:** zero coleta de PII, zero promessas de QSA/CPF e aderência ao `MANUAL_DE_MARCA.md`.

---

## 8. Fluxos e UX

### Fluxo Diário (Seg–Sex 09:17 BRT)
1. GitHub Actions inicia `organic-autopilot.yml` e executa `node automation/organic/publish.mjs`.
2. Motor lê `queue.json` e `state.json`, filtra itens com `scheduled_for <= hoje` que ainda não estejam `published` ou `dispatched_telegram`.
3. Publica em cada canal configurado (ou pula graciosamente se o secret não existir), registra resultados em `state.json`, envia boletim resumido no Telegram e commita `state.json` com `[skip ci]`.

### Fluxo Semanal SEO/GEO e Pós-Deploy
1. Push em `public_html/sitemap.xml` ou arquivos SEO/Guias na `main` → aguarda sincronização e dispara `php scripts/ping_indexnow.php`.
2. Segunda-feira 08:23 BRT → `seo_health.mjs` audita produção (`grid402.online`) e envia relatório de saúde (URLs 200/falhas, sitemap, robots, `llms.txt` sem `&`) no Telegram.

### Fluxo Dominical de Auto-Renovação da Fila
1. Domingo 10:37 BRT → `refill_queue.mjs` conta itens pendentes em `queue.json`.
2. Se `< 4` pendentes e `GEMINI_API_KEY` presente → chama Gemini API, aplica `lib/guardrails.mjs`, atualiza `queue.json` em branch `organic-refill/<data>`, abre Pull Request automático e notifica no Telegram para aprovação em 1 clique.

---

## 9. Métricas de sucesso

- **100% dos testes offline passando** (`tests/test_organic_autopilot.mjs` com 0 falhas).
- **0 duplicações de publicação** garantidas por `state.json`.
- **100% de cobertura dos canais configurados** com degradação graciosa para canais ainda sem secret.
- **Tempo de detecção de token expirado (`401/403`) < 24h** via alerta automático no Telegram.
- **Renovação contínua da fila** sem interrupção após as 12 semanas iniciais.

---

## 10. Riscos, dependências e premissas

- **Expiração de tokens OAuth (ex.: LinkedIn 60 dias):** mitigada por detecção explícita de HTTP `401/403` e alerta imediato no Telegram com instrução de renovação.
- **Limites de rate-limit (ex.: X API Free tier):** mitigada por cadência conservadora (1–2 posts/threads por semana no X) e registro de erro transitório sem marcar o item como publicado.
- **Qualidade de texto gerado pela Gemini API no refill:** mitigada por guardrails determinísticos (bloqueio de QSA/CPF, preços fora da tabela, domínios estranhos) e exigência de Pull Request para aprovação antes do merge na `main`.
- **Dependência operacional:** o operador precisa cadastrar os GitHub Secrets dos canais desejados (pode começar apenas com Telegram + Dev.to + Hashnode e ir adicionando LinkedIn, X, Farcaster e Gemini gradualmente).

---

## 11. Questões em aberto

- [ ] Pós-merge: cadastrar os GitHub Secrets desejados em `Settings > Secrets and variables > Actions` seguindo `docs/organic-campaign/AUTOPILOT-SETUP.md` e executar um `workflow_dispatch` com `dry_run=true` para conferência final.
