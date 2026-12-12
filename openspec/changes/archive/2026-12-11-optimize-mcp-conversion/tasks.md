# Tasks: `optimize-mcp-conversion`

- [ ] 1. Atualizar `public_html/mcp.php`: `MCP_AUTO_TRIAL_DAILY_LIMIT = 1`, adicionar `preview` no `PaymentRequired` e atualizar descrição de `grid402_summary` para 35 serviços.
- [ ] 2. Atualizar `public_html/pass.php` e `public_html/agents.php` com snippets copy-paste de Remote MCP (`https://grid402.online/mcp` + `Authorization: Bearer pass_g402_...`).
- [ ] 3. Substituir a aba Smithery (`404`) em `public_html/index.php` pela aba **Remote MCP (Zero Install)**.
- [ ] 4. Atualizar `mcp/tools.mjs` (`CHECKOUT_OPTIONS` em inglês), `mcp/package.json` (`2.3.1`), `server.json` (`2.3.1`), `glama.json`, `public_html/.well-known/mcp.json`, `public_html/.well-known/mcp/server-card.json`, `mcp/README.md` e `docs/AGENT_MARKETPLACE_SUBMISSIONS.md`.
- [ ] 5. Executar toda a suíte de validação (`tests/*.php`, `node mcp/test_mcp.mjs`, `openspec validate --all --strict`) e gerar `dist/grid402_hostinger_deploy.zip`.
- [ ] 6. Verificar autenticação local de `npm` / `mcp-publisher` e publicar `grid402-mcp@2.3.1` / `server.json` se autenticado (ou reportar comandos prontos).
