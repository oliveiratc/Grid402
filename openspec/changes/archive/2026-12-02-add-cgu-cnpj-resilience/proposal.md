# Adicionar Blindagem de Resiliência CGU (CEIS/CNEP) e CNPJ (BrasilAPI)

## Por quê
Conforme detalhado no PRD [`openspec/prds/blindagem-resiliencia-cgu-e-cnpj.md`](../../prds/blindagem-resiliencia-cgu-e-cnpj.md), os endpoints brasileiros de maior ticket do Grid402 (`dossier`, `compliance`, `kyb-audit`, `sanctions` e `cnpj`) dependem de duas APIs gratuitas sem SLA:
1. A API do Portal da Transparência da CGU impõe limite de ~90 req/min (~45 CNPJs/min) na chave gratuita e oscila com frequência; quando o cache de 6h expira, o sistema descarta o dado anterior e devolve `HTTP 503` (estornando receita).
2. `cnpj.php` tem apenas 2 upstreams (`BrasilAPI` e `MinhaReceita`) e também descarta cache vencido quando ambos oscilam, devolvendo `HTTP 502`.

## O que muda
- **Índice Local Diário CGU CEIS + CNEP (Zero-PII):** novo módulo `public_html/services/cgu_index.php` que baixa os ZIPs diários de Dados Abertos da CGU, extrai os CSVs em streaming, descarta 100% dos CPFs (mantendo apenas PJs de 14 dígitos) e grava atomicamente `cgu_ceis_cnep_index.json`.
- **Integração no Cron diário existente:** `public_html/sync_sanctions.php` passa a sincronizar a CGU diariamente (com flag `--only=cgu` / `?only=cgu`), mantendo isolamento para não afetar OFAC/ONU/UE/UK/AU nem apagar índice anterior em falha.
- **`compliance.php` resiliente:** lookup no índice local em `<5ms` quando `<= 48h` (`source_mode: "local_index"`), fallback online paralelo via `curl_multi` (`ceis` + `cnep`), `stale-if-error` transparente até `72h` (`stale: true`, `data_as_of`) e `HTTP 503` fail-closed caso nunca visto/além de 72h.
- **`cnpj.php` resiliente:** 3º fallback gratuito `publica.cnpj.ws` (normalização Zero-QSA/LGPD) + `stale-if-error` transparente até `30 dias` (`stale: true`, `data_as_of`) e `HTTP 502` fail-closed caso nunca visto/além de 30 dias.

## Impacto
- **Specs afetadas:** `open-data-utilities`, `legal-compliance-governance`.
- **Código afetado:** `public_html/services/cgu_index.php` (novo), `public_html/sync_sanctions.php`, `public_html/services/compliance.php`, `public_html/services/cnpj.php`, `.env.example`, `.github/workflows/ci.yml`, `tests/test_cgu_cnpj_resilience.php` (novo).
- **Fora de escopo:** novos planos B2B/Anuais, ajuste de preços web `/dossie-kyb` e processamento assíncrono server-side de `/lote-cnpj`.
