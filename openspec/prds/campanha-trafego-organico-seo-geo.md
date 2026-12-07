# PRD: Campanha de Tráfego Orgânico SEO/GEO, Hub Editorial `/guias` e Growth Loops do Grid402

**Status:** Aprovado  
**Data:** 2026-12-07  
**Autor:** Thiago Campos + Agente  

---

## 1. Contexto e problema

O **Grid402** (`https://grid402.online`) opera em arquitetura PHP 8.1+ Zero-DB na Hostinger com **32 APIs M2M** e **34 ferramentas MCP**, checkout sem fricção já implantado (**Pix BRL** a partir de R$ 4,90, **Stripe USD** a partir de US\$ 5, **x402 v2 Multi-Chain** em USDC/CAUD e **RapidAPI USD**), 6 landing pages SSR em `public_html/seo_landing.php`, 4 ferramentas web interativas (`/dossie-kyb`, `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`), manifesto `llms.txt`, `sitemap.xml`, IndexNow e programa de indicação `/growth`.

Apesar da maturidade do produto, o Grid402 encontra-se em **estágio inicial de tráfego orgânico e conversão** devido a quatro lacunas estruturais:

1. **Ausência de motor estratégico e editorial coordenado:** não existe um plano unificado de 90 dias integrando SEO tradicional, GEO (citações em ChatGPT, Perplexity, Claude e Google AI Overviews), distribuição orgânica em canais técnicos e loops de crescimento ajustados à capacidade solo (5–10h/semana).
2. **Falta de cobertura de fundo e meio de funil no site:** não existem páginas comparativas honestas (*X vs Y* / alternativas) para capturar buscas de alta intenção comercial, faltam landing pages transacionais para ofertas de maior valor no Brasil (`/api-dossie-kyb`, `/api-lote-cnpj`, `/api-n8n-cnpj`), e não há um hub editorial SSR (`/guias`) para ranquear tutoriais e clusters temáticos.
3. **Desalinhamento comercial nas landing pages em inglês:** as 3 LPs EN atuais (`/url-to-markdown-api`, `/global-kyb-api`, `/zero-pii-email-verification-api`) ainda destacam apenas RapidAPI ($9.90/mês) e x402 USDC, sem promover o **Stripe USD Starter Pass ($5.00 USD / 1.000 créditos)** que já está ativo em `/pass` e `llms.txt`.
4. **Loop orgânico `/growth` desconectado do tráfego de entrada:** o programa de indicação (`+25 créditos` por indicação e `+100 créditos` por builder) já existe em `/growth`, mas não recebe tráfego interno a partir das ferramentas gratuitas, das LPs SEO nem de guias técnicos.

---

## 2. Objetivos

- **Estruturar e versionar o motor orgânico completo de 90 dias (70% PT-BR / 30% EN):** entregar 6 documentos operacionais em `docs/organic-campaign/` (estratégia SEO, análise GEO, análise competitiva, calendário de 12 semanas, loops AARRR e kit de conteúdos prontos para as 4 primeiras semanas) calibrados para operação solo de 5–10h/semana.
- **Ampliar cobertura SEO/GEO indexável no `grid402.online`:** publicar **3 novas LPs transacionais PT-BR**, **3 páginas comparativas de fundo de funil** (2 PT-BR + 1 EN) e um **hub editorial SSR `/guias`** com **4 guias pilar iniciais** (3 PT-BR + 1 EN) otimizados para citabilidade por LLMs (passagens de 134–167 palavras) e 100% validados por testes automatizados.
- **Acelerar conversão de tráfego orgânico em vendas (Mês 1):** alinhar CTAs de **Pix BRL** (a partir de R$ 4,90 / R$ 12) nas rotas PT-BR e incluir **Stripe USD ($5 / 1.000 créditos)** nas LPs EN, conectando todas as páginas de entrada ao loop de indicação `/growth`.
- **Construir presença citável para buscas por IA (Meses 2–3):** sincronizar `sitemap.xml`, `robots.txt`, `llms.txt` (sem `&`) e preparar distribuição coordenada em LinkedIn, X/Farcaster, Reddit, Dev.to/Hashnode e GitHub/Diretórios.

---

## 3. Não objetivos (fora do escopo)

- **Mídia paga (Google Ads, Meta Ads, LinkedIn Ads):** nenhuma campanha paga será estruturada ou alterada nesta entrega.
- **Canais fora do escopo aprovado:** não haverá plano operacional nem produção dedicada para canal próprio no YouTube, TikTok, Instagram ou grupos fechados fora da lista aprovada (demos curtas de tela de 30–60s serão usadas nativamente no LinkedIn, X/Farcaster, Dev.to e Product Hunt).
- **Banco de dados SQL, CMS externo ou dependências Composer:** o hub `/guias` e todas as páginas continuam 100% PHP 8.1+ SSR Zero-DB.
- **Cookies de rastreamento, fontes externas ou violações de privacidade:** proibida inclusão de Google Fonts externo, cookies de marketing/terceiros ou coleta de PII.
- **Alegações falsas ou dados inexistentes:** proibida qualquer menção a QSA/CPF de sócios (removidos por LGPD Art. 1º), proibida invenção de depoimentos, notas de avaliação ou métricas fictícias de clientes, e proibido envio automatizado de spam em Reddit ou redes sociais.

---

## 4. Público-alvo e personas

1. **Desenvolvedor / Agência de Automação no Brasil (Primário — 70% PT-BR):** cria fluxos em n8n, Make, Python ou Node.js para clientes B2B (validação de CNPJ, CEP, sanções CGU, dias úteis ANBIMA) e rejeita APIs com mensalidade fixa de R$ 300–R$ 1.200/mês ou cadastro burocrático. Quer testar em 30 segundos e pagar via Pix sob demanda.
2. **Gestor Financeiro / Compliance / BPO / Contabilidade no Brasil (Primário — 70% PT-BR):** precisa homologar fornecedores, consultar lotes de CNPJs em CSV, checar CEIS/CNEP e emitir Dossiê 360º KYB em PDF com trilha de auditoria sem assinar contratos anuais nem depender de TI.
3. **Builder de Agentes de IA / Web3 Global (Secundário — 30% EN):** constrói agentes com MCP, LangChain, CrewAI, AgentKit ou ElizaOS nos EUA/Europa e precisa de Global KYB (OFAC 5 blocos, GLEIF LEI, SEC EDGAR, ABN), verificação de e-mail Zero-PII ou URL-to-Markdown SSRF-hardened com pagamento instantâneo via **Stripe USD ($5)** ou **x402 USDC**.

---

## 5. Histórias de usuário

- **HU01 (Busca de fundo de funil — Comparativo PT-BR):** Como desenvolvedor brasileiro buscando *"alternativa api cnpj sem mensalidade"*, quero ler uma comparação honesta entre pay-per-call via Pix, APIs com franquia mensal e APIs públicas com rate-limit, para decidir rapidamente se o Grid402 resolve meu caso e testar no Sandbox ou comprar um Starter Pass Pix.
- **HU02 (Busca transacional — Lote/KYB/n8n):** Como analista de compliance ou criador de fluxos n8n, quero cair em uma landing page específica (`/api-dossie-kyb`, `/api-lote-cnpj` ou `/api-n8n-cnpj`) com exemplos reais (`curl -sL`, Python, n8n), preço transparente em BRL e link direto para testar ou pagar via Pix.
- **HU03 (Comprador internacional — Stripe USD):** Como desenvolvedor global avaliando `/url-to-markdown-api`, `/global-kyb-api` ou `/zero-pii-email-verification-api`, quero ver imediatamente a opção de **Stripe USD ($5 / 1.000 créditos)** sem precisar de carteira cripto nem assinatura mensal obrigatória no RapidAPI.
- **HU04 (Tutorial técnico — Hub `/guias`):** Como dev pesquisando como consultar CNPJ + CGU no n8n ou calcular dias úteis ANBIMA via API, quero ler um guia técnico completo em `/guias/<slug>` com código copiável, tabela comparativa e FAQ, e avançar diretamente para a ferramenta ou endpoint correspondente.
- **HU05 (Descoberta via IA / GEO):** Como usuário perguntando ao ChatGPT, Perplexity ou Claude qual API usar para KYB no Brasil, URL-to-Markdown SSRF-safe ou pagamentos M2M com x402/MCP, quero que o modelo encontre passagens autocontidas, dados factuais e links estruturados em `/guias` e `/llms.txt` para citar o Grid402 com precisão.
- **HU06 (Loop de indicação `/growth`):** Como usuário que acabou de testar uma ferramenta gratuita (`/dossie-kyb`, `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`) ou ler um guia, quero descobrir de forma clara que posso ganhar `+25` a `+100 créditos` indicando outros builders via `/growth`.
- **HU07 (Operação semanal de 5–10h):** Como operador solo do Grid402, quero ter uma pasta `docs/organic-campaign/` com estratégia, calendário de 12 semanas e peças já redigidas para as primeiras 4 semanas (LinkedIn, X/Farcaster, Reddit, Dev.to/Hashnode, demos 45s e diretórios) para executar a campanha sem travar na página em branco.
- **HU08 (Indexação ágil pós-deploy):** Como operador publicando as novas páginas na Hostinger, quero validar todas as rotas via testes automatizados locais e acionar o envio ao IndexNow via script CLI seguro (`--dry-run` e modo real) sem expor chaves no código.

---

## 6. Requisitos funcionais

| ID | Requisito | Prioridade |
|---|---|---|
| **RF01** | **Pacote Estratégico Mestre e Kit de Conteúdos (`docs/organic-campaign/`):** Versionar 6 documentos em PT-BR no repositório cobrindo os entregáveis das skills `growth-engine`, `content-strategy`, `seo-plan` e `seo-geo`: `SEO-STRATEGY.md`, `GEO-ANALYSIS.md`, `COMPETITOR-ANALYSIS.md`, `CONTENT-CALENDAR.md` (12 semanas / 5–10h por semana), `GROWTH-LOOPS.md` (AARRR, 3 loops orgânicos, K-factor, ritual semanal) e `CONTENT-KIT.md` (8 posts LinkedIn PT-BR, 6 threads/posts X+Farcaster EN/PT-BR, 3 posts técnicos Reddit anti-spam, 2 artigos Dev.to/Hashnode com `canonical_url` para `/guias/...`, 3 roteiros de demo de tela de 45s e checklist consolidado de diretórios). | Must |
| **RF02** | **Expansão de Landing Pages SEO Transacionais em `public_html/seo_landing.php`:** Adicionar 3 novas rotas 100% SSR em PT-BR com exemplos (`curl -sL`, Python, n8n), FAQ e JSON-LD (`SoftwareApplication` + `FAQPage`): `/api-dossie-kyb` (Dossiê 360º KYB + PDF ECDSA, Micro R$ 4,90 / Starter R$ 12), `/api-lote-cnpj` (Lote CSV até 500 CNPJs sem mensalidade) e `/api-n8n-cnpj` (Automação CNPJ/CGU/CEP no n8n com `@oliveiratco1/n8n-nodes-grid402`). | Must |
| **RF03** | **Páginas Comparativas de Fundo de Funil ("Alternativas / X vs Y"):** Adicionar 3 páginas comparativas 100% SSR em `public_html/seo_landing.php` (modo comparativo dedicado, 2 PT-BR + 1 EN): `/alternativa-api-cnpj-sem-mensalidade` (PT-BR), `/alternativa-firecrawl-url-markdown` (EN) e `/alternativa-zerobounce-zero-pii` (PT-BR). Cada página MUST exibir tabela comparativa objetiva (preço, cobrança, privacidade/Zero-PII, prova criptográfica, ideal para / quando não usar Grid402), bloco citável GEO (134–167 palavras), `FAQPage` + `SoftwareApplication` JSON-LD e CTAs de teste + compra. | Must |
| **RF04** | **Atualização das 3 LPs EN Existentes para Stripe USD ($5):** Atualizar `/url-to-markdown-api`, `/global-kyb-api` e `/zero-pii-email-verification-api` em `public_html/seo_landing.php` para promover o **Stripe USD Starter Pass (`$5.00 USD / 1,000 credits`, link `/pass?lang=en&tier=starter_usd`)** ao lado de x402 Multi-Chain USDC e RapidAPI ($9.90/mo), com `Offer` JSON-LD refletindo o preço inicial de `5.00 USD`. | Must |
| **RF05** | **Hub Editorial SSR Zero-DB (`/guias` e `/guias/<slug>`):** Criar `public_html/guides.php` e `public_html/includes/guides_catalog.php` servindo o índice `/guias` (filtro por idioma/categoria, links para clusters, LPs, comparativos e ferramentas) e **4 artigos pilar iniciais** (3 PT-BR + 1 EN): `/guias/como-consultar-cnpj-e-cgu-no-n8n`, `/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil`, `/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api` e `/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp`. Cada artigo MUST conter resposta direta nas primeiras 60 palavras, ao menos 2 blocos autocontidos de 134–167 palavras (GEO), H2/H3 orientados a perguntas, tabela resumo, código copiável, FAQ, `datePublished`/`dateModified` e JSON-LD (`Article`, `BreadcrumbList`, `FAQPage`), retornando HTTP 404 amigável para slugs inválidos. | Must |
| **RF06** | **Loop Orgânico `/growth` e Linkagem Interna Cruzada:** Criar partial reutilizável `public_html/includes/organic_growth_banner.php` conectando ao programa `/growth` (`+25 créditos` por indicação / `+100 créditos` builder) e links contextuais para `/guias` e páginas comparativas. Integrar o partial nas páginas de `seo_landing.php`, `guides.php` e nas 4 ferramentas web (`dossie_kyb.php`, `lote_cnpj.php`, `calculadora_anbima.php`, `verificador_email.php`), com disparo opcional de eventos Umami sem PII (`organic_guide_cta_click`, `organic_comparison_cta_click`, `growth_referral_banner_click`). | Must |
| **RF07** | **Roteamento, Navegação, Sitemap, `robots.txt` e `llms.txt` Sincronizados:** Registrar todas as novas rotas em `public_html/.htaccess` e `public_html/router.php`; adicionar link `Guias` em `public_html/includes/nav.php` mantendo responsividade mobile; adicionar todas as URLs canônicas em `public_html/sitemap.xml`; adicionar `Allow: /guias` em `public_html/robots.txt`; atualizar `public_html/llms.txt` em inglês com seção apontando para `/guias`, `/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp` e páginas comparativas mantendo **zero ocorrências do caractere `&`**. | Must |
| **RF08** | **Script CLI Seguro de Ping IndexNow (`scripts/ping_indexnow.php`):** Disponibilizar utilitário CLI que lê a chave do arquivo `public_html/g402indexnow8453a9b2c7e1f4d60318.txt` (sem hardcoding), extrai as URLs do `public_html/sitemap.xml` (ou lista filtrada), suporta `--dry-run` (exibe payload JSON sem rede) e envia POST para `https://api.indexnow.org/indexnow` quando executado explicitamente. | Should |
| **RF09** | **Suíte de Testes Automatizados e Regressão:** Criar `tests/test_organic_campaign_seo_geo.php` validando todas as novas rotas (HTTP 200, HTTP 404 em slug inválido, `<title>` e `<meta description>` únicos, `rel="canonical"`, único `<h1>`, JSON-LD válido, ausência de fontes externas, presença de CTAs Stripe USD/Pix e `/growth`, integridade do `sitemap.xml`, `llms.txt` sem `&`, e existência/seções obrigatórias dos 6 documentos em `docs/organic-campaign/`), além de passar sem regressão nos testes existentes (`test_agent_discovery.php`, `test_responsive_navigation.php`, `test_conversion_acceleration.php`, `test_fase1_revenue_expansion.php`, `test_growth.php`, `test_favicon_and_og_preview.php`). | Must |

---

## 7. Requisitos não funcionais

- **Arquitetura Zero-DB e Hostinger:** PHP 8.1+ puro, sem SQL, sem dependências Composer novas e sem bibliotecas JS pesadas.
- **Privacy by Design (LGPD/GDPR/ePrivacy):** zero carregamento de Google Fonts externo (usar system font stack), zero cookies de rastreamento/anúncios, zero PII em eventos Umami, e respeito total à ausência de QSA/CPF de sócios.
- **SEO & GEO Técnico:** 100% SSR (conteúdo principal, tabelas, exemplos e FAQ presentes no HTML inicial sem depender de JS), `rel="canonical"` absoluto em `https://grid402.online`, hierarquia semântica única (`<h1>` → `<h2>` → `<h3>`), passagens autocontidas de 134–167 palavras para citabilidade por LLMs, e `llms.txt` livre do caractere `&`.
- **Acessibilidade (WCAG AA):** contraste adequado sobre fundo `#060B19` / `#0B132B`, foco visível por teclado (`focus-visible`), `aria-label` em navegações/breadcrumbs e tabelas responsivas sem quebra horizontal em mobile (`360px+`).
- **Honestidade Factual:** nenhuma comparação pode difamar concorrentes ou inventar preços não verificáveis; usar faixas públicas/características arquiteturais verificáveis e incluir explicitamente *"Quando o Grid402 NÃO é a melhor escolha"*.

---

## 8. Fluxos e UX

### Fluxo Principal — Busca Orgânica Google → Conversão + Referral
1. Visitante busca no Google (ex.: *"api cnpj sem mensalidade pix"* ou *"como consultar cnpj no n8n"*).
2. Aterrissa em `/guias/<slug>`, `/alternativa-*` ou `/api-*` (100% SSR, leitura imediata sem popup nem login).
3. Testa via exemplo copiável (`X-Payment: demo`) ou clica na ferramenta gratuita correspondente (`/dossie-kyb`, `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`).
4. Converte em `/pass?tier=starter&method=pix` (PT-BR) ou `/pass?lang=en&tier=starter_usd` (EN).
5. Visualiza o banner discreto do programa `/growth` (`+25 créditos` por indicação / `+100 créditos` builder) e compartilha com outros devs/agências.

### Fluxo Alternativo — Descoberta por Buscador de IA (ChatGPT / Perplexity / Claude)
1. Crawler de IA lê `robots.txt` (`Allow: /guias`), `llms.txt` e páginas SSR de `/guias` e `/alternativa-*`.
2. Extrai blocos citáveis (134–167 palavras), tabelas comparativas e especificações oficiais (32 APIs, 34 tools MCP, Zero-PII, Stripe $5, Pix R$ 4,90–R$ 115, x402 USDC).
3. Recomenda o Grid402 com link direto para `/agents`, `/pass` ou `/guias/...`.

### Estados de Erro e Vazios
- `GET /guias/<slug-inexistente>` retorna **HTTP 404** com página estilizada no padrão Obsidian Grid, navegação funcional e links diretos para `/guias`, `/catalog` e `/`.
- Filtro sem resultados em `/guias` exibe mensagem clara com botão para redefinir filtros e ver todos os guias.

---

## 9. Métricas de sucesso

Metas calibradas para **estágio inicial** (baseline real atual = tráfego orgânico incipiente e validação inicial de vendas; medição via Umami Analytics, Google Search Console, Bing Webmaster Tools e painel `/admin`):

| Métrica | Baseline (Hoje) | Meta 30 dias | Meta 60 dias | Meta 90 dias |
|---|---:|---:|---:|---:|
| Páginas SEO/GEO/Guias indexadas no Google/Bing | ~10 | ≥ 20 (todas as novas rotas) | ≥ 24 | ≥ 30 |
| Sessões orgânicas mensais (Umami / GSC) | Incipiente | 150–300 | 500–900 | 1.200–2.000 |
| Usos mensais das ferramentas gratuitas + Sandbox | Incipiente | ≥ 40 | ≥ 120 | ≥ 300 |
| Session Passes vendidos via canais orgânicos/mês (Pix + Stripe) | 0–2 | 3–8 | 10–20 | 25–45 |
| Consultas x402 / agentes pagadores ativos (MAU pagante) | Incipiente | ≥ 3 | ≥ 8 | ≥ 15 |
| Citações do Grid402 em 10 queries-alvo (Perplexity / ChatGPT) | 0/10 | ≥ 1/10 | ≥ 3/10 | ≥ 5/10 |
| Cadência editorial semanal cumprida (5–10h/semana) | 0% | ≥ 80% | ≥ 80% | ≥ 85% |

---

## 10. Riscos, dependências e premissas

- **Risco — Canibalização de palavras-chave entre LPs e Guias:** mitigado por separação estrita de intenção (LP `/api-*` = transacional/endpoint; Comparativo `/alternativa-*` = consideração; Guia `/guias/*` = tutorial/informacional) e linkagem interna hierárquica.
- **Risco — Remoção/banimento no Reddit por autopromoção:** mitigado por posts técnicos educativos focados em arquitetura real (Zero-PII, SSRF defense, x402, templates abertos), sem links agressivos e respeitando as regras de cada subreddit.
- **Risco — Tempo de maturação do Google (domínio jovem):** mitigado por estratégia híbrida (distribuição direta no Mês 1 via LinkedIn, X/Farcaster, Reddit, Dev.to, diretórios MCP/x402 + IndexNow para Bing/ChatGPT/Perplexity enquanto o Google indexa).
- **Dependência:** Deploy das alterações em `public_html/` na Hostinger e verificação do domínio no Google Search Console e Bing Webmaster Tools pelo operador após a implementação.
- **Premissa:** Operação solo sustentável de 5–10h/semana com foco prioritário em PT-BR (70%) e manutenção leve em EN (30%).

---

## 11. Questões em aberto

- [ ] Pós-deploy: confirmar propriedade do domínio `https://grid402.online` no Google Search Console e Bing Webmaster Tools e enviar o `sitemap.xml` atualizado.
- [ ] Pós-deploy: executar `php scripts/ping_indexnow.php` após subir os novos arquivos na Hostinger para acelerar a indexação inicial.
