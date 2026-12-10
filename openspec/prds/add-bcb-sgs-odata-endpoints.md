# PRD: Novos Endpoints BCB SGS OData (`bcb-sgs`, `inflation-br` e `macro-br`)

**Status:** Em planejamento (Aguardando aprovação OpenSpec)  
**Data:** 2026-12-10  
**Autor:** Thiago Campos + Agente  
**Referências oficiais:** Nota BCB nº 21351 e Comunicado BCB nº 46.468 (09/12/2026)

---

## 1. Contexto e problema

Em **09/12/2026**, o Banco Central do Brasil (BCB) publicou a **Nota nº 21351** e o **Comunicado nº 46.468**, anunciando:
1. O lançamento da nova plataforma do **Sistema Gerenciador de Séries Temporais (SGS)** com interface **API OData** (`https://www3.bcb.gov.br/sgspub/rest/odata`, documentação Swagger em `https://www3.bcb.gov.br/sgspub/rest/odata-docs`) a partir de **15/12/2026**.
2. A **desativação definitiva** do serviço web legado baseado em **SOAP** (`FachadaWSSGS.wsdl`) em **15/01/2027**, dando às instituições e desenvolvedores uma janela curta de ~30 dias para migração.

No **Grid402** (`https://grid402.online`), o catálogo atual possui **32 serviços** (`public_html/config.php`) e **34 ferramentas MCP** (`mcp/tools.mjs` / `public_html/mcp.php`), sendo que apenas `/api/v1/indicators` consome o SGS diretamente (restrito a Selic, CDI e IPCA via `api.bcb.gov.br/dados/serie/bcdata.sgs.*`). Há uma oportunidade clara de:
- Atender **desenvolvedores, fintechs e ERPs brasileiros** que precisam substituir integrações SOAP legadas por REST/JSON moderno, cacheado e previsível;
- Atender **agentes autônomos e LLMs** (via MCP + HTTP x402 USDC + `_oracle_proof`) que precisam tanto de acesso flexível a qualquer série do SGS quanto de pacotes temáticos prontos sem precisar conhecer dezenas de códigos numéricos.

---

## 2. Objetivos

- Lançar **3 novos micro-serviços** no catálogo oficial do Grid402 (elevando de **32 para 35 serviços** e de **34 para 37 ferramentas MCP**):
  1. `GET /api/v1/bcb-sgs` (`grid402_bcb_sgs`) — consulta genérica por código de série SGS;
  2. `GET /api/v1/inflation-br` (`grid402_inflation_br`) — bundle curado de inflação e reajustes (IPCA, INPC, IGP-M, IGP-DI);
  3. `GET /api/v1/macro-br` (`grid402_macro_br`) — bundle curado macroeconômico e de crédito (IBC-Br, TR, Reservas Internacionais, Taxa Média de Juros e Inadimplência SFN).
- Adotar precificação de **penetração agressiva** na escala oficial `v2_5000`: **1 crédito (`0.0050 USDC` / `5.000 raw units`)** para todos os 3 novos endpoints.
- Construir um **cliente unificado (`public_html/services/bcb_sgs_client.php`)** com *Adapter Pattern*: **Driver Primário OData** (ativável via feature flag/variável de ambiente após validação do Swagger em 15/12/2026) + **Driver Fallback Automático REST** (`api.bcb.gov.br`).
- Atualizar internamente `/api/v1/indicators` para utilizar o cliente unificado mantendo **100% de retrocompatibilidade** do contrato JSON atual (`schema_version: 2`).

---

## 3. Não objetivos (fora de escopo)

- Criação de novas páginas HTML de calculadora ou guia interativo de migração SOAP→REST no site (poderá ser avaliado em fase futura).
- Consultas multi-série em lote na mesma requisição em `/api/v1/bcb-sgs` (o endpoint aceita estritamente **1 série por chamada** para proteger latência e tamanho de payload).
- Persistência em banco de dados SQL (o Grid402 opera estritamente em arquitetura **Zero-DB** sobre JSON atômico + `flock`).
- Geração de valores sintéticos ou estimados quando os upstreams do BCB e o cache local estiverem indisponíveis.

---

## 4. Público-alvo e personas

- **Agente Autônomo / LLM (via MCP ou HTTP x402):** consome indicadores econômicos brasileiros em pipelines de decisão financeira, análise de risco ou contratos inteligentes, exigindo JSON normalizado, metadados `_meta` e assinatura criptográfica ECDSA `secp256k1` (`_oracle_proof`).
- **Desenvolvedor / Fintech / ERP Brasileiro:** busca substituir chamadas SOAP legadas do BCB (`FachadaWSSGS.wsdl`) até 15/01/2027 por uma API REST confiável com cache resiliente, acessível via Session Pass (Pix/USDC/Cartão) ou RapidAPI.

---

## 5. Histórias de usuário

- **US01:** Como **agente de IA ou desenvolvedor**, quero consultar qualquer série numérica do BCB SGS via `GET /api/v1/bcb-sgs?series=432&last=12` (ou por janela `start` e `end`) com limite seguro e assinatura `_oracle_proof`, para obter séries históricas padronizadas sem lidar com SOAP ou OData bruto.
- **US02:** Como **sistema financeiro ou de reajuste contratual**, quero consultar `GET /api/v1/inflation-br` e receber em 1 única chamada IPCA, INPC, IGP-M e IGP-DI (variação mensal e acumulado em 12 meses), para calcular correções monetárias sem memorizar códigos SGS.
- **US03:** Como **analista ou agente macroeconômico**, quero consultar `GET /api/v1/macro-br` e receber em 1 única chamada IBC-Br, TR, Reservas Internacionais, Taxa Média de Juros e Inadimplência do SFN, para avaliar o cenário macro e de crédito brasileiro.
- **US04:** Como **consumidor atual de `/api/v1/indicators`**, quero que o endpoint continue devolvendo exatamente o mesmo schema JSON, beneficiando-se automaticamente da nova camada resiliente OData + REST fallback.

---

## 6. Requisitos funcionais

| ID | Requisito | Prioridade |
|---|---|---|
| **RF01** | **Cliente Unificado `public_html/services/bcb_sgs_client.php`:** implementar *Adapter Pattern* com Driver Primário **BCB SGS OData** (controlado por `GRID402_BCB_SGS_ODATA_ENABLED` + `GRID402_BCB_SGS_ODATA_BASE_URL` + `GRID402_BCB_SGS_ODATA_PATH_TEMPLATE`) e Driver Fallback Automático **BCB SGS REST** (`https://api.bcb.gov.br/dados/serie/bcdata.sgs.{id}/dados/...`), com suporte a transporte HTTP mockado offline (`$GLOBALS['grid402_bcb_sgs_http_transport']`). | Must |
| **RF02** | **Endpoint `GET /api/v1/bcb-sgs` (`public_html/services/bcb_sgs.php` — 1 crédito / `0.0050 USDC`):** aceitar `series` (inteiro positivo obrigatório), `last` (`1..120`, padrão `12`) ou `start` + `end` (`YYYY-MM-DD`, janela máxima de 5 anos e teto de `120` pontos); validar parâmetros antes da cobrança (retornando HTTP `400` em entrada inválida); cache por chave em `private_data/sgs_cache/` com TTL `3600s` (1h) e eviction por *mtime* (LRU) com teto configurável (`500` arquivos); `stale-if-error` transparente (`stale: true`) e fail-closed HTTP `503` sem cobrança quando sem cache e sem upstream. | Must |
| **RF03** | **Endpoint `GET /api/v1/inflation-br` (`public_html/services/inflation_br.php` — 1 crédito / `0.0050 USDC`):** agregar **IPCA** (`433`), **INPC** (`188`), **IGP-M** (`189`) e **IGP-DI** (`190`) com variação mensal (`%`), acumulado 12 meses composto calculado e mês de referência; cache TTL `21600s` (6h); `stale-if-error` e fail-closed HTTP `503` sem cobrança (zero valores sintéticos). | Must |
| **RF04** | **Endpoint `GET /api/v1/macro-br` (`public_html/services/macro_br.php` — 1 crédito / `0.0050 USDC`):** agregar **IBC-Br dessazonalizado** (`24363`), **Taxa Referencial TR** (`226`), **Reservas Internacionais** (`13621`), **Taxa Média de Juros — Total** (`20714`) e **Inadimplência SFN — Total** (`21082`); cache TTL `21600s` (6h); tolerância parcial controlada (mínimo de séries nucleares exigido conforme `design.md`, sinalizando séries ausentes explicitamente) + `stale-if-error` + fail-closed HTTP `503`. | Must |
| **RF05** | **Upgrade interno retrocompatível de `public_html/services/indicators.php`:** manter 100% intacto o contrato `schema_version: 2`, delegando a busca das séries `432`, `1178`, `4389` e `433` ao `bcb_sgs_client.php` (OData → REST → BrasilAPI fallback). | Must |
| **RF06** | **Porteiro x402, Segurança e Proveniência:** integrar os 3 endpoints em `public_html/index.php` com preço `1` crédito (`5000 raw units`), teasers estáticos HTTP `402` (sem consultar upstream nem vazar valores reais), `Idempotency-Key`, Spend Controls do Session Pass, ponte RapidAPI (`X-RapidAPI-Proxy-Secret`), `_meta` e assinatura ECDSA `_oracle_proof`. | Must |
| **RF07** | **Paridade MCP (34 → 37 ferramentas):** adicionar `grid402_bcb_sgs`, `grid402_inflation_br` e `grid402_macro_br` em `public_html/mcp.php`, `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs`, `public_html/.well-known/mcp.json` e `public_html/.well-known/mcp/server-card.json`. | Must |
| **RF08** | **Catálogo, Telemetria e Descoberta:** atualizar `public_html/config.php` (32 → 35 serviços), `public_html/collector.php` (`35/35 UP`), `public_html/catalog.php`, `public_html/trust.php`, `public_html/openapi.json`, `public_html/llms.txt`, `public_html/llms-full.txt`, `README.md` (sem o caractere `&`) e `scripts/verify_storage_integrity.php`. | Must |
| **RF09** | **Configurabilidade em `.env.example`:** documentar `GRID402_BCB_SGS_ODATA_ENABLED`, `GRID402_BCB_SGS_ODATA_BASE_URL`, `GRID402_BCB_SGS_ODATA_PATH_TEMPLATE` e `GRID402_BCB_SGS_CACHE_MAX_FILES` (`500`). | Should |
| **RF10** | **Suíte de Testes Offline e Homologação:** criar `tests/test_bcb_sgs_endpoints.php` cobrindo cliente unificado (OData + fallback REST), `bcb-sgs` (sucesso, HTTP 400, eviction 500 arquivos, `stale-if-error`, `503`), `inflation-br`, `macro-br`, retrocompatibilidade de `indicators`, teasers 402 e paridade MCP/CI. | Must |

---

## 7. Requisitos não funcionais

- **Zero-DB & Atomicidade:** toda persistência de cache usa `grid402_atomic_write()` (`.tmp.` + `rename()`) em `private_data/`, sem SQL.
- **Compatibilidade PHP:** código compatível com PHP 8.1+ (CLI local e LiteSpeed Hostinger) sem depender de `mbstring` (`preg_match('//u', ...)`).
- **Performance & SLA (`99.5%`):** `collector.php` deve permanecer `< 400ms` (verificação leve de cache/saúde sem disparos bloqueantes em série); timeouts curtos por requisição HTTP (`<= 4s`).
- **Licença & Dados Abertos:** todos os dados provêm de Dados Abertos Governamentais (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016).
- **Custo de Infraestrutura:** R$ 0 (APIs públicas oficiais do BCB).

---

## 8. Fluxos e UX (API / MCP)

- **Fluxo Normal (Cache Miss / Upstream OK):** Cliente/Agente chama `/api/v1/<endpoint>` com `X-Payment` válido → `bcb_sgs_client.php` consulta OData (se habilitado) ou REST → grava cache atômico → injeta `_meta` + `_oracle_proof` → retorna HTTP `200`.
- **Fluxo Degradado (`stale-if-error`):** Upstream OData e REST falham → se houver cache em disco válido para a chave/bundle, retorna HTTP `200` com `cached: true`, `stale: true` e `stale_warning` explícito; se não houver cache, retorna HTTP `503` *fail-closed* sem debitar créditos.
- **Fluxo Teaser HTTP 402:** Chamada sem pagamento retorna HTTP `402` com `accepts` (x402 v2), `preview` estático mascarado e `locked_fields` (sem tocar no BCB).
- **Fluxo Validação HTTP 400 (`bcb-sgs`):** Parâmetros inválidos (`series` ausente/não numérico, `last > 120`, janela `start`/`end > 5 anos`) são rejeitados com HTTP `400` antes de qualquer débito no Session Pass.

---

## 9. Métricas de sucesso

- `35/35 UP` no `/status` (`summary_free.json`) e `scripts/verify_storage_integrity.php`.
- `37` ferramentas MCP sincronizadas entre stdio (`mcp/`), HTTP Streamable (`public_html/mcp.php`) e `.well-known/mcp*.json`.
- `100%` dos testes PHP, `node mcp/test_mcp.mjs` e `openspec validate --all --strict` passando sem erros.
- Zero ocorrências do caractere `&` em `README.md`, `mcp/README.md`, `integrations/agentkit/README.md` e `smithery.yaml`.
- Driver OData homologado contra o Swagger oficial (`https://www3.bcb.gov.br/sgspub/rest/odata-docs`) após **15/12/2026**.

---

## 10. Riscos, dependências e premissas

- **Schema exato da API OData indisponível até 15/12/2026:** *Mitigação:* Adapter Pattern com `GRID402_BCB_SGS_ODATA_ENABLED=false` por padrão até validação contra `odata-docs` em 15/12/2026, operando imediatamente com o driver REST oficial e virando a chave via `.env` sem reescrever os endpoints.
- **Oscilação / timeout dos servidores do BCB:** *Mitigação:* cache atômico em disco + `stale-if-error` + fail-closed `503` sem cobrança.
- **Crescimento ilimitado de arquivos em `private_data/sgs_cache/`:** *Mitigação:* política de eviction automática por *mtime* respeitando o teto de `500` arquivos.

---

## 11. Questões em aberto

- **Pós-15/12/2026:** Validar as entidades, parâmetros `$filter`/`$top`/`$orderby` e eventuais *rate limits* no Swagger oficial `https://www3.bcb.gov.br/sgspub/rest/odata-docs` para ajustar `GRID402_BCB_SGS_ODATA_PATH_TEMPLATE` e ativar `GRID402_BCB_SGS_ODATA_ENABLED=true`.
