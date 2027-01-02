<?php
/**
 * Grid402 // Banner Reutilizável de Loop Orgânico (/growth) e Linkagem Interna (/guias e comparativos)
 *
 * 100% SSR, Zero-DB, Zero-PII e Privacy by Design (sem cookies nem fontes externas).
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    exit('Acesso direto proibido.');
}

if (!function_exists('grid402_render_organic_growth_banner')) {
    /**
     * Renderiza o card de indicação /growth (+25/+100 créditos) e links contextuais internos.
     *
     * @param array{
     *   lang?: string,
     *   context?: string,
     *   links?: array<int, array{href: string, label: string, type?: string}>
     * } $opts
     */
    function grid402_render_organic_growth_banner(array $opts = []): void
    {
        static $printedStyle = false;
        static $printedScript = false;

        $isEn = (strtolower(trim((string) ($opts['lang'] ?? 'pt-BR'))) === 'en');
        $context = trim((string) ($opts['context'] ?? 'page'));
        $links = is_array($opts['links'] ?? null) ? $opts['links'] : [];
        if (empty($links)) {
            $links = $isEn
                ? [
                    ['href' => '/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp', 'label' => 'Guide: How AI Agents Pay with x402 & MCP', 'type' => 'guide'],
                    ['href' => '/alternativa-firecrawl-url-markdown', 'label' => 'Compare: Grid402 vs Firecrawl', 'type' => 'comparison'],
                    ['href' => '/guias', 'label' => 'All Technical Guides', 'type' => 'guide'],
                ]
                : [
                    ['href' => '/guias', 'label' => 'Hub de Guias Técnicos (/guias)', 'type' => 'guide'],
                    ['href' => '/guias/como-consultar-cnpj-e-cgu-no-n8n', 'label' => 'Guia: CNPJ e CGU no n8n', 'type' => 'guide'],
                    ['href' => '/alternativa-api-cnpj-sem-mensalidade', 'label' => 'Comparativo: API CNPJ sem mensalidade', 'type' => 'comparison'],
                ];
        }

        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        if (!$printedStyle) {
            $printedStyle = true;
            echo <<<'CSS'
<style>
.g402-growth-banner{margin:2rem 0 1.25rem;padding:1.25rem 1.35rem;border-radius:12px;background:linear-gradient(135deg,rgba(0,82,255,.14),rgba(0,240,255,.07));border:1px solid rgba(0,240,255,.28);color:#F8FAFC;}
.g402-growth-top{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem;}
.g402-growth-copy{max-width:650px;}
.g402-growth-kicker{display:inline-block;font-size:.75rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#00F0FF;margin-bottom:.3rem;}
.g402-growth-title{margin:0 0 .35rem;font-size:1.08rem;font-weight:700;color:#F8FAFC;}
.g402-growth-desc{margin:0;font-size:.9rem;color:#CBD5E1;line-height:1.5;}
.g402-growth-cta{display:inline-flex;align-items:center;justify-content:center;padding:.7rem 1.15rem;border-radius:9px;background:linear-gradient(135deg,#0052FF,#00F0FF);color:#041024;font-weight:800;font-size:.88rem;text-decoration:none;white-space:nowrap;}
.g402-growth-cta:hover{opacity:.94;}
.g402-growth-cta:focus-visible,.g402-growth-links a:focus-visible{outline:2px solid #00F0FF;outline-offset:2px;}
.g402-growth-links{margin-top:.95rem;padding-top:.85rem;border-top:1px solid rgba(148,163,184,.2);display:flex;flex-wrap:wrap;gap:.55rem .95rem;align-items:center;font-size:.86rem;color:#94A3B8;}
.g402-growth-links a{color:#00F0FF;text-decoration:none;font-weight:600;}
.g402-growth-links a:hover{text-decoration:underline;}
</style>
CSS;
        }
        ?>
<aside class="g402-growth-banner no-print" aria-label="<?php echo $isEn ? 'Grid402 Builder Rewards and Technical Guides' : 'Programa de Créditos e Guias Técnicos Grid402'; ?>">
    <div class="g402-growth-top">
        <div class="g402-growth-copy">
            <span class="g402-growth-kicker"><?php echo $isEn ? 'Builder & Referral Program' : 'Programa de Indicação & Builders'; ?></span>
            <p class="g402-growth-title">
                <?php echo $isEn
                    ? 'Earn +25 credits per referral or +100 builder credits on Grid402'
                    : 'Ganhe +25 créditos por indicação ou +100 créditos como Builder'; ?>
            </p>
            <p class="g402-growth-desc">
                <?php echo $isEn
                    ? 'Share Grid402 with developers, automation agencies, or AI agent builders and unlock extra API credits with zero monthly subscription.'
                    : 'Indique o Grid402 para outros devs, agências de automação ou integre nossos endpoints em projetos públicos para receber créditos extras sem mensalidade.'; ?>
            </p>
        </div>
        <a class="g402-growth-cta"
           href="/growth"
           data-g402-organic-event="growth_referral_banner_click"
           data-g402-organic-context="<?php echo $esc($context); ?>">
            <?php echo $isEn ? 'Join /growth Program →' : 'Participar do /growth →'; ?>
        </a>
    </div>
    <div class="g402-growth-links">
        <span><?php echo $isEn ? 'Keep reading:' : 'Continue explorando:'; ?></span>
        <?php foreach ($links as $item):
            $href = (string) ($item['href'] ?? '/guias');
            $label = (string) ($item['label'] ?? 'Guias');
            $type = (string) ($item['type'] ?? 'guide');
            $evName = ($type === 'comparison') ? 'organic_comparison_cta_click' : 'organic_guide_cta_click';
        ?>
        <a href="<?php echo $esc($href); ?>"
           data-g402-organic-event="<?php echo $esc($evName); ?>"
           data-g402-organic-context="<?php echo $esc($context); ?>"><?php echo $esc($label); ?></a>
        <?php endforeach; ?>
    </div>
</aside>
        <?php
        if (!$printedScript) {
            $printedScript = true;
            echo <<<'JS'
<script>
(function(){
  if (window.__g402OrganicBannerBound) return;
  window.__g402OrganicBannerBound = true;
  document.addEventListener('click', function(ev){
    var el = ev.target && ev.target.closest ? ev.target.closest('[data-g402-organic-event]') : null;
    if (!el) return;
    var eventName = el.getAttribute('data-g402-organic-event') || '';
    var ctx = el.getAttribute('data-g402-organic-context') || 'page';
    if (!eventName) return;
    try {
      if (typeof window.grid402Track === 'function') {
        window.grid402Track(eventName, { source: ctx });
      } else if (window.umami && typeof window.umami.track === 'function') {
        window.umami.track(eventName, { source: ctx });
      }
    } catch (_) {}
  });
})();
</script>
JS;
        }
    }
}
