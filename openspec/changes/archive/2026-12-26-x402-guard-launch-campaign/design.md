# Design

## Context

Veja `proposal.md` para motivação e escopo. O Grid402 já dispõe do motor editorial SSR Zero-DB (`public_html/guides.php` + `public_html/includes/guides_catalog.php`), do pipeline orgânico (`automation/organic/publish.mjs`, `queue.json`, `state.json`, `lib/guardrails.mjs`) e dos validadores `scripts/check_metadata_parity.mjs` e `tests/test_organic_campaign_seo_geo.php`. Em `2026-12-25` já saíram dois posts no LinkedIn e dois artigos no Dev.to para `x402-guard` e `402guard-sdk`; além disso, o canal automático `x` está bloqueado (`HTTP 402 credits depleted` e `OAuth2 refresh HTTP 400`).

## Goals / Non-Goals

**Goals:**
- Estabelecer autoridade canônica própria em `grid402.online/guias/` com 3 novos artigos pilar (EN + PT-BR `x402-guard`/`402guard-sdk` e EN `token-safety`/OFAC/KYB) seguindo exatamente o schema de `guides_catalog.php`.
- Eliminar a fricção de descoberta na Home (`POST` correto nos cards de `x402-guard`, `batch` e `email-verify`).
- Alinhar contagens `36` APIs / `38` ferramentas MCP nos guias e itens **pendentes** de `queue.json` sem alterar histórico publicado em `state.json`.
- Entregar um único playbook copiável (`docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md`) com peças da Onda 2 adaptadas para cada canal e kit de atualização de diretórios.

**Non-Goals:**
- Modificar `services/x402_guard.php`, preços, checkout Stripe/Pix ou infraestrutura de `publish.mjs`.
- Reenviar ou alterar itens já marcados como `published` ou `dispatched_telegram` em `state.json`.
- Automatizar postagens em `Show HN`, `TabNews`, `Reddit` ou PRs no GitHub.

## Decisions

1. **Reaproveitar `guides_catalog.php` sem novo template PHP:** `guides.php` já gera SSR, `lang`, `canonical`, `lead_answer`, `citability_block`, `summary_table`, `code_examples`, `faq`, `primary_cta`, `related_links` e JSON-LD (`Article`, `BreadcrumbList`, `FAQPage`) automaticamente a partir do array associativo. Isso reduz risco e mantém Zero-DB.
2. **Slugs novos diretos e orientados à busca:**
   - EN: `x402-pre-payment-security-guard-for-ai-agents` (cobre `x402-guard`, `402guard-sdk` MIT, anti-SSRF, prompt injection, `payTo` pinning e funil `$5` Stripe).
   - PT-BR: `como-proteger-agentes-ia-com-x402-guard` (cobre riscos reais de pagamento HTTP 402 autônomo, defesa em 2 camadas offline + remota, `$0.0050` / `R$ 12` Pix e verificação ECDSA).
   - EN: `ai-agent-token-safety-ofac-and-kyb-api-guide` (funil de maior margem: `token-safety` `$0.015`, `ofac` `$0.020`, `kyb-audit` `$0.025`, `dossier` `$0.050`, `batch`, e `$5` Stripe Pass).
3. **Mapa explícito de método HTTP na Home (`public_html/index.php`):** usar um array `$homeMethodOverrides = ['x402-guard' => 'POST', 'batch' => 'POST', 'email-verify' => 'POST', 'verify' => 'GET/POST']` (fallback `'GET'`) logo antes de renderizar `<div class="card-route">` na linha `5522`. Alternativa considerada: adicionar `'method'` em todos os 36 itens de `config.php`; descartada por ser mudança maior e desnecessária para este escopo, embora possa ser padronizada no futuro.
4. **Atualização seletiva de `queue.json`:** comparar cada `item.id` contra `state.json.items[id].status`. Itens com status `published` ou `dispatched_telegram` ficam congelados byte a byte; apenas itens pendentes ou falhos antigos têm contagens `32/34/35/37` atualizadas para `36/38`, e novos itens da Onda 2 entram com datas escalonadas a partir de `2026-12-27` (LinkedIn, Hashnode, Farcaster e Reddit via Telegram). Nenhum novo item `x` automático é inserido enquanto a API do X estiver sem créditos/OAuth válido.
5. **Canonical URL preservada no Hashnode:** todos os novos itens `hashnode` apontam `canonical_url` para os novos URLs de `/guias/` para consolidar ranqueamento em `grid402.online`.
6. **Diretórios e Awesome Lists em formato copiar-e-colar:** concentrados em `docs/organic-campaign/X402-GUARD-LAUNCH-KIT.md`, diferenciando os 13 backlink domains observados no Bing Webmaster Tools dos diretórios adicionais MCP/x402, evitando spam e garantindo precisão factual (`36` APIs, `38` tools MCP v2.3.2, `0` warnings no x402scan).

## Risks / Trade-offs

- **[Risco] Quebra de testes existentes que contam guias ou checam metadados antigos** → Mitigação: verificamos todos os testes (`test_organic_campaign_seo_geo.php`, `test_seo_ptbr_and_bing_cleanup.php`, `check_metadata_parity.mjs`), nenhum exige exatamente 4 guias; vamos expandir `test_organic_campaign_seo_geo.php` e validar a faixa de `title` (50–60) e `description` (140–160) e contagem de palavras dos blocos citáveis (`134–167`).
- **[Risco] Postagens duplicadas ou excessivas no mesmo dia** → Mitigação: escalonar datas da Onda 2 em `queue.json` a partir de `2026-12-27` sem colidir com publicações recentes de `25/12` e respeitando o ritmo de `5–10h/semana`.
- **[Risco] Inserção acidental de `&` literal em `llms.txt` ou alegações vedadas nos novos textos** → Mitigação: executar `node tests/test_organic_autopilot.mjs` (valida `guardrails.mjs` em toda a fila), `tests/test_organic_campaign_seo_geo.php` e `scripts/check_metadata_parity.mjs`.
- **[Trade-off] Canal `x` fica manual até renovação de créditos/OAuth2** → Aceito e documentado claramente no kit com threads prontas para copiar e colar em menos de 2 minutos.
