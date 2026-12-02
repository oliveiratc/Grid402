# Design Técnico — `/api/v1/abn` (ASIC Companies) e Sanções Austrália DFAT no `/api/v1/ofac`

## 1. Tabela de Precificação, Créditos e Cache

| Endpoint | Serviço (`$apiParam`) | Preço USDC | Créditos | Raw Units | Preço CAUD (Polygon Permit2) | TTL Cache | Fonte Pública Oficial (Licença) |
|---|---|---:|---:|---:|---:|---:|---|
| `GET /api/v1/abn` | `abn` | `0.0100` | `2` | `10000` | `0.0150 CAUD` (`1500000`) | `86400s` | ASIC Company Dataset via `data.gov.au` CKAN API (`CC BY 3.0 AU`) |
| `GET /api/v1/ofac` | `ofac` | `0.0200` | `4` | `20000` | `0.0300 CAUD` (`3000000`) | `3600s` (sync diário) | OFAC SDN + ONU + UE FSFi + UK OFSI + **Austrália DFAT** (`CC BY 4.0`) |

O serviço `abn` entra no grupo `$isTwoCreditTier` em `public_html/index.php` (`10000` raw), na lista `slowMovingApis` para `data_freshness` (`86400s`) e no executor `POST /api/v1/batch` somando exatamente `10000` raw units com suporte completo a `allowed_endpoints`, `daily_credit_limit` e estorno automático por sub-item no Session Pass.

---

## 2. Contrato de `public_html/services/abn.php`

### 2.1. Validação Matemática Pré-Cobrança (`grid402_abn_validate_input`, `grid402_abn_check_digit_abn`, `grid402_abn_check_digit_acn`)
- **Parâmetros aceitos (`GET`):** `abn` (11 dígitos) **ou** `acn` (9 dígitos). Remove espaços, hífens e pontos antes da validação.
- **Erro imediato (`HTTP 400`) antes do desafio `402`:**
  - Ambos vazios → `MissingAbnIdentifier`.
  - `abn` não possui 11 dígitos numéricos ou falha no checksum oficial do **ABN**:
    1. Subtrair `1` do primeiro dígito (`d[0] - 1`).
    2. Multiplicar cada um dos 11 dígitos pelos pesos `[10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19]`.
    3. Somar os produtos; válido se e somente se `soma % 89 === 0`.
  - `acn` não possui 9 dígitos numéricos ou falha no checksum oficial do **ACN**:
    1. Multiplicar os 8 primeiros dígitos pelos pesos `[8, 7, 6, 5, 4, 3, 2, 1]`.
    2. Calcular `check = (10 - (soma % 10)) % 10`.
    3. Válido se e somente se `check === (int) d[8]`.

### 2.2. Resolução CKAN Dinâmica (`grid402_abn_resolve_asic_resource`) e Consulta (`grid402_get_abn_data`)
- **Injeção de Transporte HTTP para Testes Offline:** aceita callable `$httpTransport` opcional ou fallback em `$GLOBALS['grid402_abn_http_override']`, seguindo o padrão de `sec_company.php`.
- **Resolução de `resource_id` e `dataset_as_of`:**
  - `GET https://data.gov.au/data/api/3/action/package_show?id=asic-companies` (cache local `GRID402_PRIVATE_DIR/abn_asic_resource_cache.json` por `86400s`).
  - Seleciona o recurso ativo com `format === 'CSV'` e `datastore_active === true`, capturando `id` e `last_modified` (`dataset_as_of`).
  - Se a chamada subsequente a `datastore_search` falhar com HTTP `404` (rotação semanal de terça-feira), invalida o cache de metadata uma vez, re-consulta `package_show` e repete a busca.
- **Consulta por Filtro Exato:**
  - `GET https://data.gov.au/data/api/3/action/datastore_search?resource_id={id}&filters={"ABN":"..."}` (ou `{"ACN":"..."}`) com timeout `connect=3s`, `total=8s`.
  - Cache local por chave normalizada (`abn_{11d}.json` ou `acn_{9d}.json`) em `GRID402_PRIVATE_DIR/abn_cache/` com TTL `86400s`.
- **Normalização de Saída HTTP 200:**
  - **Quando encontrado na ASIC** (priorizando registro com `Current Name Indicator === "Y"` ou o mais recente):
    - `service`: `'abn'`, `status`: `'UP'`, `found`: `true`, `query`: `['abn' => ..., 'acn' => ...]`, `entity`: `['abn', 'acn', 'company_name', 'current_name', 'type', 'class', 'sub_class', 'status', 'registration_date', 'deregistration_date', 'previous_state', 'state_registration_number']`, `gst_available`: `false`, `dataset_as_of`, `source`: `'Australian Securities and Investments Commission (ASIC) Company Dataset via data.gov.au'`, `legal_license`: `'Creative Commons Attribution 3.0 Australia (CC BY 3.0 AU)'`, `legal_disclaimer`: aviso de atribuição à ASIC e ausência de endosso governamental, `data_protection_compliance`: `'Zero PII (Corporate Companies Only — ASIC Company Register excludes Sole Traders)'`.
  - **Quando checksum é válido mas não consta na base ASIC:**
    - Retorna **HTTP 200** com `found: false`, `reason: 'not_in_asic_company_dataset'`, `note: 'ABN/ACN passed check-digit validation, but is not listed in the ASIC Company Dataset. This ABN may belong to a non-company entity (sole trader, partnership, or trust) which is intentionally outside this company-only registry.'`, `gst_available: false`, `dataset_as_of` e mesmos campos de licença/proveniência.
  - **Falha Upstream sem Cache (`HTTP 503`):** Fail-Closed com código `503` para acionar estorno automático no Session Pass e abortar `/settle` x402.
- **Prévia HTTP 402 (`grid402_preview_abn`):** retorna `{ 'identifier': ..., 'registry': 'ASIC Company Dataset (data.gov.au)', 'verification_status': 'CHECK_DIGIT_VALID_LOCKED', 'gst_available': false }`.

---

## 3. Extensão Austrália DFAT no `/api/v1/ofac` (`sanctions_index.php`, `ofac.php`, `sync_sanctions.php`)

### 3.1. Leitura de `.xlsx` Sem Dependência Obrigatória de `ZipArchive`
- No ambiente Windows local `ZipArchive` não está habilitado; na Hostinger pode variar conforme perfil PHP.
- Implementar helper `grid402_sanctions_extract_xlsx_entries(string $xlsxPath, array $wantedPaths)`:
  1. Se `class_exists('ZipArchive')`, extrai `xl/sharedStrings.xml` e `xl/worksheets/sheet1.xml` diretamente.
  2. Caso contrário, lê o arquivo ZIP em PHP puro localizando o *Central Directory* (`PK\x01\x02`) / *Local File Header* (`PK\x03\x04`) e descomprimindo entradas `method=8` via `gzinflate()` (já nativo do núcleo `zlib` do PHP).
- Parseia `sharedStrings.xml` e as linhas da planilha (`sheet1.xml` via `XMLReader` / `SimpleXMLElement`), mapeando os cabeçalhos dinamicamente (`Reference`, `Name of Individual or Entity`, `Type`, `Name Type`, `Committees`, `Control Date`, etc.).

### 3.2. Filtro Rigoroso `Entity-Only` e Retrocompatibilidade
- **Regra inegociável:** somente linhas onde `strtolower(trim($type)) === 'entity'` são indexadas (`ofac`/`sanctions_index`). Linhas `Individual` (ou vazias) são **descartadas** na ingestão e nunca entram no índice nem em respostas.
- Agrupamento por `Reference` combinando `Primary Name` e `Alias` / `aka` para evitar duplicatas e alimentar os mesmos buckets de tokens usados para OFAC/ONU/UE/UK.
- Identificador de fonte: `'source' => 'au_dfat'`, `'source_label' => 'Australia DFAT Consolidated List (Entities Only)'`.
- **Retrocompatibilidade em `ofac.php`:**
  - Mantém todos os campos existentes (`sanctioned`, `risk_level`, `compliance_decision`, `matched_lists`, `lists_checked`, `dataset_metadata`, `onchain_profile`, `source`, `legal_license`, `legal_disclaimer`, `data_protection_compliance`).
  - Adiciona `'Australia DFAT Consolidated List (Entities Only)'` a `lists_checked` quando o índice oficial inclui DFAT (ou está sincronizado), inclui `'CC BY 4.0 Australia DFAT'` em `legal_license`, e expõe o objeto adicional:
    ```php
    'dfat_scope' => [
        'included' => true,
        'individuals_excluded' => true,
        'license' => 'CC BY 4.0 (Commonwealth of Australia / DFAT)',
    ]
    ```
- **Isolamento de Falha no Sync (`sync_sanctions.php`):**
  - Download de `https://www.dfat.gov.au/sites/default/files/Australian_Sanctions_Consolidated_List.xlsx` com `User-Agent: Grid402/3.10 (+https://grid402.online)` e `CURLOPT_TIMEOUT => 20`.
  - Suporte a diretório local de fixtures (`--from-dir` aceitando `au_dfat.xlsx` ou `Australian_Sanctions_Consolidated_List.xlsx`) para testes 100% offline.
  - Se o download da DFAT falhar em produção (ex.: WAF/timeout), reutiliza o arquivo `au_dfat_last_good.xlsx` em cache se existir, registrando `dfat_sync_status: "stale_cache"` ou `"unavailable"` no resumo do sync sem falhar a atualização de OFAC/ONU/UE/UK.

---

## 4. Regras de Higiene de Manifestos e Governança

1. **Proibição de `&` em manifestos e READMEs:** manter **zero** ocorrências de `&` em `README.md`, `mcp/README.md`, `integrations/agentkit/README.md`, `smithery.yaml`, `public_html/llms.txt`, `public_html/llms-full.txt` e `public_html/.well-known/ai-agent.json` (validado por `tests/test_agent_discovery.php`). Usar sempre `and` / `e`.
2. **Proibição da palavra literal `solana` nos 6 manifestos estáticos:** `public_html/pricing.json`, `public_html/openapi.json`, `public_html/llms.txt`, `public_html/llms-full.txt`, `public_html/.well-known/ai-agent.json` e `public_html/.well-known/mcp/server-card.json` não devem conter `solana` (validado por `tests/test_revenue_unblock_change1.php`).
3. **Schemas Bazaar inline sem `$ref`:** todos os metadados `extensions.bazaar` em `public_html/well_known_x402.php` e `public_html/.well-known/x402.json` devem ter `description <= 500` caracteres e zero `$ref` (validado por `scripts/validate_cdp_bazaar.php`).
4. **Proveniência em `public_html/.well-known/trust.json`:** adicionar entrada para `Australian Securities and Investments Commission (ASIC)` (`services: ["abn"]`, `license: "CC BY 3.0 Australia (Corporate entities only)"`) e atualizar a entrada de sanções com `Australia DFAT Consolidated List` (`CC BY 4.0`, escopo `PJ and Crypto`).
