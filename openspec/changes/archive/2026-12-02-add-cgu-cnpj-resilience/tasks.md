## 1. Indexador Local CGU e Integração `sync_sanctions.php` (RF01, RF02, RF08)
- [x] 1.1 Criar `public_html/services/cgu_index.php` com download diário (`YYYYMMDD` + fallback `D-1`), streaming CSV (`;` + UTF-8), descarte estrito de CPFs (Zero-PII), gravação atômica (`flock` + `rename`) em `cgu_ceis_cnep_index.json` e lookup em `<5ms`.
- [x] 1.2 Integrar sincronização CGU em `public_html/sync_sanctions.php` (com suporte a `--only=cgu` / `?only=cgu` e isolamento fail-safe para não derrubar outros feeds nem apagar índice válido anterior).
- [x] 1.3 Documentar `GRID402_CGU_CEIS_URL_TEMPLATE`, `GRID402_CGU_CNEP_URL_TEMPLATE`, `GRID402_CGU_INDEX_MAX_AGE_SECONDS`, `GRID402_CGU_STALE_MAX_AGE_SECONDS` e `GRID402_CNPJ_STALE_MAX_AGE_SECONDS` em `.env.example`.

## 2. Compliance Turbinado: `local_index`, `curl_multi` e `stale-if-error` 72h (RF03, RF04, RF05)
- [x] 2.1 Atualizar `public_html/services/compliance.php` para consultar primeiro o índice local (`<= 48h`, `source_mode: "local_index"`), executar `ceis` + `cnep` em paralelo via `curl_multi` no fallback online (`source_mode: "live_api"`) e aplicar `stale-if-error` até `72h` (`stale: true`, `stale_reason`, `data_as_of`) mantendo `HTTP 503` fail-closed além de 72h.

## 3. CNPJ: 3º Fallback `publica.cnpj.ws` e `stale-if-error` 30d (RF06, RF07)
- [x] 3.1 Atualizar `public_html/services/cnpj.php` adicionando `publica.cnpj.ws` como 3º fallback com normalizador `grid402_cnpj_normalize_cnpjws()` (Zero-QSA e minimização MEI/EI 213-5), transport injetável para testes e `stale-if-error` transparente até `30 dias` mantendo `HTTP 502` fail-closed além de 30d.

## 4. Testes Automatizados Offline e CI (RF09)
- [x] 4.1 Criar `tests/test_cgu_cnpj_resilience.php` cobrindo todos os cenários das 2 delta specs (ingestão ZIP/CSV Zero-PII, lookup `<5ms`, `curl_multi`, `stale-if-error` CGU 72h, `publica.cnpj.ws` PJ/MEI e `stale-if-error` CNPJ 30d).
- [x] 4.2 Adicionar `php tests/test_cgu_cnpj_resilience.php` em `.github/workflows/ci.yml` e executar toda a suíte de testes de regressão PHP (`test_cgu_cnpj_resilience.php`, `test_phase1_liquidity_and_legal_hardening.php`, `test_legal_lgpd_gdpr_compliance.php`, `test_e2e_full.php`).
