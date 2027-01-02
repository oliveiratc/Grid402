# mcp-server Specification

## Purpose
Prover o servidor MCP oficial (`grid402-mcp`) via transporte stdio para conectar agentes de IA (Cursor, Claude Desktop, Antigravity) aos utilitarios de dados publicos com auto-liquidacao x402.

## Requirements

### Requirement: Inicialização do Protocolo MCP via Stdio
O servidor MCP SHALL responder a requisições JSON-RPC de inicialização e listar todas as 45 ferramentas oficiais via transporte `stdio`, mantendo paridade exata com `public_html/mcp.php` e `.well-known/mcp*.json`.

#### Scenario: Listagem de ferramentas disponíveis
- **GIVEN** o servidor MCP em execução via `node index.mjs`
- **WHEN** o cliente MCP envia uma requisição `tools/list`
- **THEN** o servidor SHALL retornar todas as 45 ferramentas registradas em `mcp/tools.mjs`, incluindo `grid402_tcu_inidoneos`, `grid402_cvm_participants`, `grid402_bcb_proibidos`, `grid402_cnj_extract`, `grid402_monetary_correction` e `grid402_ddd_anatel`

### Requirement: Execução de Consulta Gratuita
O servidor MCP SHALL executar consultas gratuitas (`grid402_summary`, `grid402_verify` e `grid402_pass_balance`) sem exigir chave privada de carteira.

#### Scenario: Execução da ferramenta summary
- GIVEN o servidor MCP conectado ao endpoint do Grid402
- WHEN o cliente invoca `grid402_summary`
- THEN o servidor SHALL retornar status 200 OK com o resumo consolidado de saúde dos 22 serviços do catálogo.

### Requirement: Liquidação Automática com Chave Privada
Quando uma chave privada for informada na variável de ambiente `GRID402_PRIVATE_KEY` e a rota exigir pagamento x402, o servidor SHALL transferir entre 0.0050 e 0.0300 USDC na Base Mainnet (conforme tabela oficial do endpoint), obter a prova/autorização de liquidação e refazer a consulta com o cabeçalho de pagamento adequado, além de priorizar `GRID402_SESSION_PASS` quando configurado.

#### Scenario: Consulta detalhada com chave configurada
- **GIVEN** a variável `GRID402_PRIVATE_KEY` configurada com uma carteira contendo saldo de USDC e ETH na Base
- **WHEN** o cliente invoca `grid402_dns` com `domain: "github.com"`
- **THEN** o servidor SHALL liquidar 0.0050 USDC para a carteira recebedora oficial do Grid402 (`0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`) e retornar o payload completo de registros DNS com HTTP 200.

### Requirement: Fallback Estruturado sem Chave Privada
Quando nenhuma chave privada for informada e a consulta exigir pagamento, o servidor SHALL retornar um payload amigável informando o desafio `PaymentRequired`.

#### Scenario: Consulta detalhada sem chave configurada
- GIVEN a variável `GRID402_PRIVATE_KEY` não definida
- WHEN o cliente invoca `grid402_ssl` com `host: "base.org"` sem fornecer `payment_tx_hash`
- THEN o servidor SHALL retornar o desafio 402 com as instruções de liquidação e o endereço da carteira destino.

### Requirement: Execução da Ferramenta de CNPJ no MCP
O servidor MCP SHALL permitir a consulta de dados cadastrais de Pessoa Jurídica via ferramenta `grid402_cnpj`.

#### Scenario: Consulta de CNPJ com liquidação automática de 0.0020 USDC
- **GIVEN** a variável `GRID402_PRIVATE_KEY` configurada com saldo suficiente de USDC na Base
- **WHEN** o cliente invoca `grid402_cnpj` com parâmetro `cnpj: "00000000000191"`
- **THEN** o servidor SHALL transferir 0.0020 USDC on-chain na Base para a carteira do oráculo e retornar os dados cadastrais da empresa com status HTTP 200.

#### Scenario: Consulta de CNPJ sem chave privada retorna desafio x402 de 0.0020 USDC
- **GIVEN** nenhuma chave privada configurada
- **WHEN** o cliente invoca `grid402_cnpj` com parâmetro `cnpj: "00000000000191"`
- **THEN** o servidor SHALL retornar o desafio 402 com instrução de pagamento de 0.0020 USDC e carteira de destino.

### Requirement: Registro e Configuração Smithery.ai
O repositório SHALL incluir o arquivo de manifesto `smithery.yaml` permitindo a descoberta e instalação do servidor MCP com suporte a configuração de chave privada e modo sandbox.

#### Scenario: Instalação automatizada via CLI Smithery
- **WHEN** um usuário executa `npx -y @smithery/cli install grid402-mcp`
- **THEN** o Smithery inicializa o servidor MCP via `npx -y grid402-mcp` passando os parâmetros de configuração especificados no schema

### Requirement: Provedor de Ações para Coinbase AgentKit
O repositório SHALL disponibilizar provedor de ações (`Grid402ActionProvider`) compatível com o ecossistema Coinbase AgentKit nas linguagens TypeScript e Python, permitindo auto-liquidação de consultas na Base.

#### Scenario: Execução de ação com carteira CDP na Base
- **GIVEN** um agente autônomo configurado com o CDP Wallet Provider e saldo em USDC na Base
- **WHEN** o agente invoca uma ação do Grid402 (CNPJ, CEP, Forex, Crypto, DNS, SSL ou ASN)
- **THEN** o Action Provider liquida a tarifa de 0.0005 ou 0.0020 USDC via CDP Wallet Provider na Base e entrega os dados enriquecidos com HTTP 200

### Requirement: Publicação e Resolução Global do Pacote npm v1.2.0
O pacote `grid402-mcp` SHALL ser distribuído no registro oficial do npm na versão `1.2.0`, empacotando os recursos de CNPJ e Modo Sandbox para download público.

#### Scenario: Consulta de metadados da versão no registro npm
- **GIVEN** o pacote `grid402-mcp` publicado no npm
- **WHEN** um cliente consulta o registro via `npm view grid402-mcp version`
- **THEN** o registro SHALL retornar exatamente a versão `1.2.0`.

#### Scenario: Inicialização remota com suporte a Modo Sandbox
- **GIVEN** o pacote instalado via `npx -y grid402-mcp@latest` com a variável `GRID402_SANDBOX=true`
- **WHEN** o cliente invoca a ferramenta `grid402_cnpj` com parâmetro `cnpj: "00000000000191"`
- **THEN** o servidor SHALL executar a chamada utilizando o token de simulação e retornar os dados completos sem exigir saldo em carteira.

### Requirement: MCP tools for indicators and holidays
O servidor MCP (`grid402-mcp`) SHALL registrar e expor as ferramentas `grid402_indicators` e `grid402_holidays` com schemas JSON Schema de entrada e suporte automatico a auto-liquidacao on-chain ou Modo Sandbox.

#### Scenario: Tool execution for grid402_indicators
- **WHEN** um agente MCP (Claude Desktop ou Cursor) invoca a ferramenta `grid402_indicators`
- **THEN** o servidor executa a consulta aos indicadores economicos e retorna a resposta formatada em texto e JSON

#### Scenario: Tool execution for grid402_holidays
- **GIVEN** o argumento `year: 2026`
- **WHEN** um agente MCP invoca a ferramenta `grid402_holidays` com esse argumento
- **THEN** o servidor executa a consulta ao calendario de feriados e retorna a colecao formatada

### Requirement: MCP tools for workdays calculator
O servidor MCP (`grid402-mcp`) SHALL registrar e expor a ferramenta `grid402_workdays` com schema JSON Schema de entrada e suporte automatico a auto-liquidacao on-chain ou Modo Sandbox.

#### Scenario: Tool execution for grid402_workdays
- **GIVEN** os argumentos de contagem de dias uteis (`start_date: "2026-12-23"`, `end_date: "2026-12-28"`)
- **WHEN** um agente MCP (Claude Desktop ou Cursor) invoca a ferramenta `grid402_workdays`
- **THEN** o servidor executa a consulta da calculadora e retorna a resposta formatada em texto e JSON

### Requirement: MCP tool preservation of oracle proof
O servidor MCP (`grid402-mcp`) SHALL preservar e expor intacto o objeto `_oracle_proof` nas respostas retornadas pelas ferramentas quando a requisicao for liquidada on-chain ou simulada em modo sandbox.

#### Scenario: Preserving oracle proof in MCP tool output
- **GIVEN** uma chamada a qualquer ferramenta MCP do Grid402 liquidada com sucesso ou executada em modo sandbox
- **WHEN** o resultado JSON e despachado para o cliente MCP
- **THEN** o objeto `_oracle_proof` permanece integrado ao payload para auditoria pelo agente ou modelo de linguagem

### Requirement: Ferramenta MCP de Verificacao de Oraculo
O servidor MCP (`grid402-mcp`) SHALL registrar e expor a ferramenta `grid402_verify` para validacao sem estado de assinaturas criptograficas secp256k1 geradas pelo oraculo do Grid402.

#### Scenario: Execucao da ferramenta grid402_verify com sucesso
- GIVEN o servidor MCP conectado ao endpoint do Grid402
- WHEN o cliente invoca `grid402_verify` passando um payload JSON contendo a chave `_oracle_proof`
- THEN o servidor SHALL executar a verificacao e retornar `valid: true` acompanhado do hash dos dados e do endereco do oraculo.

#### Scenario: Execucao da ferramenta grid402_verify com payload invalido
- GIVEN o servidor MCP conectado ao endpoint do Grid402
- WHEN o cliente invoca `grid402_verify` passando um payload sem a chave `_oracle_proof` ou com dados adulterados
- THEN o servidor SHALL retornar o resultado da verificacao com `valid: false` e detalhes da rejeicao.

### Requirement: Atualizacao do Pacote MCP para Versao 1.6.0
O pacote `grid402-mcp` SHALL ser atualizado para a versao `1.6.0` empacotando as 12 ferramentas do hub de dados e utilitarios de rede.

#### Scenario: Verificacao da lista de ferramentas na versao 1.6.0
- GIVEN o servidor MCP em execucao via `node index.mjs`
- WHEN o cliente envia uma requisicao `tools/list`
- THEN o servidor SHALL retornar 12 ferramentas registradas, incluindo `grid402_indicators`, `grid402_holidays`, `grid402_workdays` e `grid402_verify`.

### Requirement: Ferramentas MCP para Catálogo Completo de Compliance, Mercados e Governança M2M
O servidor MCP (`grid402-mcp`) SHALL expor definições formais de ferramentas em `mcp/tools.mjs` cobrindo todo o catálogo do Grid402 (incluindo `grid402_simples`, `grid402_sanctions`, `grid402_compliance`, `grid402_kyb`, `grid402_lei`, `grid402_ofac`, `grid402_domain_audit`, `grid402_global_markets`, `grid402_market_snapshot`, `grid402_notarize` e `grid402_pass_balance`), com descrições fidedignas e preços alinhados (`0.0050 a 0.0300 USDC`).

#### Scenario: Listagem completa de ferramentas no servidor MCP
- **GIVEN** o servidor MCP inicializado via `node mcp/index.mjs`
- **WHEN** um cliente MCP envia `tools/list`
- **THEN** o servidor SHALL retornar todas as ferramentas correspondentes aos serviços do catálogo sem descrições truncadas ou trocadas (ex.: `grid402_ssl` descrita exclusivamente como inspeção TLS/SSL e `grid402_cep` como consulta postal).

### Requirement: Instrucoes Nativas no Handshake MCP
O servidor MCP (`mcp/index.mjs`) SHALL declarar o campo `instructions` na inicializacao (`ServerOptions.instructions`), orientando clientes e diretorios (Glama, Smithery, Claude Desktop, Cursor) sobre selecao de ferramentas, rotas gratuitas, Modo Sandbox (`demo`), Session Pass (`<15ms`), limites de gasto (Spend Controls) e tratamento de erros x402.

#### Scenario: Inspecao das instrucoes e versao sincronizada no servidor MCP
- **GIVEN** o codigo-fonte do servidor MCP em `mcp/index.mjs` e seus metadados em `mcp/package.json`
- **WHEN** o servidor `grid402-mcp-server` e inicializado via stdio
- **THEN** o objeto de configuracao passado ao `Server` SHALL conter `instructions` nao vazio documentando `demo`, Session Pass e `/api/v1/verify`
- **AND** a versao declarada em `mcp/index.mjs`, `mcp/package.json` e `package.json` raiz SHALL estar sincronizada (`1.9.0`).

### Requirement: Ferramenta MCP `grid402_get_dossier_360`
O servidor MCP oficial (`grid402-mcp`) MUST expor a ferramenta `grid402_get_dossier_360` com schema JSON exigindo o parâmetro `cnpj` (string) e roteando a chamada para `GET /api/v1/dossier?cnpj={cnpj}`.

#### Scenario: Listagem de ferramentas MCP inclui `grid402_get_dossier_360`
- GIVEN um cliente MCP (Claude Desktop, Cursor ou Glama) conectado ao `grid402-mcp`
- WHEN solicita `tools/list`
- THEN a lista contém `grid402_get_dossier_360` com descrição indicando o custo de `0.0500 USDC` (10 créditos) e propriedade obrigatória `cnpj`.

#### Scenario: Invocação da ferramenta `grid402_get_dossier_360` consulta o endpoint `/api/v1/dossier`
- GIVEN um agente invocando `tools/call` com nome `grid402_get_dossier_360` e argumento `{"cnpj": "00000000000191"}`
- WHEN o servidor MCP executa a requisição
- THEN o servidor aciona `/api/v1/dossier?cnpj=00000000000191` usando a estratégia de pagamento configurada (Sandbox, Session Pass ou x402 auto-settlement) e retorna o JSON do dossiê com o bloco `verdict`.

### Requirement: Ferramentas MCP `grid402_extract` e `grid402_email_verify` e Paridade de 27 Tools
O servidor MCP oficial (`grid402-mcp` stdio em `mcp/tools.mjs` / `mcp/index.mjs` e hosted HTTP em `public_html/mcp.php`), bem como os manifestos `/.well-known/mcp.json` e `/.well-known/mcp/server-card.json`, MUST expor exatamente **27 ferramentas** sincronizadas na versão `2.0.0`, adicionando `grid402_extract` (`GET /api/v1/extract`) e `grid402_email_verify` (`GET /api/v1/email-verify`).

#### Scenario: Listagem de ferramentas MCP retorna 27 tools na versão 2.0.0
- **GIVEN** o servidor MCP inicializado via `node mcp/index.mjs` ou `POST /mcp`
- **WHEN** um cliente MCP solicita `initialize` e `tools/list`
- **THEN** o handshake retorna versão `2.0.0` e `tools/list` contém exatamente 27 ferramentas, incluindo `grid402_extract` (com parâmetro obrigatório `url`) e `grid402_email_verify` (com parâmetro obrigatório `email`)

#### Scenario: Manifestos públicos well-known sincronizados com 27 tools
- **GIVEN** os arquivos `public_html/.well-known/mcp.json` e `public_html/.well-known/mcp/server-card.json`
- **WHEN** consultados via HTTP GET
- **THEN** ambos respondem HTTP 200 com `version: "2.0.0"` e exatamente 27 ferramentas registradas sem conter o caractere `&`

### Requirement: Negociação Dinâmica de `protocolVersion` no `/mcp` Hospedado
O servidor MCP hospedado (`public_html/mcp.php`) MUST negociar `protocolVersion` no método JSON-RPC `initialize`, retornando a versão solicitada quando suportada (`2024-11-05`, `2025-03-26`, `2025-06-18`) e fazendo fallback seguro caso contrário.

#### Scenario: Cliente MCP moderno negocia protocolVersion 2025-03-26 no /mcp
- **GIVEN** um cliente enviando `POST /mcp` com método `initialize` e `params.protocolVersion = "2025-03-26"`
- **WHEN** o servidor processa o handshake
- **THEN** retorna HTTP 200 com `result.protocolVersion === "2025-03-26"` e `serverInfo.version === "2.0.0"`

### Requirement: CORS Completo e Aliases de Credenciais no `/mcp` Hospedado
O servidor `public_html/mcp.php` MUST incluir `X-Payment-Signature`, `Payment`, `Mcp-Session-Id` e `MCP-Protocol-Version` em `Access-Control-Allow-Headers` e aceitar `X-Payment-Signature` e `Payment` como cabeçalhos válidos de pagamento em `tools/call`.

#### Scenario: Preflight OPTIONS e aliases de header x402 aceitos no /mcp
- **GIVEN** um cliente enviando `OPTIONS /mcp` ou `POST /mcp` (`tools/call`) com header `X-Payment-Signature` ou `Payment`
- **WHEN** o servidor processa a requisição
- **THEN** `OPTIONS /mcp` retorna HTTP 204 expondo `X-Payment-Signature`, `Payment`, `Mcp-Session-Id` e `MCP-Protocol-Version`, e `tools/call` reconhece a credencial enviada nesses aliases

### Requirement: Auto-Trial Diário (`mcp_sandbox`) e Conversão `MCPTRY50` em Inglês no `/mcp`
No servidor hospedado `public_html/mcp.php`, a primeira chamada diária por IP a uma ferramenta paga de dados (exceto `grid402_pass`) sem pagamento MUST receber 1 auto-trial gratuito (`payment_source = 'mcp_sandbox'`) sob `flock(LOCK_EX)`; chamadas subsequentes sem prova MUST retornar erro em inglês promovendo `MCPTRY50` (`/pass?promo=MCPTRY50`), `/pass` e RapidAPI USD.

#### Scenario: Primeira chamada paga sem credencial no /mcp recebe 1 auto-trial gratuito
- **GIVEN** um IP novo que ainda não usou o auto-trial diário do `/mcp`
- **WHEN** envia `POST /mcp` (`tools/call`) para `grid402_forex` sem cabeçalho de pagamento
- **THEN** o servidor retorna HTTP 200 com os dados assinados de `forex` marcados com `sandbox: true`, aviso de auto-trial apontando para `MCPTRY50` e registro de telemetria `mcp_sandbox`

#### Scenario: Segunda chamada sem credencial no mesmo dia promove MCPTRY50 em inglês
- **GIVEN** um IP que já consumiu sua 1 chamada diária de auto-trial no `/mcp`
- **WHEN** envia nova chamada `POST /mcp` (`tools/call`) para `grid402_forex` sem pagamento
- **THEN** o servidor retorna `isError: true` em inglês contendo `MCPTRY50`, `https://grid402.online/pass?promo=MCPTRY50`, link RapidAPI USD e `_meta["x402/error"]` sem `solana` quando a flag estiver desligada

#### Scenario: Auto-trial nunca libera emissão de Session Pass (`grid402_pass`)
- **GIVEN** um IP novo sem auto-trial consumido
- **WHEN** invoca `grid402_pass` sem pagamento real
- **THEN** o servidor SHALL NOT conceder auto-trial e retorna erro de pagamento obrigatório

### Requirement: Ferramentas MCP da Fase 2 (token-safety, prediction-markets e batch — 30 tools v2.1.0)
Os servidores MCP (`mcp/index.mjs`, `mcp/tools.mjs` e `public_html/mcp.php`) SHALL expor na versão `2.1.0` exatamente **30 ferramentas** sincronizadas (`grid402_summary`, os 28 serviços de dados/utilidades incluindo `grid402_token_safety`, `grid402_prediction_markets` e `grid402_batch`, mais `grid402_pass_balance` — contabilizando as 27 ferramentas anteriores + 3 novas ferramentas da Fase 2), preservando `_meta` e `_oracle_proof` e auto-liquidação x402/Session Pass.

#### Scenario: Handshake e listagem de exatamente 30 tools sincronizadas
- **GIVEN** o servidor MCP `grid402-mcp` (stdio e HTTP `/mcp`) atualizado para a versão `2.1.0`
- **WHEN** um cliente envia `initialize` e `tools/list`
- **THEN** o servidor SHALL retornar `version = "2.1.0"` e exatamente `30` ferramentas incluindo `grid402_token_safety`, `grid402_prediction_markets` e `grid402_batch` com schemas JSON válidos.

#### Scenario: Invocação das novas ferramentas MCP em modo sandbox ou pago preserva _oracle_proof
- **GIVEN** um cliente MCP invocando `grid402_token_safety`, `grid402_prediction_markets` ou `grid402_batch`
- **WHEN** a ferramenta executa a chamada contra o gateway Grid402 (via HTTP GET ou `POST /api/v1/batch`)
- **THEN** o servidor MCP SHALL retornar o payload estruturado preservando `_meta` e `_oracle_proof`, ou desafio `402` formatado caso não haja meio de pagamento configurado.

### Requirement: Ferramentas MCP da Onda 3A (`sec-company`, `vuln-audit` e `chain-telemetry` — 33 tools v2.2.0)
Os servidores MCP (`mcp/index.mjs`, `mcp/tools.mjs` e `public_html/mcp.php`) SHALL expor na versão `2.2.0` exatamente **33 ferramentas** sincronizadas (`grid402_summary`, os 31 serviços do catálogo incluindo `grid402_sec_company`, `grid402_vuln_audit` e `grid402_chain_telemetry`, mais `grid402_pass_balance` — mantendo paridade nos 30 tools anteriores + 3 novos da Onda 3A), preservando `_meta` e `_oracle_proof` e auto-liquidação x402/Session Pass.

#### Scenario: Handshake e listagem de exatamente 33 tools sincronizadas na versão 2.2.0
- **GIVEN** o servidor MCP `grid402-mcp` (stdio em `mcp/index.mjs` e HTTP em `/mcp`) atualizado para `2.2.0`
- **WHEN** um cliente envia `initialize` e `tools/list`
- **THEN** o servidor SHALL retornar `version = "2.2.0"` e exatamente `33` ferramentas incluindo `grid402_sec_company`, `grid402_vuln_audit` e `grid402_chain_telemetry` com schemas JSON válidos.

#### Scenario: Invocação das novas ferramentas MCP preserva _meta e _oracle_proof ou formata 402
- **GIVEN** um cliente MCP invocando `grid402_sec_company`, `grid402_vuln_audit` ou `grid402_chain_telemetry`
- **WHEN** a ferramenta consulta o gateway Grid402 (em modo sandbox/pago ou sem credencial)
- **THEN** o servidor MCP SHALL retornar o payload JSON preservando `_meta` e `_oracle_proof` em caso de HTTP `200`, ou desafio `402` formatado caso não haja meio de pagamento configurado.

### Requirement: MCP tool execution shall respect sandbox mode and schema boundary
O servidor MCP SHALL validar argumentos estritamente contra o esquema de entrada e SHALL bloquear auto-liquidação on-chain com fundos reais quando o modo sandbox estiver ativado.

#### Scenario: Chamada de ferramenta com parametros nao declarados e sandbox ativo
- **WHEN** uma ferramenta MCP é invocada com argumentos extras ou `GRID402_SANDBOX=true`
- **THEN** o servidor ignora propriedades não declaradas e não dispara liquidação em mainnet

### Requirement: Aviso de Saldo Baixo no MCP
O servidor MCP (`mcp/tools.mjs` e `public_html/mcp.php`) MUST anexar um aviso legível de saldo baixo com créditos restantes e link de recarga (`https://grid402.online/pass`) sempre que uma chamada paga via Session Pass retornar saldo baixo (`X-Pass-Low-Balance: true`), preservando integralmente o resultado original da ferramenta.

#### Scenario: Tool MCP recebe header X-Pass-Low-Balance true
- GIVEN uma chamada a uma tool paga no MCP (`mcp/tools.mjs` ou `public_html/mcp.php`) autenticada com Session Pass
- WHEN a resposta da API indica `X-Pass-Low-Balance: true` com `X-Pass-Remaining: 4`
- THEN o retorno da tool MCP MUST preservar o JSON/conteúdo original da consulta
- AND MUST incluir aviso informando os 4 créditos restantes e a URL `https://grid402.online/pass` para recarga

### Requirement: Ferramenta MCP `grid402_abn` e Descrição Atualizada de `grid402_ofac`
O servidor MCP remoto (`public_html/mcp.php`) e o pacote npm `mcp/` SHALL expor a ferramenta read-only `grid402_abn` (`0.0100 USDC` / 2 créditos, aceitando `abn` ou `acn` e `payment_tx_hash` opcional) elevando o total para `34` ferramentas, e SHALL atualizar a descrição de `grid402_ofac` para informar a inclusão da lista australiana **DFAT Consolidated List (entities only)**.

#### Scenario: Listagem tools/list no MCP inclui grid402_abn e menciona DFAT em grid402_ofac
- **GIVEN** um cliente MCP conectado via HTTP (`/mcp`) ou stdio (`mcp/index.mjs`)
- **WHEN** solicita `tools/list`
- **THEN** a lista SHALL conter exatamente `34` ferramentas incluindo `grid402_abn` com parâmetros `abn` e `acn`, e a descrição de `grid402_ofac` SHALL mencionar `Australia DFAT Consolidated List`.

#### Scenario: Invocação paga de grid402_abn via MCP retorna payload ASIC verificado
- **GIVEN** uma chamada `tools/call` para `grid402_abn` com `{"abn":"53004085616"}` e Session Pass ou pagamento x402 válido
- **WHEN** o servidor MCP processa a chamada
- **THEN** SHALL retornar os dados corporativos normalizados da ASIC com `dataset_as_of`, `_meta` e `_oracle_proof`.

### Requirement: CHECKOUT_OPTIONS no MCP Destacando Cartão USD Nativo em /pass
O servidor MCP (`mcp/tools.mjs`) MUST expor em `CHECKOUT_OPTIONS` o checkout cartão USD nativo direto em `https://grid402.online/pass` (`$5`, `$15/mo`, `$49/mo`) ao lado das opções Pix BRL e `MCPTRY50`.

#### Scenario: Desafio 402 no MCP inclui opção nativa de cartão USD em /pass
- GIVEN o catálogo `CHECKOUT_OPTIONS` em `mcp/tools.mjs`
- WHEN uma tool retorna instruções de recarga/checkout após `HTTP 402`
- THEN as opções MUST incluir o checkout cartão USD nativo (`$5` / `$15` / `$49` em `https://grid402.online/pass`)

### Requirement: Ferramentas MCP BCB SGS, Inflação BR e Macro BR (37 tools)
O servidor MCP do Grid402 (HTTP Streamable em `/mcp` e pacote stdio `grid402-mcp`) SHALL expor as ferramentas `grid402_bcb_sgs`, `grid402_inflation_br` e `grid402_macro_br` com paridade completa de schemas e metadados, elevando o total de 34 para 37 ferramentas registradas.

#### Scenario: Listagem de ferramentas MCP sincronizada (37 tools)
- **WHEN** um cliente MCP solicita `tools/list` no servidor stdio, em `/mcp` ou nos manifestos `.well-known/mcp*.json`
- **THEN** a lista retorna exatamente 37 ferramentas incluindo `grid402_bcb_sgs`, `grid402_inflation_br` e `grid402_macro_br`

#### Scenario: Chamada da ferramenta grid402_bcb_sgs com parâmetros opcionais
- **WHEN** um agente invoca `grid402_bcb_sgs` com `series` obrigatório e `last` ou `start`/`end` opcionais
- **THEN** o cliente MCP encaminha os parâmetros para `/api/v1/bcb-sgs` preservando pagamento x402/Session Pass e retornando o payload assinado

### Requirement: Ferramenta MCP `grid402_x402_guard` com paridade total
O servidor MCP (`mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs` e `public_html/mcp.php`) SHALL expor a ferramenta `grid402_x402_guard` mapeada para `POST /api/v1/x402-guard`, mantendo paridade exata entre Node MCP e endpoint PHP MCP (incrementando o total atual de 37 para 38 ferramentas).

#### Scenario: Listagem e execução de `grid402_x402_guard`
- **GIVEN** o servidor MCP inicializado
- **WHEN** um cliente MCP envia `tools/list` e invoca `grid402_x402_guard` com um desafio x402 v2
- **THEN** a ferramenta `grid402_x402_guard` SHALL estar registrada com schema validado em `mcp/tools.mjs`, `mcp/index.mjs` e `public_html/mcp.php` e retornar o relatório assinado do endpoint (ou desafio 402 estruturado sem chave configurada).
