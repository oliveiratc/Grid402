# cached-fresh-pricing Specification

## Purpose
TBD - created by archiving change add-cached-vs-fresh-pricing. Update Purpose after archive.

## Requirements

### Requirement: Preço padrão cached
O sistema SHALL cobrar `0.0050 USDC` (5000 unidades, 1 crédito) por `GET /api/v1/cnpj` e `GET /api/v1/sanctions` quando o parâmetro `fresh` não estiver presente.

#### Scenario: CNPJ sem fresh
- **WHEN** um cliente chama `/api/v1/cnpj?cnpj=00000000000191` sem pagamento
- **THEN** o 402 informa `price_usdc` `0.0050` e `credits_cost` 1

#### Scenario: Sanções sem fresh
- **WHEN** um cliente chama `/api/v1/sanctions?cnpj=00000000000191` sem pagamento
- **THEN** o 402 informa `price_usdc` `0.0050`

### Requirement: Modo fresh
O sistema SHALL cobrar `0.0100 USDC` (10000 unidades, 2 créditos) quando `fresh` for `1`, `true` ou `yes`, e MUST ignorar o cache consultando a fonte oficial.

#### Scenario: CNPJ com fresh
- **WHEN** um cliente chama `/api/v1/cnpj?cnpj=00000000000191&fresh=1` sem pagamento
- **THEN** o 402 informa `price_usdc` `0.0100` e `credits_cost` 2

#### Scenario: Valor inválido de fresh
- **WHEN** o cliente envia `fresh=0` ou `fresh=abc`
- **THEN** o sistema trata como modo cached

#### Scenario: Bypass do cache
- **WHEN** a requisição paga contém `fresh=1`
- **THEN** o gateway chama o serviço com `bypassCache` verdadeiro

### Requirement: Quote declara os dois modos
O bloco `quote` do 402 de `cnpj` e `sanctions` SHALL conter `modes.cached` e `modes.fresh` com preço, créditos e instrução de uso.

#### Scenario: Modos no quote
- **WHEN** o 402 de `cnpj` é gerado
- **THEN** `quote.modes.cached.credits_cost` é 1 e `quote.modes.fresh.credits_cost` é 2

### Requirement: Catálogo coerente
O catálogo de serviços SHALL expor `price_usdc` com o preço cached e `fresh_price_usdc` com o preço fresh para `cnpj` e `sanctions`.

#### Scenario: Catálogo
- **WHEN** `grid402_get_utility_services()` é consultado
- **THEN** `cnpj.price_usdc` é `0.0050` e `cnpj.fresh_price_usdc` é `0.0100`

### Requirement: Demais serviços inalterados
Os preços de `kyb-audit`, `dossier`, `compliance`, `simples` e `batch` MUST permanecer os mesmos.

#### Scenario: Dossiê
- **WHEN** o 402 de `dossier` é gerado
- **THEN** `price_usdc` permanece `0.0500`
