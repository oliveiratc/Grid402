# Playbook Comercial de Outbound B2B — Primeiros Clientes Pagantes (Grid402)

> **Objetivo:** Fechar os primeiros **10 a 30 compradores pagantes reais** via Pix (`R$ 4,90 / R$ 12 / R$ 29 / R$ 115`) ou recorrência em 14 dias, mirando empresas e profissionais que **já pagam caro** (R$ 300 a R$ 1.500/mês) ou perdem tempo checando CNPJ, Simples Nacional, Sanções CGU e dias úteis ANBIMA manualmente.

---

## 0. Salvaguardas Jurídicas e de Privacidade Obrigatórias (LGPD / GDPR / ePrivacy)

> Antes de executar qualquer abordagem descrita neste playbook, observe rigorosamente as regras estabelecidas na avaliação de legítimo interesse ([`docs/legal/LIA.md`](../legal/LIA.md)):

1. **Base Legal B2B (LIA — LGPD Art. 7º, IX e Art. 10 / GDPR Art. 6(1)(f)):** A abordagem aplica-se **exclusivamente a contatos corporativos/profissionais** no contexto estrito da função empresarial do destinatário, utilizando apenas dados tornados manifestamente públicos ou canais profissionais de negócio.
2. **Proibições Estritas:**
   - **Proibido scraping automatizado** de perfis pessoais, extração em massa de telefones/e-mails privados ou compra de mailings de origem não comprovada;
   - **Proibido disparo automatizado / em massa não solicitado no WhatsApp** ou envio a contatos de consumidores finais (B2C); utilize WhatsApp apenas quando houver contato comercial público da empresa ou solicitação prévia do destinatário;
   - **Diretiva ePrivacy (UE/EEE):** Não enviar cold e-mail para caixas postais nominais de titulares sediados na União Europeia/EEE onde a legislação nacional exigir opt-in prévio expresso; priorizar caixas funcionais corporativas (`contato@`, `compras@`, `compliance@`) ou canais com permissão prévia.
3. **Opt-Out Obrigatório em Toda Mensagem (1 Clique + Supressão Imediata):**
   - Em cold e-mails automatizados/individuais, incluir obrigatoriamente cabeçalho SMTP **`List-Unsubscribe`** (`<mailto:contato@grid402.online?subject=opt-out>`) e rodapé visível com link direto de descadastramento e link para `/privacy`;
   - Em mensagens diretas (LinkedIn / WhatsApp comercial), finalizar sempre com aviso claro de descadastramento imediato (*"Se preferir não receber contatos sobre este tema, basta responder SAIR que removo na hora."*);
   - Registrar todo pedido de opt-out em lista permanente de bloqueio antes do próximo ciclo diário.

---

## 1. Perfis de Cliente Ideal (ICP) com Dor Imediata

| Segmento ICP | Dor Principal | Oferta Grid402 que Fecha na Hora | Ticket Esperado |
|---|---|---|---|
| **1. Escritórios de Contabilidade e BPO Financeiro** | Consultam CNPJ, Simples/MEI, dias úteis ANBIMA e regularidade de fornecedores manualmente todos os dias | Gerador PDF `/dossie-kyb`, `/lote-cnpj` e `/calculadora-dias-uteis-anbima` (5 grátis/dia → Pix **Micro R$ 4,90 = 5 dossiês** ou **Starter R$ 12 = 40 dossiês**) | R$ 4,90 → R$ 12 → R$ 29/mês |
| **2. Agências de Automação (n8n / Make / IA)** | Precisam enriquecer CNPJ, validar e-mails B2B e extrair sites para RAG sem mensalidade cara | Session Pass **Pro R$ 29 (1.200 cr · 180d)** ou **Fleet R$ 115 (6.000 cr · 365d)** | R$ 29 → R$ 115/mês |
| **3. Factorings, FIDCs, Correspondentes e Deptos. de Compras** | Homologação de sacados/fornecedores com evidência auditável (CGU CEIS/CNEP + Receita) | Dossiê 360º KYB PDF com assinatura criptográfica ECDSA (`_oracle_proof`) | R$ 29 → R$ 115/mês |
| **4. Desenvolvedores de Agentes IA (Web3 / MCP / Base / Solana)** | Precisam de ferramentas baratas (`0.0050 USDC`) para extrair Markdown (`/extract`), validar e-mail (`/email-verify`) e KYB | Gasless x402 via PayAI (Base, Polygon, Arbitrum, Solana) ou `npx -y grid402-mcp` | 2 a 20 USDC/lote |

---

## 2. Cadência Diária Enxuta (45 min/dia — Meta: 15 abordagens qualificadas/dia)

1. **Lista diária manual e qualificada (10 min):** Identificar manualmente no LinkedIn ou diretórios corporativos públicos até 15 decisores B2B reais (sem scraping automatizado e filtrando fora quem constar na lista de opt-out).
2. **Dossiê Isca Personalizado (10 min):** Acessar `https://grid402.online/dossie-kyb`, consultar o CNPJ público de exemplo (sem expor CPF/dados de sócio) e preparar uma prévia ilustrativa.
3. **Envio direto (25 min):** Enviar 1 mensagem curta, contextualizada ao cargo, sem anexos pesados e com aviso explícito de opt-out e link `/privacy`.

---

## 3. Scripts Prontos (LinkedIn DM / Canal Comercial Autorizado e Cold E-mail B2B)

### Script A — LinkedIn DM para Escritórios de Contabilidade e BPO Financeiro
> Olá [Nome], tudo bem? Vi que você lidera a operação contábil/financeira na [Empresa].
>
> Desenvolvemos uma ferramenta online sem assinatura fixa que gera um **Dossiê 360º de CNPJ em PDF** (Receita Federal + Simples/MEI + Sanções CGU CEIS/CNEP + Classificação Determinística de Regras) para apoio à conferência cadastral.
>
> Dá para ver a prévia grátis e começar com **5 dossiês completos por R$ 4,90 no Pix** (ou **40 dossiês por R$ 12** = R$ 0,30 cada), além de validação em lote (`/lote-cnpj`):
> https://grid402.online/dossie-kyb
>
> Se preferir não receber mensagens sobre este tema, basta avisar que removo imediatamente. Política de privacidade: https://grid402.online/privacy

### Script B — LinkedIn DM / Comunidades para Agências de Automação (n8n / Make / IA)
> Fala [Nome]! Vi seu trabalho com automações B2B e n8n.
>
> Lançamos no Grid402 **32 APIs prontas para n8n e Agentes IA** sem mensalidade e sem chave burocrática — incluindo:
> - `/api/v1/dossier` (CNPJ + Simples + Sanções CGU CEIS/CNEP em 1 chamada)
> - `/api/v1/extract` (URL para Markdown limpo em RAM para LLM/RAG)
> - `POST /api/v1/email-verify` (MX/SPF/DMARC + descartáveis com corpo JSON sem exposição em URL)
> - `/api/v1/workdays` (dias úteis bancários D+N)
>
> Com **R$ 12 no Pix** você pega 400 créditos na hora (`pass_g402_...`) para conectar num nó HTTP Request:
> https://grid402.online/pass?tier=starter&method=pix
>
> Caso não tenha interesse, só avisar para eu não enviar novos contatos. Privacidade: https://grid402.online/privacy

### Script C — Cold E-mail Curto B2B para Compras / Compliance / Factoring
- **Headers obrigatórios:** `List-Unsubscribe: <mailto:contato@grid402.online?subject=opt-out>, <https://grid402.online/privacy>`
- **Assunto:** Dossiê CNPJ + Sanções CGU (CEIS/CNEP) em PDF por R$ 0,30
- **Corpo:**
  > Olá [Nome],
  >
  > Vocês hoje checam situação cadastral, Simples Nacional e sanções federais da CGU (CEIS/CNEP) na homologação de novos fornecedores/clientes?
  >
  > No **Grid402** consolidamos essas fontes públicas oficiais em um **Dossiê 360º KYB** com classificação determinística explicável, exportação em PDF e assinatura criptográfica ECDSA para trilha técnica de auditoria — com foco corporativo e minimização de dados (LGPD / GDPR).
  >
  > - Sem contrato e sem mensalidade obrigatória
  > - **Micro Pass:** R$ 4,90 no Pix = 50 créditos (= **5 dossiês completos**, validade 90 dias)
> - **Starter Pass:** R$ 12 no Pix = 400 créditos (= **40 dossiês completos**, validade 180 dias)
  > - **Pro Pass:** R$ 29 no Pix = 1.200 créditos (= **120 dossiês**, validade 180 dias)
  > - **Fleet Pass:** R$ 115 no Pix = 6.000 créditos (= **600 dossiês**, validade 365 dias)
  >
  > Teste uma prévia gratuita agora: https://grid402.online/dossie-kyb
  >
  > ---
  > Identificação e Privacidade: https://grid402.online/privacy · Termos: https://grid402.online/terms  
  > Para não receber mais contatos comerciais, responda este e-mail com **"Descadastrar"** ou escreva para `contato@grid402.online` (remoção imediata).

### Script D — Comunidades Web3 / AI Agents (Discord Base, PayAI, Solana, MCP)
> We just shipped **Grid402 — 32 verifiable public-data & agent utility endpoints** with **gasless x402 v2 settlement via CDP/PayAI across Base, Polygon, Arbitrum, and Solana** (plus `$5` Stripe USD card checkout):
> - `GET /api/v1/extract?url=...` — SSRF-hardened Web-to-Markdown in RAM (`0.0050 USDC`)
> - `POST /api/v1/email-verify` — JSON-body RFC/MX/SPF/DMARC/disposable audit (`0.0050 USDC`)
> - `GET /api/v1/dossier?cnpj=...` — Brazilian KYB 360 Deterministic Rule-Classified Dossier (`0.0500 USDC`)
> - 34 MCP tools (`npx -y grid402-mcp` + hosted `/mcp` with immediate `@x402/mcp` challenge) + ECDSA secp256k1 `_oracle_proof` on every response.
> Try free (3 req/day): `curl -sL -H "X-Payment: demo" "https://grid402.online/api/v1/extract?url=https://example.com"`

---

## 4. Acompanhamento de Conversão (Métrica Diária)
Acompanhe diariamente via painel `/admin` (ou métricas agregadas sem PII):
- **Cliques / visitas em `/dossie-kyb` e `/pass`**
- **Pedidos Pix gerados vs. Pix aprovados**
- **Liquidações x402 via PayAI por rede** (`Base`, `Polygon`, `Arbitrum`, `Solana`)
- **Controle obrigatório de opt-out / descadastramento imediato** antes de qualquer follow-up.
