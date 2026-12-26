# PRD: Campanha Internacional (EN) e Nacional (PT-BR) de Lançamento do `x402-guard` e `402guard-sdk`

**Status:** Aguardando aprovação OpenSpec  
**Data:** 2026-12-26  
**Responsável:** Grid402 Engineering / Thiago Campos  
**Idioma:** pt-BR (com ativos bilíngues EN e PT-BR)

---

## 1. Problema e Contexto

Em `2026-12-25`, o Grid402 lançou em produção o endpoint `POST /api/v1/x402-guard` (`0.0050 USDC` / 1 crédito), o SDK open-source `402guard-sdk` / `402guard-core` (MIT) e o validador gratuito no x402 Brasil, com publicações iniciais no LinkedIn (PT-BR) e Dev.to (EN).

No entanto, ainda existem quatro lacunas que reduzem a captura orgânica e a conversão para o Session Pass (`$5 USD` Stripe / `R$ 12` Pix) e endpoints de maior ticket (`token-safety`, `ofac`, `kyb-audit`, `dossier`):

1. **Ausência de páginas canônicas próprias em `/guias/`:** os artigos do Dev.to apontam `canonical_url` para `/catalog?service=x402-guard`, sem guias editoriais SSR completos otimizados para SEO/AEO/GEO no domínio principal (`grid402.online`).
2. **Erro de método HTTP na Home (`public_html/index.php:5522`):** o card do catálogo na homepage exibe `GET` fixo para todos os endpoints — incluindo `POST /api/v1/x402-guard`, `POST /api/v1/batch` e `POST /api/v1/email-verify` — induzindo devs vindos da campanha ao erro.
3. **Deriva de contagens em ativos ativos:** `public_html/includes/guides_catalog.php:307` ainda menciona `35` serviços e itens pendentes de `automation/organic/queue.json` ainda mencionam `32`/`35` APIs e `34`/`37` ferramentas MCP (o estado real em produção é **36 APIs / 38 ferramentas MCP v2.3.2**).
4. **Falta de pacote coordenado da Onda 2 (EN + PT-BR):** o X/Twitter automático está com `credits depleted` (HTTP 402) e `auth_error` (OAuth2 inválido desde `2026-12-24`), e ainda não existe kit pronto para `Show HN`, `TabNews`, `Hashnode`, `Reddit` seguro, `Farcaster`, `LinkedIn` onda 2, outreach de Awesome Lists/newsletters e atualização dos 13 diretórios detectados pelo Bing Webmaster Tools.

---

## 2. Objetivos e Métricas de Sucesso

- **Objetivo principal:** transformar o `x402-guard` + `402guard-sdk` (MIT) em gancho de aquisição orgânica internacional (EN) e nacional (PT-BR) que converte visitantes em:
  1. Testes gratuitos (`X-Payment: demo` / validador x402 Brasil);
  2. Compras de **Starter Pass USD (`$5.00` Stripe, 1.000 créditos)** ou **Starter Pass Pix (`R$ 12,00`, 400 créditos)**;
  3. Adoção dos endpoints de maior margem (`token-safety` `$0.015`, `ofac` `$0.020`, `kyb-audit` `$0.025`, `dossier` `$0.050`).
- **Critérios técnicos verificáveis:**
  - `3` novos guias SSR em `/guias/` (`2` EN + `1` PT-BR) com `<title>` `50–60` chars, `<meta description>` `140–160` chars, bloco TL;DR, passagens citáveis `134–167` palavras, tabela comparativa, `5` FAQs autocontidas (`<=50` palavras cada) e JSON-LD (`Article` + `BreadcrumbList` + `FAQPage`).
  - `sitemap.xml` atualizado (`42` URLs HTML) e `llms.txt` atualizado (**zero** `&` literal).
  - Homepage exibindo o método HTTP correto (`POST` para `x402-guard`, `batch`, `email-verify`) no grid de serviços.
  - Zero contagens obsoletas (`32`/`34`/`35`/`37`) nos itens pendentes de `queue.json` e em `guides_catalog.php`.
  - Kit completo da Onda 2 publicado em `docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md` (incluindo `Show HN`, `TabNews`, `LinkedIn` onda 2, `X`/`Farcaster` manuais, `Reddit` seguro, `Hashnode`, outreach Awesome Lists/newsletters, roteiro demo 45s e **Directory Update Kit** para os 13 domínios do Bing + diretórios MCP/x402).
  - Novos itens enfileirados em `automation/organic/queue.json` (apenas `linkedin`, `hashnode`, `farcaster` e `reddit` — sem `x` automático quebrado) passando 100% pelos guardrails.
- **Métricas de negócio acompanhadas pós-lançamento:** cliques/visitas nas 3 novas rotas `/guias/`, aumento de chamadas reais (não-crawler) em `/mcp` e `x402-guard`, emissão de novos Session Passes Stripe USD e Pix BRL no `/admin`.

---

## 3. Escopo (Entra vs. Fica de Fora)

### Entra nesta entrega
- **Páginas próprias (`public_html/`):**
  - 3 novos guias em `public_html/includes/guides_catalog.php`:
    1. EN: `/guias/x402-pre-payment-security-guard-for-ai-agents`
    2. PT-BR: `/guias/como-proteger-agentes-ia-com-x402-guard`
    3. EN: `/guias/ai-agent-token-safety-ofac-and-kyb-api-guide`
  - Atualização de `35` -> `36` em `guides_catalog.php`.
  - Correção de método HTTP (`GET` / `POST`) no card de serviços em `public_html/index.php:5522`.
  - Atualização de `public_html/sitemap.xml` e `public_html/llms.txt` (sem `&`) e links internos em `public_html/guides.php`.
- **Campanha Onda 2 (`docs/organic-campaign/`):**
  - Novo arquivo `docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md` com:
    - Estratégia ORB (`launch-strategy`) diferenciada do que já saiu em `25/12`;
    - Peças prontas EN: `Show HN`, `Reddit` (`r/mcp`, `r/netsec` ou `r/webdev`, `r/LocalLLaMA`), `Hashnode` (com `canonical_url`), `X` thread manual, `Farcaster` (`/base`, `/ai-agents`, `/dev`), LinkedIn EN, outreach Awesome Lists (templates de PR) e pitch curto para newsletters/podcasts dev;
    - Peças prontas PT-BR: `TabNews`, `LinkedIn` onda 2 (com fórmula de gancho testada e sem marcas de IA), `X` PT-BR manual, `Hashnode` PT-BR, mensagem segura para comunidades dev/n8n (Telegram/Discord/WhatsApp);
    - Roteiro de demo gravada de 45s (EN + PT-BR);
    - **Directory Update Kit** copiar-e-colar cobrindo os 13 backlink domains do Bing + Smithery/Glama/PulseMCP/mcp.so/x402 Ecosystem/Base Ecosystem.
- **Automação (`automation/organic/queue.json`):**
  - Saneamento de contagens `32/34/35/37` -> `36/38` apenas nos itens **não terminais** (pendentes).
  - Enfileiramento dos novos posts da Onda 2 (`linkedin`, `hashnode`, `farcaster`, `reddit`) com IDs únicos, datas escalonadas e `canonical_url` apontando para os novos `/guias/`. Nenhum item novo de canal `x` (API indisponível).
- **Testes e empacotamento:**
  - Ampliação de `tests/test_organic_campaign_seo_geo.php` e execução de toda a suíte relevante + `scripts/check_metadata_parity.mjs` + `scripts/ping_indexnow.php --dry-run` + `scripts/package_deploy.ps1`.

### Fica de fora
- Reativar ou recarregar créditos da API do X/Twitter (ação manual na conta do desenvolvedor).
- Disparar automaticamente posts em `Show HN`, `TabNews`, `Reddit` ou PRs no GitHub (exigem revisão e envio humano anti-spam).
- Alterar regras de preço, checkout Stripe/Pix ou lógica interna de `services/x402_guard.php`.
- Criar depoimentos, métricas fictícias ou promessas de retorno de QSA/CPF.

---

## 4. Restrições e Invariantes

- **Carteira oficial única:** `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`.
- **Contagens canônicas:** `36` serviços no catálogo, `38` ferramentas MCP (`v2.3.2`).
- **Proibição de `&` literal** em `public_html/llms.txt`, `README.md`, `mcp/README.md`, `integrations/agentkit/README.md` e `smithery.yaml`.
- **Zero-PII e Zero-DB:** sem Google Fonts externos, sem cookies de rastreamento, sem retenção de payloads.
- **Honestidade factual (`copywriting`):** citar apenas números verificados (`score 100/100`, `ALLOW`, `140 ms`, `36/36` x402scan com `0 warnings`, `38` tools MCP, preços oficiais `$0.0050`–`$0.0500`, `$5 USD` Stripe / `R$ 12` Pix).
- **Idioma:** documentação em PT-BR; guias e peças EN em inglês técnico natural.
