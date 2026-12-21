# Grid402 // Guia Oficial de Lançamento e Distribuição M2M (Base, Solana, Farcaster e MCP)

Este guia contém os templates atualizados para publicar os pacotes oficiais (**PyPI** e **npm**), submeter nos diretórios de **MCP** e divulgar o **Grid402** com foco nos endpoints de maior valor (`dossier`, `compliance`, `kyb-audit`, `ofac`, `lei`, `sec-company`, `cnpj`) e conversão para **Session Pass**.

---

## 1. Publicação nos Gerenciadores de Pacotes Oficiais

### 1.1. PyPI (`pip install grid402`)
```bash
cd python
pip install --upgrade build twine
python -m build
python -m twine upload dist/*
```

### 1.2. npm (`npm install grid402` e `npx grid402-mcp`)
```bash
cd sdk/node
npm publish --access public

cd ../../mcp
npm publish --access public
```

---

## 2. Templates de Divulgação para Farcaster (Warpcast) e X

### Template 1: Canais `/base` e `/ai-agents` (Foco em KYB/Compliance e `_oracle_proof`)
> Your AI agent can now run verifiable KYB & Compliance checks with zero API keys.
>
> Grid402 exposes 35 live APIs and 37 MCP tools (100% uptime, HTTP x402 v2 on Base, Polygon, Arbitrum & Solana):
> - KYB 360 Dossier (verdict: APPROVED / FLAGGED / REJECTED) — $0.05 USDC
> - OFAC / DFAT Sanctions, GLEIF LEI, US SEC EDGAR & Brazil CNPJ
> - ECDSA secp256k1 oracle proof (`_oracle_proof`) on every response
>
> Add to Claude Desktop / Cursor in 10s:
> ```json
> {
>   "mcpServers": {
>     "grid402": {
>       "command": "npx",
>       "args": ["-y", "grid402-mcp"]
>     }
>   }
> }
> ```
>
> Pay per call with x402 v2 gasless OR grab a prepaid Session Pass (USDC / Stripe / Pix) for <15ms calls:
> https://grid402.online/pass

### Template 2: Canal `/build` (Foco Técnico: Zero-DB, Idempotência e Spend Controls)
> Built an M2M verifiable oracle hub with 35 APIs & 37 MCP tools — Zero-DB flat-file architecture, atomic flock anti-replay, Idempotency-Key, Spend Controls and ECDSA `_oracle_proof` on every response.
>
> Supports HTTP x402 v2 gasless (Base, Polygon, Arbitrum, Solana) and prepaid Session Pass (<15ms latency).
>
> Live catalog & specs: https://grid402.online/catalog
> Agent spec: https://grid402.online/llms.txt

---

## 3. Submissão nos Diretórios Globais de MCP e Agentes

### 3.1. Smithery.ai
O arquivo `smithery.yaml` na raiz já está configurado. Para submeter:
1. Acesse [https://smithery.ai/submit](https://smithery.ai/submit)
2. Informe `https://github.com/oliveiratc/Grid402`

### 3.2. Glama.ai
O arquivo `glama.json` já está configurado com `grid402-mcp` (37 tools / 35 APIs). Confirme a indexação no painel do Glama.

### 3.3. `awesome-mcp-servers` (GitHub)
Abra uma Pull Request em [punkpeye/awesome-mcp-servers](https://github.com/punkpeye/awesome-mcp-servers) com:
```markdown
- [Grid402 MCP Server](https://github.com/oliveiratc/Grid402/tree/main/mcp) - 37 verifiable oracle tools and 35 APIs (KYB 360 Dossier, OFAC/DFAT Sanctions, GLEIF LEI, US SEC EDGAR, Brazil CNPJ, DNS/SSL/OSV) with ECDSA proofs via HTTP x402 v2 (Base, Polygon, Arbitrum, Solana) or prepaid Session Pass.
```
