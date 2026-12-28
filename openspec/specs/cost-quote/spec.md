# cost-quote Specification

## Purpose
TBD - created by archiving change add-cost-quote-and-dossier-comparison. Update Purpose after archive.

## Requirements

### Requirement: Quote de custo no desafio HTTP 402
O sistema SHALL incluir no payload HTTP 402 de qualquer serviço pago um bloco `quote` contendo `credits_cost`, `price_usdc`, `price_raw_units`, `credit_unit_usdc` e `session_pass_equivalence` com o número de chamadas daquele serviço que cada pacote de Session Pass compra.

#### Scenario: 402 de serviço de 1 crédito
- **WHEN** um cliente chama `/api/v1/forex` sem pagamento
- **THEN** a resposta 402 contém `quote.credits_cost` igual a 1 e `quote.session_pass_equivalence.micro.calls` igual a 50

#### Scenario: 402 do Dossiê 360
- **WHEN** um cliente chama `/api/v1/dossier` sem pagamento
- **THEN** `quote.credits_cost` é 10, `quote.session_pass_equivalence.micro.calls` é 5 e `quote.session_pass_equivalence.starter.calls` é 40

### Requirement: Conteúdo incluso declarado
O sistema SHALL listar em `quote.includes` o que a resposta paga entrega para os serviços `dossier`, `kyb-audit`, `compliance` e `sanctions`, incluindo fontes, veredito quando existir e prova ECDSA.

#### Scenario: Includes do dossiê
- **WHEN** o 402 de `dossier` é gerado
- **THEN** `quote.includes` contém entradas de proveniência `_meta` e assinatura `_oracle_proof`

### Requirement: Comparativo de valor
O sistema SHALL incluir `quote.comparison` nos serviços `dossier`, `kyb-audit`, `compliance` e `sanctions`, comparando uma consulta simples de sanções com o Dossiê 360 Verificado, sem citar concorrentes por nome e sem afirmar preços de terceiros.

#### Scenario: Comparativo presente
- **WHEN** o 402 de `dossier` é gerado
- **THEN** `quote.comparison` contém `simple_sanctions_check` e `verified_dossier` com campos `what_you_get`

#### Scenario: Serviço sem comparativo
- **WHEN** o 402 de `forex` é gerado
- **THEN** `quote.comparison` não está presente

### Requirement: Equivalência no preview do Session Pass
O preview do endpoint `pass` SHALL informar quantos dossiês, consultas CNPJ e auditorias KYB cada pacote compra.

#### Scenario: Pacote Micro
- **WHEN** o 402 de `pass` é gerado
- **THEN** o preview contém `tier_equivalence.micro` com `dossiers` igual a 5

### Requirement: Cotação não altera cobrança
A inclusão de `quote` MUST NOT alterar preço, desafio de pagamento, `accepts`, idempotência nem débito de créditos.

#### Scenario: Valores de pagamento preservados
- **WHEN** o 402 de `dossier` é gerado
- **THEN** `price_usdc` permanece `0.0500` e `price_raw_units` permanece 50000

### Requirement: Cotação nas ferramentas MCP
As descrições das ferramentas MCP de `dossier`, `kyb-audit` e `compliance` SHALL declarar custo em créditos e USDC e o conteúdo incluso.

#### Scenario: Descrição do dossiê
- **WHEN** o cliente MCP lista ferramentas
- **THEN** a descrição de `grid402_dossier` contém `10 credits` e `0.0500 USDC`
