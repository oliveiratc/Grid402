# Spec Delta

## ADDED Requirements

### Requirement: Telemetria de Saúde dos Novos Endpoints BCB SGS (35/35 UP)
O coletor de telemetria (`collector.php`) e o resumo `/status` (`summary_free.json`) SHALL incluir os serviços `bcb-sgs`, `inflation-br` e `macro-br` com `status`, `upstream_source`, `cache_ttl_sec` e `latency_ms`, mantendo o ciclo de coleta abaixo de 400ms e totalizando 35 serviços monitorados.

#### Scenario: Coleta completa de 35 serviços no summary_free.json
- **WHEN** o `collector.php` executa o ciclo de telemetria com os caches/upstreams saudáveis
- **THEN** o `summary_free.json` registra os 35 serviços incluindo `bcb-sgs`, `inflation-br` e `macro-br` com status `UP` e tempo total de coleta dentro do orçamento de performance
