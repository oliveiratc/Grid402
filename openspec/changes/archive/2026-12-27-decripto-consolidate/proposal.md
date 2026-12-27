# Proposta: Consolidador DeCripto (`decripto-consolidate`)

## Motivação
Usuários (PF e PJ) no Brasil que realizam pagamentos e recebimentos em **USDC** fora de corretoras nacionais (autocustódia / protocolo HTTP x402) precisam atender à **DeCripto (IN RFB nº 2.291/2025)** quando o agregado mensal ultrapassa **R$ 35.000**. Hoje não há uma API/tool MCP *stateless* que consolide essas movimentações nas 4 redes do Grid402 com conversão PTAX oficial e prova criptográfica.

## O que muda
- Novo endpoint HTTP x402: `POST /v1/decripto/consolidate`
- Nova tool MCP: `decripto_consolidate`
- Serviço *stateless* (Zero-DB) que consulta transferências USDC em Base, Polygon, Arbitrum e Solana, converte para BRL via PTAX (API BCB, com fallback), calcula o enquadramento de R$ 35.000/mês e retorna JSON assinado (`_oracle_proof` + `_meta`) + exportação CSV/TXT.

## Impacto
- **Zero-DB preservado:** nenhum dado fiscal é armazenado no servidor.
- **Compatibilidade:** segue o padrão x402 v2 e MCP já adotados no Grid402.
