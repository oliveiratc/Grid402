# PRD: Pacote Competitivo Horizonte 1 (`add-horizonte1-competitive-pack`)

**Status:** Em planejamento (Aguardando aprovação OpenSpec)  
**Data:** 2027-01-02  
**Autor:** Thiago Campos + Agente  
**Origem:** Análise competitiva de mercado (self-service aberto vs. gateways fechados sob consulta com CNPJ)

---

## 1. Contexto e problema

No mercado brasileiro de APIs de dados, grandes catálogos consolidados operam com:
- **Fricção alta de entrada:** recarga mínima elevada (`R$ 50+`) e cerca de 90% da tabela de preços oculta atrás de cadastro PJ (*"Sob consulta com CNPJ"*).
- **Custo unitário alto em dados públicos abertos:** consultas como cadastro CNPJ, Simples, listas CGU/OFAC separadas, TCU Inidôneos, CVM, BCB Proibidos, extrator de número CNJ, correção monetária e DDD são cobradas entre `R$ 0,03` e `R$ 1,32` (ou exigem contrato comercial).
- **Distribuição forte em builders e confiança visual:** landing pages voltadas a *vibe coding* (ex.: Lovable), bônus na 1ª recarga e dados institucionais/CNPJ claros no rodapé.

O **Grid402** (`https://grid402.online`, `v3.11.0`, **37 serviços / 39 tools MCP**) já possui vantagem estrutural decisiva em preço aberto, entrada baixa (`R$ 4,90` / `0.0050 USDC`), minimização de dados (LGPD/Zero-PII), assinatura ECDSA `secp256k1` (`_oracle_proof`) e política *fail-closed* (`HTTP 503` sem cobrança). O **Horizonte 1** fecha as lacunas de maior ROI sem quebrar nossa arquitetura nem comprometer a política de privacidade.

---

## 2. Objetivos

1. **Expandir o catálogo de 37 → 43 serviços (39 → 45 tools MCP)** com **6 novas APIs públicas Zero-PII, sem CAPTCHA e de fontes oficiais**:
   - Compliance/Regulatório (1 cr `cached` / 2 cr `?fresh=1`): `tcu-inidoneos`, `cvm-participants`, `bcb-proibidos`.
   - Utilitários Dev/Jurídico/Financeiro (1 cr fixo): `cnj-extract`, `monetary-correction`, `ddd-anatel`.
2. **Enriquecer `dossier` (KYB 360) e `compliance` (Compliance Score 360)** com as 3 novas bases (`tcu-inidoneos`, `cvm-participants`, `bcb-proibidos`) em `cadastros_status`, **mantendo os preços atuais** (`10 cr` e `6 cr`).
3. **Aumentar ativação paga com bônus de 50% na 1ª recarga avulsa** via Pix (Mercado Pago: `micro`, `starter`, `pro`, `fleet`) ou Stripe (`starter_usd`), suportando **cupons rastreáveis de criadores** (`?ref=CODIGO`), com trava anti-abuso Zero-PII (HMAC de e-mail e IP) e teto global configurável.
4. **Capturar tráfego de builders e conversão orgânica** via:
   - Nova página dedicada **`/apis-para-lovable`** cobrindo **Lovable, Cursor, Bolt, v0 e n8n** (SEO/AEO + snippets prontos + MCP em 1 clique).
   - Atualização de **`/comparar-kyb-brasil`** ([comparar.php](file:///c:/Antigravity/Projetos/Grid402/public_html/comparar.php)) com matriz **"Preço Aberto vs. Sob Consulta com CNPJ"**, **sem citar concorrentes por nome**.
   - **Rodapé institucional dinâmico** lendo exclusivamente `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC` e `GRID402_LEGAL_ADDRESS` via `grid402_legal_identity()`, **ocultando** essas linhas no rodapé público quando vazias (sem exibir texto literal `[a configurar]`).

---

## 3. Não objetivos (fora de escopo)

- Integração de **WhatsApp**, **SMS**, **áudio/voz com IA**, **CPF/parentes/QSA** ou **bureaus de crédito** (fora da tese Zero-PII e/ou alto risco operacional).
- APIs dependentes de **CAPTCHA/anti-bot** (`FGTS Regularidade` Caixa, `SUFRAMA`) ou espelhos instáveis sem SLA (`FIPE`, geocoding pago para distância entre CEPs).
- Citação nominal de concorrentes (ex.: APIBrasil) em `/comparar-kyb-brasil` ou em qualquer landing page desta entrega.
- Aplicação do bônus de 50% em `finance_pack` (`R$ 29,90` / `10.000 cr`) ou em assinaturas recorrentes (`pro_monthly_usd`, `fleet_monthly_usd`, renovações mensais MP/Stripe).
- Monitoramento contínuo/webhooks proativos (*KYB Watch*), pipelines multi-etapa avançados e geração de SDKs Go/PHP/C# (reservados ao Horizonte 2).
- Banco de dados SQL (tudo permanece estritamente em arquitetura **Zero-DB** JSON + `flock()`).

---

## 4. Decisões alinhadas no Grill-me

| Tema | Decisão confirmada |
|---|---|
| Lote de APIs | 6 APIs sólidas sem CAPTCHA: `tcu-inidoneos`, `cvm-participants`, `bcb-proibidos`, `cnj-extract`, `monetary-correction`, `ddd-anatel` |
| Precificação unitária | Utilitários (`cnj-extract`, `ddd-anatel`, `monetary-correction`): `1 cr` (`0.0050 USDC`) fixo. Compliance (`tcu-inidoneos`, `cvm-participants`, `bcb-proibidos`): `1 cr` (`0.0050 USDC`) cached / `2 cr` (`0.0100 USDC`) `?fresh=1` |
| Dossiê KYB 360 e Compliance | Integrar as 3 bases de compliance em `cadastros_status` mantendo preços atuais (`10 cr` / `6 cr`) |
| Comparativo `/comparar-kyb-brasil` | Sem citar concorrentes por nome; adicionar matriz *"Preço Aberto vs. Sob Consulta com CNPJ"* |
| Promo 1ª recarga | **50% de bônus** apenas na 1ª compra avulsa Pix (`micro`, `starter`, `pro`, `fleet`) ou Stripe (`starter_usd`). Exclui `finance_pack` e assinaturas. Cupom rastreável `?ref=CODIGO` com teto global e trava HMAC por e-mail/IP |
| Página vibe coding | Rota dedicada `/apis-para-lovable` cobrindo Lovable, Cursor, Bolt, v0 e n8n (estrutura SEO/AEO + snippets + MCP 1 clique) |
| Rodapé institucional | Usar exclusivamente `.env` (`GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC`, `GRID402_LEGAL_ADDRESS`); ocultar linhas no rodapé público se vazias |

---

## 5. Público-alvo e personas

- **Builder / Criador de micro-SaaS (Brasil):** usa Lovable, Cursor, Bolt, v0 ou n8n e precisa plugar APIs brasileiras baratas e previsíveis via REST/MCP em minutos, pagando com Pix a partir de `R$ 4,90` sem reunião comercial.
- **Time de Compliance / Compras / Jurídico enxuto:** valida fornecedores (CNPJ + Simples + CEIS/CNEP/CEPIM/Leniência/MTE + TCU + CVM + BCB Proibidos) e processos/reajustes com trilha verificável (`_oracle_proof`) e sem tráfego de CPF/QSA.
- **Agente Autônomo / LLM:** descobre e consome os 43 endpoints via MCP (`grid402-mcp`), `openapi.json`, `llms.txt` e pagamento x402 v2 em USDC.

---

## 6. Requisitos funcionais

| ID | Requisito | Prioridade |
|---|---|---|
| **RF01** | **`GET /api/v1/tcu-inidoneos` (`1 cr` cached / `2 cr` `?fresh=1`):** consulta CNPJ (14 dígitos validados pré-cobrança -> HTTP `400`) contra sanções de licitante inidôneo aplicadas pelo TCU (art. 46 Lei 8.443/1992). Fonte primária: registros `TCU` no índice local `cgu_ceis_cnep_index.json` (com atualização opcional por fonte aberta configurável via `.env` sem contornar WAF/CAPTCHA). Filtro estritamente Entity-Only (Zero-PII). Retorna `found`, `records[]`, `cadastros_status`, `data_as_of`, `source_category: "official_open_data"`. Fail-closed `HTTP 503` sem cobrança se o índice estiver ausente/expirado sem cópia íntegra. | Must |
| **RF02** | **`GET /api/v1/cvm-participants` (`1 cr` cached / `2 cr` `?fresh=1`):** consulta CNPJ (14 dígitos validados pré-cobrança -> HTTP `400`) no índice local sincronizado de `dados.cvm.gov.br` (`cad_cia_aberta.csv`, `;` / `latin-1` → UTF-8, extensível a outros cadastros regulados PJ como fundos). Expõe `found`, `registry_type`, `cvm_code`, `situation`, `category`, `registration_date`, `dataset_as_of`, `source_category: "official_open_data"`. Fail-closed `HTTP 503` se índice indisponível (sem valores sintéticos). | Must |
| **RF03** | **`GET /api/v1/bcb-proibidos` (`1 cr` cached / `2 cr` `?fresh=1`):** consulta CNPJ (14 dígitos validados pré-cobrança -> HTTP `400`) nos quadros oficiais Olinda do Banco Central (`Gepad_QuadrosGeraisInternet`: `QuadroGeralProibidos` e `QuadroGeralInabilitados`). Aplica filtro rigoroso **Entity-Only** descartando 100% de registros PF/CPF (`individuals_excluded: true`, `skipped_pf`). Cache local atômico + fallback `?fresh=1` ao vivo; `HTTP 503` fail-closed em falha total. | Must |
| **RF04** | **`GET/POST /api/v1/cnj-extract` (`1 cr` fixo):** recebe texto bruto (até `50 KB` via `POST` JSON ou `GET ?text=`, rejeitando payload maior com HTTP `400`/`413`), extrai candidatos no padrão CNJ `NNNNNNN-DD.AAAA.J.TR.OOOO`, valida o dígito verificador pelo algoritmo oficial **Módulo 97-10** (Resolução CNJ 65/2008) e decodifica `segmento_justica` (`J`), `tribunal` (`TR`), `ano` (`AAAA`) e `unidade_origem` (`OOOO`). Processamento 100% local em RAM volátil (não persiste o texto nem coleta nomes/partes; `zero_retention: true`). | Must |
| **RF05** | **`GET /api/v1/monetary-correction` (`1 cr` fixo):** calcula atualização monetária oficial entre `start_date` e `end_date` (`YYYY-MM-DD`, janela válida) sobre `amount` positivo (> 0) usando o cliente unificado `bcb_sgs_client.php` para índices `ipca` (433), `inpc` (188), `igpm` (189), `igpdi` (190), `selic` (4390 mensal / 11 diária) e `tr` (226). Retorna `original_amount`, `corrected_amount`, `adjustment_factor`, `total_variation_pct`, `periods_count`, `methodology` e `stale` transparente; HTTP `400` para entradas inválidas e HTTP `503` fail-closed se sem dados/cache. | Must |
| **RF06** | **`GET /api/v1/ddd-anatel` (`1 cr` fixo):** consulta o Plano Geral de Códigos Nacionais (PGCN/Anatel + códigos IBGE) armazenado em JSON local curado/estático versionado (`public_html/data/ddd_anatel.json`). Suporta `?ddd=11`, `?uf=SP` ou `?municipio=Campinas` (validação pré-cobrança -> HTTP `400`, não encontrado -> `found: false` HTTP `200`). Retorna DDD, UF, região, lista de municípios com código IBGE e `dataset_as_of`. | Must |
| **RF07** | **Enriquecimento de `dossier` (KYB 360) e `compliance`:** incluir resultados de `tcu_inidoneos`, `cvm_participants` e `bcb_proibidos` em `cadastros_status` e flags/alertas determinísticos correspondentes, **mantendo preços atuais (`10 cr` / `6 cr`)** e tratando degradação parcial de fontes secundárias (ex.: CVM/BCB indisponível) com status explícito (`UNAVAILABLE`) sem inventar negativos falsos nem derrubar a consulta inteira quando núcleo RFB/CEIS/CNEP estiver íntegro. | Must |
| **RF08** | **Motor de bônus de 50% na 1ª recarga + cupom rastreável (`first_topup_promo.php`):** integrado ao checkout Pix/Checkout Pro ([mercadopago.php](file:///c:/Antigravity/Projetos/Grid402/public_html/services/mercadopago.php)) e Stripe ([stripe.php](file:///c:/Antigravity/Projetos/Grid402/public_html/services/stripe.php)) exclusivamente para compras avulsas (`micro`: `50 → 75 cr`; `starter`: `400 → 600 cr`; `pro`: `1.200 → 1.800 cr`; `fleet`: `6.000 → 9.000 cr`; `starter_usd`: `1.000 → 1.500 cr`). Exclui `finance_pack`, `topup_token` (recarga subsequente) e assinaturas mensais. Suporta cupom `?ref=CODIGO` / `coupon_code` (ex.: `CREATOR50` ou cupons de criadores configuráveis em `.env`/JSON), com teto global atômico (`flock`), deduplicação Zero-PII por HMAC-SHA256 de e-mail normalizado e IP confiável, e contadores agregados por cupom (sem PII em texto claro). Reserva atômica na criação do pedido e efetivação idempotente apenas após pagamento aprovado (`approved`/`paid`). Expiração/falha libera reserva se aplicável. | Must |
| **RF09** | **Página dedicada `/apis-para-lovable` (`apis_lovable.php`):** SSR em PT-BR seguindo estrutura SEO/AEO (H1 único + blockquote de extração 25–40 palavras + dor antes da solução + tabela de benefícios + snippets prontos para Lovable, Cursor, Bolt, v0 e n8n + MCP 1 clique + comparativo honesto incluindo pontos onde outras plataformas vencem + FAQ com >= 6 itens < 50 palavras + JSON-LD `SoftwareApplication` e `FAQPage` + CTA Pix com 50% bônus na 1ª recarga). Adicionada ao `router.php`, `.htaccess`, menu/links internos e `sitemap.xml`. | Must |
| **RF10** | **Atualização de `/comparar-kyb-brasil` ([comparar.php](file:///c:/Antigravity/Projetos/Grid402/public_html/comparar.php)):** sem citar APIBrasil ou qualquer concorrente por nome. Adiciona matriz **"Preço Aberto vs. Sob Consulta com CNPJ"** (com aviso de data de referência, transparência de recarga mínima, cálculo unitário real `Starter → Fleet`, inclusão dos novos serviços `TCU`, `CVM`, `BCB`, `CNJ`, `Correção`, `DDD` e seção honesta *"Quando o Grid402 não é a melhor escolha"*). | Must |
| **RF11** | **Rodapé institucional dinâmico controlado por `.env`:** helper de renderização reutilizável lendo `grid402_legal_identity()`. Mantém `grid402_legal_identity()` retornando placeholders apenas para rotas de conformidade interna (preservando a spec `legal-compliance-governance`). No rodapé público (`index.php`, `pass.php`, `comparar.php`, `apis_lovable.php`, etc.), exibe `legal_name`, `legal_doc` e `legal_address` **somente quando `is_placeholder === false`** (ocultando silenciosamente quando não configurados). | Must |
| **RF12** | **Paridade total do ecossistema (43 serviços / 45 tools MCP):** atualizar `config.php`, `collector.php` (`43/43 UP`), `index.php` (roteamento, preços, teasers 402 e `quote`), `batch.php`, `catalog.php`, `trust.php`, `mcp.php`, `mcp/tools.mjs`, `mcp/index.mjs`, `mcp/test_mcp.mjs`, `.well-known/x402.json`, `.well-known/mcp*.json`, `openapi.json`, `llms.txt`, `llms-full.txt`, `pricing.json`, `README.md` (proibido caractere `&`!) e `.env.example`. | Must |
| **RF13** | **Suíte de testes determinísticos offline:** novos testes cobrindo os 6 endpoints (sucesso, HTTP 400/413, Entity-Only Zero-PII, `cached` vs `?fresh=1`, `503` fail-closed), enriquecimento de `dossier`/`compliance`, bônus 50% + cupons (eligibilidade, exclusões, concorrência `flock`, HMAC anti-abuso, idempotência MP/Stripe), `/apis-para-lovable`, `/comparar-kyb-brasil` (zero menção nominal a concorrente), rodapé condicional e paridade 43/45. | Must |

---

## 7. Requisitos não funcionais e guardrails

- **Zero-PII / Minimização de Dados (LGPD Art. 1º e 6º):** `tcu-inidoneos`, `cvm-participants` e `bcb-proibidos` operam em modo estrito **Entity-Only (CNPJ 14 dígitos)**. `cnj-extract` não grava texto recebido em disco nem em logs. Cupons de 1ª recarga armazenam apenas HMAC-SHA256 irreversível de e-mail e IP.
- **Fail-Closed sem cobrança (`HTTP 503`):** nenhuma falha de upstream ou índice ausente cobra créditos ou liquida x402; zero dados sintéticos assinados.
- **Zero-DB + Concorrência segura:** toda escrita usa `grid402_atomic_write()` ou `fopen('c+')` + `flock(LOCK_EX)` + `grid402_read_locked_json_strict()` / `grid402_write_locked_json()`.
- **Compatibilidade PHP 8.1+ (Hostinger LiteSpeed):** sem dependência obrigatória de `mbstring`; usar `preg_match('//u', ...)` e conversão `latin-1 → UTF-8` segura (`iconv` com fallback).
- **Documentação limpa:** zero ocorrências do caractere `&` em `README.md`, `mcp/README.md`, `integrations/agentkit/README.md` e `smithery.yaml`.
- **Anti-padrões proibidos (skills `offers` e `seo-aeo-landing-page-writer`):** proibido usar urgência falsa/countdown fake, adjetivos inflados (*"revolucionário"*, *"game-changing"*, *"10x"*), ou afirmação falsa de *"Zero-PII absoluto"* onde houver e-mail de checkout.

---

## 8. Métricas de sucesso

- `43/43 UP` no `/status` e em `scripts/verify_storage_integrity.php`.
- `45` ferramentas MCP idênticas em stdio, HTTP remoto e `.well-known/mcp*.json`.
- `100%` dos testes PHP, `node mcp/test_mcp.mjs` e `npx -y @fission-ai/openspec@latest validate --all --strict` verdes.
- Tempo médio de resposta `< 20ms` em `cnj-extract`, `ddd-anatel` e lookups de índice local (`tcu`, `cvm`, `bcb` em cache).
- Rastreamento operacional limpo de conversões com cupom de criador (total de pedidos pendentes, aprovados, bônus concedidos e créditos totais emitidos por `coupon_code` sem expor PII).

---

## 9. Riscos e mitigações

| Risco | Mitigação |
|---|---|
| `TCU` com WAF bloqueando acesso direto na Hostinger | Fonte primária usa registros `TCU` já consolidados no índice oficial CGU/CEIS (`cgu_ceis_cnep_index.json`), sem tentativa de burlar WAF; suporta URL aberta alternativa opcional via `.env`. |
| `BCB QGI/QGP` conter registros de pessoas físicas (CPF) | Filtro estrito **Entity-Only (14 dígitos)** no indexador/lookup; descarta PF antes de gravar em disco e expõe `individuals_excluded: true` + `skipped_pf`. |
| `dados.cvm.gov.br` em `latin-1` ou formato atualizado | Conversão explícita para UTF-8 e mapeamento tolerante de cabeçalhos CSV (mesmo padrão de `cgu_index.php`). Preserva índice anterior íntegro em falha de sync. |
| Abuso do bônus de 50% (múltiplas contas/IPs) | Exclusão de `finance_pack`, top-ups e assinaturas; teto global por campanha (`max_claims`); 1 uso por HMAC de e-mail + IP (quando e-mail informado; exige e-mail ou limita por IP HMAC quando vazio); efetivação só após webhook `approved`/`paid`. |
| Exposição de `[a configurar]` no rodapé público | Helper `grid402_render_public_legal_footer()` oculta `legal_name`/`legal_doc`/`legal_address` quando `is_placeholder === true`. |

---

## 10. Fora de escopo / próximos horizontes

- **Horizonte 2:** *KYB Watch* (webhooks proativos assinados por ECDSA com MRR), pipelines declarativos multi-step e SDKs Go/PHP/C# gerados a partir do `openapi.json`.
- **Horizonte 3:** Gateway multi-provedor (*Bring Your Own API* + *take-rate*) conforme [ROADMAP.md](file:///c:/Antigravity/Projetos/Grid402/ROADMAP.md).
