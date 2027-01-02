# Spec Delta

## MODIFIED Requirements

### Requirement: Inicialização do Protocolo MCP via Stdio
O servidor MCP SHALL responder a requisições JSON-RPC de inicialização e listar todas as 45 ferramentas oficiais via transporte `stdio`, mantendo paridade exata com `public_html/mcp.php` e `.well-known/mcp*.json`.

#### Scenario: Listagem de ferramentas disponíveis
- **GIVEN** o servidor MCP em execução via `node index.mjs`
- **WHEN** o cliente MCP envia uma requisição `tools/list`
- **THEN** o servidor SHALL retornar todas as 45 ferramentas registradas em `mcp/tools.mjs`, incluindo `grid402_tcu_inidoneos`, `grid402_cvm_participants`, `grid402_bcb_proibidos`, `grid402_cnj_extract`, `grid402_monetary_correction` e `grid402_ddd_anatel`
