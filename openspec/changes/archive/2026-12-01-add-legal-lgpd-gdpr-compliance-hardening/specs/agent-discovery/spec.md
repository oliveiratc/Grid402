# Spec Delta

## MODIFIED Requirements

### Requirement: Transparência Institucional, Governança e Security.txt
O sistema SHALL expor em `/trust` e `/status` a identificação legal completa do operador e DPO (parametrizada via `.env`), matriz honesta de fontes classificando `official_open_data` versus `third_party_api` e respectivos TTLs, SLA (`99.5% target`), status público de frescor/integridade do índice de sanções (escopo PJ e carteiras cripto), política transiente + opt-out do `/api/v1/extract` e links diretos para `/terms`, `/privacy`, `/cookies` e `/dpa`, mantendo `CHANGELOG.md`, `/.well-known/security.txt` e `README.pt-BR.md` livres de promessas inexistentes de QSA.

#### Scenario: Consulta à página /trust para verificação de governança
- **GIVEN** um avaliador técnico acessando `https://grid402.online/trust`
- **WHEN** a página for renderizada
- **THEN** a página SHALL exibir a identificação legal parametrizada do operador e DPO (`grid402_legal_identity()`), matriz de proveniência distinguindo fontes oficiais abertas (`BCB Olinda PTAX`, `BCB SGS`, `RIPE Stat/RDAP`, `Receita Federal`, `CGU CEIS/CNEP`, `GLEIF`, `OFAC/ONU/UE/UK`) de APIs de terceiros (`Binance`, `GoPlus`, `DexScreener`, `Polymarket`, `Kalshi`, `DeFiLlama`, `ViaCEP`), o histórico de uptime de 30 dias, o resumo de Changelog, links para `/cookies` e `/dpa`, e nota de não afiliação e desambiguação de marca.

#### Scenario: Consulta à página /trust e /status exibe sanções e política transiente
- **GIVEN** um avaliador técnico acessando `https://grid402.online/trust` ou `https://grid402.online/status`
- **WHEN** a resposta for gerada
- **THEN** `/trust` SHALL exibir a política transiente sem retenção em disco com suporte a opt-out de domínios e respeito a `robots.txt`/`X-Robots-Tag`/`Content-Signal` do `/api/v1/extract`, bem como a matriz dos 4 blocos de sanções restrita a entidades jurídicas e carteiras cripto
- **AND** `/status` SHALL incluir o bloco público `sanctions_index` indicando disponibilidade e status de frescor sem expor caminhos internos do servidor.

#### Scenario: README.pt-BR.md reflete ausência de QSA no /dossie-kyb
- **GIVEN** a documentação pública em `README.pt-BR.md`
- **WHEN** inspecionada quanto às funcionalidades de `/dossie-kyb` e `/api/v1/dossier`
- **THEN** o texto SHALL descrever dados cadastrais da Pessoa Jurídica (sem QSA / quadro societário de pessoas físicas), Simples/MEI e sanções CGU CEIS/CNEP.
