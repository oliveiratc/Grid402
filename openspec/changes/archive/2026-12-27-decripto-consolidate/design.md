# Design: Consolidador DeCripto (`decripto-consolidate`)

## Arquitetura
- **Stateless / Zero-DB:** Toda a execução ocorre em memória por requisição.
- **Camada de Coleta On-chain:** Adaptadores por rede (EVM: Base, Polygon, Arbitrum; SVM: Solana) filtrando contratos oficiais de USDC no intervalo UTC correspondente ao mês `YYYY-MM` (ajustado para BRT `-03:00`).
- **Camada de Cotação (PTAX BCB):** Cliente HTTP para a API Olinda do Banco Central (`PTAX`), com cache em memória de curta duração (TTL) por data e fallback para API de mercado.
- **Camada de Formatação:** Geração do resumo (`summary`), lista de operações (`operations[]`) e string `csv_export` pronta para conferência no e-CAC.
- **Assinatura e Paywall:** Middleware x402 v2 na rota `POST /v1/decripto/consolidate` + assinatura ECDSA `secp256k1` (`_oracle_proof` + `_meta`), além de exposição via tool `decripto_consolidate` no servidor MCP.
