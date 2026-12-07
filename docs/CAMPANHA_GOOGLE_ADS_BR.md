# Grid402 // Campanha de Tráfego Pago — Google Ads Brasil (BRL / Pix)

> **Escopo:** Blueprint operacional completo de mídia paga (Google Ads Search + Remarketing Fase 2), criativos RSAs validados por limite de caracteres e plano técnico de analytics/tracking (GA4, GTM, UTMs, CSP e LGPD) para o **Grid402** (`https://grid402.online`).
> **Skills aplicadas:** `paid-ads` · `ad-creative` · `analytics`
> **Última atualização:** 07/12/2026
> **Arquivo complementar de upload:** [`docs/google_ads_rsa_criativos.csv`](./google_ads_rsa_criativos.csv)

---

## 1. Resumo Executivo, Unit Economics & Metas

### 1.1 Premissas da Fase de Validação
- **Mercado e moeda:** Brasil — pagamento instantâneo em **BRL via Pix (Mercado Pago)** sem mensalidade nem fidelidade.
- **Orçamento previsto:** **R$ 500 a R$ 1.500/mês** (~R$ 17 a R$ 50/dia). Este plano usa **R$ 900/mês (R$ 30/dia)** como cenário base de referência, com régua proporcional para os três patamares.
- **Alocação 70/30 (sem fragmentação de verba):**
  - **70% — Campanha 1 (Self-Service B2B):** Dossiê 360º KYB (`/dossie-kyb`) + Consulta CNPJ em Lote CSV (`/lote-cnpj`) — maior velocidade de conversão no Pix sem exigir código.
  - **30% — Campanha 2 (Devs & Automação):** API CNPJ (`/api-cnpj`) + API Sanções CGU (`/api-sancoes-cgu`) — validação de LTV técnico (n8n, Python, Node, ERPs e recargas recorrentes).
- **Mecânica de oferta:** Venda direta com **prévia/teste gratuito na própria landing page** → desbloqueio via Pix (`Micro R$ 4,90` / `Starter R$ 12,00` / `Pro R$ 29,00` / `Fleet R$ 115,00`).

### 1.2 Tabela Oficial de Pacotes BRL (Fonte: `public_html/services/mercadopago.php`)

| Pacote (`tier`) | Preço (BRL) | Créditos | Capacidade Equivalente | Validade | Papel no Funil de Mídia Paga |
|---|---:|---:|---|---:|---|
| `micro` — Micro Pass | **R$ 4,90** | 50 | 5 Dossiês KYB ou 25 consultas CNPJ | 90 dias | **Tripwire** (quebra de fricção inicial; não sustenta CPA isolado) |
| `starter` — Starter Pass | **R$ 12,00** | 400 | 40 Dossiês KYB (R$ 0,30/un.) ou 200 CNPJs (R$ 0,06/un.) | 180 dias | **Oferta padrão** em `/dossie-kyb`, `/lote-cnpj`, `/api-cnpj` e `/api-sancoes-cgu` |
| `pro` — Pro / Agent Pass | **R$ 29,00** | 1.200 | 120 Dossiês KYB ou 600 consultas CNPJ (+20% bônus) | 180 dias | **Alvo de ticket médio** para contadores, B2B e devs ativos |
| `finance_pack` — Passe Financeiro | **R$ 29,90** | 10.000 | 10.000 cálculos ANBIMA (R$ 0,003/cálculo) | 365 dias | Upsell futuro via `/calculadora-dias-uteis-anbima` |
| `fleet` — Fleet / Enterprise Pass | **R$ 115,00** | 6.000 | 600 Dossiês KYB ou 3.000 consultas CNPJ (+50% bônus) | 365 dias | **Motor de ROAS/LTV** (lotes grandes, agências e ERPs) |

### 1.3 Alerta de Unit Economics (Ticket vs. CPA vs. LTV)

> **Ponto crítico de rentabilidade:** Em Google Search Brasil, termos comerciais de CNPJ/KYB/API costumam operar entre **R$ 0,90 e R$ 3,20 de CPC**. Com taxa de conversão de LP → Pix pago entre **3% e 7%**, o **CPA real esperado na fase inicial fica entre R$ 18 e R$ 55**.
> - Se 100% dos clientes comprarem apenas o `Micro Pass (R$ 4,90)` e nunca recarregarem, a campanha terá **ROAS < 0,3x (prejuízo)**.
> - A conta fecha de forma saudável com **três alavancas combinadas**:
>   1. **Puxar o mix de primeira compra para `Starter (R$ 12)`, `Pro (R$ 29)` e `Fleet (R$ 115)`** (especialmente via `/lote-cnpj`, onde bases de 100–500 CNPJs já demandam pacotes maiores);
>   2. **LTV em 90 dias (recarga + upgrade):** clientes de automação (n8n/API) e compliance B2B recompram créditos no mesmo `pass_g402_...` com **CAC zero** nas recargas;
>   3. **Negativação cirúrgica de tráfego gratuito** (evitar cliques de quem procura "consultar meu CNPJ grátis na Receita" ou "emitir boleto MEI").

### 1.4 Projeção de Cenários por Orçamento (Fase de Validação — 30 dias)

| Cenário | Verba Mensal | Verba Diária | Campanha 1 (70%) | Campanha 2 (30%) | Cliques Est. (CPC médio R$ 1,80) | Pix Gerados Est. (10–15%) | Compras Pagas Est. (3–6%) | CPA Est. (1ª compra) |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| **Enxuto** | R$ 500 | R$ 16,67 | R$ 11,67/dia | R$ 5,00/dia | 250 – 310 | 25 – 45 | 8 – 18 | R$ 28 – R$ 62 |
| **Base (Recomendado)** | **R$ 900** | **R$ 30,00** | **R$ 21,00/dia** | **R$ 9,00/dia** | **450 – 550** | **45 – 80** | **15 – 32** | **R$ 28 – R$ 60** |
| **Acelerado** | R$ 1.500 | R$ 50,00 | R$ 35,00/dia | R$ 15,00/dia | 750 – 950 | 75 – 140 | 25 – 55 | R$ 27 – R$ 60 |

### 1.5 Metas por Janela de Execução

| Fase | Janela | Objetivo Principal | Critérios de Sucesso |
|---|---|---|---|
| **Fase 1A — Aprendizado** | Semanas 1–2 | Validar qualidade de termos de busca, CTR e tracking sem erro de CSP | CTR Search **≥ 5%**, ≥ 85% dos cliques em termos comerciais relevantes, ≥ 1 compra real validada com `transaction_id` no GA4/Google Ads |
| **Fase 1B — Validação** | Semanas 3–4 | Identificar Ad Group vencedor (KYB vs. Lote vs. APIs) e otimizar taxa de Pix pago | Taxa `pix_checkout_started` → `purchase` **≥ 35%**, CPA na 1ª compra **≤ R$ 35**, Ticket Médio **≥ R$ 18** |
| **Fase 2 — Escala & Remarketing** | Mês 2–3 | Ativar Remarketing (RLSA/Display), migrar para Smart Bidding após 30+ compras e escalar vencedores | **≥ 30 compras/mês**, CPA blended **≤ R$ 25**, ROAS 90 dias (com recargas) **≥ 2,0x** |

---

## 2. Arquitetura da Conta Google Ads (Alocação 70/30 + Remarketing)

### 2.1 Convenção de Nomenclatura
Padrão adotado (`paid-ads`): `[Platform]_[Objective]_[Audience]_[Offer]_[Date]`

```text
Conta Google Ads — Grid402 BR
├── Campanha 1 (70%): GOOG_Search_BR-KYB-Lote_PixSelfService_2026Q4
│   ├── Ad Group 1A: AG1A_DossieKYB_CNPJ-Sancoes-PDF    → /dossie-kyb
│   └── Ad Group 1B: AG1B_LoteCNPJ_CSV-Enriquecimento   → /lote-cnpj
├── Campanha 2 (30%): GOOG_Search_BR-Devs-APIs_PixPayPerCall_2026Q4
│   ├── Ad Group 2A: AG2A_ApiCNPJ_Receita-SemMensalidade → /api-cnpj
│   └── Ad Group 2B: AG2B_ApiSancoes_CGU-CEIS-CNEP       → /api-sancoes-cgu
└── Campanha 3 (Fase 2 — ativar após 1.000 usuários na lista):
    GOOG_RLSA-Display_BR-WarmVisitors_PassPix_2026Q4
    ├── Ad Group 3A: AG3A_Hot_PixNaoPago-Previa_1a7d     → /pass?tier=starter&method=pix
    └── Ad Group 3B: AG3B_Warm_VisitantesLPs_7a30d       → /dossie-kyb ou /pass
```

### 2.2 Configurações Obrigatórias das Campanhas Search (Dia 1)

| Configuração | Valor Obrigatório | Motivo |
|---|---|---|
| **Tipo de campanha** | Pesquisa (Search) — **sem** Performance Max | Verba enxuta exige controle total sobre termos de busca e LPs |
| **Redes** | **Apenas Pesquisa Google** (desmarcar *Parceiros de Pesquisa* e *Rede de Display*) | Evita vazamento de verba em tráfego de baixa intenção |
| **Localização** | Brasil — opção **"Presença: pessoas na região ou que frequentam a região"** | Impede cliques de fora do Brasil interessados em termos genéricos |
| **Idioma** | Português | Alinhado às LPs e checkout em BRL/Pix |
| **Programação de anúncios** | Ativo 24/7 com foco comercial **Seg–Sex 07h–21h** (aplicar ajuste de lance **-35%** em madrugadas 22h–06h e **-30%** aos sábados/domingos após semana 1) | Público B2B (compliance, contadores, devs) converte majoritariamente em horário comercial |
| **Rotação de anúncios** | Otimizar: priorizar anúncios com melhor desempenho | Permite ao RSA combinar os melhores títulos/descrições |
| **Dispositivos** | Desktop + Mobile ativos (monitorar conversão mobile vs. desktop; `/lote-cnpj` e `/api-*` tendem a converter melhor em Desktop — aplicar ajuste de **-20% em Mobile** na Campanha 2 se CPA mobile ficar >1,5x desktop) | Evita desperdício em cliques mobile de baixa conversão para upload CSV/API |

### 2.3 Arquitetura de Remarketing (Campanha 3 — Fase 2)

Ativar somente quando as listas de público do GA4/Google Ads atingirem o mínimo da rede (**1.000 usuários ativos** em Search/RLSA ou **100** em Display), realocando **15% da verba** total:

| Estágio | Público-Alvo (GA4 → Google Ads) | Janela | Frequência (Display) | Mensagem / Oferta | URL de Destino |
|---|---|---:|---|---|---|
| **Quente (Hot)** | Disparou `pix_checkout_started` ou `preview_cnpj_searched` e **não** disparou `purchase` | 1–7 dias | Até 5x/semana | Quebra de objeção ("Seu Dossiê 360º KYB pronto no Pix a partir de R$ 4,90 — sem cadastro nem mensalidade") | `https://grid402.online/pass?tier=starter&method=pix` |
| **Morno (Warm)** | Visitou `/dossie-kyb`, `/lote-cnpj`, `/api-cnpj` ou `/api-sancoes-cgu` (>15s na página) | 7–30 dias | 3x/semana | Prova técnica + contraste de preço ("R$ 12 no Pix vs. R$ 300–1.200/mês") | LP correspondente ou `/dossie-kyb` |

**Exclusões obrigatórias no Remarketing:**
- Compradores recentes (`purchase` nos últimos 7–14 dias);
- Sessões com bounce imediato (`< 10s` na página);
- Visitantes de páginas internas/operacionais (`/admin`, `/trust`, `/status`).

---

## 3. Palavras-Chave, Correspondências e Lista de Negativação

> **Regra de ouro para verba enxuta (R$ 17–50/dia):** Na Fase 1, use **apenas Correspondência Exata `[palavra]` e Correspondência de Frase `"palavra"`**. **Não utilize Correspondência Ampla** até validar CPA e construir histórico sólido de negativação.

### 3.1 Palavras-Chave por Ad Group

#### Ad Group 1A — `AG1A_DossieKYB_CNPJ-Sancoes-PDF` (`/dossie-kyb`)
| Tipo | Palavras-Chave |
|---|---|
| **Exata** | `[dossie cnpj]`, `[dossie kyb]`, `[consulta kyb cnpj]`, `[relatorio kyb empresa]`, `[consultar sancoes cnpj]`, `[consulta ceis cnep cnpj]`, `[background check cnpj]`, `[due diligence fornecedor cnpj]` |
| **Frase** | `"dossie completo cnpj"`, `"consultar empresa ceis cnep"`, `"homologacao de fornecedores cnpj"`, `"relatorio compliance cnpj pdf"`, `"verificacao kyb empresas brasil"`, `"consultar cnpj simples nacional e sancoes"` |

#### Ad Group 1B — `AG1B_LoteCNPJ_CSV-Enriquecimento` (`/lote-cnpj`)
| Tipo | Palavras-Chave |
|---|---|
| **Exata** | `[consulta cnpj em lote]`, `[consultar cnpj em lote]`, `[consultar varios cnpj]`, `[consulta cnpj csv]`, `[enriquecimento de cnpj]`, `[consulta cnpj planilha excel]`, `[consultar lista de cnpj]` |
| **Frase** | `"consulta cnpj em massa"`, `"enriquecer base de cnpj"`, `"validar lista de cnpj csv"`, `"consultar multiplos cnpj receita federal"`, `"planilha consulta cnpj lote"`, `"consulta lote cnpj simples nacional"` |

#### Ad Group 2A — `AG2A_ApiCNPJ_Receita-SemMensalidade` (`/api-cnpj`)
| Tipo | Palavras-Chave |
|---|---|
| **Exata** | `[api consulta cnpj]`, `[api cnpj]`, `[api cnpj receita federal]`, `[api cnpj sem mensalidade]`, `[api dados cnpj]`, `[api consulta cnpj n8n]`, `[api consulta cnpj python]` |
| **Frase** | `"api rest consulta cnpj"`, `"api cnpj paga por consulta"`, `"integrar consulta cnpj api"`, `"api cnpj simples nacional"`, `"api cnpj onboarding b2b"`, `"melhor api consulta cnpj"` |

#### Ad Group 2B — `AG2B_ApiSancoes_CGU-CEIS-CNEP` (`/api-sancoes-cgu`)
| Tipo | Palavras-Chave |
|---|---|
| **Exata** | `[api ceis cnep]`, `[api sancoes cgu]`, `[api consulta ceis]`, `[api consulta cnep]`, `[api compliance cnpj]`, `[api kyb brasil]` |
| **Frase** | `"api empresas inidoneas cgu"`, `"api consulta sancoes fornecedores"`, `"api due diligence cnpj"`, `"api lei anticorrupcao cgu"`, `"api background check cnpj"`, `"integracao ceis cnep api"` |

### 3.2 Lista Obrigatória de Palavras-Chave Negativas (Nível de Conta — Configurar Antes do Dia 1)

Criar uma **Lista de Palavras-Chave Negativas compartilhada** (`NEG_Global_Grid402_BR`) e aplicar às duas campanhas Search:

| Categoria | Termos Negativos (adicionar em correspondência de frase ou ampla conforme o caso) |
|---|---|
| **Consulta grátis / MEI / Pessoa Física** | `gratis`, `gratuito`, `gratuita`, `de graca`, `free`, `meu cnpj`, `abrir mei`, `abrir cnpj`, `baixar cnpj`, `encerrar mei`, `dar baixa`, `emitir das`, `boleto mei`, `parcelamento mei`, `declaracao anual mei`, `ccmei` |
| **Cartão CNPJ / Portal Gov.br** | `cartao cnpj`, `imprimir cartao cnpj`, `comprovante de inscricao`, `comprovante situacao cadastral`, `segunda via cnpj`, `gov br`, `e-cac`, `ecac`, `receita federal telefone`, `agendamento receita` |
| **Pessoa Física / Crédito / Dívidas** | `cpf`, `consultar cpf`, `score`, `serasa`, `spc`, `boa vista`, `limpar nome`, `negativado`, `protesto cartorio`, `divida ativa cpf`, `restituicao irpf` |
| **Educacional / Carreira / Conceitos** | `o que e`, `significado`, `como funciona`, `curso`, `faculdade`, `vaga`, `vagas`, `emprego`, `estagio`, `salario`, `pdf modelo`, `exemplo de`, `tcc`, `apostila`, `wikipedia` |
| **Open Source / Scraping Gratuito (proteger Campanha 2)** | `github gratis`, `scraper gratis`, `codigo fonte gratis`, `burlar captcha`, `quebrar captcha`, `crack`, `pirata` |

> **Rotina crítica:** Nos primeiros 14 dias, revisar o relatório de **Termos de Pesquisa (Search Terms)** a cada 48–72 horas e negativar qualquer termo fora de perfil comercial.

---

## 4. Estratégia de Lances (Bidding) e Regras de Escala

### 4.1 Progressão de Lances (Baseada em Volume Real de Conversões)

1. **Semanas 1 a 3 (Sem histórico de conversões):**
   - Estratégia: **Maximizar Cliques com limite máximo de CPC** (ou CPC Manual).
   - **Teto de CPC inicial sugerido:**
     - Campanha 1 (`KYB + Lote`): **R$ 2,20** (ajustar para R$ 2,80 apenas se não entregar 70% do orçamento diário após 4 dias).
     - Campanha 2 (`APIs Devs`): **R$ 3,20** (termos de API B2B têm leilão mais disputado, porém maior LTV).
   - **Por quê:** Evita que o algoritmo gaste R$ 12 num único clique no dia 1 enquanto ainda não tem sinais de `purchase`.
2. **Transição para Smart Bidding (somente após cumprir o gatilho):**
   - **Gatilho obrigatório:** atingir **≥ 30 conversões primárias (`purchase`) em 30 dias** na conta (idealmente 50+).
   - Migrar para **Maximizar Conversões** (sem CPA alvo nos primeiros 14 dias) e, estabilizando o CPA, ativar **CPA Desejado (Target CPA)** baseado na média histórica real (ex.: R$ 25–30).
   - *Observação:* **Nunca** promova `pix_checkout_started` ou `preview_cnpj_searched` a conversão primária permanente, pois o algoritmo otimizaria para curiosos que geram QR Code sem pagar.

### 4.2 Regras de Orçamento e Escala
- **Aumento de verba:** escalar no máximo **20% a 30% por vez** e aguardar **3 a 5 dias** entre ajustes para não reiniciar a fase de aprendizado.
- **Corte de perdedores:** pausar palavras-chave que consumirem **> 1,5x o CPA alvo** (ex.: > R$ 45) com **0 compras** e taxa de `pix_checkout_started` < 3%.
- **Realocação 70/30 → vencedores:** ao final do Mês 1, redirecionar verba para os Ad Groups com menor custo por compra paga + maior ticket médio real (conferido no `/admin` + GA4).

---

## 5. Criativos de Anúncios Pagos RSAs (`ad-creative`) & Extensões

> Todos os **60 títulos (≤ 30 caracteres)**, **16 descrições (≤ 90 caracteres)** e **8 paths (≤ 15 caracteres)** abaixo foram validados programaticamente com **0 violações** e estão espelhados prontos para upload em [`docs/google_ads_rsa_criativos.csv`](./google_ads_rsa_criativos.csv).
> **Regra RSA:** Não fixe (pin) títulos em posições específicas na fase inicial — deixe o Google Ads combinar os 5 ângulos livremente.

### 5.1 Ad Group 1A — `AG1A_DossieKYB_CNPJ-Sancoes-PDF`
- **URL Final:** `https://grid402.online/dossie-kyb`
- **Display Paths:** `dossie-kyb` (10) / `cnpj-pdf-pix` (12)

**Headlines (15 · máximo 30 caracteres):**
- *Ângulo 1 — Keyword & Entrega Direta:*
  1. `Dossiê KYB de CNPJ em PDF` (25)
  2. `Consulta CNPJ + Sanções CGU` (27)
  3. `Dossiê 360º CNPJ via Pix` (24)
- *Ângulo 2 — Preço Específico & Sem Mensalidade:*
  4. `5 Dossiês KYB por R$ 4,90` (25)
  5. `40 Dossiês KYB por R$ 12` (24)
  6. `Sem Mensalidade ou Contrato` (27)
- *Ângulo 3 — Cobertura Completa & Compliance:*
  7. `Receita, Simples, CEIS e CNEP` (29)
  8. `Cheque Fornecedores e Clientes` (30)
  9. `Prévia Grátis Antes do Pix` (26)
- *Ângulo 4 — Prova Técnica & Auditoria:*
  10. `PDF Pronto Para Auditoria` (25)
  11. `Checagem OFAC e CGU na Hora` (27)
  12. `Due Diligence B2B Sem Contrato` (30)
- *Ângulo 5 — CTA & Marca:*
  13. `Gere Seu Dossiê KYB Agora` (25)
  14. `Teste a Prévia Grátis Hoje` (26)
  15. `Grid402 · Dossiê KYB Oficial` (28)

**Descriptions (4 · máximo 90 caracteres):**
1. `Receita Federal, Simples/MEI, Sanções CGU (CEIS/CNEP) e OFAC em PDF A4. Prévia grátis.` (86)
2. `Pague só pelo uso via Pix: R$ 4,90 (5 dossiês) ou R$ 12 (40 dossiês). Sem mensalidade.` (86)
3. `Homologue fornecedores e clientes B2B em segundos com prova criptográfica ECDSA.` (80)
4. `Evite contratos de R$ 500/mês. Gere seu Dossiê 360º KYB agora e baixe o PDF na hora.` (84)

---

### 5.2 Ad Group 1B — `AG1B_LoteCNPJ_CSV-Enriquecimento`
- **URL Final:** `https://grid402.online/lote-cnpj`
- **Display Paths:** `lote-cnpj` (9) / `planilha-csv` (12)

**Headlines (15 · máximo 30 caracteres):**
- *Ângulo 1 — Keyword & Escala CSV:*
  1. `Consulta CNPJ em Lote via CSV` (29)
  2. `Até 500 CNPJs em Uma Planilha` (29)
  3. `Enriquecimento de CNPJ em Lote` (30)
- *Ângulo 2 — Fluxo Prático & Preço Pix:*
  4. `Suba CSV e Baixe Para Excel` (27)
  5. `200 CNPJs por R$ 12 no Pix` (26)
  6. `Sem Mensalidade nem Fidelidade` (30)
- *Ângulo 3 — Modos & Dados Oficiais:*
  7. `Cadastral ou Dossiê 360º KYB` (28)
  8. `Receita, Simples e Sanções CGU` (30)
  9. `Pare de Consultar Um por Um` (27)
- *Ângulo 4 — Benefício & Eficiência:*
  10. `Valide Sua Base B2B em Minutos` (30)
  11. `Pague Só Pelos CNPJs Válidos` (28)
  12. `Exporte Resultado em CSV Excel` (30)
- *Ângulo 5 — CTA & Marca:*
  13. `Suba Sua Planilha CNPJ Agora` (28)
  14. `Limpe Sua Base de Empresas` (26)
  15. `Grid402 · Consulta CNPJ Lote` (28)

**Descriptions (4 · máximo 90 caracteres):**
1. `Suba CSV ou cole até 500 CNPJs e consulte Receita, Simples e CGU. Exporte para Excel.` (85)
2. `Modo Cadastral (R$ 0,06/CNPJ) ou Dossiê 360º KYB. Starter Pass R$ 12 via Pix na hora.` (85)
3. `Chega de mensalidades caras. Pague por crédito usado e processe sua base em minutos.` (84)
4. `Ideal para contadores, crédito, vendas B2B e compliance. Teste agora sem cadastro.` (82)

---

### 5.3 Ad Group 2A — `AG2A_ApiCNPJ_Receita-SemMensalidade`
- **URL Final:** `https://grid402.online/api-cnpj`
- **Display Paths:** `api-cnpj` (8) / `rest-pix-n8n` (12)

**Headlines (15 · máximo 30 caracteres):**
- *Ângulo 1 — Keyword & Velocidade:*
  1. `API Consulta CNPJ via Pix` (25)
  2. `API CNPJ Receita <15ms` (22)
  3. `API CNPJ Sem Mensalidade` (24)
- *Ângulo 2 — Preço & Contraste:*
  4. `200 Consultas CNPJ por R$ 12` (28)
  5. `R$ 0,06 por Consulta de CNPJ` (28)
  6. `Pronta Para n8n, Python e Node` (30)
- *Ângulo 3 — Segurança, LGPD & Engenharia:*
  7. `Zero-PII e Conformidade LGPD` (28)
  8. `Assinatura ECDSA Auditável` (26)
  9. `Não Cobra CNPJ Inválido (400)` (29)
- *Ângulo 4 — Quebra de Objeção & Onboarding:*
  10. `Sem Contrato de R$ 300/mês` (26)
  11. `Teste Grátis no Modo Sandbox` (28)
  12. `Integre em 2 Minutos via REST` (29)
- *Ângulo 5 — CTA & Marca:*
  13. `Token Instantâneo Após o Pix` (28)
  14. `API CNPJ Para Onboarding B2B` (28)
  15. `Grid402 · API CNPJ PayPerCall` (29)

**Descriptions (4 · máximo 90 caracteres):**
1. `API REST de CNPJ (<15ms) com razão social, CNAE e situação. R$ 12 no Pix = 200 reqs.` (84)
2. `Zero mensalidade e Zero-PII (LGPD Art. 1º). Rejeita CNPJ inválido sem cobrar crédito.` (85)
3. `Exemplos prontos para cURL, Python, n8n e MCP. Receba seu token na hora após o Pix.` (83)
4. `Troque franquias de R$ 300 a R$ 1.200/mês por créditos válidos por 180 dias. Teste já.` (86)

---

### 5.4 Ad Group 2B — `AG2B_ApiSancoes_CGU-CEIS-CNEP`
- **URL Final:** `https://grid402.online/api-sancoes-cgu`
- **Display Paths:** `api-sancoes` (11) / `ceis-cnep-cgu` (13)

**Headlines (15 · máximo 30 caracteres):**
- *Ângulo 1 — Keyword & Regulação:*
  1. `API Sanções CGU CEIS e CNEP` (27)
  2. `Consulta CEIS e CNEP via API` (28)
  3. `API Compliance Lei 12.846` (25)
- *Ângulo 2 — Preço & Contraste:*
  4. `200 Consultas CGU por R$ 12` (27)
  5. `R$ 0,06 por Checagem CEIS/CNEP` (30)
  6. `Sem Mensalidade de R$ 500+` (26)
- *Ângulo 3 — Auditoria & Caso de Uso:*
  7. `Prova Criptográfica ECDSA` (25)
  8. `Homologação de Fornecedores` (27)
  9. `JSON Pronto Para n8n e ERP` (26)
- *Ângulo 4 — Recursos Técnicos:*
  10. `Empresas Inidôneas e Punidas` (28)
  11. `KYB e Due Diligence via REST` (28)
  12. `Idempotency-Key e Spend Limit` (29)
- *Ângulo 5 — CTA & Marca:*
  13. `Integre Compliance em Minutos` (29)
  14. `Pague via Pix · Sem Contrato` (28)
  15. `Grid402 · API Sanções CGU` (25)

**Descriptions (4 · máximo 90 caracteres):**
1. `Consulte CEIS e CNEP da CGU em tempo real via API REST. R$ 12 no Pix = 200 consultas.` (85)
2. `Automatize due diligence anticorrupção (Lei 12.846/13) com prova ECDSA para auditoria.` (86)
3. `Evite plataformas de R$ 500 a R$ 2.500/mês. Pague só por chamada, sem fidelidade.` (81)
4. `Integre no n8n, Python ou ERP. Combine com /api/v1/dossier para KYB 360º completo.` (82)

---

### 5.5 Extensões de Anúncio (Assets) Obrigatórias no Google Ads

#### Sitelinks (Título ≤ 25 chars · Descrições ≤ 35 chars)
| Sitelink | Descrição Linha 1 | Descrição Linha 2 | URL |
|---|---|---|---|
| `Dossiê 360º KYB em PDF` (22) | `Receita, Simples, CEIS/CNEP e OFAC` (34) | `Prévia grátis · Pix desde R$ 4,90` (33) | `https://grid402.online/dossie-kyb` |
| `Consulta CNPJ em Lote` (21) | `Suba CSV com até 500 CNPJs` (26) | `Exporte planilha pronta para Excel` (34) | `https://grid402.online/lote-cnpj` |
| `Comprar Créditos via Pix` (24) | `Starter R$ 12 · Pro R$ 29 no Pix` (32) | `Token instantâneo · Sem contrato` (32) | `https://grid402.online/pass?tier=starter&method=pix` |
| `API CNPJ e Compliance` (21) | `REST <15ms com exemplos n8n/Python` (34) | `Zero-PII LGPD e assinatura ECDSA` (32) | `https://grid402.online/api-cnpj` |

#### Frases de Destaque / Callouts (≤ 25 chars)
- `Sem Mensalidade` (15)
- `Pagamento via Pix` (17)
- `Prévia Grátis Online` (20)
- `Zero-PII (LGPD)` (15)
- `Assinatura ECDSA` (16)
- `Latência <15ms` (14)
- `Pronto Para n8n e ERP` (21)
- `Sem Fidelidade` (14)

#### Snippets Estruturados (Cabeçalho: `Serviços`)
- `Dossiê 360º KYB PDF`, `Consulta CNPJ em Lote CSV`, `API CNPJ Receita Federal`, `API Sanções CGU CEIS/CNEP`, `API Dias Úteis ANBIMA`

#### Extensão de Preço (Tipo: `Níveis de serviço` · Moeda: `BRL`)
| Cabeçalho (≤ 25) | Preço | Unidade | Descrição (≤ 25) | URL |
|---|---:|---|---|---|
| `Micro Pass (5 Dossiês)` | R$ 4,90 | — | `50 créditos · 90 dias` | `https://grid402.online/pass?tier=micro&method=pix` |
| `Starter Pass` | R$ 12,00 | — | `400 créditos · 180 dias` | `https://grid402.online/pass?tier=starter&method=pix` |
| `Pro / Agent Pass` | R$ 29,00 | — | `1.200 créditos · 180d` | `https://grid402.online/pass?tier=pro&method=pix` |
| `Fleet / Enterprise` | R$ 115,00 | — | `6.000 créditos · 365d` | `https://grid402.online/pass?tier=fleet&method=pix` |

### 5.6 Diretrizes Visuais para Remarketing Display (Fase 2 — Alinhadas ao `MANUAL_DE_MARCA.md`)
- **Paleta:** Fundo `Obsidian Grid (#060B19)`, cards `Surface (#0B132B)`, destaque principal `Base Blue (#0052FF)`, acento luminoso `Autonomous Cyan (#00F0FF)`, tipografia `Signal White (#F8FAFC)`.
- **Tipografia:** Títulos em **Space Grotesk Bold**, corpo em **Inter**, dados/preços/rotas em **JetBrains Mono**.
- **Formatos prioritários (Google Display Responsivo):** `1200x628` (paisagem), `1200x1200` (quadrado) e `960x1200` (retrato), mantendo texto sobre imagem **< 20% da área**.
- **Conceitos visuais recomendados:**
  1. *Antes/Depois de custo:* "R$ 500/mês com contrato" (riscado) vs. "R$ 12 no Pix · 40 Dossiês KYB" com print real do PDF A4 do `/dossie-kyb`.
  2. *Print de terminal/n8n:* Node HTTP Request do n8n retornando JSON `_oracle_proof` em `<15ms` + badge "Zero-PII LGPD".

---

## 6. Plano Técnico de Tracking, Analytics, UTMs & CSP (`analytics`)

> **Status técnico: IMPLEMENTADO no código do Grid402.** A atualização de CSP (`public_html/.htaccess`), o helper `grid402_get_ads_tracking_config()` (`public_html/config.php`), o **Google Consent Mode v2** + `window.grid402Track` / `window.grid402TrackPurchase` + banner LGPD (`public_html/includes/seo_head.php`), a transparência dinâmica em `/cookies` e `/privacy` (`public_html/includes/legal_pages.php`) e a instrumentação dos eventos em `/dossie-kyb`, `/lote-cnpj`, `/pass` e `/api-*` já estão prontos. Para ativar em produção, basta preencher `GRID402_GTM_ID` (ou `GRID402_GA4_ID` + `GRID402_GOOGLE_ADS_ID` + `GRID402_GOOGLE_ADS_PURCHASE_LABEL`) no `.env`.

### 6.1 Diagnóstico do Estado Atual no Código do Grid402
- **Analytics atual:** [`public_html/includes/seo_head.php`](../public_html/includes/seo_head.php) (L76–79) carrega apenas **Umami Cloud** (`https://cloud.umami.is`), cookieless. O painel `/admin` ([`admin_cockpit_view.php`](../public_html/includes/admin_cockpit_view.php) L886) já lê UTMs via Umami.
- **Bloqueio de CSP atual:** [`public_html/.htaccess`](../public_html/.htaccess) (L38) define `Content-Security-Policy` permitindo apenas `cdn.jsdelivr.net`, `cloud.umami.is` e `gateway.umami.is` em `script-src`. **Se GTM/GA4/Google Ads forem instalados sem atualizar a CSP, o navegador bloqueará os scripts e a campanha rodará sem dados de conversão.**
- **Declaração LGPD/Cookies:** [`public_html/includes/legal_pages.php`](../public_html/includes/legal_pages.php) (L44 e L207) declara política estritamente cookieless. Ao ativar cookies de mídia (`_gcl_aw`, `_ga`), é necessário atualizar essa página e implementar **Google Consent Mode v2**.
- **Hooks reais já existentes no front-end:**
  - `dossie_kyb.php`: `umami.track('dossie_search_cnpj')` (L647), `#btn-unlock-preview-pix` (L695), `#btn-gen-pix` / `umami.track('dossie_pix_start')` (L351/896), `#btn-copy-pix` / `umami.track('pix_code_copied')` (L371/1106), `/api/v1/pass/mp-pix` (L907), `/api/v1/pass/mp-status` + `umami.track('purchase_completed')` (L963/972), `#btn-download-pdf` (L451).
  - `lote_cnpj.php`: `#btn-lote-pix` (L313), `/api/v1/pass/mp-pix` (L662), `/api/v1/pass/mp-status` (L690), `#btn-copy-lote-pix` (L327), `#btn-export-csv` (L361), helper `umami.track` (L441).
  - `pass.php`: `#btn-mp-copy-pix` (L205), `#btn-mp-verify-now` (L208).

### 6.2 Checklist de Criação e Vinculação de Contas (Do Zero)

1. **Google Analytics 4 (GA4):**
   - Criar conta/propriedade `Grid402 — Produção` (`BRL`, fuso `America/Sao_Paulo`).
   - Criar Fluxo de Dados Web para `https://grid402.online` (anotar `G-XXXXXXXXXX`).
   - Ativar Medição Otimizada (pageviews, scrolls, cliques de saída) e definir retenção de dados para **14 meses**.
2. **Google Tag Manager (GTM):**
   - Criar container Web `grid402.online` (anotar `GTM-XXXXXXX`).
   - Configurar tags: **Google Tag (GA4)**, **Conversion Linker (Vinculador de Conversões)** em *All Pages*, e tags de **Evento GA4 + Conversão Google Ads** acionadas via `dataLayer`.
3. **Google Ads:**
   - Criar conta e **pular o Modo Inteligente (Smart Campaign)** clicando em *"Alternar para o modo especialista"*.
   - Configurar faturamento em BRL (cartão ou boleto/Pix) e ativar **Codificação Automática (`gclid`)** em *Configurações da conta*.
   - Vincular **Google Ads ↔ GA4** (em *Ferramentas → Contas vinculadas*) e habilitar importação de públicos de remarketing.
   - Criar a ação de conversão nativa no Google Ads (`purchase` — categoria *Compra*, contagem **Todas**, valor dinâmico em BRL, janela de clique 30 dias) e anotar `AW-XXXXXXXXX` + `Conversion Label`.

### 6.3 Tracking Plan Oficial (Convenção Object-Action · Zero-PII)

> **Regra inviolável Zero-PII:** **Nunca** enviar no `dataLayer` ou GA4 o CNPJ consultado, razão social consultada, e-mail em texto claro, IP ou token `pass_g402_...`. Enviar apenas metadados operacionais (`tier`, `page`, `value`, `currency`, `transaction_id`, `batch_size_bucket`).

| Event Name (GA4 / `dataLayer`) | Categoria | Origem / Hook Real no Grid402 | Propriedades Permitidas (Zero-PII) | Ação no Google Ads |
|---|---|---|---|---|
| `preview_cnpj_searched` | Engajamento | `dossie_kyb.php:647` (substituir/espelhar `dossie_search_cnpj`) | `page: 'dossie_kyb'` | Observação / Público Remarketing |
| `lote_csv_loaded` | Engajamento | `lote_cnpj.php` (ao carregar/colar CNPJs) | `mode` (`cadastral`\|`dossier`), `batch_bucket` (`1-10`, `11-50`, `51-200`, `201-500`) | Observação / Público Remarketing |
| `api_docs_snippet_copied` | Engajamento | `seo_landing.php` (cópia de cURL/Python/n8n) | `page`, `snippet_lang` (`curl`\|`python`\|`n8n`) | Observação / Público Remarketing |
| `pix_checkout_started` | Micro-conversão | `dossie_kyb.php:896` (`#btn-gen-pix` / `#btn-unlock-preview-pix`), `lote_cnpj.php:662` (`#btn-lote-pix`), `pass.php` (`/api/v1/pass/mp-pix`) | `page`, `tier`, `value`, `currency: 'BRL'`, `payment_method: 'pix'` | **Conversão Secundária** (não otimizar lances; usar para diagnóstico + Remarketing Quente) |
| `pix_code_copied` | Micro-conversão | `dossie_kyb.php:1106` (`#btn-copy-pix`), `lote_cnpj.php:327` (`#btn-copy-lote-pix`), `pass.php:205` (`#btn-mp-copy-pix`) | `page`, `tier` | **Conversão Secundária** |
| **`purchase`** | **Conversão Principal** | Confirmação aprovada de `/api/v1/pass/mp-status` (`dossie_kyb.php:972`, `lote_cnpj.php:690`, `pass.php`) | **`transaction_id`** (`order_id`), **`value`** (ex.: `12.00`), **`currency: 'BRL'`**, `tier`, `page`, `payment_method: 'pix'` | **Conversão Primária** (usada para ROAS/CPA e Smart Bidding futuro) |
| `dossier_pdf_downloaded` | Ativação | `dossie_kyb.php:451` (`#btn-download-pdf`) | `page: 'dossie_kyb'` | Observação (qualidade pós-compra) |
| `lote_csv_exported` | Ativação | `lote_cnpj.php:361` (`#btn-export-csv`) | `mode`, `batch_bucket` | Observação (qualidade pós-compra) |

### 6.4 Especificação Técnica Implementada no Código

Os 3 pontos técnicos abaixo já foram aplicados no repositório e são ativados automaticamente via `.env` (sem novo deploy de código):

1. **Atualização da CSP em `public_html/.htaccess` (linha 38):** adicionar com mínimo privilégio os domínios do GTM, GA4 e Google Ads:
   - `script-src`: adicionar `https://www.googletagmanager.com https://www.googleadservices.com https://googleads.g.doubleclick.net`
   - `connect-src`: adicionar `https://www.google-analytics.com https://region1.google-analytics.com https://www.googletagmanager.com https://googleads.g.doubleclick.net https://www.googleadservices.com https://www.google.com https://www.google.com.br`
   - `img-src`: já permite `https:` (cobre pixels de imagem do Google Ads)
   - `frame-src`: adicionar `https://www.googletagmanager.com https://bid.g.doubleclick.net`

2. **Consent Mode v2 + GTM + Helper Unificado em `public_html/includes/seo_head.php`:**
   ```html
   <script>
     window.dataLayer = window.dataLayer || [];
     function gtag(){ dataLayer.push(arguments); }
     // Consent Mode v2 padrão (atualizar via banner LGPD ao aceitar)
     gtag('consent', 'default', {
       ad_storage: 'denied',
       ad_user_data: 'denied',
       ad_personalization: 'denied',
       analytics_storage: 'denied',
       wait_for_update: 500
     });

     // Helper unificado: espelha eventos para Umami + GTM/GA4 sem PII
     window.grid402Track = function(eventName, params) {
       var safeParams = Object.assign({}, params || {});
       delete safeParams.cnpj;
       delete safeParams.email;
       delete safeParams.token;
       try { if (window.umami && typeof window.umami.track === 'function') window.umami.track(eventName, safeParams); } catch (_) {}
       try { window.dataLayer.push(Object.assign({ event: eventName }, safeParams)); } catch (_) {}
     };
   </script>
   <!-- Snippet GTM-XXXXXXX aqui -->
   ```

3. **Atualização LGPD em `public_html/includes/legal_pages.php`:** documentar os cookies `_ga`, `_ga_*` e `_gcl_aw` (medição de conversão de anúncios Google Ads) com finalidade, prazo de retenção e opção de revogação pelo banner de consentimento.

### 6.5 Estratégia de UTMs & Modelo de Acompanhamento (Tracking Template)

Configurar em **Google Ads → Configurações da conta → Acompanhamento → Modelo de acompanhamento**:
```text
{lpurl}?utm_source=google&utm_medium=cpc&utm_campaign={_campaign}&utm_content={_adgroup}&utm_term={keyword}
```
*(O parâmetro `gclid` é anexado automaticamente pelo Auto-tagging; manter `utm_*` garante leitura limpa também no **Umami** e no painel `/admin`.)*

| Campanha / Ad Group | Custom Parameter `_campaign` | Custom Parameter `_adgroup` | Exemplo de URL Final Rastreada |
|---|---|---|---|
| **1A — Dossiê KYB** | `br_kyb_lote_pix` | `ag1a_dossie_kyb` | `https://grid402.online/dossie-kyb?utm_source=google&utm_medium=cpc&utm_campaign=br_kyb_lote_pix&utm_content=ag1a_dossie_kyb&utm_term={keyword}` |
| **1B — Lote CNPJ** | `br_kyb_lote_pix` | `ag1b_lote_cnpj` | `https://grid402.online/lote-cnpj?utm_source=google&utm_medium=cpc&utm_campaign=br_kyb_lote_pix&utm_content=ag1b_lote_cnpj&utm_term={keyword}` |
| **2A — API CNPJ** | `br_devs_apis_pix` | `ag2a_api_cnpj` | `https://grid402.online/api-cnpj?utm_source=google&utm_medium=cpc&utm_campaign=br_devs_apis_pix&utm_content=ag2a_api_cnpj&utm_term={keyword}` |
| **2B — API Sanções CGU** | `br_devs_apis_pix` | `ag2b_api_sancoes` | `https://grid402.online/api-sancoes-cgu?utm_source=google&utm_medium=cpc&utm_campaign=br_devs_apis_pix&utm_content=ag2b_api_sancoes&utm_term={keyword}` |

### 6.6 Checklist de Validação Pré-Lançamento (QA Obrigatório)
- [ ] Abrir DevTools → Console em `/dossie-kyb`, `/lote-cnpj`, `/api-cnpj`, `/api-sancoes-cgu` e `/pass` e confirmar **0 erros de `Content-Security-Policy`**.
- [ ] Validar no **GTM Preview Mode** e **GA4 DebugView** o disparo único (sem duplicidade) de `preview_cnpj_searched`, `pix_checkout_started` e `pix_code_copied`.
- [ ] Executar **1 compra real de teste (`Micro Pass` R$ 4,90)** via Pix e confirmar:
  - Evento `purchase` disparado **exatamente 1 vez** com `value: 4.90`, `currency: 'BRL'` e `transaction_id` igual ao `order_id`;
  - Recarregar a página não dispara `purchase` duplicado;
  - Conversão contabilizada no painel do Google Ads (Tag Assistant) e no painel `/admin` do Grid402;
  - Nenhum dado PII (CNPJ, e-mail ou `pass_g402_...`) aparece nos parâmetros do GA4.

---

## 7. Rotina de Operação, Otimização & Iteration Log

### 7.1 Checklist Semanal (30 min toda segunda-feira)
- [ ] **Ritmo de verba (pacing):** gasto real vs. orçamento mensal (R$ 500–1.500).
- [ ] **Termos de pesquisa (Search Terms):** adicionar novas palavras negativas (especialmente variações de "grátis", "MEI", "CPF").
- [ ] **Funil ponta a ponta:** comparar Cliques → `preview_cnpj_searched` / `lote_csv_loaded` → `pix_checkout_started` → `purchase` (conferir GA4 vs. `/admin` para detectar discrepâncias de atribuição).
- [ ] **Performance por Ad Group e Dispositivo:** pausar termos caros sem micro-conversão; revisar Mobile vs. Desktop.
- [ ] **Saúde dos anúncios:** checar aprovações de política (termos financeiros/Receita Federal podem sofrer revisão automática) e status de Assets/Extensões.

### 7.2 Matriz de Diagnóstico Rápido

| Sintoma | Causa Provável | Ação Corretiva Imediata |
|---|---|---|
| **CTR < 3% no Search** | Termos irrelevantes ou títulos genéricos | Negativar termos informacionais; revisar relevância entre palavra-chave e Headlines 1–3 |
| **Cliques ok, mas `preview_cnpj_searched` < 15%** | Desalinhamento de promessa ou lentidão na LP | Conferir velocidade mobile e garantir que o CTA da prévia grátis esteja visível acima da dobra |
| **Muitos `pix_checkout_started`, mas `purchase` < 25%** | Fricção no QR Code Pix ou desconfiança no valor | Testar tempo de polling do `/api/v1/pass/mp-status`, reforçar prova social/garantia técnica e checar se o usuário copia o código mas abandona |
| **CPA alto + ticket médio < R$ 10** | Excesso de compras no `Micro Pass` (R$ 4,90) | Destacar visualmente o `Starter Pass` (R$ 12 — melhor custo/dossiê) e focar verba em `/lote-cnpj` e `/api-cnpj` |
| **CPC acima do teto sem entrega** | Teto de CPC muito baixo para o leilão | Subir teto em +15–20% gradualmente ou concentrar verba nas palavras-chave de cauda longa |

### 7.3 Regras de Iteração de Criativos (`ad-creative`)
- **Mínimo estatístico antes de julgar:** aguardar **≥ 1.000 impressões** ou **≥ 100 cliques** por RSA antes de substituir títulos classificados como *Baixo* no relatório de recursos do Google Ads.
- **Testar 1 variável por rodada:** substituir apenas os 3–4 títulos de pior desempenho por novos ângulos mantendo os vencedores intactos.
- **Modelo de Iteration Log (preencher a cada 15–30 dias):**

```markdown
## Iteration Log — Rodada #[N]
- Data: DD/MM/AAAA
- Ad Group analisado: [AG1A / AG1B / AG2A / AG2B]
- Melhores recursos (CTR / Conversão): "[Headline]" — CTR X% | CPA R$ Y
- Piores recursos pausados: "[Headline]" — motivo
- Novos ângulos em teste: [lista]
- Decisão de orçamento: [manter / +20% / realocar]
```
