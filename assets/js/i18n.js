/**
 * Grid402 // Modulo de Internacionalizacao (i18n) Client-Side
 * Suporte a Portugues do Brasil (PT-BR) e Ingles (EN)
 * Regra: Todos os '&' em textos foram substituidos por 'e' (ou 'and' em ingles)
 */

const GRID402_I18N = {
    pt: {
        // Navegacao e Header
        'nav.home': 'Início',
        'nav.catalog': 'Catálogo',
        'nav.dossier': 'Dossiê KYB',
        'nav.pass': 'Session Pass',
        'nav.trust': 'Trust',
        'nav.services': 'Serviços',
        'nav.topup': 'Abastecer Saldo',
        'nav.savings': 'Economia 98%',
        'nav.playground': 'Playground',
        'nav.console': 'Console',
        'nav.agents': 'Agentes IA',
        'nav.about': 'Sobre',
        'nav.contact': 'Contato',
        'nav.terms': 'Termos',
        'nav.privacy': 'Privacidade',
        'nav.cookies': 'Cookies',
        'nav.dpa': 'DPA',
        'legal.clickwrap.label': 'Li e concordo com os <a href="/terms" target="_blank" rel="noopener" style="color:#00F0FF;">Termos de Uso</a>, <a href="/privacy" target="_blank" rel="noopener" style="color:#00F0FF;">Política de Privacidade</a> e <a href="/cookies" target="_blank" rel="noopener" style="color:#00F0FF;">Política de Cookies</a>. Para consumidores no Brasil, aplica-se o direito de arrependimento em 7 dias corridos (CDC Art. 49) para saldo não utilizado; para consumidores na União Europeia, solicito e consinto com a execução digital imediata ciente da perda do direito de desistência após o consumo dos créditos (Diretiva 2011/83/UE Art. 16(m)).',
        'badge.live': 'Base · Polygon · Arbitrum · Solana • {count}/{total} Serviços Operantes',

        // Hero
        'hero.tag': 'Hub Global de Micro-Serviços e Oráculo M2M para Agentes de IA',
        'hero.title': 'Dados públicos e verificação para agentes de IA e humanos',
        'hero.desc': '43 APIs verificadas para KYB, CNPJ, SEC EDGAR, sanções globais (OFAC/ONU/UE/UK/AU), séries financeiras e utilitários de rede. Feito para agentes MCP autônomos, pipelines HTTP x402 sem gás e consultas humanas sem cadastro ou API key.',
        'hero.btn.stripe': '💳 Stripe USD $5 (1.000 créditos)',
        'hero.btn.pix': '⚡ Pix R$ 12 (400 créditos)',
        'hero.btn.dossier': '📄 Gerar Dossiê KYB',
        'hero.btn.topup': '💎 Abastecer Saldo Web3 (Base)',
        'hero.btn.agents': '🤖 Central de Agentes IA',
        'hero.btn.playground': '⚡ Testar Sandbox (3/dia)',
        'hero.btn.catalog': 'Preços e 43 Endpoints →',
        'hero.subnote': 'Sem cartão, sem API key, sem cadastro. Sandbox: <strong>3 consultas por dia por IP</strong>. Produção: x402 gasless (Base, Polygon, Arbitrum e Solana), Stripe (Cartão USD) ou Pix (a partir de R$ 4,90).',
        'tracks.agents.title': 'Agentes de IA e clientes MCP',
        'tracks.agents.desc': 'Conecte Claude Desktop, Cursor ou LangChain via 45 ferramentas MCP tipadas e manifestos legíveis por máquina.',
        'tracks.agents.link': 'Abrir Hub de Agentes de IA →',
        'tracks.m2m.title': 'Pipelines M2M via HTTP x402',
        'tracks.m2m.desc': 'Liquide por chamada com cabeçalhos x402 sem gás, idempotência segura de 300s e provas secp256k1.',
        'tracks.m2m.link': 'Inspecionar 43 endpoints →',
        'tracks.humans.title': 'Humanos e times de compliance',
        'tracks.humans.desc': 'Gere relatórios KYB 360°, valide fornecedores por CNPJ ou teste respostas reais direto no navegador.',
        'tracks.humans.link': 'Gerar Dossiê KYB 360° →',
        'services.heading.title': 'Catálogo de APIs ao vivo',
        'services.heading.desc': 'Principais rotas de KYB, sanções, registros SEC, dados macro e utilitários de rede.',
        'hero.btn.console': 'Console e SDKs',
        'hero.btn.llms': 'Documentação llms.txt',
        'hero.btn.status': 'Resumo Gratuito (JSON)',

        // Topup Tiers Web3
        'topup.tag': '⚡ Liquidação Instantânea em Lote Multi-Chain (USDC)',
        'topup.title': 'Abasteça seu Saldo Web3 em 1 Clique (Session Passes)',
        'topup.desc': 'Pague uma única vez em USDC (Base, Arbitrum, Polygon, Optimism, Ethereum ou Solana) e receba na hora um token pass_g402_... com saldo de milhares de requisições de alta velocidade (<15ms) sem assinar transações a cada GET.',
        'topup.how_to_read': '<strong>Como ler o saldo:</strong> 1 crédito custa <strong>0.0050 USDC</strong> no serviço padrão; rotas de 0.0100 USDC (CNPJ, LEI, Sanções, Simples) consomem 2 créditos, 0.0150 USDC consomem 3 créditos, 0.0200 USDC (OFAC) consomem 4 créditos, 0.0250 USDC (KYB Audit) consomem 5 créditos, 0.0300 USDC consomem 6 créditos e 0.0500 USDC (Dossiê 360º) consomem 10 créditos.',
        'topup.network_bar': '<strong>Rede:</strong> Base Mainnet (8453) • <strong>Moeda:</strong> USDC • <strong>Contrato:</strong> <a href="https://basescan.org/token/0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913" target="_blank" rel="noopener noreferrer" style="color: #00F0FF; font-family: var(--font-mono); text-decoration: none;">0x8335...2913</a>',
        'topup.starter.tag': 'Starter Pass',
        'topup.starter.desc': 'Ideal para desenvolvedores individuais, testes rápidos e bots pontuais.',
        'topup.starter.pix_label': 'ou R$ 12,00 via Pix / Cartão',
        'topup.starter.b1': '✓ <strong>400 créditos</strong> incluídos (1 crédito = 0.0050 USDC)',
        'topup.starter.b2': '✓ Validade de <strong>180 dias</strong>',
        'topup.starter.b3': '✓ Latência ultrarrápida (&lt;15ms)',
        'topup.starter.b4': '✓ Assinatura HMAC + Spend Controls',
        'topup.starter.btn': 'Comprar Starter (2 USDC)',
        'topup.starter.pix_btn': 'Pagar em R$ 12 (Pix / Cartão)',
        'topup.pro.badge': 'Mais Escolhido · +20% Bônus',
        'topup.pro.tag': 'Pro / Agent Pass',
        'topup.pro.desc': 'Para agentes autônomos de IA e esteiras de automação contínua.',
        'topup.pro.pix_label': 'ou R$ 29,00 via Pix / Cartão',
        'topup.pro.b1': '✓ <strong>1.200 créditos</strong> (1.000 base + 200 bônus; 16,7% desc.)',
        'topup.pro.b2': '✓ Validade de <strong>180 dias</strong>',
        'topup.pro.b3': '✓ Compatível com Claude MCP e AgentKit',
        'topup.pro.b4': '✓ Zero espera de bloco por chamada',
        'topup.pro.btn': 'Comprar Pro (5 USDC)',
        'topup.pro.pix_btn': 'Pagar em R$ 29 (Pix / Cartão)',
        'topup.fleet.badge': '+2.000 Bônus (+50%)',
        'topup.fleet.tag': 'Fleet / Enterprise',
        'topup.fleet.desc': 'Frotas de agentes autônomos, sistemas ERP corporativos e alta demanda.',
        'topup.fleet.pix_label': 'ou R$ 115,00 via Pix / Cartão',
        'topup.fleet.b1': '✓ <strong>6.000 créditos</strong> (4.000 base + 2.000 bônus; 1 crédito = 0.0050 USDC)',
        'topup.fleet.b2': '✓ Validade de <strong>365 dias</strong>',
        'topup.fleet.b3': '✓ Custo efetivo: 0.0033 USDC / crédito',
        'topup.fleet.b4': '✓ Prioridade máxima no cache atômico',
        'topup.fleet.btn': 'Comprar Fleet (20 USDC)',
        'topup.fleet.pix_btn': 'Pagar em R$ 115 (Pix / Cartão)',
        'topup.status.title': 'Aguardando confirmação na carteira...',
        'topup.status.msg': 'Aprove a transferência de USDC na rede Base Mainnet para emitir seu Session Pass instantaneamente.',
        'topup.success.title': 'Session Pass Emitido e Ativo!',
        'topup.success.sub': 'Copie seu token abaixo e envie no cabeçalho <code style="color: #00F0FF;">X-Payment</code> em qualquer requisição:',
        'topup.success.credits': 'Saldo de Créditos',
        'topup.success.tier': 'Plano (Tier)',
        'topup.success.expires': 'Validade',
        'topup.success.token_label': 'Seu Token (X-Payment):',
        'topup.success.copy_btn': '📋 Copiar Token',
        'topup.success.how_label': 'Como usar no cURL, Python, Node ou MCP:',
        'topup.manual.title': '📱 Pagamento Direto ou Mobile (Qualquer Carteira)',
        'topup.manual.badge': 'Sem Extensão Necessária',
        'topup.manual.desc': 'Prefere enviar pelo celular, hardware wallet ou outra aba? Transfira <strong>2, 5 ou 20 USDC</strong> na rede <strong>Base Mainnet</strong> para o endereço oficial do Oráculo abaixo e cole o Hash da transação (<code>0x...</code>) para ativar seu passe na hora:',
        'topup.manual.addr_label': '1. Endereço da Oracle (Rede Base):',
        'topup.manual.copy_addr': '📋 Copiar Endereço',
        'topup.manual.tx_label': '2. Hash da Transação (TxHash na Base):',
        'topup.manual.tx_placeholder': '0x... (Cole o hash da transferência de USDC)',
        'topup.manual.activate_btn': '⚡ Validar e Ativar Passe',
        'topup.footer.console_btn': '💻 Ver Console e Documentação Técnica',

        // Cards dos 43 Servicos Publicos
        'svc.forex.name': 'Câmbio e Moedas',
        'svc.forex.category': 'Mercado',
        'svc.forex.desc': 'Cotações em tempo real de USD, EUR, GBP para BRL com variação diária',
        'svc.crypto.name': 'Cripto Tickers',
        'svc.crypto.category': 'Mercado',
        'svc.crypto.desc': 'Preços de mercado de BTC, ETH, SOL, USDC e BASE em USD e BRL',
        'svc.dns.name': 'DNS Records Lookup',
        'svc.dns.category': 'Rede',
        'svc.dns.desc': 'Resolução autoritativa de registros A, AAAA, MX, TXT, NS e CNAME',
        'svc.ssl.name': 'Inspetor TLS/SSL',
        'svc.ssl.category': 'Rede',
        'svc.ssl.desc': 'Inspeção de cadeia X.509, emissor, SANs e dias até expiração na porta 443',
        'svc.asn.name': 'ASN e IP Info',
        'svc.asn.category': 'Rede',
        'svc.asn.desc': 'Metadados de roteamento BGP, número de ASN, bloco IP e país',
        'svc.domain-audit.name': 'Auditoria de Domínio (DNS + SSL + ASN)',
        'svc.domain-audit.category': 'Rede',
        'svc.domain-audit.desc': 'Auditoria completa de domínio em 1 chamada: registros DNS, certificado TLS/SSL e roteamento ASN/BGP',
        'svc.kyb-audit.name': 'Auditoria KYB e Compliance (CNPJ + OFAC + LEI)',
        'svc.kyb-audit.category': 'Compliance',
        'svc.kyb-audit.desc': 'Auditoria completa de entidade em 1 chamada: dados cadastrais CNPJ, triagem em 4 blocos de sanções (OFAC/ONU/UE/UK) e registro LEI',
        'svc.dossier.name': 'Dossiê 360º KYB + Veredito IA',
        'svc.dossier.category': 'Compliance Premium',
        'svc.dossier.desc': 'Dossiê corporativo premium em 1 chamada: Receita Federal + Simples/MEI + Sanções CGU CEIS/CNEP + Veredito IA (APPROVED/FLAGGED/REJECTED)',
        'svc.market-snapshot.name': 'Snapshot de Mercado (Forex + Cripto + Indicadores)',
        'svc.market-snapshot.category': 'Financeiro',
        'svc.market-snapshot.desc': 'Snapshot consolidado de mercado em 1 chamada: câmbio Forex, criptoativos e indicadores econômicos',
        'svc.cep.name': 'CEP e IBGE',
        'svc.cep.category': 'Dados Abertos',
        'svc.cep.desc': 'Resolução de logradouro, bairro, município, UF e código IBGE oficial',
        'svc.cnpj.name': 'Consulta Cadastral CNPJ',
        'svc.cnpj.category': 'Corporativo',
        'svc.cnpj.desc': 'Situação cadastral, razão social, CNAE, data de abertura e endereço da PJ',
        'svc.indicators.name': 'Indicadores Econômicos',
        'svc.indicators.category': 'Mercado',
        'svc.indicators.desc': 'Taxas oficiais Selic (meta e diária), CDI anual e diário, IPCA acumulado 12m e mensal (BCB e IBGE)',
        'svc.holidays.name': 'Feriados e Calendário Bancário',
        'svc.holidays.category': 'Dados Abertos',
        'svc.holidays.desc': 'Feriados nacionais oficiais e dias sem expediente bancário (ANBIMA e Febraban) com cálculo determinístico',
        'svc.workdays.name': 'Calculadora de Dias Úteis ANBIMA',
        'svc.workdays.category': 'Financeiro',
        'svc.workdays.desc': 'Cálculo de dias úteis bancários (contagem entre datas, projeção de prazos e checagem pontual) no padrão ANBIMA',
        'svc.sanctions.name': 'Sanções e Inidoneidade (CEIS/CNEP)',
        'svc.sanctions.category': 'Compliance',
        'svc.sanctions.desc': 'Consulta cadastros oficiais da CGU (CEIS e CNEP) sobre punições e impedimentos de contratar',
        'svc.simples.name': 'Simples Nacional e MEI',
        'svc.simples.category': 'Fiscal',
        'svc.simples.desc': 'Consulta oficial de enquadramento tributário no Simples Nacional e SIMEI na Receita Federal',
        'svc.compliance.name': 'Compliance Score 360',
        'svc.compliance.category': 'Compliance',
        'svc.compliance.desc': 'Score unificado de risco cadastral (0 a 100) cruzando Receita Federal, CGU e histórico societário',
        'svc.verify.name': 'Verificador Criptográfico',
        'svc.verify.category': 'Segurança',
        'svc.verify.desc': 'Validação matemática local e instantânea de assinatura ECDSA secp256k1 e prova de oráculo (_oracle_proof)',
        'svc.lei.name': 'Identidade Corporativa Global (LEI)',
        'svc.lei.category': 'Global (CC0)',
        'svc.lei.desc': 'Consulta oficial de empresas em 200+ jurisdições via GLEIF LEI (ISO 17442, licença CC0 1.0 Universal)',
        'svc.abn.name': 'Registro Corporativo Austrália (ASIC ABN/ACN)',
        'svc.abn.category': 'Compliance Global',
        'svc.abn.desc': 'Verificação corporativa australiana (ABN/ACN) no ASIC Company Dataset oficial (data.gov.au, CC BY 3.0 AU; GST previsto para v2)',
        'svc.ofac.name': 'Sanções Globais (5 Blocos) e AML Web3',
        'svc.ofac.category': 'Global Compliance',
        'svc.ofac.desc': 'Triagem oficial em 5 blocos (US OFAC SDN, ONU, UE FSFi, UK OFSI e Austrália DFAT entidades) para carteiras EVM/Solana/BTC/Tron e entidades + AML Base Mainnet',
        'svc.notarize.name': 'Carimbo do Tempo e Notarização M2M',
        'svc.notarize.category': 'Criptografia',
        'svc.notarize.desc': 'Emite certificado de existência e timestamp UTC assinado com ECDSA secp256k1 para contratos, logs e outputs de agentes',
        'svc.global-markets.name': 'Bolsas Mundiais e 30+ Moedas (ECB)',
        'svc.global-markets.category': 'Mercado Global',
        'svc.global-markets.desc': 'Calendário de liquidação de bolsas (US NYSE/Fed, EU TARGET2, UK LSE, BR B3) + 30+ moedas oficiais do Banco Central Europeu',
        'svc.extract.name': 'Extrator Web para Markdown (LLM/RAG)',
        'svc.extract.category': 'IA / Web',
        'svc.extract.desc': 'Extração 100% transiente (zero cache em disco) com proteção SSRF e respeito a robots.txt/noai/paywalls, devolvendo Markdown limpo para LLMs',
        'svc.email-verify.name': 'Auditoria de E-mail B2B (MX/SPF/DMARC)',
        'svc.email-verify.category': 'Rede / B2B',
        'svc.email-verify.desc': 'Validação Zero-PII de entregabilidade: sintaxe RFC, DNS MX, SPF, DMARC, domínios descartáveis e score 0–100',
        'svc.token-safety.name': 'Segurança de Tokens Multi-Chain',
        'svc.token-safety.category': 'Web3 / DeFi',
        'svc.token-safety.desc': 'Auditoria GoPlus + DexScreener (Base, Ethereum, Polygon, Arbitrum, Solana): score 0–100, honeypot, taxas e liquidez',
        'svc.prediction-markets.name': 'Mercados de Previsão (Polymarket + Kalshi)',
        'svc.prediction-markets.category': 'Inteligência / Odds',
        'svc.prediction-markets.desc': 'Probabilidades normalizadas (0–100%), volume 24h e liquidez agregados via feeds públicos sem API key',
        'svc.batch.name': 'Orquestrador Multi-Serviço (POST Batch)',
        'svc.batch.category': 'Orquestração M2M',
        'svc.batch.desc': 'Execute 1 a 5 chamadas pagas em um único POST com soma exata de tarifas e estorno automático por item falho',
        'svc.sec-company.name': 'SEC EDGAR Corporativo e Filings',
        'svc.sec-company.category': 'Dados Financeiros',
        'svc.sec-company.desc': 'Perfil corporativo SEC EDGAR (CIK, SIC, exchanges), filings 10-K/10-Q/8-K filtrados e fatos XBRL opcionais protegidos por teto de 8 MB',
        'svc.vuln-audit.name': 'Auditoria de Vulnerabilidades (OSV + CISA KEV)',
        'svc.vuln-audit.category': 'Segurança',
        'svc.vuln-audit.desc': 'Auditoria determinística por pacote (npm, PyPI, Go, Maven, Packagist, crates.io) ou CVE/GHSA cruzando OSV.dev e CISA KEV',
        'svc.chain-telemetry.name': 'Telemetria Multi-Chain (RPC + DeFiLlama)',
        'svc.chain-telemetry.category': 'Web3 / DeFi',
        'svc.chain-telemetry.desc': 'Altura de bloco/slot, gás/priority fees, latência RPC e TVL DeFiLlama em Base, Ethereum, Polygon, Arbitrum e Solana',
        'svc.pass.name': 'x402 Prepaid Session Pass',
        'svc.pass.category': 'Alta Frequência',
        'svc.pass.desc': 'Compre 400 a 6.000 créditos pré-pagos (1 crédito = 0.0050 USDC) em 1 transação USDC na Base e execute chamadas em <15ms sem aguardar blocos',

        // ROI Comparador (Benchmarks Publicos Verificaveis - Nov/2026)
        'roi.tag': 'Benchmarks Verificáveis · Compliance e KYB 360º',
        'roi.title': 'Por que pagar franquia de R$ 100+/mês em compliance se o Dossiê 360º custa R$ 0,19 a R$ 0,30?',
        'roi.desc': 'Compare tabelas públicas verificáveis para KYB completo (CNPJ + Simples + CGU/Sanções) com o modelo sem franquia do Grid402 via Pix Session Pass ou protocolo x402.',
        'roi.table.title': 'Comparativo Verificável de Compliance e KYB 360º',
        'roi.table.th.criteria': 'Critério',
        'roi.table.th.trad': 'Tabelas Públicas de Entrada*',
        'roi.table.th.grid': 'Grid402 (Pass / x402)',
        'roi.table.cnpj': 'Dossiê 360º (3+ Fontes)',
        'roi.table.cnpj.trad': 'R$ 0,52 a R$ 0,66+ (3 consultas separadas)',
        'roi.table.cnpj.grid': 'R$ 0,19 a R$ 0,30 (Dossiê 360º completo)',
        'roi.table.monthly': 'Franquia / Entrada Mínima',
        'roi.table.monthly.trad': 'R$ 100/mês (Infosimples) · € 50 OpenSanctions',
        'roi.table.monthly.grid': 'R$ 0,00 franquia (Pix a partir de R$ 12)',
        'roi.table.contract': 'Falhas e Retentativas',
        'roi.table.contract.trad': 'Varia por provedor / controle manual',
        'roi.table.contract.grid': 'Erro não cobra (estorno auto) + Idempotency 300s',
        'roi.table.auth': 'Integração e Fontes',
        'roi.table.auth.trad': '3–4 APIs separadas + cadastro prévio',
        'roi.table.auth.grid': '1 chamada unificada (Pix Pass, x402 ou MCP)',
        'roi.table.math': 'Auditabilidade e Prova',
        'roi.table.math.trad': 'JSON bruto sem assinatura',
        'roi.table.math.grid': 'Assinatura ECDSA secp256k1 + Zero-PII (LGPD)',
        'roi.table.disclaimer': '* Referências públicas verificadas (Nov/2026): Infosimples (franquia mínima R$ 100/mês; 3 fontes × R$ 0,22 = R$ 0,66/dossiê), Direct Data (R$ 0,16 CNPJ + R$ 0,36 Simples = R$ 0,52 antes de CGU/veredito) e OpenSanctions (€ 50 entrada; € 0,10/consulta). Nota: para alto volume de CNPJ bruto isolado (sem Simples/CGU/ECDSA), APIs especializadas de volume ou a BrasilAPI gratuita podem ter custo unitário menor.',
        'roi.calc.title': 'Simulador Real: Dossiê 360º KYB (/dossier)',
        'roi.calc.subtitle': 'Compare Dossiês 360º KYB/mês (10 créditos cada) vs. 3 fontes separadas com franquia Infosimples:',
        'roi.calc.label': 'Dossiês 360º KYB por Mês:',
        'roi.calc.cost.trad': 'Referência de Mercado*',
        'roi.calc.cost.grid': 'Custo no Grid402 (/dossier)',
        'roi.calc.btn.agents': '🤖 Integrar Agente IA',
        'roi.calc.btn.test': '📄 Testar Dossiê 360º',

        // Garantias Pro-Cliente (Billing & Transparencia)
        'guarantees.title': 'Garantias Transparentes de Cobrança',
        'guarantees.g1.title': 'Erro não cobra (Estorno Automático)',
        'guarantees.g1.desc': 'Se qualquer chamada falhar (HTTP ≠ 200), os créditos do Session Pass são estornados automaticamente e a liquidação x402 é abortada.',
        'guarantees.g2.title': 'Retentativa Gratuita (300s)',
        'guarantees.g2.desc': 'Envie o cabeçalho <code>Idempotency-Key</code> para repetir chamadas em caso de timeout de rede sem cobrança duplicada por 5 minutos.',
        'guarantees.g3.title': 'Regra Clara de Créditos',
        'guarantees.g3.desc': '<code>1 crédito = 0.0050 USDC</code> em rotas padrão; serviços compostos consomem de 2 a 10 créditos (ex.: 400 créditos = 400 chamadas padrão ou 40 Dossiês 360º).',

        // Playground
        'playground.tag': 'Auditoria Criptográfica M2M',
        'playground.title': 'Playground Interativo e Verificador de Oráculo',
        'playground.desc': 'Execute consultas reais nos micro-serviços do Grid402 em modo Sandbox gratuito ou simule o desafio x402. Valide instantaneamente a atestação criptográfica ECDSA secp256k1 (_oracle_proof) com o motor matemático em tempo real.',
        'playground.btn.challenge': '🔒 Desafio x402 (HTTP 402)',
        'playground.btn.sandbox': '🧪 Sandbox (3 consultas/dia)',
        'playground.btn.manual': '✍️ Validar JSON Externo',
        'playground.route': 'Rota:',
        'playground.btn.run': '⚡ Executar Consulta',
        'playground.config.title': 'Configuração da Consulta',
        'playground.manual.desc': 'Cole abaixo qualquer resposta JSON retornada pelo Grid402 ou utilize um dos modelos de teste:',
        'playground.btn.template.valid': 'Carregar Modelo Válido',
        'playground.btn.template.tampered': 'Carregar Modelo Adulterado (Falso)',
        'playground.btn.audit.manual': '🔍 Auditar Assinatura deste JSON',
        'playground.viewer.title': 'Retorno da API',
        'playground.status.ready': 'Pronto',
        'playground.audit.title': 'Motor de Auditoria Matemática ECDSA (Browser)',
        'playground.audit.s1.title': '1. Canonicidade do Payload e Hash SHA-256',
        'playground.audit.s1.desc': 'Reconstrói o payload normalizado em formato canônico e calcula o hash criptográfico:',
        'playground.audit.s2.title': '2. Verificação da Assinatura secp256k1',
        'playground.audit.s2.desc': 'Valida matematicamente a assinatura digital DER/ECDSA contra o hash canônico.',
        'playground.audit.s3.title': '3. Recuperação de Endereço do Oráculo',
        'playground.audit.s3.desc': 'Confirma que a chave recuperada corresponde exatamente à identidade pública do oráculo oficial:',
        'playground.audit.oracle.expected': 'Oráculo Oficial Esperado:',
        'playground.audit.oracle.recovered': 'Chave Recuperada On-Chain:',
        'playground.btn.copy': 'Copiar JSON',
        'playground.viewer.placeholder': '// Clique em "Executar Consulta" ou selecione um micro-serviço acima para auditar...',
        'playground.unlock.badge': '🔒 DADOS COMPLETOS PROTEGIDOS (HTTP 402)',
        'playground.unlock.desc': 'A amostra gratuita acima foi validada. Desbloqueie agora os campos ocultos e a prova criptográfica ECDSA (_oracle_proof):',
        'playground.unlock.cta_web3': '⚡ Desbloquear com Carteira Web3 (1 Clique)',
        'playground.unlock.cta_pix': '🇧🇷 Comprar 400 Créditos via Pix (R$ 12)',
        'playground.unlock.cta_qr': '📱 QR Code / Celular',
        'playground.unlock.cta_sandbox': '🧪 Ver Amostra Completa (Sandbox)',

        // Console
        'console.title': 'Console de Teste e Especificações de Integração',
        'console.desc': 'Experimente as requisições em tempo real ou copie os snippets para seus agentes autônomos.',
        'console.tab.interactive': '⚡ Console Interativo',
        'console.tab.smithery': '📦 Smithery MCP (1 Clique)',
        'console.tab.agentkit': '🪙 Coinbase AgentKit (M2M)',
        'console.tab.python': '🐍 Python SDK',
        'console.tab.node': '🟢 Node.js SDK',
        'console.tab.curl': '💻 cURL CLI',
        'console.tab.badges': '🛡️ Badges SVG',
        'console.act.summary': 'Resumo Gratuito (/status)',
        'console.act.forex': 'Câmbio (/api/v1/forex)',
        'console.act.crypto': 'Cripto (/api/v1/crypto)',
        'console.act.dns': 'DNS (/api/v1/dns)',
        'console.act.ssl': 'SSL (/api/v1/ssl)',
        'console.act.asn': 'ASN (/api/v1/asn)',
        'console.act.cep': 'CEP (/api/v1/cep)',
        'console.act.cnpj': 'CNPJ (/api/v1/cnpj)',
        'console.act.indicators': 'Indicadores (/api/v1/indicators)',
        'console.act.holidays': 'Feriados (/api/v1/holidays)',
        'console.act.workdays': 'Dias Úteis (/api/v1/workdays)',
        'console.act.sanctions': 'Sanções CGU (/api/v1/sanctions)',
        'console.act.simples': 'Simples Nacional (/api/v1/simples)',
        'console.act.compliance': 'Score 360 (/api/v1/compliance)',
        'console.act.lei': '🌍 LEI Global (/api/v1/lei)',
        'console.act.abn': '🇦🇺 AU ABN/ACN (/api/v1/abn)',
        'console.act.ofac': '🛡️ OFAC e AML (/api/v1/ofac)',
        'console.act.notarize': '⏱️ Notarizar (/api/v1/notarize)',
        'console.act.global-markets': '🌐 Bolsas e ECB (/api/v1/global-markets)',
        'console.act.extract': '📄 Web-to-Markdown (/api/v1/extract)',
        'console.act.email-verify': '✉️ Email Verify (/api/v1/email-verify)',
        'console.act.token-safety': '🪙 Token Safety (/api/v1/token-safety)',
        'console.act.prediction-markets': '🔮 Predictions (/api/v1/prediction-markets)',
        'console.act.sec-company': '🏛️ SEC EDGAR (/api/v1/sec-company)',
        'console.act.vuln-audit': '🔍 Vuln Audit (/api/v1/vuln-audit)',
        'console.act.chain-telemetry': '📡 Chain Telemetry (/api/v1/chain-telemetry)',
        'console.act.dossier': '🛡️ Dossiê 360 KYB (/api/v1/dossier)',
        'console.act.pass': '⚡ Session Pass (/api/v1/pass)',
        'console.btn.send_payment': 'Enviar com X-Payment',
        'console.btn.web3_pay': '⚡ Pagar com Carteira Web3 (1 Clique)',
        'console.btn.web3_qr': '📱 QR Code / Celular',
        'console.btn.sandbox_demo': '🧪 Simular Sandbox (demo)',
        'console.input.placeholder': "Cole seu Session Pass (pass_g402_...), hash de pagamento (0x...) ou assine via Web3",
        'console.teaser.badge': 'AMOSTRA GRATUITA ENCONTRADA',
        'console.teaser.locked': '🔒 Campos protegidos que serão liberados no HTTP 200:',
        'console.teaser.unlock_btn': '⚡ Desbloquear Dados Completos com Web3',
        'console.teaser.close_btn': '✕ Fechar Amostra',
        'console.status.idle': 'Selecione uma das ações acima para testar o retorno da API.',
        'console.output.placeholder': '// Resposta da API aparecerá aqui...',

        // Console Tabs Conteudo
        'console.smithery.title': '📦 Instalação em 1 Clique via Smithery.ai',
        'console.smithery.desc': 'O Grid402 está catalogado no registro global da Smithery.ai. Você pode registrar instantaneamente o servidor de ferramentas no seu Claude Desktop ou Cursor sem precisar editar arquivos de configuração manualmente.',
        'console.smithery.cmd_claude': 'Comando de Instalação no Claude Desktop:',
        'console.smithery.cmd_cursor': 'Comando de Instalação no Cursor:',
        'console.smithery.params': '<strong style="color: #fff;">💡 Parâmetros Suportados no smithery.yaml:</strong><ul style="margin: 0.5rem 0 0 1.2rem; padding: 0;"><li><code>sandbox: true</code> — Ativa o Modo Sandbox gratuito (3 consultas por dia por IP) para testes sem necessidade de carteira.</li><li><code>privateKey: 0x...</code> — Chave privada EVM opcional para auto-liquidação em USDC na Base (0.0050 a 0.0500 USDC por chamada).</li></ul>',

        'console.agentkit.title': '🪙 Integração Nativa Coinbase AgentKit (CDP)',
        'console.agentkit.desc': 'Permita que agentes de IA com carteiras CDP na Base consultem dados públicos e utilitários de rede pagando tarifas x402 de forma 100% autônoma, sem interrupção humana. O provedor de ações intercepta o desafio 402, transfere o USDC e reenvia a requisição de forma transparente.',
        'console.agentkit.example_ts': 'Exemplo em TypeScript (@coinbase/agentkit):',
        'console.agentkit.example_py': 'Exemplo em Python (cdp-agentkit-core):',
        'console.agentkit.docs': '<strong style="color: #fff;">📂 Documentação Completa e Código-Fonte:</strong><p style="margin: 0.4rem 0 0 0;">Consulte o diretório <code>integrations/agentkit/</code> no repositório para implementações prontas com LangChain, CrewAI e guias de configuração.</p>',

        'console.badges.intro': 'Badges em SVG dinâmicos para embeddar no README do seu repositório no GitHub:',
        'console.badges.label': 'Exemplo de Badge em Tempo Real:',
        'console.badges.btn.copy': '📋 Copiar Código Markdown',
        'console.python.code': `from grid402 import Grid402Client

client = Grid402Client()

# 1. Resumo gratuito do hub (43 serviços globais e regionais)
summary = client.get_summary()
print("Serviços operantes:", summary["status"])

# 2. Identidade Corporativa Global (GLEIF LEI - 200+ países)
lei_info = client.get("/api/v1/lei?lei=5493006MHB84DD0ZWV18", payment="demo")

# 3. Modo Sandbox ("X-Payment: demo") ou Session Pass ("X-Payment: pass_g402_...")`,
        'console.node.code': `import { Grid402Client } from 'grid402';

const client = new Grid402Client();

// 1. Consulta gratuita
const summary = await client.getSummary();
console.log('Status do hub:', summary.status);

// 2. Inspetor SSL ou Sanções OFAC / AML Web3
const ssl = await client.getSsl('base.org');
console.log('Expira em dias:', ssl.certificate.days_remaining);

// 3. Modo Sandbox ('X-Payment': 'demo') ou Session Pass ('X-Payment': 'pass_g402_...')`,
        'console.curl.code': `# 1. Resumo gratuito dos 43 micro-serviços
curl -i https://grid402.online/status

# 2. Desafio HTTP 402 com Amostra Preliminar Gratuita (GLEIF LEI ou CNPJ)
curl -i "https://grid402.online/api/v1/lei?lei=5493006MHB84DD0ZWV18"

# 3. Requisição liquidada na Base Mainnet (TxHash) ou Session Pass (<15ms)
curl "https://grid402.online/api/v1/lei?lei=5493006MHB84DD0ZWV18" \\
  -H "X-Payment: pass_g402_SEU_TOKEN_OU_TX_HASH"

# 4. Modo Sandbox gratuito para testes e CI/CD
curl "https://grid402.online/api/v1/lei?lei=5493006MHB84DD0ZWV18" \\
  -H "X-Payment: demo"`,

        // Secao Sobre
        'about.title': 'Sobre o Grid402',
        'about.p1': 'O <strong>Grid402</strong> é uma infraestrutura pública de oráculo de dados e utilitários técnicos de rede desenhada especificamente para a Internet dos Agentes (Agentic Web) e sistemas autônomos Machine-to-Machine (M2M).',
        'about.p2': 'Tradicionalmente, consultar dados oficiais de empresas, endereçamento postal ou status de infraestrutura exige cadastro prévio, cartões de crédito internacionais, aprovação de tokens e chaves estáticas de API com risco de vazamento. O Grid402 elimina toda a fricção burocrática adotando o padrão nativo da web <strong>HTTP 402 Payment Required</strong> com liquidação instantânea de micropagamentos em USDC na rede Base Mainnet.',
        'about.p3': 'Todo o ecossistema opera de maneira estritamente Zero-DB e Stateless, processando apenas informações de domínio público com transparência computacional, propriedade intelectual e arquitetura protegidas por direitos autorais reservados (Leis nº 9.609/1998 e nº 9.610/1998) e total conformidade com a legislação nacional e internacional (LGPD, GDPR e Marco Civil da Internet).',

        // Secao Contato
        'contact.title': 'Contato e Canais Oficiais',
        'contact.subtitle': 'Disponibilizamos canais diretos de suporte técnico, integração para desenvolvedores de IA e governança de dados:',
        'contact.support': 'Suporte Técnico e Geral',
        'contact.dpo': 'Encarregado de Dados (DPO)',
        'contact.phone': 'Central Telefônica',
        'contact.github': 'Código-Fonte no GitHub',
        'contact.npm': 'Pacote npm (Node.js)',
        'contact.pypi': 'Pacote PyPI (Python)',
        'contact.mcp': 'Servidor MCP no npm',
        'contact.oracle': 'Carteira Oráculo na Base',

        // Footer e Modais
        'footer.hub': 'Grid402 // Open Data e Utility Hub • Base Mainnet',
        'footer.copyright': '© {year} Grid402 Network Intelligence. Todos os direitos reservados.',
        'footer.fee': 'Taxa: US$ {price} / consulta',
        'footer.ip.title': 'Direitos Autorais e Propriedade Intelectual Reservados:',
        'footer.ip.desc': '© 2026 Grid402 Network Intelligence. Todos os direitos reservados (Lei nº 9.609/1998 e Lei nº 9.610/1998). O software da plataforma, motor de liquidação HTTP 402, arquitetura de Session Pass, marca, design e documentações são de propriedade exclusiva do Grid402, sendo vedada a reprodução ou redistribuição não autorizada. Os dados técnicos consultados provêm de registros públicos governamentais abertos, licenças CC0 e protocolos livres da internet (DNS, BGP/ASN, TLS/SSL), sobre os quais não reivindicamos exclusividade proprietária.',
        'footer.disclaimer.title': 'Isenção de Responsabilidade e Dados Públicos:',
        'footer.disclaimer.desc': 'O Grid402 é um hub utilitário de acesso a dados de domínio público, APIs governamentais oficiais e feeds técnicos de terceiros fornecido "NO ESTADO EM QUE SE ENCONTRA" (AS-IS). Os dados pessoais mínimos em fluxos de pagamento ou builders seguem a LGPD (Lei nº 13.709/2018), GDPR e Marco Civil da Internet (Lei nº 12.965/2014). Consulte as políticas de Privacidade, Cookies e DPA.',
        'footer.contributors': '© 2026 Grid402 Network Intelligence. Todos os direitos reservados. Protegido pela Lei nº 9.609/1998 e Lei nº 9.610/1998.',

        // Modal Legal
        'modal.terms.title': 'Termos de Uso',
        'modal.terms.tab': 'Termos de Uso',
        'modal.privacy.tab': 'Privacidade e LGPD',

        // Modal Web3
        'modal.web3.title': 'Pagamento Web3 (Base Mainnet)',
        'modal.web3.no_wallet.title': 'Nenhuma extensão Web3 ativa detectada nesta aba',
        'modal.web3.no_wallet.desc': 'Para pagar com 1 clique direto na página, é necessário ter a extensão MetaMask, Rabby ou Coinbase Wallet instalada e ativa. Ou pague pelo celular via QR Code abaixo.',
        'modal.web3.col1.title': '📱 Pagar pelo Celular',
        'modal.web3.col1.desc': 'Escaneie pelo app da MetaMask, Rainbow ou Coinbase Wallet e envie <strong><span id="web3-modal-price">{price}</span> USDC</strong> na rede <strong>Base</strong>.',
        'modal.web3.col2.title': '🧩 Carteiras Web3 no navegador',
        'modal.web3.col2.desc': 'Funciona com MetaMask, Rabby, Coinbase Wallet, Brave, Rainbow e outras extensões compatíveis. Ao clicar em um botão Web3, a página pergunta qual carteira usar — sem custódia e sem seed phrase em lugar nenhum.',
        'modal.web3.col2.btn.install': '🦊 Instalar Extensão MetaMask',
        'modal.web3.col2.btn.reload': '🔄 Já instalei, recarregar',
        'modal.web3.network': 'Rede:',
        'modal.web3.token': 'Token:',
        'modal.web3.recipient': 'Endereço Destino (Oráculo):',
        'modal.web3.amount': 'Valor Exato:',
        'modal.web3.confirm.title': 'Já enviou a transação?',
        'modal.web3.confirm.desc': 'Cole o Hash (Tx Hash) da transferência gerado na sua carteira para liberar os dados imediatamente:',
        'modal.web3.confirm.btn': 'Confirmar Pagamento e Desbloquear',

        // Seletor de carteira (EIP-6963)
        'wallet.chooser.title': 'Escolha sua carteira',
        'wallet.chooser.desc': 'Detectamos mais de uma carteira Web3 neste navegador. Selecione qual deseja usar — sua escolha fica salva para os próximos pagamentos.',
        'wallet.chooser.forget': 'Esquecer carteira salva',

        // Mensagens JS
        'msg.loading': 'Carregando requisição...',
        'msg.insert_tx': 'Por favor, insira o hash da transação na Base no campo acima.',
        'msg.copy_success': 'Snippet copiado para a área de transferência!',
        'msg.copied': '✓ Copiado!',
        'msg.audit_empty': 'Por favor, cole um JSON no campo de texto para auditar.',
        'msg.audit_invalid_json': 'O texto informado não é um JSON válido. Verifique a sintaxe e tente novamente.',
        'msg.tx_sent': 'Transação enviada com sucesso na Base Mainnet!',
        'msg.waiting_sign': 'Aguardando assinatura de {price} USDC...',
        'msg.unlocking': 'Desbloqueando dados...',
        'msg.wallet_req': 'Solicitando aprovação na carteira para transferência de {price} USDC na Base para o oráculo...\nCarteira destino: 0x{recipient}',
        'msg.tx_fail': 'Falha na transação Web3: {error}',
        'msg.op_canceled': 'Operação cancelada ou falhou',

        // Pagina /agents
        'agents.brand.sub': 'Central Global de Agentes IA e MCP',
        'agents.nav.home': 'Início',
        'agents.hero.badge': 'x402 Global Autonomous Agent Hub • 43 Serviços',
        'agents.hero.title': 'Infraestrutura Global de Dados e Utilitários M2M para Agentes de IA',
        'agents.hero.lead': 'O Grid402 permite que agentes autônomos de IA (Claude, Cursor, LangChain, CrewAI e Coinbase AgentKit) consultem 43 endpoints globais e brasileiros de domínio público via <strong>HTTP 402</strong> ou <strong>Session Pass pré-pago (&lt;15ms)</strong>, liquidando micropagamentos em USDC Multi-Chain EVM (Base, Polygon e Arbitrum), CAUD (Polygon Permit2) e Solana com <strong>prova criptográfica ECDSA</strong>.',
        'agents.f1.title': 'Zero Cadastro Humano',
        'agents.f1.desc': 'Não requer chaves estáticas de API, cartão de crédito ou login. Agentes de IA contratam serviços diretamente via carteira Web3 on-chain (MetaMask, Rabby, Coinbase Wallet e outras).',
        'agents.f2.title': 'Oráculo Criptográfico',
        'agents.f2.desc': 'Cada resposta inclui assinatura digital ECDSA secp256k1 determinística (chave _oracle_proof), verificável sem estado em menos de 1 ms.',
        'agents.f3.title': 'x402 Session Pass (<15ms)',
        'agents.f3.desc': 'Compre 400 a 6.000 créditos (1 crédito = 0.0050 USDC) em uma única transação USDC Multi-Chain e execute chamadas M2M de alta frequência em menos de 15ms sem aguardar blocos.',
        'agents.s1.title': '1. Integração com Model Context Protocol (MCP)',
        'agents.s1.sub': 'Adicione todas as 45 ferramentas MCP (35 pagas + 3 gratuitas: resumo, saldo e verify) ao Claude Desktop ou Cursor com 1 clique.',
        'agents.s2.title': '2. Código Python para Agentes Autônomos',
        'agents.s2.sub': 'Consumo direto tratando o desafio HTTP 402 ou usando Session Pass (pass_g402_...).',
        'agents.s3.title': '3. Teste Rápido no Terminal (cURL)',
        'agents.s3.sub': 'Inspecione desafios x402, emita um Session Pass ou valide provas criptográficas diretamente no terminal.',
        'agents.table.title': 'Catálogo dos 43 Endpoints Globais e Tarifas',
        'agents.table.sub': 'Valores por chamada em USDC Multi-Chain (5 redes EVM) ou em créditos de Session Pass.',
        'agents.th.service': 'Serviço / Fonte Pública',
        'agents.th.price': 'Tarifa (USDC / Pass)',
        'agents.th.proof': 'Prova ECDSA',
        'agents.manifests.title': 'Manifestos para Descoberta Automática',
        'agents.manifests.sub': 'Padrões abertos para que LLMs e agentes autônomos mapeiem o Grid402, garantias Fail-Closed HTTP 503 (zero cobrança em falhas), POST /api/v1/email-verify em RAM e feeds legais ?format=json.',
        'agents.nowallet.title': 'Entrada sem carteira Web3 — 3 minutos',
        'agents.nowallet.desc': 'Você pode testar agora com <code>X-Payment: demo</code> (3 consultas/dia por IP) ou comprar créditos em reais via Pix/cartão em <a href="/pass">/pass</a> para receber um token <code>pass_g402_...</code> na hora.',
        'agents.nowallet.btn.catalog': 'Ver preços, limites e exemplos →',
        'agents.nowallet.btn.pass': 'Comprar Session Pass →',
        'agents.eliza.title': '2. Plugin Oficial para ElizaOS (grid402-plugin-elizaos)',
        'agents.eliza.sub': 'Permita que agentes de IA autônomos construídos no ElizaOS (ai16z) consumam dados verificados e liquidem pagamentos x402 nativamente.',
        'agents.btn.copy_json': 'Copiar JSON',
        'agents.btn.copy_ts': 'Copiar TypeScript',
        'agents.btn.copy_py': 'Copiar Python',
        'agents.btn.copy_curl': 'Copiar cURL',
        'agents.yes': '✓ Sim',
        'agents.free': 'Gratuito',
        'nav.payments': 'Pagamentos',
        'nav.growth': 'Growth Program',
        'playground.unlock.flow_note': '<strong style="color:#fff;">Fluxo principal:</strong> clique em “Desbloquear agora”. Preço do endpoint (R$/USDC) está no catálogo.',
        'playground.unlock.other_ways': 'Outras formas de desbloquear',
        'playground.unlock.price_btn': 'Ver preço do endpoint',
        'playground.rl.title': '⏱️ Limite Gratuito Diário Atingido (HTTP 429 · 3/dia)',
        'playground.rl.badge': '⚡ Pix a partir de R$ 4,90 · Stripe $5 USD',
        'playground.rl.desc': 'Desbloqueie agora mesmo via <strong>Pix</strong> (ativação automática em segundos) ou <strong>Cartão Internacional USD (Stripe)</strong> abaixo.',
        'playground.rl.stripe.title': '💳 Cartão Internacional / Apple Pay (Stripe USD)',
        'playground.rl.stripe.desc': 'Token na hora · Sem carteira cripto',
        'playground.rl.stripe.cta': '💳 Pagar $5 USD (1.000 créditos · Cartão / Apple Pay)',
        'playground.rl.stripe.pro_cta': 'Pro $15/mês (3.500 cr/mês)',
        'playground.rl.pix.email_placeholder': 'Seu e-mail para recibo Pix (opcional)',
        'playground.rl.pix.copy_btn': '📋 Copiar Código Pix',
        'playground.rl.pix.verify_btn': '🔄 Já paguei — Verificar agora',
        'playground.rl.has_pass': '🔑 Já tenho Session Pass',
        'playground.rl.other_plans': '🌐 Outros Planos (USDC / Pro / Fleet)',
        'playground.rl.card_usd': '💳 Cartão Internacional (USD · Stripe)',

        // Pagina /catalog
        'catalog.title': 'Catálogo de Serviços e Preços',
        'catalog.subtitle': 'Serviços, preços, limites e exemplos em uma única página. Consulta paga via <code>POST</code>/<code>GET</code> com <code>X-Payment</code>.',
        'catalog.sub': 'Fonte única da verdade para preços, consumo em créditos de Session Pass, exemplos de chamada e formato de resposta. Cotação de referência exibida: <strong>1 USDC ≈ R$ {rate}</strong>.',
        'catalog.pill.active': '43 endpoints ativos',
        'catalog.pill.price': 'USDC 0.0050 padrão',
        'catalog.pill.sandbox': 'Sandbox grátis: 3 consultas/dia por IP',
        'catalog.pill.unit': 'Unidade base: <strong>1 crédito = 0.0050 USDC</strong> (≈ R$ {brl})',
        'catalog.pill.pass': 'Session Pass: Starter 400 cr (2 USDC · 180d) · Pro 1.200 cr (5 USDC · 180d) · Fleet 6.000 cr (20 USDC · 365d)',
        'catalog.limits.title': 'Limites e autenticação',
        'catalog.limits.c1.title': 'x402 micropagamento',
        'catalog.limits.c1.desc': 'Envie <code>PAYMENT-SIGNATURE</code> (gasless Coinbase CDP / PayAI x402 v2 em Base, Polygon, Arbitrum e Solana) ou tx hash para a carteira oficial <code>0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90</code>; o serviço responde em milissegundos.',
        'catalog.limits.c2.title': 'Session Pass (1 crédito = 0.0050 USDC)',
        'catalog.limits.c2.desc': 'Compre créditos em <a href="/pass" style="color:var(--primary)">/pass</a>; envie <code>X-Payment: pass_g402_...</code>. Starter (2 USDC = 400 créditos, 180d), Pro (5 USDC = 1.000 base + 200 bônus = 1.200 créditos, 180d), Fleet (20 USDC = 4.000 base + 2.000 bônus = 6.000 créditos, 365d).',
        'catalog.limits.c3.title': 'Sandbox & Idempotência',
        'catalog.limits.c3.desc': 'Para testes: <code>X-Payment: demo</code> (3 req/dia por IP). Em produção, envie <code>Idempotency-Key</code> para retentativas sem cobrança duplicada (TTL 300s).',
        'catalog.limits.c4.title': 'Rate limit e Spend Controls',
        'catalog.limits.c4.desc': 'Timeout: 2800 ms. Consulte saldo grátis em <code>GET /api/v1/pass/balance</code> e configure teto diário (<code>daily_credit_limit</code>) e whitelist de rotas.',
        'catalog.table.title': 'Endpoints, preço, proveniência, status (43/43 UP) e exemplo',
        'catalog.search.placeholder': 'Filtrar por endpoint, nome, fonte oficial ou categoria…',
        'catalog.th.service': 'Serviço & Fonte Oficial',
        'catalog.th.category': 'Categoria',
        'catalog.th.price': 'Preço USDC',
        'catalog.th.status': 'Status',
        'catalog.th.endpoint': 'Endpoint',
        'catalog.th.usdc': 'Preço (USDC)',
        'catalog.th.brl': 'Referência (R$)',
        'catalog.th.credits': 'Consumo no Pass',
        'catalog.th.example': 'Exemplo',
        'catalog.source_label': 'Fonte:',
        'catalog.state.title': 'Estado dos dados',
        'catalog.state.desc': 'Status marcado como UP: dados on-chain são fatos públicos consultados em tempo real; feeds em cache podem ter até 2 minutos de defasagem.',
        'catalog.cta.trust': 'SLA, disponibilidade e metodologia →',
        'catalog.cta.agents': 'Guia para agentes →',
        'catalog.free': 'Gratuito',
        'catalog.pass.price': '2 / 5 / 20 USDC',
        'catalog.pass.brl': 'R$ 12 / R$ 29 / R$ 115 (Pix/Cartão)',
        'catalog.pass.credits': 'Emite 400 / 1.200 / 6.000 créditos',
        'catalog.s1.title': 'Exemplos de integração (copiar e testar)',
        'catalog.s1.c1.title': '1) Sandbox gratuito (sem carteira, sem cadastro)',
        'catalog.s1.c1.note': 'Limite: 3 consultas por dia por IP.',
        'catalog.s1.c2.title': '2) Com Session Pass (recomendado para produção)',
        'catalog.s1.c2.note': 'Adquira em <a href="/pass">/pass</a> com Pix, cartão ou USDC Multi-Chain (5 redes EVM).',
        'catalog.s1.c3.title': '3) Resposta assinada pelo oráculo (exemplo resumido)',
        'catalog.s2.title': 'Regras operacionais e limites',
        'catalog.s2.l1': '<strong>Sandbox:</strong> 3 consultas por dia por IP usando o cabeçalho <code>X-Payment: demo</code>.',
        'catalog.s2.l2': '<strong>Session Pass:</strong> 1 crédito equivale a <code>0.0050 USDC</code>. Endpoints de maior valor consomem múltiplos proporcionais (2, 3, 4, 6 ou 10 créditos).',
        'catalog.s2.l3': '<strong>Validade dos passes:</strong> Starter e Pro expiram em 180 dias; Fleet expira em 365 dias.',
        'catalog.s2.l4': '<strong>Verificação criptográfica:</strong> toda resposta paga ou de sandbox inclui <code>_oracle_proof</code> verificável gratuitamente em <code>POST /api/v1/verify</code>.',

        // Pagina /pass
        'pass.title': 'Comprar Session Pass <code>pass_g402_...</code>',
        'pass.subtitle': 'Pague uma vez em <strong>BRL (Pix ou Cartão via Mercado Pago)</strong>, <strong>Cartão USD (RapidAPI)</strong> ou em <strong>USDC Multi-Chain (Base, Arbitrum, Polygon, Optimism ou Ethereum)</strong> e receba na hora um token com saldo de requisições (&lt;15ms), sem precisar assinar transação a cada chamada. Ideal para n8n, Make, Zapier, Python, Node e MCP.',
        'pass.sandbox_note': '<strong>Modo Sandbox Mercado Pago ativo:</strong> pagamentos gerados aqui são simulados para testes e não realizam cobrança real.',
        'pass.email.label': 'E-mail para recibo Pix/Cartão (opcional):',
        'pass.email.placeholder': 'dev@suaempresa.com.br',
        'pass.usd.title': '💳 Fora do Brasil ou prefere Cartão de Crédito Internacional (USD)?',
        'pass.usd.desc': 'Assine em dólar no RapidAPI Hub (Grátis 25/mês • Pro $9,90/mês para 1.500 chamadas • Ultra $29/mês para 6.000 chamadas).',
        'pass.usd.cta': '💳 Pagar com Cartão (USD) no RapidAPI →',
        'topup.usd.title': '💳 Fora do Brasil ou prefere Cartão Internacional (USD)?',
        'topup.usd.desc': 'Pague diretamente com Cartão Internacional / Apple Pay (USD via Stripe) em /pass ou assine no RapidAPI Hub (Grátis 25/mês · Pro $9,90/mês).',
        'topup.usd.cta': '💳 Pagar com Cartão (USD) no RapidAPI',
        'playground.btn.pass': '🔑 Session Pass',
        'pass.panel.title': 'Pagamento Mercado Pago',
        'pass.panel.waiting': 'Aguardando pagamento...',
        'pass.pix.code_label': 'Código Pix Copia e Cola:',
        'pass.pix.copy_btn': 'Copiar Pix',
        'pass.pix.instructions': 'Após pagar no aplicativo do seu banco, o token <code>pass_g402_...</code> aparecerá aqui automaticamente em alguns segundos. Não feche esta aba.',
        'pass.pix.sandbox_approve': 'Simular Aprovação Pix (Sandbox)',
        'pass.success.title': 'Session Pass emitido com sucesso!',
        'pass.success.copy_btn': 'Copiar Token',
        'pass.packages.title': 'Pacotes',
        'pass.btn.card': 'Pagar com Cartão (Mercado Pago)',
        'pass.btn.usdc': 'Pagar com USDC (Web3)',
        'pass.howto.title': 'Como usar o token',
        'pass.howto.desc': 'Ou defina <code>GRID402_SESSION_PASS=pass_g402_...</code> no servidor MCP (<code>grid402-mcp</code>) ou nas credenciais do n8n.',
        'pass.hero.badge': '⚡ Alta Frequência M2M • Sub-15ms • Multi-Chain EVM USDC (5 redes) + Pix/Cartão',
        'pass.hero.title': 'x402 Prepaid Session Pass',
        'pass.hero.sub': 'Compre créditos pré-pagos via <strong>USDC Multi-Chain (5 redes EVM)</strong> ou em <strong>Reais (Pix e Cartão via Mercado Pago)</strong> e receba um token <code>pass_g402_...</code> para chamadas M2M instantâneas sem precisar assinar transações a cada requisição.',
        'pass.how_to_read': '<strong>Como ler o saldo:</strong> 1 crédito custa <strong>0.0050 USDC</strong> no serviço padrão; 0.0100 USDC (CNPJ/LEI/Sanções/Simples) = 2 créditos, 0.0150 USDC = 3 créditos, 0.0200 USDC (OFAC) = 4 créditos, 0.0250 USDC (KYB Audit) = 5 créditos, 0.0300 USDC = 6 créditos e 0.0500 USDC (Dossiê 360º) = 10 créditos. Veja a tabela completa em <a href="/catalog">/catalog</a>.',
        'pass.starter.credits': '400 créditos M2M (1 crédito = 0.0050 USDC • 180 dias)',
        'pass.starter.b1': 'Equivale a 400 consultas de 0.0050 USDC',
        'pass.starter.b2': 'Ou 200 consultas CNPJ / LEI (2 cr cada)',
        'pass.starter.b3': 'Latência de validação < 15ms',
        'pass.starter.b4': 'Ideal para testes de agentes e protótipos',
        'pass.pro.badge': 'MAIS POPULAR · +20% BÔNUS',
        'pass.pro.name': 'Pro / Agent Pass',
        'pass.pro.credits': '1.200 créditos M2M (200 de bônus • 180 dias)',
        'pass.pro.b1': '1.000 créditos base + 200 bônus grátis (+20%)',
        'pass.pro.b2': 'Equivale a 1.200 padrão ou 120 Dossiês 360º KYB',
        'pass.pro.b3': 'Suporte nativo no MCP Server e SDKs',
        'pass.pro.b4': 'Ideal para agentes em produção contínua',
        'pass.fleet.badge': '+50% BÔNUS',
        'pass.fleet.credits': '6.000 créditos M2M (2.000 de bônus • 365 dias)',
        'pass.fleet.b1': '4.000 créditos base + 2.000 créditos bônus grátis (+50%)',
        'pass.fleet.b2': 'Equivale a 6.000 consultas de 0.0050 USDC',
        'pass.fleet.b3': 'Validade estendida de 365 dias',
        'pass.fleet.b4': 'Ideal para frotas multi-agentes e alto volume',
        'pass.box1.title': '💳 Opção 1: Comprar em Reais (Pix ou Cartão via Mercado Pago)',
        'pass.box1.desc': 'Ideal para empresas e desenvolvedores no Brasil que desejam emitir um <code>pass_g402_...</code> sem carteira Web3. Após a confirmação do Pix ou cartão, seu token é liberado automaticamente nesta tela.',
        'pass.box1.btn.starter': 'Comprar Starter — R$ {brl} (400 créditos)',
        'pass.box1.btn.pro': '⚡ Comprar Pro — R$ {brl} (1.200 créditos)',
        'pass.box1.btn.fleet': 'Comprar Fleet — R$ {brl} (6.000 créditos)',
        'pass.box2.title': '⛓️ Opção 2: Ativar Passe com USDC na Base Mainnet (On-Chain)',
        'pass.box2.s1': 'Transfira <strong>2 USDC</strong> (Starter), <strong>5 USDC</strong> (Pro) ou <strong>20 USDC</strong> (Fleet) na rede <strong>Base Mainnet (Chain ID 8453)</strong> para a carteira oficial do Oráculo:',
        'pass.box2.s2': 'Cole abaixo o <strong>Hash da Transação (0x...)</strong> confirmada na Base e clique em Emitir Session Pass:',
        'pass.box2.btn': '⚡ Emitir Session Pass',
        'pass.box3.title': '🔍 Consultar Saldo e Validade de um Session Pass',
        'pass.box3.desc': 'Insira seu token <code>pass_g402_...</code> para verificar quantos créditos restam:',
        'pass.box3.btn': 'Consultar Saldo',
        'pass.box4.title': '🤖 Como usar seu Session Pass nos Agentes e SDKs',

        // Pagina /trust
        'trust.badge': 'Transparência Operacional e Criptográfica',
        'trust.title': 'Trust Center, Governança &amp; Proveniência',
        'trust.subtitle': 'Transparência institucional, disponibilidade histórica verificável (30 dias), matriz de fontes públicas oficiais, limites de escopo e política de segurança do oráculo M2M <strong>Grid402</strong> (<code>grid402.online</code>).',
        'trust.sub': 'Verificação pública da identidade criptográfica do oráculo, disponibilidade em tempo real dos 43 micro-serviços, fontes oficiais de dados e garantias de privacidade Zero-DB.',
        'trust.kpi1': 'Uptime Histórico (30 dias) · Meta Best-Effort: 99,5%',
        'trust.kpi2': 'Serviços Operacionais (UP) no Snapshot Atual',
        'trust.kpi3': 'Taxa de Sucesso Sem Erros 5xx',
        'trust.kpi3_p95': 'Latência p95:',
        'trust.kpi4': 'Desafios HTTP 402 Emitidos + Replay Bloqueados',
        'trust.notice': '<strong>Nota de Desambiguação de Marca (<code>grid402.online</code>):</strong><br>O <strong>Grid402</strong> (operado exclusivamente no domínio canônico <code>https://grid402.online</code>) é uma infraestrutura independente de <strong>Oráculo de Dados Públicos e Utilitários de Rede M2M liquidados via HTTP 402 na blockchain Base (Chain ID 8453)</strong>. Não possui qualquer vínculo societário, técnico ou operacional com projetos homônimos de distribuição de energia elétrica (<em>smart-grid / physical power grid</em>) ou iniciativas acadêmicas de terceiros.',
        'trust.k1.label': 'Serviços Operacionais',
        'trust.k1.sub': 'Monitoramento contínuo pelo coletor e sondas ativas.',
        'trust.k2.label': 'Assinatura Criptográfica do Oráculo',
        'trust.k2.active': 'ATIVA (Chave Dedicada)',
        'trust.k2.fallback': 'MODO FALLBACK',
        'trust.k3.label': 'Liquidação On-Chain',
        'trust.k3.sub': 'Protocolo HTTP 402 (EIP-3009 USDC) e Session Pass de baixa latência.',
        'trust.k4.label': 'Arquitetura de Dados',
        'trust.k4.sub': 'Sem banco relacional, sem retenção de PII, rate-limit via HMAC-SHA256.',
        'trust.s1.title': '1. Identificação Institucional e Governança do Operador',
        'trust.s1.list': '<li><strong>Operador e Mantenedor:</strong> Grid402 Network Intelligence (Responsável Técnico: Thiago Campos — São Paulo, SP, Brasil).</li><li><strong>Carteira Oficial do Oráculo e Recebedora (Base Mainnet - Chain ID 8453):</strong> <code>0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90</code> (<a href="https://basescan.org/address/0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90" target="_blank" rel="noopener noreferrer">Auditar no BaseScan</a>).</li><li><strong>Política de Disponibilidade (SLA):</strong> Operação sob regime <em>Best-Effort</em> com meta técnica de disponibilidade de <strong>99,5%</strong> nas rotas de oráculo e cache local resiliente para proteção contra oscilações das fontes governamentais upstream.</li><li><strong>Repositório Oficial e Código Aberto dos SDKs/MCP:</strong> <a href="https://github.com/oliveiratc/Grid402" target="_blank" rel="noopener noreferrer">github.com/oliveiratc/Grid402</a> · Pacotes oficiais: <a href="https://www.npmjs.com/package/grid402" target="_blank" rel="noopener noreferrer">npm: grid402</a>, <a href="https://www.npmjs.com/package/grid402-mcp" target="_blank" rel="noopener noreferrer">npm: grid402-mcp</a>, <a href="https://pypi.org/project/grid402/" target="_blank" rel="noopener noreferrer">PyPI: grid402</a>.</li><li><strong>Contato de Suporte, DPO (LGPD/GDPR) e Disclosure de Vulnerabilidades:</strong> <a href="mailto:contato@grid402.online">contato@grid402.online</a> · Manifesto de segurança: <a href="/.well-known/security.txt">/.well-known/security.txt</a>.</li>',
        'trust.s1.desc': 'Todas as respostas pagas e de sandbox do Grid402 incluem um objeto <code>_oracle_proof</code> assinado com a curva elíptica <code>secp256k1</code> sobre o hash canônico <code>SHA-256</code> do payload. Qualquer agente ou auditor externo pode validar a prova offline ou via <code>POST /api/v1/verify</code>.',
        'trust.s1.wallet': 'Carteira Recebedora / Oráculo (Base Mainnet)',
        'trust.s1.usdc': 'Contrato Oficial USDC (Base)',
        'trust.s1.alg': 'Algoritmo de Assinatura',
        'trust.s1.verify': 'Endpoint Gratuito de Verificação',
        'trust.s1.pubkey': 'Chave Pública Secp256k1 Configurada',
        'trust.s2.title': '2. Série Histórica de Disponibilidade (Últimos 30 Dias)',
        'trust.s2.desc': 'Monitoramento contínuo dos 43 micro-serviços.',
        'trust.s2.ago': '30 dias atrás',
        'trust.s2.avg': 'Média 30d:',
        'trust.s2.today': 'Hoje',
        'trust.s2.th.service': 'Serviço',
        'trust.s2.th.endpoint': 'Endpoint',
        'trust.s2.th.source': 'Fonte Primária / Padrão',
        'trust.s2.th.ttl': 'TTL de Cache',
        'trust.s2.th.price': 'Preço / Créditos',
        'trust.s2.th.status': 'Status',
        'trust.s3.title': '3. Escopo Transparente: Dados Públicos Oficiais vs. Bureaus Privados de Crédito',
        'trust.s3.desc': 'O Grid402 posiciona-se com transparência absoluta sobre o que entrega e o que não faz parte do seu escopo:',
        'trust.s3.th1': 'Dimensão',
        'trust.s3.th2': 'O que o Grid402 Entrega (Oráculo Público M2M)',
        'trust.s3.th3': 'O que Exige Bureau de Crédito Privado (Fora do Escopo)',
        'trust.s3.tbody': '<tr><td><strong>Fontes de Dados</strong></td><td>Registros governamentais abertos (Receita Federal CNPJ/Simples, CGU CEIS/CNEP, BCB PTAX/SGS, IBGE, GLEIF LEI CC0, US Treasury OFAC SDN, BCE, DNS/TLS/BGP).</td><td>Bancos de dados privados de inadimplência comercial, protestos cartorários privados, cheques sem fundo e histórico bancário fechado (ex.: Serasa, SPC, Boa Vista, Quod).</td></tr><tr><td><strong>Garantia e Prova</strong></td><td>Normalização determinística em JSON + bloco de proveniência <code>_meta</code> + assinatura criptográfica <strong>ECDSA secp256k1</strong> (<code>_oracle_proof</code>) auditável offline.</td><td>Score de crédito proprietário fechado sem assinatura criptográfica pública de oráculo.</td></tr><tr><td><strong>Privacidade (LGPD/GDPR)</strong></td><td>Arquitetura estritamente <strong>Zero-PII</strong>: processa exclusivamente Pessoas Jurídicas e fatos macroeconômicos/rede, filtrando CPFs e sócios na origem.</td><td>Consultas a CPF de pessoas naturais, renda presumida de indivíduos e histórico de consumo pessoal.</td></tr><tr><td><strong>Modelo Comercial</strong></td><td>Zero cadastro, zero mensalidade. Liquidação por requisição via HTTP 402 (<code>0.0050 a 0.0500 USDC</code> em 6 redes) ou Session Pass pré-pago (<code>1 crédito = 0.0050 USDC</code>).</td><td>Contratos anuais com franquia mínima mensal, homologação cadastral manual e faturamento pós-pago.</td></tr>',
        'trust.s4.title': '4. Matriz de Proveniência e Freshness (TTL) dos 43 Serviços',
        'trust.s4.desc': 'Cada resposta HTTP 200 paga ou de sandbox inclui o objeto <code>_meta</code> assinado junto ao <code>_oracle_proof</code>, atestando a fonte upstream exata e a política de cache:',
        'trust.s4.th1': 'Endpoint',
        'trust.s4.th2': 'Serviço',
        'trust.s4.th3': 'Fonte Oficial Upstream',
        'trust.s4.th4': 'Cache TTL',
        'trust.s4.th5': 'Tarifa (USDC / Pass)',
        'trust.s5.title': '5. Histórico de Versões e Preços (Changelog Público)',
        'trust.s5.list': '<li><strong>v3.12.0 (2027-01):</strong> Horizonte 1 Competitivo BR — 43 serviços totais e 45 ferramentas MCP (<code>grid402-mcp@2.4.0</code>): 6 novas APIs públicas Zero-PII (<code>/api/v1/tcu-inidoneos</code>, <code>/api/v1/cvm-participants</code>, <code>/api/v1/bcb-proibidos</code> Entity-Only com sync diário OData, <code>/api/v1/cnj-extract</code> Módulo 97-10 em RAM, <code>/api/v1/monetary-correction</code> via BCB SGS e <code>/api/v1/ddd-anatel</code>), enriquecimento do Dossiê KYB 360 e Compliance em <code>cadastros_status</code>, bônus de 50% na 1ª recarga com anti-abuso HMAC Zero-PII (<code>BEMVINDO50</code>) e landing dedicada <code>/apis-para-lovable</code>.</li><li><strong>v3.9.0 (2026-12):</strong> Privacy by Design, Fail-Closed HTTP 503 e Governança M2M — Zero fallbacks sintéticos e zero cobrança de USDC ou Session Pass em falhas HTTP 503; <code>POST /api/v1/email-verify</code> exclusivamente em RAM (zero PII em log, <code>GET</code> legado depreciado); proveniência explícita <code>official_open_data</code> vs <code>third_party_api</code> (MEI <code>213-5</code> preservado, sanções PJ e cripto, <code>DomainOptOut</code>); hash de IP com salt diário rotativo; apenas cookies estritamente necessários; manifesto <a href="/.well-known/trust.json"><code>/.well-known/trust.json</code></a> e feeds legais <code>?format=json</code>.</li><li><strong>v3.8.0 (2026-11):</strong> Lançamento Onda 3A — 31 serviços totais e 33 ferramentas MCP (<code>grid402-mcp@2.2.0</code>): SEC EDGAR (<code>/api/v1/sec-company</code>, 0.0100 USDC), auditoria de pacotes e CVEs (<code>/api/v1/vuln-audit</code>, 0.0050 USDC, OSV.dev + CISA KEV) e telemetria on-chain (<code>/api/v1/chain-telemetry</code>, 0.0050 USDC, RPC público + DeFiLlama).</li><li><strong>v3.7.0 (2026-11):</strong> Lançamento Fase 2 — 28 serviços e 30 ferramentas MCP (<code>grid402-mcp@2.1.0</code>): segurança de tokens (<code>/api/v1/token-safety</code>, 0.0150 USDC), mercados preditivos (<code>/api/v1/prediction-markets</code>, 0.0100 USDC) e execução em lote (<code>POST /api/v1/batch</code>, 1 a 5 itens com estorno parcial automático).</li><li><strong>v3.3.0 (2026-11):</strong> Lançamento do <code>/api/v1/dossier</code> premium (<code>0.0500 USDC</code> / 10 créditos, Veredito IA <code>APPROVED</code>/<code>FLAGGED</code>/<code>REJECTED</code>), 25ª ferramenta MCP (<code>grid402_get_dossier_360</code>), pagamentos Multi-Chain em 6 redes (Base, Arbitrum, Polygon, Optimism, Ethereum e Solana SPL USDC) e detalhamento transparente do bônus Fleet (<code>4.000 base + 2.000 bônus = 6.000 créditos</code>).</li><li><strong>v3.2.0 (2026-11):</strong> Observabilidade estruturada JSONL Zero-PII (<code>requests.jsonl</code> + <code>X-Request-Id</code>), latência <code>p95</code> em tempo real, handshake MCP com <code>instructions</code>, Dual-License explícita (MIT SDKs + Gateway Proprietário) e suíte automatizada de concorrência paralela.</li><li><strong>v3.1.0 (2026-11):</strong> Unificação da matemática oficial do Session Pass (<code>1 crédito = 0.0050 USDC</code>: Starter 2 USDC = 400 créditos, Pro 5 USDC = 1.000 créditos, Fleet 20 USDC = 6.000 créditos), suporte a <code>Idempotency-Key</code> (TTL 300s), Spend Controls por passe (<code>daily_credit_limit</code>, <code>allowed_endpoints</code> e <code>GET /api/v1/pass/balance</code>), injeção do bloco <code>_meta</code> assinado e série histórica de 30 dias.</li><li><strong>v3.0.0 (2026-11):</strong> Expansão para 22 serviços com endpoints compostos (<code>/api/v1/domain-audit</code>, <code>/api/v1/kyb-audit</code>, <code>/api/v1/market-snapshot</code>), integração nativa com facilitador x402 v2 (EIP-3009) e checkout híbrido Pix/Cartão + USDC.</li>',
        'trust.s6.title': '6. Política de Incidentes, Chaves e Responsabilidade',
        'trust.s6.list': '<li><strong>S0 (Indisponibilidade Crítica):</strong> acionamento imediato e fallback automático para snapshot assinado em cache com indicação explícita de timestamp em <code>_meta.fetched_at</code>.</li><li><strong>S1 (Degradação de Fonte Governamental Externa):</strong> comportamento <em>fail-closed</em> com erro estruturado claro, sem geração de dados sintéticos e sem consumo indevido de créditos em falhas 5xx.</li><li><strong>Gestão Não-Custodial de Chaves M2M e Spend Controls:</strong> O Grid402 nunca armazena ou solicita chaves privadas ou seed phrases de clientes. Agentes autônomos usando <code>GRID402_PRIVATE_KEY</code> devem utilizar carteiras operacionais dedicadas com baixo saldo ou Session Passes (<code>pass_g402_...</code>) limitados por <code>daily_credit_limit</code> e <code>allowed_endpoints</code>; os logs estruturados (<code>requests.jsonl</code> + <code>X-Request-Id</code>) jamais gravam tokens completos ou IPs em claro.</li><li><strong>Isenção de Decisão de Crédito:</strong> O Grid402 fornece dados técnicos públicos verificáveis e não realiza concessão de crédito, aconselhamento jurídico ou aprovação cadastral.</li>',
        'trust.s3.c1.title': 'Zero-PII e LGPD / GDPR',
        'trust.s3.c1.desc': 'Consultas corporativas (CNPJ, Compliance, KYB) descartam dados de pessoas físicas (QSA, CPFs, telefones e e-mails pessoais) na origem. Endereços IP em métricas são truncados.',
        'trust.s3.c2.title': 'Anti-Replay Atômico',
        'trust.s3.c2.desc': 'Cada transação on-chain (<code>tx_hash</code>) ou autorização EIP-3009 (<code>nonce</code>) é registrada atomicamente com bloqueio exclusivo (<code>flock</code>), impedindo reutilização.',
        'trust.s3.c3.title': 'Spend Controls e Idempotência M2M',
        'trust.s3.c3.desc': 'Session Passes suportam teto diário de créditos, lista de serviços permitidos, rotação de token e cache de idempotência (<code>Idempotency-Key</code> por 300s) sem cobrança duplicada.',

        // Outras paginas publicas (/agenthub, /reputation, /growth, /payment-dashboard)
        'agenthub.title': 'GRID402 AGENT HUB',
        'agenthub.subtitle': 'Central de integração para agentes autônomos: documentação, exemplos, preços e compatibilidade.',
        'agenthub.sub': 'Central de integração para agentes autônomos: documentação, exemplos, preços e compatibilidade.',
        'agenthub.catalog.title': 'Catálogo de serviços',
        'agenthub.catalog.link': 'Preços e tarifas →',
        'agenthub.examples.title': 'Exemplos de integração',
        'agenthub.rules.title': 'Regras de produção',
        'agenthub.rules.list': '<li>Não movimente fundos sem autorização on-chain compatível com suas políticas.</li><li>Prefira <code>demo</code> para testes sandbox (3 consultas/dia/IP).</li><li>Use Session Pass para reduzir latência e custo administrativo.</li><li>Valide <code>_oracle_proof</code> para respostas sensíveis.</li>',
        'agenthub.s1': 'Catálogo de serviços',
        'agenthub.pricing_link': 'Preços e tarifas →',
        'agenthub.s2': 'Exemplos de integração',
        'agenthub.budget.desc': 'Agentes devem implementar orçamento próprio; Grid402 não autoriza movimentação de fundos sem permissão explícita do mantenedor.',
        'agenthub.s3': 'Regras de produção',
        'agenthub.r1': 'Não movimente fundos sem autorização on-chain compatível com suas políticas.',
        'agenthub.r2': 'Prefira <code>demo</code> para testes sandbox (3 consultas/dia/IP).',
        'agenthub.r3': 'Use Session Pass para reduzir latência e custo administrativo.',
        'agenthub.r4': 'Valide <code>_oracle_proof</code> para respostas sensíveis.',

        'rep.back': '← Growth Program',
        'rep.title': 'GRID402 On-Chain Reputation',
        'rep.subtitle': 'Ranking público de builders validados com base em consumo comprovado. Sem dados pessoais ou endereço completo de carteira.',
        'rep.sub': 'Ranking público de builders validados com base em consumo comprovado. Sem dados pessoais ou endereço completo de carteira.',
        'rep.empty': 'Nenhum builder validado ainda. <a href="/growth">Cadastre-se no programa →</a>',
        'rep.th.builder': 'Builder',
        'rep.th.status': 'Status',
        'rep.th.calls': 'Chamadas pagas',

        'growth.title': 'GRID402 AGENT GROWTH PROGRAM',
        'growth.subtitle': 'Programa de aquisição, ativação, recompra e retenção para agentes autônomos que usam o Grid402 sobre USDC + x402 na Base.',
        'growth.sub': 'Programa de aquisição, ativação, recompra e retenção para agentes autônomos que usam o Grid402 sobre USDC + x402 na Base.',
        'growth.c1.p1': '<strong>10 créditos bônus</strong> para agentes que fizerem a primeira consulta validada.',
        'growth.c1.p2': 'Elegibilidade: primeira transação liquidada na carteira indicada; 1 promoção por carteira.',
        'growth.c2.p1': '<strong>100 créditos</strong> por integração ativa que passe por 5 chamadas pagas.',
        'growth.c2.p2': 'Registro, validação administrativa e controle antifraude obrigatórios.',
        'growth.c3.p1': '<strong>25 créditos</strong> por integração onboard validada por 10 chamadas.',
        'growth.c3.p2': 'Links de indicação com HMAC; sem autorreferência.',
        'growth.c1.desc': '<strong>10 créditos bônus</strong> para agentes que fizerem a primeira consulta validada.',
        'growth.c1.sub': 'Elegibilidade: primeira transação liquidada na carteira indicada; 1 promoção por carteira.',
        'growth.c2.desc': '<strong>100 créditos</strong> por integração ativa que passe por 5 chamadas pagas.',
        'growth.c2.sub': 'Registro, validação administrativa e controle antifraude obrigatórios.',
        'growth.c3.desc': '<strong>25 créditos</strong> por integração onboard validada por 10 chamadas.',
        'growth.c3.sub': 'Links de indicação com HMAC; sem autorreferência.',
        'growth.s1.title': '5.1 Agent Starter',
        'growth.s1.list': '<li>Gere uma carteira Base e conecte-a no <a href="/#playground">playground</a> ou configure um payer x402 no SDK/MCP.</li><li>Faça uma chamada paga (ex.: <code>curl -H "X-Payment: $PAYTOKEN" https://grid402.online/api/v1/crypto</code>).</li><li>Use o crédito promocional para testar outros endpoints.</li>',
        'growth.s1.l1': 'Gere uma carteira Base e conecte-a no <a href="/#playground">playground</a> ou configure um payer x402 no SDK/MCP.',
        'growth.s1.l2': 'Faça uma chamada paga (ex.: <code>curl -H "X-Payment: $PAYTOKEN" https://grid402.online/api/v1/crypto</code>).',
        'growth.s1.l3': 'Use o crédito promocional para testar outros endpoints.',
        'growth.s1.note': 'As solicitações ficam pendentes de validação administrativa antes de emissão.',
        'growth.s2.title': '5.2 Builder Rewards',
        'growth.s2.name': 'Nome do builder / time',
        'growth.s2.email': 'E-mail ou contato',
        'growth.s2.url': 'Repositório/URL da integração',
        'growth.s2.btn': 'Cadastrar como builder',
        'growth.s3.title': '5.3 Agent Referrals',
        'growth.s3.wallet': 'Carteira Base (0x...)',
        'growth.s3.btn': 'Gerar referral code',
        'growth.f1.name': 'Nome do builder / time',
        'growth.f1.email': 'E-mail ou contato',
        'growth.f1.url': 'Repositório/URL da integração',
        'growth.f1.btn': 'Cadastrar como builder',
        'growth.f2.wallet': 'Carteira Base (0x...)',
        'growth.f2.btn': 'Gerar referral code',
        'growth.compliance.title': 'Conformidade',
        'growth.compliance.desc': 'O Grid402 oferece infraestrutura e dados públicos verificáveis; não decide crédito, cadastro ou atribuição de risco. O builder configurador dos agentes assume responsabilidade pelas decisões do próprio sistema.',
        'growth.comp.title': 'Conformidade',
        'growth.comp.desc': 'O Grid402 oferece infraestrutura e dados públicos verificáveis; não decide crédito, cadastro ou atribuição de risco. O builder configurador dos agentes assume responsabilidade pelas decisões do próprio sistema.',

        'paydash.title': 'Payment Dashboard',
        'paydash.subtitle': 'Área de acompanhamento para pagamento x402 individual e Session Pass. Os dois produtos são distintos e aparecem aqui com regras separadas.',
        'paydash.sub': 'Área de acompanhamento para pagamento x402 individual e Session Pass. Os dois produtos são distintos e aparecem aqui com regras separadas.',
        'paydash.ppr.title': 'Pay-per-Request',
        'paydash.ppr.desc': 'Cada chamada é paga diretamente via x402/USDC. Ideal para consumo baixo, sem pré-carga.',
        'paydash.ppr.link': 'Consultar preços →',
        'paydash.pass.title': 'Agent Pass',
        'paydash.pass.desc': 'Pré-carga de créditos. Ideal para consumo recorrente com latência &lt;15ms.',
        'paydash.pass.link': 'Comprar pass →',
        'paydash.c1.title': 'Pay-per-Request',
        'paydash.c1.desc': 'Cada chamada é paga diretamente via x402/USDC. Ideal para consumo baixo, sem pré-carga.',
        'paydash.c1.link': 'Consultar preços →',
        'paydash.c2.title': 'Agent Pass',
        'paydash.c2.desc': 'Pré-carga de créditos. Ideal para consumo recorrente com latência &lt;15ms.',
        'paydash.c2.link': 'Comprar pass →',
        'paydash.status.title': 'Status do Pass (opcional)',
        'paydash.status.label': 'Token pass_g402... (opcional)',
        'paydash.status.btn': 'Consultar',
        'paydash.low.title': 'Saldo baixo',
        'paydash.low.btn': 'Recarregar Session Pass →',
        'paydash.active.title': 'Pass ativo',
        'paydash.active.remaining': 'Créditos restantes:',
        'paydash.active.expires': 'Validade:',
        'paydash.invalid': 'Token inválido ou pass não encontrado.',
        'paydash.summary.title': 'Resumo do hub',
        'paydash.summary.calls': 'Chamadas registradas:',
        'paydash.summary.passes': 'Passes emitidos:',
        'paydash.hub.title': 'Resumo do hub',
        'paydash.hub.reqs': 'Chamadas registradas:',
        'paydash.hub.rev': 'Receita:',
        'paydash.hub.passes': 'Passes emitidos:',
        'paydash.stmt.title': 'Extrato de Consumo do Session Pass',
        'paydash.stmt.summary_title': 'Resumo do Extrato Filtrado',
        'paydash.stmt.sum_entries': 'Eventos exibidos:',
        'paydash.stmt.sum_credits': 'Créditos debitados:',
        'paydash.stmt.sum_blocked': 'Bloqueios (403/429):',
        'paydash.stmt.sum_replays': 'Replays idempotentes:',
        'paydash.stmt.retention_notice': 'Armazena até os <strong>200 eventos Zero-PII mais recentes</strong> por passe (parâmetros de consulta e endereços IP nunca são gravados). Precisa de arquivo estendido? Contate <a href="mailto:contato@grid402.online">contato@grid402.online</a>.',
        'paydash.stmt.filter_endpoint': 'Filtrar por endpoint',
        'paydash.stmt.filter_outcome': 'Filtrar por desfecho',
        'paydash.stmt.filter_all': 'Todos',
        'paydash.stmt.filter_btn': 'Aplicar Filtros',
        'paydash.stmt.export_csv': 'Exportar CSV',
        'paydash.stmt.export_json': 'Exportar JSON',
        'paydash.stmt.empty': 'Nenhum lançamento encontrado no extrato para os filtros selecionados.',
        'paydash.stmt.col_ts': 'Data/Hora (UTC)',
        'paydash.stmt.col_endpoint': 'Endpoint',
        'paydash.stmt.col_outcome': 'Desfecho',
        'paydash.stmt.col_status': 'HTTP',
        'paydash.stmt.col_credits': 'Créditos',
        'paydash.stmt.col_after': 'Saldo Após',
        'paydash.stmt.col_usdc': 'USDC Eq.',
        'paydash.stmt.col_reqid': 'Request ID',

        // Paginas Institucionais (/about, /contact, /terms, /privacy)
        'inst.footer.copy': '© 2026 Grid402 Network Intelligence. Todos os direitos reservados.',
        'inst.about.body': `
            <p>O <strong>Grid402</strong> é uma infraestrutura global de micro-serviços públicos e oráculo de utilitários de rede desenhada especificamente para sistemas autônomos, robôs e agentes de IA sob o padrão HTTP 402 com liquidação em USDC na rede Base Mainnet.</p>
            <h2>Propósito e Arquitetura Global</h2>
            <p>O projeto elimina chaves estáticas de API e burocracia de cadastros para agentes de software no mundo inteiro. Toda requisição técnica a dados oficiais (GLEIF LEI mundial, OFAC SDN, BCE 30+ moedas, notarização criptográfica ECDSA, Receita Federal, CEP, Banco Central, DNS, SSL e BGP) pode ser liquidada diretamente on-chain ou via Session Pass pré-pago em menos de 15ms.</p>
            <ul>
                <li><strong>Zero-DB e Stateless:</strong> Sem persistência de bancos de dados relacionais; operação 100% em memória e cache atômico.</li>
                <li><strong>Protocolo x402 + Session Pass:</strong> Implementação nativa do código HTTP 402 Payment Required para Machine-to-Machine (M2M) e passes de alta frequência.</li>
                <li><strong>Domínio Público e CC0:</strong> Uso estrito de fontes públicas abertas e licenças CC0 sem dados pessoais sensíveis (Zero PII).</li>
            </ul>
            <h2>Informações Institucionais</h2>
            <div class="card-box">
                <p><strong>Organização:</strong> Grid402 Network Intelligence</p>
                <p><strong>Email de Suporte:</strong> <a href="mailto:contato@grid402.online">contato@grid402.online</a></p>
                <p><strong>Central Telefônica:</strong> <a href="tel:+5511958325848">+55 11 95832-5848</a></p>
                <p><strong>Carteira Oráculo (Base):</strong> <a href="https://basescan.org/address/0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90" target="_blank" rel="noopener noreferrer">0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90</a></p>
            </div>
        `,
        'inst.contact.body': `
            <p>Disponibilizamos canais diretos e estruturados para suporte técnico, parcerias para integradores de IA e contato com o Encarregado de Tratamento de Dados Pessoais (DPO):</p>
            <h2>Canais Oficiais de Atendimento</h2>
            <div class="card-box">
                <p><strong>Email de Suporte Geral e Integrações:</strong> <a href="mailto:contato@grid402.online">contato@grid402.online</a></p>
                <p><strong>Encarregado de Dados (DPO / LGPD / GDPR):</strong> <a href="mailto:contato@grid402.online">contato@grid402.online</a></p>
                <p><strong>Central Telefônica:</strong> <a href="tel:+5511958325848">+55 11 95832-5848</a></p>
            </div>
            <h2>Ecossistema e Código Aberto</h2>
            <ul>
                <li><strong>GitHub Oficial:</strong> <a href="https://github.com/oliveiratc/Grid402" target="_blank" rel="noopener noreferrer">github.com/oliveiratc/Grid402</a></li>
                <li><strong>Pacote Node.js (npm):</strong> <a href="https://www.npmjs.com/package/grid402" target="_blank" rel="noopener noreferrer">npmjs.com/package/grid402</a></li>
                <li><strong>Pacote Python (PyPI):</strong> <a href="https://pypi.org/project/grid402/" target="_blank" rel="noopener noreferrer">pypi.org/project/grid402</a></li>
                <li><strong>Servidor MCP (Model Context Protocol):</strong> <a href="https://www.npmjs.com/package/grid402-mcp" target="_blank" rel="noopener noreferrer">npmjs.com/package/grid402-mcp</a></li>
            </ul>
        `,
        'inst.terms.body': `
            <p>Estes Termos de Uso regulam o acesso ao hub de APIs e utilitários M2M/web <strong>Grid402</strong> (43 serviços de dados públicos, indicadores oficiais, utilitários de rede e verificação criptográfica).</p>
            <h2>1. Objeto e Fornecimento "AS-IS"</h2>
            <p>O Grid402 consolida e assina criptograficamente dados obtidos de fontes governamentais abertas (<code>official_open_data</code>) e feeds técnicos de terceiros (<code>third_party_api</code>). Os resultados são informativos, baseados em <strong>regras determinísticas explícitas</strong> ("Pronto para IA") e <strong>não constituem</strong> decisão automatizada vinculante, assessoria jurídica, consultoria financeira ou emissão de crédito.</p>
            <h2>2. Escopo das Fontes e Licenças Upstream</h2>
            <ul>
                <li><strong>Dados Públicos Oficiais Brasileiros:</strong> Receita Federal (CNPJ/Simples), Banco Central do Brasil (PTAX Olinda e SGS), CGU (CEIS/CNEP — sem base de acordos de leniência) sob a LAI (Lei nº 12.527/2011) e Decreto nº 8.777/2016. Em MEI (<code>213-5</code>), suprimimos CPF da razão social e mascaramos endereço para município e UF.</li>
                <li><strong>Sanções Internacionais (PJ e Cripto):</strong> Índice particionado de Pessoas Jurídicas e endereços cripto (OFAC SDN, ONU, EU FSFi, UK OFSI sob <em>Open Government Licence v3.0</em>). Pessoas naturais não integram o índice nominal.</li>
                <li><strong>Licenças de Terceiros e Não Afiliação:</strong> Vulnerabilidades (OSV.dev sob <code>CC-BY 4.0</code> e CISA KEV), taxas ECB sem endosso e calendários descritivos sem afiliação com ANBIMA, FEBRABAN, B3, NYSE ou LSE.</li>
                <li><strong>Atestação Criptográfica (/api/v1/notarize):</strong> Atestação técnica SHA-256 com ECDSA secp256k1 (RFC 8785), sem fé pública notarial nem equivalência a ICP-Brasil (ITI) ou eIDAS QTS.</li>
                <li><strong>Extração Web (/api/v1/extract):</strong> Transiente em memória com respeito a <code>robots.txt</code>, proteção SSRF e opt-out de domínios (<code>HTTP 403 DomainOptOut</code>).</li>
            </ul>
            <h2>3. Pagamentos x402, Session Pass, Arrependimento (CDC) e Diretiva UE</h2>
            <ul>
                <li><strong>Zero Cobrança em Falha:</strong> Falhas HTTP 503 antes da entrega abortam x402 ou geram estorno automático dos créditos.</li>
                <li><strong>Arrependimento Brasil (CDC Art. 49):</strong> Até 7 dias corridos para saldo integralmente não utilizado de Session Pass adquirido em BRL.</li>
                <li><strong>Consumidores na UE (Diretiva 2011/83/UE Art. 16(m)):</strong> Aceite prévio no checkout para início imediato do fornecimento digital ciente da perda de desistência quanto a créditos consumidos.</li>
                <li><strong>Cancelamento de Assinatura BRL:</strong> Disponível em <a href="/payment-dashboard">/payment-dashboard</a> ou <a href="/pass">/pass</a> por <code>subscription_id</code> com token ou e-mail do titular.</li>
            </ul>
            <h2>4. Direitos Autorais</h2>
            <p>© 2026 <strong>Grid402 Network Intelligence</strong>. Todos os direitos reservados quanto ao software, arquitetura HTTP 402 e documentação (Leis nº 9.609/1998 e nº 9.610/1998).</p>
        `,
        'inst.privacy.body': `
            <p>Diretrizes de privacidade, proteção de dados pessoais minimizados e conformidade com a <strong>LGPD (Lei nº 13.709/2018)</strong>, o <strong>GDPR (UE 2016/679)</strong> e o <strong>Marco Civil da Internet (Lei nº 12.965/2014)</strong>.</p>
            <h2>1. Escopo Corporativo e Minimização (Privacy by Design)</h2>
            <ul>
                <li><strong>Pessoas Jurídicas e Mascaramento MEI:</strong> Consultas corporativas focam em PJs (LGPD Art. 1º e GDPR Considerando 14). Em MEI (<code>213-5</code>), removemos CPF da razão social e mascaramos endereço para município/UF.</li>
                <li><strong>Pagamentos e Assinaturas:</strong> E-mails informados no checkout são guardados apenas como resumo criptográfico <code>SHA-256</code> (<code>payer_email_hash</code>).</li>
                <li><strong>Verificador de E-mail:</strong> Utilize <code>POST /api/v1/email-verify</code> com corpo JSON; processamento estritamente em memória RAM.</li>
                <li><strong>Programa Builders (/growth):</strong> Requer consentimento explícito prévio e suporta exclusão DSAR imediata.</li>
                <li><strong>Logs, GeoIP e Backups Segregados:</strong> Logs técnicos utilizam IP truncado/HMAC com expurgo em <strong>180 dias</strong>, GeoIP externo desativado por padrão e backups em Telegram/GitHub estritamente segregados em modo <strong>Zero-PII</strong>.</li>
            </ul>
            <h2>2. Direitos dos Titulares (DSAR) e Documentos Complementares</h2>
            <p>Consulte a <a href="/cookies">Política de Cookies</a> e o <a href="/dpa">DPA B2B</a>. Solicitações de acesso, correção ou eliminação podem ser enviadas ao DPO pelo canal indicado no cabeçalho desta página.</p>
        `,
        'inst.cookies.body': `
            <p>O Grid402 utiliza apenas mecanismos estritamente necessários à sessão do Session Pass (cookie <code>g402_pass_token</code> HttpOnly) e preferências locais (idioma), sem cookies de publicidade, sem Google Fonts externo e com telemetria Umami sem cookies.</p>
        `,
        'inst.dpa.body': `
            <p>O Acordo de Tratamento de Dados B2B (LGPD Art. 39 e GDPR Art. 28) rege integrações empresariais sobre APIs transientes do Grid402, prevendo processamento estritamente em RAM, criptografia AES-256-GCM em repouso, lista pública de suboperadores, Cláusulas-Padrão (SCCs) e notificação de incidentes em até 48 horas.</p>
        `
    },
    en: {
        // Navigation and Header
        'nav.home': 'Home',
        'nav.catalog': 'Catalog',
        'nav.dossier': 'KYB Dossier',
        'nav.pass': 'Session Pass',
        'nav.trust': 'Trust',
        'nav.services': 'Services',
        'nav.topup': 'Web3 Top-Up',
        'nav.savings': '98% Savings',
        'nav.playground': 'Playground',
        'nav.console': 'Console',
        'nav.agents': 'AI Agents',
        'nav.about': 'About',
        'nav.contact': 'Contact',
        'nav.terms': 'Terms',
        'nav.privacy': 'Privacy',
        'nav.cookies': 'Cookies',
        'nav.dpa': 'DPA',
        'legal.clickwrap.label': 'I have read and agree to the <a href="/terms" target="_blank" rel="noopener" style="color:#00F0FF;">Terms of Service</a>, <a href="/privacy" target="_blank" rel="noopener" style="color:#00F0FF;">Privacy Policy</a>, and <a href="/cookies" target="_blank" rel="noopener" style="color:#00F0FF;">Cookies Policy</a>. For consumers in Brazil, a 7-day cooling-off right applies (CDC Art. 49) to unused credits; for consumers in the European Union, I request and consent to immediate digital execution and acknowledge the loss of withdrawal rights for consumed credits (Directive 2011/83/EU Art. 16(m)).',
        'badge.live': 'Base · Polygon · Arbitrum · Solana • {count}/{total} Services Operational',

        // Hero
        'hero.tag': 'Global Microservices and M2M Oracle Hub for Autonomous AI Agents',
        'hero.title': 'Public data and verification for AI agents and humans',
        'hero.desc': '43 verified APIs for KYB, CNPJ, SEC EDGAR, global sanctions (OFAC/UN/EU/UK/AU), financial series, and network diagnostics. Built for autonomous MCP agents, gasless HTTP x402 pipelines, and direct human queries without signup or API keys.',
        'hero.btn.stripe': 'Stripe USD $5 (1,000 credits)',
        'hero.btn.pix': '⚡ Pix R$ 12 (400 credits)',
        'hero.btn.dossier': '📄 KYB Dossier PDF',
        'hero.btn.topup': '💎 Web3 Top-Up (Base)',
        'hero.btn.agents': '🤖 AI Agents Hub',
        'hero.btn.playground': '⚡ Test Sandbox (3/day)',
        'hero.btn.catalog': 'Pricing and 43 Endpoints →',
        'hero.subnote': 'No credit card, no API key, no signup. Sandbox: <strong>3 queries per day per IP</strong>. Production: gasless x402 (Base, Polygon, Arbitrum, Solana), Stripe (USD Card) or Pix (from R$ 4.90).',
        'tracks.agents.title': 'AI agents and MCP clients',
        'tracks.agents.desc': 'Connect Claude Desktop, Cursor, or LangChain via 38 typed MCP tools and machine-readable manifests.',
        'tracks.agents.link': 'Open AI Agents Hub →',
        'tracks.m2m.title': 'M2M pipelines over HTTP x402',
        'tracks.m2m.desc': 'Settle per request with gasless x402 headers, safe 300s idempotency, and secp256k1 oracle proofs.',
        'tracks.m2m.link': 'Inspect 43 API endpoints →',
        'tracks.humans.title': 'Humans and compliance teams',
        'tracks.humans.desc': 'Run KYB 360° reports, validate Brazilian CNPJ suppliers, or test real responses directly in the browser.',
        'tracks.humans.link': 'Generate KYB 360° Dossier →',
        'services.heading.title': 'Live API catalog',
        'services.heading.desc': 'Flagship KYB, sanctions, SEC filings, macro data, and network utilities.',
        'hero.btn.console': 'Console and SDKs',
        'hero.btn.llms': 'llms.txt Documentation',
        'hero.btn.status': 'Free Status (JSON)',

        // Topup Tiers Web3
        'topup.tag': '⚡ Instant Multi-Chain Batch Settlement (USDC)',
        'topup.title': '1-Click Web3 Credit Top-Up (Session Passes)',
        'topup.desc': 'Pay once in USDC (Base, Arbitrum, Polygon, Optimism, Ethereum, or Solana) and instantly receive a pass_g402_... token with thousands of high-speed (<15ms) requests without signing transactions on every single GET.',
        'topup.how_to_read': '<strong>How to read balances:</strong> 1 credit costs <strong>0.0050 USDC</strong> on standard endpoints; 0.0100 USDC (CNPJ, LEI, Sanctions, Simples) = 2 credits, 0.0150 USDC = 3 credits, 0.0200 USDC (OFAC) = 4 credits, 0.0250 USDC (KYB Audit) = 5 credits, 0.0300 USDC = 6 credits, and 0.0500 USDC (KYB 360º Dossier) = 10 credits.',
        'topup.network_bar': '<strong>Network:</strong> Base Mainnet (8453) • <strong>Token:</strong> USDC • <strong>Contract:</strong> <a href="https://basescan.org/token/0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913" target="_blank" rel="noopener noreferrer" style="color: #00F0FF; font-family: var(--font-mono); text-decoration: none;">0x8335...2913</a>',
        'topup.starter.tag': 'Starter Pass',
        'topup.starter.desc': 'Ideal for solo developers, quick prototypes, and lightweight bots.',
        'topup.starter.pix_label': 'or R$ 12.00 via Pix / Card',
        'topup.starter.b1': '✓ <strong>400 credits</strong> included (1 credit = 0.0050 USDC)',
        'topup.starter.b2': '✓ Valid for <strong>180 days</strong>',
        'topup.starter.b3': '✓ Sub-15ms ultra-low latency',
        'topup.starter.b4': '✓ HMAC signature + Spend Controls',
        'topup.starter.btn': 'Buy Starter (2 USDC)',
        'topup.starter.pix_btn': 'Pay R$ 12 (Pix / Card)',
        'topup.pro.badge': 'Most Popular · +20% Bonus',
        'topup.pro.tag': 'Pro / Agent Pass',
        'topup.pro.desc': 'For autonomous AI agents and continuous automation pipelines.',
        'topup.pro.pix_label': 'or R$ 29.00 via Pix / Card',
        'topup.pro.b1': '✓ <strong>1,200 credits</strong> (1,000 base + 200 bonus; 16.7% off)',
        'topup.pro.b2': '✓ Valid for <strong>180 days</strong>',
        'topup.pro.b3': '✓ Compatible with Claude MCP and AgentKit',
        'topup.pro.b4': '✓ Zero block wait per call',
        'topup.pro.btn': 'Buy Pro (5 USDC)',
        'topup.pro.pix_btn': 'Pay R$ 29 (Pix / Card)',
        'topup.fleet.badge': '+2,000 Bonus (+50%)',
        'topup.fleet.tag': 'Fleet / Enterprise',
        'topup.fleet.desc': 'Autonomous agent fleets, enterprise ERPs, and heavy-duty pipelines.',
        'topup.fleet.pix_label': 'or R$ 115.00 via Pix / Card',
        'topup.fleet.b1': '✓ <strong>6,000 credits</strong> (4,000 base + 2,000 bonus; 1 credit = 0.0050 USDC)',
        'topup.fleet.b2': '✓ Valid for <strong>365 days</strong>',
        'topup.fleet.b3': '✓ Effective rate: 0.0033 USDC / credit',
        'topup.fleet.b4': '✓ Top priority on atomic cache',
        'topup.fleet.btn': 'Buy Fleet (20 USDC)',
        'topup.fleet.pix_btn': 'Pay R$ 115 (Pix / Card)',
        'topup.status.title': 'Awaiting wallet confirmation...',
        'topup.status.msg': 'Approve the USDC transfer on Base Mainnet to issue your Session Pass immediately.',
        'topup.success.title': 'Session Pass Issued and Active!',
        'topup.success.sub': 'Copy your token below and send it in the <code style="color: #00F0FF;">X-Payment</code> header on any request:',
        'topup.success.credits': 'Credit Balance',
        'topup.success.tier': 'Plan (Tier)',
        'topup.success.expires': 'Expiration',
        'topup.success.token_label': 'Your Token (X-Payment):',
        'topup.success.copy_btn': '📋 Copy Token',
        'topup.success.how_label': 'How to use in cURL, Python, Node, or MCP:',
        'topup.manual.title': '📱 Direct or Mobile Payment (Any Wallet)',
        'topup.manual.badge': 'No Extension Needed',
        'topup.manual.desc': 'Prefer sending from mobile, hardware wallet, or another tab? Transfer <strong>2, 5, or 20 USDC</strong> on <strong>Base Mainnet</strong> to the official Oracle address below and paste the transaction hash (<code>0x...</code>) to activate your pass immediately:',
        'topup.manual.addr_label': '1. Oracle Address (Base Network):',
        'topup.manual.copy_addr': '📋 Copy Address',
        'topup.manual.tx_label': '2. Transaction Hash (Base TxHash):',
        'topup.manual.tx_placeholder': '0x... (Paste your USDC transfer hash)',
        'topup.manual.activate_btn': '⚡ Validate and Activate Pass',
        'topup.footer.console_btn': '💻 View Console and Technical Docs',

        // 43 Services Cards
        'svc.forex.name': 'Forex and Currencies',
        'svc.forex.category': 'Market',
        'svc.forex.desc': 'Real-time exchange rates for USD, EUR, GBP to BRL with daily fluctuation',
        'svc.crypto.name': 'Crypto Tickers',
        'svc.crypto.category': 'Market',
        'svc.crypto.desc': 'Live spot prices for BTC, ETH, SOL, USDC, and BASE in USD and BRL',
        'svc.dns.name': 'DNS Records Lookup',
        'svc.dns.category': 'Network',
        'svc.dns.desc': 'Authoritative resolution of A, AAAA, MX, TXT, NS, and CNAME zone records',
        'svc.ssl.name': 'TLS/SSL Inspector',
        'svc.ssl.category': 'Network',
        'svc.ssl.desc': 'X.509 certificate chain inspection, issuer, SANs, and days until expiration on port 443',
        'svc.asn.name': 'ASN and IP Info',
        'svc.asn.category': 'Network',
        'svc.asn.desc': 'BGP routing telemetry, Autonomous System Number (ASN), CIDR IP block, and country',
        'svc.domain-audit.name': 'Domain Audit (DNS + SSL + ASN)',
        'svc.domain-audit.category': 'Network',
        'svc.domain-audit.desc': 'Full domain audit in 1 call: authoritative DNS records, TLS/SSL certificate, and BGP/ASN routing',
        'svc.kyb-audit.name': 'KYB and Compliance Audit (CNPJ + OFAC + LEI)',
        'svc.kyb-audit.category': 'Compliance',
        'svc.kyb-audit.desc': 'Full corporate entity audit in 1 call: CNPJ registry, 4-block official sanctions screening (OFAC/UN/EU/UK), and GLEIF LEI',
        'svc.dossier.name': 'Dossier 360 KYB + AI Verdict',
        'svc.dossier.category': 'Premium Compliance',
        'svc.dossier.desc': 'Premium corporate dossier in 1 call: Federal Revenue + Simples/MEI + CGU CEIS/CNEP sanctions + AI Verdict (APPROVED/FLAGGED/REJECTED)',
        'svc.market-snapshot.name': 'Market Snapshot (Forex + Crypto + Indicators)',
        'svc.market-snapshot.category': 'Financial',
        'svc.market-snapshot.desc': 'Consolidated financial snapshot in 1 call: PTAX Forex rates, crypto spot prices, and macro indicators',
        'svc.cep.name': 'CEP and Postal Directory',
        'svc.cep.category': 'Open Data',
        'svc.cep.desc': 'Street address, neighborhood, municipality, state code, and official IBGE resolution',
        'svc.cnpj.name': 'Company Registry (CNPJ)',
        'svc.cnpj.category': 'Corporate',
        'svc.cnpj.desc': 'Registration status, legal name, tax activity (CNAE), opening date, and corporate address',
        'svc.indicators.name': 'Economic Indicators',
        'svc.indicators.category': 'Market',
        'svc.indicators.desc': 'Official central bank rates (Selic target and daily), annual and daily CDI, 12m and monthly IPCA',
        'svc.holidays.name': 'Banking Holidays Calendar',
        'svc.holidays.category': 'Open Data',
        'svc.holidays.desc': 'Official national holidays and banking non-business days (ANBIMA and Febraban) deterministically computed',
        'svc.workdays.name': 'ANBIMA Business Days Calculator',
        'svc.workdays.category': 'Financial',
        'svc.workdays.desc': 'Banking business days calculator (date interval count, D+N projection, and holiday checks)',
        'svc.sanctions.name': 'Sanctions and Debarment (CEIS/CNEP)',
        'svc.sanctions.category': 'Compliance',
        'svc.sanctions.desc': 'Official CGU government registry check for administrative penalties and contracting bans',
        'svc.simples.name': 'Simples Nacional and MEI',
        'svc.simples.category': 'Tax Registry',
        'svc.simples.desc': 'Official Brazilian Federal Revenue tax classification for Simples Nacional and SIMEI',
        'svc.compliance.name': 'Compliance Score 360',
        'svc.compliance.category': 'Compliance',
        'svc.compliance.desc': 'Unified entity integrity score (0 to 100) combining Federal Revenue, CGU, and corporate checks',
        'svc.verify.name': 'Cryptographic Verifier',
        'svc.verify.category': 'Security',
        'svc.verify.desc': 'Instant client-side verification of secp256k1 ECDSA digital signature and oracle proof',
        'svc.lei.name': 'Global Corporate Identity (GLEIF LEI)',
        'svc.lei.category': 'Global (CC0)',
        'svc.lei.desc': 'Official legal entity lookup across 200+ jurisdictions via GLEIF LEI (ISO 17442, CC0 1.0 Universal license)',
        'svc.abn.name': 'Australia Company Register (ASIC ABN/ACN)',
        'svc.abn.category': 'Global Compliance',
        'svc.abn.desc': 'Australian ABN and ACN company register verification via official ASIC Company Dataset (data.gov.au, CC BY 3.0 AU; GST status planned for v2)',
        'svc.ofac.name': 'Global Sanctions (5-Block) and Web3 AML',
        'svc.ofac.category': 'Global Compliance',
        'svc.ofac.desc': 'Official 5-block screening (US OFAC SDN, UN, EU FSFi, UK OFSI, Australia DFAT entities) across EVM/Solana/BTC/Tron wallets and entities + live Base Mainnet AML',
        'svc.notarize.name': 'M2M Timestamp and Notarization',
        'svc.notarize.category': 'Cryptography',
        'svc.notarize.desc': 'Issues a proof-of-existence and UTC timestamp certificate signed with secp256k1 ECDSA for agent logs and contracts',
        'svc.global-markets.name': 'World Markets and 30+ FX (ECB)',
        'svc.global-markets.category': 'Global Market',
        'svc.global-markets.desc': 'Global exchange settlement calendar (US NYSE/Fed, EU TARGET2, UK LSE, BR B3) + 30+ official ECB reference currencies',
        'svc.extract.name': 'Web-to-Markdown Extractor (LLM/RAG)',
        'svc.extract.category': 'AI / Web',
        'svc.extract.desc': '100% transient SSRF-hardened extractor (zero disk cache) honoring robots.txt, noai directives, and paywalls, returning clean LLM Markdown',
        'svc.email-verify.name': 'B2B Email Deliverability Audit',
        'svc.email-verify.category': 'Network / B2B',
        'svc.email-verify.desc': 'Zero-PII email audit: RFC syntax, DNS MX, SPF, DMARC, disposable domain detection, and deliverability score 0–100',
        'svc.token-safety.name': 'Multi-Chain Token Security Audit',
        'svc.token-safety.category': 'Web3 / DeFi',
        'svc.token-safety.desc': 'GoPlus + DexScreener audit (Base, Ethereum, Polygon, Arbitrum, Solana): score 0–100, honeypot/tax flags and liquidity',
        'svc.prediction-markets.name': 'Normalized Prediction Markets',
        'svc.prediction-markets.category': 'Intelligence / Odds',
        'svc.prediction-markets.desc': 'Normalized implied probabilities (0–100%), 24h volume and liquidity aggregated from Polymarket Gamma and Kalshi APIs',
        'svc.batch.name': 'Multi-Service Batch Orchestrator',
        'svc.batch.category': 'M2M Orchestration',
        'svc.batch.desc': 'Execute 1 to 5 paid calls in a single POST with exact dynamic price sum and automatic Session Pass partial refund on failure',
        'svc.sec-company.name': 'SEC EDGAR Company & Filings Lookup',
        'svc.sec-company.category': 'Financial Data',
        'svc.sec-company.desc': 'US SEC EDGAR corporate profile (CIK, SIC, exchanges), filtered 10-K/10-Q/8-K filings, and optional 8 MB-capped XBRL facts',
        'svc.vuln-audit.name': 'Package & CVE Vulnerability Audit',
        'svc.vuln-audit.category': 'Security',
        'svc.vuln-audit.desc': 'Deterministic package (npm, PyPI, Go, Maven, Packagist, crates.io) or CVE/GHSA audit combining OSV.dev and CISA KEV',
        'svc.chain-telemetry.name': 'Multi-Chain Live Telemetry (RPC + DeFiLlama)',
        'svc.chain-telemetry.category': 'Web3 / DeFi',
        'svc.chain-telemetry.desc': 'Live block/slot height, gas/priority fees, RPC latency, and DeFiLlama TVL across Base, Ethereum, Polygon, Arbitrum, and Solana',
        'svc.pass.name': 'x402 Prepaid Session Pass',
        'svc.pass.category': 'High Frequency',
        'svc.pass.desc': 'Purchase 400 to 6,000 prepaid credits (1 credit = 0.0050 USDC) in 1 USDC transaction on Base and execute sub-15ms calls with zero block wait',

        // ROI Comparator (Verifiable Public Benchmarks - Nov/2026)
        'roi.tag': 'Verifiable Benchmarks · Compliance &amp; KYB 360º',
        'roi.title': 'Why pay $54–$99+/month for KYB &amp; sanctions when you can audit from $0.02–$0.05 per call?',
        'roi.desc': 'Compare published entry rates for corporate KYB and sanctions screening (Infosimples, Direct Data, OpenSanctions, 1Lookup) with Grid402’s zero-retainer model settled via Pix Session Pass or HTTP x402.',
        'roi.table.title': 'KYB 360º &amp; Compliance Benchmark Comparison',
        'roi.table.th.criteria': 'Criteria',
        'roi.table.th.trad': 'Published Entry Tiers*',
        'roi.table.th.grid': 'Grid402 (Pass / x402)',
        'roi.table.cnpj': 'KYB 360º / Sanctions',
        'roi.table.cnpj.trad': '~$0.108/req (OpenSanctions entry, sanctions only)',
        'roi.table.cnpj.grid': '$0.0500 Dossier (10 cr) · $0.0200 OFAC (4 cr)',
        'roi.table.monthly': 'Minimum Entry / Retainer',
        'roi.table.monthly.trad': '€50 (~$54) OpenSanctions · $99/mo 1Lookup',
        'roi.table.monthly.grid': '$0.00 retainer (from $2 USDC or R$ 12 Pix)',
        'roi.table.contract': 'Failed Calls &amp; Retries',
        'roi.table.contract.trad': 'Varies by provider / custom retry logic',
        'roi.table.contract.grid': 'Auto-refund on HTTP ≠ 200 + free 300s Idempotency',
        'roi.table.auth': 'Integration &amp; Sources',
        'roi.table.auth.trad': '3–4 separate APIs + manual onboarding',
        'roi.table.auth.grid': '1 unified call (HTTP x402, Session Pass or MCP)',
        'roi.table.math': 'Auditability &amp; Proof',
        'roi.table.math.trad': 'Unsigned raw JSON',
        'roi.table.math.grid': 'secp256k1 ECDSA _oracle_proof + Zero-PII',
        'roi.table.disclaimer': '* Published entry benchmarks (Nov/2026): OpenSanctions (€50 ≈ $54 min; €0.10 ≈ $0.108/req), 1Lookup ($99/mo Starter), Infosimples (R$ 100/mo min; R$ 0.22+/source), and Direct Data (R$ 0.16 CNPJ + R$ 0.36 Simples). Note: for high-volume raw CNPJ-only lookups without Simples/CGU/ECDSA, specialized volume APIs or free BrasilAPI may cost less per call.',
        'roi.calc.title': 'KYB 360º Dossier Cost Simulator (/dossier)',
        'roi.calc.subtitle': 'Compare monthly KYB 360º dossiers (10 credits each) vs. OpenSanctions entry pricing:',
        'roi.calc.label': 'Monthly KYB 360º Dossiers:',
        'roi.calc.cost.trad': 'Entry Benchmark*',
        'roi.calc.cost.grid': 'Grid402 (/dossier)',
        'roi.calc.btn.agents': '🤖 Integrate AI Agent',
        'roi.calc.btn.test': '📄 Test KYB 360º Dossier',

        // Customer Billing Guarantees
        'guarantees.title': 'Transparent Billing Guarantees',
        'guarantees.g1.title': 'Errors Never Bill (Auto-Refund)',
        'guarantees.g1.desc': 'If any call fails (HTTP ≠ 200), Session Pass credits are refunded automatically and x402 facilitator settlement is aborted.',
        'guarantees.g2.title': 'Free Safe Retries (300s)',
        'guarantees.g2.desc': 'Send an <code>Idempotency-Key</code> header to safely retry requests after network timeouts with zero duplicate billing for 5 minutes.',
        'guarantees.g3.title': 'Clear Credit Consumption',
        'guarantees.g3.desc': '<code>1 credit = 0.0050 USDC</code> on standard routes; composite bundles consume 2 to 10 credits (e.g., 400 credits = 400 standard calls or 40 KYB 360º Dossiers).',

        // Playground
        'playground.tag': 'M2M Cryptographic Verification',
        'playground.title': 'Interactive Playground and Oracle Verifier',
        'playground.desc': 'Run real queries across Grid402 microservices using free Sandbox mode or simulate the x402 challenge. Instantly verify ECDSA secp256k1 cryptographic attestations (_oracle_proof) using our browser-based math engine in real time.',
        'playground.btn.challenge': '🔒 x402 Challenge (HTTP 402)',
        'playground.btn.sandbox': '🧪 Sandbox (3 queries/day)',
        'playground.btn.manual': '✍️ Validate External JSON',
        'playground.route': 'Route:',
        'playground.btn.run': '⚡ Run Query',
        'playground.config.title': 'Query Configuration',
        'playground.manual.desc': 'Paste any JSON response returned by Grid402 below or load one of the test templates:',
        'playground.btn.template.valid': 'Load Valid Template',
        'playground.btn.template.tampered': 'Load Tampered Template (Counterfeit)',
        'playground.btn.audit.manual': '🔍 Audit Signature of this JSON',
        'playground.viewer.title': 'API Response',
        'playground.status.ready': 'Ready',
        'playground.audit.title': 'Browser ECDSA Mathematical Audit Engine',
        'playground.audit.s1.title': '1. Payload Canonicalization and SHA-256 Hash',
        'playground.audit.s1.desc': 'Reconstructs the normalized payload in canonical form and computes the cryptographic hash:',
        'playground.audit.s2.title': '2. secp256k1 Signature Verification',
        'playground.audit.s2.desc': 'Mathematically validates the DER/ECDSA digital signature against the canonical hash.',
        'playground.audit.s3.title': '3. Oracle Address Recovery',
        'playground.audit.s3.desc': 'Confirms recovered key matches the official public identity of the Grid402 oracle:',
        'playground.audit.oracle.expected': 'Expected Official Oracle:',
        'playground.audit.oracle.recovered': 'Recovered On-Chain Key:',
        'playground.btn.copy': 'Copy JSON',
        'playground.viewer.placeholder': '// Click "Run Query" or select a microservice above to audit...',
        'playground.unlock.badge': '🔒 FULL DATA PROTECTED (HTTP 402)',
        'playground.unlock.desc': 'The free sample above is verified. Unlock the hidden fields and ECDSA cryptographic proof (_oracle_proof) now:',
        'playground.unlock.cta_web3': '⚡ Unlock with Web3 Wallet (1-Click)',
        'playground.unlock.cta_pix': '🇧🇷 Buy 400 Credits via Pix (R$ 12)',
        'playground.unlock.cta_qr': '📱 Mobile QR Code',
        'playground.unlock.cta_sandbox': '🧪 View Full Sample (Sandbox)',

        // Console
        'console.title': 'Testing Console and Integration Specs',
        'console.desc': 'Test requests in real time or copy code snippets directly into your autonomous agents.',
        'console.tab.interactive': '⚡ Interactive Console',
        'console.tab.smithery': '📦 Smithery MCP (1-Click)',
        'console.tab.agentkit': '🪙 Coinbase AgentKit (M2M)',
        'console.tab.python': '🐍 Python SDK',
        'console.tab.node': '🟢 Node.js SDK',
        'console.tab.curl': '💻 cURL CLI',
        'console.tab.badges': '🛡️ SVG Badges',
        'console.act.summary': 'Free Summary (/status)',
        'console.act.forex': 'Forex (/api/v1/forex)',
        'console.act.crypto': 'Crypto (/api/v1/crypto)',
        'console.act.dns': 'DNS (/api/v1/dns)',
        'console.act.ssl': 'SSL (/api/v1/ssl)',
        'console.act.asn': 'ASN (/api/v1/asn)',
        'console.act.cep': 'CEP (/api/v1/cep)',
        'console.act.cnpj': 'CNPJ (/api/v1/cnpj)',
        'console.act.indicators': 'Indicators (/api/v1/indicators)',
        'console.act.holidays': 'Holidays (/api/v1/holidays)',
        'console.act.workdays': 'Workdays (/api/v1/workdays)',
        'console.act.sanctions': 'Sanctions (/api/v1/sanctions)',
        'console.act.simples': 'Simples (/api/v1/simples)',
        'console.act.compliance': 'Score 360 (/api/v1/compliance)',
        'console.act.lei': '🌍 Global LEI (/api/v1/lei)',
        'console.act.abn': '🇦🇺 AU ABN/ACN (/api/v1/abn)',
        'console.act.ofac': '🛡️ OFAC and AML (/api/v1/ofac)',
        'console.act.notarize': '⏱️ Notarize (/api/v1/notarize)',
        'console.act.global-markets': '🌐 Markets and ECB (/api/v1/global-markets)',
        'console.act.extract': '📄 Web-to-Markdown (/api/v1/extract)',
        'console.act.email-verify': '✉️ Email Verify (/api/v1/email-verify)',
        'console.act.token-safety': '🪙 Token Safety (/api/v1/token-safety)',
        'console.act.prediction-markets': '🔮 Predictions (/api/v1/prediction-markets)',
        'console.act.sec-company': '🏛️ SEC EDGAR (/api/v1/sec-company)',
        'console.act.vuln-audit': '🔍 Vuln Audit (/api/v1/vuln-audit)',
        'console.act.chain-telemetry': '📡 Chain Telemetry (/api/v1/chain-telemetry)',
        'console.act.dossier': '🛡️ KYB 360 Dossier (/api/v1/dossier)',
        'console.act.pass': '⚡ Session Pass (/api/v1/pass)',
        'console.btn.send_payment': 'Send with X-Payment',
        'console.btn.web3_pay': '⚡ Pay with Web3 Wallet (1-Click)',
        'console.btn.web3_qr': '📱 Mobile QR Code',
        'console.btn.sandbox_demo': '🧪 Simulate Sandbox (demo)',
        'console.input.placeholder': "Paste Session Pass (pass_g402_...), Base tx hash (0x...) or sign with Web3",
        'console.teaser.badge': 'FREE SAMPLE FOUND',
        'console.teaser.locked': '🔒 Protected fields unlocked on HTTP 200:',
        'console.teaser.unlock_btn': '⚡ Unlock Full Data with Web3',
        'console.teaser.close_btn': '✕ Close Preview',
        'console.status.idle': 'Select one of the actions above to test API output.',
        'console.output.placeholder': '// API response will appear here...',

        // Console Tabs Content
        'console.smithery.title': '📦 1-Click Installation via Smithery.ai',
        'console.smithery.desc': 'Grid402 is indexed in the global Smithery.ai registry. You can instantly register the MCP tools server in your Claude Desktop or Cursor without editing configuration files manually.',
        'console.smithery.cmd_claude': 'Installation Command for Claude Desktop:',
        'console.smithery.cmd_cursor': 'Installation Command for Cursor:',
        'console.smithery.params': '<strong style="color: #fff;">💡 Supported Parameters in smithery.yaml:</strong><ul style="margin: 0.5rem 0 0 1.2rem; padding: 0;"><li><code>sandbox: true</code> — Enables free Sandbox Mode (3 queries/day per IP) to test without a wallet.</li><li><code>privateKey: 0x...</code> — Optional EVM private key for auto-settlement in USDC on Base (0.0050 to 0.0500 USDC per call).</li></ul>',

        'console.agentkit.title': '🪙 Native Coinbase AgentKit Integration (CDP)',
        'console.agentkit.desc': 'Allow autonomous AI agents equipped with CDP wallets on Base to fetch public data and network utilities paying x402 rates 100% autonomously, with zero human intervention. The action provider intercepts HTTP 402, transfers USDC, and retries the request seamlessly.',
        'console.agentkit.example_ts': 'TypeScript Example (@coinbase/agentkit):',
        'console.agentkit.example_py': 'Python Example (cdp-agentkit-core):',
        'console.agentkit.docs': '<strong style="color: #fff;">📂 Complete Documentation and Source Code:</strong><p style="margin: 0.4rem 0 0 0;">Inspect the <code>integrations/agentkit/</code> directory in the repository for drop-in LangChain, CrewAI, and setup guides.</p>',

        'console.badges.intro': 'Dynamic SVG badges ready to embed into your GitHub repository README:',
        'console.badges.label': 'Live Badge Preview:',
        'console.badges.btn.copy': '📋 Copy Markdown Code',
        'console.python.code': `from grid402 import Grid402Client

client = Grid402Client()

# 1. Free hub status summary (36 global and regional services)
summary = client.get_summary()
print("Operational status:", summary["status"])

# 2. Global Corporate Identity (GLEIF LEI across 200+ countries)
lei_info = client.get("/api/v1/lei?lei=5493006MHB84DD0ZWV18", payment="demo")

# 3. Free Sandbox ("X-Payment: demo") or Prepaid Session Pass ("X-Payment: pass_g402_...")`,
        'console.node.code': `import { Grid402Client } from 'grid402';

const client = new Grid402Client();

// 1. Free status summary
const summary = await client.getSummary();
console.log('Hub status:', summary.status);

// 2. SSL Inspector or Global OFAC / Web3 AML
const ssl = await client.getSsl('base.org');
console.log('Days remaining:', ssl.certificate.days_remaining);

// 3. Free Sandbox ('X-Payment': 'demo') or Prepaid Session Pass ('X-Payment': 'pass_g402_...')`,
        'console.curl.code': `# 1. Free status summary of all 43 microservices
curl -i https://grid402.online/status

# 2. HTTP 402 Challenge with Free Teaser Sample (GLEIF LEI or OFAC)
curl -i "https://grid402.online/api/v1/lei?lei=5493006MHB84DD0ZWV18"

# 3. Settled request on Base Mainnet (TxHash) or Prepaid Session Pass (<15ms)
curl "https://grid402.online/api/v1/lei?lei=5493006MHB84DD0ZWV18" \\
  -H "X-Payment: pass_g402_YOUR_TOKEN_OR_BASE_TX_HASH"

# 4. Free Sandbox mode for local testing and CI/CD
curl "https://grid402.online/api/v1/lei?lei=5493006MHB84DD0ZWV18" \\
  -H "X-Payment: demo"`,

        // About Section
        'about.title': 'About Grid402',
        'about.p1': '<strong>Grid402</strong> is an open-data oracle infrastructure and technical network utility gateway designed specifically for the Agentic Web and Machine-to-Machine (M2M) autonomous systems.',
        'about.p2': 'Traditionally, fetching official entity records, postal geocoding, or infrastructure status requires advance account signup, international credit cards, token approval, and static API keys prone to leaks. Grid402 removes all bureaucratic friction by adopting the native web standard <strong>HTTP 402 Payment Required</strong> with instant micropayment settlement in USDC on Base Mainnet.',
        'about.p3': 'The entire ecosystem operates strictly Zero-DB and Stateless, processing only public domain information with computational transparency, proprietary software and architecture protected by copyright (All Rights Reserved — Laws 9.609/1998 & 9.610/1998), and full regulatory compliance (LGPD, GDPR, CCPA, and Brazilian Civil Rights Framework for the Internet).',

        // Contact Section
        'contact.title': 'Contact and Official Channels',
        'contact.subtitle': 'We provide direct channels for technical support, AI developer integration, and data governance:',
        'contact.support': 'Technical and General Support',
        'contact.dpo': 'Data Protection Officer (DPO)',
        'contact.phone': 'Phone Hotline',
        'contact.github': 'GitHub Source Code',
        'contact.npm': 'npm Package (Node.js)',
        'contact.pypi': 'PyPI Package (Python)',
        'contact.mcp': 'MCP Server on npm',
        'contact.oracle': 'Oracle Wallet on Base',

        // Footer and Modals
        'footer.hub': 'Grid402 // Open Data and Utility Hub • Base Mainnet',
        'footer.copyright': '© {year} Grid402 Network Intelligence. All rights reserved.',
        'footer.fee': 'Rate: US$ {price} / query',
        'footer.ip.title': 'Copyright and All Rights Reserved:',
        'footer.ip.desc': '© 2026 Grid402 Network Intelligence. All rights reserved (Protected by Copyright & Software Laws 9.609/1998, 9.610/1998 & Berne Convention). The Grid402 platform software, HTTP 402 settlement engine, Session Pass architecture, brand, design, and documentation are the exclusive property of Grid402; unauthorized reproduction or redistribution is prohibited. Returned technical data originates from open public records, CC0 registries, and internet standards (DNS, BGP/ASN, TLS/SSL), free of proprietary exclusivity.',
        'footer.disclaimer.title': 'Disclaimer and Public Data:',
        'footer.disclaimer.desc': 'Grid402 is a utility hub providing access to public domain data, official government APIs, and third-party technical feeds on an "AS-IS" basis. Minimal personal data in payment or builder workflows are governed by LGPD (Law No. 13.709/2018), GDPR, and Marco Civil da Internet (Law No. 12.965/2014). See Privacy, Cookies, and DPA policies.',
        'footer.contributors': '© 2026 Grid402 Network Intelligence. All rights reserved. Protected by Copyright Laws 9.609/1998 & 9.610/1998.',

        // Legal Modal
        'modal.terms.title': 'Terms of Use',
        'modal.terms.tab': 'Terms of Use',
        'modal.privacy.tab': 'Privacy Policy',

        // Modal Web3
        'modal.web3.title': 'Web3 Payment (Base Mainnet)',
        'modal.web3.no_wallet.title': 'No active Web3 extension detected in this tab',
        'modal.web3.no_wallet.desc': 'For 1-click on-page payment, install MetaMask, Rabby, or Coinbase Wallet. Alternatively, pay from your mobile device using the QR code below.',
        'modal.web3.col1.title': '📱 Pay via Mobile',
        'modal.web3.col1.desc': 'Scan with MetaMask, Rainbow, or Coinbase Wallet app and send <strong><span id="web3-modal-price">{price}</span> USDC</strong> on <strong>Base</strong>.',
        'modal.web3.col2.title': '🧩 Browser Web3 Wallets',
        'modal.web3.col2.desc': 'Works with MetaMask, Rabby, Coinbase Wallet, Brave, Rainbow and other compatible extensions. When you click a Web3 button, the page asks which wallet to use — non-custodial, no seed phrase anywhere.',
        'modal.web3.col2.btn.install': '🦊 Install MetaMask Extension',
        'modal.web3.col2.btn.reload': '🔄 Already installed, reload',
        'modal.web3.network': 'Network:',
        'modal.web3.token': 'Token:',
        'modal.web3.recipient': 'Destination Address (Oracle):',
        'modal.web3.amount': 'Exact Amount:',
        'modal.web3.confirm.title': 'Already sent the transaction?',
        'modal.web3.confirm.desc': 'Paste the transaction hash (Tx Hash) from your wallet to unlock full data immediately:',
        'modal.web3.confirm.btn': 'Confirm Payment and Unlock',

        // Wallet chooser (EIP-6963)
        'wallet.chooser.title': 'Choose your wallet',
        'wallet.chooser.desc': 'We detected more than one Web3 wallet in this browser. Pick the one you want to use — your choice is remembered for next payments.',
        'wallet.chooser.forget': 'Forget saved wallet',

        // JS Messages
        'msg.loading': 'Loading request...',
        'msg.insert_tx': 'Please insert the Base transaction hash in the input above.',
        'msg.copy_success': 'Snippet copied to clipboard!',
        'msg.copied': '✓ Copied!',
        'msg.audit_empty': 'Please paste a JSON payload into the text area to audit.',
        'msg.audit_invalid_json': 'Provided text is not valid JSON. Please check syntax and try again.',
        'msg.tx_sent': 'Transaction successfully broadcast on Base Mainnet!',
        'msg.waiting_sign': 'Awaiting signature of {price} USDC...',
        'msg.unlocking': 'Unlocking data...',
        'msg.wallet_req': 'Requesting wallet approval for {price} USDC transfer on Base to oracle...\nRecipient: 0x{recipient}',
        'msg.tx_fail': 'Web3 Transaction Failed: {error}',
        'msg.op_canceled': 'Operation cancelled or failed',

        // /agents Page
        'agents.brand.sub': 'Global AI Agents and MCP Hub',
        'agents.nav.home': 'Home',
        'agents.hero.badge': 'x402 Global Autonomous Agent Hub • 43 Services',
        'agents.hero.title': 'Global Open-Data and M2M Utility Infrastructure for AI Agents',
        'agents.hero.lead': 'Grid402 enables autonomous AI agents (Claude, Cursor, LangChain, CrewAI, and Coinbase AgentKit) to query 31 global and regional public-domain endpoints via <strong>HTTP 402</strong> or <strong>Prepaid Session Pass (&lt;15ms)</strong>, settling USDC micropayments across EVM chains (gasless on Base, Polygon, Arbitrum) and Solana SPL USDC with <strong>ECDSA cryptographic proofs</strong>.',
        'agents.f1.title': 'Zero Human Signup',
        'agents.f1.desc': 'No static API keys, credit cards, or accounts required. AI agents purchase oracle data autonomously via on-chain Web3 wallets (MetaMask, Rabby, Coinbase Wallet and others).',
        'agents.f2.title': 'Cryptographic Oracle',
        'agents.f2.desc': 'Every response carries a deterministic secp256k1 ECDSA digital signature (_oracle_proof), verifiable statelessly in under 1 ms.',
        'agents.f3.title': 'x402 Session Pass (<15ms)',
        'agents.f3.desc': 'Purchase 400 to 6,000 prepaid credits (1 credit = 0.0050 USDC) in a single Multi-Chain USDC transaction and execute high-frequency M2M calls in under 15ms with zero block wait.',
        'agents.s1.title': '1. Model Context Protocol (MCP) Integration',
        'agents.s1.sub': 'Add all 45 MCP tools (35 paid oracle services + 3 free: summary, pass balance, verify) to Claude Desktop or Cursor in 1 click.',
        'agents.s2.title': '2. Python Code for Autonomous Agents',
        'agents.s2.sub': 'Direct consumption handling HTTP 402 challenges or using a Prepaid Session Pass (pass_g402_...).',
        'agents.s3.title': '3. Quick Terminal Test (cURL)',
        'agents.s3.sub': 'Inspect x402 challenges, issue a Session Pass, or verify cryptographic oracle proofs directly from your terminal.',
        'agents.table.title': 'Global 32-Endpoint Catalog and Pricing',
        'agents.table.sub': 'Pay-per-call rates in Multi-Chain EVM USDC (5 chains) or Prepaid Session Pass credits.',
        'agents.th.service': 'Service / Open-Data Source',
        'agents.th.price': 'Rate (USDC / Pass)',
        'agents.th.proof': 'ECDSA Proof',
        'agents.manifests.title': 'Autonomous Discovery Manifests',
        'agents.manifests.sub': 'Open standards for LLMs, crawlers, and autonomous agents to map Grid402 capabilities, Fail-Closed HTTP 503 guarantees, RAM-only POST /api/v1/email-verify, and ?format=json legal feeds.',
        'agents.nowallet.title': 'No Web3 Wallet Needed — 3 Minutes',
        'agents.nowallet.desc': 'Test right now with <code>X-Payment: demo</code> (3 queries/day per IP) or buy prepaid credits via Pix/Card or USDC at <a href="/pass">/pass</a> to receive an instant <code>pass_g402_...</code> token.',
        'agents.nowallet.btn.catalog': 'See pricing, limits and examples →',
        'agents.nowallet.btn.pass': 'Buy Session Pass →',
        'agents.eliza.title': '2. Official ElizaOS Plugin (grid402-plugin-elizaos)',
        'agents.eliza.sub': 'Enable autonomous AI agents built on ElizaOS (ai16z) to consume verified data and settle x402 payments natively.',
        'agents.btn.copy_json': 'Copy JSON',
        'agents.btn.copy_ts': 'Copy TypeScript',
        'agents.btn.copy_py': 'Copy Python',
        'agents.btn.copy_curl': 'Copy cURL',
        'agents.yes': '✓ Yes',
        'agents.free': 'Free',
        'nav.payments': 'Payments',
        'nav.growth': 'Growth Program',
        'playground.unlock.flow_note': '<strong style="color:#fff;">Primary flow:</strong> click “Unlock now”. Endpoint pricing (USDC/BRL) is listed in the catalog.',
        'playground.unlock.other_ways': 'Other ways to unlock',
        'playground.unlock.price_btn': 'See endpoint price',
        'playground.rl.title': '⏱️ Daily Free Sandbox Quota Reached (HTTP 429 · 3/day)',
        'playground.rl.badge': '⚡ Stripe $5 USD · Pix BRL from R$ 4.90',
        'playground.rl.desc': 'Unlock production immediately via <strong>Stripe USD (Card / Apple Pay)</strong> or instant <strong>Pix BRL</strong> below.',
        'playground.rl.stripe.title': '💳 International Card / Apple Pay (Stripe USD)',
        'playground.rl.stripe.desc': 'Instant token · No crypto wallet required',
        'playground.rl.stripe.cta': '💳 Pay $5 USD (1,000 credits · Card / Apple Pay)',
        'playground.rl.stripe.pro_cta': 'Pro $15/mo (3,500 cr/mo)',
        'playground.rl.pix.email_placeholder': 'Email for Pix receipt (optional)',
        'playground.rl.pix.copy_btn': '📋 Copy Pix Code',
        'playground.rl.pix.verify_btn': '🔄 I already paid — Check now',
        'playground.rl.has_pass': '🔑 I have a Session Pass',
        'playground.rl.other_plans': '🌐 Other Plans (USDC / Pro / Fleet)',
        'playground.rl.card_usd': '💳 Credit Card (USD · Stripe)',

        // /catalog Page
        'catalog.title': 'Complete Service Catalog',
        'catalog.subtitle': 'Services, prices, limits, and examples on a single page. Paid queries via <code>POST</code>/<code>GET</code> with <code>X-Payment</code>.',
        'catalog.sub': 'Single source of truth for pricing, Session Pass credit consumption, request examples, and response format. Reference exchange rate shown: <strong>1 USDC ≈ R$ {rate}</strong>.',
        'catalog.pill.active': '43 active endpoints',
        'catalog.pill.price': '0.0050 USDC standard',
        'catalog.pill.sandbox': 'Free Sandbox: 3 queries/day per IP',
        'catalog.pill.unit': 'Base unit: <strong>1 credit = 0.0050 USDC</strong> (≈ R$ {brl})',
        'catalog.pill.pass': 'Session Pass: Starter 400 cr (2 USDC · 180d) · Pro 1,200 cr (5 USDC · 180d) · Fleet 6,000 cr (20 USDC · 365d)',
        'catalog.limits.title': 'Limits and authentication',
        'catalog.limits.c1.title': 'x402 micropayment',
        'catalog.limits.c1.desc': 'Send <code>PAYMENT-SIGNATURE</code> (gasless Coinbase CDP / PayAI x402 v2 across Base, Polygon, Arbitrum, and Solana) or tx hash to the official wallet <code>0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90</code>; the service responds in milliseconds.',
        'catalog.limits.c2.title': 'Session Pass (1 credit = 0.0050 USDC)',
        'catalog.limits.c2.desc': 'Buy credits at <a href="/pass" style="color:var(--primary)">/pass</a>; send <code>X-Payment: pass_g402_...</code>. Starter (2 USDC = 400 credits, 180d), Pro (5 USDC = 1,000 base + 200 bonus = 1,200 credits, 180d), Fleet (20 USDC = 4,000 base + 2,000 bonus = 6,000 credits, 365d).',
        'catalog.limits.c3.title': 'Sandbox & Idempotency',
        'catalog.limits.c3.desc': 'For testing: <code>X-Payment: demo</code> (3 req/day per IP). In production, send <code>Idempotency-Key</code> for retries without duplicate billing (300s TTL).',
        'catalog.limits.c4.title': 'Rate limit and Spend Controls',
        'catalog.limits.c4.desc': 'Timeout: 2800 ms. Check balance for free at <code>GET /api/v1/pass/balance</code> and configure daily cap (<code>daily_credit_limit</code>) and route whitelist.',
        'catalog.table.title': 'Endpoints, price, provenance, status (43/43 UP) and example',
        'catalog.search.placeholder': 'Filter by endpoint, name, official source, or category…',
        'catalog.th.service': 'Service & Official Source',
        'catalog.th.category': 'Category',
        'catalog.th.price': 'Price USDC',
        'catalog.th.status': 'Status',
        'catalog.th.endpoint': 'Endpoint',
        'catalog.th.usdc': 'Price (USDC)',
        'catalog.th.brl': 'Reference (BRL)',
        'catalog.th.credits': 'Pass Credits',
        'catalog.th.example': 'Example',
        'catalog.source_label': 'Source:',
        'catalog.state.title': 'Data freshness',
        'catalog.state.desc': 'Status marked as UP: on-chain data are real-time public facts; cached feeds may have up to 2 minutes of lag.',
        'catalog.cta.trust': 'SLA, availability and methodology →',
        'catalog.cta.agents': 'Agent guide →',
        'catalog.free': 'Free',
        'catalog.pass.price': '2 / 5 / 20 USDC',
        'catalog.pass.brl': 'R$ 12 / R$ 29 / R$ 115 (Pix/Card)',
        'catalog.pass.credits': 'Issues 400 / 1,200 / 6,000 credits',
        'catalog.s1.title': 'Integration Examples (Copy and Test)',
        'catalog.s1.c1.title': '1) Free Sandbox (no wallet, no signup)',
        'catalog.s1.c1.note': 'Limit: 3 queries per day per IP.',
        'catalog.s1.c2.title': '2) With Session Pass (recommended for production)',
        'catalog.s1.c2.note': 'Purchase at <a href="/pass">/pass</a> using Multi-Chain EVM USDC (5 chains), Pix, or Card.',
        'catalog.s1.c3.title': '3) Oracle-signed response (condensed example)',
        'catalog.s2.title': 'Operational Rules and Limits',
        'catalog.s2.l1': '<strong>Sandbox:</strong> 3 queries per day per IP using the <code>X-Payment: demo</code> header.',
        'catalog.s2.l2': '<strong>Session Pass:</strong> 1 credit equals <code>0.0050 USDC</code>. Higher-tier endpoints consume proportional multiples (2, 3, 4, 6, or 10 credits).',
        'catalog.s2.l3': '<strong>Pass expiration:</strong> Starter and Pro expire in 180 days; Fleet expires in 365 days.',
        'catalog.s2.l4': '<strong>Cryptographic verification:</strong> every paid or sandbox response includes <code>_oracle_proof</code> verifiable for free via <code>POST /api/v1/verify</code>.',

        // /pass Page
        'pass.title': 'Buy Session Pass <code>pass_g402_...</code>',
        'pass.subtitle': 'Pay once in <strong>BRL (Pix or Card via Mercado Pago)</strong>, <strong>Credit Card USD (RapidAPI)</strong> or <strong>Multi-Chain EVM USDC (Base, Arbitrum, Polygon, Optimism, or Ethereum)</strong> and instantly receive a token loaded with requests (&lt;15ms), without signing a transaction on every call. Ideal for n8n, Make, Zapier, Python, Node, and MCP.',
        'pass.sandbox_note': '<strong>Mercado Pago Sandbox Mode active:</strong> payments generated here are simulated for testing and do not perform real charges.',
        'pass.email.label': 'Email for Pix receipt (optional):',
        'pass.email.placeholder': 'dev@yourcompany.com',
        'pass.usd.title': '💳 International Credit Card (USD) — No Crypto Wallet or Pix Required',
        'pass.usd.desc': 'Outside Brazil? Subscribe in USD with any credit card on RapidAPI Hub (Free Basic 25/mo • Pro $9.90/mo for 1,500 calls • Ultra $29/mo for 6,000 calls).',
        'pass.usd.cta': '💳 Pay with Credit Card (USD) on RapidAPI →',
        'topup.usd.title': '💳 Outside Brazil or prefer International Credit Card (USD)?',
        'topup.usd.desc': 'Pay directly with International Card / Apple Pay (USD via Stripe) at /pass or subscribe on RapidAPI Hub (Free Basic 25/mo · Pro $9.90/mo for 1,500 calls).',
        'topup.usd.cta': '💳 Pay with Credit Card (USD) on RapidAPI',
        'playground.btn.pass': '🔑 Session Pass',
        'pass.panel.title': 'Mercado Pago Payment',
        'pass.panel.waiting': 'Awaiting payment...',
        'pass.pix.code_label': 'Pix Copy and Paste Code:',
        'pass.pix.copy_btn': 'Copy Pix',
        'pass.pix.instructions': 'After paying in your bank app, your <code>pass_g402_...</code> token will appear here automatically in a few seconds. Do not close this tab.',
        'pass.pix.sandbox_approve': 'Simulate Pix Approval (Sandbox)',
        'pass.success.title': 'Session Pass issued successfully!',
        'pass.success.copy_btn': 'Copy Token',
        'pass.packages.title': 'Packages',
        'pass.btn.card': 'Pay with Card (Mercado Pago)',
        'pass.btn.usdc': 'Pay with USDC (Web3)',
        'pass.howto.title': 'How to use the token',
        'pass.howto.desc': 'Or set <code>GRID402_SESSION_PASS=pass_g402_...</code> in the MCP server (<code>grid402-mcp</code>) or in your n8n credentials.',
        'pass.hero.badge': '⚡ High-Frequency M2M • Sub-15ms • Multi-Chain EVM USDC (5 chains) + Pix/Card',
        'pass.hero.title': 'x402 Prepaid Session Pass',
        'pass.hero.sub': 'Purchase prepaid credits via <strong>Multi-Chain EVM USDC (5 chains)</strong> or <strong>BRL (Pix and Card via Mercado Pago)</strong> and receive a <code>pass_g402_...</code> token for instant M2M calls without signing transactions on every request.',
        'pass.how_to_read': '<strong>How to read balances:</strong> 1 credit costs <strong>0.0050 USDC</strong> on standard endpoints; 0.0100 USDC (CNPJ/LEI/Sanctions/Simples) = 2 credits, 0.0150 USDC = 3 credits, 0.0200 USDC (OFAC) = 4 credits, 0.0250 USDC (KYB Audit) = 5 credits, 0.0300 USDC = 6 credits, and 0.0500 USDC (Dossier 360º) = 10 credits. See the full table at <a href="/catalog">/catalog</a>.',
        'pass.starter.credits': '400 M2M credits (1 credit = 0.0050 USDC • 180 days)',
        'pass.starter.b1': 'Equals 400 standard 0.0050 USDC queries',
        'pass.starter.b2': 'Or 200 CNPJ / LEI queries (2 cr each)',
        'pass.starter.b3': 'Validation latency < 15ms',
        'pass.starter.b4': 'Ideal for agent testing and prototypes',
        'pass.pro.badge': 'MOST POPULAR · +20% BONUS',
        'pass.pro.name': 'Pro / Agent Pass',
        'pass.pro.credits': '1,200 M2M credits (200 bonus • 180 days)',
        'pass.pro.b1': '1,000 base credits + 200 free bonus credits (+20%)',
        'pass.pro.b2': 'Equals 1,200 standard calls or 120 KYB 360º Dossiers',
        'pass.pro.b3': 'Native support in MCP Server and SDKs',
        'pass.pro.b4': 'Ideal for production autonomous agents',
        'pass.fleet.badge': '+50% BONUS',
        'pass.fleet.credits': '6,000 M2M credits (2,000 bonus • 365 days)',
        'pass.fleet.b1': '4,000 base credits + 2,000 free bonus credits (+50%)',
        'pass.fleet.b2': 'Equals 6,000 standard 0.0050 USDC queries',
        'pass.fleet.b3': 'Extended 365-day validity',
        'pass.fleet.b4': 'Ideal for multi-agent fleets and high volume',
        'pass.box1.title': '💳 Option 1: Pay in BRL (Pix or Card via Mercado Pago)',
        'pass.box1.desc': 'Ideal for teams and developers who want to issue a <code>pass_g402_...</code> token without a Web3 wallet. Upon Pix or card confirmation, your token is unlocked automatically on this screen.',
        'pass.box1.btn.starter': 'Buy Starter — R$ {brl} (400 credits)',
        'pass.box1.btn.pro': '⚡ Buy Pro — R$ {brl} (1,200 credits)',
        'pass.box1.btn.fleet': 'Buy Fleet — R$ {brl} (6,000 credits)',
        'pass.box2.title': '⛓️ Option 2: Activate Pass with USDC on Base Mainnet (On-Chain)',
        'pass.box2.s1': 'Transfer <strong>2 USDC</strong> (Starter), <strong>5 USDC</strong> (Pro), or <strong>20 USDC</strong> (Fleet) on <strong>Base Mainnet (Chain ID 8453)</strong> to the official Oracle wallet:',
        'pass.box2.s2': 'Paste the confirmed Base <strong>Transaction Hash (0x...)</strong> below and click Issue Session Pass:',
        'pass.box2.btn': '⚡ Issue Session Pass',
        'pass.box3.title': '🔍 Check Session Pass Balance and Expiration',
        'pass.box3.desc': 'Enter your <code>pass_g402_...</code> token to inspect remaining credits:',
        'pass.box3.btn': 'Check Balance',
        'pass.box4.title': '🤖 How to Use Your Session Pass in Agents and SDKs',

        // /trust Page
        'trust.badge': 'Operational and Cryptographic Transparency',
        'trust.title': 'Trust Center, Governance &amp; Provenance',
        'trust.subtitle': 'Institutional transparency, verifiable historical availability (30 days), matrix of official public sources, scope boundaries, and security policy of the <strong>Grid402</strong> M2M oracle (<code>grid402.online</code>).',
        'trust.sub': 'Public verification of the oracle cryptographic identity, real-time availability of all 43 microservices, official upstream data sources, and Zero-DB privacy guarantees.',
        'trust.kpi1': 'Historical Uptime (30 days) · Best-Effort Target: 99.5%',
        'trust.kpi2': 'Operational Services (UP) in Current Snapshot',
        'trust.kpi3': 'Success Rate Without 5xx Errors',
        'trust.kpi3_p95': 'p95 Latency:',
        'trust.kpi4': 'HTTP 402 Challenges Issued + Replays Blocked',
        'trust.notice': '<strong>Brand Disambiguation Notice (<code>grid402.online</code>):</strong><br><strong>Grid402</strong> (operated exclusively at the canonical domain <code>https://grid402.online</code>) is an independent <strong>Public Data Oracle and M2M Network Utility infrastructure settled via HTTP 402 on the Base blockchain (Chain ID 8453)</strong>. It has no corporate, technical, or operational affiliation with homonymous electrical power distribution projects (<em>smart-grid / physical power grid</em>) or third-party academic initiatives.',
        'trust.k1.label': 'Operational Services',
        'trust.k1.sub': 'Continuous monitoring via collector and active probes.',
        'trust.k2.label': 'Oracle Cryptographic Signature',
        'trust.k2.active': 'ACTIVE (Dedicated Key)',
        'trust.k2.fallback': 'FALLBACK MODE',
        'trust.k3.label': 'On-Chain Settlement',
        'trust.k3.sub': 'HTTP 402 protocol (EIP-3009 USDC) and low-latency Session Pass.',
        'trust.k4.label': 'Data Architecture',
        'trust.k4.sub': 'No relational DB, zero PII retention, HMAC-SHA256 rate limiting.',
        'trust.s1.title': '1. Institutional Identity and Operator Governance',
        'trust.s1.list': '<li><strong>Operator and Maintainer:</strong> Grid402 Network Intelligence (Technical Lead: Thiago Campos — São Paulo, SP, Brazil).</li><li><strong>Official Oracle and Recipient Wallet (Base Mainnet - Chain ID 8453):</strong> <code>0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90</code> (<a href="https://basescan.org/address/0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90" target="_blank" rel="noopener noreferrer">Audit on BaseScan</a>).</li><li><strong>Availability Policy (SLA):</strong> Operated on a <em>Best-Effort</em> basis with a technical availability target of <strong>99.5%</strong> across oracle routes and resilient local caching to protect against upstream government source fluctuations.</li><li><strong>Official Repository and Open-Source SDKs/MCP:</strong> <a href="https://github.com/oliveiratc/Grid402" target="_blank" rel="noopener noreferrer">github.com/oliveiratc/Grid402</a> · Official packages: <a href="https://www.npmjs.com/package/grid402" target="_blank" rel="noopener noreferrer">npm: grid402</a>, <a href="https://www.npmjs.com/package/grid402-mcp" target="_blank" rel="noopener noreferrer">npm: grid402-mcp</a>, <a href="https://pypi.org/project/grid402/" target="_blank" rel="noopener noreferrer">PyPI: grid402</a>.</li><li><strong>Support Contact, DPO (LGPD/GDPR), and Vulnerability Disclosure:</strong> <a href="mailto:contato@grid402.online">contato@grid402.online</a> · Security manifest: <a href="/.well-known/security.txt">/.well-known/security.txt</a>.</li>',
        'trust.s1.desc': 'Every paid and sandbox response from Grid402 includes an <code>_oracle_proof</code> object signed with the <code>secp256k1</code> elliptic curve over the canonical <code>SHA-256</code> payload digest. Any external agent or auditor can validate the proof offline or via <code>POST /api/v1/verify</code>.',
        'trust.s1.wallet': 'Recipient / Oracle Wallet (Base Mainnet)',
        'trust.s1.usdc': 'Official USDC Contract (Base)',
        'trust.s1.alg': 'Signature Algorithm',
        'trust.s1.verify': 'Free Verification Endpoint',
        'trust.s1.pubkey': 'Configured secp256k1 Public Key',
        'trust.s2.title': '2. Availability History (Last 30 Days)',
        'trust.s2.desc': 'Continuous monitoring of all 43 microservices.',
        'trust.s2.ago': '30 days ago',
        'trust.s2.avg': '30d Average:',
        'trust.s2.today': 'Today',
        'trust.s2.th.service': 'Service',
        'trust.s2.th.endpoint': 'Endpoint',
        'trust.s2.th.source': 'Primary Source / Standard',
        'trust.s2.th.ttl': 'Cache TTL',
        'trust.s2.th.price': 'Price / Credits',
        'trust.s2.th.status': 'Status',
        'trust.s3.title': '3. Transparent Scope: Official Public Data vs. Private Credit Bureaus',
        'trust.s3.desc': 'Grid402 maintains absolute transparency regarding what it delivers and what is outside its scope:',
        'trust.s3.th1': 'Dimension',
        'trust.s3.th2': 'What Grid402 Delivers (Public M2M Oracle)',
        'trust.s3.th3': 'What Requires a Private Credit Bureau (Out of Scope)',
        'trust.s3.tbody': '<tr><td><strong>Data Sources</strong></td><td>Open government registries (Receita Federal CNPJ/Simples, CGU CEIS/CNEP, BCB PTAX/SGS, IBGE, GLEIF LEI CC0, US Treasury OFAC SDN, ECB, DNS/TLS/BGP).</td><td>Private commercial default databases, private notary protests, bounced checks, and closed banking history (e.g., Serasa, SPC, Boa Vista, Quod).</td></tr><tr><td><strong>Guarantee and Proof</strong></td><td>Deterministic JSON normalization + <code>_meta</code> provenance block + offline-auditable <strong>ECDSA secp256k1</strong> cryptographic signature (<code>_oracle_proof</code>).</td><td>Closed proprietary credit score without public cryptographic oracle signature.</td></tr><tr><td><strong>Privacy (LGPD/GDPR)</strong></td><td>Strictly <strong>Zero-PII</strong> architecture: processes exclusively Legal Entities and macroeconomic/network facts, filtering individual tax IDs at the source.</td><td>Queries on natural person tax IDs (CPF), presumed individual income, and personal consumer history.</td></tr><tr><td><strong>Commercial Model</strong></td><td>Zero sign-up, zero monthly fee. Per-request settlement via HTTP 402 (<code>0.0050 to 0.0500 USDC</code> across 6 chains) or prepaid Session Pass (<code>1 credit = 0.0050 USDC</code>).</td><td>Annual contracts with minimum monthly commitment, manual onboarding approval, and postpaid billing.</td></tr>',
        'trust.s4.title': '4. Provenance and Freshness (TTL) Matrix of All 43 Services',
        'trust.s4.desc': 'Every paid or sandbox HTTP 200 response includes the <code>_meta</code> object signed alongside <code>_oracle_proof</code>, attesting the exact upstream source and cache policy:',
        'trust.s4.th1': 'Endpoint',
        'trust.s4.th2': 'Service',
        'trust.s4.th3': 'Upstream Official Source',
        'trust.s4.th4': 'Cache TTL',
        'trust.s4.th5': 'Fee (USDC / Pass)',
        'trust.s5.title': '5. Version and Pricing History (Public Changelog)',
        'trust.s5.list': '<li><strong>v3.12.0 (2027-01):</strong> Horizon 1 Competitive Pack — 43 services and 45 MCP tools (<code>grid402-mcp@2.4.0</code>): 6 new Zero-PII Brazilian public data APIs (<code>/api/v1/tcu-inidoneos</code>, <code>/api/v1/cvm-participants</code>, <code>/api/v1/bcb-proibidos</code> Entity-Only with daily automated OData sync, <code>/api/v1/cnj-extract</code> Mod-97-10 RAM-only, <code>/api/v1/monetary-correction</code> via BCB SGS, and <code>/api/v1/ddd-anatel</code>), enriched KYB 360 and Compliance <code>cadastros_status</code>, 50% first-topup bonus with Zero-PII HMAC anti-abuse (<code>BEMVINDO50</code>), and dedicated <code>/apis-para-lovable</code> landing page.</li><li><strong>v3.9.0 (2026-12):</strong> Privacy by Design, Fail-Closed HTTP 503 and M2M Governance — Zero synthetic fallbacks with zero USDC or Session Pass billing on upstream 503 outages; <code>POST /api/v1/email-verify</code> RAM-only (no PII logged, legacy <code>GET</code> deprecated); explicit <code>official_open_data</code> vs <code>third_party_api</code> provenance (MEI <code>213-5</code> preserved, PJ plus crypto sanctions, <code>DomainOptOut</code>); daily rotating salted IP hashing; strict necessary-only cookies; machine-readable <a href="/.well-known/trust.json"><code>/.well-known/trust.json</code></a> manifesto and <code>?format=json</code> legal feeds.</li><li><strong>v3.8.0 (2026-11):</strong> Phase 3A Launch — 31 services and 33 MCP tools (<code>grid402-mcp@2.2.0</code>): US SEC EDGAR Company Lookup (<code>/api/v1/sec-company</code>, 0.0100 USDC), Package and CVE Vulnerability Audit (<code>/api/v1/vuln-audit</code>, 0.0050 USDC, OSV.dev + CISA KEV), and Multi-Chain Live Telemetry (<code>/api/v1/chain-telemetry</code>, 0.0050 USDC, RPC + DeFiLlama).</li><li><strong>v3.7.0 (2026-11):</strong> Phase 2 Launch — 28 services and 30 MCP tools (<code>grid402-mcp@2.1.0</code>): Multi-Chain Token Security Audit (<code>/api/v1/token-safety</code>, 0.0150 USDC, GoPlus + DexScreener), Normalized Prediction Markets (<code>/api/v1/prediction-markets</code>, 0.0100 USDC, Polymarket + Kalshi), and Multi-Service Batch Execution (<code>POST /api/v1/batch</code>, 1-5 items dynamically summed with automatic Session Pass partial refund).</li><li><strong>v3.3.0 (2026-11):</strong> Launch of premium <code>/api/v1/dossier</code> (<code>0.0500 USDC</code> / 10 credits, AI Verdict <code>APPROVED</code>/<code>FLAGGED</code>/<code>REJECTED</code>), 25th MCP tool (<code>grid402_get_dossier_360</code>), Multi-Chain USDC payments across 6 networks (Base, Arbitrum, Polygon, Optimism, Ethereum, Solana SPL USDC), and Fleet Pass bonus clarification (<code>4,000 base + 2,000 bonus = 6,000 credits</code>).</li><li><strong>v3.2.0 (2026-11):</strong> Structured JSONL Zero-PII observability (<code>requests.jsonl</code> + <code>X-Request-Id</code>), live <code>p95</code> latency tracking, MCP handshake <code>instructions</code>, explicit Dual-License (MIT SDKs + Proprietary Gateway), and parallel concurrency load test suite.</li><li><strong>v3.1.0 (2026-11):</strong> Unified official Session Pass math (<code>1 credit = 0.0050 USDC</code>: Starter 2 USDC = 400 credits, Pro 5 USDC = 1,000 credits, Fleet 20 USDC = 6,000 credits), <code>Idempotency-Key</code> support (300s TTL), per-pass Spend Controls (<code>daily_credit_limit</code>, <code>allowed_endpoints</code>, and <code>GET /api/v1/pass/balance</code>), signed <code>_meta</code> block injection, and 30-day uptime history.</li><li><strong>v3.0.0 (2026-11):</strong> Expansion to 22 services with composite endpoints (<code>/api/v1/domain-audit</code>, <code>/api/v1/kyb-audit</code>, <code>/api/v1/market-snapshot</code>), native x402 v2 facilitator integration (EIP-3009), and hybrid Pix/Card + USDC checkout.</li>',
        'trust.s6.title': '6. Incident Policy, Key Security and Liability',
        'trust.s6.list': '<li><strong>S0 (Critical Outage):</strong> immediate response and automatic fallback to signed cached snapshot with explicit timestamp in <code>_meta.fetched_at</code>.</li><li><strong>S1 (External Government Source Degradation):</strong> <em>fail-closed</em> behavior with structured error, zero synthetic data generation, and zero credit deduction on 5xx failures.</li><li><strong>Non-Custodial M2M Key Management &amp; Spend Controls:</strong> Grid402 never stores or requests client private keys or seed phrases. Autonomous agents using <code>GRID402_PRIVATE_KEY</code> should use dedicated low-balance operational wallets or Session Passes (<code>pass_g402_...</code>) constrained by <code>daily_credit_limit</code> and <code>allowed_endpoints</code>; request logs (<code>requests.jsonl</code> + <code>X-Request-Id</code>) never record full payment tokens or raw IPs.</li><li><strong>Credit Decision Disclaimer:</strong> Grid402 provides verifiable public technical data and does not grant credit, provide legal advice, or approve onboarding.</li>',
        'trust.s3.c1.title': 'Zero-PII and GDPR / LGPD',
        'trust.s3.c1.desc': 'Corporate lookups (CNPJ, Compliance, KYB) strip natural-person data (shareholder lists, individual tax IDs, personal phones, and emails) at ingestion. IP addresses in telemetry are masked.',
        'trust.s3.c2.title': 'Atomic Anti-Replay',
        'trust.s3.c2.desc': 'Each on-chain transaction (<code>tx_hash</code>) or EIP-3009 authorization (<code>nonce</code>) is atomically recorded with exclusive file locking (<code>flock</code>), preventing reuse.',
        'trust.s3.c3.title': 'Spend Controls and M2M Idempotency',
        'trust.s3.c3.desc': 'Session Passes support daily credit caps, allowed-service lists, token rotation, and idempotency caching (<code>Idempotency-Key</code> for 300s) with zero duplicate billing.',

        // Other public pages (/agenthub, /reputation, /growth, /payment-dashboard)
        'agenthub.title': 'GRID402 AGENT HUB',
        'agenthub.subtitle': 'Integration hub for autonomous agents: documentation, examples, pricing, and compatibility.',
        'agenthub.sub': 'Integration hub for autonomous agents: documentation, examples, pricing, and compatibility.',
        'agenthub.catalog.title': 'Service catalog',
        'agenthub.catalog.link': 'Prices and fees →',
        'agenthub.examples.title': 'Integration examples',
        'agenthub.rules.title': 'Production rules',
        'agenthub.rules.list': '<li>Do not move funds without on-chain authorization compliant with your policies.</li><li>Prefer <code>demo</code> for sandbox testing (3 queries/day/IP).</li><li>Use a Session Pass to reduce latency and administrative cost.</li><li>Validate <code>_oracle_proof</code> for sensitive responses.</li>',
        'agenthub.s1': 'Service Catalog',
        'agenthub.pricing_link': 'Pricing and rates →',
        'agenthub.s2': 'Integration Examples',
        'agenthub.budget.desc': 'Agents should implement their own budget controls; Grid402 does not authorize fund movement without explicit maintainer permission.',
        'agenthub.s3': 'Production Rules',
        'agenthub.r1': 'Never move funds without on-chain authorization compliant with your policies.',
        'agenthub.r2': 'Prefer <code>demo</code> for sandbox testing (3 queries/day/IP).',
        'agenthub.r3': 'Use a Session Pass to reduce latency and per-call overhead.',
        'agenthub.r4': 'Validate <code>_oracle_proof</code> for mission-critical responses.',

        'rep.back': '← Growth Program',
        'rep.title': 'GRID402 On-Chain Reputation',
        'rep.subtitle': 'Public ranking of validated builders based on proven consumption. No personal data or full wallet addresses exposed.',
        'rep.sub': 'Public leaderboard of validated builders based on verified consumption. Zero personal data or full wallet addresses exposed.',
        'rep.empty': 'No validated builders yet. <a href="/growth">Register in the program →</a>',
        'rep.th.builder': 'Builder',
        'rep.th.status': 'Status',
        'rep.th.calls': 'Paid calls',

        'growth.title': 'GRID402 AGENT GROWTH PROGRAM',
        'growth.subtitle': 'Acquisition, activation, repeat purchase, and retention program for autonomous agents using Grid402 over USDC + x402 on Base.',
        'growth.sub': 'Acquisition, activation, top-up, and retention program for autonomous agents using Grid402 over USDC + x402 on Base.',
        'growth.c1.p1': '<strong>10 bonus credits</strong> for agents completing their first validated query.',
        'growth.c1.p2': 'Eligibility: first settled transaction on the specified wallet; 1 promotion per wallet.',
        'growth.c2.p1': '<strong>100 credits</strong> per active integration completing 5 paid calls.',
        'growth.c2.p2': 'Registration, administrative validation, and anti-fraud control required.',
        'growth.c3.p1': '<strong>25 credits</strong> per onboarded integration validated by 10 calls.',
        'growth.c3.p2': 'HMAC-signed referral links; self-referral prohibited.',
        'growth.c1.desc': '<strong>10 bonus credits</strong> for agents completing their first validated query.',
        'growth.c1.sub': 'Eligibility: first settled transaction on the submitted wallet; 1 promotion per wallet.',
        'growth.c2.desc': '<strong>100 credits</strong> per active integration completing 5 paid calls.',
        'growth.c2.sub': 'Registration, admin validation, and anti-fraud checks required.',
        'growth.c3.desc': '<strong>25 credits</strong> per onboarded integration validated by 10 calls.',
        'growth.c3.sub': 'HMAC referral links; no self-referrals.',
        'growth.s1.title': '5.1 Agent Starter',
        'growth.s1.list': '<li>Generate a Base wallet and connect it in the <a href="/#playground">playground</a> or configure an x402 payer in the SDK/MCP.</li><li>Make a paid call (e.g.: <code>curl -H "X-Payment: $PAYTOKEN" https://grid402.online/api/v1/crypto</code>).</li><li>Use the promotional credit to test other endpoints.</li>',
        'growth.s1.l1': 'Create a Base wallet and connect it in the <a href="/#playground">playground</a> or configure an x402 payer in the SDK/MCP.',
        'growth.s1.l2': 'Make a paid call (e.g., <code>curl -H "X-Payment: $PAYTOKEN" https://grid402.online/api/v1/crypto</code>).',
        'growth.s1.l3': 'Use your promotional credits to test additional endpoints.',
        'growth.s1.note': 'Requests remain pending administrative validation before issuance.',
        'growth.s2.title': '5.2 Builder Rewards',
        'growth.s2.name': 'Builder / team name',
        'growth.s2.email': 'Email or contact',
        'growth.s2.url': 'Integration repository/URL',
        'growth.s2.btn': 'Register as builder',
        'growth.s3.title': '5.3 Agent Referrals',
        'growth.s3.wallet': 'Base Wallet (0x...)',
        'growth.s3.btn': 'Generate referral code',
        'growth.f1.name': 'Builder / Team Name',
        'growth.f1.email': 'Contact Email',
        'growth.f1.url': 'Integration Repository / URL',
        'growth.f1.btn': 'Register as Builder',
        'growth.f2.wallet': 'Base Wallet (0x...)',
        'growth.f2.btn': 'Generate Referral Code',
        'growth.compliance.title': 'Compliance',
        'growth.compliance.desc': 'Grid402 provides infrastructure and verifiable public data; it does not decide credit, onboarding, or risk assignment. The builder configuring the agents assumes responsibility for their system\'s decisions.',
        'growth.comp.title': 'Compliance',
        'growth.comp.desc': 'Grid402 provides verifiable open-data infrastructure; it does not make credit, underwriting, or risk decisions. The builder configuring the agents assumes full responsibility for system decisions.',

        'paydash.title': 'Payment Dashboard',
        'paydash.subtitle': 'Tracking hub for individual x402 payments and Session Pass. Both products are distinct and displayed here with separate rules.',
        'paydash.sub': 'Tracking hub for individual x402 payments and Session Passes. Both products are distinct and follow separate settlement rules.',
        'paydash.ppr.title': 'Pay-per-Request',
        'paydash.ppr.desc': 'Each call is paid directly via x402/USDC. Ideal for low volume without preloading.',
        'paydash.ppr.link': 'View pricing →',
        'paydash.pass.title': 'Agent Pass',
        'paydash.pass.desc': 'Preloaded credits. Ideal for recurring consumption with &lt;15ms latency.',
        'paydash.pass.link': 'Buy pass →',
        'paydash.c1.title': 'Pay-per-Request',
        'paydash.c1.desc': 'Each call is settled directly via x402/USDC. Ideal for low-volume on-demand consumption without preloading.',
        'paydash.c1.link': 'View pricing →',
        'paydash.c2.title': 'Agent Pass',
        'paydash.c2.desc': 'Prepaid credit balance. Ideal for recurring consumption with sub-15ms latency.',
        'paydash.c2.link': 'Buy Pass →',
        'paydash.status.title': 'Pass Status (optional)',
        'paydash.status.label': 'Token pass_g402... (optional)',
        'paydash.status.btn': 'Check',
        'paydash.low.title': 'Low balance',
        'paydash.low.btn': 'Top up Session Pass →',
        'paydash.active.title': 'Active Pass',
        'paydash.active.remaining': 'Remaining credits:',
        'paydash.active.expires': 'Expires:',
        'paydash.invalid': 'Invalid token or pass not found.',
        'paydash.summary.title': 'Hub summary',
        'paydash.summary.calls': 'Recorded calls:',
        'paydash.summary.passes': 'Issued passes:',
        'paydash.hub.title': 'Hub Summary',
        'paydash.hub.reqs': 'Recorded requests:',
        'paydash.hub.rev': 'Revenue:',
        'paydash.hub.passes': 'Passes issued:',
        'paydash.stmt.title': 'Session Pass Consumption Statement',
        'paydash.stmt.summary_title': 'Filtered Statement Summary',
        'paydash.stmt.sum_entries': 'Events shown:',
        'paydash.stmt.sum_credits': 'Credits debited:',
        'paydash.stmt.sum_blocked': 'Blocked (403/429):',
        'paydash.stmt.sum_replays': 'Replays:',
        'paydash.stmt.retention_notice': 'Retains up to <strong>200 most recent Zero-PII events</strong> per pass (query arguments and IP addresses are never stored). Need extended archival? Contact <a href="mailto:contato@grid402.online">contato@grid402.online</a>.',
        'paydash.stmt.filter_endpoint': 'Endpoint filter',
        'paydash.stmt.filter_outcome': 'Outcome filter',
        'paydash.stmt.filter_all': 'All',
        'paydash.stmt.filter_btn': 'Apply Filters',
        'paydash.stmt.export_csv': 'Export CSV',
        'paydash.stmt.export_json': 'Export JSON',
        'paydash.stmt.empty': 'No statement events match the selected filters yet.',
        'paydash.stmt.col_ts': 'Timestamp (UTC)',
        'paydash.stmt.col_endpoint': 'Endpoint',
        'paydash.stmt.col_outcome': 'Outcome',
        'paydash.stmt.col_status': 'HTTP',
        'paydash.stmt.col_credits': 'Credits',
        'paydash.stmt.col_after': 'Balance After',
        'paydash.stmt.col_usdc': 'USDC Eq.',
        'paydash.stmt.col_reqid': 'Request ID',

        // Institutional Pages (/about, /contact, /terms, /privacy)
        'inst.footer.copy': '© 2026 Grid402 Network Intelligence. All rights reserved.',
        'inst.about.body': `
            <p><strong>Grid402</strong> is a global open-data microservices and network utility oracle designed specifically for autonomous systems, bots, and AI agents under the HTTP 402 standard with instant USDC settlement on Base Mainnet.</p>
            <h2>Global Purpose and Architecture</h2>
            <p>Grid402 eliminates static API keys and bureaucratic signups for software agents worldwide. Every technical query to official registries (worldwide GLEIF LEI, US Treasury OFAC SDN, 30+ ECB currencies, ECDSA cryptographic notarization, corporate registries, DNS, SSL, and BGP) can be settled directly on-chain or via a Prepaid Session Pass in under 15ms.</p>
            <ul>
                <li><strong>Zero-DB and Stateless:</strong> No relational database lock-in; 100% in-memory and atomic file cache operation.</li>
                <li><strong>x402 Protocol + Session Pass:</strong> Native HTTP 402 Payment Required implementation for Machine-to-Machine (M2M) and high-frequency prepaid passes.</li>
                <li><strong>Public Domain and CC0:</strong> Strict reliance on open public registries and CC0 licenses with zero sensitive personal data (Zero PII).</li>
            </ul>
            <h2>Institutional Information</h2>
            <div class="card-box">
                <p><strong>Organization:</strong> Grid402 Network Intelligence</p>
                <p><strong>Support Email:</strong> <a href="mailto:contato@grid402.online">contato@grid402.online</a></p>
                <p><strong>Phone Hotline:</strong> <a href="tel:+5511958325848">+55 11 95832-5848</a></p>
                <p><strong>Oracle Wallet (Base):</strong> <a href="https://basescan.org/address/0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90" target="_blank" rel="noopener noreferrer">0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90</a></p>
            </div>
        `,
        'inst.contact.body': `
            <p>We provide direct, structured channels for technical support, AI integrator partnerships, and Data Protection Officer (DPO) inquiries:</p>
            <h2>Official Support Channels</h2>
            <div class="card-box">
                <p><strong>General Support and Integrations:</strong> <a href="mailto:contato@grid402.online">contato@grid402.online</a></p>
                <p><strong>Data Protection Officer (DPO / GDPR / LGPD):</strong> <a href="mailto:contato@grid402.online">contato@grid402.online</a></p>
                <p><strong>Phone Hotline:</strong> <a href="tel:+5511958325848">+55 11 95832-5848</a></p>
            </div>
            <h2>Open Source Ecosystem</h2>
            <ul>
                <li><strong>Official GitHub:</strong> <a href="https://github.com/oliveiratc/Grid402" target="_blank" rel="noopener noreferrer">github.com/oliveiratc/Grid402</a></li>
                <li><strong>Node.js Package (npm):</strong> <a href="https://www.npmjs.com/package/grid402" target="_blank" rel="noopener noreferrer">npmjs.com/package/grid402</a></li>
                <li><strong>Python Package (PyPI):</strong> <a href="https://pypi.org/project/grid402/" target="_blank" rel="noopener noreferrer">pypi.org/project/grid402</a></li>
                <li><strong>MCP Server (Model Context Protocol):</strong> <a href="https://www.npmjs.com/package/grid402-mcp" target="_blank" rel="noopener noreferrer">npmjs.com/package/grid402-mcp</a></li>
            </ul>
        `,
        'inst.terms.body': `
            <p>These Terms of Service govern access to the <strong>Grid402</strong> M2M and web utility hub (31 public data, official economic indicator, network telemetry, and cryptographic verification endpoints).</p>
            <h2>1. Scope and "AS-IS" Provision</h2>
            <p>Grid402 normalizes and cryptographically signs data from official open government sources (<code>official_open_data</code>) and third-party technical feeds (<code>third_party_api</code>). Outputs use <strong>explicit deterministic rules</strong> ("AI-ready") and do <strong>not</strong> constitute binding automated decisions, legal counsel, financial advice, or credit underwriting.</p>
            <h2>2. Upstream Sources and Disclaimers</h2>
            <ul>
                <li><strong>Brazilian Public Records:</strong> Receita Federal (CNPJ/Simples), Central Bank of Brazil (PTAX Olinda and SGS), and CGU (CEIS/CNEP only, excluding leniency agreements) under LAI (Law 12.527/2011) and Decree 8.777/2016. MEI records (<code>213-5</code>) undergo CPF scrubbing and municipality/UF address masking.</li>
                <li><strong>International Sanctions (Legal Entities and Crypto):</strong> Partitioned Legal Entity and crypto wallet index (OFAC SDN, UN, EU FSFi, UK OFSI under <em>Open Government Licence v3.0</em>). Natural person names are filtered out at ingestion.</li>
                <li><strong>Third-Party Licenses and Non-Affiliation:</strong> Package advisories (OSV.dev under <code>CC-BY 4.0</code> plus CISA KEV), ECB reference rates without official endorsement, and descriptive calendar rules with no affiliation or endorsement from ANBIMA, FEBRABAN, B3, NYSE, or LSE.</li>
                <li><strong>Cryptographic Attestation (/api/v1/notarize):</strong> Technical SHA-256 and ECDSA secp256k1 attestation (RFC 8785); not a public notary act, ICP-Brasil ITI certificate, or eIDAS QTS timestamp.</li>
                <li><strong>Web Extraction (/api/v1/extract):</strong> Transient in-memory extraction respecting <code>robots.txt</code>, SSRF guards, and domain opt-out rules (<code>HTTP 403 DomainOptOut</code>).</li>
            </ul>
            <h2>3. Payments, Cancellation, CDC Cooling-Off, and EU Directive</h2>
            <ul>
                <li><strong>No Charge on Failure:</strong> HTTP 503 upstream failures prior to delivery abort x402 settlement or automatically refund Session Pass credits.</li>
                <li><strong>Brazil 7-Day Cooling-Off (CDC Art. 49):</strong> Available within 7 calendar days for unused BRL Session Pass credits.</li>
                <li><strong>EU Consumers (Directive 2011/83/EU Art. 16(m)):</strong> Explicit clickwrap confirmation prior to checkout acknowledging immediate digital performance and loss of withdrawal rights once credits are consumed.</li>
                <li><strong>Subscription Cancellation:</strong> Available anytime at <a href="/payment-dashboard">/payment-dashboard</a> or <a href="/pass">/pass</a> using <code>subscription_id</code> plus token or payer email.</li>
            </ul>
            <h2>4. Intellectual Property</h2>
            <p>© 2026 <strong>Grid402 Network Intelligence</strong>. All rights reserved regarding the platform software, HTTP 402 engine, Session Pass system, and documentation (Brazilian Laws 9.609/1998 and 9.610/1998).</p>
        `,
        'inst.privacy.body': `
            <p>Privacy and data protection notice aligned with Brazilian <strong>LGPD (Law No. 13.709/2018)</strong>, EU <strong>GDPR (Regulation (EU) 2016/679)</strong>, and Brazilian <strong>Marco Civil da Internet (Law No. 12.965/2014)</strong>.</p>
            <h2>1. Corporate Focus and Data Minimization (Privacy by Design)</h2>
            <ul>
                <li><strong>Legal Entities and MEI Masking:</strong> Corporate endpoints focus on legal entities (LGPD Art. 1 and GDPR Recital 14). MEI records (<code>213-5</code>) scrub CPFs and mask street details to municipality/UF.</li>
                <li><strong>Payments and Subscriptions:</strong> Checkout emails are stored only as irreversible <code>SHA-256</code> hashes (<code>payer_email_hash</code>).</li>
                <li><strong>Email Verifier:</strong> Use <code>POST /api/v1/email-verify</code> with JSON body to avoid exposing addresses in URLs; processing is transient in RAM.</li>
                <li><strong>Builders Program (/growth):</strong> Requires explicit prior consent and supports immediate DSAR erasure.</li>
                <li><strong>Logs, GeoIP, and Segregated Backups:</strong> Technical logs use truncated/HMAC IPs purged automatically after <strong>180 days</strong>, external GeoIP lookup is disabled by default, and Telegram/GitHub backups are strictly <strong>Zero-PII</strong> segregated.</li>
            </ul>
            <h2>2. Data Subject Rights (DSAR) and Related Policies</h2>
            <p>See our <a href="/cookies">Cookies Policy</a> and <a href="/dpa">B2B DPA</a>. Submit access, rectification, or erasure requests to the DPO listed at the top of this page.</p>
        `,
        'inst.cookies.body': `
            <p>Grid402 uses strictly necessary mechanisms only: the <code>g402_pass_token</code> HttpOnly session cookie for authenticated Session Pass access and browser local preferences (language), with zero advertising cookies, zero external Google Fonts, and cookieless Umami analytics.</p>
        `,
        'inst.dpa.body': `
            <p>Our B2B Data Processing Agreement (LGPD Art. 39 and GDPR Art. 28) governs enterprise integrations over transient Grid402 APIs, providing volatile RAM processing, AES-256-GCM encryption at rest, transparent subprocessor disclosures, EU Standard Contractual Clauses (SCCs), and 48-hour incident notification.</p>
        `
    }
};

// Dicionario dos Presets do Playground em Ingles
const playgroundPresets_en = {
    'domain-audit': {
        name: 'Domain Audit (DNS+SSL+ASN)',
        desc: 'Full domain audit in 1 call: authoritative DNS records, TLS/SSL certificate, and BGP/ASN routing.',
        params: [
            { key: 'domain', label: 'Domain Name', value: 'base.org' }
        ]
    },
    'kyb-audit': {
        name: 'KYB Audit (CNPJ+OFAC+LEI)',
        desc: 'Full corporate entity audit in 1 call: CNPJ registry, 4-block official sanctions screening (OFAC/UN/EU/UK), and GLEIF LEI.',
        params: [
            { key: 'cnpj', label: 'Company CNPJ Number', value: '00000000000191' }
        ]
    },
    dossier: {
        name: 'Dossier 360 KYB + AI Verdict',
        desc: 'Premium corporate dossier in 1 call: Federal Revenue + Simples/MEI + CGU CEIS/CNEP sanctions + AI Verdict (APPROVED/FLAGGED/REJECTED).',
        params: [
            { key: 'cnpj', label: 'Company CNPJ Number', value: '00000000000191' }
        ]
    },
    'market-snapshot': {
        name: 'Market Snapshot',
        desc: 'Consolidated financial snapshot in 1 call: PTAX Forex rates, crypto spot prices, and macro indicators.',
        params: []
    },
    lei: {
        name: 'Global LEI (GLEIF)',
        desc: 'Global Corporate Identity (ISO 17442) in 200+ jurisdictions via GLEIF (CC0 1.0 Public Domain).',
        params: [
            { key: 'lei', label: 'LEI Code (20 chars) or Company Name', value: '5493006MHB84DD0ZWV18' }
        ]
    },
    ofac: {
        name: 'OFAC and Web3 AML',
        desc: 'Official 4-block sanctions (US OFAC SDN, UN, EU FSFi, UK OFSI) for EVM/Solana/BTC/Tron wallets and entities + live Base Mainnet AML.',
        params: [
            { key: 'target', label: '0x EVM Wallet, LEI, or Entity Name', value: '0x8589427373d6d84e98730d7795d8f6f8731fda16' }
        ]
    },
    notarize: {
        name: 'M2M Notarization',
        desc: 'Proof-of-Existence and UTC Timestamp signed with ECDSA secp256k1 for agent logs and contracts.',
        params: [
            { key: 'content', label: 'Text or SHA-256 Hash to Notarize', value: 'Grid402-M2M-Autonomous-Contract-v1' }
        ]
    },
    'global-markets': {
        name: 'World Markets and ECB',
        desc: 'Global Exchange Settlement Calendar (US NYSE/Fed, EU TARGET2, UK LSE, BR B3) + 30+ ECB FX rates.',
        params: [
            { key: 'market', label: 'Market (US, EU, UK, BR)', value: 'US' },
            { key: 'base', label: 'Base Currency (USD, EUR, GBP, BRL)', value: 'USD' }
        ]
    },
    extract: {
        name: 'Web-to-Markdown Extractor',
        desc: 'SSRF-hardened webpage fetcher returning LLM-ready clean Markdown, metadata, and absolute links.',
        params: [
            { key: 'url', label: 'Public URL (HTTP/HTTPS)', value: 'https://example.com' }
        ]
    },
    'email-verify': {
        name: 'B2B Email Deliverability Audit',
        desc: 'Zero-PII email audit: RFC syntax, DNS MX, SPF, DMARC, disposable domain detection, and score 0-100.',
        params: [
            { key: 'email', label: 'Corporate Email Address', value: 'contato@grid402.online' }
        ]
    },
    'token-safety': {
        name: 'Multi-Chain Token Security Audit',
        desc: 'GoPlus + DexScreener audit across Base, Ethereum, Polygon, Arbitrum, and Solana: score 0-100, honeypot/tax flags, and DEX liquidity.',
        params: [
            { key: 'chain', label: 'Chain (base, ethereum, polygon, arbitrum, solana)', value: 'base' },
            { key: 'address', label: 'EVM (0x...) or Solana Base58 Address', value: '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913' }
        ]
    },
    'prediction-markets': {
        name: 'Normalized Prediction Markets',
        desc: 'Normalized 0-100% odds, 24h volume and liquidity aggregated from Polymarket Gamma and Kalshi Public API v2.',
        params: [
            { key: 'q', label: 'Search Query (optional)', value: 'bitcoin' },
            { key: 'source', label: 'Source (all, polymarket, kalshi)', value: 'all' },
            { key: 'limit', label: 'Max Results (1 to 20)', value: '5' }
        ]
    },
    'sec-company': {
        name: 'SEC EDGAR Company Lookup',
        desc: 'US SEC EDGAR corporate profile (CIK, SIC, exchanges), 10-K/10-Q/8-K filings, and optional bounded XBRL facts.',
        params: [
            { key: 'ticker', label: 'Ticker Symbol (e.g., AAPL)', value: 'AAPL' },
            { key: 'forms', label: 'Forms CSV (optional)', value: '10-K,10-Q' },
            { key: 'limit', label: 'Max Filings (1 to 25)', value: '5' }
        ]
    },
    'abn': {
        name: 'Australia ABN/ACN (ASIC)',
        desc: 'Australian corporate ABN and ACN register lookup via official ASIC Company Dataset (data.gov.au, CC BY 3.0 AU).',
        params: [
            { key: 'abn', label: 'ABN (11 digits)', value: '53004085616' },
            { key: 'acn', label: 'or ACN (9 digits)', value: '' }
        ]
    },
    'vuln-audit': {
        name: 'Package & CVE Vulnerability Audit',
        desc: 'Deterministic audit across npm, PyPI, Go, Maven, Packagist, and crates.io or CVE/GHSA combining OSV.dev and CISA KEV.',
        params: [
            { key: 'id', label: 'CVE or GHSA ID (optional)', value: 'CVE-2021-44228' },
            { key: 'ecosystem', label: 'Ecosystem (package mode)', value: '' },
            { key: 'package', label: 'Package Name (package mode)', value: '' }
        ]
    },
    'chain-telemetry': {
        name: 'Multi-Chain Live Telemetry',
        desc: 'Live RPC block/slot, gas/priority fees, RPC latency, and DeFiLlama TVL across Base, Ethereum, Polygon, Arbitrum, and Solana.',
        params: [
            { key: 'chain', label: 'Chain (base, ethereum, polygon, arbitrum, solana)', value: 'base' }
        ]
    },
    pass: {
        name: 'x402 Session Pass',
        desc: 'Prepaid M2M credit pass (400 to 6,000 credits; 1 credit = 0.0050 USDC) for sub-15ms execution with zero block wait.',
        params: [
            { key: 'status', label: 'Check Existing Pass (optional)', value: '' }
        ]
    },
    compliance: {
        name: 'Compliance 360',
        desc: 'Unified risk and entity integrity score (0 to 100) cross-checking Federal Revenue and CGU.',
        params: [
            { key: 'cnpj', label: 'Company CNPJ Number', value: '00000000000191' }
        ]
    },
    sanctions: {
        name: 'CGU Sanctions',
        desc: 'Checks administrative sanctions and contracting bans in official CEIS and CNEP databases.',
        params: [
            { key: 'cnpj', label: 'Company CNPJ Number', value: '00000000000191' }
        ]
    },
    simples: {
        name: 'Simples Nacional',
        desc: 'Official tax regime inquiry for Simples Nacional and SIMEI with Federal Revenue.',
        params: [
            { key: 'cnpj', label: 'Company CNPJ Number', value: '00000000000191' }
        ]
    },
    workdays: {
        name: 'ANBIMA Workdays',
        desc: 'Banking business days calculator with date interval counts and D+N target date projection.',
        params: [
            { key: 'start_date', label: 'Start Date (YYYY-MM-DD)', value: '2026-11-06' },
            { key: 'days', label: 'Business Days to Add', value: '5' }
        ]
    },
    indicators: {
        name: 'BACEN Indicators',
        desc: 'Official Central Bank interest rates (Selic target and daily), annual/daily CDI, and 12m IPCA.',
        params: []
    },
    holidays: {
        name: 'National Holidays',
        desc: 'Official calendar of banking and statutory holidays according to Brazilian legislation.',
        params: [
            { key: 'year', label: 'Calendar Year', value: '2026' }
        ]
    },
    cnpj: {
        name: 'Federal Revenue CNPJ',
        desc: 'Corporate registration and tax standing query with the Brazilian Federal Revenue.',
        params: [
            { key: 'cnpj', label: 'Company CNPJ Number', value: '00000000000191' }
        ]
    },
    cep: {
        name: 'National Postal Code (CEP)',
        desc: 'Complete Brazilian postal address, street lookup, and IBGE city code resolution.',
        params: [
            { key: 'code', label: 'Postal Code (CEP)', value: '01310100' }
        ]
    },
    forex: {
        name: 'Official PTAX Forex',
        desc: 'Official exchange rates for fiat currencies USD, EUR, and GBP to BRL.',
        params: []
    },
    crypto: {
        name: 'Spot Crypto Rates',
        desc: 'Real-time spot rates for digital assets BTC and ETH in USD and BRL.',
        params: [
            { key: 'symbol', label: 'Asset Symbol', value: 'BTC' }
        ]
    },
    dns: {
        name: 'DNS Resolution',
        desc: 'Authoritative resolution of DNS zone records A, AAAA, MX, TXT, NS, and CNAME.',
        params: [
            { key: 'domain', label: 'Domain Name', value: 'base.org' }
        ]
    },
    ssl: {
        name: 'TLS and SSL Certificate',
        desc: 'Cryptographic TLS certificate audit on port 443, certificate chain, and validity.',
        params: [
            { key: 'host', label: 'Audit Host', value: 'base.org' }
        ]
    },
    asn: {
        name: 'BGP and ASN Intelligence',
        desc: 'BGP Autonomous System Identification, CIDR IP address block, and network operator.',
        params: [
            { key: 'ip', label: 'IP Address', value: '1.1.1.1' }
        ]
    },
    summary: {
        name: 'Operational Summary',
        desc: 'Consolidated telemetry and real-time operational status of all Grid402 services.',
        params: []
    },
    verify: {
        name: 'Oracle Verifier',
        desc: 'Instant mathematical validation of secp256k1 signatures and cryptographic oracle proofs.',
        params: []
    }
};

let currentLanguage = 'en';

/**
 * Traduz uma chave com substituicao opcional de parametros
 */
function t(key, params = {}) {
    let str = (GRID402_I18N[currentLanguage] && GRID402_I18N[currentLanguage][key]) 
           || (GRID402_I18N['en'] && GRID402_I18N['en'][key]) 
           || (GRID402_I18N['pt'] && GRID402_I18N['pt'][key]) 
           || key;
    for (const [k, v] of Object.entries(params)) {
        str = str.replace(new RegExp(`\\{${k}\\}`, 'g'), v);
    }
    return str;
}

/**
 * Aplica o idioma em todos os elementos com data-i18n
 */
function setLanguage(lang) {
    if (!GRID402_I18N[lang]) lang = 'en';
    currentLanguage = lang;
    try {
        localStorage.setItem('grid402_lang', lang);
    } catch (_) {}

    document.documentElement.lang = (lang === 'en') ? 'en' : 'pt-BR';

    // Atualiza classes do switcher
    const ptBtn = document.getElementById('lang-btn-pt');
    const enBtn = document.getElementById('lang-btn-en');
    if (ptBtn && enBtn) {
        if (lang === 'pt') {
            ptBtn.classList.add('active');
            enBtn.classList.remove('active');
        } else {
            enBtn.classList.add('active');
            ptBtn.classList.remove('active');
        }
    }

    // Traducao de texto em elementos simples
    document.querySelectorAll('[data-i18n]').forEach(el => {
        const key = el.getAttribute('data-i18n');
        if (GRID402_I18N[lang][key]) {
            el.textContent = GRID402_I18N[lang][key];
        }
    });

    // Traducao de elementos com HTML interno
    document.querySelectorAll('[data-i18n-html]').forEach(el => {
        const key = el.getAttribute('data-i18n-html');
        if (GRID402_I18N[lang][key]) {
            el.innerHTML = GRID402_I18N[lang][key];
        }
    });

    // Traducao de placeholders
    document.querySelectorAll('[data-i18n-placeholder]').forEach(el => {
        const key = el.getAttribute('data-i18n-placeholder');
        if (GRID402_I18N[lang][key]) {
            el.placeholder = GRID402_I18N[lang][key];
        }
    });

    // Traducao de titulos (title attribute)
    document.querySelectorAll('[data-i18n-title]').forEach(el => {
        const key = el.getAttribute('data-i18n-title');
        if (GRID402_I18N[lang][key]) {
            el.title = GRID402_I18N[lang][key];
        }
    });

    // Atualiza contadores e textos dinamicos do header
    const badgeText = document.getElementById('badge-live-text');
    if (badgeText) {
        const count = badgeText.getAttribute('data-i18n-count') || '31';
        const solOn = badgeText.getAttribute('data-solana-enabled') !== '0';
        const nets = solOn ? 'Base · Polygon · Arbitrum · Solana' : 'Base · Polygon · Arbitrum';
        badgeText.textContent = (lang === 'en')
            ? `${nets} • ${count}/${count} Services Operational`
            : `${nets} • ${count}/${count} Serviços Operantes`;
    }

    // Atualiza presets do playground se a funcao existir
    if (typeof selectPlaygroundPreset === 'function' && typeof currentPlaygroundPreset !== 'undefined') {
        selectPlaygroundPreset(currentPlaygroundPreset);
    }

    // Atualiza botoes do preset bar no playground
    if (typeof playgroundPresets !== 'undefined') {
        Object.keys(playgroundPresets).forEach(k => {
            const btn = document.getElementById('preset-btn-' + k);
            if (btn) {
                const nameSpan = btn.querySelector('.preset-btn-name span:last-child');
                if (nameSpan) {
                    nameSpan.textContent = (lang === 'en' && playgroundPresets_en[k])
                        ? playgroundPresets_en[k].name
                        : playgroundPresets[k].name;
                }
            }
        });
    }

    // Recalcula calculadora de ROI para atualizar textos monetarios
    if (typeof updateRoiCalc === 'function') {
        const slider = document.getElementById('roi-slider-input');
        if (slider) updateRoiCalc(slider.value);
    }

    // Atualiza botoes de preset da calculadora ROI (40 Starter / 120 Pro / 300 / 600 Fleet)
    const roiPresetBtns = document.querySelectorAll('.roi-presets-row .roi-preset-btn');
    if (roiPresetBtns && roiPresetBtns.length === 4) {
        const vals = [40, 120, 300, 600];
        roiPresetBtns.forEach((b, idx) => {
            const v = vals[idx];
            b.textContent = (lang === 'en')
                ? v.toLocaleString('en-US') + '/mo'
                : v.toLocaleString('pt-BR') + '/mês';
        });
    }

    // Atualiza textos de rodape e modal Web3
    const footerCopy = document.getElementById('footer-copyright-text');
    if (footerCopy) {
        const yr = new Date().getFullYear();
        footerCopy.textContent = t('footer.copyright', { year: yr });
    }
    const footerFee = document.getElementById('footer-fee-text');
    if (footerFee) {
        footerFee.textContent = t('footer.fee', { price: '0.0050' });
    }
    const auditBadge = document.getElementById('audit-overall-badge');
    if (auditBadge && auditBadge.classList.contains('badge-pending') && (auditBadge.textContent.includes('AGUARDANDO') || auditBadge.textContent.includes('AWAITING'))) {
        auditBadge.textContent = (lang === 'en') ? 'AWAITING ANALYSIS' : 'AGUARDANDO ANÁLISE';
    }
    ['audit-step-1-status', 'audit-step-2-status', 'audit-step-3-status'].forEach(id => {
        const st = document.getElementById(id);
        if (st && (st.textContent === 'Aguardando' || st.textContent === 'Pending')) {
            st.textContent = (lang === 'en') ? 'Pending' : 'Aguardando';
        }
    });
    const copyOracleBtn = document.getElementById('btn-copy-oracle');
    if (copyOracleBtn && !copyOracleBtn.textContent.includes('✓')) {
        copyOracleBtn.textContent = (lang === 'en') ? '📋 Copy' : '📋 Copiar';
    }
    const web3HashInp = document.getElementById('web3-hash-direct-input');
    if (web3HashInp) {
        web3HashInp.placeholder = (lang === 'en')
            ? '0x... (Transaction hash on Base Mainnet)'
            : '0x... (Hash da transação gerado na Base)';
    }
    const manualInp = document.getElementById('playground-manual-input');
    if (manualInp) {
        manualInp.placeholder = (lang === 'en')
            ? 'Paste the JSON response containing the _oracle_proof block...'
            : 'Cole o JSON da resposta contendo o bloco _oracle_proof...';
    }
    const rlFlow = document.getElementById('pg-rl-checkout-flow');
    const rlStripe = document.getElementById('pg-rl-stripe-checkout');
    const rlPix = document.getElementById('pg-rl-pix-checkout');
    if (rlFlow && rlStripe && rlPix) {
        if (lang === 'en') {
            rlFlow.appendChild(rlStripe);
            rlFlow.appendChild(rlPix);
            rlStripe.style.borderColor = 'rgba(0, 240, 255, 0.65)';
            rlPix.style.borderColor = 'rgba(16, 185, 129, 0.3)';
        } else {
            rlFlow.appendChild(rlPix);
            rlFlow.appendChild(rlStripe);
            rlPix.style.borderColor = 'rgba(16, 185, 129, 0.55)';
            rlStripe.style.borderColor = 'rgba(0, 240, 255, 0.3)';
        }
    }
    const rlGenBtn = document.getElementById('btn-pg-rl-gen-pix');
    if (rlGenBtn && !rlGenBtn.disabled) {
        const isStarter = (typeof pgInlinePixTier !== 'undefined' && pgInlinePixTier === 'starter');
        rlGenBtn.textContent = isStarter
            ? (lang === 'en' ? '⚡ Generate Pix QR (R$ 12.00)' : '⚡ Gerar QR Code Pix (R$ 12,00)')
            : (lang === 'en' ? '⚡ Generate Pix QR (R$ 4.90)' : '⚡ Gerar QR Code Pix (R$ 4,90)');
    }
}

/**
 * Inicializacao automatica na carga: respeita preferencia salva ou detecta pt-BR no 1o acesso
 */
document.addEventListener('DOMContentLoaded', () => {
    let saved = null;
    try {
        const urlLang = (new URLSearchParams(window.location.search).get('lang') || '').trim().toLowerCase();
        if (urlLang === 'pt' || urlLang === 'pt-br') {
            saved = 'pt';
        } else if (urlLang === 'en' || urlLang === 'en-us') {
            saved = 'en';
        }
    } catch (_) {}
    if (!saved) {
        try {
            saved = localStorage.getItem('grid402_lang');
        } catch (_) {}
    }
    if (!saved) {
        const navLang = ((typeof navigator !== 'undefined' && (navigator.language || navigator.userLanguage)) || '').toLowerCase();
        saved = navLang.startsWith('pt') ? 'pt' : 'en';
    }
    setLanguage(saved);
});
