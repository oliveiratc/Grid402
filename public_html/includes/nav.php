<?php
/**
 * Grid402 - Partial Compartilhado de Navegacao Publica Responsiva
 */

declare(strict_types=1);

if (!function_exists('grid402_render_public_nav')) {
    function grid402_render_public_nav(array $opts = []): void {
        $active = (string) ($opts['active'] ?? '');
        $showLang = !empty($opts['show_lang']);
        $base = rtrim((string) ($opts['domain'] ?? ''), '/');

        $links = [
            ['href' => ($base !== '' ? $base : '') . '/', 'key' => '/', 'label' => 'Home', 'i18n' => 'nav.home'],
            ['href' => $base . '/catalog', 'key' => '/catalog', 'label' => 'Catalog', 'i18n' => 'nav.catalog'],
            ['href' => $base . '/dossie-kyb', 'key' => '/dossie-kyb', 'label' => 'Dossiê KYB', 'i18n' => 'nav.dossier'],
            ['href' => $base . '/lote-cnpj', 'key' => '/lote-cnpj', 'label' => 'Lote CSV', 'i18n' => 'nav.batch_csv'],
            ['href' => $base . '/pass', 'key' => '/pass', 'label' => 'Session Pass', 'i18n' => 'nav.pass'],
            ['href' => $base . '/guias', 'key' => '/guias', 'label' => 'Guias', 'i18n' => 'nav.guides'],
            ['href' => $base . '/agents', 'key' => '/agents', 'label' => 'AI Agents', 'i18n' => 'nav.agents'],
            ['href' => $base . '/trust', 'key' => '/trust', 'label' => 'Trust', 'i18n' => 'nav.trust'],
        ];
        ?>
<style>
.g402-nav-header{position:sticky;top:0;z-index:120;background:rgba(7,11,18,.88);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);border-bottom:1px solid rgba(148,163,184,.14);width:100%;transition:background-color .18s ease,border-color .18s ease;}
.g402-nav-header.is-scrolled{background:rgba(7,11,18,.96);border-bottom-color:rgba(148,163,184,.24);}
.g402-nav-inner{max-width:1200px;margin:0 auto;padding:.8rem 1.5rem;display:flex;align-items:center;justify-content:space-between;gap:1.25rem;position:relative;}
.g402-nav-brand{display:inline-flex;align-items:center;gap:.6rem;text-decoration:none;color:#F1F5F9;font-weight:800;font-size:1.3rem;letter-spacing:-.04em;flex-shrink:0;transition:opacity .16s ease;}
.g402-nav-brand:hover{opacity:.9;}
.g402-nav-brand span{color:#22D3EE;}
.g402-nav-brand img{width:28px;height:28px;border-radius:6px;display:block;}
.g402-nav-toggle{display:none;align-items:center;justify-content:center;min-width:44px;min-height:44px;padding:0 .5rem;background:rgba(255,255,255,.04);border:1px solid var(--border,rgba(148,163,184,.2));border-radius:8px;color:#F1F5F9;cursor:pointer;font-size:1.2rem;line-height:1;transition:border-color .16s ease,background-color .16s ease;}
.g402-nav-toggle:hover{background:rgba(255,255,255,.08);border-color:rgba(148,163,184,.35);}
.g402-nav-toggle:focus-visible,.g402-nav-link:focus-visible,.g402-nav-lang button:focus-visible{outline:2px solid #22D3EE;outline-offset:2px;}
.g402-nav-menu{display:flex;align-items:center;gap:1rem;}
.g402-nav-links{display:flex;align-items:center;gap:.2rem;list-style:none;margin:0;padding:0;}
.g402-nav-link{display:inline-flex;align-items:center;padding:.42rem .68rem;border-radius:7px;text-decoration:none;color:#9AA6B8;font-size:.875rem;font-weight:500;letter-spacing:-.01em;transition:color .16s ease,background-color .16s ease,border-color .16s ease;white-space:nowrap;border:1px solid transparent;}
.g402-nav-link:hover{color:#F1F5F9;background:rgba(148,163,184,.08);}
.g402-nav-link.is-active{color:#F1F5F9;background:rgba(34,211,238,.09);border:1px solid rgba(34,211,238,.28);font-weight:600;}
.g402-nav-lang{display:inline-flex;align-items:center;gap:2px;background:rgba(148,163,184,.06);padding:3px;border-radius:8px;border:1px solid rgba(148,163,184,.16);}
.g402-nav-lang button{background:none;border:none;color:#9AA6B8;cursor:pointer;font-size:.78rem;font-weight:600;padding:4px 8px;border-radius:5px;transition:color .16s ease,background-color .16s ease;}
.g402-nav-lang button:hover{color:#F1F5F9;}
.g402-nav-lang button.active-lang,.g402-nav-lang button.active{background:#22D3EE;color:#041018;}
@media (max-width:768px){
  .g402-nav-inner{padding:.75rem 1rem;}
  .g402-nav-toggle{display:inline-flex;}
  .g402-nav-menu{display:none;position:absolute;top:100%;left:0;right:0;flex-direction:column;align-items:stretch;gap:.75rem;padding:1rem 1.25rem 1.25rem;background:#0A0F1A;border-bottom:1px solid rgba(148,163,184,.2);box-shadow:0 18px 40px rgba(0,0,0,.6);}
  .g402-nav-menu.is-open{display:flex;}
  .g402-nav-links{flex-direction:column;align-items:stretch;gap:.25rem;}
  .g402-nav-link{min-height:44px;padding:.65rem .9rem;font-size:.96rem;}
  .g402-nav-lang{align-self:flex-start;}
}
@media (prefers-reduced-motion:reduce){
  .g402-nav-header,.g402-nav-brand,.g402-nav-toggle,.g402-nav-link,.g402-nav-lang button{transition:none;}
}
</style>
<header class="g402-nav-header">
  <div class="g402-nav-inner">
    <a class="g402-nav-brand" href="<?php echo htmlspecialchars(($base !== '' ? $base : '') . '/', ENT_QUOTES, 'UTF-8'); ?>">
      <img src="<?php echo htmlspecialchars($base . '/assets/logo-icon-transparent.png', ENT_QUOTES, 'UTF-8'); ?>" alt="Grid402" width="28" height="28" onerror="this.style.display='none'">
      <span>Grid<span style="color:#fff">402</span></span>
    </a>
    <button type="button" class="g402-nav-toggle" id="g402-nav-toggle" aria-expanded="false" aria-controls="g402-nav-menu" aria-label="Abrir menu de navegação">☰</button>
    <nav class="g402-nav-menu" id="g402-nav-menu" aria-label="Navegação principal">
      <ul class="g402-nav-links">
        <?php foreach ($links as $item):
            $isActive = ($active === $item['key']);
        ?>
        <li>
          <a class="g402-nav-link<?php echo $isActive ? ' is-active' : ''; ?>"
             href="<?php echo htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'); ?>"
             <?php echo $isActive ? 'aria-current="page"' : ''; ?>
             data-i18n="<?php echo htmlspecialchars($item['i18n'], ENT_QUOTES, 'UTF-8'); ?>">
            <?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($showLang): ?>
      <div class="g402-nav-lang" role="group" aria-label="Language">
        <button type="button" onclick="if(window.setLanguage)setLanguage('en')" id="lang-btn-en" class="active">EN</button>
        <button type="button" onclick="if(window.setLanguage)setLanguage('pt')" id="lang-btn-pt">PT</button>
      </div>
      <?php endif; ?>
    </nav>
  </div>
</header>
<script>
(function(){
  var btn=document.getElementById('g402-nav-toggle');
  var menu=document.getElementById('g402-nav-menu');
  if(!btn||!menu)return;
  function setOpen(open){
    menu.classList.toggle('is-open',open);
    btn.setAttribute('aria-expanded',open?'true':'false');
    btn.textContent=open?'✕':'☰';
  }
  btn.addEventListener('click',function(e){e.stopPropagation();setOpen(!menu.classList.contains('is-open'));});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&menu.classList.contains('is-open')){setOpen(false);btn.focus();}});
  document.addEventListener('click',function(e){if(menu.classList.contains('is-open')&&!menu.contains(e.target)&&e.target!==btn){setOpen(false);}});
  menu.querySelectorAll('a').forEach(function(a){a.addEventListener('click',function(){setOpen(false);});});
  var hdr=document.querySelector('.g402-nav-header');
  if(hdr){var onScroll=function(){hdr.classList.toggle('is-scrolled',window.scrollY>12);};window.addEventListener('scroll',onScroll,{passive:true});onScroll();}
})();
</script>
        <?php
    }
}
