# Proposal

## Why

O mercado brasileiro de APIs de dados cobra valores elevados em consultas públicas oficiais (ex.: R$ 0,64 a R$ 1,32 em certidões e cadastros), exige recargas mínimas altas (R$ 50+) e oculta cerca de 90% da tabela atrás de cadastro PJ ("sob consulta com CNPJ"). O Horizonte 1 fecha essas lacunas no Grid402 adicionando 6 APIs públicas Zero-PII sem CAPTCHA, enriquecendo o Dossiê KYB 360, ativando bônus de 50% na 1ª recarga com cupons rastreáveis de criadores e publicando páginas de conversão (`/apis-para-lovable` e comparativo transparente em `/comparar-kyb-brasil`) com rodapé institucional controlado via `.env`.

## What Changes

- **6 novos endpoints públicos Zero-PII (`37 → 43` serviços no catálogo e `39 → 45` ferramentas MCP):**
  - Compliance/Regulatório (`0.0050 USDC` / `1 cr` cached e `0.0100 USDC` / `2 cr` `?fresh=1`):
    - `GET /api/v1/tcu-inidoneos` (sanções TCU art. 46, Entity-Only, baseado primariamente no índice oficial CGU/CEIS com suporte opcional a feed aberto configurável).
    - `GET /api/v1/cvm-participants` (cadastro de regulados PJ da CVM via `dados.cvm.gov.br`, CSV `;` `latin-1` → UTF-8).
    - `GET /api/v1/bcb-proibidos` (Quadros Gerais de Proibidos e Inabilitados do BCB via Olinda OData, filtro estrito Entity-Only descartando CPFs).
  - Utilitários Dev/Jurídico/Financeiro (`0.0050 USDC` / `1 cr` fixo):
    - `GET/POST /api/v1/cnj-extract` (extração local em RAM + validação Módulo 97-10 CNJ Resolução 65/2008 + decodificação de justiça/tribunal/ano/unidade).
    - `GET /api/v1/monetary-correction` (correção monetária composta oficial reaproveitando `bcb_sgs_client.php` para IPCA, INPC, IGP-M, IGP-DI, Selic e TR).
    - `GET /api/v1/ddd-anatel` (consulta PGCN/Anatel por DDD, UF ou município com códigos IBGE em índice local versionado).
- **Enriquecimento do Dossiê KYB 360 e Compliance Score 360:** integração de `tcu_inidoneos`, `cvm_participants` e `bcb_proibidos` em `cadastros_status` e nos alertas determinísticos, mantendo preços atuais (`10 cr` e `6 cr`).
- **Motor de bônus de 50% na 1ª recarga + cupons de criadores:** suporte a cupom rastreável (`?ref=CODIGO` / `coupon_code`) em `mercadopago.php` (Pix/Checkout Pro para `micro`, `starter`, `pro`, `fleet`) e `stripe.php` (`starter_usd`), excluindo `finance_pack`, top-ups subsequentes e assinaturas mensais, com trava anti-abuso Zero-PII (HMAC de e-mail e IP), teto global e reserva/efetivação idempotente.
- **Página dedicada `/apis-para-lovable` (`apis_lovable.php`):** SSR PT-BR em formato SEO/AEO (sentence de extração 25–40 palavras, snippets prontos para Lovable, Cursor, Bolt, v0 e n8n, MCP em 1 clique, comparativo honesto e FAQ < 50 palavras), registrada em `router.php`, `.htaccess` e `sitemap.xml`.
- **Atualização de `/comparar-kyb-brasil` (`comparar.php`):** adição da matriz *"Preço Aberto vs. Sob Consulta com CNPJ"*, atualização da calculadora/exemplos para os novos serviços e nota explícita de escopo/data, **sem citar concorrentes por nome**.
- **Rodapé institucional dinâmico seguro:** helper reutilizável baseado em `grid402_legal_identity()` que exibe `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC` e `GRID402_LEGAL_ADDRESS` nos rodapés públicos apenas quando preenchidos (`is_placeholder === false`), preservando o contrato de marcador explícito para rotas jurídicas internas.
- **Paridade total de catálogo, descoberta e testes:** atualização de `config.php`, `collector.php`, `index.php`, `batch.php`, `catalog.php`, `trust.php`, `mcp.php`, `mcp/`, `.well-known/*.json`, `openapi.json`, `llms*.txt`, `pricing.json`, `README.md` (sem caractere `&`), `.env.example` e suítes offline.

## Capabilities

### New Capabilities
- `br-regulatory-and-dev-apis`: Define os 6 novos endpoints públicos Zero-PII BR (`tcu-inidoneos`, `cvm-participants`, `bcb-proibidos`, `cnj-extract`, `monetary-correction`, `ddd-anatel`), validação pré-cobrança, proveniência `_meta`, assinatura `_oracle_proof`, política fail-closed `HTTP 503` e integração de `tcu`, `cvm` e `bcb` no Dossiê KYB 360 e Compliance Score.
- `first-topup-promo-bonus`: Define a concessão de 50% de créditos bônus na 1ª compra avulsa via Pix (`micro`, `starter`, `pro`, `fleet`) ou Stripe (`starter_usd`) com cupons rastreáveis de criadores, exclusões obrigatórias (`finance_pack`, top-ups, assinaturas), teto global e anti-abuso Zero-PII por HMAC.
- `vibe-coding-landing`: Define a landing page SSR PT-BR `/apis-para-lovable` otimizada para SEO/AEO cobrindo Lovable, Cursor, Bolt, v0 e n8n com snippets copiáveis, MCP em 1 clique e FAQ estruturado.

### Modified Capabilities
- `cached-fresh-pricing`: Estende o modelo de precificação `cached` (`0.0050 USDC` / `1 cr`) vs `?fresh=1` (`0.0100 USDC` / `2 cr`) para `tcu-inidoneos`, `cvm-participants` e `bcb-proibidos`.
- `human-revenue-funnel`: Atualiza `/comparar-kyb-brasil` com matriz *"Preço Aberto vs. Sob Consulta com CNPJ"* (sem citação nominal de concorrentes), inclui `/apis-para-lovable` em `router.php`, `.htaccess` e `sitemap.xml`, e adiciona regra de rodapé público condicional via `grid402_legal_identity()`.
- `mcp-server`: Atualiza a contagem e registro oficial de ferramentas MCP para **45 tools** (`+6`: `grid402_tcu_inidoneos`, `grid402_cvm_participants`, `grid402_bcb_proibidos`, `grid402_cnj_extract`, `grid402_monetary_correction`, `grid402_ddd_anatel`) com paridade entre stdio, HTTP Streamable e `.well-known/mcp*.json`.

## Impact

- **Backend / Serviços:** `public_html/config.php`, `public_html/index.php`, `public_html/collector.php`, `public_html/sync_sanctions.php`, `public_html/services/{tcu_inidoneos,cvm_participants,bcb_proibidos,cnj_extract,monetary_correction,ddd_anatel,first_topup_promo,compliance,dossier,batch,mercadopago,stripe}.php`, `public_html/data/ddd_anatel.json`, `public_html/services/footer_helper.php`.
- **Frontend / Rotas / SEO:** `public_html/apis_lovable.php`, `public_html/comparar.php`, `public_html/pass.php`, `public_html/catalog.php`, `public_html/trust.php`, `public_html/router.php`, `public_html/.htaccess`, `public_html/sitemap.xml`, `public_html/assets/js/i18n.js`.
- **MCP & Discovery:** `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs`, `public_html/mcp.php`, `public_html/.well-known/{x402,mcp,mcp/server-card}.json`, `public_html/openapi.json`, `public_html/pricing.json`, `public_html/llms.txt`, `public_html/llms-full.txt`, `README.md`, `.env.example`.
- **Testes:** novos arquivos `tests/test_horizonte1_apis.php`, `tests/test_first_topup_promo.php` e `tests/test_horizonte1_pages.php`, além de atualização de contagens `37 → 43` e `39 → 45` nos testes existentes.
- **Compatibilidade:** sem breaking changes — todas as rotas existentes e preços atuais de `dossier` (`10 cr`), `compliance` (`6 cr`), `cnpj`, `sanctions` e `batch` permanecem compatíveis.
