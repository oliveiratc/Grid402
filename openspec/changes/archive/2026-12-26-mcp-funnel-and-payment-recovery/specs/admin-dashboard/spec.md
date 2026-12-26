# Spec Delta

## ADDED Requirements

### Requirement: Exposição do Funil /mcp no Painel Administrativo
O endpoint autenticado `GET /admin?api=stats` e a interface do `/admin` SHALL expor o bloco `mcp_funnel` com recortes `today`, `last_7d` e `total` (fuso `America/Sao_Paulo`), incluindo resumo compacto de 1 linha no Resumo Executivo e card dedicado **Funil `/mcp`** na aba Audiência e Funil.

#### Scenario: Consulta autenticada de stats inclui mcp_funnel
- **WHEN** o operador autenticado requisita `GET /admin?api=stats`
- **THEN** a resposta JSON contém `mcp_funnel` com `today`, `last_7d` e `total` (`initialize`, `tools_list`, `free_calls`, `paid_calls_ok`, `challenges_402`, `sandbox_calls`, `payment_failures`, `conversion_rate_pct`), `top_tools` e `failure_categories` sem qualquer dado pessoal (Zero-PII)

#### Scenario: Exibição compacta no Resumo Executivo e card na aba Audiência e Funil
- **WHEN** o operador abre `/admin`
- **THEN** o Resumo Executivo exibe um card compacto de 1 linha com os indicadores de 7 dias do canal `/mcp` e a aba Audiência e Funil exibe o card dedicado **Funil `/mcp`** com alternância entre Hoje, Últimos 7 dias e Acumulado, tabela de top tools e breakdown de falhas

#### Scenario: Polling em tempo real atualiza o card /mcp sem erro
- **WHEN** o `/admin` executa o polling automático de `GET /admin?api=stats` ou o arquivo `mcp_metrics.json` ainda não existe
- **THEN** o backend retorna zeros honestos (sem erro HTTP 500) e o cliente atualiza os KPIs, a taxa de conversão e as tabelas do funil `/mcp` dinamicamente
