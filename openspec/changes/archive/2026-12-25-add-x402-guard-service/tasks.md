## 1. Serviço PHP `x402-guard` (sem dependências extras e sem `mbstring`)
- [x] 1.1 Criar `public_html/services/x402_guard.php` portando as regras puras de `@402guard/core` (parser Base64/JSON v2, anti-SSRF incluindo IPs ofuscados, USDC canônico Base Mainnet/Sepolia, `payTo`, `domain mismatch`, preço, punycode e *prompt injection*).
- [x] 1.2 Adicionar enriquecimento opcional (`enrich: true`) integrando leitura segura a `sanctions_index.php` (sem mascarar índice ausente como limpo) e referência opcional a `token_safety.php` / `domain_audit.php`.

## 2. Integração no gateway, catálogo e paridade MCP
- [x] 2.1 Registrar `x402-guard` (`1 crédito = 5.000 raw = 0.0050 USDC`) em `public_html/config.php`, `public_html/collector.php`, `public_html/index.php` (roteamento `POST`, validação/SSRF pré-cobrança, `Idempotency-Key`, `_meta` e `grid402_sign_data` por referência), `public_html/catalog.php` e `public_html/trust.php`.
- [x] 2.2 Adicionar `grid402_x402_guard` mantendo paridade das 38 ferramentas em `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs` e `public_html/mcp.php`.
- [x] 2.3 Atualizar `public_html/openapi.json`, `public_html/llms.txt`, `public_html/llms-full.txt` e `README.md` (conferindo zero caractere `&` em `README.md`, `mcp/README.md`, `integrations/agentkit/README.md` e `smithery.yaml`).

## 3. Testes e empacotamento
- [x] 3.1 Adicionar testes cobrindo `ALLOW`, `WARN`, `BLOCK` (`NON_CANONICAL_ASSET`, `INVALID_PAYTO_ADDRESS`, `PROMPT_INJECTION_DETECTED`, `SSRF_BLOCKED` pré-cobrança), `enrich: true` com índice presente/ausente, desafio `402` (`5000` raw) e `_oracle_proof`.
- [x] 3.2 Executar bateria de homologação do Grid402 (`verify_storage_integrity.php`, `test_maturity_and_m2m_controls.php`, `test_agentkit_integration.php`, `test_e2e_full.php`, `node mcp/test_mcp.mjs` e `openspec validate --specs --strict`) e gerar `dist/grid402_hostinger_deploy.zip` via `scripts/package_deploy.ps1`.
