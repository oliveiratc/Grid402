<?php
/**
 * Grid402 - Página de Comparação e Migração (/comparar-kyb-brasil e /alternativa-sem-mensalidade)
 *
 * Estrutura focada em conversão:
 * 1. Hero (valor em 5s + 2 CTAs)
 * 2. Tabela comparativa de modelos (sem atacar ou citar concorrentes)
 * 3. Calculadora interativa de custo (Pix / USDC)
 * 4. Exemplo real JSON com 5 listas (CGU + MTE) e prova ECDSA
 * 5. Guia de migração em 2 minutos (curl / Python / MCP)
 * 6. FAQ SEO/GEO + JSON-LD
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/legal_footer.php';

$canonicalBase = defined('GRID402_CANONICAL_DOMAIN') ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$pageUrl = $canonicalBase . '/comparar-kyb-brasil';
$title = 'Consultas de KYB, Sanções e Mercado sem Mensalidade | Grid402';
$description = 'Compare modelos de cobrança e pague só pelo que usar: CNPJ e 5 listas oficiais (CGU + MTE Lista Suja) a partir de 0,0050 USDC (1 crédito) ou R$ 4,90 no Pix, com prova criptográfica ECDSA.';

$faqItems = [
    [
        'q' => 'Preciso de assinatura mensal ou cartão internacional?',
        'a' => 'Não. Você pode pagar por chamada via HTTP x402 v2 em USDC (Base, Polygon ou Arbitrum) ou usar um Session Pass pré-pago em reais via Pix a partir de R$ 4,90 (50 créditos, validade de 90 dias).',
    ],
    [
        'q' => 'Qual a diferença entre modo cached e ?fresh=1?',
        'a' => 'No modo cached (padrão), /api/v1/cnpj e /api/v1/sanctions custam 0,0050 USDC (1 crédito) e podem retornar cache válido com data_as_of explícito. Ao adicionar ?fresh=1 (0,0100 USDC / 2 créditos), o cache é ignorado e a fonte oficial é consultada ao vivo.',
    ],
    [
        'q' => 'O que acontece se a fonte do governo cair?',
        'a' => 'O Grid402 opera com política fail-closed: se uma fonte crítica (como CEIS ou CNEP) estiver indisponível e não houver cache válido, a API retorna HTTP 503 sem cobrar nenhum crédito.',
    ],
    [
        'q' => 'Quais listas brasileiras são verificadas?',
        'a' => 'A consulta verifica 5 listas oficiais: CEIS, CNEP, CEPIM e Acordos de Leniência (CGU), além da Lista Suja do Trabalho Escravo (MTE, índice Zero-PII sem CPFs). Cada lista retorna seu próprio status em cadastros_status.',
    ],
    [
        'q' => 'Como comprovar que a resposta não foi alterada?',
        'a' => 'Toda resposta HTTP 200 inclui o bloco _meta (autoridade, data e TTL) e _oracle_proof (assinatura ECDSA secp256k1 verificável gratuitamente em /api/v1/verify).',
    ],
];

$faqSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => array_map(static fn (array $item): array => [
        '@type' => 'Question',
        'name' => $item['q'],
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
    ], $faqItems),
];
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="canonical" href="<?= htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8') ?>">
<?php require_once __DIR__ . '/includes/seo_head.php'; grid402_render_seo_head([
    'title' => $title,
    'description' => $description,
    'path' => '/comparar-kyb-brasil',
    'locale' => 'pt_BR',
    'card' => 'horizonte1-br',
]); ?>
    <script type="application/ld+json"><?= json_encode($faqSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
    <style>
        :root {
            --bg: #070B14;
            --surface: #0E1626;
            --surface-2: #131E33;
            --border: rgba(148, 163, 184, 0.16);
            --text: #F1F5F9;
            --muted: #94A3B8;
            --cyan: #22D3EE;
            --emerald: #34D399;
            --amber: #FBBF24;
            --mono: ui-monospace, 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: radial-gradient(circle at 20% 0%, rgba(34,211,238,0.09), transparent 40%),
                        radial-gradient(circle at 85% 10%, rgba(52,211,153,0.07), transparent 35%),
                        var(--bg);
            color: var(--text);
            line-height: 1.6;
        }
        .wrap { max-width: 1120px; margin: 0 auto; padding: 24px 20px 72px; }
        .topbar {
            display: flex; align-items: center; justify-content: space-between;
            padding-bottom: 20px; margin-bottom: 36px; border-bottom: 1px solid var(--border);
        }
        .brand { font-weight: 800; font-size: 1.15rem; color: #fff; text-decoration: none; letter-spacing: -0.02em; }
        .brand span { color: var(--cyan); }
        .top-links { display: flex; gap: 18px; flex-wrap: wrap; }
        .top-links a { color: var(--muted); text-decoration: none; font-size: 0.9rem; font-weight: 500; }
        .top-links a:hover { color: #fff; }
        .badge {
            display: inline-flex; align-items: center; gap: 8px;
            background: rgba(34,211,238,0.1); color: var(--cyan);
            border: 1px solid rgba(34,211,238,0.28);
            border-radius: 999px; padding: 6px 14px; font-size: 0.8rem; font-weight: 600;
            margin-bottom: 18px;
        }
        .badge::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--emerald); }
        h1 { font-size: clamp(2rem, 4.4vw, 3.1rem); line-height: 1.12; letter-spacing: -0.03em; margin: 0 0 16px; max-width: 820px; }
        .lead { color: var(--muted); font-size: 1.12rem; max-width: 720px; margin: 0 0 28px; }
        .cta-row { display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 16px; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center;
            padding: 13px 22px; border-radius: 10px; font-weight: 600; font-size: 0.95rem;
            text-decoration: none; border: 1px solid transparent; cursor: pointer; transition: transform .15s, opacity .15s;
        }
        .btn:hover { transform: translateY(-1px); }
        .btn-primary { background: linear-gradient(135deg, var(--cyan), var(--emerald)); color: #05101A; }
        .btn-secondary { background: var(--surface); color: #fff; border-color: var(--border); }
        .hero-note { font-size: 0.85rem; color: var(--muted); }
        .section { margin-top: 64px; }
        .section h2 { font-size: 1.65rem; letter-spacing: -0.02em; margin: 0 0 8px; }
        .section-sub { color: var(--muted); margin: 0 0 24px; max-width: 680px; }
        .card {
            background: var(--surface); border: 1px solid var(--border);
            border-radius: 16px; padding: 24px;
        }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.93rem; min-width: 660px; }
        th, td { padding: 14px 16px; text-align: left; border-bottom: 1px solid var(--border); vertical-align: top; }
        th { color: var(--muted); font-weight: 600; font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.04em; }
        th.hl, td.hl { background: rgba(34,211,238,0.06); }
        th.hl { color: var(--cyan); }
        .ok { color: var(--emerald); font-weight: 600; }
        .warn { color: var(--amber); }
        .calc-grid { display: grid; grid-template-columns: 1.2fr 1fr; gap: 24px; align-items: stretch; }
        .slider-row { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 10px; }
        .slider-val { font-family: var(--mono); font-size: 1.6rem; font-weight: 700; color: var(--cyan); }
        input[type="range"] { width: 100%; accent-color: var(--cyan); cursor: pointer; }
        .mode-pills { display: flex; gap: 8px; flex-wrap: wrap; margin: 18px 0; }
        .pill {
            background: var(--surface-2); color: var(--muted); border: 1px solid var(--border);
            padding: 8px 14px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; cursor: pointer;
        }
        .pill.active { background: rgba(34,211,238,0.14); color: var(--cyan); border-color: rgba(34,211,238,0.45); }
        .result-box {
            background: var(--surface-2); border: 1px solid rgba(52,211,153,0.3);
            border-radius: 14px; padding: 22px; display: flex; flex-direction: column; justify-content: center; gap: 8px;
        }
        .result-big { font-family: var(--mono); font-size: 2rem; font-weight: 800; color: var(--emerald); }
        .result-detail { font-size: 0.9rem; color: var(--muted); }
        .tabs { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; }
        .code-card { position: relative; background: #050811; border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
        .copy-btn {
            position: absolute; top: 10px; right: 10px;
            background: var(--surface-2); color: var(--text); border: 1px solid var(--border);
            border-radius: 8px; padding: 6px 12px; font-size: 0.78rem; cursor: pointer; font-weight: 600;
        }
        .copy-btn:hover { border-color: var(--cyan); color: var(--cyan); }
        pre { margin: 0; padding: 18px 20px; overflow-x: auto; font-family: var(--mono); font-size: 0.84rem; line-height: 1.55; color: #E2E8F0; }
        .faq-list { display: grid; gap: 12px; }
        details {
            background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 16px 20px;
        }
        summary { font-weight: 600; cursor: pointer; list-style: none; display: flex; justify-content: space-between; align-items: center; }
        summary::after { content: '+'; color: var(--cyan); font-size: 1.25rem; }
        details[open] summary::after { content: '−'; }
        details p { color: var(--muted); margin: 12px 0 0; font-size: 0.95rem; }
        .presets { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; }
        .preset { font-size: 0.78rem; color: var(--muted); background: transparent; border: 1px dashed var(--border); border-radius: 8px; padding: 5px 10px; cursor: pointer; }
        .preset:hover { color: #fff; border-color: var(--cyan); }
        .footer-cta {
            margin-top: 64px; text-align: center; padding: 40px 24px;
            background: linear-gradient(135deg, rgba(34,211,238,0.1), rgba(52,211,153,0.08));
            border: 1px solid rgba(34,211,238,0.25); border-radius: 18px;
        }
        .hidden { display: none; }
        @media (max-width: 820px) {
            .calc-grid { grid-template-columns: 1fr; }
            .topbar { flex-direction: column; align-items: flex-start; gap: 12px; }
        }
    </style>
</head>
<body>
    <main class="wrap">
        <header class="topbar">
            <a class="brand" href="/">Grid<span>402</span></a>
            <nav class="top-links" aria-label="Navegação principal">
                <a href="/catalog">Catálogo (43 APIs)</a>
                <a href="/apis-para-lovable">APIs para Lovable</a>
                <a href="/dossie-kyb">Dossiê 360</a>
                <a href="/pass">Session Pass</a>
                <a href="/trust">Trust Center</a>
                <a href="/llms.txt">llms.txt</a>
            </nav>
        </header>

        <!-- 1. Hero -->
        <section>
            <div class="badge">5 listas oficiais BR · Sem mensalidade · Fail-closed</div>
            <h1>Consultas de KYB, Sanções e Mercado sem assinatura mensal.</h1>
            <p class="lead">
                Pague só pelo que usar — a partir de <strong>0,0050 USDC</strong> (1 crédito) ou <strong>R$ 4,90 no Pix</strong> —
                com cobertura de <strong>5 listas oficiais</strong> (CGU + Lista Suja MTE), proveniência <code>_meta</code>
                e assinatura criptográfica ECDSA <code>secp256k1</code> verificável.
            </p>
            <div class="cta-row">
                <a class="btn btn-primary" href="/catalog">Testar grátis (Sandbox 3/dia)</a>
                <a class="btn btn-secondary" href="#calculadora">Ver preços por chamada</a>
            </div>
            <p class="hero-note">Sem cadastro obrigatório · Sem contrato · Se a fonte cair, HTTP 503 com zero cobrança.</p>
        </section>

        <!-- 2. Tabela Comparativa -->
        <section class="section" id="comparativo">
            <h2>Comparativo de modelos</h2>
            <p class="section-sub">Compare a arquitetura de contratação antes de escolher — foco em escopo, evidência e previsibilidade de custo.</p>
            <div class="card table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Critério</th>
                            <th>Assinatura mensal tradicional</th>
                            <th>Checagem simples isolada</th>
                            <th class="hl">Grid402 (pay-per-call)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Custo inicial</strong></td>
                            <td>Planos fixos (ex.: US$ 35–129/mês ou R$ 500+/mês)</td>
                            <td>Valor baixo por flag isolada</td>
                            <td class="hl"><span class="ok">R$ 4,90 no Pix</span> ou <span class="ok">0,0050 USDC</span> por consulta</td>
                        </tr>
                        <tr>
                            <td><strong>Listas brasileiras</strong></td>
                            <td>Variável (módulos cobrados à parte)</td>
                            <td>1 a 2 listas ou só match/no-match</td>
                            <td class="hl"><span class="ok">5 listas oficiais</span>: CEIS, CNEP, CEPIM, Leniência (CGU) e Lista Suja (MTE)</td>
                        </tr>
                        <tr>
                            <td><strong>Frescor dos dados</strong></td>
                            <td>Fixo pelo plano</td>
                            <td>Nem sempre explícito</td>
                            <td class="hl"><span class="ok">cached (1 cr)</span> com <code>data_as_of</code> ou <span class="ok">?fresh=1 (2 cr)</span> ao vivo</td>
                        </tr>
                        <tr>
                            <td><strong>Evidência verificável</strong></td>
                            <td>PDF fechado ou JSON sem prova</td>
                            <td>Flag simples sem trilha por fonte</td>
                            <td class="hl"><span class="ok">cadastros_status</span> + <code>_meta</code> + prova ECDSA <code>secp256k1</code></td>
                        </tr>
                        <tr>
                            <td><strong>Transparência antes de cobrar</strong></td>
                            <td>Cobrança recorrente mesmo sem uso</td>
                            <td>Sem equivalência por pacote</td>
                            <td class="hl"><span class="ok">Bloco quote</span> em todo HTTP 402 antes do pagamento</td>
                        </tr>
                        <tr>
                            <td><strong>Privacidade (LGPD)</strong></td>
                            <td>Variável</td>
                            <td>Variável</td>
                            <td class="hl"><span class="ok">Zero-PII por padrão</span> (CPFs descartados na origem)</td>
                        </tr>
                        <tr>
                            <td><strong>Forma de pagamento</strong></td>
                            <td>Cartão / boleto anual</td>
                            <td>Saldo em plataforma específica</td>
                            <td class="hl"><span class="ok">Pix BRL</span>, Cartão/Apple Pay e <span class="ok">x402 v2</span> (Base/Polygon/Arbitrum)</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 2b. Matriz Preço Aberto vs. Sob Consulta com CNPJ -->
        <section class="section" id="preco-aberto">
            <h2>Preço Aberto vs. Sob Consulta com CNPJ</h2>
            <p class="section-sub">Referência: janeiro de 2027. Comparação de transparência comercial entre o modelo aberto do Grid402 e plataformas de catálogo fechado que exigem cadastro PJ para revelar tarifas.</p>
            <div class="card table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Dimensão</th>
                            <th>Plataformas "sob consulta com CNPJ"</th>
                            <th class="hl">Grid402 (preço aberto)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Visibilidade da tabela</strong></td>
                            <td>Grande parte das APIs oculta valor unitário até cadastro PJ</td>
                            <td class="hl"><span class="ok">100% pública</span> (43 serviços em <code>/pricing.json</code> e <code>/catalog</code>)</td>
                        </tr>
                        <tr>
                            <td><strong>Recarga mínima de entrada</strong></td>
                            <td>Frequentemente R$ 50,00+ em saldo pré-pago</td>
                            <td class="hl"><span class="ok">R$ 4,90 no Pix</span> (Micro) ou <span class="ok">0,0050 USDC</span> por chamada</td>
                        </tr>
                        <tr>
                            <td><strong>TCU, CVM e BCB Proibidos</strong></td>
                            <td>Cobrança individual ou restrita ao painel PJ</td>
                            <td class="hl"><span class="ok">R$ 0,019–R$ 0,030</span> (cached) · <code>?fresh=1</code> (2 cr) · Entity-Only</td>
                        </tr>
                        <tr>
                            <td><strong>CNJ, Correção Monetária e DDD</strong></td>
                            <td>Pacotes separados por vertical</td>
                            <td class="hl"><span class="ok">R$ 0,019–R$ 0,030</span> (1 cr fixo; CNJ 100% em RAM)</td>
                        </tr>
                        <tr>
                            <td><strong>Quando o Grid402 NÃO é a melhor escolha</strong></td>
                            <td colspan="2">Se você precisa de <strong>WhatsApp/Meta oficial, disparo de SMS, consulta de CPF/parentes/QSA, bureaus de crédito ou histórico veicular/leilão</strong>, um gateway especializado ou bureau licenciado com DPA dedicado para PII é mais adequado.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 3. Calculadora Rápida -->
        <section class="section" id="calculadora">
            <h2>Calculadora rápida de custo</h2>
            <p class="section-sub">Simule seu volume mensal e veja quanto custa sem ficar preso a uma mensalidade.</p>
            <div class="card calc-grid">
                <div>
                    <div class="slider-row">
                        <label for="qtyRange"><strong>Consultas por mês</strong></label>
                        <span class="slider-val" id="qtyDisplay">400</span>
                    </div>
                    <input type="range" id="qtyRange" min="10" max="2000" step="10" value="400" aria-label="Consultas por mês">
                    <div class="presets">
                        <button class="preset" type="button" data-qty="50" data-mode="cnpj_cached">50 CNPJ cached</button>
                        <button class="preset" type="button" data-qty="400" data-mode="cnpj_cached">400 CNPJ cached</button>
                        <button class="preset" type="button" data-qty="40" data-mode="dossier">40 Dossiês 360</button>
                    </div>
                    <div class="mode-pills" role="group" aria-label="Tipo de consulta">
                        <button class="pill active" type="button" data-mode="cnpj_cached">CNPJ / Sanções cached (1 cr)</button>
                        <button class="pill" type="button" data-mode="cnpj_fresh">CNPJ / Sanções ?fresh=1 (2 cr)</button>
                        <button class="pill" type="button" data-mode="dossier">Dossiê 360 completo (10 cr)</button>
                    </div>
                </div>
                <div class="result-box" aria-live="polite">
                    <div class="result-detail">Custo estimado no Grid402</div>
                    <div class="result-big" id="costUsdc">2,00 USDC</div>
                    <div class="result-detail" id="costCredits">400 créditos · 0,0050 USDC / consulta</div>
                    <div class="result-detail" id="costPack" style="color:var(--text);margin-top:6px;">
                        No Pix: <strong>Starter Pass R$ 12,00</strong> (400 créditos, validade 180 dias)
                    </div>
                </div>
            </div>
        </section>

        <!-- 4. Exemplo Real JSON -->
        <section class="section" id="exemplo-json">
            <h2>Exemplo real de resposta verificável</h2>
            <p class="section-sub">Não é só um booleano. Cada resposta lista o status de cada cadastro, a data da base e a assinatura ECDSA para auditoria.</p>
            <div class="code-card">
                <button class="copy-btn" type="button" data-copy="jsonSample">Copiar</button>
                <pre id="jsonSample">{
  "success": true,
  "cnpj": "00.000.000/0001-91",
  "has_sanctions": false,
  "total_sanctions": 0,
  "cadastros_consultados": [
    "CEIS", "CNEP", "CEPIM", "ACORDOS_LENIENCIA", "LISTA_SUJA_MTE"
  ],
  "cadastros_status": {
    "CEIS": { "status": "ok", "count": 0 },
    "CNEP": { "status": "ok", "count": 0 },
    "CEPIM": { "status": "ok", "count": 0 },
    "ACORDOS_LENIENCIA": { "status": "ok", "count": 0 },
    "LISTA_SUJA_MTE": { "status": "ok", "count": 0, "data_as_of": "2026-12-28T23:39:10Z" }
  },
  "_meta": {
    "upstream_source": "CGU (CEIS, CNEP, CEPIM, Acordos de Leniência) + MTE (Lista Suja)",
    "fetched_at": "2026-12-28T23:55:00Z"
  },
  "_oracle_proof": {
    "algorithm": "ECDSA secp256k1-sha256",
    "verify_url": "https://grid402.online/api/v1/verify"
  }
}</pre>
            </div>
        </section>

        <!-- 5. Guia rápido de migração -->
        <section class="section" id="migracao">
            <h2>Migre em 2 minutos</h2>
            <p class="section-sub">Teste grátis usando o cabeçalho <code>X-Payment: demo</code> (3 req/dia por IP). Depois troque pelo seu token <code>pass_g402_...</code> ou pagamento x402.</p>
            <div class="tabs" role="tablist">
                <button class="pill active" type="button" data-tab="curl">curl</button>
                <button class="pill" type="button" data-tab="python">Python</button>
                <button class="pill" type="button" data-tab="mcp">MCP (Agentes)</button>
            </div>
            <div class="code-card" data-panel="curl">
                <button class="copy-btn" type="button" data-copy="codeCurl">Copiar</button>
                <pre id="codeCurl"># Cached (0.0050 USDC / 1 crédito) — 5 listas oficiais
curl -s "https://grid402.online/api/v1/sanctions?cnpj=00000000000191" \
  -H "X-Payment: demo"

# Ao vivo direto na fonte (0.0100 USDC / 2 créditos)
curl -s "https://grid402.online/api/v1/sanctions?cnpj=00000000000191&amp;fresh=1" \
  -H "X-Payment: pass_g402_SEU_TOKEN"</pre>
            </div>
            <div class="code-card hidden" data-panel="python">
                <button class="copy-btn" type="button" data-copy="codePy">Copiar</button>
                <pre id="codePy">import requests

resp = requests.get(
    "https://grid402.online/api/v1/sanctions",
    params={"cnpj": "00000000000191"},  # adicione "fresh": "1" para tempo real
    headers={"X-Payment": "demo"},      # ou "pass_g402_SEU_TOKEN"
    timeout=10,
)
data = resp.json()
print(data["cadastros_consultados"], data["has_sanctions"])</pre>
            </div>
            <div class="code-card hidden" data-panel="mcp">
                <button class="copy-btn" type="button" data-copy="codeMcp">Copiar</button>
                <pre id="codeMcp"># 45 ferramentas MCP prontas (Claude, Cursor, VS Code)
GRID402_SESSION_PASS=pass_g402_SEU_TOKEN npx -y grid402-mcp

# Ou endpoint HTTP Streamable remoto:
# https://grid402.online/mcp</pre>
            </div>
        </section>

        <!-- 6. FAQ -->
        <section class="section" id="faq">
            <h2>Perguntas frequentes</h2>
            <div class="faq-list">
                <?php foreach ($faqItems as $item): ?>
                    <details>
                        <summary><?= htmlspecialchars($item['q'], ENT_QUOTES, 'UTF-8') ?></summary>
                        <p><?= htmlspecialchars($item['a'], ENT_QUOTES, 'UTF-8') ?></p>
                    </details>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="footer-cta">
            <h2 style="margin:0 0 10px;">Pronto para testar sem compromisso?</h2>
            <p class="section-sub" style="margin:0 auto 22px;">Rode sua primeira consulta grátis no sandbox ou ative um Micro Pass de R$ 4,90 no Pix em segundos.</p>
            <div class="cta-row" style="justify-content:center;margin-bottom:0;">
                <a class="btn btn-primary" href="/pass?tier=micro&amp;method=pix">Começar com R$ 4,90 no Pix</a>
                <a class="btn btn-secondary" href="/catalog">Explorar as 43 APIs</a>
            </div>
        </section>

        <?php echo grid402_render_legal_footer(); ?>
    </main>

    <script>
        (function () {
            const qtyRange = document.getElementById('qtyRange');
            const qtyDisplay = document.getElementById('qtyDisplay');
            const costUsdc = document.getElementById('costUsdc');
            const costCredits = document.getElementById('costCredits');
            const costPack = document.getElementById('costPack');
            const modePills = document.querySelectorAll('.mode-pills .pill');
            const presets = document.querySelectorAll('.preset');

            const modes = {
                cnpj_cached: { credits: 1, usdc: 0.005 },
                cnpj_fresh: { credits: 2, usdc: 0.010 },
                dossier: { credits: 10, usdc: 0.050 },
            };
            let currentMode = 'cnpj_cached';

            function recommendedPix(totalCredits) {
                if (totalCredits <= 50) return 'Micro Pass R$ 4,90 (50 créditos, 90 dias)';
                if (totalCredits <= 400) return 'Starter Pass R$ 12,00 (400 créditos, 180 dias)';
                if (totalCredits <= 1200) return 'Pro Pass R$ 29,00 (1.200 créditos, 180 dias)';
                return 'Fleet Pass R$ 115,00 (6.000 créditos, 365 dias)';
            }

            function renderCalc() {
                const qty = parseInt(qtyRange.value, 10) || 1;
                const m = modes[currentMode];
                const totalCredits = qty * m.credits;
                const totalUsdc = qty * m.usdc;
                qtyDisplay.textContent = qty.toLocaleString('pt-BR');
                costUsdc.textContent = totalUsdc.toFixed(2).replace('.', ',') + ' USDC';
                costCredits.textContent = totalCredits.toLocaleString('pt-BR') + ' créditos · ' + m.usdc.toFixed(4).replace('.', ',') + ' USDC / consulta';
                costPack.innerHTML = 'No Pix: <strong>' + recommendedPix(totalCredits) + '</strong>';
            }

            qtyRange.addEventListener('input', renderCalc);
            modePills.forEach(btn => {
                btn.addEventListener('click', () => {
                    modePills.forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                    currentMode = btn.dataset.mode;
                    renderCalc();
                });
            });
            presets.forEach(btn => {
                btn.addEventListener('click', () => {
                    qtyRange.value = btn.dataset.qty;
                    currentMode = btn.dataset.mode;
                    modePills.forEach(b => b.classList.toggle('active', b.dataset.mode === currentMode));
                    renderCalc();
                });
            });
            renderCalc();

            const tabBtns = document.querySelectorAll('[data-tab]');
            const panels = document.querySelectorAll('[data-panel]');
            tabBtns.forEach(btn => {
                btn.addEventListener('click', () => {
                    const target = btn.dataset.tab;
                    tabBtns.forEach(b => b.classList.toggle('active', b === btn));
                    panels.forEach(p => p.classList.toggle('hidden', p.dataset.panel !== target));
                });
            });

            document.querySelectorAll('[data-copy]').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const el = document.getElementById(btn.dataset.copy);
                    if (!el) return;
                    try {
                        await navigator.clipboard.writeText(el.innerText);
                        const orig = btn.textContent;
                        btn.textContent = 'Copiado!';
                        setTimeout(() => btn.textContent = orig, 1500);
                    } catch (_) {}
                });
            });
        })();
    </script>
</body>
</html>
