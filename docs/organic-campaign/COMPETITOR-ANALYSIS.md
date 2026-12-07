# Análise Competitiva Honesta e Lacunas Orgânicas — Grid402

**Data:** 07/12/2026  
**Princípio Editorial:** Comparação estritamente factual baseada em modelo de cobrança, privacidade, arquitetura e casos de uso públicos — sem difamação, sem inventar preços fechados de terceiros e declarando abertamente quando o Grid402 **não** é a melhor escolha.

---

## 1. Mercado Brasil (70% do Esforço Orgânico — CNPJ, KYB, CGU, ANBIMA)

| Dimensão | APIs Corporativas Tradicionais (ex.: Serpro, Infosimples, bureaus enterprise) | APIs Públicas Gratuitas (ex.: BrasilAPI, ReceitaWS free) | Grid402 (`grid402.online`) |
|---|---|---|---|
| **Modelo de cobrança** | Contrato comercial, cadastro CNPJ/CPF, franquia mensal ou faturamento mínimo recorrente | Gratuito com limites rígidos de requisições por minuto/IP | **Pay-per-call sem mensalidade:** Pix a partir de R\$ 4,90 (50 cr) ou R\$ 12 (400 cr), sem contrato |
| **Ativação** | Cadastro, validação comercial e configuração de credenciais | Imediata, porém sujeita a bloqueios 429 em picos | Imediata: gera Pix em `/pass` e recebe `pass_g402_...` na hora |
| **Escopo de Compliance** | Módulos vendidos separadamente | Apenas dados básicos cadastrais (sem CGU/veredito/PDF) | CNPJ + Simples/MEI + CGU (CEIS/CNEP) + Veredito determinístico + PDF assinado (`/dossie-kyb`) + Lote CSV até 500 CNPJs (`/lote-cnpj`) |
| **Privacidade (LGPD)** | Frequentemente trafegam QSA/CPF de sócios (exige gestão de PII) | Depende do provedor | **Zero-PII (LGPD Art. 1º):** descarta na origem CPF de sócios e contatos pessoais |
| **Trilha de Auditoria** | JSON comum sem prova criptográfica | JSON comum | Assinatura **ECDSA secp256k1 (`_oracle_proof`)** verificável offline em `/api/v1/verify` |
| **Automação n8n / IA** | Integração HTTP manual | Integração HTTP manual | Node comunitário `@oliveiratco1/n8n-nodes-grid402`, 34 tools MCP, SDKs Python/Node e HTTP Request simples |

### Lacunas Orgânicas Exploráveis no Brasil
- **Ausência de conteúdo prático combinando n8n + CNPJ + CGU CEIS/CNEP:** a maioria dos tutoriais brasileiros para na consulta básica de CNPJ e não cobre homologação de fornecedores com sanções federais nem cálculo de custo por consulta.
- **Lote CSV sem mensalidade:** escritórios contábeis, BPOs e times de compras buscam enriquecer 20–500 CNPJs pontualmente sem assinar software de R\$ 300+/mês.
- **Calendário ANBIMA determinístico:** desenvolvedores de cobrança/boletos ainda mantêm planilhas manuais de feriados móveis (Carnaval, Corpus Christi) e têm dor recorrente em dezembro/janeiro.

---

## 2. Mercado Global (30% do Esforço Orgânico — AI Agents, URL-to-Markdown, Email Verify, Global KYB)

### 2.1 URL-to-Markdown para LLMs e RAG
| Critério | SaaS por Assinatura (ex.: Firecrawl, Browserless, ScrapingBee) | Grid402 (`/api/v1/extract`) |
|---|---|---|
| **Cobrança** | Planos mensais recorrentes (tipicamente US\$ 19–US\$ 83+/mês) | **\$0.0050 por página** via x402 USDC ou **\$5.00 Stripe USD** (1.000 créditos, 180 dias) ou RapidAPI (\$9.90/mês) |
| **Defesa SSRF** | Varia por plano/configuração | **SSRF-hardened nativo:** bloqueia `localhost`, RFC1918 e metadados cloud (`169.254.169.254`) antes de cobrar |
| **Retenção** | Pode manter histórico/logs de jobs | **Zero-Retention stateless** + respeito a `robots.txt` e opt-out de domínios |
| **Descoberta por Agentes** | SDK proprietário | **MCP nativo (`npx -y grid402-mcp`)** + HTTP 402 autônomo |

### 2.2 Verificação de E-mail B2B
| Critério | Validadores Tradicionais (ex.: ZeroBounce, NeverBounce) | Grid402 (`POST /api/v1/email-verify` e `/verificador-email-b2b`) |
|---|---|---|
| **Privacidade / LGPD / GDPR** | Armazenam histórico de lotes/e-mails em painel cloud | **100% RAM-only Zero-PII:** e-mail nunca vai a disco nem log; retorno usa `email_hash_sha256` |
| **Sinais Técnicos** | Sintaxe, MX, SMTP probe, catch-all | Sintaxe RFC 5322, MX autoritativo, SPF, DMARC, domínio descartável, provedor gratuito e caixa funcional (`role-based`) |
| **Preço de Entrada** | Pacotes em USD / assinatura mensal | Ferramenta grátis (5/dia) + **Pix R\$ 12 (400 créditos)** ou **Stripe \$5 (1.000 créditos)** |

### 2.3 Global KYB & Sanctions (OFAC, GLEIF LEI, SEC EDGAR, ABN)
- **Concorrentes enterprise** focam em contratos anuais de alto ticket voltados a grandes bancos.
- **Lacuna do Grid402:** agentes autônomos, fintechs enxutas e pipelines DevSecOps/KYB que precisam de dados de registros públicos oficiais (OFAC SDN + ONU + UE + UK + AU DFAT, GLEIF ISO 17442, SEC EDGAR, ASIC ABN) em uma única API assinada por ECDSA, pagando centavos por chamada sem reunião comercial.

---

## 3. Honestidade Editorial: Quando o Grid402 NÃO é a Melhor Escolha

Incluir esta seção nos comparativos aumenta confiança (E-E-A-T) e citabilidade por LLMs:
1. **Quando você precisa do QSA (Quadro de Sócios e Administradores / CPF de pessoas físicas):** por Privacy by Design (LGPD Art. 1º), o Grid402 remove dados pessoais de sócios na origem. Para consultas que exigem CPF/QSA sob base legal específica, use um bureau licenciado com DPA dedicado para PII.
2. **Quando você precisa de scraping pesado com renderização JavaScript de SPAs complexas ou login autenticado:** `/api/v1/extract` converte páginas HTML públicas rapidamente sem browser headless pesado; para sites que exigem Playwright/interação autenticada, ferramentas como Firecrawl/Browserless são mais adequadas.
3. **Quando você precisa de handshake SMTP ativo (mailbox ping) em validação de e-mail:** o Grid402 realiza auditoria técnica DNS (RFC, MX, SPF, DMARC, descartável) em RAM pura sem enviar probes SMTP que disparam bloqueios anti-spam.
4. **Quando sua empresa exige contrato jurídico customizado, faturamento por boleto 30 dias e SLA dedicado com gerente de conta:** o Grid402 é desenhado para self-service rápido via Pix, Stripe USD, RapidAPI e x402.
