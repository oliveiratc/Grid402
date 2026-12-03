## ADDED Requirements

### Requirement: CHECKOUT_OPTIONS no MCP Destacando Cartão USD Nativo em /pass
O servidor MCP (`mcp/tools.mjs`) MUST expor em `CHECKOUT_OPTIONS` o checkout cartão USD nativo direto em `https://grid402.online/pass` (`$5`, `$15/mo`, `$49/mo`) ao lado das opções Pix BRL e `MCPTRY50`.

#### Scenario: Desafio 402 no MCP inclui opção nativa de cartão USD em /pass
- GIVEN o catálogo `CHECKOUT_OPTIONS` em `mcp/tools.mjs`
- WHEN uma tool retorna instruções de recarga/checkout após `HTTP 402`
- THEN as opções MUST incluir o checkout cartão USD nativo (`$5` / `$15` / `$49` em `https://grid402.online/pass`)
