<?php
/**
 * Grid402 - Página dedicada para builders de vibe coding (/apis-para-lovable)
 * Estrutura SEO/AEO cobrindo Lovable, Cursor, Bolt, v0 e n8n.
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    define('GRID402_EXEC', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/legal_footer.php';

$canonicalBase = defined('GRID402_CANONICAL_DOMAIN') ? rtrim((string) GRID402_CANONICAL_DOMAIN, '/') : 'https://grid402.online';
$pageUrl = $canonicalBase . '/apis-para-lovable';
$title = 'APIs Brasileiras para Lovable, Cursor, Bolt, v0 e n8n | Grid402';
$description = 'Conecte 43 APIs públicas brasileiras (CNPJ, TCU, CVM, BCB, CNJ, Correção Monetária, DDD e CEP) em Lovable, Cursor, Bolt, v0 e n8n via REST ou MCP com preço aberto a partir de R$ 4,90 no Pix.';

$faqItems = [
    [
        'q' => 'O que é o Grid402 para quem usa Lovable ou Cursor?',
        'a' => 'É um catálogo de 43 APIs públicas brasileiras e globais com preço aberto, autenticação por token único e servidor MCP pronto. Você integra CNPJ, sanções, CNJ, correção monetária e DDD sem contratos nem burocracia.',
    ],
    [
        'q' => 'Quanto custa começar a testar?',
        'a' => 'O modo sandbox (X-Payment: demo) oferece 3 chamadas grátis por dia por IP. Em produção, os pacotes Pix começam em R$ 4,90 (50 créditos) ou R$ 12,00 (400 créditos), sem mensalidade.',
    ],
    [
        'q' => 'Como funciona o bônus de 50% na primeira recarga?',
        'a' => 'Com cupom válido na primeira compra avulsa via Pix (Micro, Starter, Pro ou Fleet) ou Stripe USD (starter_usd), o Grid402 credita +50% extras. Por exemplo, Starter R$ 12 entrega 600 créditos em vez de 400.',
    ],
    [
        'q' => 'Funciona com MCP no Cursor, Claude Code e Windsurf?',
        'a' => 'Sim. O pacote grid402-mcp expõe 45 ferramentas via stdio (npx -y grid402-mcp) ou HTTP Streamable em https://grid402.online/mcp, bastando definir GRID402_SESSION_PASS.',
    ],
    [
        'q' => 'As APIs expõem CPF ou dados pessoais de sócios?',
        'a' => 'Não. As consultas corporativas e regulatórias (CNPJ, CGU, TCU, CVM e BCB QGP/QGI) descartam CPFs na origem. O extrator CNJ roda em memória volátil sem gravar o texto enviado.',
    ],
    [
        'q' => 'O que acontece se uma fonte pública ficar fora do ar?',
        'a' => 'O gateway opera em modo fail-closed. Sem fonte oficial e sem cache válido, a chamada retorna HTTP 503 sem descontar nenhum crédito do seu Session Pass.',
    ],
    [
        'q' => 'Preciso de CNPJ para ver os preços ou contratar?',
        'a' => 'Não. Todos os 43 preços são abertos em /catalog e /pricing.json, sem etapa de "sob consulta com CNPJ" nem reunião comercial.',
    ],
];

$schemas = [
    [
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => 'Grid402 APIs para Lovable, Cursor, Bolt, v0 e n8n',
        'applicationCategory' => 'DeveloperApplication',
        'operatingSystem' => 'Web, HTTP REST, MCP',
        'url' => $pageUrl,
        'offers' => [
            '@type' => 'Offer',
            'price' => '4.90',
            'priceCurrency' => 'BRL',
        ],
    ],
    [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(static fn (array $item): array => [
            '@type' => 'Question',
            'name' => $item['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
        ], $faqItems),
    ],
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
    'path' => '/apis-para-lovable',
    'locale' => 'pt_BR',
    'card' => 'vibe-coding',
]); ?>
    <script type="application/ld+json"><?= json_encode($schemas, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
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
            --mono: ui-monospace, 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: radial-gradient(circle at 18% 0%, rgba(34,211,238,0.09), transparent 42%), var(--bg);
            color: var(--text);
            line-height: 1.6;
        }
        .wrap { max-width: 1120px; margin: 0 auto; padding: 24px 20px 64px; }
        .topbar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding-bottom: 18px; border-bottom: 1px solid var(--border); margin-bottom: 34px; }
        .brand { font-weight: 800; font-size: 1.15rem; color: #fff; text-decoration: none; }
        .brand span { color: var(--cyan); }
        nav { display: flex; gap: 16px; flex-wrap: wrap; }
        nav a { color: var(--muted); text-decoration: none; font-size: 0.9rem; }
        nav a:hover { color: #fff; }
        h1 { font-size: clamp(1.95rem, 4.2vw, 3rem); line-height: 1.14; margin: 0 0 18px; letter-spacing: -0.03em; max-width: 820px; }
        .aeo-block { margin: 0 0 24px; padding: 14px 18px; border-left: 3px solid var(--cyan); background: rgba(34,211,238,0.07); border-radius: 0 10px 10px 0; color: #E2E8F0; max-width: 760px; font-size: 1.03rem; }
        .cta-row { display: flex; gap: 12px; flex-wrap: wrap; margin: 20px 0 12px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; padding: 12px 20px; border-radius: 10px; font-weight: 600; text-decoration: none; cursor: pointer; border: 1px solid transparent; }
        .btn-primary { background: linear-gradient(135deg, var(--cyan), var(--emerald)); color: #06101B; }
        .btn-secondary { background: var(--surface); color: #fff; border-color: var(--border); }
        .stats-bar { display: flex; flex-wrap: wrap; gap: 18px; margin-top: 14px; font-size: 0.88rem; color: var(--muted); }
        section { margin-top: 52px; }
        h2 { font-size: 1.55rem; letter-spacing: -0.02em; margin: 0 0 10px; }
        .sub { color: var(--muted); margin: 0 0 18px; max-width: 740px; }
        .card { background: var(--surface); border: 1px solid var(--border); border-radius: 14px; padding: 20px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.92rem; min-width: 620px; }
        th, td { padding: 12px 14px; text-align: left; border-bottom: 1px solid var(--border); vertical-align: top; }
        th { color: var(--muted); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.04em; }
        .snippet-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 16px; }
        .code-card { position: relative; background: #050914; border: 1px solid var(--border); border-radius: 12px; padding: 16px; }
        .code-card h3 { margin: 0 0 8px; font-size: 0.95rem; color: var(--cyan); }
        .copy-btn { position: absolute; top: 12px; right: 12px; background: var(--surface-2); color: var(--text); border: 1px solid var(--border); border-radius: 7px; padding: 5px 10px; font-size: 0.75rem; cursor: pointer; }
        pre { margin: 0; overflow-x: auto; font-family: var(--mono); font-size: 0.8rem; line-height: 1.5; color: #E2E8F0; white-space: pre-wrap; word-break: break-word; }
        .faq-list { display: grid; gap: 10px; }
        details { background: var(--surface); border: 1px solid var(--border); border-radius: 10px; padding: 14px 18px; }
        summary { font-weight: 600; cursor: pointer; }
        details p { color: var(--muted); margin: 10px 0 0; }
        .cta-band { background: linear-gradient(135deg, rgba(34,211,238,0.12), rgba(52,211,153,0.08)); border: 1px solid rgba(34,211,238,0.28); border-radius: 16px; padding: 28px; text-align: center; }
        .note-ok { color: var(--emerald); font-weight: 600; }
    </style>
</head>
<body>
    <main class="wrap">
        <header class="topbar">
            <a class="brand" href="/">Grid<span>402</span></a>
            <nav aria-label="Navegação principal">
                <a href="/catalog">Catálogo (43 APIs)</a>
                <a href="/comparar-kyb-brasil">Preços abertos</a>
                <a href="/dossie-kyb">Dossiê 360</a>
                <a href="/pass">Session Pass</a>
                <a href="/trust">Trust Center</a>
            </nav>
        </header>

        <!-- 1. Hero -->
        <section style="margin-top:0;">
            <h1>APIs Brasileiras para Lovable, Cursor, Bolt, v0 e n8n</h1>
            <blockquote class="aeo-block">
                O Grid402 é um hub de 43 APIs públicas brasileiras e globais com preços abertos, servidor MCP em um clique e token pré-pago via Pix, feito para projetos em Lovable, Cursor, Bolt, v0 e n8n.
            </blockquote>
            <div class="cta-row">
                <a class="btn btn-primary" href="/pass?tier=starter&amp;method=pix">Começar no Pix (+50% com cupom)</a>
                <a class="btn btn-secondary" href="#snippets">Copiar snippets e MCP</a>
            </div>
            <div class="stats-bar">
                <span>43 serviços públicos ativos</span>
                <span>·</span>
                <span>45 ferramentas MCP</span>
                <span>·</span>
                <span>Preços abertos a partir de R$ 0,019/req</span>
                <span>·</span>
                <span>Fail-closed HTTP 503 sem cobrança</span>
            </div>
        </section>

        <!-- 2. Problema (sem citar o produto) -->
        <section>
            <h2>O gargalo de integrar dados brasileiros em apps criados com IA</h2>
            <p class="sub">Quem constrói rápido em ferramentas de IA trava quando precisa plugar consultas reais do Brasil. Tabelas fechadas exigem cadastro de CNPJ só para ver o preço por chamada.</p>
            <p class="sub">Recargas mínimas de R$ 50 ou contratos mensais punem MVPs em validação. E respostas com CPF de sócios criam risco desnecessário de privacidade ao passar pelo prompt de um modelo de linguagem.</p>
        </section>

        <!-- 3. Solução -->
        <section>
            <h2>Uma chave única, preços visíveis e zero dados pessoais</h2>
            <p class="sub">O Grid402 concentra dados corporativos, regulatórios e utilitários em um único contrato REST e MCP. Você testa grátis no sandbox, escolhe o pacote Pix a partir de R$ 4,90 e integra sem abrir conta comercial.</p>
        </section>

        <!-- 4. Tabela de benefícios -->
        <section>
            <h2>O que você desbloqueia no seu app em minutos</h2>
            <div class="card table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Necessidade do app</th>
                            <th>Endpoint pronto</th>
                            <th>Custo unitário (Starter → Fleet)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Validar CNPJ de clientes e fornecedores</td>
                            <td><code>/api/v1/cnpj</code></td>
                            <td>R$ 0,030–R$ 0,019 (cached) · ?fresh=1 (2 cr)</td>
                        </tr>
                        <tr>
                            <td>Checar inidoneidade TCU, CGU e Lista Suja MTE</td>
                            <td><code>/api/v1/tcu-inidoneos</code> · <code>/api/v1/sanctions</code></td>
                            <td>R$ 0,030–R$ 0,019 (cached) · ?fresh=1 (2 cr)</td>
                        </tr>
                        <tr>
                            <td>Verificar companhias abertas na CVM e penalidades no BCB</td>
                            <td><code>/api/v1/cvm-participants</code> · <code>/api/v1/bcb-proibidos</code></td>
                            <td>R$ 0,030–R$ 0,019 (Entity-Only)</td>
                        </tr>
                        <tr>
                            <td>Extrair e validar números de processo CNJ em RAM</td>
                            <td><code>POST /api/v1/cnj-extract</code></td>
                            <td>R$ 0,030–R$ 0,019 (zero retention)</td>
                        </tr>
                        <tr>
                            <td>Calcular correção monetária oficial (IPCA, INPC, IGP-M, Selic, TR)</td>
                            <td><code>/api/v1/monetary-correction</code></td>
                            <td>R$ 0,030–R$ 0,019</td>
                        </tr>
                        <tr>
                            <td>Consultar DDD Anatel e código IBGE por cidade ou UF</td>
                            <td><code>/api/v1/ddd-anatel</code> · <code>/api/v1/cep</code></td>
                            <td>R$ 0,030–R$ 0,019</td>
                        </tr>
                        <tr>
                            <td>Emitir Dossiê KYB 360 com score e prova ECDSA</td>
                            <td><code>/api/v1/dossier</code></td>
                            <td>R$ 0,300–R$ 0,192 (10 cr)</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 5. Prova / Sinais reais -->
        <section>
            <h2>Arquitetura desenhada para previsibilidade</h2>
            <div class="snippet-grid">
                <div class="card">
                    <strong>Preço 100% aberto</strong>
                    <p class="sub" style="margin:6px 0 0;">Todos os 43 custos aparecem em <code>/pricing.json</code> e no bloco <code>quote</code> de cada HTTP 402 antes de qualquer cobrança.</p>
                </div>
                <div class="card">
                    <strong>Fail-closed e idempotente</strong>
                    <p class="sub" style="margin:6px 0 0;">Falha em fonte pública retorna HTTP 503 sem débito. O header <code>Idempotency-Key</code> evita cobrança duplicada em retentativas.</p>
                </div>
                <div class="card">
                    <strong>Prova criptográfica ECDSA</strong>
                    <p class="sub" style="margin:6px 0 0;">Toda resposta HTTP 200 traz <code>_meta</code> e <code>_oracle_proof</code> verificáveis gratuitamente em <code>/api/v1/verify</code>.</p>
                </div>
            </div>
        </section>

        <!-- 6. CTA intermediário -->
        <section class="cta-band">
            <h2 style="margin-bottom:8px;">Primeira recarga avulsa com +50% em créditos</h2>
            <p class="sub" style="margin:0 auto 18px;">Aplique um cupom de criador ou parceiro na primeira compra via Pix (Micro, Starter, Pro ou Fleet) ou Stripe USD. Sem mensalidade e sem renovação automática.</p>
            <a class="btn btn-primary" href="/pass?tier=starter&amp;method=pix">Gerar Session Pass no Pix</a>
        </section>

        <!-- 7. Como funciona + Snippets -->
        <section id="snippets">
            <h2>Como integrar em 3 passos</h2>
            <p class="sub">1. Teste com <code>X-Payment: demo</code> (3/dia). 2. Gere seu token <code>pass_g402_...</code> em <code>/pass</code>. 3. Cole um dos blocos abaixo na sua ferramenta.</p>
            <div class="snippet-grid">
                <div class="code-card">
                    <h3>Lovable (prompt pronto)</h3>
                    <button class="copy-btn" type="button" data-copy="snipLovable">Copiar</button>
                    <pre id="snipLovable">Adicione uma Edge Function que consulta GET https://grid402.online/api/v1/cnpj?cnpj={cnpj} enviando o header X-Payment: Deno.env.get("GRID402_PASS"). Trate HTTP 503 exibindo mensagem amigável sem cobrar novamente.</pre>
                </div>
                <div class="code-card">
                    <h3>Cursor / Claude Code (MCP 1 clique)</h3>
                    <button class="copy-btn" type="button" data-copy="snipCursor">Copiar</button>
                    <pre id="snipCursor">{
  "mcpServers": {
    "grid402": {
      "command": "npx",
      "args": ["-y", "grid402-mcp"],
      "env": { "GRID402_SESSION_PASS": "pass_g402_SEU_TOKEN" }
    }
  }
}</pre>
                </div>
                <div class="code-card">
                    <h3>Bolt / v0 (fetch TypeScript)</h3>
                    <button class="copy-btn" type="button" data-copy="snipBolt">Copiar</button>
                    <pre id="snipBolt">const res = await fetch(
  "https://grid402.online/api/v1/monetary-correction?amount=1000&amp;index=ipca&amp;start_date=2025-01-01&amp;end_date=2025-06-01",
  { headers: { "X-Payment": process.env.GRID402_PASS! } }
);
const data = await res.json();</pre>
                </div>
                <div class="code-card">
                    <h3>n8n (HTTP Request ou node)</h3>
                    <button class="copy-btn" type="button" data-copy="snipN8n">Copiar</button>
                    <pre id="snipN8n">POST https://grid402.online/api/v1/cnj-extract
Header: X-Payment = pass_g402_SEU_TOKEN
Body JSON: { "text": "{{ $json.peticao }}" }</pre>
                </div>
            </div>
        </section>

        <!-- 8. Comparativo honesto -->
        <section>
            <h2>Comparativo honesto para projetos criados com IA</h2>
            <div class="card table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Critério</th>
                            <th>Grid402</th>
                            <th>Gateways fechados / suítes amplas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Transparência de preço</td>
                            <td><span class="note-ok">100% aberto</span> (43 APIs listadas)</td>
                            <td>Grande parte exige cadastro CNPJ para ver preço</td>
                        </tr>
                        <tr>
                            <td>Entrada mínima</td>
                            <td><span class="note-ok">R$ 4,90</span> no Pix ou US$ 0,005 USDC</td>
                            <td>Recargas mínimas frequentemente a partir de R$ 50</td>
                        </tr>
                        <tr>
                            <td>Privacidade para LLMs</td>
                            <td><span class="note-ok">CPFs descartados na origem</span> e CNJ em RAM</td>
                            <td>Varia conforme produto</td>
                        </tr>
                        <tr>
                            <td>WhatsApp, SMS, CPF e crédito</td>
                            <td>Fora de escopo por design</td>
                            <td><span class="note-ok">Melhor escolha</span> quando você precisa desses serviços</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 9. FAQ -->
        <section id="faq">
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

        <!-- 10. Trust & Final CTA -->
        <section class="cta-band" style="margin-top:44px;">
            <h2 style="margin-bottom:8px;">Pronto para conectar seu projeto em minutos?</h2>
            <p class="sub" style="margin:0 auto 18px;">Revise o status em tempo real em <code>/trust</code>, explore as 43 APIs em <code>/catalog</code> ou emita seu Session Pass agora.</p>
            <div class="cta-row" style="justify-content:center;margin:0;">
                <a class="btn btn-primary" href="/pass?tier=micro&amp;method=pix">Começar com R$ 4,90 no Pix</a>
                <a class="btn btn-secondary" href="/comparar-kyb-brasil">Ver comparativo de preços</a>
            </div>
        </section>

        <?php echo grid402_render_legal_footer(); ?>
    </main>

    <script>
        document.querySelectorAll('[data-copy]').forEach(btn => {
            btn.addEventListener('click', async () => {
                const target = document.getElementById(btn.dataset.copy);
                if (!target) return;
                try {
                    await navigator.clipboard.writeText(target.innerText);
                    const orig = btn.textContent;
                    btn.textContent = 'Copiado!';
                    setTimeout(() => btn.textContent = orig, 1500);
                } catch (_) {}
            });
        });
    </script>
</body>
</html>
