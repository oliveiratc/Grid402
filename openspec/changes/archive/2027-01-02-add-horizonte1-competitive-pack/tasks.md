# Tasks

## 1. Novas APIs Regulatórias BR (`tcu-inidoneos`, `cvm-participants`, `bcb-proibidos`)

- [x] 1.1 Criar `public_html/services/tcu_inidoneos.php` reutilizando o índice `cgu_ceis_cnep_index.json` (filtro órgão/origem `TCU`, suporte opcional a `GRID402_TCU_OPEN_DATA_URL`, Entity-Only/Zero-PII, `cached` vs `?fresh=1`, fail-closed `HTTP 503`) e verificar com teste offline cobrindo HIT, CLEAN, HTTP 400 e HTTP 503.
- [x] 1.2 Criar `public_html/services/cvm_participants.php` (parser CSV `;` `latin-1` → UTF-8 de `dados.cvm.gov.br`, índice atômico `cvm_participants_index.json`, suporte a transporte mockado e `?fresh=1`, fail-closed `HTTP 503`) e integrar ao `public_html/sync_sanctions.php`, verificando ingestão de fixture e lookup HIT/NOT_FOUND/503.
- [x] 1.3 Criar `public_html/services/bcb_proibidos.php` (API Olinda `Gepad_QuadrosGeraisInternet` — `QGP` e `QGI`, filtro estrito **Entity-Only 14 dígitos** descartando PF/CPF com `skipped_pf` e `individuals_excluded: true`, índice atômico `bcb_proibidos_index.json`, `?fresh=1` e `HTTP 503`) e integrar ao `public_html/sync_sanctions.php`, verificando ausência absoluta de CPF em disco e retorno esperado.
- [x] 1.4 Enriquecer `public_html/services/compliance.php` e `public_html/services/dossier.php` chamando as 3 novas bases em modo `cached`, expondo `tcu_inidoneos`, `cvm_participants` e `bcb_proibidos` em `cadastros_status` (tratando indisponibilidade como `"UNAVAILABLE"`, nunca `"CLEAN"`, e mantendo preços `6 cr` e `10 cr`), e verificar cenários HIT, CLEAN, REGISTERED e degradação parcial em `tests/test_horizonte1_apis.php`.

## 2. Novos Utilitários BR (`cnj-extract`, `monetary-correction`, `ddd-anatel`)

- [x] 2.1 Criar `public_html/services/cnj_extract.php` (`GET`/`POST` JSON até `50 KB`, regex CNJ + Módulo 97-10 em aritmética de string pura sem `bcmath`/`gmp`, decodificação de `segmento_justica`/`tribunal`/`ano`/`unidade_origem`, `zero_retention: true`, HTTP 400/413 pré-cobrança) e verificar CNJs válidos, inválidos e payload > 50 KB em `tests/test_horizonte1_apis.php`.
- [x] 2.2 Criar `public_html/services/monetary_correction.php` reaproveitando `bcb_sgs_client.php` (`ipca`, `inpc`, `igpm`, `igpdi`, `selic`, `tr`, cálculo composto em `[start_date, end_date]`, HTTP 400 em entrada inválida e HTTP 503 sem cache) e verificar cálculo exato com fixture determinística em `tests/test_horizonte1_apis.php`.
- [x] 2.3 Criar `public_html/data/ddd_anatel.json` (67 DDDs brasileiros PGCN/Anatel + UF, região, principais municípios e códigos IBGE, `dataset_as_of`) e `public_html/services/ddd_anatel.php` (consulta por `?ddd=`, `?uf=` ou `?municipio=`, HTTP 400 pré-cobrança) e verificar lookups e não-encontrado em `tests/test_horizonte1_apis.php`.

## 3. Catálogo, Porteiro x402, MCP e Descoberta (37 → 43 serviços / 39 → 45 tools)

- [x] 3.1 Registrar os 6 novos serviços em `public_html/config.php` (`price_usdc: 0.0050`, `fresh_price_usdc: 0.0100` para os 3 regulatórios), `public_html/collector.php` (`43/43 UP`), `public_html/index.php` (roteamento GET/POST, preços, `cached`/`fresh`, teasers HTTP 402 e `quote.modes`), e `public_html/services/batch.php`, verificando via HTTP local os 402/quotes e `43/43 UP`.
- [x] 3.2 Atualizar paridade das **45 ferramentas MCP** em `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs`, `public_html/mcp.php`, `public_html/.well-known/mcp.json`, `public_html/.well-known/mcp/server-card.json` e `public_html/.well-known/x402.json`, verificando com `node mcp/test_mcp.mjs`.
- [x] 3.3 Atualizar documentação e descoberta (`public_html/catalog.php`, `public_html/trust.php`, `public_html/openapi.json`, `public_html/pricing.json`, `public_html/llms.txt`, `public_html/llms-full.txt`, `README.md` sem caractere `&`, `.env.example` e `scripts/verify_storage_integrity.php`) e verificar `php scripts/verify_storage_integrity.php` e `php tests/test_agentkit_integration.php`.

## 4. Bônus de 50% na 1ª Recarga + Cupons Rastreáveis de Criadores

- [x] 4.1 Criar `public_html/services/first_topup_promo.php` (configuração via `.env`: `GRID402_FIRST_TOPUP_BONUS_ENABLED`, `GRID402_FIRST_TOPUP_COUPONS_JSON`, `GRID402_FIRST_TOPUP_DEFAULT_MAX_CLAIMS`; reserva atômica 24h + efetivação idempotente em `first_topup_promo.json` sob `flock(LOCK_EX)`; deduplicação Zero-PII por HMAC de e-mail e IP; exclusão de `finance_pack`, top-ups e assinaturas) e verificar fórmula de bônus sem dupla contagem (`micro: 75`, `starter: 600`, `pro: 1800`, `fleet: 9000`, `starter_usd: 1500`).
- [x] 4.2 Integrar `first_topup_promo.php` em `public_html/services/mercadopago.php` (`mp-pix`, `mp-checkout`, webhook `approved`), `public_html/services/stripe.php` (`starter_usd`, webhook `checkout.session.completed`), `public_html/index.php` (rota gratuita `GET /api/v1/pass/promo-preview`) e `public_html/pass.php` (leitura de `?ref=`/`?cupom=`, campo de cupom e exibição transparente do total com bônus), sem locks aninhados.
- [x] 4.3 Criar `tests/test_first_topup_promo.php` cobrindo elegibilidade MP/Stripe, exclusões (`finance_pack`, `topup_token`, assinaturas), bloqueio de reuso por `email_hmac` e `ip_hmac`, teto global sob concorrência multi-processo, idempotência de webhook e ausência de PII em disco, e confirmar 100% verde.

## 5. Páginas de Conversão e Rodapé Institucional Dinâmico

- [x] 5.1 Reutilizar e atualizar `public_html/includes/legal_footer.php` (`grid402_render_legal_footer()`) lendo `grid402_legal_identity()` e omitindo `legal_name`/`legal_doc`/`legal_address` quando `is_placeholder === true` (mantendo marca, contato e `/trust`), aplicando-o em `public_html/pass.php`, `public_html/dossie_kyb.php`, `public_html/lote_cnpj.php`, `public_html/diagnostico_dominio.php`, `public_html/verificar.php`, `public_html/comparar.php`, `public_html/apis_lovable.php` e bloco condicional equivalente em `public_html/index.php`.
- [x] 5.2 Criar `public_html/apis_lovable.php` (`/apis-para-lovable` em PT-BR SSR seguindo arco SEO/AEO: H1 único + blockquote 25–40 palavras + dor antes da solução + snippets para Lovable/Cursor/Bolt/v0/n8n + comando `npx -y grid402-mcp` + comparativo honesto + FAQ >= 6 itens < 50 palavras + JSON-LD + CTA Pix com bônus 50%) e registrar em `public_html/router.php`, `public_html/.htaccess`, `public_html/sitemap.xml` e links de navegação.
- [x] 5.3 Atualizar `public_html/comparar.php` adicionando matriz *"Preço Aberto vs. Sob Consulta com CNPJ"*, data de referência, custo unitário das 6 novas APIs e seção honesta de limites, **sem mencionar APIBrasil ou concorrentes por nome**.
- [x] 5.4 Criar `tests/test_horizonte1_pages.php` validando `/apis-para-lovable` (HTTP 200, `<html lang="pt-BR">`, único `<h1>`, blockquote AEO, 5 ecossistemas, FAQ >= 6 < 50 palavras, JSON-LD), `/comparar-kyb-brasil` (matriz aberta vs fechada, zero ocorrência de `apibrasil`/`api brasil`), `sitemap.xml` e rodapé condicional (env vazia vs env preenchida com escape XSS).

## 6. Validação Integrada e Empacotamento

- [x] 6.1 Atualizar asserções de contagem (`37 → 43` serviços / `39 → 45` tools MCP) nos testes afetados e executar: `php scripts/verify_storage_integrity.php`, `php tests/test_horizonte1_apis.php`, `php tests/test_first_topup_promo.php`, `php tests/test_horizonte1_pages.php`, `php tests/test_maturity_and_m2m_controls.php`, `php tests/test_concurrency_and_load.php`, `php tests/test_session_pass_statement.php`, `php tests/test_agentkit_integration.php`, `php tests/test_cost_quote.php`, `php tests/test_mercadopago_checkout.php`, `php tests/test_stripe_usd_checkout.php`, `php tests/test_compliance.php`, `php tests/test_dossier.php`, `php tests/test_legal_lgpd_gdpr_compliance.php`, `php tests/test_e2e_full.php`, `node mcp/test_mcp.mjs` e `npx -y @fission-ai/openspec@latest validate add-horizonte1-competitive-pack --type change --strict`.
- [x] 6.2 Gerar pacote de deploy atualizado via `powershell -ExecutionPolicy Bypass -File scripts/package_deploy.ps1` e validar existência/integridade de `dist/grid402_hostinger_deploy.zip` (sem `.env` nem dados voláteis).

## Workflow follow-up

- Executar deploy na Hostinger, rodar `sync_sanctions.php` e `collector.php` em produção, configurar `GRID402_LEGAL_*` e ativar `GRID402_FIRST_TOPUP_BONUS_ENABLED=true` quando pronto.
- Arquivar a change (`openspec-archive-change`) após homologação em produção e revisão final.
