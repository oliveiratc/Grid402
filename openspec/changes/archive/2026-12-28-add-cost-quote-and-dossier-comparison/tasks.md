## 1. Testes (RED)

- [x] 1.1 Criar `tests/test_cost_quote.php` cobrindo todos os cenários da spec `cost-quote`

## 2. Núcleo

- [x] 2.1 Implementar `grid402_session_pass_credit_tiers()` e `grid402_build_cost_quote()` em `public_html/x402.php`
- [x] 2.2 Injetar `quote` em `grid402_respond_402`
- [x] 2.3 Adicionar `tier_equivalence` ao preview do `pass` em `public_html/index.php`

## 3. MCP e documentação

- [x] 3.1 Atualizar descrições de `grid402_dossier`, `grid402_kyb_audit` e `grid402_compliance` em `mcp/tools.mjs`
- [x] 3.2 Documentar `quote` em `public_html/llms.txt` e `public_html/openapi.json`

## 4. Verificação

- [x] 4.1 Rodar `tests/test_cost_quote.php`, `test_teaser_preview.php`, `test_agentkit_integration.php` e `node mcp/test_mcp.mjs`
- [x] 4.2 `openspec validate --all --strict`

