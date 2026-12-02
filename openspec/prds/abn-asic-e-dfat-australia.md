# PRD — Expansão Austrália/APAC: Consulta Corporativa ASIC (`/api/v1/abn`) e Sanções DFAT no `/api/v1/ofac`

**Versão alvo:** v3.10.0  
**Data:** 2026-12-02  
**Status:** Em especificação (aguardando aprovação OpenSpec)  
**Responsável:** Grid402 Network Intelligence  

---

## 1. Contexto e Objetivo

O Grid402 já cobre identificação e compliance corporativo no **Brasil** (`CNPJ`, `Simples`, `Dossiê 360º`), **Estados Unidos** (`SEC EDGAR`) e **Escopo Global** (`GLEIF LEI`, `OFAC SDN / ONU / UE FSFi / UK OFSI`). Além disso, o catálogo completo suporta pagamentos multi-moeda via HTTP x402 v2 em **USDC** (Base, Polygon, Arbitrum, Solana) e **CAUD** (Cloud AUD via Permit2 na Polygon), estando listado no registro oficial `accepted.json` (OpenAgentBoard / Cloudfloat).

Para consolidar a cobertura na **Austrália / região APAC** — atendendo tanto agentes que operam em CAUD quanto pagantes globais em USDC, Session Pass e MCP — este PRD especifica duas entregas de alto valor com esforço enxuto e segurança jurídica total:

1. **Novo endpoint `GET /api/v1/abn`**: consulta corporativa australiana (ABN e ACN) sobre o **ASIC Company Dataset** oficial via API CKAN do `data.gov.au`.
2. **Expansão do `GET /api/v1/ofac` para 5 blocos oficiais**: inclusão da **Australian Sanctions Consolidated List (DFAT)** com filtro estrito de pessoas jurídicas (`Entity` apenas).

---

## 2. Premissas Jurídicas e de Privacidade (Inegociáveis)

1. **100% Dados Públicos Oficiais com Uso Comercial Permitido:**
   - **ASIC Company Dataset (`data.gov.au/data/dataset/asic-companies`)**: publicado sob licença **Creative Commons Attribution 3.0 Australia (CC BY 3.0 AU)** (`http://creativecommons.org/licenses/by/3.0/au/`). Permite reprodução, adaptação e uso comercial mediante atribuição explícita à *Australian Securities and Investments Commission (ASIC)* e declaração de ausência de endosso governamental.
   - **DFAT Consolidated List (`dfat.gov.au/sites/default/files/Australian_Sanctions_Consolidated_List.xlsx`)**: publicado pelo *Department of Foreign Affairs and Trade (DFAT)* sob licença **Creative Commons Attribution 4.0 International (CC BY 4.0)**. Permite uso comercial mediante atribuição explícita (*"Licensed from the Commonwealth of Australia under a Creative Commons Attribution 4.0 International Licence"*) e sem endosso governamental.
2. **Política Estrita Entity-Only / Zero-PII (LGPD, GDPR e Privacy Act 1988):**
   - O **ASIC Company Dataset** contém **exclusivamente empresas registradas** (*companies*); não há registros de *Sole Traders* (pessoas físicas), eliminando risco de exposição de nomes civis de indivíduos por design.
   - Na **DFAT Consolidated List**, a ingestão no índice particionado (`sanctions_index.php`) **deve importar exclusivamente registros `Type = Entity`**, descartando integralmente indivíduos (`Type = Individual`), mantendo o escopo `legal_entities_and_crypto_addresses_only` declarado em `public_html/.well-known/trust.json`. A resposta do `/api/v1/ofac` deve sinalizar explicitamente `individuals_excluded: true` no bloco DFAT para que nenhum agente interprete limpeza de entidade como triagem de pessoas físicas.
3. **Fail-Closed HTTP 503 e Zero Fallbacks Sintéticos:**
   - Em caso de falha da API oficial (`data.gov.au`) sem entrada em cache válido, o sistema retorna **HTTP 503** pré-cobrança (estorno automático em Session Pass / sem `/settle` no x402).
   - Toda resposta HTTP 200 inclui `_meta` (`source_category: "official_open_data"`) e assinatura criptográfica ECDSA `_oracle_proof`.

---

## 3. Escopo (O que entra na v1)

### 3.1. Novo Serviço `GET /api/v1/abn` (`0.0100 USDC` / 2 créditos / `10000` raw / `0.0150 CAUD`)
- **Rota única canônica:** `GET /api/v1/abn` aceitando `?abn=` (11 dígitos) ou `?acn=` (9 dígitos), sem criar rotas duplicadas no catálogo (`/api/v1/au-entity` não será exposta).
- **Descrição orientada à descoberta:** incluir palavras-chave `ABN, ACN, ASIC, company register, GST` na descrição do catálogo/Bazaar/MCP para garantir match semântico em buscas.
- **Validação Matemática Local Pré-Cobrança (`HTTP 400`):**
  - Sanitização removendo espaços, hífens e pontos.
  - Verificação oficial do dígito verificador do **ABN** (11 dígitos, subtração de `1` no 1º dígito, pesos `[10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19]`, resto módulo `89 == 0`).
  - Verificação oficial do dígito verificador do **ACN** (9 dígitos, pesos `[8, 7, 6, 5, 4, 3, 2, 1]`, `(10 - (soma % 10)) % 10 == dígito 9`).
  - Números malformados ou com dígito verificador inválido falham instantaneamente com **HTTP 400** antes de qualquer desafio `402` ou consulta upstream.
- **Integração CKAN `data.gov.au` + Cache Zero-DB (24h):**
  - Resolução dinâmica do `resource_id` ativo e da data de publicação (`dataset_as_of`) via `GET https://data.gov.au/data/api/3/action/package_show?id=asic-companies` (cache local de `86400s` em `GRID402_PRIVATE_DIR`).
  - Consulta exata por filtro via `GET https://data.gov.au/data/api/3/action/datastore_search?resource_id={id}&filters={...}` (`{"ABN":"..."}` ou `{"ACN":"..."}`) com cache local por chave normalizada de `86400s`.
- **Tratamento Honesto de Lacuna de Cobertura (Non-Company Entities):**
  - Se o ABN/ACN tiver checksum válido, mas não constar no dataset de empresas da ASIC, retornar **HTTP 200** com:
    - `found: false`
    - `reason: "not_in_asic_company_dataset"`
    - `note`: explicação clara de que o ABN válido pode pertencer a uma entidade não-corporativa (*sole trader, partnership ou trust*) não listada no registro de empresas da ASIC (evitando falso positivo de "fornecedor falso").
  - Sempre incluir `dataset_as_of`, `gst_available: false` (explicitando que status de GST não está incluído nesta v1 ASIC), `legal_license` (`CC BY 3.0 AU`) e atribuição à ASIC.
- **Paridade Completa no Hub (`31 -> 32` serviços, `33 -> 34` tools MCP):**
  - Registro em `config.php`, `index.php` (`$validApiEndpoints`, `$isTwoCreditTier`, roteamento, `slowMovingApis` TTL 24h), `x402.php` (`grid402_bazaar_service_metadata`), `services/batch.php` (`10000` raw), `collector.php`, `catalog.php`, `agents.php`, `admin.php`, `includes/admin_cockpit_view.php`, `assets/js/i18n.js`.
  - MCP HTTP (`public_html/mcp.php`) e pacote npm (`mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs`, `mcp/README.md`).
  - Manifestos e documentação: `public_html/.well-known/{x402.json,ai-agent.json,mcp.json,mcp/server-card.json,trust.json}`, `public_html/{openapi.json,pricing.json,llms.txt,llms-full.txt}`, `README.md`, `CHANGELOG.md`, `scripts/generate_rapidapi_openapi.mjs` e `scripts/bazaar_seed.mjs`.

### 3.2. Expansão do `GET /api/v1/ofac` com Austrália DFAT (5º Bloco Oficial)
- **Tarifa inalterada:** mantém `0.0200 USDC` / 4 créditos / `20000` raw / `0.0300 CAUD`.
- **Retrocompatibilidade:** preserva integralmente a estrutura atual de resposta do `/api/v1/ofac`, adicionando a DFAT como 5ª lista verificada (`Australia DFAT Consolidated List (Entities Only)`) e o campo informativo `dfat_scope`:
  ```json
  {
    "included": true,
    "individuals_excluded": true,
    "license": "CC BY 4.0 (Commonwealth of Australia)"
  }
  ```
- **Ingestão `.xlsx` Leve (`sanctions_index.php` + `sync_sanctions.php`):**
  - Baixa `https://www.dfat.gov.au/sites/default/files/Australian_Sanctions_Consolidated_List.xlsx` (~1,3 MB).
  - Extrai `xl/sharedStrings.xml` e `xl/worksheets/sheet1.xml` usando `ZipArchive` quando disponível ou leitor ZIP em PHP puro como fallback determinístico (sem depender de extensões opcionais).
  - Filtra estritamente registros em que a coluna `Type` corresponde a `Entity` (ignorando `Individual`), indexando nome primário e aliases no motor de tokens já existente.
  - **Isolamento de falhas (WAF/Timeout):** se o download da DFAT falhar durante o cron `sync_sanctions.php`, o sincronizador preserva o último índice/dados DFAT válidos em disco (ou registra status degradado da DFAT) sem abortar nem invalidar os outros 4 blocos oficiais (OFAC, ONU, UE, UK).
- **Atualização de Descoberta:** atualizar descrição de `/api/v1/ofac` nos manifestos, `trust.json` e tool `grid402_ofac` no MCP para incluir explicitamente `"Includes Australia (DFAT Consolidated List, entities only)"`.

---

## 4. Fora de Escopo (Explicitamente)

- **ABR Web Services (`abr.business.gov.au`) com GUID** para status de **GST em tempo real** e cobertura de *Sole Traders / Trusts / Partnerships* (planejado para v2 sob demanda caso `/api/v1/abn` apresente tração real).
- **Ingestão local do `ABN Bulk Extract`** do `data.gov.au` (2 arquivos ZIP totalizando >1 GB compactado e ~6–8 GB XML, sem `datastore_active`).
- **RBA Cash Rate** ou outros indicadores macroeconômicos australianos (baixa frequência de atualização e demanda pay-per-call irrelevante).

---

## 5. Critérios de Sucesso e Métricas

1. **Descoberta e Listagem:** `/api/v1/abn` retorna HTTP `402` anunciando `10000` raw (`0.0100 USDC`) e `1500000` (`0.0150 CAUD` Permit2 na Polygon), apto a entrar no `accepted.json` (OpenAgentBoard) e no catálogo CDP Bazaar.
2. **Precisão e Segurança:**
   - 100% dos ABNs/ACNs com dígito verificador inválido rejeitados em `<5ms` com HTTP `400` sem bater na rede externa.
   - Zero exposição de PII: zero registros `Individual` importados da DFAT; zero *Sole Traders* na fonte ASIC.
3. **Qualidade e Regressão:**
   - Suíte offline determinística (`tests/test_au_abn_and_dfat.php`) passando 100%.
   - Zero violações nos testes de higiene de manifestos (`test_agent_discovery.php` sem `&`; `test_revenue_unblock_change1.php` sem literal `solana` nos 6 manifestos estáticos; `scripts/validate_cdp_bazaar.php` sem `$ref` e com descrições `<= 500` chars).

---

## 6. Riscos e Mitigações

| Risco | Impacto | Mitigação |
|---|---|---|
| **Mudança semanal do `resource_id` na ASIC (`data.gov.au`)** | Quebra da consulta `datastore_search` toda terça-feira | Resolver o `resource_id` ativo dinamicamente via `package_show?id=asic-companies` (cache 24h) e invalidar/atualizar em erro 404 do resource |
| **WAF / bloqueio de `dfat.gov.au` na Hostinger** | Falha na atualização automática da 5ª lista de sanções | Enviar `User-Agent` compatível, timeout controlado, isolar falha da DFAT no `sync_sanctions.php` preservando cópia anterior válida sem afetar OFAC/ONU/UE/UK |
| **Ausência da extensão `ZipArchive` em alguns ambientes PHP** | Falha ao ler `.xlsx` da DFAT | Implementar fallback leve em PHP puro (`gzinflate` + parser de Central Directory/Local File Header ZIP) além de `ZipArchive` |
| **Falsos positivos de "fornecedor inexistente" para Sole Traders** | Agente comprador rejeitar fornecedor legítimo não-company | Retornar `found: false` + `reason: "not_in_asic_company_dataset"` + `note` orientativa explícita e `dataset_as_of` |
| **Quebra dos testes de higiene dos manifestos (`&` / `solana` / `$ref`)** | Regressão no CI / validação Bazaar | Seguir estritamente as regras de redação (usar `and`/`e` no lugar de `&`, omitir literal `solana` nos 6 manifestos estáticos, schemas inline) e validar com os scripts do projeto |
