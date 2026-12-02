# Proposal

## Why

A auditoria jurídico-técnica completa realizada no **Grid402** (`openspec/prds/adequacao-juridica-lgpd-gdpr-conformidade.md`) comprovou contradições objetivas entre o discurso público de conformidade ("Zero-PII", "apenas dados públicos e livres juridicamente", consulta real a CEIS/CNEP e zero dados sintéticos) e o comportamento efetivo do código em produção, gerando exposição imediata perante **LGPD**, **GDPR/ePrivacy**, **CDC**, **Decreto nº 7.962/2013**, **Marco Civil da Internet (Art. 15)**, **EU AI Act**, **Propriedade Intelectual** e **Segurança da Informação**. Resolver integralmente essas falhas agora protege a operação contra responsabilidade civil, sanções administrativas e uso indevido de dados pessoais antes de escalar o tráfego comercial.

## What Changes

- **Parametrização Legal e Hardening (`RF01`, `RF17`):** parametrizar Razão Social, CNPJ/CPF, endereço, nome/e-mail do DPO, suporte e `GRID402_CGU_API_KEY` via `.env` com helper `grid402_legal_identity()`; restringir permissões privadas para `0700`/`0600` e ativar `GRID402_SSL_VERIFY = true` por padrão.
- **Integridade CGU CEIS/CNEP, Simples/MEI e Dossiê KYB/PDF (`RF02`, `RF03`, `RF04`, `RF10`):**
  - **BREAKING (comportamento fail-closed em produção):** `/api/v1/sanctions`, `/api/v1/compliance` e `/api/v1/dossier` passam a consultar `/ceis` e `/cnep` com `chave-api-dados` e retornar `HTTP 503` pré-cobrança quando `GRID402_CGU_API_KEY` estiver ausente ou a CGU falhar em produção, isolando CNPJs fictícios (`11111111000191`, `22222222000191`) somente para sandbox/teste.
  - Corrigir preservação e leitura dos campos do Simples/MEI (`opcao_pelo_simples`, `opcao_pelo_mei`) em `cnpj.php`/`compliance.php` (com bump `schema_version: 2` no cache) e leitura correta de `data_abertura`.
  - Minimizar dados de MEI / Empresário Individual (`213-5`) removendo CPF legado de 11 dígitos da `razao_social` e restringindo `endereco` a município/UF em `cnpj.php` e `dossier.php`.
  - Substituir o rótulo "Veredito IA" por "Classificação Determinística de Regras (Pronta para IA)" com resumo informativo e `legal_disclaimer`, e corrigir o rodapé do PDF para refletir apenas "CGU CEIS e CNEP" (sem Acordos de Leniência inexistentes) e a identificação legal do operador.
- **Sanções Internacionais PJ + Cripto (`RF05`):** filtrar entradas `<INDIVIDUAL>` / pessoas naturais na ingestão dos 4 feeds em `sanctions_index.php` (preservando endereços cripto vinculados com rótulo anônimo) e endurecer o matching nominal em `grid402_sanctions_lookup_entity()` contra falsos positivos por substring curta.
- **Migração de Upstreams Oficiais, Zero Dados Sintéticos e Licenciamento (`RF06`, `RF07`, `RF08`, `RF09`):**
  - Migrar `forex.php` para **BCB Olinda PTAX**, `indicators.php` para **BCB SGS** (com fallback BrasilAPI) e `asn.php` para **RIPE Stat / RIR RDAP**.
  - Remover 100% dos valores sintéticos hardcoded em `forex`, `indicators`, `asn`, `crypto` e `global_markets`, usando apenas cache real marcado como `stale: true` (ou feed ECB XML) ou erro `HTTP 503` pré-cobrança.
  - Declarar `source_category` (`official_open_data` vs `third_party_api`), corrigir proveniências e atribuições (`OSV.dev CC-BY 4.0`, `UK OFSI OGL v3.0`, não endosso `ECB`, não afiliação `ANBIMA`/`Febraban`/`B3`/`NYSE`/`LSE`/`Receita Federal`), restringir Consciência Negra a `year >= 2024`, adicionar `legal_disclaimer` não notarial em `notarize.php` e suporte a opt-out/blocklist em `extract.php`.
- **Privacidade Web, Vazamentos em URL, Logs 180d, Growth DSAR e Backups (`RF11`–`RF16`):**
  - Remover Google Fonts; desativar GeoIP externo por padrão (`geoip.php`); remover `{ cnpj }` e `{ order_id }` do Umami Cloud.
  - Adotar `POST` JSON como padrão em `/api/v1/email-verify` (mantendo `GET` legado com `Deprecation: true`) e migrar `/payment-dashboard` + `pass-queue-helper.php` para `POST`/cookie `g402_pass_token` com redirect `302` limpando `?token=` da URL.
  - Exigir consentimento explícito e fluxo DSAR em `/growth`; implementar expurgo automático de logs > 180 dias em `logger.php`; segregar arquivos com PII (`growth.json`, `mp_subscriptions.json`, `mp_orders.json`, `pass_reengagement_queue.json`) dos backups irreversíveis em Telegram e GitHub (mantendo snapshot completo apenas em Local + GCS).
- **Comércio Eletrônico, Páginas Legais Públicas e Governança Interna (`RF18`–`RF21`):**
  - Adicionar checkboxes clickwrap obrigatórios nos checkouts (`/pass`, `/dossie-kyb`, `/lote-cnpj`) cobrindo arrependimento 7 dias BR e início imediato UE Art. 16(m), além de cancelamento alternativo de assinatura em `mp_subscriptions.php` sem depender só do `pass_token`.
  - Reescrever `/terms` e `/privacy`, criar `/cookies` e `/dpa` (HTML + JSON + rotas + `sitemap.xml` + `i18n.js` PT-BR/EN), sincronizar `/trust`, tornar honesto `X-Data-Protection-Policy` em `index.php` e corrigir a menção falsa a QSA em `README.pt-BR.md`.
  - Criar pacote de governança em `docs/legal/` (8 documentos) e adequar `docs/revenue/b2b-outbound-playbook.md`, além de bateria completa de testes e validação OpenSpec.

## Capabilities

### New Capabilities
- `legal-compliance-governance`: parametrização legal do operador e DPO via `.env`, páginas legais bilíngues (`/terms`, `/privacy`, `/cookies`, `/dpa`) e header honesto, consentimento + DSAR em `/growth`, retenção temporal de 180 dias com expurgo em `logger.php`, remoção de Google Fonts, GeoIP externo desativado por padrão, hardening `0700`/`0600` e `SSL_VERIFY=true`, e documentação interna de governança em `docs/legal/`.

### Modified Capabilities
- `open-data-utilities`: migração oficial de `forex` (BCB Olinda PTAX), `indicators` (BCB SGS) e `asn` (RIPE Stat/RDAP); remoção de dados sintéticos hardcoded; CGU CEIS+CNEP reais fail-closed (`503`) com mocks isolados ao sandbox; correção do Simples/MEI e `data_abertura`; minimização LGPD para MEI (`213-5`); índice OFAC/sanções restrito a PJs + carteiras cripto e matching endurecido; proveniência `source_category` e atribuições legais (`OSV.dev CC-BY 4.0`, `UK OFSI OGL v3.0`, `ECB`, marcas); Consciência Negra >= 2024; disclaimer não notarial em `notarize`; blocklist/opt-out em `extract`; `POST /api/v1/email-verify` padrão com `GET` deprecado.
- `x402-payment-oracle`: retenção temporal de 180 dias com expurgo em `logger.php`; classificação determinística e texto não decisório no `verdict` do `/dossier` com propagação fail-closed da CGU; garantia de minimização MEI/EI na política Zero-PII do dossiê.
- `mercadopago-checkout`: cancelamento alternativo de assinatura mensal por suporte/verificação de e-mail + `subscription_id`; aceite clickwrap obrigatório e transparência de arrependimento CDC Art. 49 / Diretiva UE 2011/83/UE Art. 16(m) nos checkouts.
- `human-revenue-funnel`: remoção de `cnpj`/`order_id` no Umami; migração de `/payment-dashboard` para `POST`/cookie com redirect limpando `?token=`; PDF do dossiê com bases reais (`CGU CEIS e CNEP`), Classificação Determinística e rodapé legal via `.env`; rotas `/cookies` e `/dpa` no sitemap/roteadores; adequação LGPD/ePrivacy em `docs/revenue/b2b-outbound-playbook.md`.
- `zero-db-backup`: segregação de PII nos backups off-site para manter snapshot completo apenas em Local + GCS e pacote Zero-PII estrito em Telegram e GitHub.
- `i18n`: cobertura bilíngue completa de `/terms`, `/privacy`, `/cookies`, `/dpa`, `/trust`, clickwrap, Classificação Determinística e `/payment-dashboard` sem token em URL ou `&` literal.
- `agent-discovery`: sincronização de `/trust` com parametrização legal via `.env`, proveniência real `official_open_data` vs `third_party_api`, links `/cookies` e `/dpa` e correção de `README.pt-BR.md` removendo menção falsa a QSA.

## Impact

- **PRD de origem:** `openspec/prds/adequacao-juridica-lgpd-gdpr-conformidade.md` (`RF01` a `RF21`).
- **Código e rotas afetados:** `.env.example`, `public_html/config.php`, `public_html/index.php`, `public_html/.htaccess`, `public_html/router.php`, `public_html/sitemap.xml`, `public_html/logger.php`, `public_html/growth.php`, `public_html/growth_program.php`, `public_html/trust.php`, `public_html/pass.php`, `public_html/dossie_kyb.php`, `public_html/lote_cnpj.php`, `public_html/verificador_email.php`, `public_html/payment_dashboard.php`, `public_html/includes/seo_head.php`, `public_html/includes/pass-queue-helper.php`, `public_html/assets/js/i18n.js`, `public_html/assets/js/pass_storage.js`, `public_html/services/{compliance,cnpj,dossier,dossier_pdf,sanctions_index,ofac,forex,indicators,asn,crypto,global_markets,holidays,notarize,vuln_audit,extract,email_verify,geoip,backup_manager,backup_offsite_clients,mp_subscriptions,mercadopago}.php`, `public_html/cron/backup_storage.php`, `mcp/tools.mjs`, `README.pt-BR.md`.
- **Documentação interna e testes afetados:** `docs/legal/` (8 novos arquivos), `docs/revenue/b2b-outbound-playbook.md`, `tests/router.php`, `tests/test_legal_lgpd_gdpr_compliance.php` e atualização controlada dos testes impactados (`test_compliance.php`, `test_dossier.php`, `test_phase1_liquidity_and_legal_hardening.php`, `test_backup_manager.php`, etc.).
- **Invariantes preservadas:** arquitetura Zero-DB sem `sqlite3`/`mbstring`, carteira canônica `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`, tabela de preços x402/Session Pass vigente e zero `&` literal nos arquivos monitorados.
