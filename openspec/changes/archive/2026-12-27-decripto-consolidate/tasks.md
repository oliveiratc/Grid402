# Tasks: Consolidador DeCripto (`decripto-consolidate`)

- [x] 1. Criar módulo de validação de entrada (`wallets`, `period`, `profile`, `networks`)
- [x] 2. Implementar cliente PTAX (API BCB) com fallback para cotação de mercado
- [x] 3. Implementar coletores de transferências USDC (Base, Polygon, Arbitrum e Solana)
- [x] 4. Implementar motor de consolidação, classificação e cálculo do teto R$ 35.000
- [x] 5. Implementar gerador de exportação CSV/TXT compatível com conferência e-CAC
- [x] 6. Expor rota `POST /v1/decripto/consolidate` com paywall x402 v2 e assinatura `_oracle_proof`
- [x] 7. Registrar tool `decripto_consolidate` no servidor MCP
- [x] 8. Escrever testes unitários e de integração cobrindo todos os cenários da spec
