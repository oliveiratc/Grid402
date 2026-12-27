# decripto Specification

## Purpose
TBD - created by archiving change decripto-consolidate. Update Purpose after archive.

## Requirements

### Requirement: Validação de entrada
O sistema DEVE validar `wallets` (array não vazio de endereços válidos EVM ou Solana), `period` (formato `YYYY-MM`) e `profile` (`PF` ou `PJ`), retornando HTTP `400` em caso de erro.

#### Scenario: Requisição inválida
- **WHEN** `wallets` estiver vazio ou `period` for inválido
- **THEN** o endpoint retorna HTTP `400` com mensagem descritiva do campo inválido

### Requirement: Consolidação multi-rede de USDC
O sistema DEVE consultar transferências de USDC nas redes informadas (padrão: Base, Polygon, Arbitrum, Solana) dentro do mês `period`.

#### Scenario: Consolidação mensal com sucesso
- **WHEN** são informadas carteiras válidas e um período `YYYY-MM`
- **THEN** o sistema retorna todas as operações de USDC do período classificadas (entrada, saída ou transferência entre carteiras informadas)

### Requirement: Conversão USD/BRL via PTAX BCB
O sistema DEVE converter cada operação para BRL utilizando a cotação PTAX oficial do Banco Central do Brasil na data da operação, com fallback para cotação de mercado/dia útil anterior quando indisponível.

#### Scenario: Cotação em fim de semana ou feriado
- **WHEN** a operação ocorre em data sem PTAX publicada
- **THEN** o sistema aplica o fallback configurado e registra a fonte usada na operação

### Requirement: Enquadramento DeCripto (teto R$ 35.000)
O sistema DEVE somar o volume mensal em BRL e definir `requires_decripto_report: true` quando `total_brl > 35000`.

#### Scenario: Volume acima de R$ 35.000
- **WHEN** `total_brl` supera `35000`
- **THEN** `summary.requires_decripto_report` é `true`

### Requirement: Saída assinada e exportação CSV/TXT
O sistema DEVE retornar JSON com `summary`, `operations`, `csv_export`, `_meta` e `_oracle_proof` (ECDSA `secp256k1`), sem persistir dados em banco (Zero-DB).

#### Scenario: Assinatura e Zero-DB
- **WHEN** a consolidação é concluída
- **THEN** a resposta inclui `_oracle_proof` válido e nenhum dado é gravado em disco ou banco
