# Design Técnico: Blindagem de Resiliência CGU (CEIS/CNEP) e CNPJ (BrasilAPI)

## 1. Indexador Local CGU (`public_html/services/cgu_index.php`)
- **Fontes oficiais diárias (Dados Abertos CGU):**
  - CEIS: `https://portaldatransparencia.gov.br/download-de-dados/ceis/{YYYYMMDD}` (override `GRID402_CGU_CEIS_URL_TEMPLATE`)
  - CNEP: `https://portaldatransparencia.gov.br/download-de-dados/cnep/{YYYYMMDD}` (override `GRID402_CGU_CNEP_URL_TEMPLATE`)
  - Tenta a data atual em `America/Sao_Paulo` e faz fallback automático para `D-1` caso o arquivo do dia ainda não tenha sido publicado (HTTP 403/404).
  - Suporta `$GLOBALS['grid402_cgu_download_transport']` para testes offline determinísticos.
- **Extração e Streaming Zero-PII:**
  - Abre o `.zip` via `ZipArchive`, localiza o `.csv` interno e extrai para arquivo temporário para leitura via `fgetcsv($fp, 0, ';')` (baixo consumo de RAM na Hostinger).
  - Converte linhas de ISO-8859-1/Windows-1252 para UTF-8 quando necessário e remove BOM UTF-8 do cabeçalho.
  - Detecta colunas por normalização de cabeçalho (sem acentos, lowercase): documento (`cpf ou cnpj do sancionado`), tipo pessoa (`tipo de pessoa`), órgão sancionador, fundamentação/motivo, data início, data fim, situação/abrangência.
  - **Filtro estrito PJ (Zero-PII):** extrai apenas dígitos do documento; se `strlen($doc) !== 14` ou `!grid402_validate_cnpj_digits($doc)` (ex.: CPFs de 11 dígitos), incrementa `skipped_cpf` e **descarta o registro sem jamais gravar em disco**.
- **Gravação Atômica e Lookup `<5ms`:**
  - Destino: `GRID402_SANCTIONS_INDEX_DIR . '/cgu_ceis_cnep_index.json'`.
  - Estrutura:
    ```json
    {
      "schema_version": 1,
      "updated_at": "2026-12-02T23:30:00Z",
      "updated_ts": 1796265000,
      "snapshot_date": "20261202",
      "counts": { "ceis_pj": 12000, "cnep_pj": 1500, "skipped_cpf": 8500, "total_cnpjs": 13100 },
      "by_cnpj": { "11111111000191": [ { "cadastro": "CEIS", ... } ] }
    }
    ```
  - Escreve em arquivo temporário, aplica `flock` e realiza `rename` atômico. Se ambos CEIS e CNEP falharem no download, preserva intacto qualquer índice válido pré-existente.
  - Leitura com cache estático em memória (`$cachedIndex`) invalidado por `filemtime` para múltiplos lookups no mesmo processo em `<1ms`.

## 2. Integração no `public_html/sync_sanctions.php`
- Adiciona target `'cgu'` (CEIS + CNEP via `grid402_cgu_sync_index()`).
- No sync completo diário (sem filtro), roda os feeds internacionais (`ofac_sdn`, `un_consolidated`, `eu_fsfi`, `uk_ofsi`, `au_dfat`) e o bloco `cgu` de forma isolada (`try/catch`: falha em `cgu` registra erro no resumo sem abortar os demais nem sobrescrever o índice anterior).
- Suporta `--only=cgu` no CLI e `?only=cgu` na chamada HTTP autenticada.

## 3. Compliance Turbinado (`public_html/services/compliance.php`)
Ordem de resolução em `grid402_service_sanctions(string $cnpj, bool $bypassCache = false, bool $isSandbox = false)`:
1. **Sandbox Fixtures** (preservado inalterado para `11111111000191` e `22222222000191`).
2. **Índice Local CGU (`<= 48h` / `GRID402_CGU_INDEX_MAX_AGE_SECONDS = 172800`):**
   - Se `!$bypassCache` e `cgu_ceis_cnep_index.json` válido tem `age <= 48h`, retorna `HTTP 200` imediato com `source_mode: "local_index"`, `stale: false`, `data_as_of: $index['updated_at']`.
3. **Cache de Item Fresco (`<= 6h`)** em `sanctions_<cnpj>.json`.
4. **Fallback Online Paralelo (`curl_multi`):**
   - Executa `ceis` e `cnep` simultaneamente com `curl_multi_init()` (mantendo compatibilidade automática com `$GLOBALS['grid402_compliance_http_transport']` nos testes).
   - Em sucesso de ambos, grava `sanctions_<cnpj>.json` e retorna `source_mode: "live_api"`, `stale: false`, `data_as_of`.
5. **Política `stale-if-error` (`<= 72h` / `GRID402_CGU_STALE_MAX_AGE_SECONDS = 259200`):**
   - Se a API falhar (chave ausente, timeout, HTTP `429`/`503`), verifica primeiro `sanctions_<cnpj>.json` vencido com `age <= 72h` e depois o índice local `cgu_ceis_cnep_index.json` com `age <= 72h`.
   - Se encontrar, retorna `HTTP 200` com `stale: true`, `stale_reason: "upstream_unavailable"`, `source_mode: "stale_cache"` e `data_as_of`.
6. **Fail-Closed:** se não houver índice nem cache `<= 72h`, mantém retorno `HTTP 503 UpstreamUnavailable` sem cobrança.

## 4. CNPJ com 3º Fallback + `stale-if-error` (`public_html/services/cnpj.php`)
- Extrai helper testável `grid402_fetch_cnpj_url()` com suporte opcional a `$GLOBALS['grid402_cnpj_http_transport']` para testes offline.
- Cadeia de consulta:
  1. Cache fresco `cnpj_<cnpj>.json` (`<= 7 dias`).
  2. Upstream 1: `https://brasilapi.com.br/api/cnpj/v1/{cnpj}` (`4s`).
  3. Upstream 2: `https://minhareceita.org/{cnpj}` (`4s`).
  4. Upstream 3 (novo): `https://publica.cnpj.ws/cnpj/{cnpj}` (`4s`), normalizado via `grid402_cnpj_normalize_cnpjws()` para o payload padrão **sem QSA/sócios** e com a mesma minimização LGPD para MEI/EI (`213-5`).
  5. **`stale-if-error` (`<= 30 dias` / `GRID402_CNPJ_STALE_MAX_AGE_SECONDS = 2592000`):** se todos os 3 upstreams falharem (excluindo `404 CNPJNotFound` definitivo) e existir `cnpj_<cnpj>.json` válido com `age <= 30d`, retorna `HTTP 200` com `stale: true`, `stale_reason: "upstream_unavailable"`, `source_mode: "stale_cache"` e `data_as_of`.
  6. **Fail-Closed:** caso nunca visto ou `> 30 dias`, retorna `HTTP 502 UpstreamError` sem cobrança.
