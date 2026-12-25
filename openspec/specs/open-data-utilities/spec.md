# open-data-utilities Specification

## Purpose
Prover um conjunto de 6 micro-serviços de utilidade pública e rede (Câmbio, Cripto, DNS, SSL, ASN, CEP/IBGE) com alta velocidade de entrega e zero tratamento de dados pessoais (PII).

## Requirements

### Requirement: Foreign exchange rates API
O sistema SHALL disponibilizar cotações em tempo real de moedas fiduciárias (USD, EUR, GBP para BRL) consumindo primariamente a API oficial aberta **BCB Olinda PTAX**, com cache real marcado explicitamente como `stale: true` ou falha segura HTTP `503` pré-cobrança quando indisponível, sem valores hardcoded sintéticos.

#### Scenario: Successful forex rate query
- **WHEN** um agente requisita o endpoint de câmbio `/api/v1/forex` com BCB Olinda PTAX disponível (ou transporte oficial de teste)
- **THEN** o sistema retorna HTTP 200 com as cotações de USD, EUR e GBP em relação ao BRL, `source_category: "official_open_data"`, timestamp real e variação/referência oficial.

#### Scenario: Upstream forex indisponível falha fechado sem retornar cotação hardcoded sintética
- **WHEN** BCB Olinda PTAX (e eventual fallback configurado) falha e não existe cache válido em disco
- **THEN** o sistema SHALL retornar HTTP `503` (`UpstreamUnavailable`) antes de liquidar cobrança e SHALL NOT emitir valores hardcoded fictícios assinados com `_oracle_proof`.

### Requirement: Cryptocurrency tickers API
O sistema SHALL fornecer preços de mercado atualizados de criptoativos essenciais (BTC, ETH, SOL e USDC) a partir de fonte de mercado de terceiros declarada com honestidade (`third_party_api`), sem recorrer a valores sintéticos hardcoded nem rotular feeds privados comerciais como domínio público.

#### Scenario: Successful crypto ticker query
- **WHEN** um agente requisita o endpoint de cripto `/api/v1/crypto` com o feed Binance disponível
- **THEN** o sistema retorna as cotações em USD e BRL de BTC, ETH, SOL e USDC com `source_category: "third_party_api"` e timestamp real da captura.

#### Scenario: Feed cripto indisponível usa apenas cache real stale ou retorna HTTP 503
- **WHEN** a API Binance falha e não há cache prévio real
- **THEN** o sistema SHALL retornar HTTP `503` (`UpstreamUnavailable`) pré-cobrança e SHALL NOT inventar preços hardcoded (`68500`, `3250`, `185`).

### Requirement: DNS records lookup API
O sistema SHALL resolver registros DNS essenciais (A, AAAA, MX, TXT, NS, CNAME) para domínios válidos fornecidos via parâmetro.

#### Scenario: Valid domain DNS resolution
- **GIVEN** um nome de domínio válido informado no parâmetro `domain`
- **WHEN** uma requisição é enviada para `/api/v1/dns`
- **THEN** o sistema retorna uma coleção estruturada contendo os registros DNS encontrados

#### Scenario: Invalid domain DNS resolution
- **GIVEN** uma string vazia ou domínio sintaticamente inválido
- **WHEN** uma requisição é enviada para `/api/v1/dns`
- **THEN** o sistema retorna HTTP 400 Bad Request com mensagem explicativa

### Requirement: SSL certificate inspector API
O sistema SHALL inspecionar o certificado TLS/SSL de um host remoto informando emissor, período de validade, Subject Alternative Names (SANs) e dias até expiração.

#### Scenario: Valid host SSL inspection
- **GIVEN** um host com certificado TLS válido na porta 443
- **WHEN** uma requisição é enviada para `/api/v1/ssl?host=<host>`
- **THEN** o sistema retorna o nome comum (CN), emissor, data de início e fim da validade e contagem regressiva de dias restantes

#### Scenario: Unreachable or non-SSL host inspection
- **GIVEN** um host inacessível ou sem suporte a TLS
- **WHEN** uma requisição é enviada para `/api/v1/ssl?host=<host>`
- **THEN** o sistema retorna HTTP 502 com detalhes do erro de handshake

### Requirement: ASN and IP intelligence API
O sistema SHALL resolver metadados de roteamento BGP de um endereço IPv4/IPv6 consultando fontes abertas oficiais de roteamento (**RIPE Stat API / RIR RDAP**), incluindo número de ASN, organização titular e país, retornando HTTP `503` em falha total sem recorrer a `ipapi.co` nem a fallback hardcoded da Cloudflare/São Paulo.

#### Scenario: Valid IP lookup
- **GIVEN** um endereço IP público válido e resposta oficial do RIPE Stat / RIR RDAP
- **WHEN** uma requisição é enviada para `/api/v1/asn?ip=<ip>`
- **THEN** o sistema retorna HTTP 200 com o ASN correspondente, nome da organização, país de origem e `source_category: "official_open_data"`.

#### Scenario: Upstream RIPE Stat / RDAP indisponível retorna HTTP 503 sem fallback sintético
- **GIVEN** falha na consulta RIPE Stat e RIR RDAP para um IP público sem cache prévio
- **WHEN** uma requisição é enviada para `/api/v1/asn?ip=<ip>`
- **THEN** o sistema SHALL retornar HTTP `503` (`UpstreamUnavailable`) pré-cobrança e SHALL NOT retornar `AS13335` / `"Cloudflare, Inc."` hardcoded.

### Requirement: Public address and IBGE resolution API
O sistema SHALL resolver endereços postais públicos brasileiros e código IBGE do município a partir de um código CEP de 8 dígitos, emitindo amostra gratuita da localidade e UF em caso de requisição sem pagamento.

#### Scenario: Valid CEP lookup
- **GIVEN** um código postal brasileiro de 8 dígitos válido e um cabeçalho `X-Payment` válido
- **WHEN** uma requisição é enviada para `/api/v1/cep?code=<cep>`
- **THEN** o sistema retorna logradouro, bairro, cidade, UF e código oficial IBGE do município com HTTP 200

#### Scenario: Invalid CEP lookup
- **GIVEN** um formato de CEP inválido
- **WHEN** uma requisição é enviada para `/api/v1/cep?code=invalido`
- **THEN** o sistema retorna HTTP 400 Bad Request sem emitir cobrança

#### Scenario: Cadastral CEP preview without payment
- **GIVEN** um código postal de 8 dígitos válido sem o cabeçalho `X-Payment`
- **WHEN** uma requisição é enviada para `/api/v1/cep?code=01310100`
- **THEN** o sistema retorna HTTP 402 com chave `preview` contendo `cep`, `cidade` e `uf`, e chave `locked_fields` listando `bairro`, `logradouro`, `complemento`, `ddd` e `ibge`

### Requirement: Free tier summary aggregation
O sistema SHALL disponibilizar um resumo público consolidado de status operacional cobrindo todos os **28 serviços** do catálogo em `/status` e `/catalog` sem exigir autenticação ou pagamento, incluindo o histórico de disponibilidade dos últimos 30 dias (`uptime_30d`) e metadados públicos de integridade do índice de sanções.

#### Scenario: Querying free utilities summary
- **WHEN** um cliente consulta `/api/v1/summary`, `/status` ou `/catalog` com `Accept: application/json` ou via navegador
- **THEN** o sistema retorna HTTP 200 exibindo o status operacional verificado (`"UP"`) para todos os 28 serviços do catálogo (incluindo `dossier`, `extract`, `email-verify`, `token-safety`, `prediction-markets` e `batch`), dados agregados de cotação e o resumo de disponibilidade histórica de 30 dias.

### Requirement: Consulta Cadastral de CNPJ da Pessoa Jurídica
O sistema SHALL disponibilizar a consulta de situação cadastral e atributos públicos da Pessoa Jurídica a partir de um número de CNPJ de 14 dígitos (preservando metadados de opção pelo Simples Nacional e MEI para consumo interno de `compliance.php`), fornecendo amostra parcial no desafio 402 e aplicando minimização LGPD automática para MEI / Empresário Individual (`natureza_juridica` `213-5`).

#### Scenario: Validação matemática prévia rejeita CNPJ inválido sem emitir cobrança
- **GIVEN** uma requisição enviada para `/api/v1/cnpj?cnpj=11111111111111` ou CNPJ com dígitos verificadores matematicamente incorretos
- **WHEN** o servidor processa a validação antes da cobrança
- **THEN** o sistema SHALL retornar HTTP 400 Bad Request imediatamente sem emitir desafio HTTP 402 ou debitar o pagador.

#### Scenario: Consulta sem pagamento retorna desafio x402 de 0.0020 USDC
- **GIVEN** um número de CNPJ matematicamente válido informado sem o cabeçalho `X-Payment`
- **WHEN** a requisição é enviada para `/api/v1/cnpj?cnpj=00000000000191`
- **THEN** o sistema SHALL retornar status HTTP 402 Payment Required com `price_usdc` fixado em 0.0020, incluindo a chave `preview` com Razão Social, Nome Fantasia, UF e Situação Cadastral, e a chave `locked_fields` com os atributos bloqueados.

#### Scenario: Consulta com pagamento x402 válido retorna dados normalizados de PJ
- **GIVEN** uma transação válida de 0.0020 USDC ou mais liquidada na Base para a carteira do oráculo informada no cabeçalho `X-Payment`
- **WHEN** a requisição é processada com sucesso
- **THEN** o sistema SHALL retornar HTTP 200 com os dados cadastrais da PJ (Razão Social, Situação, CNAE, Endereço, Capital Social e campos Simples/MEI) descartando intencionalmente quaisquer dados de sócios (QSA).

#### Scenario: Minimização LGPD para MEI e Empresário Individual (213-5)
- **GIVEN** um CNPJ cuja `natureza_juridica` indica Empresário Individual / MEI (`213-5`) ou `opcao_pelo_mei: true` com CPF de 11 dígitos na `razao_social` e endereço residencial completo no upstream
- **WHEN** `grid402_service_cnpj()` normaliza e devolve a resposta
- **THEN** o sistema SHALL remover os 11 dígitos do CPF da `razao_social`, ocultar logradouro/número/complemento/bairro/CEP mantendo apenas `municipio` e `uf`, e marcar `endereco_mascarado_lgpd: true`.

#### Scenario: Resposta rápida a partir do cache local atômico
- **GIVEN** um CNPJ que já foi consultado e armazenado sob a versão atual de schema há menos de 7 dias
- **WHEN** uma nova consulta paga é realizada
- **THEN** o sistema SHALL responder em menos de 100ms a partir do arquivo JSON persistente local sem acionar o upstream externo.

#### Scenario: CNPJ não localizado na base pública da Receita
- **GIVEN** um CNPJ matematicamente válido que não existe no cadastro nacional
- **WHEN** o upstream público confirma a inexistência da inscrição
- **THEN** o sistema SHALL retornar HTTP 404 Not Found com mensagem estruturada antes de emitir cobrança.

### Requirement: Economic indicators API
O sistema SHALL fornecer taxas macroeconômicas oficiais do Brasil (Selic meta, Selic efetiva diária, taxa CDI e IPCA acumulado) no endpoint `/api/v1/indicators` consultando primariamente a API oficial do **Banco Central do Brasil (BCB SGS)** com fallback BrasilAPI, usando apenas cache real `stale: true` ou HTTP `503` em indisponibilidade (zero valores hardcoded).

#### Scenario: Successful indicators query with payment proof
- **GIVEN** um agente com comprovante `X-Payment` válido ou token `demo` e BCB SGS (ou fallback BrasilAPI) disponível
- **WHEN** uma requisição é enviada para `/api/v1/indicators`
- **THEN** o sistema retorna status HTTP 200 OK com os valores reais de Selic meta, Selic diária, CDI anual, IPCA, `source_category: "official_open_data"` e data de referência.

#### Scenario: Indicators query without payment proof returns teaser
- **GIVEN** uma requisição para `/api/v1/indicators` sem cabeçalho `X-Payment`
- **WHEN** a requisição é processada
- **THEN** o sistema retorna status HTTP 402 Payment Required com teaser contendo amostra estrutural e indicação de campos bloqueados.

#### Scenario: Upstreams BCB SGS e BrasilAPI indisponíveis sem cache retornam HTTP 503
- **GIVEN** falha simultânea de BCB SGS e BrasilAPI sem arquivo de cache válido em disco
- **WHEN** o endpoint `/api/v1/indicators` é requisitado
- **THEN** o sistema SHALL retornar HTTP `503` (`UpstreamUnavailable`) pré-cobrança sem inventar taxas hardcoded (`13.75`, `4.58`).

### Requirement: National and banking holidays API
O sistema SHALL fornecer o calendário oficial de feriados nacionais e bancários no endpoint `/api/v1/holidays`, restringindo o feriado da Consciência Negra (Lei nº 14.759/2023) exclusivamente aos anos `>= 2024` e declarando não afiliação à ANBIMA ou Febraban.

#### Scenario: Successful holidays query for specific year
- **GIVEN** um agente com comprovante `X-Payment` válido ou token `demo` e parâmetro `year=2026`
- **WHEN** uma requisição é enviada para `/api/v1/holidays?year=2026`
- **THEN** o sistema retorna status HTTP 200 OK com a lista completa de feriados incluindo `2026-11-20` e `legal_disclaimer` declarando ausência de afiliação institucional com ANBIMA/Febraban.

#### Scenario: Ano anterior a 2024 não inclui Consciência Negra como feriado nacional
- **GIVEN** uma requisição para `/api/v1/holidays?year=2023` com autorização válida
- **WHEN** o serviço gera a lista oficial de feriados nacionais
- **THEN** a data `2023-11-20` SHALL NOT constar como feriado nacional.

#### Scenario: Holidays query without payment proof returns teaser
- **GIVEN** uma requisição para `/api/v1/holidays` sem cabeçalho `X-Payment`
- **WHEN** a requisição é processada
- **THEN** o sistema retorna status HTTP 402 Payment Required com teaser contendo o próximo feriado a partir da data corrente.

#### Scenario: Invalid year parameter
- **GIVEN** um parâmetro `year` contendo texto não numérico ou ano fora do intervalo 1900-2100
- **WHEN** uma requisição é enviada para `/api/v1/holidays`
- **THEN** o sistema retorna status HTTP 400 Bad Request com código `InvalidYearParameter`.

### Requirement: ANBIMA financial workdays calculator API
O sistema SHALL fornecer calculo de dias uteis bancarios conforme o calendario ANBIMA no endpoint `/api/v1/workdays`, suportando contagem de intervalo entre duas datas, projecao de vencimento por adicao ou subtracao de dias e checagem pontual de dia util, emitindo amostra gratuita no desafio 402.

#### Scenario: Contagem de dias uteis entre duas datas com pagamento
- **GIVEN** um agente com comprovante `X-Payment` valido ou token `demo` e parametros `start_date=2026-12-23` e `end_date=2026-12-28`
- **WHEN** uma requisicao e enviada para `/api/v1/workdays`
- **THEN** o sistema retorna status HTTP 200 OK com `workdays` calculado pelo padrao ANBIMA (inicio exclusivo e fim inclusivo), `calendar_days` corridos e a relacao de feriados bancarios no intervalo

#### Scenario: Projecao de vencimento adicionando dias uteis
- **GIVEN** um agente com comprovante `X-Payment` valido ou token `demo` e parametros `start_date=2026-11-06` e `days=5`
- **WHEN** uma requisicao e enviada para `/api/v1/workdays`
- **THEN** o sistema retorna status HTTP 200 OK com `target_date` exata deslocada sobre fins de semana e feriados bancarios

#### Scenario: Checagem pontual de dia util
- **GIVEN** um parametro `date=2026-12-25`
- **WHEN** uma requisicao e enviada para `/api/v1/workdays` com comprovante valido
- **THEN** o sistema retorna status HTTP 200 OK informando `is_workday: false`, `day_type: "holiday"` e `holiday_name: "Natal"` acompanhado da data do proximo dia util subsequente

#### Scenario: Requisicao sem comprovante de pagamento retorna teaser
- **GIVEN** uma requisicao para `/api/v1/workdays` com parametro `date` ou `start_date` sem cabecalho `X-Payment`
- **WHEN** a requisicao e processada
- **THEN** o sistema retorna status HTTP 402 Payment Required com teaser informando se a data base e dia util, o proximo feriado bancario e os campos de contagem bloqueados

#### Scenario: Parametros de data invalidos ou fora do limite de seguranca
- **GIVEN** uma data malformatada fora do padrao ISO 8601 ou projecao superior a 5.000 dias uteis
- **WHEN** uma requisicao e enviada para `/api/v1/workdays`
- **THEN** o sistema retorna status HTTP 400 Bad Request com codigo de erro estruturado

### Requirement: CGU Sanctions Check API (CEIS and CNEP)
O sistema SHALL disponibilizar consulta unificada real de sanções administrativas nos cadastros **CEIS** (`/ceis`) e **CNEP** (`/cnep`) da CGU enviando `chave-api-dados` (`GRID402_CGU_API_KEY`), com comportamento estritamente *fail-closed* (`HTTP 503`) em erro ou ausência de chave em produção e isolamento de mocks fictícios somente para modo sandbox/teste.

#### Scenario: Clean corporate entity without sanctions
- **GIVEN** um CNPJ válido sem registros nem em `/ceis` nem em `/cnep` com `GRID402_CGU_API_KEY` configurada (ou transporte de teste)
- **WHEN** uma requisição é enviada para `/api/v1/sanctions?cnpj=<cnpj>`
- **THEN** o sistema consulta ambos os cadastros (`CEIS` e `CNEP`) e retorna HTTP 200 contendo `has_sanctions: false`, lista vazia de sanções e objeto `_oracle_proof` assinado em secp256k1.

#### Scenario: Sanctioned corporate entity with active penalties
- **GIVEN** um CNPJ com penalidade ativa cadastrada pela CGU no CEIS ou no CNEP (ou mock `11111111000191`/`22222222000191` exclusivamente em modo sandbox/teste)
- **WHEN** uma requisição é enviada para `/api/v1/sanctions?cnpj=<cnpj>`
- **THEN** o sistema retorna HTTP 200 contendo `has_sanctions: true`, órgão sancionador, motivo legal da penalidade e período de vigência.

#### Scenario: Falha da CGU ou chave ausente em produção falha fechado com HTTP 503
- **GIVEN** ambiente de produção sem `GRID402_CGU_API_KEY` ou retorno HTTP >= 400 / timeout em `/ceis` ou `/cnep`
- **WHEN** uma requisição é enviada para `/api/v1/sanctions?cnpj=<cnpj>`
- **THEN** o sistema SHALL retornar HTTP `503` (`CGUApiKeyMissing` ou `UpstreamUnavailable`) pré-cobrança e SHALL NOT gravar em cache nem retornar `has_sanctions: false`.

#### Scenario: Missing or malformed CNPJ for sanctions
- **GIVEN** um CNPJ ausente ou com quantidade incorreta de dígitos
- **WHEN** uma requisição é enviada para `/api/v1/sanctions`
- **THEN** o sistema retorna HTTP 400 Bad Request com descrição de erro.

### Requirement: Simples Nacional and MEI Verification API
O sistema SHALL disponibilizar verificação real de opção pelo regime tributário do Simples Nacional e enquadramento como Microempreendedor Individual (MEI) via endpoint `/api/v1/simples`, lendo os campos oficiais retornados e preservados por `grid402_service_cnpj()`.

#### Scenario: Query Simples Nacional and MEI status
- **GIVEN** um CNPJ válido optante pelo Simples Nacional ou SIMEI retornado pela Receita/BrasilAPI
- **WHEN** uma requisição é enviada para `/api/v1/simples?cnpj=<cnpj>`
- **THEN** o sistema retorna HTTP 200 refletindo corretamente `optante_simples: true` ou `optante_simei: true`, `data_opcao_simples`/`data_opcao_simei`, `situacao_atual` e assinatura `_oracle_proof`.

#### Scenario: Unsettled x402 payment for Simples query
- **GIVEN** uma requisição sem comprovante de pagamento ou cabeçalho sandbox
- **WHEN** uma requisição é enviada para `/api/v1/simples?cnpj=<cnpj>`
- **THEN** o sistema retorna HTTP 402 com o desafio de pagamento de 0.001 USDC na rede Base.

### Requirement: Consolidated Compliance and Risk Score 360 API
O sistema SHALL calcular o score consolidado de conformidade empresarial (0 a 100) via `/api/v1/compliance` combinando Receita Federal (`data_abertura` correta), Simples/MEI e sanções reais CGU (`CEIS` + `CNEP`), propagando erro HTTP `503` *fail-closed* sempre que a consulta CGU falhar.

#### Scenario: High integrity approved company
- **GIVEN** um CNPJ ativo, sem sanções no CEIS/CNEP e com `data_abertura` há mais de 180 dias
- **WHEN** uma requisição é enviada para `/api/v1/compliance?cnpj=<cnpj>` com autorização válida
- **THEN** o sistema retorna HTTP 200 com `score` entre 85 e 100, `status: "APROVADO"` e array de flags vazio.

#### Scenario: High risk rejected company due to active sanctions
- **GIVEN** um CNPJ com sanção punitiva real (ou em modo sandbox/teste) ou situação inativa
- **WHEN** uma requisição é enviada para `/api/v1/compliance?cnpj=<cnpj>` com autorização válida
- **THEN** o sistema retorna HTTP 200 com `score` inferior a 50, `status: "REJEITADO"` e apontamentos específicos no array de flags.

#### Scenario: Indisponibilidade da CGU em /api/v1/compliance propaga HTTP 503 sem aprovar
- **GIVEN** um CNPJ ativo na Receita Federal quando `grid402_service_sanctions()` retorna HTTP `503`
- **WHEN** uma requisição é enviada para `/api/v1/compliance?cnpj=<cnpj>`
- **THEN** o sistema SHALL retornar HTTP `503` pré-cobrança e SHALL NOT emitir `status: "APROVADO"` nem `score: 100`.

### Requirement: Metadados de Proveniência e Frescor nas Respostas (`_meta`)
O sistema SHALL incluir em todas as respostas HTTP 200 dos serviços de dados um objeto estruturado `_meta` contendo `upstream_source` fidedigno, `source_category` (`official_open_data` ou `third_party_api`), `fetched_at`, `cache_ttl_sec` e `operator`, assinado pelo `_oracle_proof`, sem atribuir domínio público a APIs comerciais de terceiros.

#### Scenario: Resposta paga inclui bloco _meta assinado
- **GIVEN** uma requisição paga ou em modo sandbox para um serviço oficial (`/api/v1/forex`, `/api/v1/asn`) e para um serviço de terceiros (`/api/v1/token-safety`, `/api/v1/crypto`)
- **WHEN** o servidor entrega a resposta com HTTP 200
- **THEN** o JSON retornado SHALL conter a chave `_meta` com `upstream_source`, `source_category` (`"official_open_data"` nos oficiais e `"third_party_api"` nos terceiros), `fetched_at` e `cache_ttl_sec`, e `/api/v1/verify` SHALL validar a integridade do payload completo incluindo `_meta`.

### Requirement: Consulta Global de Identidade Corporativa GLEIF LEI (REQ-GLOBAL-001)
O sistema SHALL prover o endpoint `/api/v1/lei` consultando a base pública CC0 da GLEIF (ISO 17442) por código `lei` de 20 caracteres ou busca textual `q`, retornando razão social, jurisdição, status cadastral, endereço legal e autoridade de registro.

#### Scenario: Consulta de LEI válido com pagamento ou passe
- GIVEN uma requisição GET para `/api/v1/lei?lei=5493006MHB84DD0ZWV18` com header `X-Payment` válido
- WHEN o serviço processa o código LEI
- THEN o sistema retorna HTTP 200 com `legal_name`, `jurisdiction`, `entity_status`, `registration_status` e `_oracle_proof` assinado

#### Scenario: Desafio 402 com amostra prévia no endpoint LEI
- GIVEN uma requisição GET para `/api/v1/lei?lei=5493006MHB84DD0ZWV18` sem header `X-Payment`
- WHEN o oráculo emite o desafio x402
- THEN retorna HTTP 402 com tarifa `0.0100 USDC`, bloco `preview` contendo o código LEI e jurisdição, e `locked_fields`

---

### Requirement: Inspeção Internacional de Sanções OFAC e AML Web3 (REQ-GLOBAL-002)
O sistema SHALL prover `/api/v1/ofac` verificando endereços cripto multi-ativo e nomes de Pessoas Jurídicas contra o índice Zero-DB dos 5 blocos oficiais (OFAC SDN, ONU, UE FSFi, UK OFSI e **Australia DFAT Consolidated List** sob `CC BY 4.0` em modo **Entity-Only**), expondo `dfat_scope` e mantendo matching estrito por token e política *fail-closed* `503` pré-cobrança.

#### Scenario: Verificação de endereço sancionado conhecido
- **GIVEN** uma requisição para `/api/v1/ofac?address=0x8589427373D6D84E98730D7795D8f6f8731FDA16` com pagamento válido
- **WHEN** o serviço analisa o endereço
- **THEN** retorna HTTP 200 com `sanctioned: true`, `risk_level: "CRITICAL"` e a referência da lista OFAC SDN.

#### Scenario: Verificação de carteira limpa na Base Mainnet
- **GIVEN** uma requisição para `/api/v1/ofac?address=0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90` com pagamento válido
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

### Requirement: Carimbo de Tempo Criptográfico e Notarização M2M (REQ-GLOBAL-003)
O sistema SHALL prover o endpoint `/api/v1/notarize` emitindo certificado técnico de existência no tempo assinado com secp256k1 e incluindo `legal_disclaimer` expresso de prova técnica privada (não substitutiva de tabelião público, ICP-Brasil ACT ou eIDAS QTS).

#### Scenario: Notarização de payload ou hash por um agente
- **GIVEN** uma requisição para `/api/v1/notarize?data=contract-agreement-v1` com pagamento válido
- **WHEN** o oráculo processa o pedido
- **THEN** retorna HTTP 200 contendo `certificate_id`, `input_sha256`, `notarized_at_utc`, `unix_epoch`, `_oracle_proof` matematicamente verificável e `legal_disclaimer` esclarecendo ausência de fé pública cartorária, ICP-Brasil ACT e eIDAS QTS.

### Requirement: Calendário Financeiro Mundial e Câmbio G10/BCE (REQ-GLOBAL-004)
O sistema SHALL prover `/api/v1/global-markets` com calendário financeiro (`US`, `EU`, `UK`, `BR` — Consciência Negra >= 2024), taxas de referência do BCE sem valores hardcoded sintéticos (cache `stale: true` / feed XML oficial ou HTTP `503` em falha), nota de não endosso do ECB e aviso de não afiliação a bolsas/associações.

#### Scenario: Consulta de dia útil na NYSE/Fed e taxas globais
- **GIVEN** uma requisição para `/api/v1/global-markets?market=US&date=2026-07-03` com pagamento válido
- **WHEN** o serviço avalia o calendário oficial dos EUA (Independence Day observado) e cotações BCE
- **THEN** retorna HTTP 200 com `market: "US"`, `is_business_day: false`, `holiday_name`, `next_business_day`, `fx_reference` e avisos de não endosso do ECB e não afiliação a NYSE/B3/ANBIMA/LSE.

#### Scenario: Falha do feed BCE sem cache retorna erro sem valores sintéticos e BR antes de 2024 omite Consciência Negra
- **GIVEN** o feed do BCE indisponível e ausência de cache prévio, ou consulta `market=BR` com ano `2023`
- **WHEN** `/api/v1/global-markets` processa a requisição
- **THEN** o sistema SHALL NOT inventar cotações hardcoded (retornando HTTP `503` pré-cobrança em falha sem cache) e SHALL NOT marcar `2023-11-20` como feriado nacional.

### Requirement: Web Page to Clean Markdown Extractor API (`/api/v1/extract`)
O sistema SHALL prover `GET /api/v1/extract?url=<url>` em modo **100% transiente** (sem gravar texto/Markdown de terceiros em disco), com proteção SSRF, respeito a `robots.txt` (RFC 9309), bloqueio de diretivas anti-AI (`X-Robots-Tag`, `Content-Signal`, `<meta>`), bloqueio de HTTP `401`/`402`/`403`/`407` e sinais de paywall, e suporte a blocklist configurável de domínios (opt-out) retornando HTTP `403 DomainOptOut` pré-cobrança.

#### Scenario: Extração bem-sucedida de página pública com pagamento ou sandbox
- **GIVEN** uma URL pública HTTP/HTTPS válida e cabeçalho `X-Payment` válido ou `demo`
- **WHEN** um agente envia `GET /api/v1/extract?url=https://example.com`
- **THEN** o sistema SHALL responder HTTP 200 com `title`, `markdown`, `word_count`, `links`, `_meta` e `_oracle_proof`.

#### Scenario: Extração permitida opera 100% em modo transiente sem persistir conteúdo
- **GIVEN** uma URL pública HTTP/HTTPS permitida pelo `robots.txt`, sem cabeçalhos/meta tags restritivas e sem paywall, e cabeçalho `X-Payment` válido ou `demo`
- **WHEN** um agente envia `GET /api/v1/extract?url=https://example.com`
- **THEN** o sistema SHALL responder HTTP 200 com `transient_only: true`, `cached: false` e `legal_disclaimer`
- **AND** nenhum arquivo contendo o texto ou Markdown extraído SHALL ser gravado em `GRID402_PRIVATE_DIR`.

#### Scenario: Bloqueio por robots.txt impede extração e cobrança
- **GIVEN** uma URL cujo host publica `robots.txt` com `Disallow` aplicável a `Grid402-Extract-Bot` ou `*`
- **WHEN** um agente requisita `/api/v1/extract?url=<url>`
- **THEN** o sistema SHALL retornar HTTP 403 (`RobotsDisallowed`) antes de baixar o conteúdo da página e SHALL abortar `/settle` x402 ou estornar Session Pass.

#### Scenario: Bloqueio por cabeçalhos X-Robots-Tag, Content-Signal ou meta tags anti-AI
- **GIVEN** uma página pública retornando `X-Robots-Tag: noai` (ou `noindex`/`none`), `Content-Signal: ai-input=no` (ou `ai-train=no`) ou `<meta name="robots" content="noai">`
- **WHEN** um agente requisita `/api/v1/extract`
- **THEN** o sistema SHALL retornar HTTP 403 (`DirectiveDisallowed`), não entregar conteúdo e não liquidar pagamento.

#### Scenario: Bloqueio por HTTP 401/403 ou paywall estrutural
- **GIVEN** uma origem respondendo HTTP `401`/`402`/`403`/`407` ou HTML contendo JSON-LD `"isAccessibleForFree": false` ou `<meta property="article:content_tier" content="locked">`
- **WHEN** um agente requisita `/api/v1/extract`
- **THEN** o sistema SHALL retornar HTTP 403 (`OriginAccessDenied` ou `PaywallDetected`), não entregar conteúdo e não liquidar pagamento.

#### Scenario: Bloqueio SSRF de endereço interno ou metadata cloud sem cobrar
- **GIVEN** uma URL apontando para `http://127.0.0.1/`, `http://localhost/`, `http://169.254.169.254/latest/meta-data/` ou esquema `file://`
- **WHEN** a requisição chega em `/api/v1/extract`
- **THEN** o sistema SHALL rejeitar imediatamente com HTTP 400 (`BlockedTargetAddress` ou `InvalidUrlParameter`) antes de emitir cobrança ou realizar conexão de rede.

#### Scenario: Desafio HTTP 402 sem pagamento
- **GIVEN** uma URL pública válida sem cabeçalho `X-Payment`
- **WHEN** o cliente requisita `/api/v1/extract?url=https://example.com`
- **THEN** o sistema SHALL responder HTTP 402 com `price_usdc: "0.0050"`, `accepts` multi-chain e bloco `preview` + `locked_fields`.

#### Scenario: Bloqueio por lista de opt-out impede extração e cobrança
- **GIVEN** um domínio cadastrado em `GRID402_EXTRACT_BLOCKED_DOMAINS` ou no arquivo local de opt-out
- **WHEN** um cliente requisita `/api/v1/extract?url=https://<dominio_bloqueado>/artigo`
- **THEN** o sistema SHALL retornar HTTP `403` (`DomainOptOut`) sem baixar conteúdo nem liquidar pagamento.

### Requirement: B2B Email and Domain Deliverability Verification API (`/api/v1/email-verify`)
O sistema SHALL prover `POST /api/v1/email-verify` (recebendo `{"email": "..."}` no corpo JSON para evitar exposição de endereço de e-mail em access logs de URL) como método recomendado e SHALL manter `GET /api/v1/email-verify?email=<email>` como legado emitindo cabeçalhos `Deprecation: true` e aviso de privacidade.

#### Scenario: Validação de e-mail corporativo com MX e SPF válidos
- **GIVEN** um e-mail sintaticamente válido cujo domínio possui registros `MX` ativos e não pertence à lista de domínios descartáveis
- **WHEN** um agente envia `POST /api/v1/email-verify` com corpo JSON `{"email":"contato@grid402.online"}` (ou `GET` legado) e `X-Payment` válido
- **THEN** o sistema SHALL responder HTTP 200 com `verdict: "VALID"`, `has_mx: true`, `disposable: false`, `deliverability_score`, `email_hash_sha256`, `_meta` e `_oracle_proof`, sem persistir o endereço de e-mail completo em disco.

#### Scenario: Detecção de domínio descartável (disposable)
- **GIVEN** um endereço pertencente a provedor temporário conhecido (ex.: `teste@mailinator.com`)
- **WHEN** o cliente consulta `/api/v1/email-verify` com pagamento válido
- **THEN** o sistema SHALL responder HTTP 200 com `disposable: true` e `verdict: "RISKY"` (ou `"INVALID"` se sem MX).

#### Scenario: E-mail malformado rejeitado antes de cobrar
- **GIVEN** um parâmetro `email` ausente ou sem formato válido (ex.: `nao-e-email`)
- **WHEN** o cliente consulta `/api/v1/email-verify`
- **THEN** o sistema SHALL retornar HTTP 400 Bad Request sem emitir desafio HTTP 402.

#### Scenario: Chamada GET legada emite header Deprecation mantendo compatibilidade
- **GIVEN** um cliente antigo enviando `GET /api/v1/email-verify?email=contato@grid402.online` com `X-Payment` válido
- **WHEN** o servidor responde
- **THEN** SHALL retornar HTTP 200 acompanhado do cabeçalho `Deprecation: true`.

### Requirement: Sincronizador Streaming Zero-DB dos 4 Blocos Oficiais de Sanções
O sistema MUST prover `scripts/sync_sanctions_index.php` e `public_html/services/sanctions_index.php` filtrando registros de pessoas físicas (`<INDIVIDUAL>` / `person` / `Individual`) na ingestão para armazenar em `ent_*.json` exclusivamente Pessoas Jurídicas/Entidades e manter em `addr_*.json` endereços cripto multi-ativo (anonimizando rótulo quando vinculado a pessoa física).

#### Scenario: Sincronização completa offline via --from-dir cria índice particionado com dataset_sha256
- **GIVEN** um diretório de fixtures contendo os 4 feeds oficiais (OFAC, ONU, UE e UK OFSI) com entidades jurídicas, pessoas físicas e carteiras cripto
- **WHEN** o operador executa `php scripts/sync_sanctions_index.php --from-dir=<fixtures>`
- **THEN** o script SHALL sair com código `0` e gravar `manifest.json` e os shards `addr_*.json` e `ent_*.json` em `GRID402_PRIVATE_DIR/sanctions_index/` contendo contagens válidas dos 4 blocos e `dataset_sha256`
- **AND** nenhum registro nominal de pessoa física (`<INDIVIDUAL>` / `person` / `Individual`) SHALL ser gravado em `ent_*.json`, preservando endereços cripto multi-ativo.

#### Scenario: Falha de fonte oficial preserva índice anterior íntegro
- **GIVEN** um índice oficial válido já gravado e uma nova execução do sincronizador onde um dos feeds retorna erro ou XML malformado
- **WHEN** `scripts/sync_sanctions_index.php` falha durante download ou parse
- **THEN** o script SHALL sair com código diferente de `0`, remover o diretório staging e manter o índice anterior intacto sem corrupção.

### Requirement: Propagação Fail-Closed e Triagem Multi-Ativo em /api/v1/kyb-audit
O endpoint `/api/v1/kyb-audit` (`public_html/services/kyb_audit.php`) MUST suportar endereços cripto multi-ativo (além de `0x...` e razão social/CNPJ/LEI) na checagem de sanções e MUST propagar indisponibilidade do índice oficial (`503 SanctionsIndexUnavailable`) pré-cobrança em produção, nunca mascarando falha de índice como resultado limpo (`CLEAR`).

#### Scenario: /api/v1/kyb-audit sem índice oficial em chamada paga falha fechado sem cobrar
- **GIVEN** o índice oficial de sanções ausente e uma requisição paga para `/api/v1/kyb-audit?cnpj=00000000000191`
- **WHEN** o gateway processa a requisição
- **THEN** o sistema SHALL retornar HTTP 503 (`SanctionsIndexUnavailable`) antes de liquidar pagamento ou consumir créditos líquidos do Session Pass

### Requirement: Auditoria de Segurança de Tokens Multi-Chain (token-safety)
O sistema SHALL disponibilizar o endpoint `GET /api/v1/token-safety` (`0.0150 USDC` / 3 créditos) para análise determinística de risco de contratos e tokens nas redes Base (`base`), Ethereum (`ethereum`), Polygon (`polygon`), Arbitrum (`arbitrum`) e Solana (`solana`), utilizando exclusivamente fontes públicas (GoPlus Security API e DexScreener API pública) com cache Zero-DB de 300 segundos, teaser gratuito no desafio HTTP 402 e prova criptográfica `_meta` + `_oracle_proof`.

#### Scenario: Consulta paga válida para token EVM na Base retorna score, flags e prova de oráculo
- **GIVEN** um endereço EVM válido em `address` (`0x...`) na rede `base` e um comprovante de pagamento válido (`X-Payment` Session Pass ou x402)
- **WHEN** um agente envia `GET /api/v1/token-safety?chain=base&address=0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913`
- **THEN** o sistema SHALL retornar HTTP `200` com `verdict` (`SAFE`, `CAUTION`, `HIGH_RISK` ou `CRITICAL`), `safety_score` (`0..100`), flags de risco (`is_honeypot`, `is_mintable`, `is_proxy`), taxas (`buy_tax`, `sell_tax`), liquidez DEX, `legal_disclaimer`, `_meta` e assinatura ECDSA `_oracle_proof`.

#### Scenario: Auto-detecção de token Solana Base58
- **GIVEN** um endereço Solana Base58 válido sem parâmetro `chain` explícito (ou com `chain=solana`)
- **WHEN** um agente envia `GET /api/v1/token-safety?address=EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v`
- **THEN** o sistema SHALL resolver automaticamente `chain = "solana"`, consultar os endpoints públicos Solana da GoPlus/DexScreener e retornar HTTP `200` com o relatório normalizado.

#### Scenario: Validação estrita pré-cobrança rejeita endereço ou rede inválidos
- **GIVEN** um endereço malformado ou incompatível com a rede informada
- **WHEN** o cliente requisita `/api/v1/token-safety?chain=base&address=invalido`
- **THEN** o sistema SHALL retornar HTTP `400 Bad Request` imediatamente antes de emitir desafio `402` ou debitar créditos.

#### Scenario: Desafio HTTP 402 com teaser gratuito e preço exato de 0.0150 USDC
- **GIVEN** uma requisição válida para `/api/v1/token-safety` sem cabeçalho de pagamento
- **WHEN** o porteiro x402 processa a chamada
- **THEN** o sistema SHALL retornar HTTP `402 Payment Required` anunciando `15000` raw units (`0.0150 USDC`) em `accepts` e um bloco `preview` com rede detectada, endereço normalizado e `locked_fields`.

#### Scenario: Indisponibilidade total de fontes públicas retorna HTTP 503 pré-cobrança
- **GIVEN** falha simultânea de GoPlus Security API e DexScreener API sem entrada válida em cache
- **WHEN** um agente consulta `/api/v1/token-safety` com Session Pass válido
- **THEN** o sistema SHALL retornar HTTP `503 Service Unavailable` e SHALL estornar integralmente os 3 créditos ao Session Pass (ou abortar `/settle` x402).

### Requirement: Mercados de Previsão Normalizados (prediction-markets)
O sistema SHALL disponibilizar o endpoint `GET /api/v1/prediction-markets` (`0.0100 USDC` / 2 créditos) agregando Polymarket Gamma API pública e Kalshi Public Trade API v2 em schema normalizado de probabilidades (`0–100%`), volume 24h e liquidez com cache Zero-DB de 120 segundos, degradação graciosa quando uma das duas fontes falhar, teaser HTTP 402 e assinatura `_meta` + `_oracle_proof`.

#### Scenario: Consulta paga com filtro q agrega Polymarket e Kalshi
- **GIVEN** os feeds públicos de Polymarket e Kalshi disponíveis e pagamento válido
- **WHEN** um agente envia `GET /api/v1/prediction-markets?q=bitcoin&limit=5`
- **THEN** o sistema SHALL retornar HTTP `200` com até 5 mercados normalizados contendo `source`, `title`, `outcomes` com `probability_pct`, `volume_24h_usd`, `liquidity_usd`, `sources_status`, `_meta` e `_oracle_proof`.

#### Scenario: Degradação graciosa quando uma fonte falha e falha total retorna HTTP 503
- **GIVEN** Polymarket respondendo normalmente e Kalshi retornando erro de rede/HTTP 5xx
- **WHEN** um agente envia `GET /api/v1/prediction-markets?source=all`
- **THEN** o sistema SHALL retornar HTTP `200` com os mercados da Polymarket e indicar `sources_status.kalshi = "unavailable"`, enquanto a falha simultânea de ambas SHALL retornar HTTP `503` sem cobrança.

#### Scenario: Desafio HTTP 402 para prediction-markets
- **GIVEN** uma requisição sem cabeçalho de pagamento para `/api/v1/prediction-markets`
- **WHEN** o porteiro x402 avalia a chamada
- **THEN** o sistema SHALL retornar HTTP `402` com `10000` raw units (`0.0100 USDC`) em `accepts` e bloco `preview`.

### Requirement: Execução em Lote Multi-Serviço (POST /api/v1/batch)
O sistema SHALL disponibilizar o endpoint `POST /api/v1/batch` executando de 1 a 5 sub-requisições de serviços de dados pagos em uma única chamada HTTP, com preço calculado dinamicamente pela soma exata das tarifas oficiais dos itens do lote, bloqueio de serviços recursivos/administrativos, respeito a Spend Controls e `Idempotency-Key`, estorno automático por sub-item falho no Session Pass e assinatura consolidada `_meta` + `_oracle_proof`.

#### Scenario: Desafio HTTP 402 calcula dinamicamente a soma exata dos itens do lote
- **GIVEN** um corpo JSON válido em `POST /api/v1/batch` contendo um item `dns` (`5000` raw) e um item `token-safety` (`15000` raw) sem cabeçalho de pagamento
- **WHEN** o porteiro x402 calcula a cotação do lote
- **THEN** o sistema SHALL retornar HTTP `402` anunciando exatamente `20000` raw units (`0.0200 USDC` / 4 créditos) em `accepts` e detalhando o plano do lote em `batch_plan`.

#### Scenario: Execução com Session Pass estorna automaticamente créditos de sub-itens com falha
- **GIVEN** um Session Pass ativo com saldo suficiente e um lote `POST /api/v1/batch` contendo `dns` (`5000` raw, sucesso) e `token-safety` (`15000` raw, erro 503 de upstream)
- **WHEN** o gateway executa o lote com `X-Payment: pass_g402_...`
- **THEN** o sistema SHALL retornar HTTP `200` com `batch_summary.succeeded = 1`, `batch_summary.failed = 1`, `batch_summary.credits_charged = 1` e `batch_summary.credits_refunded = 3`, debitando do saldo líquido apenas 1 crédito correspondente ao item bem-sucedido.

#### Scenario: Bloqueio de lote inválido, recursivo ou com mais de 5 itens
- **GIVEN** um payload `POST /api/v1/batch` vazio, contendo `> 5` itens, serviço inexistente ou serviço bloqueado (`pass`, `pass-emitir`, `batch`, `verify`, `summary`)
- **WHEN** a requisição alcança o gateway
- **THEN** o sistema SHALL rejeitar com HTTP `400 Bad Request` antes de cobrar ou executar qualquer sub-item.

#### Scenario: Respeito a allowed_endpoints antes de debitar Session Pass
- **GIVEN** um Session Pass configurado com `allowed_endpoints: ["dns"]` e um lote contendo `dns` e `forex`
- **WHEN** o cliente envia `POST /api/v1/batch` com esse Session Pass
- **THEN** o sistema SHALL bloquear a execução antes de qualquer débito retornando HTTP `403 PassEndpointRestricted`.

#### Scenario: Limite de 2 itens em Sandbox e replay seguro com Idempotency-Key
- **GIVEN** uma chamada `POST /api/v1/batch` em modo `X-Payment: demo` com 3 itens, e outra chamada paga repetida com o mesmo `Idempotency-Key`
- **WHEN** ambas são processadas pelo gateway
- **THEN** a chamada `demo` com 3 itens SHALL retornar HTTP `400` sem executar, e a segunda chamada paga com o mesmo `Idempotency-Key` SHALL retornar `X-Idempotent-Replay: true` com zero débito adicional.

### Requirement: Consulta Corporativa SEC EDGAR (`sec-company`)
O sistema SHALL disponibilizar o endpoint `GET /api/v1/sec-company` (`0.0100 USDC` / 2 créditos / `10000` raw) para consultar perfil corporativo e filings recentes da SEC EDGAR por `ticker` ou `cik`, enviando cabeçalho `User-Agent` compatível com a SEC, cache Zero-DB de `3600s` (e mapa ticker-CIK de `24h`), parâmetro opcional `include_facts=true` protegido por teto rígido de tamanho de resposta (`8 MB`) com degradação graciosa, validação pré-cobrança e assinatura `_meta` + `_oracle_proof`.

#### Scenario: Consulta paga por ticker retorna perfil corporativo, filings filtrados e prova de oráculo
- **GIVEN** um parâmetro válido `ticker=AAPL`, `forms=10-K,10-Q`, `limit=5` e um pagamento válido (`X-Payment` Session Pass ou x402)
- **WHEN** um agente envia `GET /api/v1/sec-company?ticker=AAPL&forms=10-K,10-Q&limit=5`
- **THEN** o sistema SHALL resolver o CIK de 10 dígitos (`0000320193`), retornar HTTP `200` com `cik`, `company_name`, `sic`, `filings` filtrados (máximo 5 com links diretos do EDGAR), `legal_disclaimer`, `_meta` e assinatura ECDSA `_oracle_proof`.

#### Scenario: include_facts=true protegido contra payloads XBRL acima de 8 MB
- **GIVEN** `include_facts=true` em uma empresa cujo arquivo `companyfacts` ultrapassa `8 MB` (ou excede o limite de download configurado)
- **WHEN** o serviço processa `GET /api/v1/sec-company?cik=0000320193&include_facts=true` com pagamento válido
- **THEN** o sistema SHALL abortar o download excedente sem erro fatal, retornar HTTP `200` com o perfil e os filings disponíveis e sinalizar `facts_status: "skipped_size_limit"`.

#### Scenario: Entrada inválida ou ticker inexistente não gera cobrança líquida
- **GIVEN** uma requisição sem `ticker` nem `cik`, ou um `ticker` inexistente (`ZZZZZZ`) com Session Pass válido
- **WHEN** um cliente consulta `/api/v1/sec-company`
- **THEN** parâmetro inválido ou ausente SHALL retornar HTTP `400 Bad Request` antes do desafio `402`, e ticker/CIK inexistente SHALL retornar HTTP `404` com estorno integral dos 2 créditos no Session Pass (ou sem liquidar `/settle` x402).

#### Scenario: Desafio HTTP 402 com tarifa exata de 0.0100 USDC
- **GIVEN** uma requisição válida para `/api/v1/sec-company?ticker=AAPL` sem cabeçalho de pagamento
- **WHEN** o porteiro x402 processa a chamada
- **THEN** o sistema SHALL retornar HTTP `402 Payment Required` anunciando `10000` raw units (`0.0100 USDC`) em `accepts` e bloco `preview` + `locked_fields`.

### Requirement: Auditoria de Vulnerabilidades de Pacotes e CVEs (`vuln-audit`)
O sistema SHALL prover `GET /api/v1/vuln-audit` (`0.0050 USDC` / 1 crédito / `5000` raw) consultando OSV.dev e CISA KEV (cache `6h` com fallback para última cópia válida), suportando consulta por pacote ou ID (`CVE`/`GHSA`), cache de `900s`, veredito determinístico (`CLEAN` a `CRITICAL_KEV`), atribuição obrigatória `OSV.dev (CC-BY 4.0)` e `_meta` + `_oracle_proof`.

#### Scenario: Auditoria de pacote detecta CVE com exploração ativa na CISA KEV
- **GIVEN** um pacote vulnerável consultado em modo pacote (`ecosystem=npm&package=lodash&version=4.17.20` ou equivalente) cujo CVE consta no catálogo CISA KEV
- **WHEN** um agente envia `GET /api/v1/vuln-audit` com pagamento válido
- **THEN** o sistema SHALL retornar HTTP `200` com `verdict: "CRITICAL_KEV"`, `kev_match_count >= 1`, `actively_exploited_kev: true`, `fixed_in`, `severity_summary`, atribuição `OSV.dev (CC-BY 4.0)` em `legal_license`, `_meta` e `_oracle_proof`.

#### Scenario: Auditoria por ID direto CVE ou pacote limpo
- **GIVEN** uma requisição paga válida com `id=CVE-2021-44228` ou um pacote sem vulnerabilidades registradas
- **WHEN** `/api/v1/vuln-audit` processa a requisição
- **THEN** no caso de ID direto retorna `query_mode: "id"` com detalhes normalizados da vulnerabilidade, e no caso sem vulnerabilidades retorna `verdict: "CLEAN"` e `vulnerability_count: 0`.

#### Scenario: Indisponibilidade da CISA preserva cache anterior e falha do OSV estorna Session Pass
- **GIVEN** um `cisa_kev_cache.json` válido em disco quando o feed da CISA falha, ou falha total do OSV.dev sem entrada em cache
- **WHEN** um agente envia `GET /api/v1/vuln-audit` com Session Pass válido
- **THEN** se apenas a CISA falhar o sistema SHALL usar a última cópia válida de KEV com `kev_source_status: "stale_cache"`, e se o OSV falhar sem cache SHALL retornar HTTP `503` estornando integralmente 1 crédito ao Session Pass.

#### Scenario: Parâmetros inválidos e desafio HTTP 402 para vuln-audit
- **GIVEN** requisição sem `id` nem par `ecosystem`+`package` ou requisição válida sem `X-Payment`
- **WHEN** alcança o gateway em `/api/v1/vuln-audit`
- **THEN** parâmetros ausentes/inválidos SHALL retornar HTTP `400` pré-cobrança, e requisição válida sem pagamento SHALL retornar HTTP `402` anunciando `5000` raw units (`0.0050 USDC`).

### Requirement: Telemetria Multi-Chain em Tempo Real (`chain-telemetry`)
O sistema SHALL disponibilizar o endpoint `GET /api/v1/chain-telemetry` (`0.0050 USDC` / 1 crédito / `5000` raw) para as redes `base`, `ethereum`, `polygon`, `arbitrum` e `solana`, combinando RPCs públicos com fallback e TVL do DeFiLlama público em cache Zero-DB de `60s`, degradação graciosa quando uma das duas fontes oscilar, validação estrita de `chain` e assinatura `_meta` + `_oracle_proof`.

#### Scenario: Consulta paga na Base retorna bloco, gás, latência RPC e TVL DeFiLlama
- **GIVEN** uma requisição válida para `/api/v1/chain-telemetry?chain=base` com pagamento válido
- **WHEN** RPC público da Base e DeFiLlama respondem normalmente
- **THEN** o sistema SHALL retornar HTTP `200` com `chain: "base"`, `block_number`, `gas_gwei`, `tvl_usd`, `partial_data: false`, `sources_status`, `_meta` e `_oracle_proof`.

#### Scenario: Degradação graciosa quando DeFiLlama falha mas RPC responde (e erro 503 em falha total)
- **GIVEN** DeFiLlama indisponível enquanto o RPC público responde (ou falha simultânea de RPC e DeFiLlama sem cache)
- **WHEN** um agente consulta `/api/v1/chain-telemetry?chain=solana` com Session Pass válido
- **THEN** na falha parcial SHALL retornar HTTP `200` com dados de slot/prioridade e `partial_data: true`, e na falha total SHALL retornar HTTP `503` estornando integralmente 1 crédito ao Session Pass.

#### Scenario: Rede não suportada retorna HTTP 400 pré-cobrança e chamada sem pagamento retorna 402
- **GIVEN** `chain=invalidchain` ou uma requisição válida `chain=base` sem pagamento
- **WHEN** processada pelo gateway em `/api/v1/chain-telemetry`
- **THEN** `chain` inválida SHALL retornar HTTP `400` pré-cobrança, e chamada válida sem pagamento SHALL retornar HTTP `402` anunciando `5000` raw units (`0.0050 USDC`).

### Requirement: Suporte aos Serviços da Onda 3A no Lote Multi-Serviço (`POST /api/v1/batch`)
O executor e cotador de `POST /api/v1/batch` (`public_html/services/batch.php`) SHALL aceitar `sec-company` (`10000` raw), `vuln-audit` (`5000` raw) e `chain-telemetry` (`5000` raw) como sub-itens válidos, mantendo soma dinâmica exata, verificação prévia de `allowed_endpoints` e estorno automático por sub-item falho no Session Pass.

#### Scenario: Lote combinando serviços da Onda 3A calcula soma exata e estorna item falho no Session Pass
- **GIVEN** um lote `POST /api/v1/batch` contendo `sec-company` (`10000` raw) e `chain-telemetry` (`5000` raw)
- **WHEN** cotado sem pagamento e posteriormente executado com Session Pass onde `sec-company` falha com `503` e `chain-telemetry` obtém sucesso
- **THEN** o desafio HTTP `402` SHALL anunciar exatamente `15000` raw units (`0.0150 USDC`), e a execução com Session Pass SHALL estornar os 2 créditos de `sec-company`, cobrando líquido apenas 1 crédito de `chain-telemetry`.

### Requirement: PDF generation shall operate in linear time and protect sample mode
O serviço de geração de relatórios em PDF SHALL processar quebras de linha em complexidade linear e SHALL utilizar fixture estática pré-definida no servidor para o modo amostra.

#### Scenario: Requisicao em modo amostra ilustrativa
- **WHEN** uma requisição POST é enviada para `/api/v1/dossier/pdf` com a flag de amostra ativa
- **THEN** o sistema gera o PDF utilizando exclusivamente a fixture estática do servidor, ignorando campos de texto enviados pelo cliente

#### Scenario: Payload extenso submetido para conversao em PDF
- **WHEN** um documento com múltiplos parágrafos é enviado para renderização
- **THEN** o cálculo de quebra de linhas processa em tempo linear proporcional ao tamanho do texto sem degradação excessiva de CPU

### Requirement: Workdays projection shall guard against infinite loops
O calculador de dias úteis SHALL validar os limites suportados de calendário antes e durante o laço de cálculo, limitando o número total de iterações.

#### Scenario: Projecao de data fora do intervalo suportado
- **WHEN** uma consulta de dias úteis solicita projeção além do ano 2100 ou antes de 1900
- **THEN** o sistema responde com HTTP 400 informando que a data está fora do intervalo suportado e encerra o processamento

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

### Requirement: Pre-payment x402 v2 challenge inspection API (`x402-guard`)
O sistema SHALL disponibilizar o endpoint `POST /api/v1/x402-guard` (`0.0050 USDC` / `1 crédito` / `5000` raw units na escala `v2_5000`) para inspeção pré-pagamento *stateless* e sem custódia de desafios HTTP `402` v2 (header `PAYMENT-REQUIRED` Base64 ou objeto JSON), aplicando validação anti-SSRF, checagem de USDC canônico na Base, validação de `payTo`, consistência de origem, teto de preço e detecção de *prompt injection*, retornando `_meta` e assinatura ECDSA `_oracle_proof`.

#### Scenario: Desafio x402 v2 válido na Base retorna ALLOW assinado
- **GIVEN** um payload JSON contendo um desafio `x402Version: 2` válido na rede `eip155:8453` com USDC canônico (`0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913`), `payTo` válido e `targetUrl` pública consistente
- **WHEN** um agente envia `POST /api/v1/x402-guard` com `X-Payment` válido (Session Pass, x402 ou `demo`)
- **THEN** o sistema SHALL responder HTTP `200` com `verdict: "ALLOW"`, `canonical_asset: true`, `risk_score: 0`, `_meta` e `_oracle_proof` verificável.

#### Scenario: USDC falso, payTo zero ou prompt injection retornam BLOCK
- **GIVEN** um desafio com contrato de token não canônico na Base, endereço `payTo` zero ou `description` contendo instrução maliciosa de *prompt injection*
- **WHEN** o cliente envia `POST /api/v1/x402-guard` com autorização válida
- **THEN** o sistema SHALL responder HTTP `200` com `verdict: "BLOCK"` e código correspondente em `reasons[]` (`NON_CANONICAL_ASSET`, `INVALID_PAYTO_ADDRESS` ou `PROMPT_INJECTION_DETECTED`).

#### Scenario: Payload inválido, maior que 64 KB ou SSRF rejeitado antes da cobrança
- **GIVEN** uma requisição com corpo acima de `65536` bytes, desafio ausente ou `targetUrl` apontando para `http://127.0.0.1/`, `http://169.254.169.254/`, `http://2130706433/` ou `file:///etc/passwd`
- **WHEN** a requisição chega em `POST /api/v1/x402-guard`
- **THEN** o sistema SHALL retornar HTTP `400` (ou `413` acima de 64 KB) antes de debitar Session Pass ou liquidar pagamento x402.

#### Scenario: Desafio HTTP 402 sem pagamento retorna tarifa exata de 0.0050 USDC e preview
- **GIVEN** uma requisição para `/api/v1/x402-guard` sem cabeçalho de pagamento
- **WHEN** o porteiro x402 avalia a chamada
- **THEN** o sistema SHALL responder HTTP `402` anunciando `5000` raw units (`0.0050 USDC` / 1 crédito), carteira oficial `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90` e bloco `preview`.

#### Scenario: Enriquecimento opcional com índice local de sanções nunca mascara índice ausente
- **GIVEN** uma requisição com `enrich: true` quando o índice local `sanctions_index/` existe (ou está ausente)
- **WHEN** `x402_guard.php` avalia o endereço `payTo`
- **THEN** com índice presente e endereço sancionado SHALL retornar `verdict: "BLOCK"` (`SANCTIONED_PAYTO`), e com índice ausente SHALL informar explicitamente `enrichment.sanctions_checked: false` sem declarar o endereço como limpo.
