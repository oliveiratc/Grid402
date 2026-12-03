# legal-compliance-governance Specification

## Purpose
Define os requisitos transversais de governança jurídica, privacidade (LGPD, GDPR e ePrivacy), transparência do operador e segurança operacional em todo o portal, APIs e documentação interna do Grid402.

## Requirements

### Requirement: Parametrização Legal do Operador, DPO e Chave CGU via Variáveis de Ambiente
O sistema SHALL ler a identificação legal do controlador, os contatos de suporte e do Encarregado (DPO) e a chave da CGU a partir de variáveis de ambiente configuradas em `.env` e expô-los por helper central sem hardcode em múltiplas páginas.

#### Scenario: Identidade legal parametrizada reflete em páginas públicas, endpoints JSON e PDFs
- **WHEN** `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC`, `GRID402_LEGAL_ADDRESS`, `GRID402_DPO_NAME`, `GRID402_DPO_EMAIL` e `GRID402_SUPPORT_EMAIL` estão definidas no ambiente
- **THEN** o helper central `grid402_legal_identity()` SHALL retornar todos os campos normalizados
- **AND** `/terms`, `/privacy`, `/cookies`, `/dpa`, `/trust`, as respostas JSON correspondentes e o rodapé do PDF do dossiê SHALL renderizar automaticamente esses dados.

#### Scenario: Variáveis ausentes exibem marcador explícito sem vazar segredos
- **WHEN** alguma variável de identificação legal ainda não está preenchida no `.env`
- **THEN** o helper SHALL fornecer marcador neutro seguro sem quebrar a renderização nem expor `GRID402_CGU_API_KEY` ou outros segredos em respostas públicas ou logs.

### Requirement: Páginas Legais Públicas Bilíngues (/terms, /privacy, /cookies, /dpa) e Cabeçalho Honesto
O gateway SHALL disponibilizar `/terms`, `/privacy`, `/cookies` e `/dpa` em HTML SSR e formato JSON estruturado, sincronizados em PT-BR e EN, emitindo o cabeçalho HTTP `X-Data-Protection-Policy` de forma estritamente condizente com o tratamento real de dados.

#### Scenario: Acesso às páginas legais em HTML e JSON com conteúdo atualizado
- **WHEN** um navegador ou agente consulta `/terms`, `/privacy`, `/cookies` ou `/dpa` (com HTML padrão ou `Accept: application/json`)
- **THEN** o servidor SHALL retornar HTTP 200 descrevendo os 31 endpoints, meios de pagamento (x402 USDC, Pix, Cartão, Assinaturas e RapidAPI), política de reembolso, bases legais, suboperadores, transferências internacionais, armazenamento local (`g402_pass_token` / `localStorage`) e cláusulas de DPA B2B.

#### Scenario: Cabeçalho HTTP X-Data-Protection-Policy não faz alegação falsa de Zero-PII absoluto
- **WHEN** qualquer rota do gateway HTTP responde uma requisição
- **THEN** o cabeçalho `X-Data-Protection-Policy` SHALL declarar arquitetura de minimização de dados e escopo predominante corporativo/técnico, sem afirmar `"Zero-PII"` absoluto onde há tratamento pontual de dados pessoais.

### Requirement: Consentimento Explícito e Fluxo DSAR de Exclusão no Programa de Builders (/growth)
O portal `/growth` SHALL exigir consentimento explícito em checkbox antes de persistir nome e e-mail em `growth.json` e SHALL oferecer mecanismo executável de exclusão ou anonimização de titular (DSAR).

#### Scenario: Cadastro sem consentimento explícito é rejeitado antes de gravar em disco
- **WHEN** uma submissão para registro de builder omite ou envia `privacy_consent` diferente de `true`
- **THEN** o servidor SHALL rejeitar a requisição com HTTP 400 sem gravar nome ou e-mail em `growth.json`.

#### Scenario: Execução de DSAR remove ou anonimiza dados do titular em growth.json
- **WHEN** um pedido de eliminação (DSAR) é processado para um `builder_id` ou `email` cadastrado
- **THEN** a função `grid402_growth_delete_builder_pii()` SHALL remover nome e e-mail em texto claro e registrar a data da anonimização preservando apenas integridade contábil mínima quando aplicável.

### Requirement: Retenção Temporal Real de 180 Dias e Expurgo Automático de Logs (Marco Civil Art. 15)
O logger de requisições SHALL aplicar retenção máxima temporal de 180 dias para registros operacionais com `ip_hmac`, arquivando arquivos rotacionados com data e executando expurgo automático periódico.

#### Scenario: Rotação preserva histórico datado até 180 dias e expurgo remove registros expirados
- **WHEN** um arquivo de log rotaciona ou a rotina `grid402_purge_expired_logs(180)` é executada
- **THEN** os arquivos rotacionados SHALL preservar carimbo temporal e registros/arquivos com idade superior a 180 dias SHALL ser removidos automaticamente do disco.

### Requirement: Privacidade no Frontend sem Google Fonts e GeoIP Externo Desativado por Padrão
As páginas web públicas SHALL eliminar requisições externas para Google Fonts usando fontes do sistema/locais e o módulo GeoIP SHALL resolver país apenas por headers confiáveis do servidor por padrão.

#### Scenario: HTML público renderizado sem conexões para Google Fonts
- **WHEN** qualquer página pública ou administrativa é renderizada pelo servidor
- **THEN** o HTML SHALL NOT conter referências a `fonts.googleapis.com` ou `fonts.gstatic.com`.

#### Scenario: Lookup externo de GeoIP não dispara chamadas de terceiros por padrão
- **WHEN** `GRID402_ENABLE_EXTERNAL_GEOIP_LOOKUP` não está explicitamente definido como `true`
- **THEN** `grid402_geoip_external_lookup()` SHALL retornar `null` sem enviar IPs de clientes para `ipwho.is` ou `ipapi.co`.

### Requirement: Hardening de Permissões Privadas (0700/0600) e Verificação TLS Padrão
O sistema SHALL restringir permissões de criação e escrita no diretório privado para `0700`/`0600` e SHALL manter a verificação de certificados TLS (`GRID402_SSL_VERIFY`) habilitada por padrão.

#### Scenario: Escrita atômica aplica permissões restritas e TLS padrão ativo
- **WHEN** `grid402_atomic_write()` grava arquivo em `GRID402_PRIVATE_DIR` e o módulo de configuração é carregado sem override de ambiente
- **THEN** diretórios privados SHALL usar modo `0700`, arquivos SHALL usar modo `0600` e `GRID402_SSL_VERIFY` SHALL ser `true`.

### Requirement: Pacote de Governança Interna em docs/legal/
O repositório SHALL manter em `docs/legal/` os documentos operacionais em português do Brasil para governança LGPD, GDPR, licenciamento de fontes e obrigações fiscais/cripto para revisão jurídica e contábil.

#### Scenario: Disponibilidade dos 8 documentos de governança em docs/legal/
- **WHEN** o operador ou auditor inspeciona o diretório `docs/legal/`
- **THEN** SHALL existir os arquivos `ROPA.md`, `RIPD_DPIA.md`, `LIA.md`, `PRSI_INCIDENT_RESPONSE.md`, `DPA_TEMPLATE.md`, `DSAR_PROCEDURE.md`, `UPSTREAM_LICENSES_MATRIX.md` e `TAX_CRYPTO_CHECKLIST.md` com aviso de revisão profissional.

### Requirement: Descarte Estrito de CPFs (Zero-PII) e Sincronização Atômica CGU
O indexador `public_html/services/cgu_index.php`, integrado ao `public_html/sync_sanctions.php`, MUST baixar e processar os ZIPs/CSVs diários da CGU (CEIS/CNEP) descartando 100% dos registros de CPF (apenas CNPJs PJ de 14 dígitos são persistidos) e gravando `cgu_ceis_cnep_index.json` atomicamente sem derrubar outros feeds nem apagar índice válido anterior em caso de falha.

#### Scenario: Ingestão de CSVs CEIS/CNEP descarta CPFs e indexa apenas PJs
- GIVEN fixtures ZIP/CSV de CEIS e CNEP contendo mistura de CPFs (11 dígitos) e CNPJs válidos (14 dígitos)
- WHEN `grid402_cgu_sync_index` executa a sincronização
- THEN `cgu_ceis_cnep_index.json` MUST indexar apenas os CNPJs válidos, registrar `skipped_cpf > 0` e MUST NOT conter nenhum CPF em disco

#### Scenario: Falha no download CGU preserva índice anterior e não quebra sync_sanctions.php
- GIVEN um índice CGU válido já salvo em disco e uma falha de rede no download seguinte
- WHEN o sync é executado
- THEN o índice válido anterior MUST permanecer intacto e os feeds internacionais em `sync_sanctions.php` MUST continuar normalmente
