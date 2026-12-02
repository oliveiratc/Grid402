# Expansão Austrália/APAC: Consulta Corporativa ASIC (`/api/v1/abn`) e Sanções DFAT no `/api/v1/ofac`

## Por quê

Com o suporte nativo multi-moeda HTTP x402 v2 em **USDC** e **CAUD** (Cloud AUD via Permit2 na Polygon) ativo nos endpoints do Grid402 e a listagem oficial no registro `accepted.json` (OpenAgentBoard / Cloudfloat), a inclusão de dados corporativos e de sanções da Austrália consolida a cobertura KYB/Compliance do hub em quatro grandes blocos geográficos (Brasil, EUA, Austrália e Global). Seguindo [abn-asic-e-dfat-australia.md](../../prds/abn-asic-e-dfat-australia.md), esta mudança adiciona fontes 100% públicas, licenciadas para uso comercial e estritamente alinhadas à política Zero-PII / Entity-Only.

## O que muda

- **Novo serviço `GET /api/v1/abn` (`0.0100 USDC` / 2 créditos / `10000` raw / `0.0150 CAUD`):** consulta corporativa australiana via API CKAN oficial do **ASIC Company Dataset** (`data.gov.au`, licença **CC BY 3.0 Australia**, exclusivamente empresas sem *Sole Traders*), aceitando `?abn=` (11 dígitos) ou `?acn=` (9 dígitos) em uma única rota canônica, com validação matemática local de dígito verificador pré-cobrança (`HTTP 400`), cache Zero-DB de `86400s` (resolução dinâmica de `resource_id` + data `dataset_as_of`), resposta explícita `found: false` + `reason: "not_in_asic_company_dataset"` para entidades não-corporativas, `gst_available: false`, `_meta` e `_oracle_proof`.
- **Expansão do `GET /api/v1/ofac` para 5 blocos oficiais (inclusão da Austrália DFAT):** ingestão da **DFAT Consolidated List** (`Australian_Sanctions_Consolidated_List.xlsx`, licença **CC BY 4.0**) com filtro rigoroso **Entity-Only** (excluindo indivíduos) e campo `dfat_scope` (`included: true`, `individuals_excluded: true`, `license: "CC BY 4.0 (Commonwealth of Australia)"`), mantendo retrocompatibilidade de campos, tarifa inalterada (`0.0200 USDC` / 4 créditos / `20000` raw) e isolamento de falhas/WAF durante o sync.
- **Paridade no hub (`31 -> 32` serviços, `33 -> 34` tools MCP):** suporte ao `abn` em `POST /api/v1/batch` (`10000` raw), ferramenta MCP `grid402_abn` e descrição atualizada de `grid402_ofac` (`public_html/mcp.php` e `mcp/`), atualização de manifestos de descoberta e governança (`.well-known/{x402.json,ai-agent.json,mcp.json,mcp/server-card.json,trust.json}`, `openapi.json`, `pricing.json`, `llms.txt`, `llms-full.txt`), UI/i18n e suíte offline determinística.
- **Fora de escopo:** ABR Web Services (GUID) para status de GST em tempo real e *Sole Traders* (reservado para v2 sob demanda), ingestão de arquivos `ABN Bulk Extract` ZIP (>1 GB) e RBA Cash Rate.

## Impacto

- **Specs afetadas:** `open-data-utilities`, `mcp-server`, `agent-discovery`
- **Código afetado:**
  - `public_html/services/{abn.php,sanctions_index.php,ofac.php,batch.php}`
  - `public_html/{sync_sanctions.php,config.php,index.php,x402.php,collector.php,catalog.php,agents.php,admin.php,mcp.php,well_known_x402.php}`
  - `public_html/includes/admin_cockpit_view.php`, `public_html/assets/js/i18n.js`
  - `public_html/{pricing.json,openapi.json,llms.txt,llms-full.txt}` e `public_html/.well-known/{x402.json,mcp.json,mcp/server-card.json,ai-agent.json,trust.json}`
  - `mcp/{package.json,index.mjs,tools.mjs,test_mcp.mjs,README.md}` e `server.json`
  - `scripts/{generate_rapidapi_openapi.mjs,bazaar_seed.mjs}` e `docs/revenue/openapi/{rapidapi-global,rapidapi-all}.json`
  - `tests/test_au_abn_and_dfat.php` e ajustes de contagem/regressão nos testes afetados, `README.md`, `CHANGELOG.md`
