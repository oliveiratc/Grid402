# Spec Delta

## MODIFIED Requirements

### Requirement: Rastreabilidade via X-Request-Id e Log Estruturado JSONL Zero-PII
O gateway HTTP do Grid402 SHALL emitir o cabeçalho de correlação `X-Request-Id` em todas as respostas da API e gravar eventos estruturados em formato JSON Lines (`private_data/requests.jsonl`) com proteção de concorrência (`flock`), rotação automática ao atingir `10 MB` (gerando arquivo arquivado datado) e expurgo temporal automático após **180 dias** (Marco Civil da Internet Art. 15), sem registrar dados pessoais identificáveis em claro nem segredos.

#### Scenario: Emissao de X-Request-Id e registro JSONL sanitizado
- **GIVEN** uma requisição recebida em `/api/v1/forex` ou `/status` contendo cabeçalho opcional `X-Payment: pass_g402_secret_token_example`
- **WHEN** o gateway conclui o processamento HTTP
- **THEN** a resposta HTTP SHALL incluir o cabeçalho `X-Request-Id`
- **AND** uma nova linha JSONL válida SHALL ser anexada ao arquivo de logs contendo `ts`, `request_id`, `service`, `status`, `latency_ms`, `payment_source` e `ip_hmac`
- **AND** a linha gravada SHALL NOT conter o token `pass_g402_...` completo nem o endereço IP em texto claro.

#### Scenario: Rotacao automatica do arquivo de log ao atingir limite de tamanho
- **GIVEN** um arquivo de log JSONL ativo com tamanho igual ou superior ao limite configurado (padrão `10 MB`)
- **WHEN** um novo evento de requisição é registrado pelo logger
- **THEN** o sistema SHALL rotacionar atomicamente o arquivo atual para arquivo datado e iniciar um novo `requests.jsonl` limpo sem perda do evento corrente.

#### Scenario: Expurgo temporal automático remove registros acima de 180 dias
- **GIVEN** arquivos de log rotacionados e linhas no arquivo ativo com mais de 180 dias
- **WHEN** `grid402_purge_expired_logs(180)` executa
- **THEN** arquivos arquivados e linhas individuais com idade superior a 180 dias SHALL ser eliminados permanentemente mantendo apenas registros recentes (`<= 180 dias`).

### Requirement: Consolidação de Fontes Oficiais e Motor de Veredito para IA (`verdict`)
O sistema MUST consolidar dados da Receita Federal (CNPJ), Simples Nacional/MEI, Sanções CGU reais (CEIS e CNEP) e Compliance Score 360 (propagando erro HTTP `503` pré-cobrança se a CGU falhar), produzindo o bloco `verdict` rotulado como **Classificação Determinística de Regras (Pronta para IA)** com `status` (`APPROVED`, `FLAGGED`, `REJECTED`), `score` (0 a 100), `alerts`, `summary` descritivo não decisório e `legal_disclaimer`.

#### Scenario: Empresa ativa, sem sanções e score >= 70 recebe veredito APPROVED
- GIVEN uma empresa com situação cadastral `ATIVA`, sem registros no CEIS/CNEP e score >= 70
- WHEN o serviço `grid402_service_dossier` consolida o dossiê
- THEN `verdict.status` é `"APPROVED"`, `verdict.risk_level` é `"LOW"`, `verdict.classification_engine` indica regra determinística e `legal_disclaimer` esclarece caráter informativo não decisório.

#### Scenario: Empresa com sanção ativa no CEIS/CNEP ou situação inapta recebe veredito REJECTED
- GIVEN um CNPJ sancionado no CEIS/CNEP (real ou em modo sandbox/teste) ou com situação diferente de `ATIVA`
- WHEN o serviço `grid402_service_dossier` consolida o dossiê
- THEN `verdict.status` é `"REJECTED"`, `verdict.risk_level` é `"HIGH"` e `verdict.alerts` lista explicitamente a restrição encontrada sem linguagem imperativa de aconselhamento jurídico.

#### Scenario: Empresa ativa sem sanções mas com score < 70 ou alerta de atenção recebe veredito FLAGGED
- GIVEN uma empresa `ATIVA` sem sanções na CGU, porém com score inferior a 70 ou alerta cadastral de atenção
- WHEN o serviço `grid402_service_dossier` consolida o dossiê
- THEN `verdict.status` é `"FLAGGED"`, `verdict.risk_level` é `"MEDIUM"` e `verdict.alerts` detalha os pontos para revisão.

#### Scenario: Indisponibilidade da CGU aborta dossiê pré-cobrança com HTTP 503
- GIVEN falha na consulta CGU (`CEIS`/`CNEP`) durante a montagem do dossiê em produção
- WHEN `grid402_service_dossier()` consolida o dossiê
- THEN SHALL retornar erro HTTP `503` pré-cobrança e SHALL NOT emitir `verdict.status: "APPROVED"`.

### Requirement: Garantia de Zero PII e Assinatura Criptográfica ECDSA (`_oracle_proof`)
O sistema MUST excluir qualquer dado pessoal de sócios (sem QSA ou CPF), aplicar minimização de endereço/CPF para MEI (`213-5`) no retorno do Dossiê 360º e assinar toda resposta HTTP 200 válida com `_oracle_proof` (ECDSA secp256k1) e `_meta`.

#### Scenario: Resposta do Dossiê 360º não contém PII e inclui prova criptográfica
- GIVEN uma chamada bem-sucedida a `GET /api/v1/dossier?cnpj=00000000000191` (ou CNPJ MEI `213-5`)
- WHEN a resposta JSON é inspecionada
- THEN não existem chaves `qsa`, `socios` ou `cpf`, eventual CPF na razão social de MEI e endereço completo são omitidos, e os blocos `_oracle_proof` (com `signature`, `data_hash` e `algorithm`) e `_meta` estão presentes.
