## ADDED Requirements

### Requirement: Índice Local CGU CEIS/CNEP e Fallback Paralelo curl_multi
O sistema MUST consultar o índice local `cgu_ceis_cnep_index.json` (quando tiver idade <= 48h) em `public_html/services/compliance.php` retornando `source_mode: "local_index"`, `stale: false` e `data_as_of`, e MUST consultar CEIS e CNEP em paralelo via `curl_multi` no fallback online.

#### Scenario: Consulta CGU resolvida pelo índice local fresco
- GIVEN `cgu_ceis_cnep_index.json` presente com idade <= 48h contendo um CNPJ sancionado no CEIS
- WHEN `grid402_service_sanctions` é chamado para esse CNPJ (sem sandbox)
- THEN a resposta MUST retornar `success: true`, `has_sanctions: true`, `source_mode: "local_index"`, `stale: false` e `data_as_of` sem acionar transporte HTTP da API CGU

#### Scenario: Fallback online paralelo quando índice local está ausente ou > 48h
- GIVEN índice local ausente ou com idade > 48h e API CGU respondendo `200` para CEIS e CNEP
- WHEN `grid402_service_sanctions` é chamado
- THEN CEIS e CNEP MUST ser consultados e a resposta MUST retornar `source_mode: "live_api"` e `stale: false`

### Requirement: Política stale-if-error Transparente e Fail-Closed na CGU
Quando a API da CGU falhar e o índice local tiver > 48h ou estiver ausente, `compliance.php` MUST servir cache em disco ou índice local com idade <= 72h retornando `HTTP 200`, `stale: true`, `stale_reason: "upstream_unavailable"` e `data_as_of`, e MUST retornar `HTTP 503` fail-closed sem cobrança caso não exista dado <= 72h.

#### Scenario: CGU API indisponível com cache ou índice dentro de 72h
- GIVEN cache `sanctions_<cnpj>.json` vencido (ex.: 10h) ou índice local com 60h e API CGU retornando erro `429`/`503`
- WHEN `grid402_service_sanctions` é chamado
- THEN a resposta MUST retornar `success: true`, `stale: true`, `stale_reason: "upstream_unavailable"`, `source_mode: "stale_cache"` e `data_as_of`

#### Scenario: CGU API indisponível sem índice nem cache <= 72h
- GIVEN ausência de índice/cache <= 72h (ou registro > 72h) e API CGU falhando
- WHEN `grid402_service_sanctions` é chamado
- THEN a resposta MUST retornar `success: false` e `code: 503` (fail-closed)

### Requirement: 3º Fallback publica.cnpj.ws e stale-if-error em CNPJ
O serviço `public_html/services/cnpj.php` MUST utilizar `publica.cnpj.ws` como 3º fallback normalizado (sem QSA e com minimização MEI/EI 213-5) quando `BrasilAPI` e `MinhaReceita` falharem, e MUST servir `cnpj_<cnpj>.json` com até 30 dias via `stale-if-error` (`stale: true`, `data_as_of`) antes de falhar com `HTTP 502`.

#### Scenario: Fallback bem-sucedido para publica.cnpj.ws
- GIVEN `BrasilAPI` e `MinhaReceita` falhando com HTTP `503` e `publica.cnpj.ws` retornando `200` para um CNPJ válido
- WHEN `grid402_service_cnpj` é chamado
- THEN a resposta MUST retornar `success: true` normalizado sem QSA e gravar o cache local `cnpj_<cnpj>.json`

#### Scenario: Todos os 3 upstreams falham com cache <= 30 dias vs > 30 dias
- GIVEN todos os 3 upstreams retornando erro `503`
- WHEN existe `cnpj_<cnpj>.json` com 15 dias vs com 40 dias
- THEN com 15 dias MUST retornar `success: true`, `stale: true`, `stale_reason: "upstream_unavailable"`, `source_mode: "stale_cache"` e `data_as_of`, e com 40 dias MUST retornar `success: false` e `code: 502`
