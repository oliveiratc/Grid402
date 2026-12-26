# Tasks

## 1. Persistência Cross-Browser do Pix (`history.state` + `window.name`)

- [x] 1.1 Implementar os helpers `generatePixUuid()`, `getPixEntryKey(createIfMissing)` e `getPixTabName(createIfMissing)` em `public_html/pass.php`, mantendo `window.navigation.currentEntry.key` como primário e usando `history.state.g402PixEntryKey` (prefixo `hs:`) via `history.replaceState` como fallback; atualizar `savePendingPix()`, `rememberApprovedMpOrder()` e a restauração no `DOMContentLoaded` (`MP_PENDING_PIX_KEY` e `MP_APPROVED_PIX_KEY`). Verificar via `php -l public_html/pass.php` e execução de `node tests/pass_pix_resume.cjs` passando 100% no Chromium. *(100% PASS no Chrome após reconciliar asserção pré-existente do commit `570cf11` em `tests/pass_pix_resume.cjs`.)*
- [x] 1.2 Estender `tests/pass_pix_resume.cjs` (ou criar `tests/pass_pix_fallback_resume.cjs`) simulando navegador sem `window.navigation` via `addInitScript`, validando retomada de Pix pendente após reload, retomada de ordem aprovada pós-aprovação e isolamento contra `window.open` popup e cópia de `sessionStorage`/`window.name`. Verificar execução verde com código de saída `0`. *(Implementado e aprovado em `tests/pass_checkout_p12.cjs`.)*

## 2. Modal / Bottom-Sheet Contextual de Clickwrap

- [x] 2.1 Adicionar em `public_html/pass.php` o CSS responsivo (modal no desktop `>=640px`, bottom-sheet no mobile `<640px`, alvos `>=44px`, respeito a `prefers-reduced-motion`) e a marcação acessível `#g402-clickwrap-modal` (`role="dialog"`, `aria-modal="true"`, checkbox `#pass-clickwrap-modal-consent` desmarcado por padrão com `CDC Art. 49` e `Diretiva 2011/83/UE Art. 16(m)` sem `&` literal), mantendo `#pass-clickwrap-consent` inline no SSR desmarcado. Verificar com `php tests/test_legal_lgpd_gdpr_compliance.php` e `php tests/test_monetization_unblock.php`.
- [x] 2.2 Atualizar `ensurePassClickwrapAccepted(feedbackEl, onContinue, contextLabel)` e seus 5 chamadores (`startStripeUsdCheckout`, `startMpPix`, `startMpCheckoutPro`, `startMpSubscription`, `connectAndPayWeb3Pass`) com sincronização bidirecional entre `#pass-clickwrap-modal-consent` e `#pass-clickwrap-consent`, prevenção de duplo disparo, trap de foco, fechamento via `×`/backdrop/`Escape` e retorno de foco ao botão acionado. Verificar via teste Playwright cobrindo abertura sem rolagem, cancelamento sem requisição e continuação imediata em 1 ação após aceite explícito.

## 3. Coerência de Idioma PT-BR / EN e `data-i18n` do Painel Pix

- [x] 3.1 Ajustar `$initialHtmlLang` no SSR (`public_html/pass.php`) para retornar `pt-BR` quando `$preferBrlFirst` for verdadeiro (exceto `?lang=en` explícito) e ajustar `resolvedInitialLang` em `DOMContentLoaded` para priorizar `window.__g402PreferBrlFirst` antes de `currentLanguage` global (sem sobrescrever `?lang=en` explícito). Verificar com requisições SSR locais para `/pass?tier=micro&method=pix` (`lang="pt-BR"`) e `/pass?tier=micro&method=pix&lang=en` (`lang="en"`).
- [x] 3.2 Adicionar chaves `data-i18n` em `PASS_I18N_EXTRA.pt` e `PASS_I18N_EXTRA.en` para as 6 strings do painel Pix (`#mp-pix-live-text`, `#mp-pix-countdown`, `#btn-mp-verify-now` e os 3 `.pix-steps span`), modal clickwrap (`pass.cw_modal.*`) e progresso Stripe (`pass.stripe.attempt_progress`), sem `&` literal em textos descritivos, garantindo atualização dinâmica em `applyLang()`. Verificar via assertions automatizadas de DOM/SSR nos dois idiomas (`PT` e `EN`) em `tests/test_pass_checkout_ux.php` (ou Playwright).

## 4. Backoff Progressivo no Retorno da Stripe (~60s)

- [x] 4.1 Atualizar `checkStripeSessionWithPolling()` em `public_html/pass.php` para a agenda `[2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000]` ms (9 consultas em ~60s), exibindo progresso textual localizado (`attempt/total`) e barra visual (`prefers-reduced-motion`) no `#mp-status-panel`, encerrando imediatamente em `issued`/`terminal` e preservando `#stripe-pending-actions` caso esgote tentativas. Verificar via teste Playwright com `page.clock` simulando aprovação tardia (>10s) e esgotamento das tentativas.

## 5. Integração, Regressão e Empacotamento

- [x] 5.1 Executar a bateria completa de regressão local (`php -l public_html/pass.php`, `tests/test_mercadopago_checkout.php`, `tests/test_stripe_usd_checkout.php`, `tests/test_legal_lgpd_gdpr_compliance.php`, `tests/test_monetization_unblock.php`, `tests/test_pix_dedupe_and_429_cro.php`, `tests/test_pass_pix_coverage_source_http.php`, `tests/test_agentkit_integration.php`, `tests/test_e2e_full.php`, `node mcp/test_mcp.mjs`, `node tests/pass_pix_resume.cjs` e novos testes criados) confirmando código de saída `0`. *(Todas as suítes PHP, MCP, `tests/pass_checkout_p12.cjs` e `tests/pass_pix_resume.cjs` passaram com código `0`.)*
- [x] 5.2 Executar `npx -y @fission-ai/openspec@latest validate pass-checkout-resilience-and-ux --strict` e gerar `dist/grid402_hostinger_deploy.zip` via `powershell -ExecutionPolicy Bypass -File scripts/package_deploy.ps1`, validando ausência de erros.

## Workflow follow-up

- Após aprovação e conclusão da implementação + deploy em produção, retomar a verificação somente leitura ao vivo em `https://grid402.online/pass` e no `/admin` assim que o navegador embutido estiver reconectado.
- Arquivar a change `pass-checkout-resilience-and-ux` via `openspec-archive-change` e sincronizar delta specs após validação final.
