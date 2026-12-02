# Tarefas — Expansão Austrália/APAC (`/api/v1/abn` ASIC + DFAT no `/api/v1/ofac`)

## 1. Serviço `/api/v1/abn` (`public_html/services/abn.php`)
- [x] 1.1. Implementar validação de entrada (`grid402_abn_validate_input`) e algoritmos locais de dígito verificador para **ABN** (11 dígitos, mod 89) e **ACN** (9 dígitos, mod 10) retornando HTTP `400` pré-cobrança em formato/checksum inválido.
- [x] 1.2. Implementar transporte HTTP injetável (`$httpTransport` / `$GLOBALS['grid402_abn_http_override']`), resolução dinâmica de `resource_id` + `dataset_as_of` via CKAN `package_show?id=asic-companies` (cache 24h) e consulta via `datastore_search` com invalidação automática em HTTP `404` e cache Zero-DB por chave (`86400s`).
- [x] 1.3. Implementar `grid402_get_abn_data()` e `grid402_preview_abn()` retornando HTTP `200` com `found: true` ou `found: false` (`reason: "not_in_asic_company_dataset"` + `note` para entidades não-corporativas), `gst_available: false`, `dataset_as_of`, atribuição `CC BY 3.0 AU` à ASIC e erro `503` *Fail-Closed* em falha upstream sem cache.

## 2. Integração Austrália DFAT (Entity-Only) no `/api/v1/ofac`
- [x] 2.1. Implementar leitor `.xlsx` leve (`grid402_sanctions_extract_xlsx_entries`) em `public_html/services/sanctions_index.php` usando `ZipArchive` com fallback em PHP puro (`gzinflate`) para extrair `xl/sharedStrings.xml` e `xl/worksheets/sheet1.xml`.
- [x] 2.2. Implementar parser da DFAT Consolidated List em `sanctions_index.php` com filtro estrito `Type = Entity` (descartando `Individual`), agrupamento de aliases por `Reference` e fonte `au_dfat` (`CC BY 4.0`).
- [x] 2.3. Atualizar `public_html/sync_sanctions.php` para baixar `Australian_Sanctions_Consolidated_List.xlsx` (com suporte a fixture local via `--from-dir` e isolamento de falhas/WAF preservando cópia anterior em disco sem impactar OFAC/ONU/UE/UK).
- [x] 2.4. Atualizar `public_html/services/ofac.php` para incluir a DFAT como 5ª lista verificada, adicionar atribuição `CC BY 4.0` e expor `dfat_scope` (`included`, `individuals_excluded: true`, `license`) preservando 100% dos campos anteriores.

## 3. Roteamento, Precificação, Batch e Painéis
- [x] 3.1. Registrar `abn` (`0.0100 USDC`, `2` créditos, `10000` raw, cache `86400s`, `official_open_data`) em `public_html/config.php` e atualizar metadados de `ofac` para 5 blocos oficiais.
- [x] 3.2. Integrar `abn` em `public_html/index.php` (`$validApiEndpoints`, `$isTwoCreditTier`, validação pré-cobrança, execução paga, `slowMovingApis` TTL `86400s`), `public_html/x402.php` (`grid402_bazaar_service_metadata`) e `public_html/services/batch.php` (`10000` raw).
- [x] 3.3. Atualizar `public_html/collector.php`, `public_html/catalog.php`, `public_html/agents.php`, `public_html/admin.php`, `public_html/includes/admin_cockpit_view.php` e `public_html/assets/js/i18n.js` (e bump de versão se aplicável).

## 4. MCP, Discovery, Trust e Documentação
- [x] 4.1. Adicionar `grid402_abn` e atualizar descrição de `grid402_ofac` em `public_html/mcp.php`, `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs`, `mcp/README.md`, `mcp/package.json` e `server.json`.
- [x] 4.2. Atualizar manifestos `.well-known/{x402.json,ai-agent.json,mcp.json,mcp/server-card.json,trust.json}`, `public_html/{openapi.json,pricing.json,llms.txt,llms-full.txt}`, `README.md`, `CHANGELOG.md` e executar `scripts/generate_rapidapi_openapi.mjs` (garantindo zero `&`, zero literal `solana` nos 6 manifestos estáticos e zero `$ref` no Bazaar).

## 5. Testes e Verificação
- [x] 5.1. Criar `tests/test_au_abn_and_dfat.php` cobrindo validação de checksum ABN/ACN, resposta ASIC `found: true` e `not_in_asic_company_dataset`, cache/invalidação 404, Fail-Closed `503` com estorno no Session Pass, desafio `402` com USDC + CAUD, lote `/batch`, ingestão `.xlsx` da DFAT com exclusão de `Individual`, match de entidade DFAT no `/ofac` e isolamento de falha DFAT no sync.
- [x] 5.2. Atualizar contagens nos testes afetados e rodar a suíte completa de regressão (`test_au_abn_and_dfat.php`, `test_agent_discovery.php`, `test_revenue_unblock_change1.php`, `test_legal_lgpd_gdpr_compliance.php`, `scripts/validate_cdp_bazaar.php`, `mcp/test_mcp.mjs` e sintaxe `php -l`).
