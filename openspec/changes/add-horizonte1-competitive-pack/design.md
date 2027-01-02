# Design

## Context

Veja `proposal.md` (Why / What Changes) para a motivação competitiva. Hoje o Grid402 (`v3.11.0`) opera em Hostinger (LiteSpeed PHP 8.1+, Zero-DB JSON + `flock()`), com **37 serviços / 39 tools MCP**, checkout híbrido Pix (Mercado Pago) + Stripe USD + x402 v2 multi-chain, motor de índice local CGU/MTE (`public_html/services/cgu_index.php`, `mte_lista_suja_index.php`), cliente unificado BCB SGS (`public_html/services/bcb_sgs_client.php`), política *fail-closed* (`HTTP 503` pré-cobrança) e `grid402_legal_identity()` em `public_html/config.php`.

Restrições obrigatórias do projeto:
- Arquitetura **Zero-DB** (JSON atômico em `GRID402_PRIVATE_DIR` com `grid402_atomic_write()` ou `fopen('c+')` + `flock(LOCK_EX)` + `grid402_read_locked_json_strict()` / `grid402_write_locked_json()`).
- Nunca segurar dois locks de arquivo simultaneamente.
- Sem dependência obrigatória de `mbstring`.
- Proibido usar o caractere `&` em `README.md`, `mcp/README.md`, `integrations/agentkit/README.md` e `smithery.yaml`.
- Paridade estrita entre `config.php`, `collector.php`, `index.php`, `batch.php`, `catalog.php`, `trust.php`, `mcp.php`, `mcp/`, `.well-known/*.json`, `openapi.json`, `llms*.txt` e testes.

## Goals / Non-Goals

**Goals:**
- Adicionar 6 APIs públicas Zero-PII/Entity-Only sem CAPTCHA com latência sub-20ms em cache local e HTTP 503 fail-closed sem cobrança.
- Reaproveitar `cgu_index.php` e `bcb_sgs_client.php` existentes evitando código duplicado.
- Criar motor reutilizável `first_topup_promo.php` acoplado a `mercadopago.php` e `stripe.php` sem quebrar fluxos legados nem misturar com `promo_pass.php` (cupons 100% gratuitos).
- Criar `apis_lovable.php` e atualizar `comparar.php` seguindo rigorosamente SEO/AEO e honestidade editorial sem citação nominal de concorrentes.
- Isolar renderização condicional do rodapé institucional em `footer_helper.php` preservando `grid402_legal_identity()` intacto para `/terms`, `/privacy`, `/cookies` e `/dpa`.

**Non-Goals:**
- Não implementar bypass de WAF/CAPTCHA (TCU direto com bloqueio, FGTS Caixa, SUFRAMA).
- Não persistir texto bruto de `cnj-extract` nem e-mail/IP em texto claro em `first_topup_promo.json`.
- Não alterar `grid402_legal_identity()` de modo que quebre a spec `legal-compliance-governance`.
- Não introduzir dependências Composer ou npm novas.

## Decisions

### 1. Estratégia de fontes e índices para as 3 APIs regulatórias (`tcu-inidoneos`, `cvm-participants`, `bcb-proibidos`)
- **TCU (`public_html/services/tcu_inidoneos.php`):** o portal direto de certidões do TCU impõe WAF restritivo; porém o Portal da Transparência consolida sanções art. 46 do TCU dentro do **CEIS**. A implementação primária filtra registros cuja fonte/órgão sancionador contenha `TCU` dentro de `cgu_ceis_cnep_index.json` (com cache e `dataset_as_of` real), e aceita URL aberta alternativa opcional via `GRID402_TCU_OPEN_DATA_URL` (quando habilitada, sincronizada pelo `sync_sanctions.php`). Alternativa descartada: *scraping* do portal de certidões (frágil e propenso a bloqueio).
- **CVM (`public_html/services/cvm_participants.php`):** baixa `https://dados.cvm.gov.br/dados/CIA_ABERTA/CAD/DADOS/cad_cia_aberta.csv` no `sync_sanctions.php` (com suporte a `$GLOBALS['grid402_cvm_http_transport']` em testes), converte `latin-1` para UTF-8 com `iconv('ISO-8859-1', 'UTF-8//IGNORE', ...)` (fallback byte-a-byte se `iconv` ausente), normaliza CNPJ (14 dígitos) e grava `private_data/sanctions_index/cvm_participants_index.json` atomicamente. Em `?fresh=1`, tenta refresh respeitando timeout curto (4s); em falha sem índice válido, retorna HTTP 503.
- **BCB QGP/QGI (`public_html/services/bcb_proibidos.php`):** consulta `https://olinda.bcb.gov.br/olinda/servico/Gepad_QuadrosGeraisInternet/versao/v1/odata/QuadroGeralProibidos?$format=json` e `QuadroGeralInabilitados?$format=json` (com `$GLOBALS['grid402_bcb_proibidos_http_transport']` para testes offline). Aplica filtro estrito **Entity-Only**: aceita apenas documentos com exatamente 14 dígitos (CNPJ válido); qualquer CPF/documento menor ou nulo é descartado incrementando `skipped_pf`. Grava `bcb_proibidos_index.json` atomicamente.
- **Integração `cached` vs `?fresh=1`:** segue exatamente o padrão de `cached-fresh-pricing` (`grid402_request_wants_fresh()` em `config.php` + mapa `$servicePrices` em `index.php` + `quote.modes` em `x402.php`/`index.php`).

### 2. Utilitários rápidos (`cnj-extract`, `monetary-correction`, `ddd-anatel`)
- **`cnj-extract.php`:** suporta `POST` JSON (`{"text": "..."}`) e `GET ?text=...`, limite de `51.200 bytes` (HTTP 413 acima do limite, HTTP 400 se vazio). Regex `/\b(\d{7})-(\d{2})\.(\d{4})\.(\d)\.(\d{2})\.(\d{4})\b/` + validação **Módulo 97-10** usando aritmética de string sem overflow (`mod 97` iterativo dígito a dígito em PHP puro, sem depender de `bcmath`/`gmp`) conforme Resolução CNJ 65/2008 (`resto == 1`). Mapa estático de `J` (`1..9`) e principais tribunais `TR` (STF/STJ/TRF/TRT/TRE/TJ estadual) incluído localmente. Zero escrita em disco ou logs (`zero_retention: true`).
- **`monetary-correction.php`:** reaproveita `grid402_bcb_sgs_fetch_series()` de `bcb_sgs_client.php` (`ipca` → 433, `inpc` → 188, `igpm` → 189, `igpdi` → 190, `selic` → 4390, `tr` → 226). Filtra pontos no intervalo mensal `[start_date, end_date]` (com validação `start_date <= end_date` e janela máx. 10 anos / 120 períodos) e calcula fator composto $\prod (1 + v_i / 100)$. Se `start_date == end_date` ou 0 pontos no período em upstream íntegro, retorna aviso explícito; se upstream falhar sem cache, HTTP 503.
- **`ddd-anatel.php`:** lê índice curado `public_html/data/ddd_anatel.json` cobrindo todos os **67 DDDs brasileiros** (11–99), UF, região e municípios principais com código IBGE, além de `dataset_as_of` e `source_authority: "Anatel PGCN + IBGE"`. Suporta `?ddd=`, `?uf=` e `?municipio=` (busca case-insensitive sem acento).

### 3. Enriquecimento não-quebrante de `dossier.php` e `compliance.php`
- Em `compliance.php` e `dossier.php`, chama `grid402_service_tcu_inidoneos`, `grid402_service_cvm_participants` e `grid402_service_bcb_proibidos` em modo `cached` (nunca dispara `?fresh=1` caro automaticamente).
- Grava resultados em `cadastros_status`:
  - `tcu_inidoneos`: `"HIT"` | `"CLEAN"` | `"UNAVAILABLE"`
  - `cvm_participants`: `"REGISTERED"` | `"NOT_FOUND"` | `"UNAVAILABLE"`
  - `bcb_proibidos`: `"HIT"` | `"CLEAN"` | `"UNAVAILABLE"`
- Apenas `HIT` em `tcu_inidoneos` ou `bcb_proibidos` penaliza score/gera alerta `CRITICAL`/`HIGH`; `REGISTERED` na CVM é informativo (`INFO`, pois ser companhia aberta não é sanção!). Falha em qualquer das 3 não derruba a resposta se RFB/CEIS/CNEP estiverem válidos (`UNAVAILABLE` explícito). Preços permanecem `10 cr` (`dossier`) e `6 cr` (`compliance`).

### 4. Motor de bônus de 50% na 1ª recarga + cupons (`first_topup_promo.php`)
- Separado de `promo_pass.php` (que trata apenas passes 100% gratuitos como `MCPTRY50`), garantindo zero regressão.
- Arquivo próprio `GRID402_PRIVATE_DIR/first_topup_promo.json` (lock único `flock(LOCK_EX)`, nunca aninhado com `mp_orders.json` ou `stripe_orders.json`).
- Configuração em `.env`:
  - `GRID402_FIRST_TOPUP_BONUS_ENABLED=false|true` (ativável em produção após deploy).
  - `GRID402_FIRST_TOPUP_COUPONS_JSON` (ex.: `{"BEMVINDO50":{"partner":"organic","max_claims":200,"enabled":true},"CRIADORX":{"partner":"criadorx","max_claims":100,"enabled":true}}`), com fallback de cupom padrão opcional via env.
  - `GRID402_FIRST_TOPUP_DEFAULT_MAX_CLAIMS=200`.
- Regras de elegibilidade estritas:
  - Pacotes elegíveis: `micro` (`50 → 75 cr`), `starter` (`400 → 600 cr`), `pro` (`1200 → 1800 cr`), `fleet` (`6000 → 9000 cr`) no Mercado Pago, e `starter_usd` (`1000 → 1500 cr`) na Stripe.
  - Rejeitados explicitamente: `finance_pack`, qualquer pedido com `topup_token !== ''`, `pro_monthly_usd`, `fleet_monthly_usd` e renovações.
- Fluxo de 2 fases (sem lock duplo):
  1. Na criação do pedido (`mp-pix`, `mp-checkout`, `stripe-checkout`), `grid402_first_topup_reserve()` valida cupom, elegibilidade, teto global (`reserved + redeemed < max_claims`) e deduplicação HMAC (`email_hmac` se e-mail fornecido + `ip_hmac`). Grava reserva `pending` com TTL de 24h e devolve `base_credits`, `bonus_credits` (`(int) floor($base * 0.5)`) e `total_credits`. O pedido (`mp_orders.json` / `stripe_orders.json`) armazena `bonus_credits`, `coupon_code` e `promo_reservation_id`.
  2. Na confirmação do webhook (`approved` / `paid`), o emissor chama `grid402_first_topup_redeem()` (idempotente por `order_id`) **antes/depois** da emissão fora de locks aninhados, emitindo o `pass_g402_...` com `base_credits + bonus_credits` via `raw_usdc_units` ajustado (`total_credits * 5000` ou campo explícito `bonus_credits` na emissão).
  3. Reservas com mais de 24h sem confirmação são expiradas automaticamente no próximo `reserve()` (liberando vaga no teto global).
- Endpoint público de prévia/consulta sem PII: `GET /api/v1/pass/promo-preview?tier=starter&coupon=CRIADORX` para a UI `/pass` e `/apis-para-lovable` exibirem o valor exato (`400 → 600 créditos`) antes do clique.

### 5. Páginas `/apis-para-lovable`, `/comparar-kyb-brasil` e `footer_helper.php`
- **`public_html/services/footer_helper.php`:** função `grid402_render_public_legal_footer(string $lang = 'pt-BR'): string` que lê `grid402_legal_identity()`. Quando `is_placeholder === false`, renderiza `legal_name`, `legal_doc` e `legal_address` escapados com `htmlspecialchars`. Quando `is_placeholder === true`, omite completamente essas linhas, exibindo apenas marca, e-mail de contato (`support_email`) e links `/trust`, `/terms`, `/privacy`, `/cookies`, `/dpa`.
- **`public_html/apis_lovable.php`:** segue o arco editorial da skill `seo-aeo-landing-page-writer` (Hero com H1 + blockquote de definição de 25–40 palavras + CTA Pix com bônus 50%, Problema sem citar o produto, Solução, Tabela de Benefícios, Prova/Métricas reais do Hub, CTA intermediário, Como Funciona em 3 passos com snippets copiáveis para Lovable/Cursor/Bolt/v0/n8n + `npx -y grid402-mcp`, Comparativo honesto com ao menos 1 ponto onde outra abordagem vence, FAQ de 6+ itens < 50 palavras, Sinais de Confiança e CTA final). JSON-LD `SoftwareApplication` + `FAQPage`. Zero menção nominal a concorrentes, zero adjetivos proibidos.
- **`public_html/comparar.php`:** preserva `/comparar`, `/comparar-kyb-brasil` e `/alternativa-sem-mensalidade`, adicionando seção **"Preço Aberto vs. Sob Consulta com CNPJ"** (matriz com entrada mínima, visibilidade de tabela, custo unitário das 6 novas APIs, data de referência e escopo honesto).

## Risks / Trade-offs

- **Risco:** `dados.cvm.gov.br` ou `olinda.bcb.gov.br` lentos durante `sync_sanctions.php`. → **Mitigação:** timeout isolado por fonte (`10s` no sync cron), escrita atômica preservando snapshot anterior válido e registro explícito de status por feed sem derrubar CGU/MTE/OFAC.
- **Risco:** Índice `cgu_ceis_cnep_index.json` sem campo separado identificando órgão sancionador TCU em fixtures antigas. → **Mitigação:** inspecionar campos reais de `cgu_index.php` (`orgao_sancionador` / `registry`) durante a implementação e tolerar variações de nomenclatura (`TCU`, `TRIBUNAL DE CONTAS DA UNIAO`), marcando `UNAVAILABLE` se metadado não existir no índice.
- **Risco:** `bcb-proibidos` receber registro sem campo de documento ou com CPF mascarado. → **Mitigação:** rejeitar tudo que não possuir exatamente 14 dígitos numéricos válidos de CNPJ após sanitização; nunca armazenar nome de pessoa física.
- **Risco:** Fraude no bônus de 50% usando múltiplos e-mails no mesmo IP ou múltiplos IPs no mesmo e-mail. → **Mitigação:** bloquear quando **qualquer um** (`email_hmac` OU `ip_hmac`) já tiver reserva ativa ou resgate na campanha; manter `max_claims` configurável e começar com `GRID402_FIRST_TOPUP_BONUS_ENABLED=false` até ativação intencional no `.env`.
- **Risco:** `stripe.php` / `mercadopago.php` usam `raw_usdc_units` para calcular créditos no `grid402_issue_session_pass()`. → **Mitigação:** confirmar fórmula exata de `issuePass()` (incluindo bônus de `pro`/`fleet`!) antes de codar, para garantir que `+50%` incida exatamente sobre os créditos oficiais do pacote (`micro: 50→75`, `starter: 400→600`, `pro: 1200→1800`, `fleet: 6000→9000`, `starter_usd: 1000→1500`) sem dupla multiplicação de bônus!

## Migration Plan

1. Implementar e homologar offline (zero impacto em produção; bônus de 1ª recarga vem desligado por padrão via flag `.env`).
2. Rodar bateria completa de testes PHP + Node MCP + `openspec validate --all --strict`.
3. Gerar pacote `dist/grid402_hostinger_deploy.zip` via `scripts/package_deploy.ps1`.
4. Na Hostinger: publicar arquivos, executar `sync_sanctions.php` para popular índices CVM/BCB, rodar `collector.php` (`43/43 UP`), validar `/api/v1/*`, `/apis-para-lovable` e `/comparar-kyb-brasil`.
5. Preencher `GRID402_LEGAL_*` (quando pronto) e ativar `GRID402_FIRST_TOPUP_BONUS_ENABLED=true` + `GRID402_FIRST_TOPUP_COUPONS_JSON` no `.env`.
6. **Rollback:** desativar flag `GRID402_FIRST_TOPUP_BONUS_ENABLED=false` imediatamente (zero perda de dados em passes já emitidos); reverter zip anterior caso necessário.
