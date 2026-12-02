## ADDED Requirements

### Requirement: Descoberta Unificada de `/api/v1/abn` e Proveniência Austrália nos Manifestos
O gateway SHALL publicar a rota canônica única `/api/v1/abn` (com keywords `ABN`, `ACN`, `ASIC`, `company register`, `GST`) e atualizar `/api/v1/ofac` (`Australia DFAT Consolidated List, entities only`) nos manifestos `.well-known`, OpenAPI, Pricing e `llms*.txt`, cumprindo as regras estáticas de higiene e proveniência.

#### Scenario: Manifestos e OpenAPI passam nas validações de descoberta, Bazaar e higiene estática
- **GIVEN** todos os manifestos estáticos (`/.well-known/x402.json`, `/.well-known/ai-agent.json`, `/.well-known/mcp.json`, `/.well-known/mcp/server-card.json`, `/.well-known/trust.json`, `openapi.json`, `pricing.json`, `llms.txt`, `llms-full.txt`) atualizados com `abn` (`10000` raw) e `ofac` (5 blocos incluindo DFAT)
- **WHEN** executadas as suítes `tests/test_agent_discovery.php`, `tests/test_revenue_unblock_change1.php` e `scripts/validate_cdp_bazaar.php`
- **THEN** nenhum manifesto/README protegido SHALL conter o caractere `&`, nenhum dos 6 manifestos estáticos SHALL conter o termo literal `solana`, nenhum schema inline Bazaar SHALL conter `$ref` ou descrição acima de 500 caracteres, e `/.well-known/trust.json` SHALL listar ASIC (`CC BY 3.0 AU`) e Austrália DFAT (`CC BY 4.0`) em `upstream_provenance.official_open_data`.
