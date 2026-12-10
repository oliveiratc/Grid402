# Proposal

## Why

Em 09/12/2026, o Banco Central do Brasil anunciou (Nota nº 21351 e Comunicado nº 46.468) o lançamento da nova plataforma do Sistema Gerenciador de Séries Temporais (SGS) com API OData a partir de **15/12/2026** e a desativação definitiva do serviço web SOAP legado (`FachadaWSSGS.wsdl`) em **15/01/2027**. Expandir o Grid402 com novos endpoints sobre essa base atende imediatamente desenvolvedores/ERPs brasileiros em migração e agentes autônomos (MCP/x402) que demandam séries macroeconômicas normalizadas, cacheadas e assinadas criptograficamente (`_oracle_proof`).

## What Changes

- Criação do cliente unificado `public_html/services/bcb_sgs_client.php` com *Adapter Pattern*: Driver Primário **BCB SGS OData** (habilitável após publicação do Swagger em 15/12/2026) e Driver Fallback Automático **BCB SGS REST** (`api.bcb.gov.br`), com suporte a transporte mockado offline.
- Adição de **3 novos endpoints pagos** (precificação de penetração agressiva: **1 crédito / `0.0050 USDC`** cada na escala `v2_5000`, levando o catálogo de 32 para **35 serviços**):
  - `GET /api/v1/bcb-sgs`: consulta genérica de qualquer série numérica do SGS (`series`, `last` até 120 pontos ou janela `start`/`end` de até 5 anos), com cache em disco limitado a 500 arquivos por eviction LRU/mtime e *stale-if-error*.
  - `GET /api/v1/inflation-br`: bundle curado de inflação e reajustes (IPCA `433`, INPC `188`, IGP-M `189`, IGP-DI `190`) com variação mensal e acumulado 12 meses.
  - `GET /api/v1/macro-br`: bundle curado macroeconômico e de crédito (IBC-Br `24363`, TR `226`, Reservas Internacionais `13621`, Taxa Média de Juros `20714` e Inadimplência SFN `21082`).
- Upgrade interno retrocompatível de `GET /api/v1/indicators` para consumir o cliente unificado sem alterar seu contrato JSON (`schema_version: 2`).
- Atualização do porteiro x402 (`index.php`, teasers 402, `Idempotency-Key`, RapidAPI), telemetria (`collector.php` -> `35/35 UP`), catálogo/descoberta (`config.php`, `catalog.php`, `trust.php`, `openapi.json`, `llms.txt`, `llms-full.txt`, `README.md`) e paridade MCP de 34 para **37 ferramentas** (`public_html/mcp.php`, `mcp/tools.mjs`, `mcp/index.mjs`, `.well-known/mcp*.json`).

## Capabilities

### New Capabilities
<!-- Nenhuma nova capability raiz necessária; os requisitos encaixam diretamente nas capabilities existentes abaixo. -->

### Modified Capabilities
- `open-data-utilities`: adiciona requisitos do cliente unificado BCB SGS (OData + REST fallback), os 3 novos endpoints (`bcb-sgs`, `inflation-br`, `macro-br`) e o upgrade interno retrocompatível de `indicators`.
- `mcp-server`: adiciona as 3 novas ferramentas MCP (`grid402_bcb_sgs`, `grid402_inflation_br`, `grid402_macro_br`), elevando a paridade de 34 para **37 ferramentas**.
- `telemetry-collector`: registra `bcb-sgs`, `inflation-br` e `macro-br` na coleta e no `summary_free.json` (`35/35 UP` dentro do orçamento `<400ms`).

## Impact

- **Código PHP (`public_html/`):** `services/bcb_sgs_client.php` (novo), `services/bcb_sgs.php` (novo), `services/inflation_br.php` (novo), `services/macro_br.php` (novo), `services/indicators.php`, `config.php`, `index.php`, `collector.php`, `catalog.php`, `trust.php`, `mcp.php`.
- **MCP & Descoberta:** `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs`, `public_html/.well-known/mcp.json`, `public_html/.well-known/mcp/server-card.json`, `public_html/openapi.json`, `public_html/llms.txt`, `public_html/llms-full.txt`, `README.md`, `.env.example`.
- **Testes & Scripts:** `tests/test_bcb_sgs_endpoints.php` (novo), `scripts/verify_storage_integrity.php`.
- **Fora de escopo:** novas páginas HTML de calculadora ou guia interativo de migração SOAP→REST no site.
