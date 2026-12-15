<?php
/**
 * Grid402 // Catálogo Editorial SSR Zero-DB (/guias e /guias/<slug>)
 *
 * 4 artigos pilar iniciais (3 PT-BR + 1 EN) estruturados para SEO e GEO:
 * - Resposta direta nas primeiras ~50 palavras;
 * - Passagens autocontidas de 134 a 167 palavras para citabilidade em LLMs;
 * - Cabeçalhos H2 em formato de pergunta, tabelas objetivas, exemplos copiáveis e FAQ;
 * - Privacy by Design (Zero-PII, sem QSA/CPF de sócios).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    exit('Acesso direto proibido.');
}

if (!function_exists('grid402_get_guides_catalog')) {
    /**
     * Retorna o catálogo estruturado de guias técnicos.
     *
     * @return array<string, array<string, mixed>>
     */
    function grid402_get_guides_catalog(): array
    {
        return [
            'como-consultar-cnpj-e-cgu-no-n8n' => [
                'slug' => 'como-consultar-cnpj-e-cgu-no-n8n',
                'lang' => 'pt-BR',
                'category' => 'Automação n8n',
                'badge' => 'Guia Prático n8n · CNPJ + CGU CEIS/CNEP · Pix sem Mensalidade',
                'title' => 'Como Consultar CNPJ e Sanções CGU no n8n sem Mensalidade | Grid402',
                'description' => 'Tutorial passo a passo para consultar CNPJ da Receita Federal, Simples Nacional e sanções CGU (CEIS/CNEP) no n8n usando HTTP Request ou @oliveiratco1/n8n-nodes-grid402 com pagamento via Pix.',
                'h1' => 'Como Consultar CNPJ e Sanções CGU (CEIS/CNEP) no n8n sem Mensalidade',
                'published_at' => '2026-12-07',
                'updated_at' => '2026-12-07',
                'author' => 'Grid402 Engineering',
                'reading_time' => '6 min de leitura',
                'lead_answer' => 'Para consultar CNPJ da Receita Federal e sanções federais da CGU (CEIS e CNEP) no n8n sem pagar mensalidade fixa, configure um nó HTTP Request apontando para https://grid402.online/api/v1/dossier?cnpj={{ $json.cnpj }} com o cabeçalho X-Payment (use "demo" para testar grátis ou seu Session Pass Pix em produção) ou instale o node comunitário @oliveiratco1/n8n-nodes-grid402.',
                'sections' => [
                    [
                        'heading' => 'Por que automações de CNPJ no n8n quebram com APIs gratuitas ou ficam caras em bureaus?',
                        'citability_block' => 'Agências de automação e desenvolvedores que montam fluxos de onboarding B2B no n8n enfrentam um dilema recorrente ao consultar CNPJs no Brasil. APIs públicas gratuitas impõem limites rígidos por IP e devolvem HTTP 429 justamente durante campanhas ou cargas simultâneas, interrompendo cadastros no CRM sem aviso prévio. No extremo oposto, bureaus corporativos exigem contrato anual, validação comercial de vários dias e franquias mensais entre R$ 300 e R$ 1.200 — inviáveis para fluxos que consomem 50 a 400 consultas por mês. O Grid402 resolve esse intervalo oferecendo consultas pay-per-call via Pix sem mensalidade: R$ 12,00 liberam 400 créditos válidos por 180 dias (200 consultas cadastrais em /api/v1/cnpj ou 40 Dossiês 360º combinando Receita Federal, Simples Nacional e sanções CGU CEIS/CNEP), com latência abaixo de 15 milissegundos e assinatura criptográfica ECDSA secp256k1.',
                        'bullets' => [
                            'Validação matemática prévia dos dígitos verificadores rejeita CNPJs inválidos com HTTP 400 sem debitar créditos.',
                            'Política Fail-Closed rigorosa: se um órgão oficial oscilar, o gateway responde HTTP 503 com zero cobrança.',
                            'Recarga (top-up) no mesmo token pass_g402_... evita ter que reconfigurar credenciais nos workflows do n8n.',
                        ],
                    ],
                    [
                        'heading' => 'Como configurar o nó HTTP Request ou o Community Node no n8n passo a passo?',
                        'citability_block' => 'Configurar a consulta de CNPJ e compliance no n8n leva menos de três minutos e não exige criação de conta prévia. Primeiro, teste o fluxo gratuitamente usando o cabeçalho X-Payment com valor demo (até 3 consultas diárias por IP no Modo Sandbox). Em seguida, gere um Starter Pass Pix de R$ 12 em grid402.online/pass e cole o token pass_g402_... no cabeçalho X-Payment do nó HTTP Request ou nas credenciais do node comunitário @oliveiratco1/n8n-nodes-grid402. Para decisões automáticas de cadastro, utilize /api/v1/dossier?cnpj={{ $json.cnpj }} seguido de um nó Switch avaliando o campo verdict.status (APPROVED, FLAGGED ou REJECTED). Ative o cabeçalho Idempotency-Key com o ID do lead para impedir cobrança duplicada em retentativas automáticas do n8n e configure alertas monitorando o cabeçalho de resposta X-Grid402-Low-Balance.',
                        'bullets' => [
                            'Limpe pontuação do CNPJ antes da chamada usando expressão {{ $json.cnpj.replace(/\\D/g, "") }}.',
                            'Salve o objeto _oracle_proof retornado no JSON junto ao registro do CRM como trilha de auditoria verificável.',
                            'Defina Spend Controls (limite diário e whitelist de rotas) no seu token para proteger workflows contra loops infinitos.',
                        ],
                    ],
                    [
                        'heading' => 'Qual a diferença entre usar /api/v1/cnpj, /api/v1/sanctions e /api/v1/dossier no n8n?',
                        'text' => 'Escolha o endpoint conforme o rigor exigido pelo processo do seu cliente. Se o objetivo for apenas preencher razão social, CNAE e endereço no CRM, /api/v1/cnpj consome apenas 2 créditos (R$ 0,06 no Starter Pass Pix). Se você precisa auditar fornecedores ou aprovar crédito B2B, /api/v1/dossier (10 créditos) agrega Receita Federal PJ, Simples Nacional/MEI, sanções CGU (CEIS/CNEP) e veredito determinístico em uma única requisição — evitando orquestrar 3 chamadas paralelas no n8n.',
                        'bullets' => [
                            'Conformidade LGPD Art. 1º (Zero-PII): nenhum endpoint retorna CPF de sócios ou contatos pessoais.',
                            'O mesmo token também libera /api/v1/cep (1 cr), /api/v1/workdays (1 cr) e /api/v1/email-verify (1 cr).',
                        ],
                    ],
                ],
                'summary_table' => [
                    'headers' => ['Endpoint Grid402', 'Créditos', 'Custo no Starter Pix (R$ 12)', 'Quando usar no n8n'],
                    'rows' => [
                        ['/api/v1/cnpj', '2 créditos', 'R$ 0,06 / consulta', 'Enriquecimento cadastral básico no CRM/ERP'],
                        ['/api/v1/sanctions', '2 créditos', 'R$ 0,06 / consulta', 'Checagem dedicada de CEIS e CNEP da CGU'],
                        ['/api/v1/simples', '2 créditos', 'R$ 0,06 / consulta', 'Validação tributária Simples Nacional e MEI'],
                        ['/api/v1/dossier', '10 créditos', 'R$ 0,30 / dossiê', 'Onboarding B2B completo + veredito + PDF assinado'],
                    ],
                ],
                'code_examples' => [
                    [
                        'label' => '1. Teste imediato no terminal (cURL Sandbox)',
                        'lang' => 'curl',
                        'code' => "curl -sL \"https://grid402.online/api/v1/dossier?cnpj=00000000000191\" \\\n  -H \"X-Payment: demo\"",
                    ],
                    [
                        'label' => '2. Configuração do Nó HTTP Request no n8n',
                        'lang' => 'n8n',
                        'code' => "Method: GET\nURL: https://grid402.online/api/v1/dossier?cnpj={{ \$json.cnpj.replace(/\\D/g, '') }}\nHeaders:\n  X-Payment: pass_g402_SEU_TOKEN\n  Idempotency-Key: n8n-{{ \$execution.id }}-{{ \$json.cnpj }}\n\nSwitch Node (Veredito):\n  Rule 1 (Aprovado): {{ \$json.verdict.status }} == APPROVED\n  Rule 2 (Revisar):  {{ \$json.verdict.status }} == FLAGGED\n  Rule 3 (Bloquear): {{ \$json.verdict.status }} == REJECTED",
                    ],
                    [
                        'label' => '3. Verificação em Python (Webhook auxiliar)',
                        'lang' => 'python',
                        'code' => "import requests\n\nresp = requests.get(\n    \"https://grid402.online/api/v1/dossier\",\n    params={\"cnpj\": \"00000000000191\"},\n    headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\"},\n    timeout=15,\n)\ndata = resp.json()\nprint(data[\"verdict\"][\"status\"], data[\"verdict\"][\"score\"], data[\"_oracle_proof\"][\"signature\"][:18])",
                    ],
                ],
                'faq' => [
                    [
                        'q' => 'Preciso criar conta ou cadastrar cartão de crédito para usar no n8n?',
                        'a' => 'Não. Você pode testar gratuitamente com X-Payment: demo e, para produção, gerar um Pix a partir de R$ 4,90 ou R$ 12 em /pass recebendo o token pass_g402_... instantaneamente.',
                    ],
                    [
                        'q' => 'Como evitar que meu workflow pare quando os créditos terminarem?',
                        'a' => 'Configure um IF no n8n lendo o cabeçalho X-Grid402-Low-Balance: true para enviar alerta no Slack/Telegram e recarregue o mesmo token em /pass?topup=SEU_TOKEN sem alterar credenciais.',
                    ],
                    [
                        'q' => 'O retorno traz CPF dos sócios da empresa?',
                        'a' => 'Não. O Grid402 segue LGPD Art. 1º (Zero-PII) e remove dados pessoais de sócios na origem, retornando apenas informações públicas da Pessoa Jurídica e sanções federais.',
                    ],
                ],
                'primary_cta' => [
                    'label' => '⚡ Gerar Token Pix para n8n (R$ 12)',
                    'href' => '/pass?tier=starter&method=pix',
                    'secondary_label' => 'Ver Landing Page /api-n8n-cnpj',
                    'secondary_href' => '/api-n8n-cnpj',
                ],
                'related_links' => [
                    ['href' => '/api-n8n-cnpj', 'label' => 'API CNPJ para n8n', 'type' => 'guide'],
                    ['href' => '/alternativa-api-cnpj-sem-mensalidade', 'label' => 'Comparativo: API CNPJ sem Mensalidade', 'type' => 'comparison'],
                    ['href' => '/dossie-kyb', 'label' => 'Gerador Web de Dossiê 360º KYB', 'type' => 'guide'],
                ],
            ],

            'como-fazer-kyb-de-fornecedores-e-clientes-no-brasil' => [
                'slug' => 'como-fazer-kyb-de-fornecedores-e-clientes-no-brasil',
                'lang' => 'pt-BR',
                'category' => 'Compliance & KYB',
                'badge' => 'Guia KYB Brasil · Lei 12.846/2013 · Dossiê 360º & Lote CSV',
                'title' => 'Como Fazer KYB de Fornecedores e Clientes no Brasil (CNPJ + CGU) | Grid402',
                'description' => 'Aprenda a estruturar uma esteira prática de KYB (Know Your Business) no Brasil consultando Receita Federal, Simples/MEI e sanções CGU (CEIS/CNEP) individualmente ou em lote CSV até 500 CNPJs.',
                'h1' => 'Como Fazer KYB de Fornecedores e Clientes no Brasil com Trilha de Auditoria',
                'published_at' => '2026-12-07',
                'updated_at' => '2026-12-07',
                'author' => 'Grid402 Engineering',
                'reading_time' => '6 min de leitura',
                'lead_answer' => 'Um processo objetivo de KYB (Know Your Business) no Brasil verifica quatro pilares públicos antes de homologar um fornecedor ou liberar crédito B2B: situação cadastral ativa na Receita Federal, compatibilidade de CNAE/porte e regime Simples/MEI, ausência de punições federais na CGU (CEIS e CNEP) e guarda de comprovante auditável com data UTC.',
                'sections' => [
                    [
                        'heading' => 'O que precisa entrar em um checklist mínimo de KYB corporativo no Brasil?',
                        'citability_block' => 'Know Your Business (KYB) é o procedimento de diligência cadastral e regulatória aplicado a Pessoas Jurídicas antes da contratação de fornecedores, abertura de contas B2B ou concessão de crédito comercial. No Brasil, um fluxo enxuto e defensável sob a Lei Anticorrupção (Lei 12.846/2013) verifica primeiro se o CNPJ está com situação cadastral ATIVA na Receita Federal e se o CNAE principal corresponde ao serviço contratado. Em segundo lugar, checa o enquadramento tributário (Simples Nacional ou MEI, preservando a natureza jurídica 213-5) para evitar inconsistências fiscais. Em terceiro lugar, consulta os cadastros federais CEIS (Empresas Inidôneas e Suspensas) e CNEP (Empresas Punidas) mantidos pela Controladoria-Geral da União. No Grid402, esses dados públicos são consolidados no Dossiê 360º KYB (/dossie-kyb e /api/v1/dossier) com veredito determinístico (APPROVED, FLAGGED ou REJECTED) e assinatura criptográfica ECDSA secp256k1.',
                        'bullets' => [
                            'Evita contratação de empresas baixadas, inaptas ou suspensas para licitações e contratos corporativos.',
                            'Dispensa armazenamento de CPFs de sócios (Zero-PII / LGPD Art. 1º) na camada inicial de homologação PJ.',
                            'Gera PDF 1.4 oficial assinado com QR Code verificável offline em POST /api/v1/verify.',
                        ],
                    ],
                    [
                        'heading' => 'Como auditar dezenas ou centenas de fornecedores de uma só vez em Lote CSV?',
                        'citability_block' => 'Quando escritórios contábeis, BPOs financeiros, factorings ou setores de compras precisam revisar uma carteira existente com 50 a 500 fornecedores, a consulta manual um a um consome horas e aumenta o risco de erro humano. O módulo /lote-cnpj do Grid402 resolve esse gargalo operando 100% no navegador do cliente: o arquivo CSV nunca é enviado nem armazenado em servidor externo. A interface extrai automaticamente os CNPJs, valida os dígitos verificadores localmente, remove duplicidades e libera uma prévia gratuita dos 3 primeiros CNPJs válidos. Em seguida, o operador escolhe entre enriquecimento Cadastral (2 créditos/CNPJ) ou Dossiê 360º KYB completo (10 créditos/CNPJ), paga exatamente o necessário via Pix sem mensalidade e exporta a planilha enriquecida em CSV UTF-8 pronto para Excel — além de poder baixar o PDF individual assinado de qualquer CNPJ sinalizado.',
                        'bullets' => [
                            'Proteção nativa contra CSV Injection (neutralização OWASP em células iniciadas por =, +, - ou @).',
                            'Concorrência controlada com pausa/retomada e reprocessamento apenas de itens que falharam.',
                            'Zero cobrança em falhas temporárias de upstream (HTTP 503 Fail-Closed).',
                        ],
                    ],
                    [
                        'heading' => 'Como comprovar para auditoria interna o que foi consultado na data da homologação?',
                        'text' => 'Capturas de tela (prints) podem ser facilmente contestadas em auditorias. Toda resposta HTTP 200 do Grid402 inclui o bloco _meta (fonte oficial e timestamp UTC exato) e _oracle_proof (hash SHA-256 canônico assinado com chave privada ECDSA secp256k1 do oráculo). Qualquer auditor pode validar a autenticidade do JSON ou do PDF offline ou via endpoint gratuito POST /api/v1/verify.',
                        'bullets' => [
                            'Transparência de fontes: distingue explicitamente official_open_data de enriquecimentos auxiliares.',
                            'Custo acessível: a partir de R$ 4,90 no Pix (5 Dossiês 360º) ou R$ 12,00 (40 Dossiês 360º).',
                        ],
                    ],
                ],
                'summary_table' => [
                    'headers' => ['Modalidade KYB', 'Rota', 'Indicação Principal', 'Custo Inicial (Pix)'],
                    'rows' => [
                        ['Dossiê Web Unitário + PDF', '/dossie-kyb', 'Homologação pontual sem código com amostra grátis', 'R$ 4,90 (5 dossiês)'],
                        ['Lote CSV até 500 CNPJs', '/lote-cnpj', 'Higienização de carteira de fornecedores/sacados', 'R$ 12,00 (200 cadastrais / 40 dossiês)'],
                        ['API REST / n8n / ERP', '/api/v1/dossier', 'Automação contínua em tempo real', 'R$ 12,00 (400 créditos)'],
                        ['Global KYB (OFAC/LEI/SEC)', '/global-kyb-api', 'Fornecedores internacionais e Web3 AML', 'US$ 5,00 Stripe (1.000 créditos)'],
                    ],
                ],
                'code_examples' => [
                    [
                        'label' => '1. Gerar Dossiê 360º KYB via cURL',
                        'lang' => 'curl',
                        'code' => "curl -sL \"https://grid402.online/api/v1/dossier?cnpj=00000000000191\" \\\n  -H \"X-Payment: pass_g402_SEU_TOKEN\" -o dossie.json",
                    ],
                    [
                        'label' => '2. Validar assinatura ECDSA gratuitamente (POST /api/v1/verify)',
                        'lang' => 'curl',
                        'code' => "curl -sL -X POST \"https://grid402.online/api/v1/verify\" \\\n  -H \"Content-Type: application/json\" \\\n  --data-binary @dossie.json",
                    ],
                ],
                'faq' => [
                    [
                        'q' => 'O Dossiê 360º KYB substitui análise jurídica aprofundada em contratos de alto risco?',
                        'a' => 'Não. Ele automatiza e documenta com prova criptográfica a triagem objetiva em bases federais públicas (Receita Federal, Simples/MEI e CGU CEIS/CNEP), acelerando a aprovação de casos limpos e destacando alertas para revisão humana.',
                    ],
                    [
                        'q' => 'Quais listas de sanções brasileiras são consultadas?',
                        'a' => 'O Grid402 consulta os cadastros federais CEIS (Cadastro Nacional de Empresas Inidôneas e Suspensas) e CNEP (Cadastro Nacional de Empresas Punidas) da CGU.',
                    ],
                    [
                        'q' => 'Posso testar o Dossiê KYB e o Lote CSV antes de comprar créditos?',
                        'a' => 'Sim. Em /dossie-kyb há uma amostra real completa com PDF demonstrativo, e em /lote-cnpj os 3 primeiros CNPJs da sua planilha exibem prévia gratuita.',
                    ],
                ],
                'primary_cta' => [
                    'label' => '📄 Abrir Gerador de Dossiê 360º KYB',
                    'href' => '/dossie-kyb',
                    'secondary_label' => '📊 Testar Lote CSV (até 500 CNPJs)',
                    'secondary_href' => '/lote-cnpj',
                ],
                'related_links' => [
                    ['href' => '/api-dossie-kyb', 'label' => 'API Dossiê 360º KYB', 'type' => 'guide'],
                    ['href' => '/api-lote-cnpj', 'label' => 'API Lote CSV de CNPJs', 'type' => 'guide'],
                    ['href' => '/alternativa-api-cnpj-sem-mensalidade', 'label' => 'Alternativa API CNPJ sem Mensalidade', 'type' => 'comparison'],
                ],
            ],

            'como-calcular-dias-uteis-anbima-e-boletos-via-api' => [
                'slug' => 'como-calcular-dias-uteis-anbima-e-boletos-via-api',
                'lang' => 'pt-BR',
                'category' => 'Financeiro & ANBIMA',
                'badge' => 'Convenção ANBIMA / Febraban · D+N · Algoritmo Determinístico <15ms',
                'title' => 'Como Calcular Dias Úteis ANBIMA e Vencimento de Boletos via API | Grid402',
                'description' => 'Elimine planilhas manuais de feriados bancários (Carnaval, Páscoa, Corpus Christi) calculando dias úteis ANBIMA e projeções D+N via API determinística (<15ms) ou calculadora gratuita.',
                'h1' => 'Como Calcular Dias Úteis ANBIMA e Vencimentos D+N via API Determinística',
                'published_at' => '2026-12-07',
                'updated_at' => '2026-12-07',
                'author' => 'Grid402 Engineering',
                'reading_time' => '5 min de leitura',
                'lead_answer' => 'Para calcular dias úteis bancários na convenção ANBIMA/Febraban e projetar vencimentos D+N sem manter tabelas manuais de feriados, use GET /api/v1/workdays?start_date=2026-12-23&days=5 no Grid402 (algoritmo determinístico cobrindo 1900–2100 em <15ms) ou teste gratuitamente na calculadora web em /calculadora-dias-uteis-anbima.',
                'sections' => [
                    [
                        'heading' => 'Por que o calendário de dias úteis ANBIMA difere de feriados civis comuns?',
                        'citability_block' => 'No mercado financeiro brasileiro, a contagem de dias úteis segue a convenção oficial ANBIMA/Febraban, utilizada em títulos públicos, CDI, liquidação interbancária, fundos e emissão de boletos. Diferente de calendários genéricos, a convenção bancária nacional inclui feriados móveis calculados a partir da Páscoa — Segunda-Feira de Carnaval, Terça-Feira de Carnaval, Sexta-Feira Santa e Corpus Christi — além de feriados nacionais fixos como o Dia da Consciência Negra (20 de novembro), adotando a regra exclusivo no início e inclusivo no fim para intervalos entre datas. Manter planilhas manuais anualmente gera bugs silenciosos em juros moratórios, liquidação D+1/D+2 e agendas de recebíveis. A API /api/v1/workdays do Grid402 calcula feriados móveis matematicamente pelo algoritmo de Meeus entre 1900 e 2100, respondendo localmente em menos de 15 milissegundos sem depender de scrapers externos sujeitos a indisponibilidade.',
                        'bullets' => [
                            'Suporta 3 modos no mesmo endpoint: intervalo (start_date + end_date), projeção D+N/D-N (start_date + days) e checagem pontual (date).',
                            'Combina com /api/v1/holidays (lista anual de feriados) e /api/v1/indicators (Selic, CDI, IPCA, IGP-M) no mesmo Session Pass.',
                            'Custo unitário de apenas 1 crédito: 400 cálculos no Starter Pix (R$ 12) ou 10.000 cálculos no Finance Pack (R$ 29,90).',
                        ],
                    ],
                    [
                        'heading' => 'Como integrar projeção D+N e validação de vencimento no ERP, Python ou n8n?',
                        'citability_block' => 'Para automatizar o cálculo de vencimento de boletos ou liquidação de recebíveis, envie uma requisição HTTP GET para https://grid402.online/api/v1/workdays informando start_date no formato ISO (AAAA-MM-DD) e o parâmetro days (positivo para D+N ou negativo para D-N), autenticada pelo cabeçalho X-Payment com seu token Session Pass. A resposta JSON devolve target_date (a data útil exata já ajustada para fins de semana e feriados bancários), workdays, calendar_days e a lista holidays_in_range discriminando todos os feriados encontrados no intervalo — ideal para exibir transparência ao cliente final ou registrar memória de cálculo contábil. Como o motor é 100% determinístico e local no servidor do Grid402, não há latência de chamadas externas nem risco de quebra por mudança de layout em sites de terceiros.',
                        'bullets' => [
                            'Use a ferramenta gratuita /calculadora-dias-uteis-anbima para validar cenários de Carnaval, Natal e Ano Novo antes de codar.',
                            'O Finance Pack (R$ 29,90 via Pix) entrega 10.000 créditos válidos por 365 dias (~R$ 0,003 por cálculo).',
                        ],
                    ],
                ],
                'summary_table' => [
                    'headers' => ['Modo de Consulta', 'Parâmetros Query String', 'Caso de Uso Financeiro'],
                    'rows' => [
                        ['Projeção D+N / D-N', '?start_date=2026-12-23&days=5', 'Vencimento de boletos, liquidação de cartões e resgates'],
                        ['Contagem entre datas', '?start_date=2026-01-01&end_date=2026-12-31', 'Cálculo de taxa pro-rata die, CDI e renda fixa (base 252)'],
                        ['Validação pontual', '?date=2026-11-20', 'Checar se uma data é dia útil bancário e obter próximo dia útil'],
                    ],
                ],
                'code_examples' => [
                    [
                        'label' => '1. Projeção D+5 ANBIMA via cURL',
                        'lang' => 'curl',
                        'code' => "curl -sL \"https://grid402.online/api/v1/workdays?start_date=2026-12-23&days=5\" \\\n  -H \"X-Payment: demo\"",
                    ],
                    [
                        'label' => '2. Cálculo de dias úteis base 252 em Python',
                        'lang' => 'python',
                        'code' => "import requests\n\nres = requests.get(\n    \"https://grid402.online/api/v1/workdays\",\n    params={\"start_date\": \"2026-02-13\", \"end_date\": \"2026-02-20\"},\n    headers={\"X-Payment\": \"pass_g402_SEU_TOKEN\"},\n    timeout=10,\n).json()\nprint(\"Dias uteis ANBIMA:\", res[\"workdays\"], \"Feriados:\", res[\"holidays_in_range\"])",
                    ],
                ],
                'faq' => [
                    [
                        'q' => 'A API inclui feriados municipais ou estaduais?',
                        'a' => 'Não. Ela segue estritamente o calendário nacional bancário da convenção ANBIMA/Febraban, padrão usado para liquidação financeira nacional, boletos e renda fixa.',
                    ],
                    [
                        'q' => 'Posso usar a calculadora gratuitamente antes de integrar a API?',
                        'a' => 'Sim. Acesse /calculadora-dias-uteis-anbima para calcular intervalos, projeções D+N e consultar feriados bancários sem criar conta.',
                    ],
                    [
                        'q' => 'Qual é o melhor pacote para quem faz milhares de cálculos financeiros por ano?',
                        'a' => 'O Finance Pack em /pass oferece 10.000 créditos por R$ 29,90 via Pix com validade de 365 dias (~R$ 0,003 por cálculo).',
                    ],
                ],
                'primary_cta' => [
                    'label' => '🧮 Abrir Calculadora ANBIMA Grátis',
                    'href' => '/calculadora-dias-uteis-anbima',
                    'secondary_label' => '⚡ Comprar Finance Pack / Pix',
                    'secondary_href' => '/pass?tier=starter&method=pix',
                ],
                'related_links' => [
                    ['href' => '/calculadora-dias-uteis-anbima', 'label' => 'Calculadora Gratuita de Dias Úteis ANBIMA', 'type' => 'guide'],
                    ['href' => '/api-dias-uteis-anbima', 'label' => 'Landing Page API ANBIMA', 'type' => 'guide'],
                    ['href' => '/guias/como-consultar-cnpj-e-cgu-no-n8n', 'label' => 'Guia: CNPJ e CGU no n8n', 'type' => 'guide'],
                ],
            ],

            'how-ai-agents-pay-for-apis-with-x402-and-mcp' => [
                'slug' => 'how-ai-agents-pay-for-apis-with-x402-and-mcp',
                'lang' => 'en',
                'category' => 'AI Agents & x402',
                'badge' => 'Technical Guide · HTTP x402 v2 · MCP (37 Tools) · Stripe $5 USD',
                'title' => 'How AI Agents Pay for APIs Automatically with HTTP x402 and MCP | Grid402',
                'description' => 'Complete architecture guide showing how autonomous AI agents discover, authenticate, and pay per call for 32 public-data and compliance APIs using HTTP x402 v2, MCP, and $5 USD Stripe Session Passes.',
                'h1' => 'How AI Agents Pay for APIs Automatically Using HTTP x402 and MCP',
                'published_at' => '2026-12-07',
                'updated_at' => '2026-12-07',
                'author' => 'Grid402 Engineering',
                'reading_time' => '6 min read',
                'lead_answer' => 'AI agents pay for external APIs without human signup flows by combining Model Context Protocol (MCP) for tool discovery with HTTP 402 (x402 v2) for per-call settlement: when an unpaid request hits a paid endpoint, the server returns machine-readable payment terms, allowing the agent to settle in USDC or authenticate with a prepaid $5 USD Stripe Session Pass.',
                'sections' => [
                    [
                        'heading' => 'Why do traditional SaaS API keys break autonomous AI agent workflows?',
                        'citability_block' => 'Traditional SaaS APIs were designed for human developers who create accounts, pass CAPTCHAs, bind corporate credit cards, and accept recurring $29 to $500 monthly subscriptions before sending a single request. Autonomous AI agents running inside Claude Desktop, Cursor, LangChain, CrewAI, or ElizaOS cannot complete manual onboarding flows and rarely justify a dedicated monthly subscription just to run ten sanctions checks or fifty URL-to-Markdown conversions. The HTTP 402 Payment Required status code — standardized in the x402 v2 protocol — turns API access into a stateless, machine-readable transaction. When an agent calls a Grid402 endpoint without payment, the server responds with exact pricing ($0.0050 to $0.0500), supported settlement chains (Base, Polygon, Arbitrum, Optimism, and Ethereum), free sandbox instructions (X-Payment: demo), and a prepaid Session Pass option so agents and human developers can upgrade in seconds.',
                        'bullets' => [
                            'Eliminates unused SaaS seat waste across 35 specialized data, compliance, and network utilities.',
                            'Every HTTP 200 payload carries an ECDSA secp256k1 cryptographic signature (_oracle_proof) verifiable offline.',
                            'Strict fail-closed behavior: upstream outages return HTTP 503 with zero credit deduction and zero synthetic mock data.',
                        ],
                    ],
                    [
                        'heading' => 'How should developers connect Claude Desktop or Cursor to MCP tools without exposing private keys?',
                        'citability_block' => 'One of the biggest adoption blockers for Web3-enabled MCP servers is asking developers to paste an EVM wallet private key directly into a local claude_desktop_config.json file. Grid402 removes that friction by supporting three progressive authentication modes inside the same remote MCP server (/mcp) and npm package (npx -y grid402-mcp) exposing 34 tools. First, every new user automatically gets 3 free daily trial queries per IP via the built-in sandbox mode (X-Payment: demo). Second, developers who prefer standard card billing can purchase a $5.00 USD Stripe Starter Session Pass (1,000 credits valid for 180 days, no crypto wallet required) and export a single scoped GRID402_SESSION_PASS bearer token with sub-15ms latency and optional daily spend limits. Third, fully autonomous on-chain agents can settle per call using EIP-3009 / x402 v2 USDC across Base, Polygon, Arbitrum, Optimism, and Ethereum.',
                        'bullets' => [
                            'Machine-readable discovery available at /llms.txt, /openapi.json, /.well-known/mcp.json, and /.well-known/trust.json.',
                            'Flagship MCP tools include grid402_ofac (5-block global sanctions), grid402_lei (GLEIF), grid402_sec_company (SEC EDGAR), grid402_extract (SSRF-safe URL-to-Markdown), and grid402_email_verify (RAM-only Zero-PII).',
                        ],
                    ],
                    [
                        'heading' => 'How does cryptographic verification (_oracle_proof) protect agentic pipelines?',
                        'text' => 'When an AI agent makes a compliance or financial decision based on external data, audit teams need proof that the agent did not hallucinate the underlying payload. Every Grid402 HTTP 200 response includes _meta (official data provenance and UTC timestamp) plus _oracle_proof (canonical payload SHA-256 hash signed with ECDSA secp256k1). Downstream systems can verify the signature offline or call POST /api/v1/verify for free.',
                        'bullets' => [
                            'Separates official_open_data (SEC EDGAR, GLEIF, OFAC, OSV.dev, RFB/CGU) from third_party_api enrichments.',
                            'Supports multi-service batching via POST /api/v1/batch with exact dynamic pricing and automatic partial refunds.',
                        ],
                    ],
                ],
                'summary_table' => [
                    'headers' => ['Payment Mode', 'Best For', 'Entry Cost', 'Latency'],
                    'rows' => [
                        ['Sandbox (X-Payment: demo)', 'Testing MCP & cURL integrations', 'Free (3 req/day per IP)', 'Standard'],
                        ['Stripe USD Session Pass', 'Devs & teams without crypto wallets', '$5.00 USD (1,000 credits, 180d)', '<15ms (zero gas)'],
                        ['HTTP x402 v2 (USDC / CAUD)', 'Autonomous on-chain AI agents', '$0.0050–$0.0500 per call', 'On-chain / facilitator'],
                        ['RapidAPI Hub (USD)', 'Teams standardizing on RapidAPI billing', '$9.90/mo PRO plan', 'Proxy edge'],
                    ],
                ],
                'code_examples' => [
                    [
                        'label' => '1. Claude Desktop / Cursor MCP config (no private key needed)',
                        'lang' => 'json',
                        'code' => "{\n  \"mcpServers\": {\n    \"grid402\": {\n      \"command\": \"npx\",\n      \"args\": [\"-y\", \"grid402-mcp\"],\n      \"env\": {\n        \"GRID402_SESSION_PASS\": \"pass_g402_YOUR_TOKEN\"\n      }\n    }\n  }\n}",
                    ],
                    [
                        'label' => '2. Inspect HTTP 402 payment requirements via cURL',
                        'lang' => 'curl',
                        'code' => "curl -i \"https://grid402.online/api/v1/sec-company?ticker=AAPL\"\n\n# Or test immediately in free Sandbox mode:\ncurl -sL \"https://grid402.online/api/v1/sec-company?ticker=AAPL\" \\\n  -H \"X-Payment: demo\"",
                    ],
                    [
                        'label' => '3. Python SDK with Session Pass',
                        'lang' => 'python',
                        'code' => "from grid402 import Grid402Client\n\nclient = Grid402Client(session_pass=\"pass_g402_YOUR_TOKEN\")\nsec = client.get_sec_company(\"AAPL\")\nofac = client.get_ofac(\"ACME\")\nprint(sec[\"entity\"][\"name\"], ofac[\"risk_level\"])",
                    ],
                ],
                'faq' => [
                    [
                        'q' => 'Do I need cryptocurrency to use Grid402 MCP tools?',
                        'a' => 'No. You can test 3 calls per day for free using X-Payment: demo and then buy a $5.00 USD Stripe Starter Pass (1,000 credits, 180-day TTL) with credit card, Apple Pay, or Google Pay.',
                    ],
                    [
                        'q' => 'What happens if an upstream government API is temporarily down?',
                        'a' => 'Grid402 is strictly fail-closed: it returns HTTP 503 with zero USDC or Session Pass credit deduction and never fabricates mock responses.',
                    ],
                    [
                        'q' => 'Where can AI agents inspect all 35 services and schemas automatically?',
                        'a' => 'Agents can read https://grid402.online/llms.txt, https://grid402.online/openapi.json, https://grid402.online/.well-known/mcp.json, and https://grid402.online/.well-known/trust.json.',
                    ],
                ],
                'primary_cta' => [
                    'label' => '💳 Get $5 USD Stripe Starter Pass (1,000 credits)',
                    'href' => '/pass?lang=en&tier=starter_usd',
                    'secondary_label' => 'Open AI Agents Hub (/agents)',
                    'secondary_href' => '/agents',
                ],
                'related_links' => [
                    ['href' => '/alternativa-firecrawl-url-markdown', 'label' => 'Firecrawl Alternative: URL-to-Markdown API', 'type' => 'comparison'],
                    ['href' => '/global-kyb-api', 'label' => 'Global KYB API (OFAC, LEI, SEC)', 'type' => 'guide'],
                    ['href' => '/agents', 'label' => 'AI Agents & MCP Quickstart', 'type' => 'guide'],
                ],
            ],
        ];
    }
}
