# Matriz de Licenças Upstream, Atribuições e Restrições de Marca (Grid402)

> **Aviso Legal Obrigatório:** Inventário técnico de conformidade de propriedade intelectual, dados abertos e licenças de terceiros. Deve ser revisado por advogado(a) antes de expansão de novas fontes comerciais.

---

## 1. Matriz de Fontes por Categoria (`source_category`)

| Serviço(s) Grid402 | Fonte Upstream | Categoria | Licença / Regime Jurídico | Obrigação / Restrição Aplicada |
|---|---|---|---|---|
| `cnpj`, `simples`, `dossier` | Receita Federal do Brasil / BrasilAPI / MinhaReceita | `official_open_data` | Dados Abertos Governamentais BR (Lei nº 12.527/2011 - LAI e Decreto nº 8.777/2016) | Supressão de CPF e mascaramento municipal em MEI (`213-5`); sem exposição de QSA. |
| `compliance`, `sanctions`, `dossier` | Portal da Transparência CGU (`/ceis`, `/cnep`) | `official_open_data` | Lei nº 12.846/2013 e LAI (autenticação via `GRID402_CGU_API_KEY`) | Fail-closed (`HTTP 503`) sem chave ou falha upstream; base restrita a CEIS e CNEP (não inclui Acordos de Leniência). |
| `forex` | Banco Central do Brasil (Olinda PTAX) | `official_open_data` | Dados Abertos BCB / LAI / Decreto 8.777/2016 | Zero valores hardcoded; apenas cache real stale ou `HTTP 503`. |
| `indicators` | Banco Central do Brasil (SGS 432/1178/4389/433) + fallback BrasilAPI | `official_open_data` | Dados Abertos BCB / LAI | Zero valores hardcoded; apenas cache real stale ou `HTTP 503`. |
| `holidays`, `workdays` | Legislação Federal BR + calendário bancário | `official_open_data` | Lei nº 9.610/1998 Art. 8º, II e IV; Lei nº 14.759/2023 | Consciência Negra (`11-20`) emitida apenas para `year >= 2024`; aviso de não afiliação a ANBIMA/FEBRABAN. |
| `global-markets` | Frankfurter / Banco Central Europeu (`eurofxref-daily.xml`) | `official_open_data` | Diretiva (UE) 2019/1024 e Política de Reuso BCE | Atribuição BCE sem endosso oficial (`ecb_attribution`); aviso de não afiliação B3/NYSE/LSE; zero mapa hardcoded. |
| `ofac`, `kyb-audit` | OFAC SDN (`17 U.S.C. § 105`), ONU Consolidated, EU FSFi, UK OFSI | `official_open_data` | Domínio Público EUA/ONU · **UK Open Government Licence v3.0 (OGL v3.0)** | Escopo PJ + Cripto (nomes de PF filtrados); atribuição explícita `UK OFSI OGL v3.0` no payload. |
| `lei`, `sec-company` | GLEIF API / US SEC EDGAR | `official_open_data` | **CC0 1.0 Universal** (GLEIF) · **17 U.S.C. § 105** (SEC EUA) | User-Agent conforme diretriz SEC EDGAR e atribuição CC0/Domínio Público. |
| `asn`, `dns`, `ssl` | RIPE Stat / RIR RDAP / IETF DNS & TLS | `official_open_data` | Políticas abertas RIR (ARIN/RIPE/LACNIC/APNIC/AFRINIC) e RFCs IETF | Substituiu `ipapi.co` comercial; zero IP hardcoded de fallback. |
| `vuln-audit` | **OSV.dev** + CISA KEV | `third_party_api` | **CC-BY 4.0 (OSV.dev)** · Domínio Público EUA (CISA KEV) | Campo explícito `attribution` e `legal_license` creditando `OSV.dev (CC-BY 4.0)`. |
| `crypto`, `token-safety`, `prediction-markets`, `chain-telemetry`, `cep` | Binance / GoPlus / DexScreener / Polymarket / Kalshi / RPCs / DeFiLlama / ViaCEP-IBGE | `third_party_api` | Termos de API de terceiros / dados factuais | Classificação explícita `source_category: third_party_api`; remoção de cotações sintéticas em `crypto.php`. |
| `notarize` | Engine criptográfica Grid402 | `cryptographic_attestation` | RFC 8785 / Software próprio Grid402 | Aviso obrigatório de ausência de fé pública notarial, ICP-Brasil ITI ou eIDAS QTS. |

---

## 2. Proteção de Marcas de Terceiros
- Menções a **ANBIMA, FEBRABAN, B3, NYSE, LSE, Receita Federal, CGU, BCB, ECB, OFAC** são estritamente nominativas/descritivas para indicar compatibilidade ou fonte consultada, acompanhadas de `trademark_disclaimer` em APIs e `/trust` negando qualquer afiliação, patrocínio ou endosso.
