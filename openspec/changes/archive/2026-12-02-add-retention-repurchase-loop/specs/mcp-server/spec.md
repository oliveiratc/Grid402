## ADDED Requirements

### Requirement: Aviso de Saldo Baixo no MCP
O servidor MCP (`mcp/tools.mjs` e `public_html/mcp.php`) MUST anexar um aviso legível de saldo baixo com créditos restantes e link de recarga (`https://grid402.online/pass`) sempre que uma chamada paga via Session Pass retornar saldo baixo (`X-Pass-Low-Balance: true`), preservando integralmente o resultado original da ferramenta.

#### Scenario: Tool MCP recebe header X-Pass-Low-Balance true
- GIVEN uma chamada a uma tool paga no MCP (`mcp/tools.mjs` ou `public_html/mcp.php`) autenticada com Session Pass
- WHEN a resposta da API indica `X-Pass-Low-Balance: true` com `X-Pass-Remaining: 4`
- THEN o retorno da tool MCP MUST preservar o JSON/conteúdo original da consulta
- AND MUST incluir aviso informando os 4 créditos restantes e a URL `https://grid402.online/pass` para recarga
