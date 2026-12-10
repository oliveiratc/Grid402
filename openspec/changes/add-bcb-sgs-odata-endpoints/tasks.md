# Tasks

## 1. Cliente Unificado BCB SGS, Configuração e Upgrade de `indicators`

- [x] 1.1 Documentar em `.env.example` as variáveis `GRID402_BCB_SGS_ODATA_ENABLED`, `GRID402_BCB_SGS_ODATA_BASE_URL`, `GRID402_BCB_SGS_ODATA_PATH_TEMPLATE` e `GRID402_BCB_SGS_CACHE_MAX_FILES` e validar que o arquivo carrega sem erros de sintaxe.
- [x] 1.2 Implementar `public_html/services/bcb_sgs_client.php` com *Adapter Pattern* (Driver Primário OData + Driver Fallback REST + busca em lote via `curl_multi` + transporte mockado `$GLOBALS['grid402_bcb_sgs_http_transport']`) e verificar com teste unitário offline cobrindo OData OK, OData falha -> REST fallback e falha total.
- [x] 1.3 Atualizar internamente `public_html/services/indicators.php` para consumir `bcb_sgs_client.php` mantendo 100% do contrato `schema_version: 2` e confirmar retrocompatibilidade via teste automatizado.

## 2. Novos Micro-Serviços (`bcb-sgs`, `inflation-br`, `macro-br`)

- [x] 2.1 Implementar `public_html/services/bcb_sgs.php` com validação de `series`, `last` (`1..120`), janela `start`/`end` (máx. 5 anos / 120 pontos), cache atômico em `private_data/sgs_cache/` (TTL `3600s` e eviction por *mtime* no teto de 500 arquivos), *stale-if-error*, HTTP 503 *fail-closed* e `grid402_teaser_bcb_sgs()`; validar todos os cenários em `tests/test_bcb_sgs_endpoints.php`.
- [x] 2.2 Implementar `public_html/services/inflation_br.php` agregando IPCA (`433`), INPC (`188`), IGP-M (`189`) e IGP-DI (`190`) com acumulado 12m composto, TTL `21600s`, *stale-if-error*, HTTP 503 *fail-closed* e `grid402_teaser_inflation_br()`; validar em `tests/test_bcb_sgs_endpoints.php`.
- [x] 2.3 Implementar `public_html/services/macro_br.php` agregando IBC-Br (`24363`), TR (`226`), Reservas Internacionais (`13621`), Taxa Média de Juros (`20714`) e Inadimplência SFN (`21082`) com TTL `21600s`, tolerância parcial controlada, *stale-if-error*, HTTP 503 *fail-closed* e `grid402_teaser_macro_br()`; validar em `tests/test_bcb_sgs_endpoints.php`.

## 3. Integração no Roteador, Catálogo e Telemetria

- [x] 3.1 Registrar `bcb-sgs`, `inflation-br` e `macro-br` em `public_html/config.php` (elevando para 35 serviços, 1 crédito / `0.0050 USDC` cada) e verificar via CLI PHP `count(grid402_get_utility_services()) === 35`.
- [x] 3.2 Integrar roteamento, preços, validação pré-cobrança (`400` no `bcb-sgs`), teasers HTTP `402`, `Idempotency-Key`, ponte RapidAPI e assinatura `_meta` + `_oracle_proof` em `public_html/index.php`.
- [x] 3.3 Atualizar `public_html/collector.php` (35/35 UP dentro de `<400ms`), `public_html/catalog.php`, `public_html/trust.php` e `scripts/verify_storage_integrity.php`; validar executando `php scripts/verify_storage_integrity.php`.

## 4. Paridade MCP (37 Tools) e Documentação / Descoberta

- [x] 4.1 Adicionar `grid402_bcb_sgs`, `grid402_inflation_br` e `grid402_macro_br` em `public_html/mcp.php`, `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs`, `public_html/.well-known/mcp.json` e `public_html/.well-known/mcp/server-card.json`, verificando paridade de 37 ferramentas via `node mcp/test_mcp.mjs`.
- [x] 4.2 Atualizar `public_html/openapi.json`, `public_html/llms.txt`, `public_html/llms-full.txt` e `README.md` (garantindo zero ocorrências do caractere `&`), validando via `php tests/test_agentkit_integration.php`.

## 5. Homologação Completa e Empacotamento

- [x] 5.1 Criar e executar `tests/test_bcb_sgs_endpoints.php` e rodar toda a bateria de homologação (`verify_storage_integrity.php`, `test_maturity_and_m2m_controls.php`, `test_concurrency_and_load.php`, `test_session_pass_statement.php`, `test_agentkit_integration.php`, `test_e2e_full.php`, `node mcp/test_mcp.mjs` e `openspec validate --all --strict`).
- [x] 5.2 Gerar o pacote de deploy atualizado executando `powershell -ExecutionPolicy Bypass -File scripts/package_deploy.ps1` e confirmar criação de `dist/grid402_hostinger_deploy.zip`.

## 6. Pós-15/12/2026: Ativação e Homologação do Driver OData

- [ ] 6.1 Inspecionar o Swagger oficial em `https://www3.bcb.gov.br/sgspub/rest/odata-docs` após 15/12/2026, ajustar `GRID402_BCB_SGS_ODATA_PATH_TEMPLATE` se necessário, validar chamada real no `bcb_sgs_client.php` e ativar `GRID402_BCB_SGS_ODATA_ENABLED=true`.

## Workflow follow-up

- Após concluir e aprovar a implementação, arquivar a change com `openspec archive add-bcb-sgs-odata-endpoints` e validar o resultado.
