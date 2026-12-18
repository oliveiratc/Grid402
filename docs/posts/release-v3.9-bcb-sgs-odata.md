# Kit de Divulgação ao Mercado — Grid402 v3.9 (BCB SGS + OData `/Valores` Ativo em Produção)

> **Alinhamento Canônico (`https://grid402.online`):** **35 serviços UP** (`34` pagos + `/api/v1/verify` gratuito), **37 ferramentas MCP (`v2.3.0`)**, **34 resources x402** e assinatura criptográfica **ECDSA `secp256k1` (`_oracle_proof`)**.
>
> **Linha do Tempo Comunicada ao Mercado:**
> - **10/12/2026:** Lançamento dos 3 novos endpoints (`GET /api/v1/bcb-sgs`, `GET /api/v1/inflation-br`, `GET /api/v1/macro-br`) a **1 crédito (`0.0050 USDC`)**, com *Adapter Pattern* operando via REST oficial do BCB, cache atômico, *stale-if-error* e *fail-closed* HTTP 503 sem cobrança.
> - **18/12/2026 (ATIVO EM PRODUÇÃO):** **Driver Primário BCB SGS OData (`/Valores`)** validado contra o Swagger oficial (`https://www3.bcb.gov.br/sgspub/rest/openapi.yaml`) e ativado em produção (`upstream_driver: "odata"`), mantendo fallback REST automático e cobrindo os **28 dias** restantes até a desativação definitiva do SOAP legado (`FachadaWSSGS.wsdl`) em **15/01/2027**.

---

## 1. LinkedIn (PT-BR — Lançamento Hoje 10/12/2026)

O Banco Central anunciou o fim do Web Service SOAP do SGS (`FachadaWSSGS.wsdl`) para **15/01/2027** e o lançamento da nova **API OData** em **15/12/2026** (Comunicado nº 46.468).

Para desenvolvedores, ERPs e agentes de IA que precisam migrar sem atrito ou consumir dados macroeconômicos do Brasil em JSON padronizado, acabamos de liberar **3 novos endpoints no Grid402** a **1 crédito (`0.0050 USDC`)** por chamada:

- `GET /api/v1/bcb-sgs` — consulta qualquer série numérica do SGS (últimos 120 pontos ou janela de até 5 anos) com cache atômico e proteção de cota
- `GET /api/v1/inflation-br` — bundle curado de inflação e reajustes (**IPCA, INPC, IGP-M e IGP-DI**) com variação mensal e acumulado de 12 meses
- `GET /api/v1/macro-br` — bundle macro e de crédito (**IBC-Br, TR, Reservas Internacionais, Taxa Média de Juros e Inadimplência SFN**)

Com isso, o Grid402 chega a **35 APIs verificáveis** e **37 ferramentas MCP**, mantendo:
- `/api/v1/indicators` 100% retrocompatível
- *Fail-closed* HTTP 503 sem cobrança em quedas de upstream
- Prova criptográfica ECDSA `secp256k1` (`_oracle_proof`) em toda resposta HTTP 200

E em **15/12/2026**, assim que o BCB publicar o Swagger oficial (`odata-docs`), ativaremos nosso **Driver Primário OData** mantendo o fallback REST automático.

Explore o catálogo completo e teste grátis (`X-Payment: demo`, 3 req/dia por IP):  
https://grid402.online/catalog

---

## 2. LinkedIn (PT-BR — Ativação OData `/Valores` em Produção em 18/12/2026)

Faltam **28 dias** para o Banco Central desligar definitivamente o Web Service SOAP do SGS (`FachadaWSSGS.wsdl`), em **15/01/2027**.

Como prometido após a abertura do Swagger oficial do BCB, já ativamos em produção no **Grid402** o **Driver Primário OData (`/Valores`)** — mantendo fallback REST automático, cache atômico e assinatura criptográfica ECDSA (`_oracle_proof`).

Para equipes de ERP, tesouraria, fintechs e agentes de IA que querem sair do SOAP sem reescrever filtros OData v4 na mão:
- `GET /api/v1/bcb-sgs?series=432&last=12` (qualquer série SGS, já respondendo com `upstream_driver: "odata"`)
- `GET /api/v1/inflation-br` (IPCA, INPC, IGP-M e IGP-DI com acumulado 12m)
- `GET /api/v1/macro-br` (IBC-Br, TR, Reservas, Juros e Inadimplência SFN)
- `GET /api/v1/indicators` (Selic, CDI e IPCA 100% retrocompatível)

Disponível a **1 crédito (0.0050 USDC)** por consulta via **Session Pass** (Pix a partir de R$ 4,90 ou Cartão USD), **HTTP x402**, **RapidAPI** e **37 ferramentas MCP**.

Teste grátis agora (`X-Payment: demo`, 3 req/dia):
https://grid402.online/catalog

---

## 3. X / Twitter (EN — Thread Curta)

**Tweet 1/2:**
> Brazil Central Bank (BCB) is retiring its legacy SGS SOAP API on Jan 15, 2027 and launching OData on Dec 15, 2026. Grid402 now ships 35 APIs + 37 MCP tools with 3 new BCB SGS endpoints at 0.0050 USDC (1 credit).

**Tweet 2/2:**
> Live now on OData (`/Valores`): `/api/v1/bcb-sgs` (any SGS series), `/api/v1/inflation-br` (IPCA/INPC/IGP-M/IGP-DI), and `/api/v1/macro-br` (IBC-Br/TR/Reserves/Credit). Primary OData driver is active in production with automatic REST fallback + ECDSA `_oracle_proof`: https://grid402.online/catalog

---

## 4. Farcaster (`/base` — EN)

**Cast 1/2:**
> Grid402 just expanded to 35 APIs & 37 MCP tools ahead of Brazil Central Bank (BCB) SGS OData launch (Dec 15) and SOAP sunset (Jan 15, 2027).

**Cast 2/2:**
> Live in production at 0.0050 USDC: `/bcb-sgs`, `/inflation-br` & `/macro-br` powered by BCB's new OData `/Valores` API + automatic REST fallback & ECDSA `_oracle_proof`. Try via x402 or $5 Stripe Pass: https://grid402.online/catalog

---

## 5. Dev.to / Hashnode (EN — Artigo Técnico)

- **Title:** Migrating from BCB SGS SOAP to REST, OData, and MCP Before Jan 15, 2027
- **Canonical URL:** `https://grid402.online/catalog`
- **Tags:** `api`, `fintech`, `ai`, `mcp`
- **Body:**
  > On December 9, 2026, the Central Bank of Brazil (BCB) announced Communiqué 46,468: the legacy SGS SOAP web service (`FachadaWSSGS.wsdl`) will be permanently retired on **January 15, 2027**, replaced by a new **OData API** launching **December 15, 2026**.
  >
  > To give developers, ERPs, and autonomous AI agents an immediate migration path, **Grid402** now offers **35 verifiable APIs** and **37 MCP tools**, including 3 dedicated BCB SGS endpoints priced at **0.0050 USDC (1 credit)** per call:
  >
  > 1. `GET /api/v1/bcb-sgs?series=432&last=12` — Query any SGS time-series (up to 120 points or a 5-year date window) with atomic disk caching.
  > 2. `GET /api/v1/inflation-br` — Curated inflation bundle (IPCA, INPC, IGP-M, IGP-DI) with monthly variation and compounded 12-month accumulation.
  > 3. `GET /api/v1/macro-br` — Macro and credit bundle (IBC-Br, TR, International Reserves, Average Credit Rate, SFN Delinquency).
  >
  > Under the hood, Grid402 uses an Adapter Pattern: our **Primary OData Driver** is ready to activate as soon as BCB publishes `odata-docs` on **December 15, 2026**, backed by automatic REST fallback, fail-closed HTTP 503 with zero billing on outages, and ECDSA `secp256k1` `_oracle_proof` signatures.
  >
  > Explore all 35 endpoints at https://grid402.online/catalog.

---

## 6. Comunidades Técnicas (Telegram / WhatsApp / Reddit — PT-BR)

Pessoal, para quem integra com o **SGS do Banco Central**: saiu o Comunicado nº 46.468 anunciando a desativação do Web Service SOAP (`FachadaWSSGS.wsdl`) em **15/01/2027** e a entrada da nova **API OData** em **15/12/2026**.

No **Grid402** (`https://grid402.online`) acabamos de publicar 3 endpoints novos a **1 crédito (0.0050 USDC)** cada (35 APIs e 37 tools MCP no total):
- `GET /api/v1/bcb-sgs?series=432&last=12` (qualquer série SGS)
- `GET /api/v1/inflation-br` (IPCA, INPC, IGP-M, IGP-DI com acumulado 12m)
- `GET /api/v1/macro-br` (IBC-Br, TR, Reservas, Taxa Média de Juros e Inadimplência SFN)

E o **Driver Primário OData (`/Valores`) já está ativo em produção** (`upstream_driver: "odata"`), com fallback REST automático e assinatura ECDSA `_oracle_proof`. Dá para testar grátis com `X-Payment: demo` (3 req/dia): https://grid402.online/catalog
