# Design: Otimização de Conversão MCP

## Decisões Técnicas
1. **`public_html/mcp.php`:**
   - Alterar `MCP_AUTO_TRIAL_DAILY_LIMIT = 1` (mantendo `grid402_env('GRID402_MCP_AUTO_TRIAL_DAILY_LIMIT', ...)` para que testes possam sobrescrever).
   - Em `mcp_payment_required_result()`, gerar um `preview` leve (ex.: chamando helper de preview existente ou resumo seguro do serviço quando aplicável, sem nunca vazar dados completos nem quebrar em falha de upstream) e formatar `$humanMessage` de forma concisa com links diretos de checkout.
   - Atualizar descrição de `grid402_summary` para `"all 35 Grid402 services (free)"`.
2. **`public_html/pass.php`, `public_html/agents.php`, `public_html/index.php`:**
   - Em `pass.php`, adicionar bloco JSON Remote MCP em `#mp-token-snippet` e na seção `How to use the token`.
   - Em `agents.php`, colocar o card/snippet Remote MCP (`https://grid402.online/mcp`) antes do `npx -y grid402-mcp@latest`.
   - Em `index.php`, trocar a aba `tab-smithery` (e seu botão de aba) para `Remote MCP (Zero Install)` apontando para `https://grid402.online/mcp` + TryPoncho.
3. **Pacote `mcp/` e Manifestos:**
   - Atualizar `mcp/package.json` e `server.json` para `2.3.1`, `glama.json` para `37` tools / `35` APIs, `mcp/tools.mjs` (`CHECKOUT_OPTIONS` em inglês), `mcp/README.md` (tabela completa com 37 tools, zero `&`) e `docs/AGENT_MARKETPLACE_SUBMISSIONS.md`.
