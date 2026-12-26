# Design

## Context

Veja `proposal.md` para motivação e escopo. Toda a superfície afetada vive em `public_html/pass.php` (2.613 linhas), sem alterações em endpoints PHP de pagamento (`mercadopago.php`, `stripe.php`), em `includes/legal_footer.php` ou em contratos JSON. As suítes existentes impõem três invariantes que moldam diretamente o desenho:

1. `tests/pass_pix_resume.cjs` exige `tabName` em `window.name` e `entryKey` nativo de `window.navigation.currentEntry.key` no Chromium, além de isolamento contra popups e cópia de `sessionStorage`/`window.name`.
2. `tests/test_legal_lgpd_gdpr_compliance.php` e `tests/test_monetization_unblock.php` exigem `id="pass-clickwrap-consent"` presente e desmarcado no SSR com menção a `CDC Art. 49` e `Diretiva 2011/83/UE Art. 16(m)`.
3. A spec `i18n` (`REQ-I18N-003`) proíbe caractere `&` literal em textos descritivos traduzidos.

## Goals / Non-Goals

**Goals:**
- Retomada segura do Pix pendente e aprovado tanto com Navigation API quanto sem ela (Safari/iOS, Firefox, webviews in-app).
- Fluxo de aceite legal contextual sem rolagem forçada para o topo e com 1 ação de confirmação sobre o plano escolhido.
- Coerência integral de idioma PT-BR/EN em links Pix/BRL, painel Pix e modal clickwrap.
- Reduzir falsos estados de espera no retorno da Stripe com backoff progressivo (~60s) e feedback visual claro.

**Non-Goals:**
- Alterar layout de planos, preços, abas de navegação ou endpoints de backend.
- Persistir Pix em `localStorage` ou em cookie (manter escopo estrito em `sessionStorage` por aba/histórico).
- Pré-marcar qualquer checkbox de consentimento legal.

## Decisions

### 1. Chave de Entrada de Histórico Cross-Browser (`nav` primário + `hs:` fallback)
- Criar dois helpers mínimos em `public_html/pass.php`:
  - `getPixEntryKey(createIfMissing = false)`:
    1. Se `window.navigation?.currentEntry?.key` existir, retorna exatamente essa string (inalterada — preserva 100% da compatibilidade com `tests/pass_pix_resume.cjs`).
    2. Caso contrário, lê `history.state?.g402PixEntryKey` (se começar com `'hs:'`, retorna).
    3. Se `createIfMissing` for `true`, gera UUID via `crypto.randomUUID()` (com fallback `crypto.getRandomValues` para webviews antigas sem `randomUUID`), grava `{ ...(history.state && typeof history.state === 'object' ? history.state : {}), g402PixEntryKey: 'hs:' + uuid }` via `history.replaceState(...)` e retorna.
  - `getPixTabName(createIfMissing = false)`: mantém a regra atual (`!window.name && crypto...` → `'g402-pix-' + uuid` em `window.name`).
- Aplicar os dois helpers em `savePendingPix()`, `rememberApprovedMpOrder()` e restauração no `DOMContentLoaded` (tanto para `MP_PENDING_PIX_KEY` quanto `MP_APPROVED_PIX_KEY`).
- **Por que `history.state` em vez de apenas `window.name`?** Popups (`window.open`), abas duplicadas e cópia de `window.name` recebem `history.state === null` no Safari/Firefox, evitando restauração cruzada de pedidos alheios, enquanto reloads e navegação voltar/avançar na mesma aba preservam `history.state`.

### 2. Modal / Bottom-Sheet Contextual de Clickwrap
- Manter `#pass-clickwrap-consent` inline renderizado por `grid402_render_clickwrap_consent('pass-clickwrap-consent')` no SSR (desmarcado por padrão, compatível com `test_monetization_unblock.php` e `pass_pix_resume.cjs`).
- Adicionar um `<div id="g402-clickwrap-modal" role="dialog" aria-modal="true" aria-labelledby="g402-cw-modal-title" hidden>` estilizado como modal centralizado no desktop (`>=640px`) e bottom-sheet no mobile (`<640px`), respeitando `prefers-reduced-motion`.
- Conteúdo único e focado (`popup-cro`):
  - Resumo curto do plano/ação acionada (ex.: `Starter Pass — Pix (R$ 12,00)` ou `Starter USD — $5`).
  - Checkbox `#pass-clickwrap-modal-consent` **sempre desmarcado** ao abrir, com texto legal localizado PT/EN (`CDC Art. 49` / `Diretiva 2011/83/UE Art. 16(m)` e links para `/terms`, `/privacy`, `/cookies` sem `&` literal).
  - CTA primário `"Concordar e continuar"` / `"Agree and continue"` (habilitado apenas quando o checkbox estiver marcado; se clicado antes, exibe alerta inline sem fechar) + botão `"Cancelar"` / `"Cancel"` + botão `×` (`>=44×44px`).
- Comportamento:
  - Alterar `ensurePassClickwrapAccepted(feedbackEl, onContinue, contextLabel)`: se `#pass-clickwrap-consent` já estiver marcado, retorna `true` e segue normalmente; se desmarcado e houver `onContinue`, armazena o callback + elemento de origem, abre o modal e retorna `false` **sem rolar a página**.
  - Ao confirmar no modal, marca `#pass-clickwrap-consent = true`, dispara `syncPassClickwrapUi(false)`, fecha o modal, limpa o callback pendente (evitando duplo disparo) e invoca `onContinue()` imediatamente.
  - Fechar via `×`, backdrop ou `Escape` limpa o callback sem disparar cobrança e devolve o foco ao botão clicado.
  - Trap de foco simples (`Tab` / `Shift+Tab`) dentro do diálogo enquanto aberto.
- **Alternativa descartada:** mover o nó `#pass-clickwrap-consent` fisicamente para dentro do modal (quebraria testes ou confusão visual para quem prefere marcar inline) ou duplicar checkboxes em todos os 11 cards (aumenta ruído visual e risco de dessincronização).

### 3. Precedência de Idioma e Cobertura `data-i18n` do Painel Pix
- **SSR (`pass.php:44`):**
  ```php
  $initialHtmlLang = (
      $reqLangParam === 'pt'
      || $reqLangParam === 'pt-br'
      || $preferBrlFirst
  ) ? 'pt-BR' : 'en';
  ```
  *(Nota: `$preferBrlFirst` já é `false` quando `$isUsdExplicit` — ou seja, `?lang=en` ou tiers USD sempre vencem.)*
- **JS (`pass.php:2570-2575`):**
  ```js
  const resolvedInitialLang = (qLang === 'pt' || qLang === 'pt-br')
      ? 'pt'
      : ((qLang === 'en' || qLang === 'en-us')
          ? 'en'
          : (window.__g402PreferBrlFirst
              ? 'pt'
              : (window.__g402ForceUsdFirst
                  ? 'en'
                  : (typeof currentLanguage !== 'undefined' ? currentLanguage : 'en'))));
  ```
  Assim `?tier=micro&method=pix` (sem `?lang=`) resolve `pt` mesmo se `localStorage`/`currentLanguage` estiver em `en`, enquanto `?lang=en` explícito sempre vence.
- **Strings do painel Pix:** adicionar chaves em `PASS_I18N_EXTRA.pt` e `PASS_I18N_EXTRA.en` (`pass.pix.live_text`, `pass.pix.countdown_initial`, `pass.pix.verify_now_btn`, `pass.pix.step1`, `pass.pix.step2`, `pass.pix.step3`) e também para o modal clickwrap (`pass.cw_modal.*`) e progresso Stripe (`pass.stripe.attempt_progress`), sem usar `&` literal. No `applyLang()`, atualizar também `#mp-pix-live-text` e `#mp-pix-countdown` (quando não houver timer ou preservando `mm:ss` atual).

### 4. Backoff Progressivo no Retorno da Stripe (~60s)
- Substituir o loop fixo `5 × 2000ms` em `checkStripeSessionWithPolling()` pela agenda `const delays = [2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000];` (8 intervalos / até 9 consultas ou 8 tentativas — usar `delays.length` = **8 tentativas** com espera após cada falha intermediária, somando **60s** de espera se considerarmos 1ª imediata + delays `[2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000]` → 9 consultas em ~60s!).
- Em cada tentativa, atualizar feedback visual no `#mp-status-panel` com contador `attempt/total` localizado e barra de progresso CSS simples (`ux-feedback`, respeitando `prefers-reduced-motion`).
- Em caso de `issued` ou `terminal`, ocultar a barra de progresso imediatamente e encerrar o loop. Caso todas as tentativas terminem `pending`, manter `#stripe-pending-actions` visível com o botão manual `Refresh Payment Status` / `Atualizar Status do Pagamento`.

## Risks / Trade-offs

- **[Webview antiga sem `crypto.randomUUID`]** → Fallback seguro com `crypto.getRandomValues(new Uint8Array(16))` em `getPixEntryKey`/`getPixTabName` (sem `Math.random`).
- **[`history.replaceState` lançar exceção em modo restrito]** → Bloco `try/catch` seguro mantendo limpeza de `sessionStorage` para nunca persistir pedido sem vínculo verificável.
- **[Duplo clique ou reabertura rápida do modal clickwrap]** → Limpar `pendingClickwrapAction` antes de invocar o callback e ignorar reentrada enquanto já estiver executando.
- **[Tempo de teste unitário/Playwright com polling de 60s]** → Permitir sobrescrita opcional de delays apenas via `window.__g402StripePollDelays` (ou mock de timers no Playwright) — melhor ainda: usar `page.clock` no Playwright sem adicionar hooks de debug em produção!

## Migration Plan

Mudança 100% client-side/SSR compatível em `public_html/pass.php`, sem migração de dados em `private_data/`. Deploy via commit em `main` → CI → branch `deploy` → pull na Hostinger e reempacotamento via `scripts/package_deploy.ps1`. Rollback trivial revertendo o commit.
