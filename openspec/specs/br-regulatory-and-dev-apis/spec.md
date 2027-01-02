# br-regulatory-and-dev-apis Specification

## Purpose

Disponibiliza 6 novos micro-serviços públicos brasileiros com minimização de dados (Entity-Only e Zero-Retention), sem CAPTCHA e integrados ao catálogo oficial, Dossiê KYB 360 e Compliance Score 360 do Grid402.

## Requirements

### Requirement: TCU Licitantes Inidôneos Lookup API
O sistema SHALL expor `GET /api/v1/tcu-inidoneos` aceitando `cnpj` (14 dígitos validados pré-cobrança) para consultar declarações de inidoneidade de licitantes PJ aplicadas pelo TCU (art. 46 da Lei 8.443/1992), descartando CPFs na origem e retornando metadados `_meta` e assinatura `_oracle_proof`.

#### Scenario: Consulta válida de CNPJ no TCU Inidôneos
- **GIVEN** um CNPJ válido de 14 dígitos e índice local íntegro (ou modo `?fresh=1`)
- **WHEN** o cliente chama `GET /api/v1/tcu-inidoneos?cnpj=00000000000191` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 200 com `found`, `records`, `cadastros_status`, `data_as_of`, `individuals_excluded: true`, `source_category: "official_open_data"`, `_meta` e `_oracle_proof`

#### Scenario: CNPJ inválido rejeitado antes da cobrança
- **WHEN** o cliente chama `GET /api/v1/tcu-inidoneos?cnpj=123`
- **THEN** o sistema SHALL retornar HTTP 400 sem debitar créditos do Session Pass ou liquidar pagamento x402

#### Scenario: Índice indisponível falha fechado sem cobrança
- **GIVEN** o índice local de sanções ausente ou vencido sem cópia íntegra e upstream inacessível
- **WHEN** o cliente chama `GET /api/v1/tcu-inidoneos?cnpj=00000000000191` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 503 (`UpstreamUnavailable`) sem cobrar créditos e sem inventar registro negativo

### Requirement: CVM Participantes Lookup API
O sistema SHALL expor `GET /api/v1/cvm-participants` aceitando `cnpj` (14 dígitos validados pré-cobrança) para consultar cadastros regulados PJ em dados abertos da CVM (`dados.cvm.gov.br`), convertendo `latin-1` para UTF-8 e mantendo `source_category: "official_open_data"`.

#### Scenario: Consulta válida de companhia aberta na CVM
- **GIVEN** um CNPJ válido e índice local CVM sincronizado
- **WHEN** o cliente chama `GET /api/v1/cvm-participants?cnpj=33000167000101` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 200 com `found`, `registry_type`, `cvm_code`, `situation`, `category`, `registration_date`, `dataset_as_of`, `_meta` e `_oracle_proof`

#### Scenario: Empresa não regulada retorna found false
- **GIVEN** um CNPJ válido ausente no índice íntegro da CVM
- **WHEN** o cliente chama `GET /api/v1/cvm-participants?cnpj=11222333000181` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 200 com `found: false` e `dataset_as_of`

#### Scenario: Índice CVM ausente sem upstream retorna HTTP 503
- **GIVEN** índice CVM inexistente e download `dados.cvm.gov.br` falhando
- **WHEN** o cliente chama `GET /api/v1/cvm-participants?cnpj=33000167000101` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 503 sem cobrança e sem dados sintéticos

### Requirement: BCB Quadro de Proibidos e Inabilitados Lookup API
O sistema SHALL expor `GET /api/v1/bcb-proibidos` aceitando `cnpj` (14 dígitos) para consultar os quadros oficiais Olinda do BCB (`QGP` e `QGI`), filtrando estritamente registros de Pessoa Jurídica (Entity-Only) e descartando 100% dos registros PF/CPF.

#### Scenario: Consulta válida descarta registros PF na ingestão e no retorno
- **GIVEN** resposta Olinda BCB contendo mistura de registros de CPF e CNPJ
- **WHEN** o sistema sincroniza ou consulta `GET /api/v1/bcb-proibidos?cnpj=00000000000191`
- **THEN** o índice em disco e o payload HTTP 200 SHALL conter apenas registros PJ, exibindo `individuals_excluded: true` e contador `skipped_pf`

#### Scenario: Falha total do BCB Olinda sem cache retorna HTTP 503
- **GIVEN** ausência de cache local íntegro e erro HTTP no serviço Olinda do BCB
- **WHEN** o cliente chama `GET /api/v1/bcb-proibidos?cnpj=00000000000191` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 503 sem cobrança

### Requirement: CNJ Extractor and Module-97 Validator API
O sistema SHALL expor `GET` e `POST /api/v1/cnj-extract` (`0.0050 USDC` / `1 cr` fixo) para extrair números de processo no padrão CNJ (`NNNNNNN-DD.AAAA.J.TR.OOOO`) em RAM volátil, validar o dígito verificador pelo algoritmo Módulo 97-10 e decodificar justiça, tribunal, ano e unidade de origem sem persistir o texto recebido.

#### Scenario: Extração e validação Módulo 97 em texto livre
- **WHEN** o cliente envia `POST /api/v1/cnj-extract` com `{"text":"Autos 0000832-35.2018.4.01.3202 e inválido 0000832-99.2018.4.01.3202"}` e pagamento válido
- **THEN** o sistema SHALL retornar HTTP 200 com `valid_count: 1`, `invalid_count: 1`, `zero_retention: true`, decodificação de `segmento_justica`, `tribunal`, `ano` e `unidade_origem`, `_meta` e `_oracle_proof`

#### Scenario: Payload ausente ou acima do limite é rejeitado pré-cobrança
- **WHEN** o cliente envia texto vazio ou acima de 50 KB
- **THEN** o sistema SHALL retornar HTTP 400 (ou HTTP 413 acima de 50 KB) sem cobrar créditos

### Requirement: Monetary Correction BR API
O sistema SHALL expor `GET /api/v1/monetary-correction` (`0.0050 USDC` / `1 cr` fixo) calculando atualização monetária composta entre `start_date` e `end_date` sobre `amount` positivo usando o cliente unificado `bcb_sgs_client.php` para os índices `ipca`, `inpc`, `igpm`, `igpdi`, `selic` e `tr`.

#### Scenario: Cálculo composto oficial com IPCA
- **GIVEN** parâmetros válidos `amount=1000`, `index=ipca`, `start_date=2025-01-01` e `end_date=2025-06-01`
- **WHEN** o cliente chama `GET /api/v1/monetary-correction` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 200 com `original_amount`, `corrected_amount`, `adjustment_factor`, `total_variation_pct`, `periods_count`, `methodology`, `_meta` e `_oracle_proof`

#### Scenario: Parâmetros inválidos ou índice desconhecido
- **WHEN** o cliente envia `amount <= 0`, `index=desconhecido` ou `start_date > end_date`
- **THEN** o sistema SHALL retornar HTTP 400 antes da cobrança

#### Scenario: Upstream BCB indisponível sem cache retorna HTTP 503
- **GIVEN** falha total no BCB SGS e ausência de cache local para o índice solicitado
- **WHEN** o cliente chama `GET /api/v1/monetary-correction` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 503 sem cobrança e sem estimativas sintéticas

### Requirement: DDD Anatel Lookup API
O sistema SHALL expor `GET /api/v1/ddd-anatel` (`0.0050 USDC` / `1 cr` fixo) consultando a tabela local versionada do PGCN/Anatel por `ddd`, `uf` ou `municipio`, retornando códigos IBGE, região e `dataset_as_of`.

#### Scenario: Consulta por DDD válido
- **WHEN** o cliente chama `GET /api/v1/ddd-anatel?ddd=11` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 200 com `found: true`, `ddd: "11"`, `uf: "SP"`, `region`, lista de municípios com `ibge_code` e `dataset_as_of`

#### Scenario: Consulta por UF ou município
- **WHEN** o cliente chama `GET /api/v1/ddd-anatel?uf=MG` ou `?municipio=Campinas` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP 200 com todos os DDDs correspondentes e `found: true`

#### Scenario: Entrada ausente ou inválida
- **WHEN** o cliente chama `GET /api/v1/ddd-anatel` sem `ddd`, `uf` ou `municipio` válidos
- **THEN** o sistema SHALL retornar HTTP 400 sem cobrar créditos

### Requirement: Enriquecimento de Dossiê KYB 360 e Compliance Score com Novas Bases
O sistema SHALL incluir os resultados de `tcu_inidoneos`, `cvm_participants` e `bcb_proibidos` em `cadastros_status` e nos alertas determinísticos de `/api/v1/dossier` e `/api/v1/compliance`, mantendo os preços vigentes (`10 cr` e `6 cr`).

#### Scenario: Dossiê KYB 360 exibe as 3 novas bases em cadastros_status
- **WHEN** o cliente consulta `GET /api/v1/dossier?cnpj=00000000000191` com pagamento válido
- **THEN** o retorno HTTP 200 SHALL manter custo `0.0500 USDC` (`10 cr`) e incluir as chaves `tcu_inidoneos`, `cvm_participants` e `bcb_proibidos` em `cadastros_status`

#### Scenario: Indisponibilidade de base complementar não gera falso negativo
- **GIVEN** o núcleo RFB/CEIS/CNEP operacional mas a base CVM ou BCB temporariamente indisponível
- **WHEN** o cliente consulta `/api/v1/dossier` ou `/api/v1/compliance`
- **THEN** a chave da base afetada em `cadastros_status` SHALL retornar status explícito `"UNAVAILABLE"` sem afirmar `"CLEAN"` e sem derrubar os dados íntegros
