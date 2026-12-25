## ADDED Requirements

### Requirement: Ferramenta MCP `grid402_x402_guard` com paridade total
O servidor MCP (`mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs` e `public_html/mcp.php`) SHALL expor a ferramenta `grid402_x402_guard` mapeada para `POST /api/v1/x402-guard`, mantendo paridade exata entre Node MCP e endpoint PHP MCP (incrementando o total atual de 37 para 38 ferramentas).

#### Scenario: Listagem e execução de `grid402_x402_guard`
- **GIVEN** o servidor MCP inicializado
- **WHEN** um cliente MCP envia `tools/list` e invoca `grid402_x402_guard` com um desafio x402 v2
- **THEN** a ferramenta `grid402_x402_guard` SHALL estar registrada com schema validado em `mcp/tools.mjs`, `mcp/index.mjs` e `public_html/mcp.php` e retornar o relatório assinado do endpoint (ou desafio 402 estruturado sem chave configurada).
