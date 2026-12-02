# PRD: Adequação Jurídica, Privacidade (LGPD/GDPR/ePrivacy), Integridade de Dados e Governança — Grid402

**Status:** Em revisão  
**Data:** 2026-12-01  
**Autor:** Thiago Campos + Agente  

---

## 1. Contexto e problema

A auditoria jurídico-técnica completa realizada no repositório **Grid402** (`public_html/`, `scripts/`, `docs/`, `tests/`) invalidou a premissa original de que o sistema seria *"estritamente Zero-PII"* e operaria *"apenas com dados públicos e livres juridicamente"*. Foram identificadas **contradições objetivas** entre o discurso público da plataforma (`/trust`, `/privacy`, `/terms`, `README.pt-BR.md` e o cabeçalho HTTP `X-Data-Protection-Policy`) e o comportamento real do código em produção, gerando exposição simultânea perante **LGPD (Lei nº 13.709/2018)**, **GDPR (Regulamento UE 2016/679)**, **Diretiva ePrivacy (2002/58/CE)**, **CDC (Lei nº 8.078/1990)**, **Decreto nº 7.962/2013**, **Marco Civil da Internet (Lei nº 12.965/2014)**, **Propriedade Intelectual / Licenciamento de Fontes**, **EU AI Act (Regulamento UE 2024/1689)** e **Segurança da Informação**.

Os principais achados comprovados no código atual são:

1. **Inconsistências críticas no fluxo KYB, CGU, Simples e PDF (`compliance.php`, `cnpj.php`, `dossier.php`, `dossier_pdf.php`, `README.pt-BR.md`):**
   - `public_html/services/compliance.php:93` consulta apenas `/api-de-dados/ceis` sem o cabeçalho obrigatório `chave-api-dados` e nunca consulta `/cnep`, mas declara `'cadastros_consultados' => ['CEIS', 'CNEP']` na linha 139.
   - `public_html/services/dossier_pdf.php:643` imprime nos PDFs pagos `'Bases Auditadas: CGU CEIS, CGU CNEP e Acordos de Leniencia'`, apesar de nenhum Acordo de Leniência ser consultado.
   - `public_html/services/compliance.php:267` e `public_html/services/dossier.php:155-190` ignoram falhas HTTP `503` da CGU e emitem `has_sanctions: false`, `score: 100` e `verdict.status: "APPROVED"`, violando a garantia *fail-closed* e induzindo decisões comerciais erradas (art. 37 CDC / art. 186 CC).
   - `public_html/services/compliance.php:207` lê `$cnpjData['raw_data']` (chave inexistente no retorno de `cnpj.php`), fazendo `/api/v1/simples` e `/api/v1/dossier` retornarem sempre `optante_simples: false` e `optante_simei: false`; e a linha 296 lê `$cnpjData['data_inicio_atividade']` em vez de `data_abertura`.
   - `public_html/services/compliance.php:64-90` aplica mocks fictícios de fraude/corrupção (`11111111000191` e `22222222000191`) mesmo em ambiente de produção.
   - `README.pt-BR.md:129` ainda promete quadro societário (QSA) em `/dossie-kyb`, embora o código remova QSA intencionalmente.
2. **Dados sintéticos hardcoded assinados criptograficamente com `_oracle_proof`:**
   - `crypto.php:60-63` (BTC `68500.0`, ETH `3250.0`, SOL `185.0`), `forex.php:118-122` (USD `5.4210`, EUR `5.8920`, GBP `7.0250`), `asn.php:67-72` (Cloudflare `AS13335`, São Paulo), `indicators.php:33-37` (Selic `13.75`, IPCA `4.58`) e `global_markets.php:194-216` retornam números fictícios estáticos com `status: "UP"` e timestamp atual quando upstreams falham, contrariando a garantia de zero geração sintética em `/trust`.
3. **Contradições à alegação "Zero-PII / Exclusivo para Pessoas Jurídicas":**
   - `public_html/growth.php:472-501` e `growth_program.php:193-203` armazenam `name` e `email` em texto claro em `growth.json` sem aviso de privacidade, consentimento ou mecanismo de exclusão (DSAR).
   - `mp_subscriptions.php` e `mercadopago.php` coletam e-mail do pagador, transmitem ao Mercado Pago e gravam `payer_email_hash` (dado pseudonimizado — LGPD Art. 12 § 2º / GDPR Art. 4(5)) e `payer_email_masked`.
   - `sanctions_index.php:567,673-795` indexa e persiste milhares de registros `<INDIVIDUAL>` (pessoas naturais sancionadas — exposição a GDPR Art. 10 / LGPD Art. 7º §§ 3º-4º) e usa matching por `str_contains` a partir de 5 caracteres (`linha 341`) gerando `compliance_decision: BLOCK_TRANSACTION` (`ofac.php:288`).
   - `cnpj.php:168,178-187` expõe razão social com possível CPF legado de 11 dígitos e endereço residencial completo para MEI / Empresário Individual (`natureza_juridica` `213-5`).
   - `geoip.php:450,475` e `asn.php:40` enviam IPs de clientes para `ipwho.is` e `ipapi.co` sem base informada.
   - `seo_head.php:76-83` carrega Umami Cloud sem aviso em `/cookies`/`/privacy`; `dossie_kyb.php:574` envia `{ cnpj }` e `pass.php:720` / `dossie_kyb.php:817` enviam `order_id` ao Umami.
   - Páginas públicas embutem Google Fonts (`fonts.googleapis.com` / `fonts.gstatic.com`), transmitindo IPs de visitantes aos servidores do Google na UE/EUA sem base/consentimento.
   - `payment_dashboard.php:18,119,133`, `pass-queue-helper.php:59` e `GET /api/v1/email-verify?email=...` expõem tokens secretos (`pass_g402_...`) e e-mails na URL (vazando para access logs, Referer, histórico do navegador e analytics).
   - `logger.php:285-305` rota logs apenas por tamanho (10 MB, 1 arquivo), sem implementar a retenção temporal real de 180 dias prometida em `/privacy` (Marco Civil Art. 15).
   - `backup_offsite_clients.php` envia arquivos com PII (`growth.json`, `mp_subscriptions.json`, `mp_orders.json`, `pass_reengagement_queue.json`) ao Telegram (sem rotação) e ao GitHub privado (onde `DELETE` preserva blobs no histórico Git), inviabilizando o direito ao apagamento.
   - `config.php:163-183` usa permissões `0775`/`0664` e `config.php:603` define `GRID402_SSL_VERIFY = false` por padrão.
4. **Proveniência, licenciamento, feriados e linguagem jurídica:**
   - `config.php:740,751,784` diverge dos upstreams reais (`forex` declara BCB Olinda mas usa AwesomeAPI/open.er-api; `crypto` declara Coinbase/CoinGecko mas usa Binance; `asn` declara RIPE Stat mas usa `ipapi.co`).
   - Serviços privados (`token-safety`, `prediction-markets`, `crypto`, `chain-telemetry`, `cep`) são rotulados genericamente sob discurso de "domínio público". Faltam atribuições obrigatórias (`OSV.dev CC-BY 4.0`, `UK OFSI OGL v3.0`, não endosso do `ECB`) e avisos de não afiliação (`ANBIMA`, `Febraban`, `B3`, `NYSE`, `LSE`, `Receita Federal`).
   - `holidays.php:91` e `global_markets.php:126` aplicam o feriado nacional da Consciência Negra (Lei nº 14.759/2023) a anos anteriores a 2024.
   - `notarize.php` não adverte que o carimbo ECDSA é evidência técnica privada (não equivale a tabelião, ACT ICP-Brasil ou eIDAS QTS).
   - `dossier.php` e UI comercializam o motor determinístico como "Veredito IA" e recomendações imperativas de contratação, aumentando risco desnecessário sob EU AI Act e LGPD Art. 20 / GDPR Art. 22.
5. **Comércio eletrônico, textos legais e governança:**
   - Ausência de identificação legal completa do fornecedor (Razão Social, CNPJ, endereço completo, nome do DPO) exigida pelo Decreto nº 7.962/2013 e Art. 41 da LGPD.
   - `/terms` desatualizado ("22 endpoints", só Base USDC, sem Pix/Cartão/Assinatura, sem licença MIT explícita dos SDKs no JSON e declarando pagamentos não reembolsáveis em violação ao Art. 49 do CDC e Art. 16(m) da Diretiva UE 2011/83).
   - Ausência de aceite clickwrap nos checkouts, dependência exclusiva do `pass_token` para cancelamento de assinatura e falta de páginas `/cookies`, `/dpa` e de governança interna (`ROPA`, `RIPD/DPIA`, `LIA`, `PRSI`, `DSAR`, adequação do `docs/revenue/b2b-outbound-playbook.md`).

---

## 2. Objetivos

1. **Garantir veracidade técnica e zero dados sintéticos (100%):** corrigir consultas reais da CGU (CEIS + CNEP com chave API), Simples/MEI e `data_abertura`, aplicar comportamento *fail-closed* (`HTTP 503`) em `compliance`/`dossier` e remover 100% dos valores sintéticos hardcoded em `forex`, `crypto`, `asn`, `indicators` e `global_markets`.
2. **Alinhar upstreams e licenciamento com transparência (100%):** migrar `forex`, `indicators` e `asn` para fontes oficiais abertas (**BCB Olinda PTAX**, **BCB SGS** e **RIPE Stat / RIR RDAP**), classificar serviços restantes como `third_party_api`, incluir todas as atribuições legais obrigatórias (`OSV.dev CC-BY 4.0`, `UK OFSI OGL v3.0`, `ECB`) e corrigir o marco temporal de feriados e disclaimers não notariais.
3. **Adequar arquitetura técnica à LGPD, GDPR e ePrivacy:** restringir índice de sanções a Pessoas Jurídicas e carteiras cripto (sem `<INDIVIDUAL>` em disco), minimizar MEI `213-5`, remover Google Fonts, desativar GeoIP externo por padrão, limpar PII/identificadores do Umami e de URLs (`POST /api/v1/email-verify` e `/payment-dashboard`), adicionar consentimento + DSAR no `/growth`, implementar expurgo temporal de **180 dias** em `logger.php`, segregar PII dos backups Telegram/GitHub e endurecer permissões (`0700`/`0600`) + `GRID402_SSL_VERIFY=true`.
4. **Adequar comércio eletrônico, identificação legal e documentação pública:** parametrizar Razão Social/CNPJ/endereço/DPO/CGU via `.env`, implementar clickwrap e regras CDC Art. 49 / Diretiva UE 2011/83/UE + cancelamento alternativo de assinatura, reescrever `/terms` e `/privacy`, publicar `/cookies` e `/dpa` bilíngues (PT-BR e EN), sincronizar `/trust`, `X-Data-Protection-Policy` e `README.pt-BR.md`.
5. **Entregar pacote completo de governança interna e cobertura automatizada:** criar os 8 documentos operacionais em `docs/legal/`, adequar `docs/revenue/b2b-outbound-playbook.md` e validar todos os requisitos em bateria automatizada PHP/JS + `openspec validate --strict`.

---

## 3. Não objetivos (fora do escopo)

Explicitamente **NÃO** fazem parte desta entrega:
- Preencher em arquivo versionado dados reais privados do operador (Razão Social, CNPJ, endereço físico, DPO, chave da CGU) — estes serão lidos dinamicamente de variáveis `.env`.
- Substituir revisão jurídica final por advogado ou parecer contábil/tributário (para NFS-e, IN RFB 1.888/DeCripto, VAT/B2C internacional e assinatura de DPAs com suboperadores).
- Alterar preços em USDC ou créditos do catálogo vigente, ou pausar/remover endpoints de terceiros mantidos (`token-safety`, `prediction-markets`, `crypto`, `chain-telemetry`, `cep`).
- Introduzir banco de dados relacional (SQLite/MySQL); toda a arquitetura permanece estritamente **Zero-DB**.

---

## 4. Público-alvo e personas

1. **Agente Autônomo M2M / Integrador B2B (API, MCP, SDKs):** exige respostas auditáveis sem dados fictícios, falhas explícitas (`503` pré-cobrança quando CGU ou upstream crítico falhar), cabeçalhos e metadados de proveniência exatos e `POST /api/v1/email-verify` sem vazamento em query string.
2. **Comprador Humano Web (Brasil e UE — `/pass`, `/dossie-kyb`, `/lote-cnpj`, `/growth`):** necessita de identificação legal clara do fornecedor, termos transparentes de reembolso/arrependimento, aceite explícito por checkbox (clickwrap), mecanismo simples de cancelamento de assinatura e proteção real de dados pessoais sem rastreamento indevido.
3. **Titular de Dados / Auditor de Privacidade / DPO:** precisa verificar coerência absoluta entre código, cabeçalhos HTTP, `/privacy`, `/cookies`, `/dpa`, `/trust` e contar com fluxo concreto de acesso, correção e eliminação de dados (DSAR).
4. **Operador do Grid402 (Thiago Campos):** precisa configurar credenciais legais e chaves em `.env` sem editar múltiplos arquivos, contar com roteiros em `docs/legal/` prontos para auditoria/incidentes e manter `outbound` comercial dentro da LGPD/ePrivacy.

---

## 5. Histórias de usuário

- **HU01:** Como operador do Grid402, quero definir Razão Social, CNPJ/CPF, endereço, nome/e-mail do DPO, suporte e `GRID402_CGU_API_KEY` uma única vez no `.env` para que todo o site, documentos JSON, PDFs e políticas exibam automaticamente minha identificação legal correta.
- **HU02:** Como integrador de KYB consumindo `/api/v1/sanctions`, `/api/v1/compliance` e `/api/v1/dossier`, quero que CEIS e CNEP sejam consultados de fato com chave oficial da CGU e que qualquer indisponibilidade retorne erro `503` pré-cobrança, evitando aprovações falsas por falha silenciosa.
- **HU03:** Como analista fiscal ou comprador do Dossiê 360º, quero ver o enquadramento real do Simples Nacional e MEI e a data correta de abertura no `/api/v1/simples`, `/api/v1/compliance` e `/api/v1/dossier`, além de um PDF que liste exatamente as bases consultadas sem mencionar Acordos de Leniência inexistentes.
- **HU04:** Como microempreendedor individual (MEI) ou titular citado em consulta, quero que consultas a MEI `213-5` não exponham meu CPF legado na razão social nem meu endereço residencial completo (apenas município e UF), e que listas de sanções locais indexem apenas Pessoas Jurídicas e carteiras cripto.
- **HU05:** Como agente financeiro consumindo `/api/v1/forex`, `/api/v1/indicators`, `/api/v1/asn`, `/api/v1/crypto` ou `/api/v1/global-markets`, quero receber dados reais de fontes declaradas com honestidade (`BCB Olinda PTAX`, `BCB SGS`, `RIPE Stat/RDAP`, `Binance`, `ECB`) ou cache real marcado como `stale: true` / erro `503`, jamais números inventados assinados como válidos.
- **HU06:** Como visitante da web (especialmente da UE ou via `/verificador-email-b2b` / `/payment-dashboard`), quero navegar sem requisições ocultas ao Google Fonts ou APIs de GeoIP externas, sem envio de `cnpj` ou `order_id` ao Umami e sem exposição do meu e-mail ou `pass_token` na barra de endereços/access logs.
- **HU07:** Como builder inscrito em `/growth`, quero ler um aviso claro de privacidade, optar explicitamente pelo envio do meu nome e e-mail e ter garantia documentada e executável de exclusão dos meus dados (DSAR) inclusive fora de backups irreversíveis.
- **HU08:** Como cliente pessoa física ou empresa contratando Session Pass ou Assinatura Mensal BRL, quero ler Termos claros, marcar aceite antes de pagar, saber meus direitos de arrependimento em 7 dias (Brasil) ou início imediato (UE) e conseguir cancelar minha assinatura mesmo que perca meu `pass_token`.
- **HU09:** Como auditor ou DPO interno, quero encontrar em `/terms`, `/privacy`, `/cookies`, `/dpa`, `/trust` e `docs/legal/` documentos sincronizados, honestos quanto às bases legais e suboperadores, e alinhados à retenção real de 180 dias em `logger.php`.

---

## 6. Requisitos funcionais

| ID | Requisito | Prioridade |
|----|-----------|------------|
| RF01 | **Parametrização Legal e CGU via `.env`:** adicionar variáveis `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC`, `GRID402_LEGAL_ADDRESS`, `GRID402_DPO_NAME`, `GRID402_DPO_EMAIL`, `GRID402_SUPPORT_EMAIL` e `GRID402_CGU_API_KEY` em `.env.example` e helper `grid402_legal_identity()` em `public_html/config.php`, consumido dinamicamente por páginas HTML legais, `/trust`, endpoints JSON de documentação e rodapé do PDF. | Must |
| RF02 | **CGU CEIS + CNEP reais, Fail-Closed e Mocks isolados:** em `public_html/services/compliance.php`, consultar tanto `/api-de-dados/ceis` quanto `/api-de-dados/cnep` enviando o header `chave-api-dados: <GRID402_CGU_API_KEY>` (com hook transport injetável para testes); exigir chave configurada em produção retornando HTTP `503` (`CGUApiKeyMissing` / `UpstreamUnavailable`) se ausente ou falha em qualquer dos dois cadastros; propagar o erro `503` em `grid402_service_compliance()` e `grid402_service_dossier()` pré-cobrança sem nunca retornar `score: 100` ou `APPROVED`; restringir os CNPJs fictícios `11111111000191`/`22222222000191` exclusivamente a modo sandbox/teste explícito. | Must |
| RF03 | **Correção de Simples Nacional/MEI e `data_abertura`:** preservar `opcao_pelo_simples`, `data_opcao_pelo_simples`, `opcao_pelo_mei` e `data_opcao_pelo_mei` no payload normalizado de `cnpj.php` (com bump de `schema_version: 2` para invalidação limpa de caches antigos), corrigir `grid402_service_simples()` para ler esses campos e corrigir `grid402_service_compliance()` para ler `$cnpjData['data_abertura']`. | Must |
| RF04 | **Minimização LGPD para MEI / Empresário Individual (`213-5`):** quando `natureza_juridica` indicar código `213-5` / `Empresário (Individual)` ou `opcao_pelo_mei === true`, remover padrões de CPF de 11 dígitos da `razao_social` e restringir `endereco` em `cnpj.php` e `dossier.php` apenas a `municipio` e `uf` (ocultando logradouro, número, complemento, bairro e CEP, marcando `endereco_mascarado_lgpd: true`). | Must |
| RF05 | **Índice de Sanções Restrito a PJ + Cripto e Matching Endurecido:** em `sanctions_index.php`, filtrar na ingestão dos 4 feeds (OFAC `DistinctParty`/`sdnEntry`, ONU `INDIVIDUAL` vs `ENTITY`, EU `subjectClassificationCode=person`, UK OFSI `GroupTypeDescription=Individual`) para não persistir nomes/aliases de pessoas naturais em `ent_*.json` (preservando carteiras cripto associadas com rótulo anônimo quando vinculadas a PF); em `grid402_sanctions_lookup_entity()`, exigir correspondência exata ou por limites completos de palavras (`word boundaries` e mínimo de tokens/comprimento seguro) eliminando falso positivo de substring curta (`>= 5` chars); atualizar `ofac.php` para declarar escopo PJ+cripto e atribuição `UK OFSI Open Government Licence v3.0`. | Must |
| RF06 | **Migração para Upstreams Oficiais Abertos:** migrar `forex.php` para **BCB Olinda PTAX** oficial (boletins PTAX para USD, EUR, GBP contra BRL, com AwesomeAPI apenas como fallback secundário opcional caso explicitamente habilitado ou indisponível); migrar `indicators.php` para **BCB SGS** oficial (séries 432 Selic meta, 1178/11 Selic diária, 4389 CDI anual, 433 IPCA mensal / acumulado 12m, com fallback para BrasilAPI); migrar `asn.php` para **RIPE Stat API** / **RIR RDAP** oficial (eliminando `ipapi.co`). | Must |
| RF07 | **Eliminação Total de Dados Sintéticos Hardcoded:** remover todos os números estáticos de fallback em `forex.php`, `indicators.php`, `asn.php`, `crypto.php` e `global_markets.php`. Em indisponibilidade de upstream, utilizar exclusivamente cache real prévio sinalizado com `stale: true` + `stale_warning` (e em `global_markets.php` tentar feed XML oficial do BCE antes de usar cache stale), ou retornar `HTTP 503` pré-cobrança (`UpstreamUnavailable`) sem assinar `_oracle_proof` com valores inventados. | Must |
| RF08 | **Proveniência Honesta, Licenças e Atribuições:** adicionar `source_category` (`official_open_data` vs `third_party_api`) no catálogo de `public_html/config.php` e `_meta`, corrigir `upstream_source` real de cada serviço, substituir alegações falsas de "domínio público" em `crypto`, `token-safety`, `prediction-markets`, `chain-telemetry` e `cep` por classificação honesta de fonte terceira, incluir atribuição `OSV.dev (CC-BY 4.0)` em `vuln_audit.php`, nota de não endosso do `ECB` em `global_markets.php` e aviso de não afiliação a `ANBIMA`, `Febraban`, `B3`, `NYSE`, `LSE` e `Receita Federal`. | Must |
| RF09 | **Correções Regulatórias Pontuais (`holidays`, `notarize`, `extract`):** em `holidays.php` e `global_markets.php`, emitir `20 de novembro` (Consciência Negra) apenas quando `$year >= 2024` (Lei nº 14.759/2023); em `notarize.php`, incluir campo `legal_disclaimer` explicando que se trata de atestação criptográfica técnica privada sem fé pública notarial, sem credenciamento ICP-Brasil ACT e sem qualificação eIDAS QTS; em `extract.php`, adicionar suporte a blocklist configurável (`GRID402_EXTRACT_BLOCKED_DOMAINS` / arquivo de opt-out em `private_data/`) com resposta `403 DomainOptOut` e divulgação em `/privacy` e `/trust`. | Must |
| RF10 | **Linguagem Determinística e PDF Fidedigno no Dossiê KYB:** substituir o termo comercial "Veredito IA" por **"Classificação Determinística de Regras (Pronta para IA)"** nas descrições de UI, catálogo, `dossier.php`, `dossier_pdf.php` e `i18n.js`; tornar `verdict.summary` estritamente descritivo/informativo (mantendo `verdict.status`: `APPROVED`/`FLAGGED`/`REJECTED` por compatibilidade com integrações + campo `legal_disclaimer` e `classification_engine: "deterministic_rule_based"`); em `dossier_pdf.php`, corrigir linha de bases auditadas para `"Bases Auditadas: Receita Federal (CNPJ/Simples), CGU CEIS e CGU CNEP"` (sem Acordos de Leniência) e imprimir identificação legal do operador via `.env`. | Must |
| RF11 | **Remoção de Google Fonts e Desativação de GeoIP Externo:** remover todas as tags `<link>` para `fonts.googleapis.com` e `fonts.gstatic.com` em `index.php`, `agents.php`, `dossie_kyb.php`, `lote_cnpj.php`, `verificador_email.php`, `calculadora_anbima.php`, `seo_landing.php`, `admin.php` e demais páginas públicas usando pilha de fontes do sistema/CSS local; em `geoip.php`, desativar `ipwho.is`/`ipapi.co` por padrão (`GRID402_ENABLE_EXTERNAL_GEOIP_LOOKUP` desabilitado por padrão, mantendo resolução via headers confiáveis do servidor/CDN). | Must |
| RF12 | **Higiene do Umami Analytics:** remover o envio de `{ cnpj }` em `dossie_kyb.php` e `{ order_id }` em `pass.php` e `dossie_kyb.php` nos disparos `umami.track(...)`, mantendo apenas eventos agregados sem identificadores de requisição ou transações e documentando o comportamento cookieless do Umami em `/privacy` e `/cookies`. | Must |
| RF13 | **Mitigação de Vazamentos de PII/Tokens em URL:** implementar suporte a `POST /api/v1/email-verify` com corpo JSON `{"email": "..."}` como método principal na documentação, UI e MCP/SDKs (mantendo `GET ?email=` como legado emitindo cabeçalhos `Deprecation: true` e `X-Privacy-Notice`); migrar os fluxos internos e UI de `/payment-dashboard` e `pass-queue-helper.php` para leitura via cookie `g402_pass_token` / submissão `POST`, redirecionando via `302` para URL limpa (`/payment-dashboard` sem `?token=`) após definir o cookie seguro caso acessado via `GET ?token=` legado. | Must |
| RF14 | **Consentimento Explícito e Fluxo DSAR em `/growth`:** adicionar checkbox obrigatório de consentimento em `growth_program.php` e validar `privacy_consent === true` no backend `growth.php`, gravando `consent_version`, `consent_at` e `privacy_policy_url` junto ao registro; implementar remoção/anonimização completa de titular (`grid402_growth_delete_builder_pii()`) acessível por rotina CLI/admin autenticada para atendimento de DSAR em até 15 dias (LGPD) / 30 dias (GDPR). | Must |
| RF15 | **Retenção Temporal de 180 Dias e Expurgo Automático em `logger.php`:** complementar a rotação por tamanho (`10 MB`) gravando arquivos rotacionados datados (`requests_YYYY-MM.jsonl` ou sufixos com timestamp) e implementar `grid402_purge_expired_logs(180)` em `logger.php` (chamado pelo cron de manutenção/backup) removendo linhas/arquivos com mais de **180 dias** (Marco Civil Art. 15) e eliminando retenção indefinida em `.1`. | Must |
| RF16 | **Segregação de PII nos Backups Off-Site:** ajustar `backup_manager.php` e `backup_offsite_clients.php` para gerar pacote completo (incluindo `growth.json`, `mp_subscriptions.json`, `mp_orders.json`, `pass_reengagement_queue.json`) para armazenamento **Local** e **Google Cloud Storage (GCS com rotação GFS)**, e gerar pacote estritamente **Zero-PII** (excluindo esses arquivos com PII) para destinos de retenção imutável/histórica (**Telegram** e **GitHub**), registrando `pii_segregated: true` no status. | Must |
| RF17 | **Hardening de Armazenamento e TLS em `config.php`:** ajustar criação e escrita em `GRID402_PRIVATE_DIR` e `grid402_atomic_write()` para permissões `0700` (diretórios) e `0600` (arquivos); alterar o default de `GRID402_SSL_VERIFY` de `'false'` para `'true'` (desativação apenas por opt-in explícito para depuração local controlada). | Must |
| RF18 | **Comércio Eletrônico (CDC Art. 49 / Decreto 7.962 / UE CRD) e Cancelamento Alternativo:** adicionar checkboxes clickwrap obrigatórios nos checkouts (`/pass`, `/dossie-kyb`, `/lote-cnpj`) vinculando Termos, Privacidade, ciência do direito de arrependimento de 7 dias no Brasil (estorno integral se sem consumo ou proporcional ao saldo não consumido) e solicitação expressa de início imediato para residentes da UE (Diretiva 2011/83/UE Art. 16(m)); em `mp_subscriptions.php`, adicionar cancelamento alternativo por verificação de `subscription_id` + `email` correspondente ao `payer_email_hash` (ou suporte autenticado) além do fluxo por `pass_token`. | Must |
| RF19 | **Páginas Legais Públicas Bilíngues, Header Honesto e `README.pt-BR.md`:** reescrever integralmente `/terms` e `/privacy`, criar `/cookies` e `/dpa` (renderização HTML SSR + resposta JSON estruturada + rotas em `.htaccess`, `router.php`, `tests/router.php` e `sitemap.xml`), sincronizar todas as chaves PT-BR/EN em `public_html/assets/js/i18n.js` e `/trust`, atualizar `X-Data-Protection-Policy` em `index.php` para declaração precisa (sem alegação falsa de "Zero-PII global") e remover a menção falsa a QSA em `README.pt-BR.md`. | Must |
| RF20 | **Governança Interna em `docs/legal/` e Adequação Outbound B2B:** criar em `docs/legal/` os 8 documentos operacionais (`ROPA.md`, `RIPD_DPIA.md`, `LIA.md`, `PRSI_INCIDENT_RESPONSE.md`, `DPA_TEMPLATE.md`, `DSAR_PROCEDURE.md`, `UPSTREAM_LICENSES_MATRIX.md`, `TAX_CRYPTO_CHECKLIST.md`) em PT-BR e revisar `docs/revenue/b2b-outbound-playbook.md` adicionando base legal de legítimo interesse (LIA), cabeçalho e link obrigatório de opt-out, proibição de envio automatizado não solicitado no WhatsApp/ePrivacy e vedação de coleta abusiva sem base legal. | Must |
| RF21 | **Suíte de Testes e Validação OpenSpec:** implementar bateria abrangente `tests/test_legal_lgpd_gdpr_compliance.php` cobrindo os cenários `RF01`–`RF19`, atualizar de forma controlada os testes legados que dependiam de mocks em produção ou strings antigas (ex.: `test_compliance.php`, `test_dossier.php`, `test_phase1_liquidity_and_legal_hardening.php`, `test_backup_manager.php`), assegurar zero ocorrências de `&` literal nos manifestos monitorados e validar `openspec validate --all --strict`. | Must |

---

## 7. Requisitos não funcionais

- **Segurança e Privacidade:**
  - Nenhum segredo (`GRID402_CGU_API_KEY`, segredos HMAC, credenciais GCS/MP/CDP) pode ser gravado em logs, backups em texto claro ou respostas HTTP.
  - Permissões de diretório privado e arquivos JSON/JSONL restritas a `0700` / `0600`.
  - Verificação TLS (`CURLOPT_SSL_VERIFYPEER = true`, `CURLOPT_SSL_VERIFYHOST = 2`) ativa por padrão em todas as chamadas HTTPS.
  - Zero PII persistida em logs de auditoria (`requests.jsonl` usa apenas HMAC de IP truncado com expurgo <= 180 dias).
- **Compatibilidade e Zero-DB:**
  - PHP 8.1+ (Windows CLI + Hostinger LiteSpeed) sem exigir `sqlite3`, `pdo_sqlite` ou `mbstring`.
  - Manutenção estrita do padrão Zero-DB com `fopen(..., 'c+')` + `flock(LOCK_EX)` e escrita atômica.
  - Preservação de assinaturas `_oracle_proof` via `grid402_sign_data()` para todas as respostas válidas e zero assinatura de dados sintéticos.
- **Performance:**
  - Migrações para BCB Olinda PTAX, BCB SGS e RIPE Stat/RDAP protegidas com timeout de conexão `<= 2s`, timeout total `<= 4s` e cache Zero-DB respeitando os TTLs configurados.
  - Limpeza e validação do índice de sanções apenas com entidades jurídicas mantendo busca em shards `<= 30 ms`.
- **Acessibilidade, SEO e Higiene de Textos:**
  - Novas rotas legais `/cookies` e `/dpa` com `<html lang>`, um único `<h1>`, contraste acessível, links no rodapé global, `sitemap.xml` atualizado e zero caractere `&` literal nos arquivos monitorados por `test_agent_discovery.php` e `i18n/spec.md`.

---

## 8. Fluxos e UX

### Fluxo 1 — Consulta KYB e Sanções CGU Fail-Closed (`/api/v1/sanctions`, `/compliance`, `/dossier`, `/dossier/pdf`)
1. Cliente envia CNPJ válido.
2. `cnpj.php` consulta cadastro (Receita/BrasilAPI/MinhaReceita); se `natureza_juridica` for `213-5` ou `opcao_pelo_mei === true`, remove possível CPF legado de 11 dígitos da `razao_social`, mascara endereço para `municipio`/`uf` e marca `endereco_mascarado_lgpd: true`, preservando os flags de Simples/MEI para `compliance.php`.
3. `compliance.php` verifica `GRID402_CGU_API_KEY`:
   - Se modo sandbox e CNPJ fictício (`11111111000191` / `22222222000191`), usa cenário de demonstração rotulado como sandbox.
   - Em produção, se chave ausente ou se `/ceis` ou `/cnep` falhar → retorna `HTTP 503` pré-cobrança (`CGUApiKeyMissing` ou `UpstreamUnavailable`).
4. `dossier.php` consolida dados sem aprovar se CGU falhar, aplica rótulo `"Classificação Determinística de Regras (Pronta para IA)"` + `legal_disclaimer` e assina `_oracle_proof`.
5. `dossier_pdf.php` imprime bases reais `"Receita Federal (CNPJ/Simples), CGU CEIS e CGU CNEP"` e rodapé legal dinâmico lido de `grid402_legal_identity()`.

### Fluxo 2 — Índice de Sanções PJ + Cripto (`sync_sanctions_index.php` e `/api/v1/ofac`)
1. Na ingestão dos 4 feeds (OFAC SDN, ONU, UE FSFi, UK OFSI), o parser descarta entradas individuais (pessoas físicas) da indexação nominal em `ent_*.json`. Se uma entrada individual possuir carteira cripto sancionada no `sdn_advanced.xml`, o endereço cripto permanece indexado com rótulo anonimizado (`"Designated Crypto Address (Individual Redacted per LGPD/GDPR)"`).
2. Na busca nominal em `ofac.php`, `grid402_sanctions_lookup_entity()` rejeita correspondências parciais frouxas por substring curta, aplicando match exato ou por fronteiras completas de palavras/tokens.

### Fluxo 3 — Checkout Transparente, Clickwrap e Cancelamento (`/pass`, `/dossie-kyb`, `/lote-cnpj`)
1. Comprador escolhe plano Pix, Cartão ou Assinatura Mensal.
2. Botão de pagamento permanece bloqueado até o cliente marcar o checkbox obrigatório aceitando `/terms` e `/privacy` (com resumo visível sobre arrependimento de 7 dias no Brasil e ciência de início imediato para residentes na UE).
3. Pagamento ou assinatura é vinculado no backend com timestamp do aceite.
4. Para cancelar assinatura, cliente pode autenticar com `pass_token` **ou** informar `subscription_id` + e-mail de contratação (validado contra `payer_email_hash`) ou solicitar via canal de suporte exibido na página.

### Fluxo 4 — Privacidade Web e Painel do Passe (`/payment-dashboard`, `/verificador-email-b2b`, `/growth`)
1. Páginas carregam sem conexões externas ao Google Fonts; Umami envia apenas métricas de funil agregadas sem `cnpj` nem `order_id`.
2. `/verificador-email-b2b` e integrações enviam `POST /api/v1/email-verify` com JSON no corpo (`GET` legado emite aviso `Deprecation: true`).
3. `/payment-dashboard` lê e envia `g402_pass_token` via `POST`/cookie seguro (`SameSite=Lax; Secure` em HTTPS) e redireciona imediatamente limpando `?token=` da URL caso o usuário acesse um link antigo.
4. `/growth` coleta consentimento explícito em checkbox no formulário e suporta exclusão completa dos dados de builder via DSAR.

---

## 9. Métricas de sucesso

| KPI / Critério | Meta |
|---|---|
| Dados sintéticos hardcoded restantes nos serviços de mercado/rede | **0** ocorrências |
| Consultas CGU cobertas em `/api/v1/sanctions` | **2/2 cadastros reais** (`CEIS` + `CNEP`) com `chave-api-dados` e **100% fail-closed** em falha |
| Registros `<INDIVIDUAL>` persistidos no índice local de sanções (`ent_*.json`) | **0** registros nominais de pessoa natural |
| Vazamentos em query string (`?email=` / `?token=`) nos fluxos internos e UI | **0** links internos emitindo `?token=` e **100%** das chamadas internas de e-mail via `POST` |
| Conexões externas não divulgadas de Google Fonts / GeoIP padrão | **0** requisições |
| Páginas legais públicas bilíngues + documentos internos em `docs/legal/` | **4 páginas públicas** (`/terms`, `/privacy`, `/cookies`, `/dpa`) + `/trust` sincronizado + **8 documentos internos** |
| Conformidade em testes automatizados e OpenSpec | **100%** das suítes PHP/JS passando + `openspec validate --all --strict` com código de saída `0` |

---

## 10. Riscos, dependências e premissas

| Risco / Dependência | Probabilidade | Impacto | Mitigação |
|---|---|---|---|
| Ausência inicial de `GRID402_CGU_API_KEY` no `.env` de produção após deploy | Alta | Alto | Documentação explícita em `.env.example` e checklist pós-entrega; comportamento *fail-closed* HTTP `503` pré-cobrança garante que nenhum cliente pague por laudo incompleto ou receba falsa aprovação; testes e sandbox continuam funcionais. |
| APIs oficiais do BCB (Olinda PTAX / SGS) ou RIPE Stat apresentarem lentidão ou instabilidade temporária | Média | Médio | Timeouts curtos, cache Zero-DB atômico com fallback para dado real em cache marcado explicitamente como `stale: true`, ou retorno honesto `HTTP 503` pré-cobrança sem inventar cotações. |
| Quebra de testes legados que esperavam mocks `11111111000191` ou ausência de chave CGU em modo produção | Alta | Médio | Atualizar os testes legados explicitamente na tarefa `9.x` do `tasks.md` passando o modo sandbox ou transportes mockados de teste para manter cobertura fidedigna. |
| Quebra de compatibilidade em clientes antigos usando `GET /api/v1/email-verify?email=` ou `/payment-dashboard?token=` | Média | Médio | Preservar retrocompatibilidade segura conforme decidido: `GET` em `email-verify` continua respondendo com header `Deprecation: true` e `/payment-dashboard?token=` seta cookie e redireciona `302` para URL limpa. |
| Conteúdo jurídico requerer validação formal por advogado e contador brasileiros | Alta | Alto | Todo texto público e template em `docs/legal/` inclui aviso expresso para revisão e assinatura jurídica/contábil final antes de registro/uso regulatório definitivo. |

---

## 11. Questões em aberto (ações operacionais pós-implementação)

- [ ] Preencher no `.env` de produção na Hostinger os valores reais de `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC`, `GRID402_LEGAL_ADDRESS`, `GRID402_DPO_NAME`, `GRID402_DPO_EMAIL`, `GRID402_SUPPORT_EMAIL` e cadastrar/inserir a chave gratuita do Portal da Transparência em `GRID402_CGU_API_KEY`.
- [ ] Reexecutar `php scripts/sync_sanctions_index.php` em produção após a atualização para reconstruir os shards `ent_*.json` já filtrados sem registros `<INDIVIDUAL>`.
- [ ] Submeter `/terms`, `/privacy`, `/cookies`, `/dpa` e `docs/legal/` (incluindo avaliação sobre Representante Art. 27 GDPR e emissão de NFS-e / escrituração cripto IN RFB 1.888 / DeCripto) à revisão final de advogado e contador.
- [ ] Firmar/arquivar os DPAs dos suboperadores mantidos (Hostinger, Mercado Pago, Google Cloud, Umami Cloud, Coinbase CDP, PayAI, RapidAPI).
