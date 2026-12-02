# Design

## Context

Veja `proposal.md` ("Why") e `openspec/prds/adequacao-juridica-lgpd-gdpr-conformidade.md` para a motivação completa. Tecnicamente, o Grid402 roda em PHP 8.1+ (LiteSpeed Hostinger + Windows/Linux CLI) sem dependências Composer pesadas e sem SQLite/MySQL (`Zero-DB` com `flock(LOCK_EX)` e gravação atômica), integrado ao gateway `public_html/index.php` (que realiza cobrança x402 e Session Pass pré/pós-execução) e a páginas SSR PHP com tradução cliente/SSR via `public_html/assets/js/i18n.js`.

## Goals / Non-Goals

**Goals:**
- Centralizar identidade legal do operador e chave CGU via `.env`, eliminando textos legais hardcoded divergentes e protegendo arquivos em `GRID402_PRIVATE_DIR` (`0700`/`0600`, `GRID402_SSL_VERIFY=true`).
- Garantir integridade técnica e jurídica nas consultas KYB/CGU/Simples/MEI/Sanções, eliminando qualquer dado sintético assinado com `_oracle_proof`.
- Migrar `forex`, `indicators` e `asn` para APIs oficiais abertas mantendo hooks de transporte injetáveis para testes determinísticos offline.
- Mitigar exposição de PII e tokens em URLs, analytics, fontes externas, GeoIP, formulários, logs e backups off-site sem exigir banco de dados relacional.
- Manter compatibilidade das suítes de testes PHP/JS existentes e invariantes de texto (zero `&` nos arquivos monitorados).

**Non-Goals:**
- Não introduzir SQLite, MySQL ou Composer vendor para PDFs, backups ou logs.
- Não alterar valores em USDC/créditos dos endpoints ou desativar APIs comerciais terceiras já publicadas no catálogo.
- Não exigir edição manual de múltiplas páginas quando o operador atualizar CNPJ, endereço ou DPO em produção.

## Decisions

### 1. Identidade Legal Parametrizada e Hardening Base (`config.php`)
- **Decisão:** Adicionar `grid402_legal_identity(): array` em `public_html/config.php` lendo `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC`, `GRID402_LEGAL_ADDRESS`, `GRID402_DPO_NAME`, `GRID402_DPO_EMAIL`, `GRID402_SUPPORT_EMAIL` e flag booleana `is_placeholder` quando dados ainda não estiverem preenchidos no `.env`. Adicionar constante `GRID402_CGU_API_KEY`.
- **Alternativa considerada:** Editar textos estáticos diretamente no HTML/`i18n.js`. Rejeitada porque exigiria múltiplas edições ao atualizar o CNPJ/endereço e quebraria sincronia entre HTML SSR, JSON (`/terms`, `/privacy`, `/dpa`), PDFs e `/trust`.
- **Hardening:** Alterar criação de diretórios privados para `0700` e arquivos em `grid402_atomic_write()` para `0600` (e em `logger.php`), e alterar o default de `GRID402_SSL_VERIFY` para `'true'`.

### 2. CGU CEIS + CNEP Fail-Closed, Simples/MEI e Minimização MEI (`compliance.php`, `cnpj.php`, `dossier.php`, `dossier_pdf.php`)
- **Decisão:**
  - `compliance.php`: exigir `GRID402_CGU_API_KEY` em produção para consultar tanto `/api-de-dados/ceis` quanto `/api-de-dados/cnep` via helper HTTP com header `chave-api-dados` e suporte a `$GLOBALS['grid402_compliance_http_transport']` para testes offline. Se ausente ou qualquer um dos dois endpoints falhar/retornar HTTP `>= 400`, retornar erro `code: 503` (`CGUApiKeyMissing` ou `UpstreamUnavailable`) **sem gravar cache**. Isolar `$sanctionedTestCnpjs` (`11111111000191`, `22222222000191`) para responder apenas quando `$isSandbox === true` ou em execução de teste explícita.
  - `compliance.php` (`grid402_service_simples` e `grid402_service_compliance`) + `dossier.php`: propagar imediatamente erros (`success === false` / `code === 503`) de `grid402_service_sanctions()` em vez de assumir `has_sanctions: false` e `score: 100`. Ler `data_abertura` corretamente (`$cnpjData['data_abertura'] ?? $cnpjData['data_inicio_atividade'] ?? ''`).
  - `cnpj.php`: incluir `'schema_version' => 2` e o bloco `'tax_regime'` (`opcao_pelo_simples`, `data_opcao_pelo_simples`, `opcao_pelo_mei`, `data_opcao_pelo_mei`) no payload normalizado; ignorar caches gravados com `schema_version < 2` para forçar atualização sem deixar Simples zerado em cache antigo.
  - **Minimização MEI / EI (`213-5`):** quando `str_contains((string)$naturezaJuridica, '213-5')` ou `stripos($naturezaJuridica, 'EMPRESARIO') !== false` ou `opcao_pelo_mei === true`, remover padrões de 11 dígitos finais/avulsos de CPF na `razao_social` e reduzir `endereco` exclusivamente a `['municipio' => ..., 'uf' => ...]`, sinalizando `endereco_mascarado_lgpd: true`.
  - **Linguagem e PDF:** manter `verdict.status` (`APPROVED`, `FLAGGED`, `REJECTED`) e estrutura esperada por MCP/SDKs, mas substituir rótulo comercial por `"Classificação Determinística de Regras (Pronta para IA)"`, adicionar `classification_engine: "deterministic_rule_based"` e `legal_disclaimer`, remover frase imperativa `"Contratação não recomendada"` por descrição neutra do apontamento, e corrigir o rodapé de `dossier_pdf.php` para `"Bases Auditadas: Receita Federal (CNPJ/Simples), CGU CEIS e CGU CNEP"` + identificação legal via `grid402_legal_identity()`.
- **Alternativa considerada:** Desligar CGU quando sem API key mantendo apenas Receita Federal. Rejeitada porque degradaria silenciosamente um serviço pago que garante auditoria CEIS/CNEP no título e violaria o princípio *fail-closed* de compliance.

### 3. Índice de Sanções Restrito a PJ + Cripto e Matching Endurecido (`sanctions_index.php`, `ofac.php`)
- **Decisão:**
  - Nos 4 parsers de `sanctions_index.php`:
    - OFAC `sdn_advanced.xml`: identificar `PartySubTypeID` / `PartySubType` (no padrão OFAC `Individual` vs `Entity`/`Vessel`/`Aircraft` — descartar entradas nominais quando `PartySubType` for `Individual`, preservando sempre a extração de `Feature` de `Digital Currency Address` com rótulo anônimo `"Designated Crypto Address (Individual Redacted per LGPD/GDPR)"`); em `sdn.xml` legado, checar `<sdnType>` mantendo apenas `Entity` (e carteiras cripto com rótulo anônimo).
    - ONU `consolidated.xml`: ler `<ENTITY>` em `ent_*.json` e pular `<INDIVIDUAL>` completamente.
    - EU FSFi XML: verificar `subjectType/@code` (descartar `person`, manter `enterprise` / `entity`).
    - UK OFSI XML/CSV: verificar `GroupTypeDescription` / `EntityType` (descartar `Individual`, manter `Entity`/`Vessel`/`Ship`/corporações).
  - Em `grid402_sanctions_lookup_entity()`: remover `str_contains` bidirecional genérico para strings curtas (`>= 5`); aceitar apenas: (a) igualdade exata (`$candName === $normQuery`), ou (b) match exato de todos os tokens por fronteira de palavra (`\b...\b`) exigindo cobertura mínima razoável (ex.: query normalizada `>= 6` chars ou pelo menos 2 tokens ou igualdade exata quando 1 token).
- **Alternativa considerada:** Manter pessoas físicas com termo de consentimento/RIPD pesado. Rejeitada por decisão do usuário para mitigar GDPR Art. 10 e riscos de homônimos em pessoa física.

### 4. Migração para Fontes Oficiais e Remoção Total de Dados Sintéticos (`forex.php`, `indicators.php`, `asn.php`, `crypto.php`, `global_markets.php`, `config.php`)
- **Decisão:**
  - `forex.php`: consultar primariamente **BCB Olinda PTAX** (`CotacaoMoedaPeriodo` / `CotacaoMoedaDia` últimos 7 dias úteis para USD, EUR, GBP em BRL — tratando fins de semana e feriados); AwesomeAPI permanece apenas como fallback secundário opcional se Olinda falhar; se todas as fontes falharem, usar cache real anterior marcado com `stale: true` ou retornar erro `['success' => false, 'code' => 503, 'error' => 'UpstreamUnavailable']` (nunca `5.4210`, `5.8920`, `7.0250`).
  - `indicators.php`: consultar séries oficiais da API **BCB SGS** (`432` Selic meta, `1178`/`11` Selic efetiva, `4389` CDI anual, `433` IPCA mensal + composição 12 meses), com fallback secundário BrasilAPI (`/api/taxas/v1`), cache `stale: true` se existir, ou `code: 503` pré-cobrança (nunca `13.75`/`4.58` hardcoded).
  - `asn.php`: consultar **RIPE Stat** (`network-info` + `whois` / `prefix-overview`) com fallback **ARIN/LACNIC/RIPE RDAP** (`rdap.db.ripe.net` / `rdap.org/ip/<ip>`); retornar `code: 503` em falha total sem consultar `ipapi.co` nem retornar `AS13335`/`Cloudflare, Inc.` hardcoded.
  - `crypto.php` e `global_markets.php`: remover fallbacks numéricos hardcoded (`68500`/`3250`/`185` e mapa `G10` fixo); tentar cache real `stale: true` (em `global_markets.php`, tentar `eurofxref-daily.xml` oficial do BCE se `frankfurter.app` falhar) ou retornar `code: 503` pré-cobrança. Garantir no `index.php` / gateway `x402` que retornos com `code: 503` ou `error: true` ou `success: false` abortem liquidação pré-`/settle` e estornem Session Pass!
  - Todos os 5 serviços mantêm override transport em `$GLOBALS['grid402_<svc>_http_transport']` para testes unitários/offline determinísticos.
  - `config.php`: adicionar `source_category` (`official_open_data` vs `third_party_api`) nos serviços do catálogo e expor em `_meta`; ajustar atribuições obrigatórias em `vuln_audit.php` (`OSV.dev CC-BY 4.0`), `ofac.php` (`UK OFSI OGL v3.0`), `global_markets.php` (`ECB` non-endorsement + não afiliação) e `holidays.php` (Consciência Negra `>= 2024` + não afiliação `ANBIMA`/`Febraban`).

### 5. Privacidade Web, Vazamento em URL, Logs 180d, `/growth` DSAR e Backups Segregados
- **Frontend & GeoIP:** remover Google Fonts de todos os `.php`/HTML usando CSS system stack moderna (`ui-sans-serif, system-ui, ...` e monospace); tornar `grid402_geoip_external_lookup()` desabilitado por padrão, habilitado apenas se `GRID402_ENABLE_EXTERNAL_GEOIP_LOOKUP === 'true'`; remover `{ cnpj }` e `{ order_id }` dos eventos Umami em `dossie_kyb.php` e `pass.php`.
- **URLs sem PII/Tokens:**
  - `/api/v1/email-verify`: aceitar `POST` JSON (`{"email": "..."}`) em `index.php`/`email_verify.php` e atualizar `verificador_email.php`, `mcp/tools.mjs` e docs para usar `POST`; manter `GET ?email=` com header HTTP `Deprecation: true` e `X-Privacy-Notice`.
  - `/payment-dashboard`: criar formulário/submissão `POST` e leitura primária via cookie `g402_pass_token` (`SameSite=Lax`, `Secure` quando HTTPS); se acessado via `GET ?token=pass_g402_...`, validar formato, gravar cookie `g402_pass_token` e redirecionar `302` para `/payment-dashboard` (limpando a query string antes de links/Umami/logs); remover `&token=...` dos links internos de filtro e exportação CSV/JSON (passando `format` + cookie ou formulário POST/fetch com header `X-Session-Pass`). Atualizar `pass-queue-helper.php` para priorizar `$_COOKIE['g402_pass_token']`.
- **Logs 180 dias (`logger.php`):** ao rotacionar no limite de 10 MB, renomear para `requests_archive_<YYYYMMDD_His>.jsonl` em vez de sobrescrever sempre `.1`; adicionar `grid402_purge_expired_logs(int $maxAgeDays = 180): array` que remove arquivos arquivados cujo mtime e conteúdo sejam mais antigos que 180 dias e filtra/reescreve atomicamente linhas expiradas (`ts < now - 180d`) do arquivo ativo; acionar o expurgo automaticamente no cron de backup (`backup_storage.php`) e via CLI.
- **Backups Segregados (`backup_manager.php` + `backup_offsite_clients.php`):** definir `grid402_backup_pii_files(): array` (`['growth.json', 'mp_subscriptions.json', 'mp_orders.json', 'pass_reengagement_queue.json']`). `backup_manager.php` gera o snapshot completo (Local + GCS) e um snapshot sanitizado (`excludeFiles`) para Telegram e GitHub quando existirem arquivos de PII no pacote, registrando `pii_segregated: true` em `backup_status.json`.
- **Growth DSAR (`growth.php` + `growth_program.php`):** validar `privacy_consent === true` antes de gravar `growth.json`; implementar `grid402_growth_delete_builder_pii(string $identifier)` (por `builder_id`, `slug` ou `email`) sob trava exclusiva removendo nome/e-mail em texto claro e registrando `erased_at`.

### 6. Comércio Eletrônico, Páginas Legais Públicas e Governança Interna
- **Checkouts (`/pass`, `/dossie-kyb`, `/lote-cnpj`):** adicionar checkbox obrigatório desmarcado por padrão aceitando `/terms`, `/privacy`, ciência do art. 49 do CDC (7 dias; proporcional ao saldo se parcialmente consumido) e solicitação de início imediato (Art. 16(m) Diretiva 2011/83/UE); validar também nos botões inline de checkout.
- **Cancelamento alternativo de assinatura (`mp_subscriptions.php`):** manter validação por `pass_token` e suportar também cancelamento com `subscription_id` + `email` correspondente ao `payer_email_hash` (normalizado `strtolower(trim(...))`), além de instrução de atendimento via suporte em `/pass` e `/terms`.
- **Páginas Legais Bilíngues:** criar/atualizar rotas `/terms`, `/privacy`, `/cookies` e `/dpa` (em `index.php` ou módulos dedicados em `public_html/includes/legal_pages.php` para manter `index.php` limpo e modular!) respondendo HTML SSR e JSON estruturado (`?format=json` ou `Accept: application/json`), integradas ao `i18n.js`, `.htaccess`, `router.php`, `tests/router.php`, `sitemap.xml`, `trust.php` e cabeçalho `X-Data-Protection-Policy` honesto em `index.php`.
- **Governança Interna:** criar os 8 documentos em `docs/legal/` com templates práticos adaptados à arquitetura real do Grid402 (Zero-DB, 31 endpoints, suboperadores e fluxos reais) e atualizar `docs/revenue/b2b-outbound-playbook.md`.

## Risks / Trade-offs

- **CGU Fail-Closed sem chave em produção** -> Clientes que chamarem `/api/v1/sanctions`, `/compliance` ou `/dossier` em produção antes de o operador cadastrar `GRID402_CGU_API_KEY` no `.env` receberão HTTP `503` sem cobrança. Mitigado por `.env.example` documentado e funcionamento preservado em sandbox/testes.
- **Endpoints `forex`/`indicators`/`asn` sujeitos a indisponibilidade de BCB/RIPE** -> Sem dados sintéticos hardcoded, se o upstream cair antes de haver cache em disco, o serviço retorna `503` pré-cobrança em vez de número inventado. Trade-off intencional exigido pela veracidade jurídica e criptográfica do `_oracle_proof`.
- **Alteração em `/payment-dashboard` (redirect 302 ao acessar `?token=`)** -> Qualquer teste automatizado antigo que faça apenas 1 HTTP GET em `/payment-dashboard?token=...` sem seguir redirects ou ler cookies precisará seguir redirect ou enviar cookie/POST; verificado no passo de atualização da suíte de testes.
- **Invariante estrita de zero `&` literal** -> Alguns testes (`tests/test_agent_discovery.php`) checam ausência de `&` literal em arquivos monitorados (`README.md`, `llms*.txt`, etc.) e `i18n/spec.md` pede evitar `&` literal em textos descritivos no `i18n.js`; utilizar `"e"` / `"and"` ou `&amp;` exclusivamente onde HTML exige entidade (nunca em textos descritivos `i18n.js`).

## Migration Plan

1. Executar implementação seguindo estritamente `tasks.md` após aprovação da change pelo usuário.
2. Rodar suíte completa de testes (`php tests/test_*.php`, `node mcp/test_mcp.mjs`).
3. Após deploy em produção, operador preenche `.env` (identidade legal, DPO e `GRID402_CGU_API_KEY`), roda `php scripts/sync_sanctions_index.php` para regerar o índice PJ+Cripto limpo e limpa caches `cnpj_*.json` legados se desejar atualização imediata pré-expiração do `schema_version: 2` (caches v1 serão ignorados automaticamente pelo bump de versão!).
