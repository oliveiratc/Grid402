# Guia de Configuração — Autopilot da Campanha Orgânica (Grid402)

Este guia mostra como ativar o motor automático da campanha orgânica em **GitHub Actions** (`Settings → Secrets and variables → Actions → New repository secret`).

> **Modo Modular (Graceful Skip):** você **não precisa** cadastrar todos os secrets de uma vez. Cada canal só publica quando o respectivo secret estiver preenchido; os demais são pulados com segurança e sinalizados no resumo do Telegram.

---

## 1. Tabela de GitHub Secrets

| Canal / Módulo | Secrets no GitHub Actions | Onde obter | Observação operacional |
|---|---|---|---|
| **Telegram (Recomendado 1º)** | `GRID402_TELEGRAM_BOT_TOKEN`<br>`GRID402_TELEGRAM_CHAT_ID` | `@BotFather` (já usado no `daily-trends`) | Envia boletim diário, alertas `401/403`, auditoria SEO semanal e rascunhos prontos do Reddit |
| **Dev.to** | `DEVTO_API_KEY` | `dev.to/settings/extensions` → Generate API Key | Publica com `canonical_url` para `https://grid402.online/guias/...` |
| **Hashnode** | `HASHNODE_TOKEN`<br>`HASHNODE_PUBLICATION_ID` | `hashnode.com/settings/developer` (Personal Access Token + Publication ID) | Publica via GraphQL com `originalArticleURL` |
| **LinkedIn** | `LINKEDIN_ACCESS_TOKEN`<br>`LINKEDIN_AUTHOR_URN` | LinkedIn Developer App com escopo `w_member_social` (ou `w_organization_social`) | Token OAuth expira a cada **60 dias**; o motor avisa automaticamente no Telegram em caso de HTTP `401/403` |
| **X / Twitter** | `X_API_KEY`<br>`X_API_SECRET`<br>`X_ACCESS_TOKEN`<br>`X_ACCESS_TOKEN_SECRET` | `developer.x.com` (App com permissões Read & Write, OAuth 1.0a) | Suporta threads encadeadas automaticamente |
| **Farcaster** | `NEYNAR_API_KEY`<br>`NEYNAR_SIGNER_UUID` | `dev.neynar.com` (API Key + Managed Signer UUID aprovado) | Publica em `/base`, `/dev`, `/ai-agents` com suporte a threads |
| **Auto-Renovação (Gemini)** | `GEMINI_API_KEY` | `aistudio.google.com/apikey` | Gera novo lote de 4 semanas quando restarem `< 4` itens pendentes e abre **Pull Request** automático |

---

## 2. Ordem Recomendada de Ativação (5 Minutos)

1. **Passo 1 (Imediato):** Confirme `GRID402_TELEGRAM_BOT_TOKEN` e `GRID402_TELEGRAM_CHAT_ID` nos GitHub Secrets. A partir disso, a **auditoria SEO/GEO semanal** (`organic-seo-health.yml`), o **IndexNow automático pós-deploy** e os **lembretes seguros de Reddit** já funcionam!
2. **Passo 2 (Sem OAuth complexo):** Adicione `DEVTO_API_KEY` e `HASHNODE_TOKEN` + `HASHNODE_PUBLICATION_ID` (API keys simples, não expiram em 60 dias).
3. **Passo 3 (Redes principais):** Adicione `LINKEDIN_ACCESS_TOKEN` + `LINKEDIN_AUTHOR_URN` (formato `urn:li:person:...` ou `urn:li:organization:...`) e as 4 chaves do X (`X_API_*`) + Neynar (`NEYNAR_*`).
4. **Passo 4 (Infinito):** Adicione `GEMINI_API_KEY` para que o workflow `organic-queue-refill.yml` renove automaticamente a fila via Pull Request sempre que restarem menos de 4 itens.

---

## 3. Horários Automáticos (Validados via `cron-doctor`)

- **Publicador Diário (`organic-autopilot.yml`):** Segunda a sexta às **09:17 BRT** (`17 12 * * 1-5` UTC).
- **Auditoria SEO/GEO (`organic-seo-health.yml`):** Segundas às **08:23 BRT** (`23 11 * * 1` UTC) + **IndexNow automático** após push em arquivos SEO na `main`.
- **Auto-Renovação da Fila (`organic-queue-refill.yml`):** Domingos às **10:37 BRT** (`37 13 * * 0` UTC).

---

## 4. Como Testar em Modo Seguro (`dry-run`)

### Localmente
```bash
node automation/organic/publish.mjs --dry-run --date=2026-12-08 --no-telegram-summary
node tests/test_organic_autopilot.mjs
```

### Pelo GitHub Actions
1. Acesse **Actions → Organic Campaign Autopilot - Grid402 → Run workflow**.
2. Marque **`dry_run: true`** e clique em **Run workflow**.
3. Confira no log exatamente quais itens seriam publicados sem alterar `state.json` nem chamar APIs externas.
