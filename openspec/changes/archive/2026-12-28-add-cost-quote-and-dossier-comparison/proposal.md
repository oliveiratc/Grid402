## Why

A análise competitiva de 28/12/2026 mostrou que concorrentes (Brazilayer, Apify, Direct Data, AgentBIT, Limitguard) vencem na percepção de preço e na clareza de custo antes da compra. O Grid402 cobra `0,050 USDC` pelo Dossiê 360 contra `US$ 0,003` de uma triagem simples de sanções, mas o 402 hoje não explica o que está incluso nem quanto cada Session Pass rende em chamadas. O comprador (humano ou agente) não consegue justificar o preço.

## What Changes

- O payload HTTP 402 passa a incluir um bloco `quote` com custo em créditos e USDC, equivalência de cada pacote de Session Pass em chamadas daquele serviço e o que está incluso na resposta.
- Para `dossier`, `kyb-audit`, `compliance` e `sanctions`, o `quote` inclui `comparison` (consulta simples de sanções vs Dossiê 360 Verificado), destacando evidências, proveniência e prova ECDSA.
- O preview do endpoint `pass` passa a informar quantos dossiês, CNPJs e auditorias KYB cada pacote compra.
- A descrição das ferramentas MCP `grid402_dossier`, `grid402_kyb_audit` e `grid402_compliance` passa a mostrar custo e conteúdo incluso.
- Nenhuma mudança de preço, de requisitos de pagamento ou de cobrança.

## Capabilities

### New Capabilities
- `cost-quote`: bloco de cotação de custo e comparativo de valor nas respostas 402 e no MCP.

### Modified Capabilities

Nenhuma.

## Impact

- `public_html/x402.php` (novo helper `grid402_build_cost_quote` e injeção em `grid402_respond_402`).
- `public_html/index.php` (preview do `pass`).
- `mcp/tools.mjs` (descrições) e paridade de 38 ferramentas preservada.
- `public_html/llms.txt` e `openapi.json` (documentação do campo `quote`).
- Novo teste `tests/test_cost_quote.php`.
- Fora de escopo: cached vs fresh, novas listas de sanções, alteração de preços.
