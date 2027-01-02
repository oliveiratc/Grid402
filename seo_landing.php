<?php
/**
 * Grid402 // Landing Pages SEO de Alta Intenção e Comparativos SSR (PT-BR e EN)
 *
 * Rotas suportadas via .htaccess e router.php:
 * - /api-cnpj, /api-sancoes-cgu, /api-dias-uteis-anbima
 * - /api-dossie-kyb, /api-lote-cnpj, /api-n8n-cnpj
 * - /url-to-markdown-api, /global-kyb-api, /zero-pii-email-verification-api
 * - /alternativa-api-cnpj-sem-mensalidade, /alternativa-firecrawl-url-markdown, /alternativa-zerobounce-zero-pii
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/metrics.php';

$slug = strtolower(trim((string) ($_GET['slug'] ?? '')));
if ($slug === '') {
    $path = trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
    $slug = strtolower($path);
}

$domain = defined('GRID402_CANONICAL_DOMAIN') ? rtrim(GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';

$pages = [
    'api-cnpj' => [
        'path' => '/api-cnpj',
        'title' => 'API de Consulta CNPJ Receita Federal via Pix | Grid402',
        'description' => 'Consulte CNPJ na Receita Federal via API REST (<15ms), Zero-PII (LGPD) e sem mensalidade. Pague por Pix (R$ 12 = 200 consultas) ou x402 USDC. Teste grátis.',
        'geo_direct' => 'A API de Consulta CNPJ do Grid402 retorna dados públicos da Receita Federal (razão social, situação cadastral, CNAE, porte e endereço) em menos de 15ms com Session Pass. Opera sem mensalidade via Pix (R$ 12 por 200 consultas), descarta CPFs na origem (LGPD Zero-PII) e assina cada resposta com ECDSA secp256k1.',
        'contextual_links' => [
            ['before' => 'Precisa auditar dezenas de empresas de uma vez? Use a ', 'href' => '/lote-cnpj', 'anchor' => 'consulta de CNPJ em lote CSV', 'after' => ' sem subir o arquivo ao servidor.'],
            ['before' => 'Para relatório completo com Simples Nacional e sanções federais, gere o ', 'href' => '/dossie-kyb', 'anchor' => 'Dossiê 360º KYB em PDF', 'after' => ' ou consulte apenas a '],
            ['before' => '', 'href' => '/api-sancoes-cgu', 'anchor' => 'verificação de sanções CGU (CEIS e CNEP)', 'after' => '.'],
        ],
        'badge' => 'Receita Federal · Zero-PII (LGPD Art. 1º) · Assinatura ECDSA',
        'h1' => 'API de Consulta CNPJ da Receita Federal sem Mensalidade e com Pix',
        'lead' => 'Enriqueça cadastros B2B, validações de onboarding e fluxos no n8n com dados oficiais de Pessoa Jurídica (razão social, situação cadastral, CNAE, capital social e endereço) pagando apenas pelo uso — a partir de R$ 0,06 por consulta no Starter Pass Pix.',
        'endpoint' => '/api/v1/cnpj?cnpj=00000000000191',
        'price_usdc' => '0.0050 USDC (cached) / 0.0100 USDC (?fresh=1)',
        'credits' => '1 crédito cached (até 400 consultas por R$ 12 no Starter Pass) / 2 créditos ?fresh=1',
        'curl_example' => "curl -sL \"https://grid402.online/api/v1/cnpj?cnpj=00000000000191\" \\\n  -H \"X-Payment: pass_g402_SEU_TOKEN\"",
        'python_example' => "import requests\n\nresp = requests.get(\n    \"https://grid402.online/api/v1/cnpj\",\n    params={\"cnpj\": \"00000000000191\"},\n    headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\"},\n    timeout=10,\n)\ndados = resp.json()\nprint(dados[\"razao_social\"], dados[\"situacao_cadastral\"], dados[\"cnae_fiscal\"])",
        'n8n_example' => "Node: HTTP Request (GET)\nURL: https://grid402.online/api/v1/cnpj?cnpj={{ \$json.cnpj }}\nHeader Name: X-Payment\nHeader Value: pass_g402_SEU_TOKEN\nRetorno: JSON estruturado + _oracle_proof pronto para Switch/IF",
        'traditional_cost' => 'R$ 300 a R$ 1.200/mês (franquia mínima + fidelidade 12 meses)',
        'grid_cost' => 'R$ 12,00 no Pix = 400 créditos (200 consultas CNPJ ou 40 Dossiês 360º)',
        'features' => [
            'Validação matemática prévia dos dígitos verificadores (rejeita CNPJ inválido com HTTP 400 sem cobrar créditos).',
            'Conformidade rigorosa LGPD Art. 1º (Zero-PII): descarta na origem CPF de sócios e contatos pessoais.',
            'Assinatura criptográfica ECDSA secp256k1 (_oracle_proof) auditável offline em POST /api/v1/verify.',
            'Compatível com Pix (Mercado Pago), Cartão, n8n, Python, Node.js, MCP e x402 USDC (Base, Polygon, Arbitrum).',
        ],
        'faq' => [
            [
                'q' => 'Quanto custa consultar um CNPJ na API Grid402?',
                'a' => 'Cada consulta em /api/v1/cnpj custa 1 crédito (0.0050 USDC) no modo cached padrão ou 2 créditos (0.0100 USDC) com ?fresh=1 (consulta ao vivo). No Starter Pass de R$ 12 via Pix (400 créditos), você faz até 400 consultas cached (R$ 0,03 cada) sem mensalidade dentro de 180 dias.',
            ],
            [
                'q' => 'Preciso criar conta ou assinar contrato comercial?',
                'a' => 'Não. Basta gerar um Pix de R$ 12 em /pass?tier=starter&method=pix e receber na hora o token pass_g402_... para enviar no cabeçalho X-Payment.',
            ],
            [
                'q' => 'Posso testar gratuitamente antes de pagar?',
                'a' => 'Sim. Você pode usar o cabeçalho X-Payment: demo no Modo Sandbox (até 3 consultas por dia por IP) ou testar a prévia gratuita via HTTP 402 sem custo.',
            ],
        ],
    ],
    'api-sancoes-cgu' => [
        'path' => '/api-sancoes-cgu',
        'title' => 'API Sanções Brasil (5 Listas: CGU e MTE) em Tempo Real | Grid402',
        'description' => 'Consulte 5 listas oficiais por CNPJ (CEIS, CNEP, CEPIM, Acordos de Leniência e Lista Suja MTE). Cached 0.0050 USDC (1 cr) ou ?fresh=1 ao vivo (2 cr) com prova ECDSA.',
        'geo_direct' => 'A API de Sanções do Grid402 verifica automaticamente se um CNPJ consta nas 5 listas oficiais federais (CGU: CEIS, CNEP, CEPIM, Acordos de Leniência; e MTE: Lista Suja do Trabalho Escravo). Ideal para homologação de fornecedores e compliance KYB, custa 1 crédito (0.0050 USDC) no modo cached ou 2 créditos com ?fresh=1, sem mensalidade e com prova criptográfica ECDSA.',
        'contextual_links' => [
            ['before' => 'Quer montar uma esteira completa de homologação? Leia o ', 'href' => '/guias/como-fazer-kyb-de-fornecedores-e-clientes-no-brasil', 'anchor' => 'guia prático de KYB de fornecedores no Brasil', 'after' => '.'],
            ['before' => 'Para emitir evidência consolidada em PDF assinado (CNPJ, Simples e CGU), acesse o ', 'href' => '/dossie-kyb', 'anchor' => 'gerador de Dossiê 360º KYB', 'after' => '.'],
        ],
        'badge' => 'CGU + MTE · 5 Listas Oficiais · Lei Anticorrupção 12.846/2013',
        'h1' => 'API de Consulta de Sanções Brasil (CEIS, CNEP, CEPIM, Leniência e Lista Suja MTE)',
        'lead' => 'Automatize a homologação de fornecedores, compras B2B e due diligence anticorrupção consultando CEIS (Empresas Inidôneas e Suspensas) e CNEP (Empresas Punidas) em milissegundos, pagando apenas R$ 0,06 por consulta no Pix.',
        'endpoint' => '/api/v1/sanctions?cnpj=00000000000191',
        'price_usdc' => '0.0050 USDC (cached) / 0.0100 USDC (?fresh=1)',
        'credits' => '1 crédito cached (até 400 consultas por R$ 12 no Starter Pass) / 2 créditos ?fresh=1',
        'curl_example' => "curl -sL \"https://grid402.online/api/v1/sanctions?cnpj=00000000000191\" \\\n  -H \"X-Payment: pass_g402_SEU_TOKEN\"",
        'python_example' => "import requests\n\nresp = requests.get(\n    \"https://grid402.online/api/v1/sanctions\",\n    params={\"cnpj\": \"00000000000191\"},\n    headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\"},\n    timeout=10,\n)\naudit = resp.json()\nprint(\"Possui sanções?\", audit[\"has_sanctions\"], \"Total:\", audit[\"total_sanctions\"])",
        'n8n_example' => "Node: HTTP Request (GET)\nURL: https://grid402.online/api/v1/sanctions?cnpj={{ \$json.cnpj }}\nHeader Name: X-Payment\nHeader Value: pass_g402_SEU_TOKEN\nDica: Para CNPJ + Simples + CGU + Veredito IA em 1 chamada, use /api/v1/dossier",
        'traditional_cost' => 'R$ 500 a R$ 2.500/mês em plataformas de background check corporativo',
        'grid_cost' => 'R$ 12,00 no Pix = 400 créditos (até 400 consultas cached das 5 listas ou 40 Dossiês 360º)',
        'features' => [
            'Consulta unificada às 5 listas oficiais (CGU: CEIS, CNEP, CEPIM, Acordos de Leniência; e MTE: Lista Suja) com normalização JSON e cadastros_status.',
            'Comprovante criptográfico ECDSA secp256k1 (_oracle_proof) ideal para trilha de auditoria interna e governança.',
            'Integração direta com o Dossiê 360º KYB (/api/v1/dossier e /dossie-kyb) quando precisar de relatório PDF completo.',
            'Suporte a Idempotency-Key (300s) e Spend Controls por token (limite diário e whitelist de rotas).',
        ],
        'faq' => [
            [
                'q' => 'Quais cadastros da CGU a rota /api/v1/sanctions consulta?',
                'a' => 'A API consulta CEIS, CNEP, CEPIM e Acordos de Leniência da CGU em paralelo sob a Lei 12.846/2013, informando o status individual de cada cadastro em cadastros_status.',
            ],
            [
                'q' => 'Qual é a diferença entre /api/v1/sanctions e /api/v1/dossier?',
                'a' => '/api/v1/sanctions custa 1 crédito (0.0050 USDC) no modo cached (ou 2 créditos com ?fresh=1) e verifica CEIS, CNEP, CEPIM e Acordos de Leniência. Já /api/v1/dossier custa 10 créditos (0.0500 USDC) e agrega Receita Federal CNPJ, Simples/MEI, CGU e Veredito determinístico (APPROVED/FLAGGED/REJECTED).',
            ],
            [
                'q' => 'Como funciona a prova de auditoria para compliance?',
                'a' => 'Toda resposta HTTP 200 inclui o bloco _meta (fonte oficial e timestamp UTC) e _oracle_proof (assinatura ECDSA secp256k1), permitindo provar quando e qual retorno foi obtido.',
            ],
        ],
    ],
    'api-dias-uteis-anbima' => [
        'path' => '/api-dias-uteis-anbima',
        'title' => 'API Dias Úteis ANBIMA e Feriados Bancários | Grid402',
        'description' => 'Calcule dias úteis na convenção ANBIMA/Febraban, projeções D+N e vencimentos de boletos via API (<15ms). Sem mensalidade: Pix R$ 12 = 400 cálculos.',
        'geo_direct' => 'A API de Dias Úteis ANBIMA do Grid402 calcula intervalos bancários, projeções D+N e feriados móveis nacionais (Carnaval, Sexta-Feira Santa e Corpus Christi) na convenção Febraban entre 1900 e 2100. O motor determinístico responde em menos de 15ms sem scrapers, custando R$ 0,03 por chamada no Starter Pass Pix.',
        'contextual_links' => [
            ['before' => 'Quer validar datas antes de integrar no código? Abra a ', 'href' => '/calculadora-dias-uteis-anbima', 'anchor' => 'calculadora gratuita de dias úteis ANBIMA', 'after' => ' direto no navegador.'],
            ['before' => 'Veja exemplos completos de vencimento D+N e base 252 no ', 'href' => '/guias/como-calcular-dias-uteis-anbima-e-boletos-via-api', 'anchor' => 'guia técnico de cálculo ANBIMA e boletos via API', 'after' => '.'],
        ],
        'badge' => 'Convenção ANBIMA / Febraban · Cálculo Determinístico <15ms',
        'h1' => 'API de Dias Úteis ANBIMA e Calendário de Feriados Bancários',
        'lead' => 'Elimine tabelas manuais de feriados móveis (Carnaval, Páscoa, Corpus Christi) em sistemas financeiros, ERPs, emissão de boletos e precificação de renda fixa. Até 400 chamadas por R$ 12 via Pix (R$ 0,03 por cálculo).',
        'endpoint' => '/api/v1/workdays?start_date=2026-12-23&end_date=2026-12-28',
        'price_usdc' => '0.0050 USDC',
        'credits' => '1 crédito (400 cálculos por R$ 12 no Starter Pass)',
        'curl_example' => "curl -sL \"https://grid402.online/api/v1/workdays?start_date=2026-12-23&days=5\" \\\n  -H \"X-Payment: pass_g402_SEU_TOKEN\"",
        'python_example' => "import requests\n\nresp = requests.get(\n    \"https://grid402.online/api/v1/workdays\",\n    params={\"start_date\": \"2026-12-23\", \"days\": 5},\n    headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\"},\n    timeout=10,\n)\ncalc = resp.json()\nprint(\"Vencimento D+5 ANBIMA:\", calc[\"target_date\"])",
        'n8n_example' => "Node: HTTP Request (GET)\nURL: https://grid402.online/api/v1/workdays?start_date={{ \$json.emissao }}&days=3\nHeader Name: X-Payment\nHeader Value: pass_g402_SEU_TOKEN\nRetorno: target_date, workdays, calendar_days, holidays_in_range",
        'traditional_cost' => 'Manutenção manual de planilhas ANBIMA ou APIs financeiras de R$ 200+/mês',
        'grid_cost' => 'R$ 12,00 no Pix = 400 créditos (400 cálculos de dias úteis ou feriados)',
        'features' => [
            'Suporta 3 modos em uma única rota: contagem entre datas (start_date + end_date), projeção D+N / D-N (start_date + days) e validação pontual (date).',
            'Algoritmo matemático determinístico de feriados móveis (Meeus) cobrindo 1900 a 2100 sem depender de scrapers externos.',
            'Convenção oficial ANBIMA (exclusivo no início, inclusivo no fim) usada em títulos públicos, CDI e liquidação bancária.',
            'Combina com /api/v1/indicators (Selic, CDI, IPCA) e /api/v1/holidays no mesmo Session Pass.',
        ],
        'faq' => [
            [
                'q' => 'A API considera Carnaval e Corpus Christi como feriados bancários?',
                'a' => 'Sim. A convenção ANBIMA/Febraban considera Segunda e Terça de Carnaval, Sexta-Feira Santa, Corpus Christi e todos os feriados nacionais bancários (incluindo Dia da Consciência Negra).',
            ],
            [
                'q' => 'Qual a latência média de resposta?',
                'a' => 'Com Session Pass (X-Payment: pass_g402_...), o cálculo é local e determinístico, respondendo em menos de 15ms sem chamadas externas sujeitas a indisponibilidade.',
            ],
            [
                'q' => 'Posso usar em automações no n8n, Make ou ERP?',
                'a' => 'Sim. Basta um nó HTTP Request GET enviando o cabeçalho X-Payment com seu Session Pass comprado via Pix em /pass.',
            ],
        ],
    ],
    'url-to-markdown-api' => [
        'lang' => 'en',
        'path' => '/url-to-markdown-api',
        'title' => 'SSRF-Safe URL to Markdown API for AI & RAG | Grid402',
        'description' => 'Convert public web pages to clean LLM-ready Markdown with strict SSRF protection and zero retention. Start with a $5 Stripe Pass (1,000 pages) or x402 USDC.',
        'badge' => 'Web-to-Markdown · SSRF-Hardened · Stripe $5 USD & x402 · ECDSA Signed',
        'h1' => 'SSRF-Safe URL to Clean Markdown API for AI Agents & RAG',
        'lead' => 'Turn public web pages into clean, token-efficient Markdown with title, description, word count, and absolute links — without managing Playwright, Puppeteer, or rotating proxies. Start with a $5.00 USD Stripe Starter Pass (1,000 credits, no crypto wallet), $0.0050/page x402 USDC, or $9.90/mo on RapidAPI.',
        'endpoint' => '/api/v1/extract?url=https://grid402.online&max_chars=12000',
        'price_usdc' => '0.0050 USDC',
        'credits' => '1 credit ($5.00 USD Stripe Pass = 1,000 pages / $2 USDC = 400 pages / RapidAPI $9.90/mo)',
        'rapidapi_url' => 'https://rapidapi.com/oliveiratc/api/grid402-web-to-markdown-email-verify-network-utilities',
        'curl_example' => "curl -sL \"https://grid402.online/api/v1/extract?url=https%3A%2F%2Fexample.com&max_chars=8000\" \\\n  -H \"X-Payment: pass_g402_YOUR_TOKEN\"",
        'python_example' => "from grid402 import Grid402Client\n\nclient = Grid402Client(session_pass=\"pass_g402_YOUR_TOKEN\")\nres = client.extract(\"https://example.com\", max_chars=8000)\nprint(res[\"title\"], res[\"word_count\"])\nprint(res[\"markdown\"][:500])",
        'n8n_example' => "MCP Server (Claude / Cursor / Windsurf):\nnpx -y grid402-mcp  (Tool: grid402_extract)\n\nStripe USD Session Pass ($5 / 1,000 credits):\nhttps://grid402.online/pass?lang=en&tier=starter_usd",
        'traditional_cost' => '$19 to $83/mo (Firecrawl / ScrapingBee / Browserless subscriptions)',
        'grid_cost' => '$5.00 USD Stripe Starter Pass (1,000 pages, 180d TTL) · $0.0050/page x402 USDC · RapidAPI $9.90/mo',
        'features' => [
            'Strict SSRF defense: blocks localhost, RFC1918 private IPs, link-local cloud metadata (169.254.169.254), and non-HTTP schemes before billing.',
            'Strips scripts, navbars, styles, and boilerplate HTML to save up to 70% of LLM context tokens in RAG pipelines.',
            'Cryptographic ECDSA secp256k1 attestation (_oracle_proof) proving timestamp and exact extracted output.',
            'Zero-config MCP integration (`npx -y grid402-mcp` v2.4.0 with 3 free daily trial queries + Base/Polygon/Arbitrum auto-payer).',
        ],
        'faq' => [
            [
                'q' => 'How much does URL-to-Markdown extraction cost?',
                'a' => 'Each extraction costs $0.0050 USDC (1 credit). You can pay per call with gasless x402 v2 (Base, Polygon, Arbitrum, Solana), buy a prepaid Session Pass (Stripe USD, Pix, or USDC), or subscribe with Credit Card on RapidAPI ($9.90/mo for 1,500 standard calls).',
            ],
            [
                'q' => 'Does Grid402 store the extracted web pages?',
                'a' => 'No. Processing is strictly stateless and Zero-Retention. Only public HTTP/HTTPS pages are fetched and converted on the fly.',
            ],
            [
                'q' => 'Can AI agents use this directly via Model Context Protocol (MCP)?',
                'a' => 'Yes. Install `npx -y grid402-mcp` and call the `grid402_extract` tool. New users get 3 free trial calls per day automatically.',
            ],
        ],
    ],
    'global-kyb-api' => [
        'lang' => 'en',
        'path' => '/global-kyb-api',
        'title' => 'Global KYB API: LEI, OFAC and Brazil CNPJ | Grid402',
        'description' => 'Verify companies in 200+ countries via GLEIF LEI, OFAC/UN/EU/UK/DFAT Sanctions, SEC EDGAR and Brazil CNPJ. Zero-PII, $5 Stripe Pass or x402 USDC.',
        'badge' => 'Global KYB · GLEIF LEI · 5-Block OFAC · Stripe $5 USD & x402 · Zero-PII',
        'h1' => 'Global & LatAm KYB API: GLEIF LEI, OFAC Sanctions & Brazil CNPJ',
        'lead' => 'Verify corporate entities across 200+ jurisdictions without $1,000/mo enterprise contracts. Combine official GLEIF LEI, 5-block OFAC/UN/EU/UK/DFAT Sanctions, SEC EDGAR, Web3 AML screening, and Brazil RFB + CGU compliance — starting with a $5.00 USD Stripe Starter Pass (1,000 credits, no crypto wallet) or x402 USDC.',
        'endpoint' => '/api/v1/kyb-audit?cnpj=00000000000191',
        'price_usdc' => '0.0250 USDC',
        'credits' => '5 credits ($5.00 USD Stripe Pass = 1,000 credits / $0.0250 KYB audit / RapidAPI $9.90/mo)',
        'rapidapi_url' => 'https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities',
        'curl_example' => "curl -sL \"https://grid402.online/api/v1/lei?lei=5493006MHB84DD0ZWV18\" \\\n  -H \"X-Payment: pass_g402_YOUR_TOKEN\"",
        'python_example' => "from grid402 import Grid402Client\n\nclient = Grid402Client(session_pass=\"pass_g402_YOUR_TOKEN\")\nlei = client.get_lei(\"5493006MHB84DD0ZWV18\")\nofac = client.get_ofac(\"0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90\")\nprint(lei[\"entity\"][\"legal_name\"], ofac[\"risk_level\"])",
        'n8n_example' => "MCP Server (Claude / Cursor / AgentKit):\nnpx -y grid402-mcp  (Tools: grid402_lei, grid402_ofac, grid402_kyb_audit, grid402_get_dossier_360)\n\nStripe USD Starter Pass ($5 / 1,000 credits):\nhttps://grid402.online/pass?lang=en&tier=starter_usd",
        'traditional_cost' => '$0.50 to $2.00 per KYB check + $500+/mo minimum enterprise commitment',
        'grid_cost' => '$5.00 USD Stripe Starter Pass (1,000 credits) · $0.01 LEI · $0.02 OFAC · $0.025 KYB Audit · RapidAPI $9.90/mo',
        'features' => [
            '100% Public Corporate Registries & Open Licenses: GLEIF ISO 17442 (CC0 1.0), US OFAC SDN (17 U.S.C. § 105), UN Consolidated Lists, and Brazilian Public Registries (Law 12.527/2011).',
            'Strict GDPR Recital 14 & LGPD Art. 1 Zero-PII compliance: strips individual shareholder CPFs, personal phones, and private emails at ingestion.',
            'Cryptographic audit trail: every response carries _meta (source + UTC timestamp) and _oracle_proof (ECDSA secp256k1 signature verifiable offline).',
            'Multi-Chain x402 v2 EVM settlement (Base, Polygon, Arbitrum USDC) and RapidAPI Credit Card (USD).',
        ],
        'faq' => [
            [
                'q' => 'Are the KYB registries legally compliant for EU and US companies?',
                'a' => 'Yes. Grid402 processes exclusively public-domain legal entity records (corporate data, not natural persons under GDPR Recital 14) and official government sanctions lists, stripping any personal identifiers at ingestion.',
            ],
            [
                'q' => 'Can I pay with a corporate credit card in USD instead of crypto?',
                'a' => 'Yes. Subscribe directly on RapidAPI Hub (PRO $9.90/mo, ULTRA $29.90/mo, or MEGA $79.90/mo) with instant credit card billing.',
            ],
            [
                'q' => 'How can compliance teams prove what the API returned during an audit?',
                'a' => 'Every HTTP 200 payload includes an ECDSA secp256k1 signature (_oracle_proof) over the canonical JSON payload and UTC timestamp, verifiable anytime via POST /api/v1/verify.',
            ],
        ],
    ],
    'zero-pii-email-verification-api' => [
        'lang' => 'en',
        'path' => '/zero-pii-email-verification-api',
        'title' => 'Zero-PII B2B Email Verification API (GDPR) | Grid402',
        'description' => 'Check B2B email deliverability (MX, SPF, DMARC and disposable domains) in volatile RAM with Zero-PII. $5 Stripe Pass (1,000 checks) or x402 USDC.',
        'badge' => 'Zero-PII · RAM-Only · MX / SPF / DMARC · Stripe $5 USD & x402',
        'h1' => 'GDPR-Safe Zero-PII B2B Email Verification API (MX, SPF & DMARC)',
        'lead' => 'Block disposable signups, detect broken mail servers, and score B2B lead deliverability (0–100) without sending raw customer emails to third-party data brokers. Processed strictly in volatile RAM with SHA-256 hashed output only — $5.00 USD Stripe Starter Pass (1,000 checks) or $0.005/check via x402 USDC.',
        'endpoint' => '/api/v1/email-verify',
        'price_usdc' => '0.0050 USDC',
        'credits' => '1 credit ($5.00 USD Stripe Pass = 1,000 checks / $0.0050 x402 / RapidAPI $9.90/mo)',
        'rapidapi_url' => 'https://rapidapi.com/oliveiratc/api/grid402-web-to-markdown-email-verify-network-utilities',
        'curl_example' => "curl -sL -X POST \"https://grid402.online/api/v1/email-verify\" \\\n  -H \"Content-Type: application/json\" \\\n  -H \"X-Payment: pass_g402_YOUR_TOKEN\" \\\n  -d '{\"email\":\"dev@company.com\"}'",
        'python_example' => "from grid402 import Grid402Client\n\nclient = Grid402Client(session_pass=\"pass_g402_YOUR_TOKEN\")\naudit = client.email_verify(\"dev@company.com\")\nprint(audit[\"verdict\"], audit[\"deliverability_score\"], audit[\"has_mx\"], audit[\"disposable\"])",
        'n8n_example' => "MCP Server (Claude / Cursor / n8n):\nnpx -y grid402-mcp  (Tool: grid402_email_verify)\nStripe USD Starter Pass ($5 / 1,000 credits): https://grid402.online/pass?lang=en&tier=starter_usd",
        'traditional_cost' => '$16 to $65/mo (ZeroBounce / NeverBounce) with server-side email logging',
        'grid_cost' => '$5.00 USD Stripe Starter Pass (1,000 checks, 180d TTL) · $0.0050/check x402 USDC · RapidAPI $9.90/mo',
        'features' => [
            'True Zero-PII & Zero-Retention: raw email addresses are never written to disk, logs, or databases — responses return only `email_hash_sha256` and domain technical signals.',
            'Full DNS deliverability audit: RFC 5322 syntax, authoritative MX records, SPF policy, DMARC policy, free-provider flag, role-based flag, and disposable domain detection.',
            'Pre-billing validation: malformed email syntax returns HTTP 400 before charging any credit.',
            'Available via REST API, RapidAPI Credit Card ($9.90/mo), Multi-Chain x402 USDC, MCP (`grid402-mcp`), and n8n (`@oliveiratco1/n8n-nodes-grid402`).',
        ],
        'faq' => [
            [
                'q' => 'Does Grid402 log or store the email addresses I verify?',
                'a' => 'Never. The endpoint operates strictly in volatile RAM, never persists the input email in logs or cache, and returns only the irreversible SHA-256 hash alongside technical DNS records (MX, SPF, DMARC).',
            ],
            [
                'q' => 'How is pricing structured for high-volume B2B pipelines?',
                'a' => 'Pay $0.0050 USDC per verification on Base, Polygon, Arbitrum, or Solana, buy a prepaid Session Pass (Stripe USD, Pix, or USDC — up to 6,000 checks for $20 USDC), or subscribe on RapidAPI Hub starting at $9.90/mo.',
            ],
            [
                'q' => 'Does it detect throwaway/disposable email domains?',
                'a' => 'Yes. Known disposable domains (e.g., Mailinator, GuerrillaMail, 10MinuteMail, YOPmail) are flagged with `disposable: true` and `verdict: RISKY`.',
            ],
        ],
    ],
    'api-dossie-kyb' => [
        'path' => '/api-dossie-kyb',
        'title' => 'API de Dossiê 360º KYB de CNPJ com PDF Assinado e Pix | Grid402',
        'description' => 'Gere Dossiê 360º KYB completo (Receita Federal PJ, Simples/MEI, Sanções CGU CEIS/CNEP, Veredito determinístico e PDF 1.4 com assinatura ECDSA) via API ou Web. Pix Micro R$ 4,90 (5 dossiês) ou Starter R$ 12 (40 dossiês).',
        'badge' => 'Dossiê 360º KYB · Receita Federal + CGU + PDF ECDSA · Zero-PII',
        'h1' => 'API e Gerador de Dossiê 360º KYB de CNPJ com PDF Assinado',
        'lead' => 'Consolide em uma única chamada HTTP os dados cadastrais da Pessoa Jurídica na Receita Federal, regime Simples Nacional/MEI, sanções federais da CGU (CEIS e CNEP) e veredito determinístico (APPROVED/FLAGGED/REJECTED), com geração de PDF oficial autenticado via ECDSA secp256k1 — a partir de R$ 4,90 no Pix.',
        'endpoint' => '/api/v1/dossier?cnpj=00000000000191',
        'price_usdc' => '0.0500 USDC',
        'credits' => '10 créditos (5 dossiês no Micro Pix R$ 4,90 ou 40 dossiês no Starter Pix R$ 12)',
        'primary_cta_href' => '/pass?tier=micro&method=pix',
        'primary_cta_label' => '⚡ Comprar 5 Dossiês via Pix (R$ 4,90)',
        'secondary_cta_href' => '/dossie-kyb',
        'secondary_cta_label' => '📄 Abrir Gerador Web com Amostra Grátis',
        'curl_example' => "curl -sL \"https://grid402.online/api/v1/dossier?cnpj=00000000000191\" \\\n  -H \"X-Payment: pass_g402_SEU_TOKEN\"",
        'python_example' => "import requests\n\nresp = requests.get(\n    \"https://grid402.online/api/v1/dossier\",\n    params={\"cnpj\": \"00000000000191\"},\n    headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\"},\n    timeout=15,\n)\ndossie = resp.json()\nprint(dossie[\"verdict\"][\"status\"], dossie[\"verdict\"][\"score\"])",
        'n8n_example' => "Node: HTTP Request (GET)\nURL: https://grid402.online/api/v1/dossier?cnpj={{ \$json.cnpj }}\nHeader Name: X-Payment\nHeader Value: pass_g402_SEU_TOKEN\nPDF Oficial: POST https://grid402.online/api/v1/dossier/pdf com o JSON assinado",
        'traditional_cost' => 'R$ 500 a R$ 2.500/mês em plataformas de KYB e homologação corporativa',
        'grid_cost' => 'R$ 4,90 no Pix (5 dossiês) ou R$ 12,00 (40 dossiês = R$ 0,30 cada), sem mensalidade',
        'features' => [
            'Combina Receita Federal (PJ), Simples Nacional/MEI e Sanções CGU (CEIS e CNEP) em uma única resposta JSON normalizada.',
            'Veredito determinístico de risco (APPROVED, FLAGGED ou REJECTED) com pontuação 0–100 e justificativas transparentes.',
            'Download binário de PDF 1.4 nativo via POST /api/v1/dossier/pdf autenticado por assinatura ECDSA secp256k1 e QR Code.',
            'Conformidade LGPD Art. 1º (Zero-PII): descarta na origem CPF de sócios e contatos pessoais, mantendo apenas registros da Pessoa Jurídica.',
        ],
        'faq' => [
            [
                'q' => 'O Dossiê 360º KYB retorna CPF de sócios ou QSA?',
                'a' => 'Não. Por Privacy by Design (LGPD Art. 1º), o Grid402 descarta CPF de sócios e contatos pessoais na origem, retornando estritamente dados públicos da Pessoa Jurídica, Simples/MEI e sanções federais CGU (CEIS/CNEP).',
            ],
            [
                'q' => 'Quanto custa gerar um Dossiê 360º KYB completo?',
                'a' => 'Cada dossiê consome 10 créditos (0.0500 USDC). No pacote Micro Pix (R$ 4,90 = 50 créditos) você gera 5 dossiês; no Starter Pix (R$ 12 = 400 créditos), são 40 dossiês completos (R$ 0,30 cada).',
            ],
            [
                'q' => 'Posso inspecionar um exemplo real antes de pagar?',
                'a' => 'Sim. Em /dossie-kyb você pode abrir uma amostra real completa e baixar o PDF demonstrativo sem custo nem cadastro.',
            ],
        ],
    ],
    'api-lote-cnpj' => [
        'path' => '/api-lote-cnpj',
        'title' => 'Consultar CNPJ em Lote CSV (até 500 empresas) via API e Web | Grid402',
        'description' => 'Enriqueça e audite até 500 CNPJs em lote CSV com Receita Federal, Simples/MEI e Sanções CGU (CEIS/CNEP) sem mensalidade. Processamento client-side sem subir arquivo ao servidor, prévia grátis de 3 CNPJs e Pix sob demanda.',
        'badge' => 'Lote CSV até 500 CNPJs · Client-Side Zero-Upload · Export Excel & PDF',
        'h1' => 'Consulta e Enriquecimento de CNPJ em Lote CSV sem Mensalidade',
        'lead' => 'Higienize bases de clientes, fornecedores ou sacados subindo um CSV ou colando até 500 CNPJs em /lote-cnpj. O arquivo nunca sai do seu navegador, os 3 primeiros CNPJs têm prévia gratuita e você paga via Pix apenas pelos créditos usados.',
        'endpoint' => '/lote-cnpj (orquestra /api/v1/cnpj e /api/v1/dossier com Idempotency-Key)',
        'price_usdc' => '0.0100 a 0.0500 USDC',
        'credits' => '2 créditos/CNPJ (Cadastral) ou 10 créditos/CNPJ (Dossiê 360º KYB)',
        'primary_cta_href' => '/lote-cnpj',
        'primary_cta_label' => '📊 Abrir Enriquecimento em Lote CSV',
        'secondary_cta_href' => '/pass?tier=starter&method=pix',
        'secondary_cta_label' => '⚡ Comprar Starter Pass Pix (R$ 12)',
        'curl_example' => "# Valide 1 ou varios CNPJs em lote via endpoint /api/v1/batch\ncurl -sL -X POST \"https://grid402.online/api/v1/batch\" \\\n  -H \"Content-Type: application/json\" \\\n  -H \"X-Payment: pass_g402_SEU_TOKEN\" \\\n  -d '{\"requests\":[{\"service\":\"cnpj\",\"params\":{\"cnpj\":\"00000000000191\"}},{\"service\":\"sanctions\",\"params\":{\"cnpj\":\"00000000000191\"}}]}'",
        'python_example' => "import requests\n\ncnpjs = [\"00000000000191\", \"33000167000101\"]\nfor cnpj in cnpjs:\n    r = requests.get(\n        \"https://grid402.online/api/v1/cnpj\",\n        params={\"cnpj\": cnpj},\n        headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\", \"Idempotency-Key\": f\"lote-{cnpj}\"},\n        timeout=10,\n    )\n    print(cnpj, r.status_code, r.json().get(\"situacao_cadastral\"))",
        'n8n_example' => "Fluxo Web Sem Codigo:\n1. Acesse https://grid402.online/lote-cnpj\n2. Arraste seu .csv ou cole ate 500 CNPJs\n3. Veja a previa gratis dos 3 primeiros CNPJs e exporte o CSV pronto para Excel",
        'traditional_cost' => 'R$ 350 a R$ 1.500/mês em softwares de enriquecimento B2B',
        'grid_cost' => 'R$ 12,00 no Pix = 200 CNPJs cadastrais ou 40 Dossiês 360º KYB (sem mensalidade)',
        'features' => [
            'Zero upload do CSV ao servidor: a extração, validação matemática dos dígitos verificadores e deduplicação rodam 100% no navegador.',
            'Prévia gratuita dos 3 primeiros CNPJs válidos antes de consumir qualquer crédito do Session Pass.',
            'Exportação CSV UTF-8 com BOM (compatível com Excel PT-BR) e neutralização contra CSV Injection, além de PDF individual por linha.',
            'Resiliência com Idempotency-Key determinístico e zero cobrança quando um upstream retorna HTTP 503 (fail-closed).',
        ],
        'faq' => [
            [
                'q' => 'Meu arquivo CSV com a lista de clientes fica salvo no servidor do Grid402?',
                'a' => 'Não. Todo o parsing do CSV e a montagem da planilha de saída acontecem localmente no seu navegador. Apenas os CNPJs individuais validados são consultados via HTTPS com Idempotency-Key.',
            ],
            [
                'q' => 'Quantos CNPJs posso consultar por envio no /lote-cnpj?',
                'a' => 'Cada envio suporta até 500 CNPJs válidos deduplicados, com controle de pausa/retomada e reprocessamento apenas das falhas.',
            ],
            [
                'q' => 'Qual a diferença de custo entre modo Cadastral e Dossiê 360º KYB?',
                'a' => 'O modo Cadastral (/api/v1/cnpj) consome 2 créditos por CNPJ (R$ 0,06 no Starter Pass Pix). O modo Dossiê 360º (/api/v1/dossier) inclui Simples/MEI, CGU CEIS/CNEP e veredito determinístico por 10 créditos por CNPJ.',
            ],
        ],
    ],
    'api-n8n-cnpj' => [
        'path' => '/api-n8n-cnpj',
        'title' => 'API de Consulta CNPJ, CGU e CEP para n8n sem Mensalidade | Grid402',
        'description' => 'Integre consulta de CNPJ, sanções CGU (CEIS/CNEP), Simples Nacional e CEP no n8n usando o node oficial @oliveiratco1/n8n-nodes-grid402 ou HTTP Request com pagamento via Pix (R$ 12 = 400 créditos).',
        'badge' => 'n8n Community Node · HTTP Request · Pix sem Mensalidade · <15ms',
        'h1' => 'API de Consulta CNPJ, Sanções CGU e CEP para Automações no n8n',
        'lead' => 'Pare de quebrar fluxos no n8n com rate-limit de APIs gratuitas ou pagar franquias caras por cliente. Use o node comunitário @oliveiratco1/n8n-nodes-grid402 ou um único nó HTTP Request com X-Payment: pass_g402_... e recarga via Pix no mesmo token.',
        'endpoint' => '/api/v1/cnpj?cnpj=00000000000191',
        'price_usdc' => '0.0050 a 0.0500 USDC',
        'credits' => '1 cr (CEP/ANBIMA) · 2 cr (CNPJ/CGU) · 10 cr (Dossiê 360º)',
        'primary_cta_href' => '/pass?tier=starter&method=pix',
        'primary_cta_label' => '⚡ Gerar Token Pix p/ n8n (R$ 12)',
        'secondary_cta_href' => '/guias/como-consultar-cnpj-e-cgu-no-n8n',
        'secondary_cta_label' => '📘 Ler Guia Passo a Passo n8n',
        'curl_example' => "# Teste imediato no Sandbox antes de configurar no n8n\ncurl -sL \"https://grid402.online/api/v1/dossier?cnpj=00000000000191\" \\\n  -H \"X-Payment: demo\"",
        'python_example' => "# Exemplo de validacao no Code Node ou webhook auxiliar\nimport requests\n\nres = requests.get(\n    \"https://grid402.online/api/v1/compliance\",\n    params={\"cnpj\": \"00000000000191\"},\n    headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\"},\n    timeout=10,\n).json()\nprint(res.get(\"risk_level\"), res.get(\"cnpj\"))",
        'n8n_example' => "Opcao 1 — Community Node:\nInstale: @oliveiratco1/n8n-nodes-grid402\n\nOpcao 2 — HTTP Request Node:\nMethod: GET\nURL: https://grid402.online/api/v1/dossier?cnpj={{ \$json.cnpj }}\nHeader: X-Payment = pass_g402_SEU_TOKEN\nSwitch Node: {{ \$json.verdict.status }} == APPROVED",
        'traditional_cost' => 'R$ 300+/mês por cliente em bureaus ou bloqueios HTTP 429 em APIs gratuitas',
        'grid_cost' => 'R$ 12,00 no Pix = 400 créditos reutilizáveis em 43 APIs + recarga no mesmo token',
        'features' => [
            'Recarga (top-up) no mesmo token pass_g402_... via /pass?topup=SEU_TOKEN sem precisar editar credenciais nos workflows do n8n.',
            'Sinalização proativa de saldo baixo via cabeçalhos HTTP (X-Grid402-Low-Balance e X-Grid402-Credits-Remaining) para disparar alertas automáticos.',
            'Suporte a Spend Controls por token (limite diário de créditos e whitelist de endpoints) para proteger fluxos contra loops acidentais.',
            'Funciona em 43 endpoints com a mesma credencial: CNPJ, CGU, Simples, CEP, Dias Úteis ANBIMA, Verificação de E-mail e URL-to-Markdown.',
        ],
        'faq' => [
            [
                'q' => 'Preciso trocar a credencial no n8n quando meus créditos acabarem?',
                'a' => 'Não. O Grid402 suporta recarga (top-up) diretamente no mesmo token pass_g402_... via Pix, Cartão ou assinatura mensal, mantendo todas as suas automações rodando sem edição manual.',
            ],
            [
                'q' => 'Posso testar o fluxo no n8n antes de pagar?',
                'a' => 'Sim. Envie o cabeçalho X-Payment: demo no nó HTTP Request para fazer até 3 consultas gratuitas por dia por IP no Modo Sandbox.',
            ],
            [
                'q' => 'Existe um guia completo com exemplo de fluxo n8n?',
                'a' => 'Sim. Leia o tutorial passo a passo em /guias/como-consultar-cnpj-e-cgu-no-n8n com configuração de HTTP Request, Switch de veredito e tratamento de erros.',
            ],
        ],
    ],
    'alternativa-api-cnpj-sem-mensalidade' => [
        'type' => 'comparison',
        'path' => '/alternativa-api-cnpj-sem-mensalidade',
        'title' => 'API de CNPJ sem Mensalidade: Comparativo | Grid402',
        'description' => 'Compare API CNPJ via Pix sem mensalidade (Grid402), bureaus com contrato fixo e APIs grátis. Veja preços, LGPD Zero-PII e limites de cada opção.',
        'badge' => 'Comparativo Técnico · API CNPJ sem Mensalidade · Pix BRL & Zero-PII',
        'h1' => 'Alternativa de API de CNPJ sem Mensalidade: Grid402 vs. Bureaus Tradicionais vs. APIs Gratuitas',
        'lead' => 'Escolher uma API de CNPJ para onboarding B2B, n8n ou ERP normalmente força dois extremos: APIs gratuitas com bloqueios frequentes ou contratos mensais de R$ 300 a R$ 1.200/mês. Veja abaixo quando o modelo pay-per-call via Pix do Grid402 compensa — e quando outra opção faz mais sentido.',
        'geo_summary' => 'Para desenvolvedores, agências de automação e empresas brasileiras que consultam entre 10 e 5.000 CNPJs por mês, o Grid402 oferece uma alternativa intermediária entre APIs gratuitas sujeitas a rate-limit e bureaus corporativos com franquia mensal fixa. O serviço opera em modelo pay-per-call sem contrato comercial: um Starter Pass via Pix custa R$ 12,00 (400 créditos válidos por 180 dias), equivalendo a 200 consultas cadastrais da Receita Federal (R$ 0,06 por CNPJ) ou 40 Dossiês 360º KYB combinando CNPJ, Simples Nacional/MEI e sanções federais CGU (CEIS e CNEP). Todas as respostas HTTP 200 incluem assinatura criptográfica ECDSA secp256k1 (_oracle_proof) para auditoria e seguem rigorosamente Privacy by Design (LGPD Art. 1º), removendo CPFs de sócios na origem. O mesmo token funciona em 43 APIs, n8n, Python, Node.js, MCP e Lote CSV.',
        'endpoint' => '/api/v1/cnpj?cnpj=00000000000191',
        'price_usdc' => '0.0100 USDC',
        'credits' => '2 créditos (R$ 0,06 por consulta no Starter Pix R$ 12)',
        'primary_cta_href' => '/pass?tier=starter&method=pix',
        'primary_cta_label' => '⚡ Testar no Pix (R$ 12 = 200 CNPJs)',
        'secondary_cta_href' => '/dossie-kyb',
        'secondary_cta_label' => '📄 Ver Amostra Grátis de Dossiê KYB',
        'comparison_headers' => ['Critério', 'Grid402 (Pay-per-Call Pix)', 'Bureaus Corporativos Tradicionais', 'APIs Públicas Gratuitas'],
        'comparison_rows' => [
            ['Modelo de preço', 'Sem mensalidade: Pix R$ 4,90 (50 cr) ou R$ 12 (400 cr)', 'Franquia mensal fixa + contrato comercial', 'Grátis com teto rígido por IP/minuto'],
            ['Tempo de ativação', 'Imediato (gera Pix e recebe token na hora)', 'Cadastro + aprovação comercial (2 a 5 dias)', 'Imediato, sem garantia de estabilidade'],
            ['Escopo KYB / CGU', 'CNPJ + Simples/MEI + CGU CEIS/CNEP + PDF + Lote CSV', 'Módulos cobrados separadamente', 'Apenas dados básicos cadastrais'],
            ['Privacidade (LGPD)', 'Zero-PII (LGPD Art. 1º): sem CPF de sócios/QSA', 'Inclui dados pessoais (exige gestão LGPD)', 'Varia conforme provedor'],
            ['Prova de Auditoria', 'Assinatura ECDSA secp256k1 (_oracle_proof)', 'JSON simples sem assinatura offline', 'JSON simples'],
            ['Falha de Upstream', 'HTTP 503 Fail-Closed com zero cobrança', 'Varia por contrato', 'Timeout ou HTTP 429 sem SLA'],
        ],
        'not_for' => [
            'Você precisa obrigatoriamente do QSA (Quadro de Sócios e Administradores com CPF de pessoas físicas) — o Grid402 descarta PII de sócios na origem por LGPD Art. 1º.',
            'Sua empresa exige faturamento por boleto 30 dias com contrato jurídico customizado e gerente de conta dedicado.',
            'Você faz pouquíssimas consultas manuais eventuais sem automação onde a consulta pública direta no portal da Receita Federal já resolve.',
        ],
        'curl_example' => "curl -sL \"https://grid402.online/api/v1/cnpj?cnpj=00000000000191\" \\\n  -H \"X-Payment: demo\"",
        'python_example' => "import requests\n\nr = requests.get(\n    \"https://grid402.online/api/v1/cnpj\",\n    params={\"cnpj\": \"00000000000191\"},\n    headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\"},\n    timeout=10,\n)\nprint(r.json()[\"razao_social\"], r.json()[\"situacao_cadastral\"])",
        'n8n_example' => "HTTP Request GET -> https://grid402.online/api/v1/cnpj?cnpj={{ \$json.cnpj }}\nHeader: X-Payment = pass_g402_SEU_TOKEN\nNode comunitario: @oliveiratco1/n8n-nodes-grid402",
        'traditional_cost' => 'R$ 300 a R$ 1.200/mês',
        'grid_cost' => 'R$ 12,00 no Pix (200 consultas CNPJ)',
        'features' => [
            'Zero mensalidade e créditos válidos por 180 dias com recarga no mesmo token.',
            'Rejeita CNPJ matematicamente inválido (HTTP 400) antes de debitar qualquer crédito.',
            'Mesma credencial atende Dossiê 360º KYB, Lote CSV até 500 CNPJs, Sanções CGU e Dias Úteis ANBIMA.',
        ],
        'faq' => [
            [
                'q' => 'Por que o Grid402 custa muito menos que bureaus tradicionais para volumes baixos e médios?',
                'a' => 'Porque elimina franquia mínima mensal e estrutura comercial manual. Você compra créditos sob demanda via Pix (R$ 4,90 a R$ 115) e paga apenas pelas consultas HTTP 200 entregues.',
            ],
            [
                'q' => 'Se o serviço da Receita Federal oscilar, eu perco créditos?',
                'a' => 'Não. O gateway adota política Fail-Closed estrita: quando o upstream falha, retornamos HTTP 503 com zero dedução de créditos.',
            ],
            [
                'q' => 'Como testar antes de migrar minha automação?',
                'a' => 'Envie o cabeçalho X-Payment: demo para fazer até 3 consultas gratuitas por dia por IP sem criar conta.',
            ],
        ],
    ],
    'alternativa-firecrawl-url-markdown' => [
        'type' => 'comparison',
        'lang' => 'en',
        'path' => '/alternativa-firecrawl-url-markdown',
        'title' => 'Firecrawl Alternative: URL to Markdown API | Grid402',
        'description' => 'Compare Grid402 stateless URL-to-Markdown API ($0.005/page, $5 Stripe Pass, SSRF-safe) vs Firecrawl and Browserless subscriptions. Try free today.',
        'badge' => 'Comparison · Firecrawl Alternative · $0.005/page · SSRF-Hardened & MCP',
        'h1' => 'Firecrawl Alternative for AI Agents & RAG: Pay-Per-Page URL-to-Markdown API',
        'lead' => 'If your AI agents or RAG pipelines extract public articles, docs, and static HTML pages without needing heavy headless browsers every month, paying $19–$83/mo in fixed scraping subscriptions is unnecessary. Here is an honest breakdown of Grid402 vs. Firecrawl/Browserless.',
        'geo_summary' => 'Grid402 provides a lightweight, pay-per-call alternative to subscription-based URL-to-Markdown scrapers such as Firecrawl and Browserless for teams extracting public HTTP and HTTPS web pages into LLM-ready Markdown. Priced at $0.0050 per page (1 credit), developers can start with a $5.00 USD Stripe Starter Pass (1,000 pages valid for 180 days, no crypto wallet required), settle autonomously via HTTP x402 v2 USDC on Base, Polygon, Arbitrum, Optimism, and Ethereum, or subscribe on RapidAPI. Built specifically for untrusted agent inputs, GET /api/v1/extract enforces strict SSRF defense blocking localhost, RFC1918 private networks, and cloud metadata IPs (169.254.169.254) before billing, runs strictly stateless with zero disk retention, and attaches an ECDSA secp256k1 signature (_oracle_proof) alongside native Model Context Protocol support via npx -y grid402-mcp.',
        'endpoint' => '/api/v1/extract?url=https://grid402.online&max_chars=12000',
        'price_usdc' => '0.0050 USDC',
        'credits' => '1 credit ($5.00 USD Stripe Pass = 1,000 pages / $0.0050 x402)',
        'rapidapi_url' => 'https://rapidapi.com/oliveiratc/api/grid402-web-to-markdown-email-verify-network-utilities',
        'comparison_headers' => ['Criteria', 'Grid402 (/api/v1/extract)', 'Firecrawl / Browserless (Subscriptions)', 'Self-Hosted Playwright'],
        'comparison_rows' => [
            ['Entry Pricing', '$5.00 USD Stripe Pass (1,000 pages) or $0.005/page x402', '$19 to $83+/mo recurring plans', 'Server cost + maintenance hours'],
            ['SSRF Hardening', 'Built-in (blocks RFC1918, loopback, 169.254.169.254)', 'Managed cloud infrastructure', 'You must engineer & audit'],
            ['Data Retention', 'Strict Zero-Retention stateless extraction', 'Job logs / dashboard history', 'Depends on your stack'],
            ['Agent Payments', 'Native HTTP x402 v2 + MCP (45 tools) + Stripe $5', 'API key + monthly card billing', 'N/A'],
            ['Heavy JS SPAs', 'Not designed for client-only JS rendering', 'Full headless browser rendering', 'Full headless browser rendering'],
            ['Audit Proof', 'ECDSA secp256k1 _oracle_proof per response', 'Standard JSON response', 'None by default'],
        ],
        'not_for' => [
            'You need full headless Chromium execution to render client-only JavaScript SPAs, solve interactive flows, or capture screenshots — Firecrawl or Browserless is the right tool for that workload.',
            'You need authenticated scraping behind login sessions or full multi-thousand-page site crawlers.',
        ],
        'curl_example' => "curl -sL \"https://grid402.online/api/v1/extract?url=https%3A%2F%2Fgrid402.online&max_chars=8000\" \\\n  -H \"X-Payment: demo\"",
        'python_example' => "from grid402 import Grid402Client\n\nclient = Grid402Client(session_pass=\"pass_g402_YOUR_TOKEN\")\nres = client.extract(\"https://grid402.online\", max_chars=8000)\nprint(res[\"title\"], res[\"word_count\"])",
        'n8n_example' => "MCP Server (Claude / Cursor / Windsurf):\nnpx -y grid402-mcp  (Tool: grid402_extract)\nStripe USD Starter Pass ($5 / 1,000 pages): https://grid402.online/pass?lang=en&tier=starter_usd",
        'traditional_cost' => '$19 to $83+/mo subscriptions',
        'grid_cost' => '$5.00 USD Stripe Pass (1,000 pages) or $0.0050/page x402 USDC',
        'features' => [
            'Ideal for public documentation, news articles, blogs, and server-rendered pages fed into RAG pipelines.',
            'Strips scripts, styles, and navigation chrome to save LLM context tokens.',
            'Zero monthly commitment: unused credits on the $5 Stripe Pass stay valid for 180 days.',
        ],
        'faq' => [
            [
                'q' => 'When should I choose Grid402 over Firecrawl?',
                'a' => 'Choose Grid402 when you want pay-per-page pricing ($0.005/page or $5 for 1,000 pages), strict SSRF protection, zero data retention, and native MCP/x402 agent support for public SSR pages, docs, and articles.',
            ],
            [
                'q' => 'When is Firecrawl or Browserless still a better fit?',
                'a' => 'If your target websites require full headless Chromium JavaScript execution, infinite scrolling, or whole-site recursive crawling, dedicated browser-based scrapers remain a better fit.',
            ],
            [
                'q' => 'Can I try it without buying credits first?',
                'a' => 'Yes. Use `X-Payment: demo` (3 free calls/day per IP) or install `npx -y grid402-mcp` for instant sandbox testing.',
            ],
        ],
    ],
    'alternativa-zerobounce-zero-pii' => [
        'type' => 'comparison',
        'path' => '/alternativa-zerobounce-zero-pii',
        'title' => 'Alternativa ao ZeroBounce com LGPD Zero-PII e Pix (RAM-Only) | Grid402',
        'description' => 'Compare a API de verificação de e-mail B2B Zero-PII do Grid402 (processamento 100% em RAM volátil, MX/SPF/DMARC, Pix R$ 12 = 400 checks) com validadores tradicionais em USD como ZeroBounce.',
        'badge' => 'Comparativo · Alternativa ZeroBounce · LGPD Zero-PII · RAM-Only',
        'h1' => 'Alternativa ao ZeroBounce Compatível com LGPD: Verificação de E-mail B2B Zero-PII',
        'lead' => 'Validadores tradicionais de e-mail exigem assinatura em dólar e mantêm histórico das listas enviadas em servidores externos. Conheça a arquitetura RAM-only Zero-PII do Grid402 (com ferramenta gratuita de 5 testes/dia e Pix a partir de R$ 12) e veja exatamente quando cada abordagem faz sentido.',
        'geo_summary' => 'Para equipes de engenharia, RevOps e compliance no Brasil que precisam bloquear cadastros descartáveis e auditar a entregabilidade de domínios B2B sem expor endereços de e-mail a brokers terceiros, o Grid402 oferece uma alternativa LGPD e GDPR Zero-PII ao ZeroBounce e NeverBounce. O endpoint POST /api/v1/email-verify executa validação sintática RFC 5322, consulta autoritativa de registros MX, políticas SPF e DMARC, detecção de domínios descartáveis e caixas funcionais (role-based) estritamente em memória RAM volátil, sem gravar o e-mail em disco, cache ou banco de dados, devolvendo apenas o hash irreversível SHA-256 e um score técnico de 0 a 100. Usuários podem testar até 5 e-mails por dia gratuitamente em /verificador-email-b2b ou escalar via API pagando R$ 12,00 no Pix (400 verificações) ou US$ 5,00 no Stripe (1.000 verificações).',
        'endpoint' => '/api/v1/email-verify',
        'price_usdc' => '0.0050 USDC',
        'credits' => '1 crédito (R$ 0,03 por verificação no Starter Pix R$ 12 ou US$ 5 = 1.000 no Stripe)',
        'primary_cta_href' => '/verificador-email-b2b',
        'primary_cta_label' => '✉️ Testar Grátis (5 e-mails/dia)',
        'secondary_cta_href' => '/pass?tier=starter&method=pix',
        'secondary_cta_label' => '⚡ Comprar 400 Verificações via Pix (R$ 12)',
        'comparison_headers' => ['Critério', 'Grid402 (Zero-PII RAM-Only)', 'Validadores Tradicionais (ZeroBounce / NeverBounce)', 'Validação Apenas Regex'],
        'comparison_rows' => [
            ['Privacidade (LGPD/GDPR)', '100% RAM-only; retorna apenas SHA-256, zero disco/log', 'Armazenam histórico de listas/painel na nuvem', 'Local, mas não verifica DNS'],
            ['Verificações Técnicas', 'RFC 5322 + MX + SPF + DMARC + Descartável + Role-based', 'Sintaxe + MX + SMTP ping + catch-all', 'Apenas formato da string'],
            ['Pagamento no Brasil', 'Pix BRL (R$ 12 = 400 checks) ou Stripe $5 (1.000 checks)', 'Cartão internacional em USD + IOF', 'Grátis'],
            ['Risco de Bloqueio SMTP', 'Zero (auditoria puramente DNS sem SMTP probe)', 'Depende de reputação de IPs SMTP', 'Zero'],
            ['Automação n8n / MCP', 'REST POST JSON + n8n + 45 tools MCP', 'REST API dedicada', 'Código manual'],
        ],
        'not_for' => [
            'Você precisa de handshake SMTP ativo (mailbox ping) para verificar se uma caixa individual específica (ex.: joao.silva@empresa.com) existe dentro de um servidor que aceita conexões SMTP — o Grid402 foca em auditoria técnica de domínio (MX/SPF/DMARC/descartável) sem disparar probes SMTP.',
            'Você precisa de limpeza visual em massa de centenas de milhares de leads de cold email com detecção de spam-traps proprietários.',
        ],
        'curl_example' => "curl -sL -X POST \"https://grid402.online/api/v1/email-verify\" \\\n  -H \"Content-Type: application/json\" \\\n  -H \"X-Payment: pass_g402_SEU_TOKEN\" \\\n  -d '{\"email\":\"contato@empresa.com.br\"}'",
        'python_example' => "import requests\n\nres = requests.post(\n    \"https://grid402.online/api/v1/email-verify\",\n    json={\"email\": \"contato@empresa.com.br\"},\n    headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\"},\n    timeout=10,\n).json()\nprint(res[\"verdict\"], res[\"deliverability_score\"], res[\"has_mx\"], res[\"disposable\"])",
        'n8n_example' => "Node: HTTP Request (POST)\nURL: https://grid402.online/api/v1/email-verify\nHeader: X-Payment = pass_g402_SEU_TOKEN\nBody JSON: {\"email\": \"{{ \$json.email }}\"}",
        'traditional_cost' => 'US$ 16 a US$ 65+/mês em dólar com retenção de listas',
        'grid_cost' => 'Grátis (5/dia em /verificador-email-b2b) · R$ 12 Pix (400 checks) · US$ 5 Stripe (1.000 checks)',
        'features' => [
            'Protege signups SaaS contra e-mails temporários (Mailinator, YOPmail, 10MinuteMail) e domínios sem MX configurado.',
            'E-mail com sintaxe inválida retorna HTTP 400 antes de cobrar qualquer crédito.',
            'Zero retenção em disco: ideal para empresas sob políticas estritas de DPO/LGPD.',
        ],
        'faq' => [
            [
                'q' => 'O Grid402 envia algum e-mail para o endereço verificado?',
                'a' => 'Não. A verificação analisa sintaxe RFC e registros DNS autoritativos (MX, SPF, DMARC) sem enviar mensagens nem realizar probes invasivos.',
            ],
            [
                'q' => 'Qual é o limite da ferramenta gratuita /verificador-email-b2b?',
                'a' => 'Você pode testar até 5 e-mails por dia gratuitamente sem cadastro. Para automatizar via API ou n8n, o Starter Pass Pix de R$ 12 libera 400 verificações.',
            ],
            [
                'q' => 'Por que o retorno traz email_hash_sha256 em vez do e-mail em texto claro?',
                'a' => 'Para reforçar Privacy by Design: mesmo em logs de automação ou auditorias, o endereço original não precisa ficar exposto em texto claro.',
            ],
        ],
    ],
];

if (!isset($pages[$slug])) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>404 | Grid402</title></head><body style="background:#060B19;color:#F8FAFC;font-family:sans-serif;text-align:center;padding:4rem;"><h1>404 - Página não encontrada</h1><p><a href="/" style="color:#00F0FF;">Voltar para Grid402</a></p></body></html>';
    exit;
}

$page = $pages[$slug];
$isEn = (($page['lang'] ?? 'pt-BR') === 'en');
$htmlLang = $isEn ? 'en' : 'pt-BR';
$rapidApiUrl = (string) ($page['rapidapi_url'] ?? 'https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities');

if (function_exists('grid402_record_page_visit')) {
    grid402_record_page_visit($page['path'], grid402_get_trusted_client_ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$isComparison = (($page['type'] ?? '') === 'comparison');
$stripeStarterUrl = '/pass?lang=en&tier=starter_usd';

$jsonLdOffer = $isEn
    ? [
        '@type' => 'Offer',
        'name' => 'Grid402 Stripe USD Starter Pass (1,000 credits) & x402 USDC',
        'price' => '5.00',
        'priceCurrency' => 'USD',
        'availability' => 'https://schema.org/InStock',
        'url' => $domain . $stripeStarterUrl,
    ]
    : [
        '@type' => 'Offer',
        'name' => ($slug === 'api-dossie-kyb')
            ? 'Grid402 Micro Session Pass (50 créditos / 5 Dossiês via Pix)'
            : 'Grid402 Starter Session Pass (400 créditos via Pix)',
        'price' => ($slug === 'api-dossie-kyb') ? '4.90' : '12.00',
        'priceCurrency' => 'BRL',
        'availability' => 'https://schema.org/InStock',
        'url' => $domain . (($slug === 'api-dossie-kyb') ? '/pass?tier=micro&method=pix' : '/pass?tier=starter&method=pix'),
    ];

$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'SoftwareApplication',
            'name' => $page['h1'],
            'applicationCategory' => 'DeveloperApplication',
            'operatingSystem' => 'Any (HTTP REST API)',
            'inLanguage' => $htmlLang,
            'url' => $domain . $page['path'],
            'description' => $page['description'],
            'offers' => $jsonLdOffer,
        ],
        [
            '@type' => 'FAQPage',
            'mainEntity' => array_map(static fn(array $item): array => [
                '@type' => 'Question',
                'name' => $item['q'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $item['a'],
                ],
            ], $page['faq']),
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($htmlLang, ENT_QUOTES, 'UTF-8'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page['title'], ENT_QUOTES, 'UTF-8'); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($page['description'], ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="canonical" href="<?php echo htmlspecialchars($domain . $page['path'], ENT_QUOTES, 'UTF-8'); ?>">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => (string) $page['title'],
    'description' => (string) $page['description'],
    'path' => (string) $page['path'],
    'card' => $isEn ? 'global' : 'dossie-kyb',
    'locale' => $isEn ? 'en_US' : 'pt_BR',
]); ?>
    <!-- Tipografia system font stack sem Google Fonts externo (LGPD/GDPR Privacy by Design) -->
    <script type="application/ld+json"><?php echo json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); ?></script>
    <?php
    $breadcrumbLd = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => $isEn ? 'Home' : 'Início',
                'item' => $domain . '/',
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => $isEn ? 'Catalog' : 'Catálogo',
                'item' => $domain . '/catalog',
            ],
            [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => (string) $page['h1'],
                'item' => $domain . $page['path'],
            ],
        ],
    ];
    ?>
    <script type="application/ld+json"><?php echo json_encode($breadcrumbLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); ?></script>
    <style>
        :root { --bg:#060B19; --surface:#0B132B; --border:#1E2C4F; --text:#F8FAFC; --muted:#94A3B8; --cyan:#00F0FF; --blue:#0052FF; --green:#10B981; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--bg); color:var(--text); font-family:'Inter',system-ui,sans-serif; line-height:1.65; }
        .wrap { max-width:980px; margin:0 auto; padding:2.2rem 1.25rem 4rem; }
        .badge { display:inline-block; background:rgba(0,240,255,.1); border:1px solid rgba(0,240,255,.35); color:var(--cyan); border-radius:999px; padding:.28rem .85rem; font-size:.8rem; font-weight:700; margin-bottom:.9rem; }
        h1 { font-family:'Space Grotesk',sans-serif; font-size:clamp(1.8rem,4vw,2.5rem); line-height:1.15; letter-spacing:-.03em; margin:0 0 .85rem; }
        h2 { font-family:'Space Grotesk',sans-serif; font-size:1.35rem; color:var(--cyan); margin:2.2rem 0 .8rem; }
        p { color:var(--muted); }
        .cta-row { display:flex; flex-wrap:wrap; gap:.75rem; margin:1.4rem 0 1.8rem; }
        .btn { display:inline-flex; align-items:center; justify-content:center; padding:.82rem 1.3rem; border-radius:9px; font-weight:800; text-decoration:none; font-size:.95rem; }
        .btn-pix { background:linear-gradient(135deg,#059669,#10B981); color:#04120D; }
        .btn-primary { background:linear-gradient(135deg,var(--blue),var(--cyan)); color:#041024; }
        .btn-outline { border:1px solid var(--border); color:var(--text); }
        .btn-outline:hover { border-color:var(--cyan); color:var(--cyan); }
        .card { background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:1.35rem; margin-bottom:1rem; }
        .code-grid { display:grid; grid-template-columns:1fr; gap:1rem; }
        pre { margin:.4rem 0 0; background:#050914; border:1px solid var(--border); border-radius:8px; padding:1rem; overflow-x:auto; color:#E2E8F0; font-family:'JetBrains Mono',monospace; font-size:.84rem; line-height:1.5; }
        table { width:100%; border-collapse:collapse; margin-top:.75rem; }
        th, td { text-align:left; padding:.75rem; border-bottom:1px solid var(--border); font-size:.93rem; }
        th { color:#CBD5E1; background:#111C38; }
        .ok { color:#34D399; font-weight:700; }
        ul.feat { padding-left:1.25rem; color:#CBD5E1; }
        ul.feat li { margin-bottom:.5rem; }
        .faq-item { border-bottom:1px solid var(--border); padding:.85rem 0; }
        .faq-item:last-child { border-bottom:0; }
        .faq-q { font-weight:700; color:#fff; margin-bottom:.3rem; }
        .crosslinks { margin-top:2.5rem; padding-top:1.25rem; border-top:1px solid var(--border); font-size:.9rem; }
        .crosslinks a { color:var(--cyan); text-decoration:none; margin-right:1.1rem; }
        .crosslinks a:hover { text-decoration:underline; }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/nav.php'; grid402_render_public_nav(['active' => $page['path'], 'domain' => $domain, 'show_lang' => false]); ?>

<main class="wrap">
    <span class="badge"><?php echo htmlspecialchars($page['badge'], ENT_QUOTES, 'UTF-8'); ?></span>
    <h1><?php echo htmlspecialchars($page['h1'], ENT_QUOTES, 'UTF-8'); ?></h1>
    <p style="font-size:1.05rem;max-width:800px;"><?php echo htmlspecialchars($page['lead'], ENT_QUOTES, 'UTF-8'); ?></p>

    <?php if ($slug === 'api-cnpj'): ?>
    <section class="card" aria-labelledby="cnpj-preview-title">
        <h2 id="cnpj-preview-title" style="margin-top:0">Confira um fornecedor antes de cadastrá-lo</h2>
        <p>Recebeu o CNPJ de um novo fornecedor? Confira a razão social e a situação cadastral antes de seguir com o cadastro.</p>
        <p><strong>Exemplo ilustrativo:</strong> Empresa Exemplo Ltda. · Situação cadastral: Ativa.</p>
        <form id="cnpj-landing-preview">
            <label for="cnpj-landing-input">CNPJ do fornecedor</label><br>
            <input id="cnpj-landing-input" type="text" inputmode="numeric" autocomplete="off"
                   maxlength="18" placeholder="00.000.000/0000-00"
                   aria-describedby="cnpj-preview-help" required style="max-width:100%;padding:.65rem;margin:.5rem .5rem .5rem 0">
            <button class="btn btn-primary" type="submit">Testar consulta sem pagar</button>
            <p id="cnpj-preview-help">A prévia não exige cadastro nem consome créditos. Sujeita ao limite gratuito.</p>
            <p id="cnpj-preview-status" role="status" aria-live="polite"></p>
            <div id="cnpj-preview-next" hidden>
                <a href="#api-cnpj-integracao">Ver como integrar a API</a> · <a href="/dossie-kyb">Gerar Dossiê 360</a>
            </div>
        </form>
    </section>
    <script>
    (() => {
        const form = document.getElementById('cnpj-landing-preview');
        const input = document.getElementById('cnpj-landing-input');
        const submit = form.querySelector('button[type="submit"]');
        const status = document.getElementById('cnpj-preview-status');
        const next = document.getElementById('cnpj-preview-next');
        const track = (event) => {
            try { window.grid402Track?.(event, { page: 'api-cnpj' }); } catch (_) {}
        };

        track('cnpj_landing_view');
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (submit.disabled) return;
            const cnpj = input.value.replace(/[./-]/g, '');
            next.hidden = true;
            if (!/^[0-9]{14}$/.test(cnpj)) {
                status.textContent = 'Informe os 14 dígitos do CNPJ.';
                return;
            }
            track('cnpj_preview_click');
            submit.disabled = true;
            status.textContent = 'Consultando a fonte cadastral…';
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 18000);
            try {
                const response = await fetch('/api/v1/tools/cnpj-preview', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ cnpj }),
                    credentials: 'omit',
                    cache: 'no-store',
                    signal: controller.signal
                });
                if (response.ok) {
                    const data = await response.json();
                    if (!data || typeof data.cnpj !== 'string' ||
                        data.cnpj.replace(/[./-]/g, '') !== cnpj) throw new Error('Unexpected preview response');
                    status.textContent = 'Razão social: ' + (data.razao_social || 'Não informada') +
                        ' · Situação cadastral: ' + (data.situacao_cadastral || 'Não informada');
                    next.hidden = false;
                    track('cnpj_preview_success');
                } else if (response.status === 400 || response.status === 422) {
                    status.textContent = 'O CNPJ não é válido. Confira os dígitos.';
                } else if (response.status === 404) {
                    status.textContent = 'CNPJ não encontrado na fonte cadastral.';
                } else if (response.status === 429) {
                    status.textContent = 'O limite gratuito foi atingido. Tente novamente mais tarde.';
                } else {
                    throw new Error('Preview unavailable');
                }
            } catch (_) {
                status.textContent = 'Consulta temporariamente indisponível. Tente novamente.';
            } finally {
                clearTimeout(timeout);
                submit.disabled = false;
            }
        });
    })();
    </script>
    <?php endif; ?>

    <div class="cta-row">
        <?php if ($isEn): ?>
        <a class="btn btn-pix" href="/pass?lang=en&amp;tier=starter_usd"<?php echo $isComparison ? ' data-g402-organic-event="organic_comparison_cta_click" data-g402-organic-context="' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '"' : ''; ?>>💳 Buy $5 USD Starter Pass (1,000 credits · Stripe)</a>
        <a class="btn btn-primary" href="<?php echo htmlspecialchars($rapidApiUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">RapidAPI Hub ($9.90/mo)</a>
        <a class="btn btn-outline" href="/catalog">Explore all 43 endpoints →</a>
        <?php else:
            $pHref = (string) ($page['primary_cta_href'] ?? '/pass?tier=starter&method=pix');
            $pLabel = (string) ($page['primary_cta_label'] ?? '⚡ Comprar 400 Créditos via Pix (R$ 12)');
            $sHref = (string) ($page['secondary_cta_href'] ?? '/dossie-kyb');
            $sLabel = (string) ($page['secondary_cta_label'] ?? '📄 Gerar Dossiê 360º KYB em PDF');
        ?>
        <a class="btn btn-pix" href="<?php echo htmlspecialchars($pHref, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $isComparison ? ' data-g402-organic-event="organic_comparison_cta_click" data-g402-organic-context="' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '"' : ''; ?>><?php echo htmlspecialchars($pLabel, ENT_QUOTES, 'UTF-8'); ?></a>
        <a class="btn btn-primary" href="<?php echo htmlspecialchars($sHref, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($sLabel, ENT_QUOTES, 'UTF-8'); ?></a>
        <a class="btn btn-outline" href="/catalog">Ver todos os 43 endpoints →</a>
        <?php endif; ?>
    </div>

    <?php if ($isComparison && !empty($page['geo_summary'])): ?>
    <section class="card geo-summary" aria-label="<?php echo $isEn ? 'Direct Summary' : 'Resumo Técnico Direto'; ?>" style="border-color:rgba(0,240,255,.35);">
        <h2 style="margin-top:0;font-size:1.15rem;"><?php echo $isEn ? 'Direct Answer: Why Developers Compare These Options' : 'Resumo Direto: Quando Escolher o Grid402'; ?></h2>
        <p style="margin-bottom:0;color:#E2E8F0;"><?php echo htmlspecialchars((string) $page['geo_summary'], ENT_QUOTES, 'UTF-8'); ?></p>
    </section>
    <?php elseif (!empty($page['geo_direct'])): ?>
    <section class="card geo-direct" aria-label="<?php echo $isEn ? 'Direct Summary' : 'Resposta Direta'; ?>" style="border-color:rgba(0,240,255,.35);">
        <h2 style="margin-top:0;font-size:1.15rem;"><?php echo $isEn ? 'Quick Answer' : 'Resumo Rápido'; ?></h2>
        <p style="margin-bottom:<?php echo !empty($page['contextual_links']) ? '.75rem' : '0'; ?>;color:#E2E8F0;"><?php echo htmlspecialchars((string) $page['geo_direct'], ENT_QUOTES, 'UTF-8'); ?></p>
        <?php if (!empty($page['contextual_links']) && is_array($page['contextual_links'])): ?>
        <p style="margin-bottom:0;font-size:.93rem;color:#CBD5E1;">
            <?php foreach ($page['contextual_links'] as $idx => $cl): ?>
                <?php if ($idx > 0 && ($cl['before'] ?? '') !== ''): ?> <?php endif; ?>
                <?php echo htmlspecialchars((string) ($cl['before'] ?? ''), ENT_QUOTES, 'UTF-8'); ?><a href="<?php echo htmlspecialchars((string) ($cl['href'] ?? '/catalog'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string) ($cl['anchor'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></a><?php echo htmlspecialchars((string) ($cl['after'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
            <?php endforeach; ?>
        </p>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <div class="card">
        <strong><?php echo $isEn ? 'Official Endpoint:' : 'Endpoint oficial:'; ?></strong> <code>GET https://grid402.online<?php echo htmlspecialchars($page['endpoint'], ENT_QUOTES, 'UTF-8'); ?></code><br>
        <strong><?php echo $isEn ? 'Pricing:' : 'Tarifa:'; ?></strong> <span class="ok"><?php echo htmlspecialchars($page['price_usdc'], ENT_QUOTES, 'UTF-8'); ?></span> · <?php echo htmlspecialchars($page['credits'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo $isEn ? 'Free Sandbox:' : 'Sandbox grátis:'; ?> <code>X-Payment: demo</code> (<?php echo $isEn ? '3 req/day per IP' : '3 req/dia por IP'; ?>).
    </div>

    <h2<?php if ($slug === 'api-cnpj'): ?> id="api-cnpj-integracao"<?php endif; ?>><?php echo $isEn ? 'Ready-to-Run Examples: cURL, Python & MCP / RapidAPI' : 'Exemplos prontos: cURL, Python e n8n'; ?></h2>
    <div class="code-grid">
        <div class="card">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;">
                <strong>1. Terminal (cURL)</strong>
                <button type="button" class="copy-snippet-btn" data-snippet-lang="curl" style="background:transparent;border:1px solid var(--border);color:var(--cyan);border-radius:6px;padding:.2rem .55rem;font-size:.75rem;font-weight:700;cursor:pointer;"><?php echo $isEn ? 'Copy' : 'Copiar'; ?></button>
            </div>
            <pre><?php echo htmlspecialchars($page['curl_example'], ENT_QUOTES, 'UTF-8'); ?></pre>
        </div>
        <div class="card">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;">
                <strong>2. Python</strong>
                <button type="button" class="copy-snippet-btn" data-snippet-lang="python" style="background:transparent;border:1px solid var(--border);color:var(--cyan);border-radius:6px;padding:.2rem .55rem;font-size:.75rem;font-weight:700;cursor:pointer;"><?php echo $isEn ? 'Copy' : 'Copiar'; ?></button>
            </div>
            <pre><?php echo htmlspecialchars($page['python_example'], ENT_QUOTES, 'UTF-8'); ?></pre>
        </div>
        <div class="card">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;">
                <strong>3. <?php echo $isEn ? 'MCP Server / RapidAPI Hub' : 'Automação n8n / Make / Zapier'; ?></strong>
                <button type="button" class="copy-snippet-btn" data-snippet-lang="n8n" style="background:transparent;border:1px solid var(--border);color:var(--cyan);border-radius:6px;padding:.2rem .55rem;font-size:.75rem;font-weight:700;cursor:pointer;"><?php echo $isEn ? 'Copy' : 'Copiar'; ?></button>
            </div>
            <pre><?php echo htmlspecialchars($page['n8n_example'], ENT_QUOTES, 'UTF-8'); ?></pre>
        </div>
    </div>

    <h2><?php echo $isEn ? 'Cost & Architecture Comparison' : 'Comparativo Objetivo: Alternativas vs. Grid402'; ?></h2>
    <div class="card" style="overflow-x:auto;">
        <?php if ($isComparison && !empty($page['comparison_headers']) && !empty($page['comparison_rows'])): ?>
        <table>
            <thead>
                <tr>
                    <?php foreach ($page['comparison_headers'] as $hdr): ?>
                    <th><?php echo htmlspecialchars((string) $hdr, ENT_QUOTES, 'UTF-8'); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($page['comparison_rows'] as $row): ?>
                <tr>
                    <?php foreach ($row as $idx => $cell): ?>
                    <td<?php echo $idx === 1 ? ' class="ok"' : ''; ?>><?php echo $idx === 0 ? '<strong>' . htmlspecialchars((string) $cell, ENT_QUOTES, 'UTF-8') . '</strong>' : htmlspecialchars((string) $cell, ENT_QUOTES, 'UTF-8'); ?></td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th><?php echo $isEn ? 'Criteria' : 'Critério'; ?></th>
                    <th><?php echo $isEn ? 'Traditional Vendors' : 'Fornecedores Tradicionais'; ?></th>
                    <th><?php echo $isEn ? 'Grid402 (Stripe $5 / x402 USDC / RapidAPI)' : 'Grid402 (Pix / x402)'; ?></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong><?php echo $isEn ? 'Entry Cost' : 'Custo de entrada'; ?></strong></td>
                    <td><?php echo htmlspecialchars($page['traditional_cost'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="ok"><?php echo htmlspecialchars($page['grid_cost'], ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
                <tr>
                    <td><strong><?php echo $isEn ? 'Minimum Commitment' : 'Mensalidade / Fidelidade'; ?></strong></td>
                    <td><?php echo $isEn ? 'Annual contract & fixed monthly minimums' : 'Contrato anual com franquia fixa'; ?></td>
                    <td class="ok"><?php echo $isEn ? '$0 minimum ($5 Stripe Pass, Pay-per-call USDC, or RapidAPI)' : 'R$ 0,00 (Zero mensalidade, pague só o que usar)'; ?></td>
                </tr>
                <tr>
                    <td><strong><?php echo $isEn ? 'Activation Time' : 'Ativação'; ?></strong></td>
                    <td><?php echo $isEn ? '2 to 5 business days sales review' : 'Análise comercial de 2 a 5 dias úteis'; ?></td>
                    <td class="ok"><?php echo $isEn ? 'Instant (Stripe USD, x402 USDC, RapidAPI, or npx -y grid402-mcp)' : 'Imediata via Pix (token pass_g402_... na hora)'; ?></td>
                </tr>
                <tr>
                    <td><strong><?php echo $isEn ? 'Audit & Privacy' : 'Auditoria e Privacidade'; ?></strong></td>
                    <td><?php echo $isEn ? 'Unsigned JSON with server-side PII logging' : 'JSON simples sem prova criptográfica'; ?></td>
                    <td class="ok"><?php echo $isEn ? 'ECDSA secp256k1 _oracle_proof + Zero-PII (GDPR Recital 14)' : 'Assinatura ECDSA secp256k1 + Zero-PII (LGPD Art. 1º)'; ?></td>
                </tr>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <?php if ($isComparison && !empty($page['not_for'])): ?>
    <h2><?php echo $isEn ? 'Honest Trade-Offs: When Grid402 Is NOT the Best Fit' : 'Transparência Técnica: Quando o Grid402 NÃO é a Melhor Escolha'; ?></h2>
    <div class="card" style="border-color:rgba(245,158,11,.38);">
        <ul class="feat">
            <?php foreach ($page['not_for'] as $limitItem): ?>
            <li><?php echo htmlspecialchars((string) $limitItem, ENT_QUOTES, 'UTF-8'); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <h2><?php echo $isEn ? 'Technical Highlights' : 'Diferenciais Técnicos'; ?></h2>
    <div class="card">
        <ul class="feat">
            <?php foreach ($page['features'] as $feat): ?>
            <li><?php echo htmlspecialchars($feat, ENT_QUOTES, 'UTF-8'); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

    <h2><?php echo $isEn ? 'Frequently Asked Questions (FAQ)' : 'Perguntas Frequentes (FAQ)'; ?></h2>
    <div class="card">
        <?php foreach ($page['faq'] as $faq): ?>
        <div class="faq-item">
            <div class="faq-q"><?php echo htmlspecialchars($faq['q'], ENT_QUOTES, 'UTF-8'); ?></div>
            <div style="color:var(--muted);font-size:.94rem;"><?php echo htmlspecialchars($faq['a'], ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card" style="text-align:center;border-color:rgba(16,185,129,.45);">
        <?php if ($isEn): ?>
        <h2 style="margin-top:0;">Start in 30 Seconds — $5 USD Stripe Pass or Multi-Chain USDC</h2>
        <p style="margin-bottom:1rem;">Grab a prepaid $5.00 USD Stripe Starter Pass (1,000 credits, no crypto wallet required), subscribe on RapidAPI Hub ($9.90/mo), or pay per call in USDC with <code>npx -y grid402-mcp</code>.</p>
        <div class="cta-row" style="justify-content:center;margin-bottom:0;">
            <a class="btn btn-pix" href="/pass?lang=en&amp;tier=starter_usd">💳 Buy $5 USD Starter Pass (Stripe)</a>
            <a class="btn btn-primary" href="<?php echo htmlspecialchars($rapidApiUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">Open on RapidAPI Hub ($9.90/mo)</a>
        </div>
        <?php else: ?>
        <h2 style="margin-top:0;">Comece em menos de 30 segundos sem criar conta</h2>
        <p style="margin-bottom:1rem;">Gere seu Starter Pass via Pix por R$ 12 (400 créditos) e use em todos os 43 endpoints da plataforma, no Lote CSV ou no Gerador de Dossiê KYB em PDF.</p>
        <div class="cta-row" style="justify-content:center;margin-bottom:0;">
            <a class="btn btn-pix" href="/pass?tier=starter&amp;method=pix">⚡ Gerar Pix R$ 12 Agora</a>
            <a class="btn btn-primary" href="/dossie-kyb">📄 Abrir Gerador de Dossiê KYB</a>
        </div>
        <?php endif; ?>
    </div>

<?php require_once __DIR__ . '/includes/organic_growth_banner.php'; grid402_render_organic_growth_banner([
    'lang' => $htmlLang,
    'context' => 'seo_' . $slug,
]); ?>

    <nav class="crosslinks" aria-label="<?php echo $isEn ? 'Related pages' : 'Páginas relacionadas'; ?>">
        <?php if ($isEn): ?>
        <strong>Explore more:</strong>
        <a href="/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp">x402 and MCP Guide</a>
        <a href="/url-to-markdown-api">URL-to-Markdown API</a>
        <a href="/global-kyb-api">Global KYB API</a>
        <a href="/zero-pii-email-verification-api">Zero-PII Email API</a>
        <a href="/alternativa-firecrawl-url-markdown">Firecrawl Alternative</a>
        <a href="/api-cnpj">Brazil CNPJ API</a>
        <a href="/api-sancoes-cgu">Brazil Sanctions API</a>
        <a href="/api-dias-uteis-anbima">ANBIMA Workdays API</a>
        <a href="/catalog">Catalog (43 APIs)</a>
        <a href="/pass?lang=en&amp;tier=starter_usd">Session Pass ($5 USD)</a>
        <?php else: ?>
        <strong>Explore também:</strong>
        <a href="/guias">Guias Técnicos</a>
        <a href="/api-dossie-kyb">API Dossiê KYB</a>
        <a href="/api-lote-cnpj">API Lote CNPJ</a>
        <a href="/api-n8n-cnpj">API n8n CNPJ</a>
        <a href="/alternativa-api-cnpj-sem-mensalidade">Alternativa CNPJ</a>
        <a href="/alternativa-zerobounce-zero-pii">Alternativa ZeroBounce</a>
        <a href="/calculadora-dias-uteis-anbima">Calculadora ANBIMA</a>
        <a href="/verificador-email-b2b">Verificador de E-mail</a>
        <a href="/dossie-kyb">Dossiê 360º KYB</a>
        <a href="/api-cnpj">API CNPJ</a>
        <a href="/api-sancoes-cgu">API Sanções CGU</a>
        <a href="/api-dias-uteis-anbima">API ANBIMA</a>
        <a href="/catalog">Catálogo (43 APIs)</a>
        <a href="/pass">Session Pass</a>
        <?php endif; ?>
    </nav>
</main>
<script>
(function(){
    var slug = <?php echo json_encode($slug, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    var copiedLabel = <?php echo json_encode($isEn ? 'Copied!' : 'Copiado!', JSON_UNESCAPED_UNICODE); ?>;
    document.querySelectorAll('.copy-snippet-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            var card = btn.closest('.card');
            var pre = card ? card.querySelector('pre') : null;
            if (!pre) return;
            var txt = pre.textContent || '';
            var lang = btn.getAttribute('data-snippet-lang') || 'code';
            var done = function(){
                var prev = btn.textContent;
                btn.textContent = copiedLabel;
                setTimeout(function(){ btn.textContent = prev; }, 1600);
                try {
                    if (window.grid402Track) {
                        window.grid402Track('api_docs_snippet_copied', { page: slug, snippet_lang: lang });
                    }
                } catch (_) {}
            };
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                navigator.clipboard.writeText(txt).then(done).catch(function(){});
            }
        });
    });
})();
</script>
</body>
</html>
