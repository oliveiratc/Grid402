# Grid402 // Alavancas Não Convencionais de Faturamento Rápido (Orçamento Zero)

> **Documento estratégico e operacional de receita rápida (M1).**  
> **Domínio Canônico:** `https://grid402.online`  
> **Carteira / Oráculo Oficial:** `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90` (Base Mainnet `eip155:8453`)  
> **Restrição Invariante (`R3`):** **Orçamento R$ 0,00 / US$ 0,00** para mídia paga, tráfego pago ou aquisição de ferramentas pagas. Todas as ações apoiam-se exclusivamente em melhorias de produto/funil, ativos já existentes no repositório, distribuição orgânica e abordagem B2B direta em conformidade com [`docs/legal/LIA.md`](../legal/LIA.md).

---

## 1. Diagnóstico Objetivo do Estado Atual (Baseado nos Ativos Reais do Repositório)

### 1.1 Inventário Técnico Verificado em Produção
Uma auditoria direta no código-fonte de `c:\Antigravity\Projetos\Grid402` confirma que o Grid402 já dispõe de infraestrutura completa de entrega, prova criptográfica e cobrança multi-trilho, sem dependência de banco de dados relacional (**Zero-DB / Zero-PII**):

1. **Catálogo de APIs & Garantias Técnicas:**
   - **`35` micro-serviços utilitários operantes** em `public_html/config.php` (`grid402_get_utility_services()`), cobrindo dados corporativos e regulatórios do Brasil (`/api/v1/cnpj`, `/api/v1/simples`, `/api/v1/sanctions`, `/api/v1/compliance`, `/api/v1/dossier`, `/api/v1/cep`, `/api/v1/workdays`, `/api/v1/holidays`, `/api/v1/indicators`, `/api/v1/bcb-sgs`, `/api/v1/inflation-br`, `/api/v1/macro-br`), compliance global e DevSecOps (`/api/v1/ofac`, `/api/v1/lei`, `/api/v1/abn`, `/api/v1/sec-company`, `/api/v1/vuln-audit`, `/api/v1/email-verify`, `/api/v1/extract`) e infraestrutura/Web3 (`/api/v1/domain-audit`, `/api/v1/dns`, `/api/v1/ssl`, `/api/v1/asn`, `/api/v1/token-safety`, `/api/v1/prediction-markets`, `/api/v1/chain-telemetry`, `POST /api/v1/batch`, `POST /api/v1/verify`).
   - **Política Fail-Closed:** indisponibilidade de upstream retorna `HTTP 503` com **zero cobrança** (e estorno parcial automático em `POST /api/v1/batch`).
   - **Proveniência e Assinatura Criptográfica:** todas as respostas válidas carregam metadados `_meta` e assinatura ECDSA `secp256k1` (`_oracle_proof` em `public_html/services/oracle_signer.php`), além de geração de PDF 1.4 oficial em `public_html/services/dossier_pdf.php`.

2. **Camada de Cobrança Multi-Trilho Já Integrada (`mercadopago.php`, `mp_subscriptions.php`, `stripe.php`, `x402.php`):**
   - **Pix BRL & Assinaturas Recorrentes Mercado Pago** (`public_html/services/mercadopago.php` e `public_html/services/mp_subscriptions.php`):
     - `micro`: **R$ 4,90** (`50` créditos · validade `90` dias · equivale a `5` Dossiês KYB ou `50` chamadas padrão)
     - `starter`: **R$ 12,00** (`400` créditos · validade `180` dias · equivale a `40` Dossiês KYB ou `400` chamadas padrão)
     - `pro`: **R$ 29,00** (`1.200` créditos · `1.000` base + `200` bônus · validade `180` dias)
     - `fleet`: **R$ 115,00** (`6.000` créditos · `4.000` base + `2.000` bônus · validade `365` dias)
     - `finance_pack`: **R$ 29,90** (`10.000` créditos · validade `365` dias)
     - Recorrência automática Mercado Pago Preapproval: `pro_monthly` (**R$ 29,00/mês** · `1.500` créditos/ciclo · extensão `45` dias) e `fleet_monthly` (**R$ 99,00/mês** · `6.000` créditos/ciclo · extensão `45` dias).
   - **Stripe USD (Cartão Internacional / Apple Pay / Google Pay)** (`public_html/services/stripe.php`):
     - `starter_usd`: **US$ 5,00** (`1.000` créditos · `180` dias)
     - `pro_monthly_usd`: **US$ 15,00/mês** (`3.500` créditos/ciclo · assinatura recorrente)
     - `fleet_monthly_usd`: **US$ 49,00/mês** (`15.000` créditos/ciclo · assinatura recorrente)
   - **HTTP x402 v2 Multi-Chain & Session Pass** (`public_html/x402.php`, `facilitator.php`, `pass.php`, `pass_checkout.php`, `pass_repository.php`):
     - Liquidação gasless via PayAI/CDP em USDC (`0.0050` a `0.0500 USDC`), `Idempotency-Key` (TTL `300s`), Spend Controls (`daily_credit_limit`, `allowed_endpoints`), e extrato Zero-PII CSV/JSON (`/api/v1/pass/statement`).

3. **Ativos de Distribuição e Aquisição Orgânica Existentes:**
   - **Ecossistema Agentes & Devs:** servidor MCP remoto (`public_html/mcp.php`), pacote npm `grid402-mcp` (`v2.3.1`, **`37` ferramentas MCP**), SDKs em `sdk/node` e `python/`, node comunitário `@oliveiratco1/n8n-nodes-grid402` (`integrations/n8n-nodes-grid402`), workflows prontos em `examples/n8n/`, Action DevSecOps em `examples/github_action_vuln_audit.yml`, provedores `integrations/agentkit` e `integrations/elizaos`, além de `docs/revenue/rapidapi-pack.md`, `docs/revenue/n8n-creator-submission.md` e `docs/revenue/directory-checklist.md`.
   - **Web Self-Service & SEO/GEO:** 4 ferramentas web gratuitas (`public_html/dossie_kyb.php`, `lote_cnpj.php`, `calculadora_anbima.php`, `verificador_email.php`), 12 landings SEO (`public_html/seo_landing.php`), 4 guias SSR (`public_html/includes/guides_catalog.php`), programa de indicação e builders `/growth` (`public_html/growth_program.php` + `growth.php`, creditando `+25` créditos por indicação validada e `+100` créditos para builders) e autopilot orgânico em `automation/organic/`.

### 1.2 Gargalos Reais que Freiam a Conversão Rápida Hoje
Apesar da base técnica robusta, a análise direta do funil em `public_html/` revela **4 gargalos de conversão imediata** que desperdiçam tráfego e oportunidades de receita:

1. **QR Code "Beco Sem Saída" em Todo PDF Emitido (`dossier_pdf.php` → `trust.php?verify=`):**
   - Na linha 785 de `public_html/services/dossier_pdf.php`, cada Dossiê PDF oficial já imprime um QR Code vetorial apontando para `https://grid402.online/trust?verify=<hash16>`. Contudo, `public_html/trust.php` ainda não lê `$_GET['verify']` e não existe nenhuma página humana `/verificar` conectada ao `POST /api/v1/verify` (que hoje atende apenas chamadas JSON de máquina).
   - **Impacto na receita:** toda contraparte (comprador, banco, factoring, corretor, advogado) que recebe o PDF de um fornecedor e escaneia o QR Code cai em uma página genérica em inglês, sem verificação visual do documento e **sem CTA para emitir seus próprios dossiês por R$ 4,90**.
2. **Fluxo Unilateral no `/dossie-kyb` (Falta a "Homologação Reversa"):**
   - Hoje `/dossie-kyb` pressupõe que apenas o comprador/analista paga para consultar. Na dinâmica real de compras B2B, marketplaces, construtoras, transportadoras e imobiliárias, **quem precisa provar regularidade rapidamente é o fornecedor/parceiro**. Falta um fluxo de 1 clique para o comprador gerar um link compartilhável (`/dossie-kyb?cnpj=...&solicitar=1&solicitante=...`) em que o **próprio fornecedor** paga `R$ 4,90` no Pix (`micro`) e entrega o PDF autenticado.
3. **Ausência de Ferramenta Web Gratuita para Domínio, SSL/TLS e Entregabilidade (`domain-audit` + `email-verify`):**
   - O backend já cobra `0.0150 USDC` (`3` créditos) em `/api/v1/domain-audit` e `0.0050 USDC` (`1` crédito) em `/api/v1/dns`, `/api/v1/ssl`, `/api/v1/asn` e `/api/v1/email-verify`, mas não possui uma porta de entrada web gratuita combinando **Saúde de Domínio + SSL/TLS + SPF/DMARC** para capturar agências digitais, devhouses, e-commerces, SaaS e equipes de TI/Compras e convertê-los para Starter Pix (`R$ 12`), Stripe (`$5`) ou automações n8n.
4. **Upsell Recorrente Estático no `/lote-cnpj`:**
   - `public_html/lote_cnpj.php` já exibe o bloco `#monthly-subscriptions-cta` (`Pro Mensal R$ 29/mês` e `Fleet Mensal R$ 99/mês`), porém sem cálculo dinâmico de economia para o tamanho do CSV carregado pelo usuário e sem exportação pronta de re-checagem periódica para n8n.

---

## 2. Alavancas Não Convencionais de Faturamento Rápido (R1 e R3 — Orçamento Zero)

As **6 alavancas** abaixo foram desenhadas fora do padrão tradicional de "anúncio para API" e cobrem os três eixos estratégicos exigidos (**Mercado BR B2B**, **Ecossistema Global de Agentes de IA & Devs** e **Canais Alternativos**), operando 100% com **orçamento R$ 0 / US$ 0**.

| # | Alavanca Fora da Caixa | Eixo Estratégico | Público Comprador (ICP) | Modelo de Cobrança Real | Caminho Completo (Descoberta → Pagamento) | Velocidade de Caixa |
|---|---|---|---|---|---|---|
| **A1** | **Homologação Reversa de Fornecedor + QR Code Viral (`/dossie-kyb?solicitar=1` + `/verificar` + `trust.php?verify=`)** | Mercado BR B2B + Canal Viral B2B2B | Fornecedores em homologação (ponta pagadora inicial); Deptos. de Compras, Contabilidades, BPOs, FIDCs, Factorings, Imobiliárias | **Micro Pix** (`R$ 4,90` = 5 dossiês) → **Starter** (`R$ 12` = 40 dossiês) → **Pro/Fleet** (`R$ 29` / `R$ 115`) | Comprador/contador usa o gerador em `/dossie-kyb` e envia link `?cnpj=...&solicitar=1&solicitante=...` ao fornecedor → Fornecedor paga `R$ 4,90` no Pix e entrega o PDF assinado → Receptor escaneia o QR Code → `trust.php?verify=` direciona para `/verificar?hash=...` → Receptor valida assinatura Zero-DB e converte como novo comprador/solicitante | **Altíssima (1–7 dias)** |
| **A2** | **Diagnóstico Express de Domínio, SSL e Entregabilidade B2B (`/diagnostico-dominio` + `/api/v1/tools/domain-check`)** | Mercado BR B2B + Agências/DevOps Global | Agências digitais, devhouses, SaaS, e-commerces, times de SecOps, TI e Compras (due diligence de fornecedor digital) | **3 testes grátis/dia** (`domain-check`) → **Starter Pix** (`R$ 12` = 400 cr = `133` auditorias `/domain-audit`) ou **Stripe** (`$5` = 1.000 cr = `333` auditorias) | Busca orgânica ou abordagem direta B2B enviando o link do diagnóstico do próprio domínio do prospect → Ferramenta exibe Score 0–100 + achado crítico (ex.: `MISSING_DMARC` ou SSL próximo do vencimento) + campos bloqueados (`locked_insights`: BGP/ASN, zona DNS completa, prova ECDSA) → Conversão 1 clique para Pix `R$ 12` ou Stripe `$5` | **Muito Alta (3–10 dias)** |
| **A3** | **Monitoramento Contínuo de Carteira B2B no `/lote-cnpj` (Upsell Recorrente para `pro_monthly` / `fleet_monthly`)** | Mercado BR B2B Recorrente (MRR) | Escritórios de contabilidade, BPOs financeiros, FIDCs, factorings, equipes de compras e crédito | **Assinatura Mercado Pago Preapproval**: `pro_monthly` (**R$ 29/mês** · 1.500 cr = 750 CNPJs ou 150 dossiês) e `fleet_monthly` (**R$ 99/mês** · 6.000 cr = 3.000 CNPJs ou 600 dossiês) | Usuário sobe planilha CSV no `/lote-cnpj` (100% client-side, Zero-PII) → vê prévia gratuita de 3 CNPJs + projeção dinâmica comparando custo avulso vs. plano mensal para a quantidade exata de linhas da sua carteira → baixa JSON pronto de monitoramento semanal no n8n → assina `pro_monthly` ou `fleet_monthly` via Mercado Pago | **Alta (7–14 dias)** |
| **A4** | **Pay-Per-Audit DevSecOps Gate (`examples/github_action_vuln_audit.yml` + `/api/v1/vuln-audit` + `$5` Stripe Pass)** | Ecossistema Global de Devs & Agentes de IA | Times enxutos, indie hackers, agências de software e usuários de agentes de código (Cursor, Claude Code, Codex) | **Stripe Starter USD** (`$5,00` = 1.000 checks OSV + CISA KEV, sem carteira Web3) ou **x402 USDC** (`$0.0050`/pacote) | Publicação orgânica no Show HN, Dev.to, r/devops e GitHub (template copiado em 1 minuto) → Time testa no PR sem secret (contrato `402` sem cobrança) → Compra `$5` no Stripe (`/pass?tier=starter_usd&lang=en`) → Cola `GRID402_SESSION_PASS` nas secrets do GitHub Actions evitando ferramentas pagas de US$ 49–US$ 200/assento | **Média-Alta (7–21 dias)** |
| **A5** | **Kit Agência "Compliance & Qualificação WhatsApp/n8n para Revenda" + `/growth`** | Canal Alternativo (Parcerias B2B2B) | Agências e freelancers de n8n/Make/CRM que vendem setups de R$ 1.500–R$ 4.000 para clientes finais B2B | **Starter** (`R$ 12`), **Pro** (`R$ 29`), **Fleet** (`R$ 115`) ou **Recorrente** (`R$ 29`/`R$ 99`) + recompensas `/growth` (`+25` créditos/indicação, `+100` créditos/builder) | Divulgação em comunidades n8n Brasil, YouTube/TabNews e templates oficiais (`docs/revenue/n8n-creator-submission.md`, `examples/n8n/`) → Agência usa `X-Payment: demo` para validar o fluxo do cliente → Cliente final ou agência ativa Pix `R$ 12`–`R$ 115` e cadastra código de indicação em `/growth` para ganhar créditos bônus na carteira/passe | **Alta (5–14 dias)** |
| **A6** | **Distribuição Direta em Diretórios MCP/x402 & "Agent Discovery Without Wallet"** | Ecossistema Global de Agentes de IA | Agentes autônomos (MCP, Coinbase AgentKit, ElizaOS) e operadores humanos sem carteira cripto | **x402 USDC gasless** (`0.0050`–`0.0500 USDC` via PayAI em Base, Polygon, Arbitrum, Solana) ou **Stripe `$5`** / **RapidAPI** (`$9,90`–`$79/mês`) | Agente ou dev encontra `grid402-mcp` (`v2.3.1`, 37 tools) em `mcp.so`, Glama, x402scan, PayAI Bazaar ou RapidAPI → Recebe desafio HTTP `402` contendo `sandbox_test` (`X-Payment: demo`), `stripe_usd_url` (`/pass?tier=starter_usd&lang=en`), `quick_pix_pass_url` (`/pass?tier=starter&method=pix`) e settlement x402 → Converte sem fricção de carteira | **Contínua (7–30 dias)** |

### Detalhamento Operacional por Alavanca

#### A1 — Homologação Reversa de Fornecedor + QR Code Viral (Eixo BR B2B + Canal Viral B2B2B)
- **Por que é fora da caixa:** Em vez de tentar convencer um comprador a pagar por um SaaS novo antes de ter volume recorrente, o Grid402 transforma **o processo burocrático de homologação** em motor de aquisição. Uma empresa compradora (construtora, transportadora, marketplace, FIDC ou escritório contábil) gera gratuitamente um link `/dossie-kyb?cnpj=<CNPJ>&solicitar=1&solicitante=<Empresa>` e pede ao próprio fornecedor o Dossiê 360º autenticado. O fornecedor vê dor imediata ("preciso fechar esse contrato / ser aprovado hoje") e paga **R$ 4,90 no Pix** (`micro`, 5 dossiês) na hora.
- **Efeito multiplicador do QR Code (`/verificar`):** Todo PDF gerado por `dossier_pdf.php` imprime o QR Code para `/trust?verify=<hash16>`. Ao conectar `trust.php?verify=` ao verificador humano `/verificar?hash=...` (com checagem criptográfica real via `POST /api/v1/verify` e política explícita **Zero-DB / Zero-PII**), cada PDF enviado por e-mail ou WhatsApp vira um canal de aquisição gratuito expondo o Grid402 a analistas, bancos e outros fornecedores.

#### A2 — Diagnóstico Express de Domínio, SSL e Entregabilidade B2B (Eixo BR B2B + Global Agências/DevOps)
- **Por que é fora da caixa:** "API de DNS/SSL" é commodity; porém, um **Diagnóstico de Saúde de Domínio + Entregabilidade de E-mail (SPF/DMARC) + Validade SSL** com pontuação 0–100 e detecção objetiva de falha crítica (ex.: `MISSING_DMARC`, `MISSING_SPF`, `SSL_EXPIRING_SOON`) funciona como **isca de diagnóstico instantâneo**.
- **Ativos reutilizados:** Reaproveita a camada de DNS/SSL/email já operante (`dns.php`, `ssl.php`, `email_verify.php`, `tools_rate_limit.php`), expondo um endpoint gratuito `GET /api/v1/tools/domain-check` (`3` consultas/dia por IP HMAC, protegido contra SSRF e sem consumir cota em erros `400`/`403`/`503`) sem alterar a contagem canônica de `35` serviços e `37` tools MCP.

#### A3 — Monitoramento Contínuo de Carteira B2B no `/lote-cnpj` (Eixo BR B2B Recorrente)
- **Por que é fora da caixa:** Quem sobe uma planilha de 50 a 500 CNPJs no `/lote-cnpj` já demonstrou necessidade recorrente de higienização cadastral e prevenção a sanções CGU (CEIS/CNEP). Em vez de deixá-lo pagar apenas um pacote avulso e sumir, o bloco `#monthly-subscriptions-cta` passa a calcular a economia para o volume real do CSV carregado e entrega um **template JSON de monitoramento n8n pronto no navegador** (100% client-side, Zero-PII), direcionando diretamente para `pro_monthly` (**R$ 29/mês**) e `fleet_monthly` (**R$ 99/mês**).

#### A4 — Pay-Per-Audit DevSecOps Gate (Eixo Global Devs & Agentes IA)
- **Por que é fora da caixa:** Ferramentas tradicionais de SCA/CVE cobram licenças caras por desenvolvedor/assento (US$ 49–US$ 200+/mês). Com `examples/github_action_vuln_audit.yml` + `/api/v1/vuln-audit` (OSV.dev + CISA KEV), qualquer repositório passa a rodar gate de vulnerabilidades em PRs pagando **US$ 0,0050 por pacote** (`1` crédito) com um único token `$5 USD` (`1.000` checks = até 50 PRs de 20 dependências por US$ 5, sem expiração por 180 dias).

#### A5 — Kit Agência WhatsApp/n8n para Revenda + `/growth` (Canal Alternativo B2B2B)
- **Por que é fora da caixa:** Agências de automação no Brasil cobram R$ 1.500–R$ 4.000 de setup para integrar CRM/WhatsApp/ERP de pequenas empresas, mas esbarram em APIs de CNPJ que exigem mensalidade de R$ 300–R$ 1.200/mês. Ao empacotar os fluxos prontos (`examples/n8n/grid402_cnpj_compliance_workflow.json`, `grid402_b2b_lead_kyb_enrichment_workflow.json`, `grid402_automacao_financeira_pix_workflow.json`) com `Spend Controls` por cliente e recompensa `/growth` (`+25` / `+100` créditos), cada agência se torna um canal recorrente de venda multiplicado pelos seus clientes finais.

#### A6 — Distribuição Direta em Diretórios MCP/x402 & "Agent Discovery Without Wallet" (Eixo Global Agentes IA)
- **Por que é fora da caixa:** Como diagnosticado em `PLANO_TRACAO_CONSULTAS_PAGAS.md`, a maioria dos crawlers e agentes em nuvem bate no `HTTP 402` sem carteira EVM financiada. Manter `sandbox_test` (`X-Payment: demo`), `stripe_usd_url` (`$5` sem carteira) e `quick_pix_pass_url` (`R$ 12` sem carteira) diretamente no payload `402` e nos diretórios (`mcp.so`, Glama, x402scan, PayAI Bazaar, RapidAPI) converte tanto agentes Web3 com USDC quanto operadores tradicionais.

---

## 3. Rubrica Explícita de Priorização e Justificativa

Cada alavanca foi avaliada em 4 critérios objetivos com notas de **0 a 5** (pontuação máxima **20/20**):

1. **Velocidade de Receita (0–5):** quão rápido gera a primeira venda real após ativação (`5` = 1 a 7 dias).
2. **Aderência a Ativos Reais (0–5):** aproveitamento de código, gateways Pix/Stripe/x402 e infraestrutura já existentes no Grid402 (`5` = reutilização quase integral, baixo risco técnico).
3. **Força de Conversão / Viralidade (0–5):** capacidade de converter sem depender de tráfego pago e gerar efeito multiplicador orgânico B2B2B.
4. **Viabilidade Orçamento Zero (0–5):** execução integral com `R$ 0` / `US$ 0` de mídia e ferramentas pagas (`R3`).

| Alavanca | Velocidade de Receita | Aderência a Ativos Reais | Força de Conversão / Viralidade | Viabilidade Orçamento Zero | **Score Total** | Decisão de Execução |
|---|---:|---:|---:|---:|---:|---|
| **A1 — Homologação Reversa + `/verificar` + QR PDF** | 5 | 5 | 5 | 5 | **20 / 20** | **Prioridade #1 — Implementar em Produção (M2)** |
| **A2 — Diagnóstico Express de Domínio (`/diagnostico-dominio`)** | 4 | 5 | 5 | 5 | **19 / 20** | **Prioridade #2 — Implementar em Produção (M3)** |
| **A3 — Upsell Recorrente & Export n8n no `/lote-cnpj`** | 4 | 5 | 4 | 5 | **18 / 20** | **Prioridade #3 — Implementar em Produção (M2)** |
| **A4 — Pay-Per-Audit DevSecOps Gate (GitHub Action + `$5`)** | 3 | 5 | 4 | 5 | **17 / 20** | **Ativar via Playbook 14d + Fila Orgânica (M1)** |
| **A5 — Kit Agência n8n/WhatsApp + `/growth`** | 4 | 5 | 4 | 5 | **18 / 20** | **Ativar via Playbook 14d + Fila Orgânica (M1)** |
| **A6 — Diretórios MCP/x402 & Discovery Sem Carteira** | 3 | 5 | 3 | 5 | **16 / 20** | **Manter Ativação Contínua + Fila Orgânica (M1)** |

### Justificativa da Priorização de A1, A2 e A3
- **Por que A1 (`20/20`) está em 1º lugar:** Fecha o maior vazamento imediato do produto (QR Code morto em `dossier_pdf.php` → `trust.php?verify=`) e elimina o principal bloqueio de venda B2B ("não quero pagar antes de testar volume"): o fornecedor paga `R$ 4,90` no Pix por necessidade imediata de homologação, enquanto o comprador cria o link de graça e passa a distribuir o Grid402 para toda a sua base de fornecedores.
- **Por que A2 (`19/20`) está em 2º lugar:** Abre um funil paralelo de alta conversão para agências digitais, devhouses, e-commerces e times de TI/SecOps (tanto no Brasil via Pix `R$ 12` quanto no exterior via Stripe `$5`), reutilizando infraestrutura DNS/SSL/email já operante no servidor e mantendo intactos os `35` serviços pagos e `37` tools MCP.
- **Por que A3 (`18/20`) está em 3º lugar:** Captura receita recorrente (`pro_monthly` R$ 29/mês e `fleet_monthly` R$ 99/mês) exatamente no momento de maior intenção de uso — quando o usuário acaba de carregar sua própria planilha de CNPJs em `/lote-cnpj` —, transformando uma compra pontual em MRR previsível.
- **Como M1 potencializa A1–A6 imediatamente:** Este documento + a expansão da fila em `automation/organic/queue.json` garantem que, assim que M2 e M3 forem publicados em `https://grid402.online`, os canais orgânicos e abordagens diretas entrem em operação no Dia 1 com custo zero.

---

## 4. Plano Acionável de 14 Dias (Orçamento R$ 0 / US$ 0)

### 4.1 Regras Obrigatórias de Conformidade (`docs/legal/LIA.md` + LGPD / GDPR / ePrivacy)
Antes de executar qualquer contato direto previsto nos 14 dias, é **obrigatório** cumprir integralmente [`docs/legal/LIA.md`](../legal/LIA.md) e [`docs/revenue/b2b-outbound-playbook.md`](b2b-outbound-playbook.md):
1. **Exclusivamente B2B Corporativo:** abordar somente contatos profissionais/corporativos no estrito contexto da função empresarial (Compras, Compliance, Contabilidade, TI/SecOps, Engenharia, Agências), nunca pessoas físicas/consumidores finais (B2C).
2. **Proibições Estritas:**
   - **Proibido** comprar listas/mailings, fazer scraping automatizado de perfis privados ou extrair telefones pessoais em massa.
   - **Proibido** disparo automatizado ou não solicitado em massa no WhatsApp. O WhatsApp só pode ser utilizado em **contato manual individual** para **números comerciais públicos da empresa** ou após solicitação/consentimento prévio, e preferencialmente quando o próprio comprador envia o link da **Homologação Reversa** ao seu fornecedor.
   - **União Europeia / EEE (Diretiva ePrivacy):** não enviar cold e-mail para endereços nominais individuais na UE/EEE sem base legal aplicável; priorizar e-mails funcionais corporativos (`compras@`, `compliance@`, `contato@`, `secops@`) ou comunidades abertas.
3. **Opt-Out Imediato em 1 Clique & Transparência:**
   - Toda abordagem por e-mail deve conter o cabeçalho SMTP `List-Unsubscribe: <mailto:contato@grid402.online?subject=opt-out>, <https://grid402.online/privacy>` e rodapé com link de privacidade (`/privacy`) e instrução clara de descadastramento imediato.
   - Toda mensagem direta (LinkedIn / WhatsApp comercial) deve incluir identificação do remetente (`Grid402 — https://grid402.online`), origem profissional do contato e frase explícita de opt-out imediato (*"Se preferir não receber contatos sobre este tema, basta responder SAIR que removo imediatamente."*), com registro imediato na lista permanente de supressão.
4. **Zero-PII e Zero Afirmações Falsas:** nunca afirmar que a API retorna QSA ou CPF de sócios (o Grid402 remove dados pessoais de sócios na origem — LGPD Art. 1º) e sempre usar o domínio canônico `https://grid402.online`.

---

### 4.2 Cronograma Dia a Dia (Dias 1 a 14 — Custo Total: R$ 0 / US$ 0)

| Dias | Frente / Alavanca | Ações Práticas Diárias (45–60 min/dia) | Meta Mensurável (Sem PII) |
|---|---|---|---|
| **Dia 1** | **Validação & Pré-Voo (A1, A2, A3)** | Testar em produção: (1) gerar link em `/dossie-kyb?solicitar=1`, (2) validar PDF e QR Code via `/trust?verify=` → `/verificar`, (3) testar 1 domínio em `/diagnostico-dominio`, (4) subir CSV teste em `/lote-cnpj`, (5) revisar lista de supressão (opt-out) e configurar alias `List-Unsubscribe`. | 100% dos 5 fluxos verificados ponta a ponta em produção |
| **Dia 2** | **Submissões Orgânicas Gratuitas (A5, A6)** | Publicar os 3 workflows em `https://n8n.io/creators/` conforme `docs/revenue/n8n-creator-submission.md` (incluindo link para `/dossie-kyb` e `/pass?tier=starter&method=pix`); revisar listing RapidAPI (`docs/revenue/rapidapi-pack.md`) e confirmar `grid402-mcp@2.3.1` em `mcp.so` / Glama / x402scan. | 3 templates n8n submetidos + diretórios MCP/RapidAPI conferidos |
| **Dia 3** | **Ativação do Autopilot & Seeding /growth (A1, A5)** | Publicar post de abertura no LinkedIn PT-BR anunciando a **Homologação Reversa** (`/dossie-kyb?solicitar=1`) e o verificador `/verificar`; convidar 5 builders conhecidos de n8n/IA (com contato prévio) para testar e registrar indicação em `/growth`. | 1º post no ar + até 5 builders convidados para `/growth` |
| **Dia 4** | **Outbound B2B Brasil — Lote 1: Compras, FIDCs e Factorings (A1 + A3)** | Selecionar manualmente 15 empresas no LinkedIn/sites públicos (Compras, Supply Chain, Factoring, FIDC). Enviar 10 LinkedIn DMs + 5 e-mails B2B funcionais (`compras@` / `compliance@`) oferecendo o gerador gratuito de **Homologação Reversa** (`/dossie-kyb?solicitar=1`) + verificador `/verificar`. | 15 abordagens LIA-compliant (0 scraping, 100% com opt-out) |
| **Dia 5** | **Outbound B2B Brasil — Lote 2: Contabilidades e BPO Financeiro (A1 + A3)** | Selecionar manualmente 15 escritórios contábeis / BPOs financeiros (LinkedIn + diretórios públicos). Apresentar a combinação `/lote-cnpj` (CSV 100% no navegador + plano mensal R$ 29/R$ 99) + link de homologação para clientes do escritório (`/dossie-kyb?solicitar=1`). | 15 abordagens + follow-up em aberturas do Dia 4 |
| **Dia 6** | **Isca Diagnóstico Express — Agências Digitais e E-commerces (A2)** | Selecionar manualmente 15 agências digitais, devhouses ou e-commerces brasileiros. Rodar `/diagnostico-dominio` no domínio público da própria empresa (respeitando cota gratuita) e enviar achado objetivo (ex.: DMARC ausente ou validade SSL) com link direto `/diagnostico-dominio?domain=...` e upgrade Pix `R$ 12`. | 15 diagnósticos personalizados enviados |
| **Dia 7** | **Revisão Semanal #1 & Ajuste de Copy (A1–A3)** | Auditar métricas agregadas em `/admin` (visitas em `/dossie-kyb`, `/verificar`, `/diagnostico-dominio`, `/lote-cnpj`; pedidos Pix `micro`/`starter` gerados vs. pagos; opt-outs recebidos). Dobrar o canal com maior taxa de resposta na Semana 2. | Relatório semanal sem PII + lista de supressão atualizada |
| **Dia 8** | **Lançamento Global — Show HN & Dev.to (A2 + A4)** | Publicar no **Dev.to** (com `canonical_url` para `https://grid402.online/diagnostico-dominio` ou `/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp`) e submeter **Show HN** no Hacker News destacando: gateway Zero-DB/Zero-PII em PHP + DevSecOps GitHub Action (`examples/github_action_vuln_audit.yml`) + verificador ECDSA `/verificar` com `$5` Stripe Pass. | 1 artigo Dev.to + 1 Show HN publicado; responder todos os comentários técnicos |
| **Dia 9** | **Comunidades Reddit & Farcaster/X (A4 + A6)** | Postar manualmente em `r/devops` (foco no gate OSV + CISA KEV de $0.005/pkg em PRs) e `r/n8n` / `r/mcp` (respeitando integralmente as regras anti-spam de cada subreddit) + thread no X e cast no Farcaster (`/base` e `/ai-agents`). | 2 posts manuais em comunidades técnicas + 1 thread X + 1 cast Farcaster |
| **Dia 10** | **Comunidades n8n Brasil, Make & Contabilidade (A3 + A5)** | Publicar tutorial curto (30s/GIF ou texto com JSON copiável) em grupos brasileiros de **n8n, automação e contabilidade digital** (TabNews, Discord n8n Brasil, grupos abertos do LinkedIn), mostrando o **Kit Agência** e o export JSON do `/lote-cnpj` + código `/growth`. | 2 publicações em comunidades BR + 5 novos testes `X-Payment: demo` |
| **Dia 11** | **Outbound B2B Brasil — Lote 3: Imobiliárias, Transportadoras & Marketplaces (A1)** | Selecionar manualmente 15 empresas que homologam corretores, motoristas PJ ou sellers (setores com alto giro de CNPJ). Enviar roteiro da **Homologação Reversa** (custo **R$ 0** para o contratante, `R$ 4,90` no Pix pago pelo parceiro/fornecedor). | 15 abordagens B2B + 1º efeito cascata de fornecedores pagantes |
| **Dia 12** | **Outbound Agências & SaaS — Lote 4 (A2 + A5)** | Abordar manualmente 15 agências de automação / CRM / SecOps com dupla oferta: Diagnóstico Express `/diagnostico-dominio` para prospecção dos clientes da agência + `/growth` (`+100` créditos de builder / `+25` por indicação). | 15 abordagens com foco em parceria recorrente |
| **Dia 13** | **Follow-up Único de Conversão & Upsell Lote (A1, A2, A3)** | Enviar no máximo **1 follow-up curto** (apenas para quem não respondeu e não pediu opt-out) com link direto para amostra/diagnóstico. Para quem já gerou Pix ou testou `/lote-cnpj`, apresentar o plano `pro_monthly` (R$ 29/mês) ou `fleet_monthly` (R$ 99/mês). | 100% dos contatos elegíveis trabalhados com 1 toque de follow-up |
| **Dia 14** | **Fechamento do Ciclo de 14 Dias & Escala Orgânica (A1–A6)** | Consolidar receita real em `/admin` (Pix Mercado Pago avulso + assinaturas `pro_monthly`/`fleet_monthly` + Stripe USD + USDC na carteira `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`). Atualizar `automation/organic/queue.json` com os ângulos vencedores para os ciclos seguintes. | Meta ciclo 14d: primeiros compradores reais Pix/Stripe/x402 + MRR inicial validado |

---

### 4.3 Roteiros Práticos Prontos para Uso (Conformidade `LIA.md`)

#### Roteiro 1 — LinkedIn DM B2B: Homologação Reversa sem Custo para Compradores (A1)
> Olá [Nome], tudo bem? Vi que você atua com [Compras / Compliance / Operações] na [Empresa].
>
> Quando vocês homologam um novo fornecedor PJ, é possível transferir o trabalho (e o custo) da entrega documental para o próprio fornecedor: no **Grid402** você gera em 10 segundos um link gratuito de **Solicitação de Homologação (KYB)** (`/dossie-kyb?solicitar=1`).
>
> O fornecedor preenche/confirma o CNPJ, paga **R$ 4,90 no Pix** e envia para vocês o **Dossiê 360º em PDF** (Receita Federal + Simples/MEI + Sanções CGU CEIS/CNEP) com QR Code verificável publicamente em `/verificar` (assinatura ECDSA e Zero-PII, sem armazenar dados de sócios).
>
> Você pode gerar um link de teste gratuitamente aqui: `https://grid402.online/dossie-kyb`
>
> Identificação: Grid402 (`https://grid402.online/privacy`). Se preferir não receber mensagens sobre este tema, basta responder **SAIR** que removo na hora.

#### Roteiro 2 — WhatsApp Comercial Autorizado (Uso Exclusivo em Contato Comercial Público ou Pós-Solicitação) (A1 / A2)
> *Nota LIA:* Utilizar **somente** de forma manual em canais comerciais públicos da empresa ou após contato prévio autorizado — **nunca** em disparos em massa/automatizados.
>
> Olá equipe [Empresa], tudo bem? Aqui é [Seu Nome], do Grid402 (`https://grid402.online`).
>
> Preparamos uma ferramenta gratuita de **Homologação Reversa de Fornecedores** (`/dossie-kyb`) e **Diagnóstico de Domínio/SSL/DMARC** (`/diagnostico-dominio`), onde sua empresa valida documentos e fornecedores PJ com custo zero para o solicitante (ou R$ 4,90 por 5 dossiês via Pix, sem mensalidade).
>
> Caso faça sentido conhecer, segue o acesso direto: `https://grid402.online/dossie-kyb`
> Privacidade: `https://grid402.online/privacy`. Se não quiser receber novas mensagens por este canal, responda **SAIR** para remoção imediata.

#### Roteiro 3 — E-mail B2B Curto com `List-Unsubscribe`: Contabilidades, BPOs & Agências (A2 + A3)
- **Headers obrigatórios:** `List-Unsubscribe: <mailto:contato@grid402.online?subject=opt-out>, <https://grid402.online/privacy>`
- **Assunto:** `Homologação CNPJ (R$ 0 para sua equipe) + Diagnóstico de Domínio/SSL`
- **Corpo:**
  > Olá [Nome / Equipe],
  >
  > Para reduzir o tempo gasto em conferência cadastral manual de clientes e fornecedores, liberamos duas ferramentas sem mensalidade obrigatória no **Grid402**:
  >
  > 1. **Homologação Reversa & Lote CSV (`/dossie-kyb` e `/lote-cnpj`):** gere um link gratuito para que o próprio fornecedor emita o Dossiê 360º KYB em PDF por R$ 4,90 no Pix (Receita Federal + Simples/MEI + CGU CEIS/CNEP, 100% Zero-PII sem CPF de sócios), ou processe planilhas de até 500 CNPJs no navegador com planos mensais a partir de **R$ 29/mês (1.500 créditos)** e exportação pronta para n8n.
  > 2. **Verificador Criptográfico & Diagnóstico de Domínio (`/verificar` e `/diagnostico-dominio`):** valide qualquer PDF/JSON assinado pelo oráculo ECDSA gratuitamente e cheque saúde SSL, MX, SPF e DMARC de domínios B2B (3 testes grátis/dia; pacote Starter R$ 12 no Pix).
  >
  > Testes gratuitos imediatos:
  > - `https://grid402.online/dossie-kyb`
  > - `https://grid402.online/diagnostico-dominio`
  > - `https://grid402.online/lote-cnpj`
  >
  > ---
  > Grid402 Network Intelligence · Política de Privacidade: `https://grid402.online/privacy`  
  > Para descadastramento imediato e gratuito, responda este e-mail com **"Descadastrar"** ou clique no link de descadastro do cabeçalho (`List-Unsubscribe`).

#### Roteiro 4 — Show HN / Dev.to / `r/devops` (Inglês — Orçamento Zero) (A2 + A4 + A6)
- **Título Show HN:** `Show HN: Grid402 – Zero-DB PHP API hub with ECDSA-signed payloads, $5 Stripe Pass, and HTTP x402`
- **Título Dev.to / r/devops:** `How we built a pay-per-call ($0.005/pkg) OSV + CISA KEV GitHub Action and public Domain/SSL/DMARC check with zero monthly lock-in`
- **Corpo resumido (adaptar ao canal respeitando regras do fórum):**
  > Most developer and compliance APIs force $49–$200/month seat licenses even if you only run 100 checks a month.
  >
  > We built **Grid402** (`https://grid402.online`), a Zero-DB / Zero-PII PHP 8.1+ hub exposing 35 data and security endpoints + 37 MCP tools (`npx -y grid402-mcp`), with fail-closed HTTP 503 (zero billing on upstream failure) and ECDSA `secp256k1` `_oracle_proof` signatures verifiable in browser at `/verificar` or offline via `POST /api/v1/verify`.
  >
  > Three frictionless entry points you can inspect right now without creating an account:
  > 1. **Free Domain/SSL/SPF/DMARC check (3/day):** `https://grid402.online/diagnostico-dominio`
  > 2. **PR Vulnerability Gate (OSV + CISA KEV):** drop `examples/github_action_vuln_audit.yml` into `.github/workflows/` — runs dry-run contract check without secrets, or real scans with a **$5 USD Stripe Pass** (1,000 checks, no crypto wallet required) or gasless x402 USDC on Base/Polygon/Arbitrum/Solana.
  > 3. **Public ECDSA Verifier:** test tamper detection live at `https://grid402.online/verificar`.
  >
  > Happy to share architecture details (SSR without external fonts/tracking cookies, `flock`-backed atomic JSON storage, SSRF DNS resolution hardening) in the comments.

#### Roteiro 5 — Comunidades n8n Brasil, Make & Contabilidade Digital (A3 + A5)
> Pessoal, para quem monta fluxos no **n8n** para empresas B2B, contabilidades ou financeiras (e trava na hora de cobrar mensalidade alta de API de CNPJ):
>
> No Grid402 temos 3 atalhos prontos sem mensalidade fixa:
> - **Teste grátis imediato:** `X-Payment: demo` (3 req/dia) nos templates prontos em `examples/n8n/` ou no node `@oliveiratco1/n8n-nodes-grid402`.
> - **Starter Pix R$ 12 (400 créditos / 40 Dossiês KYB)** ou **Pro Mensal R$ 29/mês (1.500 créditos)** com **Spend Controls** (limite diário e whitelist de endpoints por cliente).
> - **Monitoramento no `/lote-cnpj`:** suba um CSV direto no navegador (zero upload de planilha) e exporte na hora o workflow JSON do n8n para re-checar sua carteira periodicamente.
> - **Programa `/growth`:** quem integra ou indica clientes ganha `+25` créditos por indicação validada e `+100` créditos como builder: `https://grid402.online/growth`.
>
> Fluxo completo passo a passo: `https://grid402.online/guias/como-consultar-cnpj-e-cgu-no-n8n`

---

## 5. Telemetria de Acompanhamento (Sem PII)

Acompanhar diariamente no painel `/admin` (`public_html/admin.php`) e nos registros agregados sem PII:
1. **Funil A1 (Homologação Reversa & Viralidade):** visitas em `/dossie-kyb`, uso de `?solicitar=1`, abertura de `/trust?verify=` e `/verificar`, pedidos Pix `micro` (R$ 4,90) gerados vs. aprovados.
2. **Funil A2 (Domínio & Entregabilidade):** chamadas em `/api/v1/tools/domain-check` (`200` vs. `429`), cliques de upgrade para Pix `starter` (R$ 12) e Stripe `starter_usd` ($5).
3. **Funil A3 (Recorrência B2B):** conversões em `/lote-cnpj` e assinaturas ativas `pro_monthly` (R$ 29/mês) / `fleet_monthly` (R$ 99/mês) em `mp_subscriptions.json`.
4. **Funil A4/A5/A6 (Global Devs, Agências & Agentes):** vendas `starter_usd` ($5) / `pro_monthly_usd` ($15), liquidações x402 na carteira `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90` e cadastros aprovados em `/growth`.
5. **Conformidade LIA:** registro de taxa de opt-out (< 2%) e verificação diária da lista de supressão antes de cada bloco de envios.
