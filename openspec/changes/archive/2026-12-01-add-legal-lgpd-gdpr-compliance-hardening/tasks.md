# Tasks

## 1. Configuração Legal, `.env` e Hardening

- [x] 1.1 Adicionar `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC`, `GRID402_LEGAL_ADDRESS`, `GRID402_DPO_NAME`, `GRID402_DPO_EMAIL`, `GRID402_SUPPORT_EMAIL`, `GRID402_CGU_API_KEY`, `GRID402_ENABLE_EXTERNAL_GEOIP_LOOKUP` e `GRID402_EXTRACT_BLOCKED_DOMAINS` em `.env.example` e verificar via inspeção que nenhum segredo real foi commitado.
- [x] 1.2 Implementar `grid402_legal_identity()`, `GRID402_CGU_API_KEY`, permissões `0700`/`0600` em `grid402_atomic_write()` e `GRID402_SSL_VERIFY = true` por padrão em `public_html/config.php`, validando com teste unitário em CLI (`php -r`).

## 2. CGU Fail-Closed, Simples, MEI e Dossiê KYB/PDF

- [x] 2.1 Atualizar `public_html/services/compliance.php` para consultar `/ceis` e `/cnep` reais com header `chave-api-dados: <GRID402_CGU_API_KEY>`, falhar fechado (`HTTP 503`) quando a chave faltar ou a CGU falhar em produção, isolar mocks `11111111000191`/`22222222000191` somente ao modo sandbox/teste, corrigir leitura de `data_abertura` e dos campos de Simples/MEI, verificando com transporte HTTP mockado em teste dedicado.
- [x] 2.2 Atualizar `public_html/services/cnpj.php` para preservar campos de Simples/MEI no payload (`schema_version: 2`) e aplicar minimização LGPD para MEI / Empresário Individual (`213-5`: remover CPF de 11 dígitos na `razao_social` e restringir `endereco` a `municipio`/`uf` com `endereco_mascarado_lgpd: true`), verificando por testes offline com fixture MEI e PJ comum.
- [x] 2.3 Atualizar `public_html/services/dossier.php`, `public_html/services/dossier_pdf.php` e `public_html/dossie_kyb.php` para propagar erro `503` da CGU sem aprovar indevidamente, substituir "Veredito IA" por "Classificação Determinística de Regras (Pronta para IA)" + `legal_disclaimer` não decisório, imprimir bases reais `"CGU CEIS e CGU CNEP"` (sem Acordos de Leniência) e rodapé legal parametrizado no PDF, verificando o PDF gerado e as respostas JSON em teste PHP.

## 3. Sanções PJ + Cripto e Endurecimento de Matching

- [x] 3.1 Atualizar `public_html/services/sanctions_index.php` para descartar pessoas naturais (`<INDIVIDUAL>` / `person` / `Individual`) na ingestão dos 4 feeds (OFAC SDN, ONU, EU FSFi, UK OFSI), preservando carteiras cripto com rótulo anônimo quando vinculadas a PF, e verificar via `php scripts/sync_sanctions_index.php --from-dir=...` que nenhum registro nominal de pessoa física consta em `ent_*.json`.
- [x] 3.2 Endurecer `grid402_sanctions_lookup_entity()` contra falsos positivos por substring curta e atualizar `public_html/services/ofac.php` com escopo PJ+Cripto e atribuição `UK OFSI Open Government Licence v3.0`, verificando em testes automatizados que strings curtas parciais não disparam `BLOCK_TRANSACTION`.

## 4. Migração de Upstreams Oficiais, Zero Sintéticos e Licenças

- [x] 4.1 Migrar `public_html/services/forex.php` para **BCB Olinda PTAX**, `public_html/services/indicators.php` para **BCB SGS** (com fallback BrasilAPI) e `public_html/services/asn.php` para **RIPE Stat / RIR RDAP** (sem `ipapi.co`), removendo 100% dos valores sintéticos hardcoded e validando retorno real, `stale: true` com cache prévio e `HTTP 503` pré-cobrança via transportes mockados.
- [x] 4.2 Remover valores sintéticos hardcoded de `public_html/services/crypto.php` e `public_html/services/global_markets.php` (usando apenas cache real `stale: true` / feed ECB XML ou erro `503`), garantindo em `public_html/index.php` que erros `503` pré-execução abortem cobrança x402 e estornem Session Pass, verificando via testes unitários e de gateway.
- [x] 4.3 Atualizar `public_html/config.php` (`source_category`: `official_open_data` vs `third_party_api` e proveniência real em `_meta`), adicionar atribuição `OSV.dev CC-BY 4.0` em `public_html/services/vuln_audit.php`, restrição Consciência Negra `year >= 2024` e avisos de não afiliação (`ANBIMA`/`Febraban`/`B3`/`NYSE`/`LSE`/`ECB`) em `holidays.php` e `global_markets.php`, aviso não notarial/não ICP-Brasil/não eIDAS QTS em `notarize.php`, e suporte a opt-out/blocklist de domínios em `extract.php`, validando cada ajuste por testes PHP.

## 5. Privacidade de Frontend, URLs, Logs 180d, Growth DSAR e Backups PII

- [x] 5.1 Remover links do Google Fonts de `public_html/index.php`, `agents.php`, `dossie_kyb.php`, `lote_cnpj.php`, `verificador_email.php`, `calculadora_anbima.php`, `seo_landing.php`, `admin.php` e demais páginas usando CSS system stack; restringir `grid402_geoip_external_lookup()` por padrão em `geoip.php`; e remover `{ cnpj }` e `{ order_id }` dos eventos Umami em `dossie_kyb.php` e `pass.php`, verificando via busca textual e renderização HTML.
- [x] 5.2 Implementar `POST /api/v1/email-verify` JSON como padrão em `public_html/index.php`, `verificador_email.php` e `mcp/tools.mjs` mantendo `GET` legado com header `Deprecation: true`; e migrar `public_html/payment_dashboard.php` + `public_html/includes/pass-queue-helper.php` para cookie/POST com redirect `HTTP 302` limpando `?token=` quando acessado via `GET` legado, verificando via requisições simuladas.
- [x] 5.3 Implementar consentimento obrigatório em `public_html/growth_program.php` / `public_html/growth.php` e função `grid402_growth_delete_builder_pii()` (com fluxo CLI/admin de DSAR); implementar retenção temporal de 180 dias com rotacionamento datado e `grid402_purge_expired_logs(180)` em `public_html/logger.php` acionado em `public_html/cron/backup_storage.php`; e verificar consentimento, exclusão DSAR e expurgo > 180 dias com testes dedicados.
- [x] 5.4 Atualizar `public_html/services/backup_manager.php` e `public_html/services/backup_offsite_clients.php` para enviar snapshot completo apenas para Local e GCS e pacote **Zero-PII** (excluindo `growth.json`, `mp_subscriptions.json`, `mp_orders.json`, `pass_reengagement_queue.json`) para Telegram e GitHub (`pii_segregated: true`), verificando por teste unitário sobre arquivo `.g402bak` gerado para cada destino.

## 6. Comércio Eletrônico, Clickwrap e Cancelamento Alternativo

- [x] 6.1 Adicionar checkboxes clickwrap obrigatórios nos checkouts de `public_html/pass.php`, `public_html/dossie_kyb.php` e `public_html/lote_cnpj.php` exibindo regras de arrependimento 7 dias (CDC Art. 49) e início imediato UE (Diretiva 2011/83/UE Art. 16(m)), além de rodapé legal via `grid402_legal_identity()`, verificando o HTML SSR gerado.
- [x] 6.2 Estender `grid402_mp_sub_cancel()` em `public_html/services/mp_subscriptions.php` (e UI/API de `/pass`) para aceitar cancelamento alternativo por `subscription_id` + `email` correspondente ao `payer_email_hash` (além do `pass_token`), validando em testes PHP.

## 7. Páginas Legais Bilíngues (`/terms`, `/privacy`, `/cookies`, `/dpa`, `/trust`) e `README`

- [x] 7.1 Criar `public_html/includes/legal_pages.php` e atualizar `public_html/index.php`, `.htaccess`, `router.php`, `tests/router.php` e `public_html/sitemap.xml` para servir `/terms`, `/privacy`, `/cookies` e `/dpa` (HTML SSR e JSON) com cabeçalho honesto `X-Data-Protection-Policy` e rotas retornando HTTP 200, verificando via router de testes.
- [x] 7.2 Sincronizar `public_html/assets/js/i18n.js` (PT-BR e EN completos, sem `&` literal em textos descritivos), atualizar `public_html/trust.php` (identidade legal `.env`, proveniência `official_open_data` vs `third_party_api`, links `/cookies` e `/dpa`) e remover a menção falsa a QSA em `README.pt-BR.md`, verificando chaves i18n e checagem de `&`.

## 8. Governança Interna (`docs/legal/`) e Outbound B2B

- [x] 8.1 Criar os 8 documentos operacionais em `docs/legal/` em português do Brasil (`ROPA.md`, `RIPD_DPIA.md`, `LIA.md`, `PRSI_INCIDENT_RESPONSE.md`, `DPA_TEMPLATE.md`, `DSAR_PROCEDURE.md`, `UPSTREAM_LICENSES_MATRIX.md`, `TAX_CRYPTO_CHECKLIST.md`) com aviso de validação final por advogado e contador, conferindo existência e cobertura completa de suboperadores e bases legais.
- [x] 8.2 Adequar `docs/revenue/b2b-outbound-playbook.md` com base legal LIA, cabeçalho e link obrigatórios de opt-out e restrições de ePrivacy/WhatsApp/scraping, verificando o texto atualizado.

## 9. Testes Automatizados de Integração, Regressão e Validação OpenSpec

- [x] 9.1 Criar a suíte `tests/test_legal_lgpd_gdpr_compliance.php` cobrindo todos os cenários das specs (CGU CEIS/CNEP fail-closed, Simples/MEI `213-5`, `<INDIVIDUAL>` filtrado em sanções, zero hardcoded em `forex`/`indicators`/`asn`/`crypto`/`global_markets`, Consciência Negra >= 2024, disclaimer `notarize`, `OSV CC-BY 4.0`, opt-out `extract`, `POST /email-verify` + `GET` deprecado, `/payment-dashboard` redirect 302, Google Fonts removido, Umami higienizado, `/growth` consent + DSAR, expurgo 180d, backups PII segregados, cancelamento alternativo MP e rotas `/terms`/`/privacy`/`/cookies`/`/dpa`) e executá-la com 100% de aprovação.
- [x] 9.2 Atualizar de forma controlada os testes legados impactados (`tests/test_compliance.php`, `tests/test_dossier.php`, `tests/test_phase1_liquidity_and_legal_hardening.php`, `tests/test_backup_manager.php`, etc.) sem relaxar asserções de segurança e executar toda a bateria `php tests/test_*.php` e `node mcp/test_mcp.mjs` até obter zero falhas.
- [x] 9.3 Verificar conformidade das specs em `openspec validate --all --strict` garantindo código de saída zero.

## Workflow follow-up

- Arquivar a change `add-legal-lgpd-gdpr-compliance-hardening` após conclusão, revisão e aprovação da verificação final (`openspec archive add-legal-lgpd-gdpr-compliance-hardening`).
