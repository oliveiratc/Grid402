# Design Técnico: Campanha de Tráfego Orgânico SEO/GEO, Hub `/guias` e Growth Loops

## 1. Arquitetura Zero-DB e Privacy by Design

Toda a expansão web permanece **100% PHP 8.1+ SSR Zero-DB** (sem SQL, sem Composer, sem frameworks frontend), preservando estritamente:
- System font stack sem Google Fonts externo;
- Zero cookies de anúncios ou rastreamento de terceiros;
- Telemetria opcional via `window.umami.track(...)` sem nenhum campo PII;
- Paleta oficial do Grid402 (`#060B19`, `#0B132B`, `#1E2C4F`, `#0052FF`, `#00F0FF`, `#F8FAFC`).

### Novos módulos PHP
1. **`public_html/includes/guides_catalog.php`**: retorna array estruturado com os metadados e conteúdo dos artigos pilar do hub `/guias` (`slug`, `lang`, `category`, `title`, `description`, `h1`, `lead_answer`, `published_at`, `updated_at`, `author`, `reading_time`, `sections[]`, `comparison_table`, `code_examples[]`, `faq[]`, `related_links[]`, `primary_cta`).
2. **`public_html/guides.php`**:
   - Sem `slug` (`GET /guias`): renderiza o índice editorial SSR com filtro client-side/query-param progressivo por idioma (`all`, `pt-BR`, `en`) e categoria, além de atalhos para LPs, comparativos e ferramentas gratuitas. Emite JSON-LD `CollectionPage` + `BreadcrumbList`.
   - Com `slug` (`GET /guias/<slug>`): renderiza o guia completo SSR com `<html lang="...">`, `<title>`, `<meta name="description">`, `rel="canonical"`, `grid402_render_seo_head(...)`, `grid402_render_public_nav(['active' => '/guias'])`, blocos citáveis GEO (134–167 palavras), exemplos copiáveis, tabela comparativa, FAQ, banner `/growth` e JSON-LD `Article` + `BreadcrumbList` + `FAQPage`.
   - `slug` inexistente: responde **HTTP 404** com página amigável estilizada no tema Obsidian Grid e links de recuperação (`/guias`, `/catalog`, `/`).
3. **`public_html/includes/organic_growth_banner.php`**: partial reutilizável (`grid402_render_organic_growth_banner(array $opts = [])`) com:
   - Card discreto do programa `/growth` (`+25 créditos` por indicação / `+100 créditos` builder) com link direto `/growth` e atributo de evento Umami `growth_referral_banner_click`;
   - Trilha contextual de links internos (`related_guides` / `related_comparisons`) para reduzir páginas órfãs e distribuir autoridade interna.

## 2. Expansão de `public_html/seo_landing.php`

Para evitar duplicação de layout e manter manutenção centralizada:
- Mantemos as 6 rotas existentes intactas e adicionamos 6 novas entradas no array `$pages`:
  - **3 LPs Transacionais PT-BR:** `/api-dossie-kyb`, `/api-lote-cnpj`, `/api-n8n-cnpj`.
  - **3 Páginas Comparativas (`'type' => 'comparison'`):** `/alternativa-api-cnpj-sem-mensalidade` (PT-BR), `/alternativa-firecrawl-url-markdown` (EN), `/alternativa-zerobounce-zero-pii` (PT-BR).
- Quando `'type' === 'comparison'`, o template de `seo_landing.php` renderiza adicionalmente:
  - Bloco citável GEO (134–167 palavras) respondendo diretamente à pergunta de comparação;
  - Tabela comparativa estruturada (`comparison_rows`: critério, Grid402, alternativas de assinatura, alternativas públicas/free);
  - Bloco explícito de honestidade técnica (*"Quando o Grid402 NÃO é a melhor escolha"*).
- Nas 3 LPs EN existentes (`/url-to-markdown-api`, `/global-kyb-api`, `/zero-pii-email-verification-api`):
  - Promover o **Stripe USD Starter Pass (`$5.00 USD` / 1.000 créditos)** via botão primário para `/pass?lang=en&tier=starter_usd` ao lado de x402 USDC e RapidAPI ($9.90/mo);
  - Atualizar `offers` do JSON-LD `SoftwareApplication` para `price: "5.00"`, `priceCurrency: "USD"`, `url: "https://grid402.online/pass?lang=en&tier=starter_usd"`.

## 3. Mapa Anti-Canibalização (Separação de Intenção)

| Rota | Tipo | Intenção | Palavra-chave foco | CTA Primário |
|---|---|---|---|---|
| `/api-dossie-kyb` | LP Transacional | Transacional | api dossie kyb cnpj pdf | `/dossie-kyb` e `/pass?tier=micro&method=pix` |
| `/api-lote-cnpj` | LP Transacional | Transacional | consultar cnpj em lote csv api | `/lote-cnpj` e `/pass?tier=starter&method=pix` |
| `/api-n8n-cnpj` | LP Transacional | Transacional | api cnpj n8n automacao pix | `/pass?tier=starter&method=pix` |
| `/alternativa-api-cnpj-sem-mensalidade` | Comparativo | Consideração | alternativa api cnpj sem mensalidade | `/pass?tier=starter&method=pix` |
| `/alternativa-firecrawl-url-markdown` | Comparativo | Consideração | firecrawl alternative url to markdown api | `/pass?lang=en&tier=starter_usd` |
| `/alternativa-zerobounce-zero-pii` | Comparativo | Consideração | alternativa zerobounce lgpd zero pii | `/verificador-email-b2b` e `/pass?tier=starter&method=pix` |
| `/guias/como-consultar-cnpj-e-cgu-no-n8n` | Guia Pilar | Informacional / Implementação | como consultar cnpj e cgu no n8n | `/api-n8n-cnpj` e `/pass?tier=starter&method=pix` |
| `/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil` | Guia Pilar | Informacional | como fazer kyb de fornecedores cnpj cgu | `/dossie-kyb` e `/lote-cnpj` |
| `/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api` | Guia Pilar | Informacional | como calcular dias uteis anbima api | `/calculadora-dias-uteis-anbima` |
| `/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp` | Guia Pilar (EN) | Informacional / GEO | how ai agents pay for apis x402 mcp | `/agents` e `/pass?lang=en&tier=starter_usd` |

## 4. Estratégia GEO e Compatibilidade com Testes Existentes

- **Passagens citáveis:** cada guia e página comparativa inclui blocos autocontidos de 134–167 palavras com fatos concretos (32 APIs, 34 tools MCP, `<15ms` Session Pass, Zero-PII, ECDSA secp256k1, Pix R$ 4,90–R$ 115, Stripe $5–$49).
- **Restrição crítica em `public_html/llms.txt`:** `tests/test_agent_discovery.php` proíbe absolutamente o caractere `&` em `llms.txt` e `llms-full.txt`. Todas as novas linhas em `llms.txt` devem estar em inglês e usar `and` (nunca `&`, inclusive em URLs de query string — usar apenas URLs limpas como `https://grid402.online/guias`).
- **Roteamento sincronizado:** todas as rotas são adicionadas em `public_html/.htaccess` (produção Hostinger) e `public_html/router.php` (servidor embutido PHP usado por `tests/router.php`).
- **Navegação (`public_html/includes/nav.php`):** inclusão do item `Guias` (`/guias`, `data-i18n="nav.guides"`) preservando todos os links existentes e garantindo compatibilidade com `tests/test_responsive_navigation.php`.

## 5. Alternativas Consideradas

- **Parser Markdown em runtime vs. Catálogo PHP SSR (`guides_catalog.php`):** escolhido catálogo PHP estruturado por garantir zero dependências externas, validação simples de JSON-LD/metadados por artigo, performance sub-5ms na Hostinger e impossibilidade de quebra de parser Markdown em produção.
- **Arquivo separado para comparativos vs. Modo `comparison` em `seo_landing.php`:** escolhido modo `comparison` em `seo_landing.php` para reaproveitar `seo_head.php`, CSP, CSS, telemetria de visitas (`grid402_record_page_visit`) e emissão JSON-LD sem duplicar código.
