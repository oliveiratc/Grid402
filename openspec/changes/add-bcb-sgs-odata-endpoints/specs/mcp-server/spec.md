# Spec Delta

## ADDED Requirements

### Requirement: Ferramentas MCP BCB SGS, Inflação BR e Macro BR (37 tools)
O servidor MCP do Grid402 (HTTP Streamable em `/mcp` e pacote stdio `grid402-mcp`) SHALL expor as ferramentas `grid402_bcb_sgs`, `grid402_inflation_br` e `grid402_macro_br` com paridade completa de schemas e metadados, elevando o total de 34 para 37 ferramentas registradas.

#### Scenario: Listagem de ferramentas MCP sincronizada (37 tools)
- **WHEN** um cliente MCP solicita `tools/list` no servidor stdio, em `/mcp` ou nos manifestos `.well-known/mcp*.json`
- **THEN** a lista retorna exatamente 37 ferramentas incluindo `grid402_bcb_sgs`, `grid402_inflation_br` e `grid402_macro_br`

#### Scenario: Chamada da ferramenta grid402_bcb_sgs com parâmetros opcionais
- **WHEN** um agente invoca `grid402_bcb_sgs` com `series` obrigatório e `last` ou `start`/`end` opcionais
- **THEN** o cliente MCP encaminha os parâmetros para `/api/v1/bcb-sgs` preservando pagamento x402/Session Pass e retornando o payload assinado
