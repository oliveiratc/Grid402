# Tasks

## 1. Guias Canônicos, Home e Descoberta SEO/GEO

- [x] 1.1 Adicionar os 3 novos guias SSR em `public_html/includes/guides_catalog.php` (`x402-pre-payment-security-guard-for-ai-agents`, `como-proteger-agentes-ia-com-x402-guard` e `ai-agent-token-safety-ofac-and-kyb-api-guide`), com `<title>` `50–60` chars, `<meta description>` `140–160` chars, TL;DR, blocos citáveis `134–167` palavras, tabela comparativa, exemplos copiáveis, `5` FAQs `<=50` palavras e CTAs para `/pass` USD/BRL; atualizar menção `35` → `36` em `how-ai-agents-pay-for-apis-with-x402-and-mcp` e comentário inicial do arquivo. Verificar via script PHP/asserção de comprimento de `title`/`description`/`citability_block` e contagem de FAQs.
- [x] 1.2 Corrigir o rótulo de método HTTP no card da Home em `public_html/index.php` (exibindo `POST` para `x402-guard`, `batch`, `email-verify` e `GET/POST` para `verify`, mantendo `GET` nos demais) e verificar a renderização HTML via `GET /` no servidor local.
- [x] 1.3 Atualizar `public_html/sitemap.xml` (42 URLs HTML) e `public_html/llms.txt` (sem `&` literal) listando os 3 novos guias, e validar XML + ausência de `&` + `scripts/ping_indexnow.php --dry-run`.

## 2. Kit de Lançamento Onda 2 e Diretórios

- [x] 2.1 Criar `docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md` (EN + PT-BR) cobrindo `Show HN`, `TabNews`, `LinkedIn` onda 2 (fórmulas testadas sem marcas de IA), `X` e `Farcaster` manuais, `Reddit` seguro, `Hashnode` com `canonical_url`, outreach Awesome Lists (templates de PR) e newsletters/podcasts, roteiro demo 45s e **Directory Update Kit** copiar-e-colar para os 13 backlink domains do Bing e diretórios MCP/x402. Verificar ausência de QSA/CPF, métricas fabricadas, domínios legados ou carteira diferente de `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`.

## 3. Saneamento e Enfileiramento em `automation/organic/queue.json`

- [x] 3.1 Atualizar contagens `32`/`34`/`35`/`37` → `36`/`38` apenas nos itens não terminais de `automation/organic/queue.json` (preservando byte a byte itens `published` e `dispatched_telegram` em `state.json`), e enfileirar os novos itens da Onda 2 (`linkedin`, `hashnode`, `farcaster`, `reddit`, zero novos itens `x`). Verificar com `node tests/test_organic_autopilot.mjs` e checagem de diff de `state.json`.

## 4. Verificação Integrada e Empacotamento

- [x] 4.1 Expandir `tests/test_organic_campaign_seo_geo.php` para cobrir os 3 novos guias (metadados SERP, 5 FAQs `<=50` palavras, CTAs USD/BRL), o rótulo `POST` na Home, `sitemap.xml`, `llms.txt` e `X402-GUARD-LAUNCH-KIT.md`, e executar a suíte completa: `tests/test_organic_campaign_seo_geo.php`, `tests/test_seo_ptbr_and_bing_cleanup.php`, `node tests/test_organic_autopilot.mjs`, `node scripts/check_metadata_parity.mjs`, `tests/test_agentkit_integration.php`, `tests/test_e2e_full.php` e `node mcp/test_mcp.mjs`.
- [x] 4.2 Gerar o pacote atualizado de deploy via `powershell -ExecutionPolicy Bypass -File scripts/package_deploy.ps1` e validar `dist/grid402_hostinger_deploy.zip` atualizado.

## Workflow follow-up

- Apresentar resumo final ao usuário e aguardar solicitação explícita de `git commit` / `git push` / deploy e acompanhamento do CI.
- Após aprovação e deploy, arquivar a change `x402-guard-launch-campaign` e sincronizar a delta spec com `openspec/specs/organic-growth-campaign/spec.md`.
