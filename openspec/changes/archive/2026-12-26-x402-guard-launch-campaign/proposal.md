# Proposal

## Why

Após o lançamento inicial do `POST /api/v1/x402-guard` e do `402guard-sdk` (MIT) em `2026-12-25` (com posts iniciais no LinkedIn PT-BR e Dev.to EN), o domínio principal (`grid402.online`) ainda carece de guias editoriais canônicos em `/guias/` consolidando SEO/AEO/GEO para esse tema e para os endpoints de maior margem (`token-safety`, `ofac`, `kyb-audit`, `dossier`). Além disso, o card de serviços na Home (`public_html/index.php:5522`) exibe `GET` fixo mesmo para endpoints `POST`, há deriva de contagens (`32`/`34`/`35`/`37` em vez de `36`/`38`) em `guides_catalog.php` e em itens pendentes de `automation/organic/queue.json`, e falta o pacote coordenado da Onda 2 (EN + PT-BR) adaptado à indisponibilidade temporária da API automática do X/Twitter.

## What Changes

- Publicar **3 novos guias técnicos SSR** em `public_html/includes/guides_catalog.php` (`2` EN + `1` PT-BR), seguindo estrutura SEO/AEO/GEO (`<title>` 50–60 chars, `<meta description>` 140–160 chars, TL;DR direto, blocos citáveis de 134–167 palavras, tabela resumo, exemplos copiáveis, 5 FAQs autocontidas ≤50 palavras cada, e JSON-LD `Article` + `BreadcrumbList` + `FAQPage`):
  - `/guias/x402-pre-payment-security-guard-for-ai-agents` (EN)
  - `/guias/como-proteger-agentes-ia-com-x402-guard` (PT-BR)
  - `/guias/ai-agent-token-safety-ofac-and-kyb-api-guide` (EN)
- Corrigir a contagem obsoleta `35` → `36` em `public_html/includes/guides_catalog.php` e exibir o método HTTP real (`POST` para `x402-guard`, `batch` e `email-verify`, `GET/POST` para `verify`) no grid da Home em `public_html/index.php:5522`.
- Atualizar `public_html/sitemap.xml` (42 URLs HTML) e `public_html/llms.txt` (sem `&` literal) com os 3 novos guias, além de crosslinks no índice `/guias`.
- Criar o kit completo da Onda 2 em `docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md` (EN + PT-BR): `Show HN`, `TabNews`, `LinkedIn` onda 2, `X`/`Farcaster` manuais, `Reddit` seguro, `Hashnode` (com `canonical_url`), outreach para Awesome Lists (templates de PR) e newsletters/podcasts, roteiro demo 45s e **Directory Update Kit** copiar-e-colar para os 13 backlink domains do Bing e diretórios MCP/x402.
- Atualizar `automation/organic/queue.json`: sanear contagens `32`/`34`/`35`/`37` → `36`/`38` apenas nos itens pendentes (preservando itens já terminais) e enfileirar novos itens da Onda 2 para `linkedin`, `hashnode`, `farcaster` e `reddit` (sem `x` automático quebrado).
- Atualizar `tests/test_organic_campaign_seo_geo.php` para validar os 3 novos guias, o rótulo `POST` na Home, `sitemap.xml`, `llms.txt` e o novo kit em `docs/organic-campaign/`.

## Capabilities

### New Capabilities
- *(nenhuma)*

### Modified Capabilities
- `organic-growth-campaign`: expandir o hub editorial `/guias` de 4 para 7 guias (adicionando guias EN/PT-BR de `x402-guard` e EN de `token-safety`/OFAC/KYB), manter paridade de contagem `36` APIs / `38` tools MCP nos guias e itens pendentes da fila, garantir método HTTP correto no card da Home para evitar fricção na conversão do tráfego orgânico, e documentar o kit coordenado da Onda 2 + atualização de diretórios em `docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md`.

## Impact

- **Código e templates:** `public_html/includes/guides_catalog.php`, `public_html/index.php` (apenas rótulo de método HTTP no card de serviços), `public_html/guides.php` (eventual link de atalho), `public_html/sitemap.xml`, `public_html/llms.txt`.
- **Campanha e automação:** `docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md`, `automation/organic/queue.json`.
- **Testes e validação:** `tests/test_organic_campaign_seo_geo.php`, `scripts/check_metadata_parity.mjs`, `node tests/test_organic_autopilot.mjs`, `tests/test_seo_ptbr_and_bing_cleanup.php`, `tests/test_agentkit_integration.php`, `tests/test_e2e_full.php`, `node mcp/test_mcp.mjs`, `scripts/ping_indexnow.php --dry-run` e `scripts/package_deploy.ps1`.
- **Sem impacto em:** contratos de preço, regras de pagamento Pix/Stripe/x402, lógica de `services/x402_guard.php`, credenciais `.env` ou itens já publicados em `state.json`.
