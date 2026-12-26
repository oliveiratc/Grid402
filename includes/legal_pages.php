<?php
/**
 * Grid402 // Conteúdo Legal Bilíngue (HTML SSR + JSON Estruturado) para /terms, /privacy, /cookies e /dpa
 *
 * Centraliza a conformidade LGPD (Lei nº 13.709/2018), GDPR (Regulamento (UE) 2016/679),
 * Marco Civil da Internet (Lei nº 12.965/2014), CDC / Decreto nº 7.962/2013, Diretiva ePrivacy
 * e Diretiva 2011/83/UE Art. 16(m). Todos os dados identificadores são lidos de grid402_legal_identity().
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    http_response_code(403);
    exit('Acesso direto proibido.');
}

/**
 * Retorna a matriz de suboperadores e finalidades para /privacy e /dpa.
 */
function grid402_legal_subprocessors(): array {
    $subs = [
        [
            'name' => 'Hostinger / Provedor de Hospedagem VPS/Web',
            'role' => 'Infraestrutura Web, PHP, armazenamento local criptografado e TLS',
            'region' => 'Uniao Europeia / Global (conforme datacenter contratado)',
            'data_scope' => 'Requisicoes HTTP, logs tecnicos com IP truncado e registros JSON operacionais',
            'safeguard' => 'DPA padrao + SCCs / clausulas contratuais',
        ],
        [
            'name' => 'Mercado Pago (MercadoLivre / Meli)',
            'role' => 'Processamento de pagamentos Pix, Checkout Pro e assinaturas BRL',
            'region' => 'Brasil',
            'data_scope' => 'E-mail de recibo (armazenado no Grid402 apenas como SHA-256), valor e status da transacao',
            'safeguard' => 'Controlador/Operador regulado pelo BCB / LGPD Brasil',
        ],
        [
            'name' => 'Coinbase CDP / PayAI / RPCs Publicos EVM & Solana',
            'role' => 'Verificacao e liquidacao de micropagamentos on-chain HTTP x402 em USDC',
            'region' => 'Global / Redes Publicas Blockchain',
            'data_scope' => 'Enderecos de carteira 0x / Solana e hashes de transacao (registros publicos de blockchain)',
            'safeguard' => 'Dados estritamente publicos de razao distribuida; sem vinculacao nominal no Grid402',
        ],
        [
            'name' => 'Umami Cloud (Telemetria Anonima, sem Cookies de Rastreamento)',
            'role' => 'Metricas agregadas de navegacao web (sem envio de CNPJ, e-mail ou order_id)',
            'region' => 'Uniao Europeia / EUA',
            'data_scope' => 'Pageviews, eventos agregados e agente anonimo',
            'safeguard' => 'Privacy by design sem cookies persistentes nem identificadores pessoais',
        ],
        [
            'name' => 'Google Cloud Storage (GCS) — Backup Criptografado Completo',
            'role' => 'Armazenamento redundante de snapshots completos (.g402bak AES-256-GCM)',
            'region' => 'Regiao configurada no bucket GCS',
            'data_scope' => 'Todos os arquivos criticos do storage, sempre criptografados na origem em AES-256-GCM',
            'safeguard' => 'Criptografia cliente AES-256-GCM + DPA Google Cloud / SCCs',
        ],
        [
            'name' => 'Telegram / GitHub Private Repo — Backup Off-site Zero-PII',
            'role' => 'Redundancia secundaria estritamente sem arquivos PII (pii_segregated: true)',
            'region' => 'Global',
            'data_scope' => 'Exclusivamente metricas e configuracoes nao pessoais (growth.json, mp_orders.json, mp_subscriptions.json e fila de passes sao excluidos)',
            'safeguard' => 'Segregacao obrigatoria Zero-PII + criptografia AES-256-GCM',
        ],
    ];

    $adsCfg = function_exists('grid402_get_ads_tracking_config') ? grid402_get_ads_tracking_config() : ['enabled' => false];
    if (!empty($adsCfg['enabled'])) {
        $subs[] = [
            'name' => 'Google Analytics 4 / Google Ads (Google LLC — Opt-in Consent Mode v2)',
            'role' => 'Medicao opcional de campanhas e conversoes de checkout (sem envio de CNPJ, e-mail ou token)',
            'region' => 'EUA / Global',
            'data_scope' => 'Eventos agregados de funil e ID de transacao anonimo mediante consentimento previo',
            'safeguard' => 'Google Consent Mode v2 (denied por padrao) + DPA Google / SCCs',
        ];
    }

    return $subs;
}

/**
 * Monta payload estruturado + HTML SSR para uma rota legal específica: terms, privacy, cookies, dpa.
 *
 * @return array{title:string,description:string,heading:string,html:string,json:array<string,mixed>}
 */
function grid402_build_legal_page(string $slug): array {
    $id = function_exists('grid402_legal_identity')
        ? grid402_legal_identity()
        : [
            'legal_name' => 'Grid402',
            'legal_doc' => 'Configurar GRID402_LEGAL_DOC no .env',
            'legal_address' => 'Configurar GRID402_LEGAL_ADDRESS no .env',
            'dpo_name' => 'Encarregado de Dados (DPO)',
            'dpo_email' => 'privacidade@grid402.online',
            'support_email' => 'contato@grid402.online',
            'is_placeholder' => true,
        ];

    $year = date('Y');
    $safeName = htmlspecialchars((string) $id['legal_name'], ENT_QUOTES, 'UTF-8');
    $safeDoc = htmlspecialchars((string) $id['legal_doc'], ENT_QUOTES, 'UTF-8');
    $safeAddr = htmlspecialchars((string) $id['legal_address'], ENT_QUOTES, 'UTF-8');
    $safeDpoName = htmlspecialchars((string) $id['dpo_name'], ENT_QUOTES, 'UTF-8');
    $safeDpoEmail = htmlspecialchars((string) $id['dpo_email'], ENT_QUOTES, 'UTF-8');
    $safeSupportEmail = htmlspecialchars((string) $id['support_email'], ENT_QUOTES, 'UTF-8');
    $updatedAt = '2026-12-01';

    $identityBoxHtml = '<div data-nosnippet style="padding:.85rem 1rem;border-radius:10px;background:#0F172A;border:1px solid #1E2C4F;margin-bottom:1.25rem;font-size:.9rem;">'
        . '<strong>Controlador / Fornecedor (Decreto 7.962/2013 &amp; GDPR Art. 13):</strong> ' . $safeName
        . ' · <strong>Documento:</strong> ' . $safeDoc
        . '<br><strong>Endereço:</strong> ' . $safeAddr
        . '<br><strong>Suporte:</strong> <a href="mailto:' . $safeSupportEmail . '">' . $safeSupportEmail . '</a>'
        . ' · <strong>Encarregado / DPO (' . $safeDpoName . '):</strong> <a href="mailto:' . $safeDpoEmail . '">' . $safeDpoEmail . '</a>'
        . '<br><span style="font-size:.82rem;color:#94A3B8;">Aviso: este documento eletrônico integra os instrumentos de governança do serviço e deve passar por revisão jurídica final conforme o enquadramento fiscal/societário definitivo.</span>'
        . '</div>';

    if ($slug === 'terms') {
        $html = $identityBoxHtml . '<div data-i18n-html="inst.terms.body">'
            . '<p>Estes Termos de Uso regulam o acesso ao hub de APIs e utilitários M2M/web <strong>Grid402</strong> (36 serviços de dados públicos, indicadores oficiais, utilitários de rede e verificação criptográfica).</p>'
            . '<h2>1. Objeto e Fornecimento "AS-IS"</h2>'
            . '<p>O Grid402 consolida e assina criptograficamente dados obtidos de fontes governamentais abertas (<code>official_open_data</code>) e feeds técnicos de terceiros (<code>third_party_api</code>). Os resultados são informativos, baseados em <strong>regras determinísticas explícitas</strong> ("Pronto para IA") e <strong>não constituem</strong> decisão automatizada vinculante, assessoria jurídica, consultoria financeira ou emissão de crédito.</p>'
            . '<h2>2. Escopo das Fontes e Licenças Upstream</h2>'
            . '<ul>'
            . '<li><strong>Dados Públicos Oficiais Brasileiros:</strong> Receita Federal (CNPJ/Simples), Banco Central do Brasil (PTAX Olinda e SGS), CGU (CEIS/CNEP — sem base de acordos de leniência) sob a LAI (Lei nº 12.527/2011) e Decreto nº 8.777/2016. Consultas de MEI (natureza jurídica <code>213-5</code>) passam por supressão de CPF na razão social e mascaramento territorial.</li>'
            . '<li><strong>Sanções Internacionais (PJ e Cripto):</strong> Índice particionado de Pessoas Jurídicas e endereços cripto (OFAC SDN, ONU, EU FSFi, UK OFSI sob <em>Open Government Licence v3.0</em>). Registros nominais de pessoas naturais não integram o índice pesquisável por nome.</li>'
            . '<li><strong>Licenças de Terceiros e Não Afiliação:</strong> Vulnerabilidades (OSV.dev sob <code>CC-BY 4.0</code> + CISA KEV), taxas de referência (ECB sem endosso oficial) e calendários (ANBIMA/FEBRABAN/B3/NYSE/LSE em caráter meramente descritivo, sem afiliação ou patrocínio).</li>'
            . '<li><strong>Atestação Criptográfica (/api/v1/notarize):</strong> Fornece carimbo SHA-256 + assinatura ECDSA secp256k1 (RFC 8785). <strong>Não possui fé pública notarial</strong>, não substitui tabelionato nem equivale a ICP-Brasil (ITI) ou Qualified Timestamping Service (eIDAS QTS).</li>'
            . '<li><strong>Extração Web (/api/v1/extract):</strong> Processamento estritamente transiente em memória com respeito a <code>robots.txt</code>, proteção SSRF e lista de opt-out de domínios (<code>HTTP 403 DomainOptOut</code>). Solicitações de exclusão de domínio devem ser enviadas a <a href="mailto:' . $safeSupportEmail . '">' . $safeSupportEmail . '</a>.</li>'
            . '</ul>'
            . '<h2>3. Pagamentos x402, Session Pass, Arrependimento (CDC) e Diretiva UE</h2>'
            . '<ul>'
            . '<li><strong>Cobrança Justa (Zero Cobrança em Falha):</strong> Falhas de servidor ou indisponibilidade de fonte oficial (HTTP 503) antes da entrega do dado útil abortam a liquidação x402 ou geram estorno automático dos créditos do Session Pass.</li>'
            . '<li><strong>Brasil — Direito de Arrependimento (CDC Art. 49):</strong> Compras de Session Pass via Pix, cartão ou assinatura têm direito de arrependimento em até <strong>7 (sete) dias corridos</strong> para saldo integralmente não utilizado (créditos ainda disponíveis), mediante solicitação ao suporte com comprovante do pedido.</li>'
            . '<li><strong>União Europeia — Diretiva 2011/83/UE Art. 16(m):</strong> Ao marcar a caixa de confirmação prévia no checkout, o consumidor solicita o início imediato do fornecimento digital de créditos e reconhece a perda do direito de desistência em relação aos créditos efetivamente consumidos.</li>'
            . '<li><strong>Liquidações On-chain HTTP x402 (USDC):</strong> Transações blockchain em redes EVM/Solana remuneram execuções atômicas instantâneas e são finais na rede após entrega bem-sucedida da resposta.</li>'
            . '<li><strong>Cancelamento de Assinatura BRL:</strong> Pode ser feito a qualquer momento via <a href="/payment-dashboard">/payment-dashboard</a> ou <a href="/pass">/pass</a> informando <code>subscription_id</code> + token <code>pass_g402_...</code> ou o e-mail utilizado na contratação.</li>'
            . '</ul>'
            . '<h2>4. Propriedade Intelectual e Foro</h2>'
            . '<p>© ' . $year . ' <strong>' . $safeName . '</strong>. Todos os direitos reservados quanto ao software, engine HTTP 402, Session Pass, marcas e documentação (Leis nº 9.609/1998 e nº 9.610/1998). Aplicam-se as leis da República Federativa do Brasil, sem prejuízo de normas imperativas de proteção ao consumidor ou dados pessoais do domicílio do usuário.</p>'
            . '</div>';

        return [
            'title' => 'Termos de Uso e Base Legal - Grid402',
            'description' => 'Termos de Uso, garantias CDC Art. 49, Diretiva UE 2011/83/UE, licenças open data e limites de responsabilidade do Grid402.',
            'heading' => 'Termos de Uso e Marco Legal',
            'html' => $html,
            'json' => [
                'document' => 'Terms of Service',
                'version' => '2026-12',
                'updated_at' => $updatedAt,
                'operator' => $id,
                'cooling_off' => [
                    'brazil_cdc_art_49' => '7 calendar days refund window for unused prepaid credits.',
                    'eu_directive_2011_83_art_16m' => 'Explicit clickwrap acknowledgment of immediate digital execution and waiver for consumed credits.',
                ],
                'notarize_disclaimer' => 'Technical SHA-256 + ECDSA secp256k1 attestation only; not equivalent to public notary, ICP-Brasil ITI, or eIDAS QTS.',
                'links' => ['privacy' => '/privacy', 'cookies' => '/cookies', 'dpa' => '/dpa', 'trust' => '/trust'],
            ],
        ];
    }

    if ($slug === 'privacy') {
        $subsRows = '';
        foreach (grid402_legal_subprocessors() as $sub) {
            $subsRows .= '<tr>'
                . '<td><strong>' . htmlspecialchars($sub['name'], ENT_QUOTES, 'UTF-8') . '</strong></td>'
                . '<td>' . htmlspecialchars($sub['role'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars($sub['region'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars($sub['safeguard'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '</tr>';
        }

        $html = $identityBoxHtml . '<div data-i18n-html="inst.privacy.body">'
            . '<p>Esta Política de Privacidade descreve com transparência como tratamos dados operacionais e pessoais mínimos em conformidade com a <strong>LGPD (Lei nº 13.709/2018)</strong>, o <strong>GDPR (Regulamento (UE) 2016/679)</strong> e o <strong>Marco Civil da Internet (Lei nº 12.965/2014)</strong>.</p>'
            . '<h2>1. Dados que Tratamos e Minimizamos (Privacy by Design)</h2>'
            . '<ul>'
            . '<li><strong>Consultas de Pessoas Jurídicas e Dados Abertos:</strong> Os endpoints corporativos focam em Pessoas Jurídicas (LGPD Art. 1º / GDPR Considerando 14). Em MEI (natureza jurídica <code>213-5</code>), suprimimos CPF da razão social e mascaramos logradouro/número para município e UF. O índice de sanções filtra nomes de pessoas naturais na origem.</li>'
            . '<li><strong>Session Pass, Pix e Assinaturas BRL:</strong> O token <code>pass_g402_...</code> é pseudônimo. Quando um e-mail é informado no checkout Mercado Pago ou assinatura recorrente, armazenamos apenas o resumo irreversível <code>SHA-256</code> (<code>payer_email_hash</code>) para reconciliação e cancelamento alternativo.</li>'
            . '<li><strong>Verificador de E-mail B2B (/api/v1/email-verify):</strong> Utilize sempre <code>POST /api/v1/email-verify</code> com corpo JSON para evitar exposição de endereços em URLs/logs de acesso. A checagem é estritamente transiente em memória.</li>'
            . '<li><strong>Programa Builders (/growth):</strong> Coleta nome, e-mail e URL de repositório exclusivamente mediante consentimento explícito prévio (<code>privacy_consent</code>), passível de revogação e eliminação imediata via canal DSAR.</li>'
            . '<li><strong>Logs Técnicos e IP Truncado:</strong> Registros operacionais utilizam IP truncado/HMAC-SHA256 e lookup GeoIP externo desativado por padrão (<code>GRID402_ENABLE_EXTERNAL_GEOIP_LOOKUP=false</code>). Backups enviados a canais secundários (Telegram/GitHub) passam por segregação <strong>Zero-PII</strong>.</li>'
            . '</ul>'
            . '<h2>2. Bases Legais e Prazos de Retenção</h2>'
            . '<ul>'
            . '<li><strong>Execução de Contrato (LGPD Art. 7º, V / GDPR Art. 6(1)(b)):</strong> Gestão de créditos Session Pass, assinaturas e entregas de API/Dossiê.</li>'
            . '<li><strong>Cumprimento de Obrigação Legal (LGPD Art. 7º, II / Marco Civil Art. 15):</strong> Logs técnicos mantidos sob sigilo com expurgo automatizado após <strong>180 dias</strong> (<code>GRID402_LOG_RETENTION_DAYS=180</code>).</li>'
            . '<li><strong>Legítimo Interesse e Segurança (LGPD Art. 7º, IX / GDPR Art. 6(1)(f)):</strong> Proteção anti-replay de hashes on-chain (7 dias), detecção de fraude e prevenção SSRF.</li>'
            . '<li><strong>Consentimento (LGPD Art. 7º, I / GDPR Art. 6(1)(a)):</strong> Cadastro voluntário no Programa Builders (/growth).</li>'
            . '</ul>'
            . '<h2>3. Suboperadores e Transferências Internacionais</h2>'
            . '<div style="overflow-x:auto;"><table><thead><tr><th>Suboperador</th><th>Finalidade</th><th>Região</th><th>Salvaguarda</th></tr></thead><tbody>'
            . $subsRows
            . '</tbody></table></div>'
            . '<h2>4. Direitos dos Titulares (DSAR — LGPD Art. 18 / GDPR Arts. 15–22)</h2>'
            . '<p>Você pode solicitar confirmação de tratamento, acesso, correção, portabilidade, oposição, revogação de consentimento ou eliminação (incluindo exclusão de dados do <code>/growth</code> ou pedido de opt-out de domínio no <code>/extract</code>) enviando e-mail para nosso Encarregado / DPO: <a href="mailto:' . $safeDpoEmail . '">' . $safeDpoEmail . '</a>. Resposta em até 15 dias úteis (LGPD) / 30 dias (GDPR).</p>'
            . '</div>';

        return [
            'title' => 'Política de Privacidade (LGPD & GDPR) - Grid402',
            'description' => 'Bases legais LGPD e GDPR, minimização de dados, retenção máxima de 180 dias, tabela de suboperadores e canal DSAR do Grid402.',
            'heading' => 'Política de Privacidade (LGPD & GDPR)',
            'html' => $html,
            'json' => [
                'document' => 'Privacy Policy',
                'version' => '2026-12',
                'updated_at' => $updatedAt,
                'controller' => $id,
                'retention_days' => 180,
                'subprocessors' => grid402_legal_subprocessors(),
                'dsar_contact' => $id['dpo_email'],
                'links' => ['terms' => '/terms', 'cookies' => '/cookies', 'dpa' => '/dpa'],
            ],
        ];
    }

    if ($slug === 'cookies') {
        $adsCfg = function_exists('grid402_get_ads_tracking_config') ? grid402_get_ads_tracking_config() : ['enabled' => false];
        $adsEnabled = !empty($adsCfg['enabled']);
        $cookiesTable = [
            ['name' => 'g402_pass_token', 'type' => 'Cookie Funcional / Estritamente Necessário (HttpOnly, SameSite=Lax)', 'ttl' => '30 dias', 'purpose' => 'Autenticação de sessão do Session Pass no /payment-dashboard sem expor o token na URL (?token=).'],
            ['name' => 'g402_lang / grid402_lang', 'type' => 'Armazenamento Local Funcional (localStorage)', 'ttl' => 'Persistente no navegador', 'purpose' => 'Lembrar o idioma escolhido (PT-BR / EN).'],
            ['name' => 'grid402_active_pass_token', 'type' => 'Armazenamento Local Funcional (localStorage)', 'ttl' => 'Sessão / Browser', 'purpose' => 'Compartilhar token Session Pass selecionado entre playground, /pass e /dossie-kyb.'],
            ['name' => 'Umami Analytics (Cookieless)', 'type' => 'Telemetria Agregada sem Cookies', 'ttl' => 'Sem cookies persistentes', 'purpose' => 'Contagem anônima de pageviews sem gravar cookies de rastreamento nem identificadores como CNPJ ou order_id.'],
        ];
        if ($adsEnabled) {
            $cookiesTable[] = ['name' => 'grid402_ads_consent_v1', 'type' => 'Armazenamento Local Funcional (localStorage)', 'ttl' => 'Persistente no navegador', 'purpose' => 'Registrar sua escolha de consentimento (granted/denied) para o Google Consent Mode v2.'];
            $cookiesTable[] = ['name' => '_ga / _ga_* / _gcl_aw', 'type' => 'Cookies Opcionais de Medição e Conversão (Google Opt-in)', 'ttl' => '90 dias a 2 anos', 'purpose' => 'Ativados apenas mediante consentimento explícito para medir desempenho de campanhas Google Ads e GA4 sem coletar CNPJ, e-mail ou token.'];
        }
        $rowsHtml = '';
        foreach ($cookiesTable as $c) {
            $rowsHtml .= '<tr><td><code>' . htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') . '</code></td>'
                . '<td>' . htmlspecialchars($c['type'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars($c['ttl'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars($c['purpose'], ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }
        $introCookies = $adsEnabled
            ? '<p>O Grid402 utiliza mecanismos <strong>estritamente necessários</strong> ao funcionamento do Session Pass e, opcionalmente, medição de campanhas Google Ads/GA4 sob <strong>Google Consent Mode v2</strong> (<code>denied</code> por padrão, ativada apenas após seu consentimento explícito — LGPD Art. 7º, I / ePrivacy Art. 5(3)).</p>'
            : '<p>O Grid402 utiliza exclusivamente mecanismos <strong>estritamente necessários</strong> ao funcionamento da autenticação de Session Pass e preferências de interface, sem cookies publicitários ou de rastreamento entre sites ativos neste ambiente (ePrivacy Directive Art. 5(3) / LGPD Art. 7º). Tags opcionais de medição via Google Consent Mode v2 permanecem desativadas e, quando habilitadas, exigem consentimento explícito prévio.</p>';
        $manageCookiesExtra = $adsEnabled
            ? '<p><button type="button" onclick="if(window.grid402OpenConsentSettings){window.grid402OpenConsentSettings();}" style="padding:.55rem 1rem;border-radius:8px;border:1px solid #1E2C4F;background:#0052FF;color:#F8FAFC;font-weight:700;cursor:pointer;">Gerenciar preferências de cookies</button></p>'
            : '';
        $html = $identityBoxHtml . '<div data-i18n-html="inst.cookies.body">'
            . $introCookies
            . '<h2>1. Inventário de Cookies e Armazenamento Local</h2>'
            . '<div style="overflow-x:auto;"><table><thead><tr><th>Identificador</th><th>Natureza</th><th>Duração</th><th>Finalidade Estrita</th></tr></thead><tbody>'
            . $rowsHtml
            . '</tbody></table></div>'
            . '<h2>2. Fontes e Chamadas Externas</h2>'
            . '<p>Não carregamos fontes externas (Google Fonts removido — utilizamos tipografia nativa do sistema) e lookups externos de GeoIP permanecem desabilitados por padrão.</p>'
            . '<h2>3. Como Gerenciar ou Remover</h2>'
            . $manageCookiesExtra
            . '<p>Você pode limpar cookies e <code>localStorage</code> diretamente nas configurações do seu navegador a qualquer momento. Para dúvidas, contate <a href="mailto:' . $safeDpoEmail . '">' . $safeDpoEmail . '</a>.</p>'
            . '</div>';

        return [
            'title' => 'Política de Cookies e Armazenamento Local - Grid402',
            'description' => 'Inventário de cookies estritamente necessários, armazenamento local e telemetria sem cookies do Grid402 (ePrivacy / LGPD).',
            'heading' => 'Política de Cookies',
            'html' => $html,
            'json' => [
                'document' => 'Cookies Policy',
                'version' => '2026-12',
                'updated_at' => $updatedAt,
                'tracking_or_ads_cookies' => $adsEnabled,
                'consent_mode_v2' => $adsEnabled,
                'consent_mode_v2_ready' => true,
                'external_google_fonts' => false,
                'items' => $cookiesTable,
            ],
        ];
    }

    // slug === 'dpa'
    $subsRowsDpa = '';
    foreach (grid402_legal_subprocessors() as $sub) {
        $subsRowsDpa .= '<tr>'
            . '<td><strong>' . htmlspecialchars($sub['name'], ENT_QUOTES, 'UTF-8') . '</strong></td>'
            . '<td>' . htmlspecialchars($sub['data_scope'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars($sub['safeguard'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '</tr>';
    }
    $html = $identityBoxHtml . '<div data-i18n-html="inst.dpa.body">'
        . '<p>Este <strong>Acordo de Tratamento de Dados (Data Processing Agreement — DPA B2B)</strong> incorpora-se aos Termos de Uso quando Clientes Empresariais (Controladores) utilizam APIs transientes do Grid402 (Operador) que envolvam envio eventual de parâmetros pessoais (como <code>/api/v1/email-verify</code> ou payloads de <code>/api/v1/notarize</code> / <code>/api/v1/extract</code>).</p>'
        . '<h2>1. Papéis e Instruções Documentadas (LGPD Art. 39 / GDPR Art. 28)</h2>'
        . '<ul>'
        . '<li><strong>Cliente Corporativo (Controlador):</strong> Responsável pela base legal perante seus titulares finais, configuração dos prompts/agentes e decisão de uso dos resultados.</li>'
        . '<li><strong>Grid402 (Operador nos fluxos transientes):</strong> Processa requisições estritamente em RAM para cálculo criptográfico, validação sintática/MX ou normalização, sem retenção do conteúdo submetido em disco.</li>'
        . '</ul>'
        . '<h2>2. Medidas Técnicas e Organizacionais de Segurança (TOMs)</h2>'
        . '<ul>'
        . '<li>Criptografia em trânsito (TLS/HTTPS + HSTS) e criptografia AES-256-GCM em repouso para snapshots <code>.g402bak</code>;</li>'
        . '<li>Isolamento de storage com permissões restritas (<code>0700</code>/<code>0600</code>) e segregação <strong>Zero-PII</strong> em canais secundários (Telegram/GitHub);</li>'
        . '<li>Pseudonimização de IP e tokens, proteção SSRF e expurgo automático de logs operacionais em 180 dias;</li>'
        . '<li>Notificação de incidentes de segurança com impacto relevante ao Controlador em até <strong>48 horas</strong> após confirmação.</li>'
        . '</ul>'
        . '<h2>3. Suboperadores Autorizados e Cláusulas-Padrão (SCCs / ANPD)</h2>'
        . '<div style="overflow-x:auto;"><table><thead><tr><th>Suboperador</th><th>Escopo</th><th>Mecanismo / Salvaguarda</th></tr></thead><tbody>'
        . $subsRowsDpa
        . '</tbody></table></div>'
        . '<p>Transferências internacionais eventuais observam as Cláusulas-Padrão Contratuais da União Europeia (Decisão 2021/914/UE — SCCs) e diretrizes da ANPD (Resolução CD/ANPD nº 19/2024). Para versão assinada personalizada deste DPA, contate <a href="mailto:' . $safeDpoEmail . '">' . $safeDpoEmail . '</a>.</p>'
        . '</div>';

    return [
        'title' => 'Data Processing Agreement (DPA B2B) - Grid402',
        'description' => 'Acordo de Tratamento de Dados B2B (LGPD Art. 39 e GDPR Art. 28), medidas técnicas de segurança, suboperadores e SCCs do Grid402.',
        'heading' => 'Data Processing Agreement (DPA B2B)',
        'html' => $html,
        'json' => [
            'document' => 'Data Processing Agreement (DPA B2B)',
            'version' => '2026-12',
            'updated_at' => $updatedAt,
            'operator' => $id,
            'frameworks' => ['LGPD Art. 39 (Lei 13.709/2018)', 'GDPR Art. 28 (Regulation (EU) 2016/679)', 'EU SCCs 2021/914', 'ANPD Res. 19/2024'],
            'breach_notification_sla_hours' => 48,
            'subprocessors' => grid402_legal_subprocessors(),
            'contact' => $id['dpo_email'],
        ],
    ];
}
