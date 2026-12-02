# Spec Delta

## MODIFIED Requirements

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

### Requirement: Inspeção Internacional de Sanções OFAC e AML Web3 (REQ-GLOBAL-002)
O sistema SHALL prover `/api/v1/ofac` verificando endereços cripto multi-ativo e nomes de Pessoas Jurídicas contra o índice Zero-DB sincronizado dos 4 blocos oficiais (OFAC SDN, ONU, UE FSFi, UK OFSI — com atribuição UK OGL v3.0), usando matching estrito por palavra/token sem falso positivo por substring curta e mantendo política *fail-closed* `503` pré-cobrança.

#### Scenario: Verificação de endereço sancionado conhecido
- GIVEN uma requisição para `/api/v1/ofac?address=0x8589427373D6D84E98730D7795D8f6f8731FDA16` com pagamento válido
- WHEN o serviço analisa o endereço
- THEN retorna HTTP 200 com `sanctioned: true`, `risk_level: "CRITICAL"` e a referência da lista OFAC SDN.

#### Scenario: Verificação de carteira limpa na Base Mainnet
- GIVEN uma requisição para `/api/v1/ofac?address=0xa31c31069c43ac1c0075a93c325b0dcd7744356c` com pagamento válido
- WHEN o serviço analisa o endereço e consulta o RPC da Base
- THEN retorna HTTP 200 com `sanctioned: false`, `risk_level: "LOW"` e o objeto `onchain_profile` com tipo de conta e saldos.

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
