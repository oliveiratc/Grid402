# decripto Specification

## Purpose
Consolidar movimentações mensais de USDC (Base, Polygon, Arbitrum e Solana) de forma *stateless* (Zero-DB), convertendo valores via PTAX BCB com reporte explícito de cobertura (`complete`, `partial`, `unavailable`), falha fail-closed e exportação CSV para conferência DeCripto (IN RFB nº 2.291/2025).

## Requirements

### Requirement: Validação de entrada
O sistema DEVE validar `wallets` (array não vazio de endereços válidos EVM ou Solana), `period` (formato `YYYY-MM`) e `profile` (`PF` ou `PJ`), retornando HTTP `400` em caso de erro.

#### Scenario: Requisição inválida
- **WHEN** `wallets` estiver vazio ou `period` for inválido
- **THEN** o endpoint retorna HTTP `400` com mensagem descritiva do campo inválido

### Requirement: Consolidação multi-rede de USDC
O sistema DEVE consultar transferências de USDC nas redes informadas (padrão: Base, Polygon, Arbitrum, Solana) dentro do mês `period`, com paginação explícita (Solana via ATA SPL USDC e cursor `before`, EVM via `page`/`offset`) e failover entre RPCs Solana configurados.

#### Scenario: Consolidação mensal com sucesso
- **WHEN** são informadas carteiras válidas e um período `YYYY-MM` e todas as fontes respondem integralmente
- **THEN** o sistema retorna todas as operações de USDC do período classificadas (entrada, saída ou transferência entre carteiras informadas), com `coverage_status: "complete"` e `summary.is_complete: true`

#### Scenario: Fonte indisponível não é apresentada como ausência de movimentações
- **WHEN** uma fonte on-chain falha (HTTP 4xx/5xx, timeout, JSON inválido ou erro JSON-RPC mesmo com HTTP 200)
- **THEN** o sistema marca a rede como `unavailable` ou `partial` em `network_status` com alerta em `warnings`; se todas as fontes falharem, retorna HTTP `503` (sem cobrança efetiva e sem `_oracle_proof`)

#### Scenario: Resultado truncado por limite de paginação, detalhes ou tempo
- **WHEN** a paginação ou detalhamento de transações atinge o limite de segurança antes de cobrir todo o período `YYYY-MM` ou falha parte das chamadas `getTransaction`
- **THEN** o sistema retorna `coverage_status: "partial"`, `summary.is_complete: false`, `network_status.<rede>.truncated` ou `failed_transactions` e registra o motivo em `warnings`

### Requirement: Conversão USD/BRL via PTAX BCB
O sistema DEVE converter cada operação para BRL utilizando a cotação PTAX oficial do Banco Central do Brasil na data da operação, com fallback para cotação de mercado/dia útil anterior quando indisponível.

#### Scenario: Cotação em fim de semana ou feriado
- **WHEN** a operação ocorre em data sem PTAX publicada
- **THEN** o sistema aplica o fallback configurado e registra a fonte usada na operação

#### Scenario: Indisponibilidade total de cotação USD/BRL
- **WHEN** tanto BCB PTAX quanto o fallback de mercado falham
- **THEN** o sistema retorna erro estruturado HTTP `503` sem lançar exceção não tratada

### Requirement: Enquadramento DeCripto (teto R$ 35.000)
O sistema DEVE somar o volume mensal em BRL, discriminar `external_total_brl` e `self_transfer_total_brl`, definir `requires_decripto_report: true` quando `total_brl > 35000`, `false` somente quando `total_brl <= 35000` com coleta completa, e `null` (indeterminado) quando `total_brl <= 35000` com coleta parcial ou fonte indisponível.

#### Scenario: Volume acima de R$ 35.000
- **WHEN** `total_brl` supera `35000`
- **THEN** `summary.requires_decripto_report` é `true`

#### Scenario: Volume abaixo de R$ 35.000 com coleta incompleta
- **WHEN** `total_brl <= 35000` e `summary.is_complete` é `false`
- **THEN** `summary.requires_decripto_report` é `null` (nunca `false`)

### Requirement: Saída assinada e exportação CSV/TXT
O sistema DEVE retornar JSON com `summary`, `operations`, `csv_export`, `_meta` e `_oracle_proof` (ECDSA `secp256k1`), sem persistir dados em banco (Zero-DB).

#### Scenario: Assinatura e Zero-DB
- **WHEN** a consolidação é concluída
- **THEN** a resposta inclui `_oracle_proof` válido e nenhum dado é gravado em disco ou banco
