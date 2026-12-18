# Design

## Context

O Grid402 opera na Hostinger (LiteSpeed PHP 8.1+) em arquitetura **Zero-DB**, persistindo estado e cache via escrita atômica (`grid402_atomic_write` + `flock`). Atualmente o catálogo expõe **32 serviços** (`public_html/config.php`) e **34 ferramentas MCP** (`mcp/tools.mjs` e `public_html/mcp.php`). A motivação da mudança está descrita em `proposal.md` (Nota BCB nº 21351 e Comunicado nº 46.468 de 09/12/2026).

---

## Goals / Non-Goals

**Goals:**
- Desacoplar a obtenção de séries temporais do BCB em `public_html/services/bcb_sgs_client.php` usando *Adapter Pattern* (Driver Primário OData + Driver Fallback Automático REST).
- Entregar 3 novos endpoints (`bcb-sgs`, `inflation-br`, `macro-br`) a **1 crédito (`0.0050 USDC`)** cada, totalmente integrados ao porteiro x402, `Idempotency-Key`, Spend Controls, RapidAPI, `_meta`, `_oracle_proof`, telemetria (`35/35 UP`) e MCP (`37` tools).
- Preservar 100% do contrato JSON `schema_version: 2` de `/api/v1/indicators`.
- Garantir proteção de disco no Zero-DB (`private_data/sgs_cache/` com teto de `500` arquivos).

**Non-Goals:**
- Não criar novas páginas HTML de calculadora ou guia interativo de migração nesta entrega.
- Não aceitar múltiplas séries por chamada em `/api/v1/bcb-sgs`.
- Não gerar valores sintéticos em falhas de upstream.

---

## Decisions

### 1. Adapter Pattern em `public_html/services/bcb_sgs_client.php`
- **Decisão:** Centralizar a comunicação com o BCB SGS em `bcb_sgs_client.php` com duas funções-driver intercambiáveis:
  1. `grid402_bcb_sgs_fetch_odata(...)`: ativa quando `GRID402_BCB_SGS_ODATA_ENABLED=true`. Monta a URL a partir de `GRID402_BCB_SGS_ODATA_BASE_URL` (padrão `https://www3.bcb.gov.br/sgspub/rest/odata`) e `GRID402_BCB_SGS_ODATA_PATH_TEMPLATE`, normalizando respostas OData (`value` ou array direto) para `array<int, array{date:string, raw_date:string, value:float}>`.
  2. `grid402_bcb_sgs_fetch_rest(...)`: fallback automático para `https://api.bcb.gov.br/dados/serie/bcdata.sgs.{series}/dados/ultimos/{n}?formato=json` ou `/dados?formato=json&dataInicial=DD/MM/YYYY&dataFinal=DD/MM/YYYY`.
- **Alternativa considerada:** Aguardar 15/12/2026 sem iniciar o desenvolvimento ou acoplar OData direto sem fallback. *Descartada* porque o Swagger oficial (`odata-docs`) só abre em 15/12/2026; o Adapter permite entregar tudo testado hoje com REST e ativar o OData via `.env` sem refatorar endpoints.
- **Testabilidade:** Suporte a `$GLOBALS['grid402_bcb_sgs_http_transport']` (callable) para simular OData OK, OData 500 -> fallback REST, timeout e falha total 100% offline.

### 2. Endpoint Genérico `GET /api/v1/bcb-sgs` (`public_html/services/bcb_sgs.php`)
- **Parâmetros e Validação (executada ANTES de cobrar):**
  - `series` (obrigatório): inteiro positivo (`1..9999999`).
  - Modo A — `last` (padrão `12` se nem `last` nem `start`/`end` forem informados): inteiro `1..120`.
  - Modo B — `start` e `end` (`YYYY-MM-DD`): ambos obrigatórios juntos; `start <= end`; diferença máxima de `1827` dias (5 anos); se retornar mais de `120` pontos, trunca ou limita aos `120` mais recentes com `truncated: true`.
  - Qualquer violação retorna HTTP `400` (`InvalidParameter`) sem débito no Session Pass.
- **Cache e Eviction (`private_data/sgs_cache/`):**
  - Chave determinística: `sgs_{series}_last_{n}.json` ou `sgs_{series}_{start}_{end}.json`.
  - TTL: `3600s` (1h).
  - Eviction: antes de gravar novo arquivo de cache, se a contagem de `*.json` em `sgs_cache/` >= `GRID402_BCB_SGS_CACHE_MAX_FILES` (padrão `500`), ordena por `filemtime()` crescente e remove os excedentes mais antigos.
- **Contrato JSON de Sucesso (HTTP 200):**
  ```json
  {
    "success": true,
    "schema_version": 1,
    "status": "success",
    "service": "bcb-sgs",
    "timestamp": "2026-12-10T08:00:00Z",
    "series_id": 432,
    "query": { "mode": "last", "last": 12, "start": null, "end": null },
    "count": 12,
    "truncated": false,
    "points": [
      { "date": "2026-12-10", "value": 11.25 }
    ],
    "latest": { "date": "2026-12-10", "value": 11.25 },
    "source": "Banco Central do Brasil (SGS)",
    "upstream_driver": "rest",
    "source_category": "official_open_data",
    "legal_license": "Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016)",
    "cached": false,
    "stale": false
  }
  ```

### 3. Bundle `GET /api/v1/inflation-br` (`public_html/services/inflation_br.php`)
- **Séries Oficiais Mapeadas:**
  - `ipca` -> SGS `433` (últimos 12 meses para cálculo composto `(Π(1 + v/100) - 1) * 100`)
  - `inpc` -> SGS `188` (últimos 12 meses)
  - `igpm` -> SGS `189` (últimos 12 meses)
  - `igpdi` -> SGS `190` (últimos 12 meses)
- **Regra de completude:** Requer ao menos o núcleo (`ipca` + pelo menos 1 índice FGV/IBGE adicional) para considerar resposta válida; índices eventualmente ausentes ficam `null` com `partial: true`. Se todos falharem, aciona *stale-if-error* em `private_data/inflation_br_cache.json` (TTL `21600s` / 6h) ou retorna HTTP `503` sem cobrança.

### 4. Bundle `GET /api/v1/macro-br` (`public_html/services/macro_br.php`)
- **Séries Oficiais Mapeadas:**
  - `ibc_br` -> SGS `24363` (IBC-Br dessazonalizado)
  - `tr` -> SGS `226` (Taxa Referencial)
  - `international_reserves_usd_m` -> SGS `13621` (Reservas Internacionais)
  - `avg_credit_rate_pct` -> SGS `20714` (Taxa média de juros das operações de crédito - Total)
  - `credit_delinquency_pct` -> SGS `21082` (Inadimplência da carteira de crédito - Total)
- **Regra de completude:** Requer pelo menos `3` das `5` séries disponíveis para gravar cache e responder HTTP `200` (marcando `partial: true` se alguma secundária estiver `null`); caso contrário, aciona *stale-if-error* em `private_data/macro_br_cache.json` (TTL `21600s` / 6h) ou HTTP `503` sem cobrança.

### 5. Porteiro HTTP 402, MCP e Telemetria
- **Teasers HTTP 402 (`public_html/index.php`):** cada serviço terá função `grid402_teaser_<service>()` com `preview_mode: "static_schema_sample"` e `locked_fields`, sem realizar chamadas externas.
- **Validação HTTP 400 antes de cobrar (`public_html/index.php`):** para `bcb-sgs`, validar parâmetros via `grid402_bcb_sgs_validate_params($_GET)` antes da etapa de débito do Session Pass.
- **Telemetria (`public_html/collector.php`):** registrar `bcb-sgs`, `inflation-br` e `macro-br` com verificação não bloqueante baseada em cache/conectividade leve dentro do orçamento `<400ms`.

---

## Risks / Trade-offs

- **Rota/parâmetros exatos do OData só públicos em 15/12/2026** → Mitigado mantendo `GRID402_BCB_SGS_ODATA_ENABLED=false` até a homologação contra `https://www3.bcb.gov.br/sgspub/rest/odata-docs` em 15/12/2026, operando com o driver REST oficial sem impacto ao usuário.
- **Múltiplas chamadas sequenciais nos bundles (`inflation-br`: 4 séries; `macro-br`: 5 séries) poderiam elevar latência no cache miss** → Mitigado usando `curl_multi` no `bcb_sgs_client.php` para buscar as séries do bundle em paralelo (timeout 4s) e TTL de 6h (`21600s`).
- **Crescimento do `sgs_cache/` por consultas arbitrárias** → Mitigado com teto de `500` arquivos e eviction automática por *mtime*.

---

## Migration Plan

1. Implementar e homologar offline com `GRID402_BCB_SGS_ODATA_ENABLED=false` (Driver REST ativo).
2. Em **15/12/2026**, inspecionar `https://www3.bcb.gov.br/sgspub/rest/odata-docs`, ajustar `GRID402_BCB_SGS_ODATA_PATH_TEMPLATE` se necessário, testar em ambiente local e habilitar `GRID402_BCB_SGS_ODATA_ENABLED=true` no `.env` de produção (rollback instantâneo voltando para `false`).

## Open Questions

- Confirmar sintaxe exata de query OData (`$filter`, `$top`, `$orderby`) na documentação Swagger oficial do BCB a partir de **15/12/2026**.
