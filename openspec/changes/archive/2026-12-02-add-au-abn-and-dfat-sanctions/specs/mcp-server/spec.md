## ADDED Requirements

### Requirement: Ferramenta MCP `grid402_abn` e Descrição Atualizada de `grid402_ofac`
O servidor MCP remoto (`public_html/mcp.php`) e o pacote npm `mcp/` SHALL expor a ferramenta read-only `grid402_abn` (`0.0100 USDC` / 2 créditos, aceitando `abn` ou `acn` e `payment_tx_hash` opcional) elevando o total para `34` ferramentas, e SHALL atualizar a descrição de `grid402_ofac` para informar a inclusão da lista australiana **DFAT Consolidated List (entities only)**.

#### Scenario: Listagem tools/list no MCP inclui grid402_abn e menciona DFAT em grid402_ofac
- **GIVEN** um cliente MCP conectado via HTTP (`/mcp`) ou stdio (`mcp/index.mjs`)
- **WHEN** solicita `tools/list`
- **THEN** a lista SHALL conter exatamente `34` ferramentas incluindo `grid402_abn` com parâmetros `abn` e `acn`, e a descrição de `grid402_ofac` SHALL mencionar `Australia DFAT Consolidated List`.

#### Scenario: Invocação paga de grid402_abn via MCP retorna payload ASIC verificado
- **GIVEN** uma chamada `tools/call` para `grid402_abn` com `{"abn":"53004085616"}` e Session Pass ou pagamento x402 válido
- **WHEN** o servidor MCP processa a chamada
- **THEN** SHALL retornar os dados corporativos normalizados da ASIC com `dataset_as_of`, `_meta` e `_oracle_proof`.
