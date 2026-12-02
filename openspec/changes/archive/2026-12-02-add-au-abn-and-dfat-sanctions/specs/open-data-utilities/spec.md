## ADDED Requirements

### Requirement: Consulta Corporativa Australiana ASIC via ABN e ACN (`abn`)
O sistema SHALL disponibilizar `GET /api/v1/abn` (`0.0100 USDC` / 2 créditos / `10000` raw / `0.0150 CAUD`) aceitando `?abn=` ou `?acn=` sobre o ASIC Company Dataset (`data.gov.au`, `CC BY 3.0 AU`, empresas apenas), com validação de dígito verificador pré-cobrança (`HTTP 400`), cache de `86400s`, política *Fail-Closed* `HTTP 503` e prova `_oracle_proof`.

#### Scenario: Consulta paga por ABN válido retorna dados corporativos ASIC e metadados de licença
- **GIVEN** um parâmetro válido `abn=53004085616` e um pagamento válido (`X-Payment` Session Pass ou `PAYMENT-SIGNATURE` x402 em USDC ou CAUD)
- **WHEN** um agente envia `GET /api/v1/abn?abn=53004085616`
- **THEN** o sistema SHALL validar o dígito verificador do ABN localmente, consultar (ou ler do cache 24h) o `datastore_search` do recurso ativo da ASIC e retornar HTTP `200` com `found: true`, `entity.abn`, `entity.acn`, `entity.company_name`, `entity.status`, `entity.registration_date`, `gst_available: false`, `dataset_as_of`, atribuição `CC BY 3.0 AU` à ASIC, `_meta` (`source_category: "official_open_data"`) e `_oracle_proof`.

#### Scenario: Consulta paga por ACN válido retorna empresa com cross-reference de ABN
- **GIVEN** um parâmetro válido `acn=004085616` e pagamento válido
- **WHEN** um agente envia `GET /api/v1/abn?acn=004085616`
- **THEN** o sistema SHALL validar o dígito verificador do ACN localmente e retornar HTTP `200` com `found: true`, os dados da companhia na ASIC e o respectivo `abn` associado.

#### Scenario: ABN com checksum válido ausente do registro corporativo da ASIC retorna HTTP 200 explicito
- **GIVEN** um ABN matematicamente válido (`abn` com dígito verificador correto) pertencente a um *sole trader*, *partnership* ou *trust* ausente do ASIC Company Dataset
- **WHEN** um agente envia `GET /api/v1/abn?abn=<abn_valido_nao_company>` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP `200` com `found: false`, `reason: "not_in_asic_company_dataset"`, `note` explicando que o ABN pode pertencer a uma entidade não-corporativa (*sole trader, partnership or trust*), `gst_available: false`, `dataset_as_of` e `_oracle_proof`.

#### Scenario: Entrada ausente ou dígito verificador inválido retorna HTTP 400 pré-cobrança
- **GIVEN** uma requisição sem `abn` nem `acn`, ou com `abn=12345678901` (checksum inválido), ou `acn=123456789` (checksum inválido)
- **WHEN** um cliente consulta `/api/v1/abn`
- **THEN** o gateway SHALL retornar HTTP `400 Bad Request` antes de emitir desafio `402` e sem realizar chamadas de rede para o `data.gov.au`.

#### Scenario: Indisponibilidade do data.gov.au sem cache retorna HTTP 503 sem cobrança líquida
- **GIVEN** falha de conexão ou erro HTTP 5xx na API CKAN do `data.gov.au` sem resposta válida em cache local
- **WHEN** um cliente consulta `/api/v1/abn?abn=53004085616` usando Session Pass válido (ou x402)
- **THEN** o sistema SHALL aplicar política *Fail-Closed* retornando HTTP `503 Service Unavailable` com estorno integral dos 2 créditos no Session Pass (ou abortando `/settle` no x402).

#### Scenario: Desafio HTTP 402 para abn anuncia USDC e CAUD Permit2
- **GIVEN** uma requisição válida para `/api/v1/abn?abn=53004085616` sem credencial de pagamento
- **WHEN** o porteiro x402 processa a chamada
- **THEN** o sistema SHALL retornar HTTP `402 Payment Required` anunciando `10000` raw units (`0.0100 USDC`) e `1500000` unidades (`0.0150 CAUD` via Permit2 na Polygon) em `PAYMENT-REQUIRED` e `X-Accept-Payment`, além de bloco `preview` e `locked_fields`.

### Requirement: Suporte a `abn` no Lote Multi-Serviço (`POST /api/v1/batch`)
O executor e cotador de `POST /api/v1/batch` (`public_html/services/batch.php`) SHALL aceitar `abn` (`10000` raw units / 2 créditos) como sub-item válido, aplicando validação de entrada antes da cobrança, checagem de `allowed_endpoints` e estorno automático no Session Pass em falha `503`.

#### Scenario: Lote combinando abn e ofac calcula soma exata e estorna item falho
- **GIVEN** um lote `POST /api/v1/batch` contendo `abn` (`10000` raw) e `ofac` (`20000` raw)
- **WHEN** cotado sem pagamento e posteriormente executado com Session Pass onde `abn` falha com `503` e `ofac` obtém sucesso
- **THEN** o desafio HTTP `402` SHALL anunciar `30000` raw units (`0.0300 USDC`), e a execução com Session Pass SHALL estornar os 2 créditos de `abn`, cobrando líquido apenas os 4 créditos de `ofac`.

## MODIFIED Requirements

### Requirement: Inspeção Internacional de Sanções OFAC e AML Web3 (REQ-GLOBAL-002)
O sistema SHALL prover `/api/v1/ofac` verificando endereços cripto multi-ativo e nomes de Pessoas Jurídicas contra o índice Zero-DB dos 5 blocos oficiais (OFAC SDN, ONU, UE FSFi, UK OFSI e **Australia DFAT Consolidated List** sob `CC BY 4.0` em modo **Entity-Only**), expondo `dfat_scope` e mantendo matching estrito por token e política *fail-closed* `503` pré-cobrança.

#### Scenario: Verificação de endereço sancionado conhecido
- **GIVEN** uma requisição para `/api/v1/ofac?address=0x8589427373D6D84E98730D7795D8f6f8731FDA16` com pagamento válido
- **WHEN** o serviço analisa o endereço
- **THEN** retorna HTTP 200 com `sanctioned: true`, `risk_level: "CRITICAL"` e a referência da lista OFAC SDN.

#### Scenario: Verificação de carteira limpa na Base Mainnet
- **GIVEN** uma requisição para `/api/v1/ofac?address=0xa31c31069c43ac1c0075a93c325b0dcd7744356c` com pagamento válido
- **WHEN** o serviço analisa o endereço e consulta o RPC da Base
- **THEN** retorna HTTP 200 com `sanctioned: false`, `risk_level: "LOW"` e o objeto `onchain_profile` com tipo de conta e saldos.

#### Scenario: Verificação de endereço multi-ativo (EVM, Solana ou BTC) presente no índice oficial
- **GIVEN** o índice oficial particionado sincronizado contendo endereços EVM, Solana e Bitcoin sancionados pelo OFAC SDN
- **WHEN** um cliente pago consulta `/api/v1/ofac?target=<endereco_solana_ou_btc_ou_evm>`
- **THEN** o sistema SHALL retornar HTTP 200 com `sanctioned: true`, `risk_level: "CRITICAL"`, `compliance_decision: "BLOCK_TRANSACTION"`, `matched_lists` apontando a fonte oficial, `dataset_metadata.freshness_status: "FRESH"`, `dataset_sha256`, `legal_license` com `UK OGL v3.0` e `legal_disclaimer`.

#### Scenario: Fail-closed pré-cobrança quando índice oficial não existe em chamada paga
- **GIVEN** o diretório `sanctions_index/` ausente ou sem `manifest.json` válido
- **WHEN** um cliente envia requisição paga (x402 `PAYMENT-SIGNATURE` ou `Session Pass`) para `/api/v1/ofac`
- **THEN** o sistema SHALL responder HTTP 503 (`SanctionsIndexUnavailable`) e SHALL NOT liquidar `/settle` x402 nem debitar créditos líquidos do Session Pass.

#### Scenario: Aviso STALE quando índice ultrapassa 72 horas sem sincronização
- **GIVEN** um índice oficial válido cujo `synced_at` tem idade superior a 72 horas
- **WHEN** um cliente consulta `/api/v1/ofac` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 200 com `dataset_metadata.freshness_status: "STALE"` e `dataset_metadata.stale_dataset_warning: true`.

#### Scenario: Modo sandbox demo sem índice local usa subset rotulado
- **GIVEN** o índice oficial ausente localmente e requisição com cabeçalho `X-Payment: demo`
- **WHEN** o cliente consulta `/api/v1/ofac`
- **THEN** o sistema SHALL responder HTTP 200 utilizando o subset de demonstração rotulado explicitamente com `dataset_metadata.dataset_mode: "demo_subset"` e `dataset_metadata.freshness_status: "DEMO_SUBSET"`.

#### Scenario: Matching nominal evita falso positivo por substring curta
- **GIVEN** um nome corporativo curto ou comum (ex.: `"SOLAR"` contido como substring parcial dentro de outro nome indexado)
- **WHEN** `/api/v1/ofac?target=SOLAR` é consultado
- **THEN** o matching SHALL exigir igualdade exata ou correspondência integral de tokens/fronteiras de palavras sem disparar `BLOCK_TRANSACTION` por substring acidental.

#### Scenario: Consulta de entidade sancionada na DFAT Consolidated List retorna match com escopo explícito
- **GIVEN** o índice particionado sincronizado contendo registros `Type = Entity` da planilha `Australian_Sanctions_Consolidated_List.xlsx` da DFAT
- **WHEN** um cliente pago consulta `/api/v1/ofac?target=<nome_entidade_dfat>`
- **THEN** o sistema SHALL retornar HTTP `200` com `sanctioned: true`, referência à fonte `Australia DFAT Consolidated List (Entities Only)` em `matched_lists` e `lists_checked`, `legal_license` contendo `CC BY 4.0`, e `dfat_scope: { included: true, individuals_excluded: true }`.

#### Scenario: Indivíduos listados na DFAT são estritamente excluídos na ingestão Zero-PII
- **GIVEN** uma planilha DFAT contendo registros de `Type = Individual` e registros de `Type = Entity`
- **WHEN** `grid402_run_sanctions_sync()` processa a planilha DFAT e grava o índice em disco
- **THEN** o parser SHALL indexar exclusivamente entradas `Type = Entity` e SHALL descartar integralmente registros `Type = Individual` sem persistir nomes de pessoas físicas no índice.

#### Scenario: Falha ou bloqueio WAF no download da DFAT não invalida os outros 4 blocos oficiais
- **GIVEN** uma falha HTTP ou timeout ao baixar o arquivo `.xlsx` da DFAT durante `grid402_run_sanctions_sync()` enquanto OFAC, ONU, UE e UK respondem normalmente
- **WHEN** a sincronização diária é executada
- **THEN** o sincronizador SHALL preservar a última cópia válida em cache da DFAT (quando disponível) ou registrar o status degradado da DFAT sem abortar a geração e atualização do índice dos outros 4 blocos oficiais.
