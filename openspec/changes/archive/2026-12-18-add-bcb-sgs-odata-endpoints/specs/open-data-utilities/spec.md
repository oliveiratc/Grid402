# Spec Delta

## ADDED Requirements

### Requirement: BCB SGS Unified Client with OData Primary and REST Fallback
O sistema SHALL prover um cliente unificado de acesso ao SGS do Banco Central do Brasil com Driver Primário OData (habilitável via configuração) e Driver Fallback Automático REST (`api.bcb.gov.br`), suportando transporte HTTP mockado para testes offline.

#### Scenario: Consulta bem-sucedida via Driver OData quando habilitado
- **WHEN** o Driver OData está habilitado e responde HTTP 200 com pontos válidos da série
- **THEN** o cliente retorna os pontos normalizados indicando a fonte OData oficial sem acionar o fallback REST

#### Scenario: Fallback automático para REST quando OData falha ou está desabilitado
- **WHEN** o Driver OData está desabilitado ou retorna erro HTTP/timeout
- **THEN** o cliente aciona automaticamente a API REST oficial (`api.bcb.gov.br`) e retorna os pontos normalizados sem erro ao consumidor

### Requirement: BCB SGS Generic Time-Series API (/api/v1/bcb-sgs)
O sistema SHALL expor o endpoint pago `GET /api/v1/bcb-sgs` (1 crédito / `0.0050 USDC`) para consulta de qualquer série numérica do SGS por código (`series`), aceitando `last` (`1..120`, padrão `12`) ou janela `start` e `end` (`YYYY-MM-DD`, máximo 5 anos e 120 pontos), com cache por chave limitado a 500 arquivos e `_meta` + `_oracle_proof`.

#### Scenario: Consulta válida de série por quantidade de pontos
- **WHEN** o cliente envia requisição paga para `/api/v1/bcb-sgs?series=432&last=12`
- **THEN** o endpoint retorna HTTP 200 com até 12 pontos ordenados, metadados de série, `_meta` e `_oracle_proof`

#### Scenario: Rejeição de parâmetros inválidos antes de debitar créditos
- **WHEN** o cliente envia `series` não numérico, `last` acima de 120 ou intervalo `start`/`end` superior a 5 anos
- **THEN** o endpoint retorna HTTP 400 com mensagem explícita de validação e sem debitar créditos do Session Pass

#### Scenario: Cache hit e eviction respeitando teto de 500 arquivos
- **WHEN** o diretório `sgs_cache` atinge o teto configurado de 500 arquivos ao gravar nova série
- **THEN** o sistema remove os arquivos mais antigos por *mtime* mantendo o limite e grava o novo cache atomicamente

#### Scenario: Stale-if-error e Fail-closed 503 sem cobrança
- **WHEN** os upstreams OData e REST falham simultaneamente
- **THEN** o sistema serve o cache expirado com `stale: true` se existir em disco, ou retorna HTTP 503 `UpstreamUnavailable` sem cobrança se não houver cache

#### Scenario: Teaser estático no desafio HTTP 402
- **WHEN** a requisição é feita sem pagamento válido
- **THEN** o endpoint retorna HTTP 402 com `accepts` x402 v2 e `preview` estático mascarado sem consultar o BCB

### Requirement: Brazil Inflation and Price Indices Bundle API (/api/v1/inflation-br)
O sistema SHALL expor o endpoint pago `GET /api/v1/inflation-br` (1 crédito / `0.0050 USDC`) agregando IPCA (`433`), INPC (`188`), IGP-M (`189`) e IGP-DI (`190`), com variação mensal, acumulado composto de 12 meses, cache de 6 horas (`21600s`), *stale-if-error*, teaser 402, `_meta` e `_oracle_proof`.

#### Scenario: Retorno completo do bundle de inflação
- **WHEN** o cliente envia requisição paga para `/api/v1/inflation-br` com upstreams saudáveis
- **THEN** o endpoint retorna HTTP 200 com `monthly_pct`, `accumulated_12m_pct` e `reference_month` para IPCA, INPC, IGP-M e IGP-DI

#### Scenario: Degradação segura sem valores sintéticos
- **WHEN** os upstreams falham e existe cache anterior em disco
- **THEN** o endpoint retorna HTTP 200 com `stale: true` e `stale_warning`; se não houver cache, retorna HTTP 503 sem cobrança

### Requirement: Brazil Macroeconomic and Credit Bundle API (/api/v1/macro-br)
O sistema SHALL expor o endpoint pago `GET /api/v1/macro-br` (1 crédito / `0.0050 USDC`) agregando IBC-Br (`24363`), TR (`226`), Reservas Internacionais (`13621`), Taxa Média de Juros (`20714`) e Inadimplência SFN (`21082`), com cache de 6 horas (`21600s`), *stale-if-error*, teaser 402, `_meta` e `_oracle_proof`.

#### Scenario: Retorno consolidado do bundle macro e crédito
- **WHEN** o cliente envia requisição paga para `/api/v1/macro-br` com séries disponíveis
- **THEN** o endpoint retorna HTTP 200 com os valores mais recentes, datas de referência por indicador, `_meta` e `_oracle_proof`

#### Scenario: Indisponibilidade total sem cache anterior
- **WHEN** nenhuma série nuclear pode ser obtida e não há cache em disco
- **THEN** o endpoint retorna HTTP 503 `UpstreamUnavailable` sem gerar dados sintéticos e sem cobrar créditos

### Requirement: Backward-Compatible Upgrade of Economic Indicators API (/api/v1/indicators)
O sistema SHALL atualizar internamente o serviço `/api/v1/indicators` para utilizar o cliente unificado BCB SGS (OData primário + REST fallback + BrasilAPI fallback) preservando 100% do contrato JSON `schema_version: 2`.

#### Scenario: Preservação integral do contrato schema_version 2
- **WHEN** um consumidor atual chama `/api/v1/indicators` após o upgrade interno
- **THEN** a resposta mantém exatamente as chaves e tipos de `indicators` (`selic_target`, `selic_daily`, `cdi_annual`, `cdi_daily`, `ipca_12m`, `ipca_monthly`, `reference_date`, `ipca_reference_month`)
