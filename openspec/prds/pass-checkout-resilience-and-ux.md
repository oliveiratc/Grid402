# PRD — Resiliência, Idioma e Conversão do Checkout `/pass` (P1.2)

**Data:** 26/12/2026  
**Change OpenSpec:** `pass-checkout-resilience-and-ux`  
**Skills aplicadas:** `form-cro`, `popup-cro`, `ux-feedback`, `i18n-localization`, `gdpr-data-handling`, `grid402`, `openspec-propose`

---

## 1. Contexto e Problema

A auditoria técnica de código em `public_html/pass.php` (junto a `tests/pass_pix_resume.cjs` e `tests/test_legal_lgpd_gdpr_compliance.php`) identificou **4 fricções concretas** que derrubam a conversão e a confiabilidade do checkout (`39` pedidos Pix BRL com apenas `1` aprovado — `2,6%` — e `6` checkouts Stripe USD com `0` aprovados no acumulado até 25/12/2026):

1. **Bug mobile/cross-browser (`savePendingPix` e `rememberApprovedMpOrder`):** ambos exigem `window.navigation?.currentEntry?.key`, API ausente no Safari/iOS, Firefox e navegadores in-app (WhatsApp/Instagram/LinkedIn). Nesses navegadores, `sessionStorage` é imediatamente apagado e um reload ou volta do app do banco perde o QR Code, o countdown e o polling.
2. **Fricção alta no clickwrap obrigatório (`#pass-clickwrap-consent`):** o checkbox legal fica isolado no topo acima de todos os 11+ botões de pagamento. Ao clicar em pagar sem marcá-lo, a página bloqueia o primeiro clique e rola para longe do plano escolhido. **Restrição legal inegociável:** o checkbox precisa permanecer **desmarcado por padrão** (`CDC Art. 49` / `Diretiva 2011/83/UE Art. 16(m)`, validado por `test_legal_lgpd_gdpr_compliance.php` e `test_monetization_unblock.php`).
3. **Mistura de idiomas PT-BR/EN em links Pix/BRL:** `/pass?tier=micro&method=pix` (sem `&lang=pt`) renderiza SSR com `<html lang="en">`, deixa `currentLanguage` (`en`) sobrescrever `window.__g402PreferBrlFirst` em `DOMContentLoaded` e mistura 6 strings PT-BR hardcoded no painel Pix (`#mp-pix-live-text`, `#mp-pix-countdown`, `#btn-mp-verify-now` e os 3 passos `.pix-steps span`) com rótulos em inglês.
4. **Polling curto no retorno da Stripe (`?stripe_session_id=...`):** `checkStripeSessionWithPolling()` faz apenas `5 × 2s = 10s` antes de encerrar como "ainda processando", insuficientes quando webhooks ou confirmações de cartão/3DS demoram mais alguns segundos.

> **Limitação conhecida:** a inspeção visual ao vivo em `https://grid402.online/pass` e a quebra agregada dos pedidos no `/admin` ainda estão pendentes de reconexão do navegador embutido no IDE. Este PRD trata exclusivamente dos 4 achados confirmados no código e nos testes locais.

---

## 2. Diagnóstico `form-cro` (Audit Baseline)

- **Form Health & Friction Index (auditoria estática):** **61 / 100 — *Conversion-Limited***.
- **Foco da melhoria:** elevar Recuperação & Erros (`6→13/15`), Carga Cognitiva (`10→17/20`), Confiança/Fricção (`5→9/10`) e Mobile (`2→4/5`) sem redesenhar a estrutura de cards nesta fase.

---

## 3. Objetivos e Métricas de Sucesso

1. **Retomada Pix cross-browser (0 perda em reload):** usuários em Safari/iOS, Firefox e navegadores in-app mantêm QR Code, countdown, polling e recuperação pós-aprovação após recarregar ou alternar para o app do banco, **sem** permitir vazamento para popups/abas copiadas (`pass_pix_resume.cjs` 100% verde).
2. **Aceite legal sem perda de contexto:** clicar em qualquer botão de pagamento (Pix, Checkout Pro, Assinatura MP, Stripe USD ou Web3) com consentimento desmarcado abre um **modal / bottom-sheet contextual** sobre o plano escolhido, permite marcar o aceite explícito e prosseguir em seguida sem rolar a página, mantendo `#pass-clickwrap-consent` desmarcado no SSR.
3. **100% de coerência linguística em `/pass`:** URLs com `?method=pix|card` ou tier BRL (sem `?lang=en` explícito) abrem em PT-BR no SSR e no JS; e as 6 strings do painel Pix passam a responder via `data-i18n` nos dois idiomas (`PT-BR` e `EN`), sem `&` literal em textos descritivos.
4. **Menos falsos "ainda processando" na Stripe:** polling progressivo totalizando `~60s` (`2s, 2s, 3s, 5s, 8s, 10s, 15s, 15s`) com feedback de etapa/tentativa (`ux-feedback`) e botão manual preservado.

---

## 4. Decisões Confirmadas (Grill-me)

| Decisão | Escolha Aprovada |
|---|---|
| Achado #2 (Clickwrap) | **Modal / bottom-sheet contextual** ao clicar em Pagar: resumo do plano + checkbox desmarcado (`CDC Art. 49` / `UE Art. 16(m)`) + botão `"Concordar e continuar"` / `"Agree & continue"`, sem rolar a página |
| Achado #1 (Fallback Pix) | **`history.state` (UUID via `history.replaceState`) + `tabName` em `window.name`**, mantendo `window.navigation.currentEntry.key` como primário no Chromium/Edge |
| Achado #3 (Idioma Pix/BRL) | **Priorizar PT-BR no SSR (`lang="pt-BR"`), no `applyLang()` e em 100% do painel Pix** quando `?method=pix|card` ou tier BRL (exceto `?lang=en` explícito), traduzindo as 6 strings PT-BR hardcoded para `data-i18n` |
| Achado #4 (Polling Stripe + Escopo) | **Backoff progressivo (~60s: `2s/2s/3s/5s/8s/10s/15s/15s`)** com feedback visual e botão manual; **escopo estrito nos Achados 1–4** (sem reorganização em abas nesta change) |

---

## 5. Escopo

### Dentro do escopo
- `public_html/pass.php`:
  - Helpers `getCurrentPixEntryKey(createIfMissing)` e `readPixEntryKey()` suportando `window.navigation.currentEntry.key` (primário, prefixo/valor original inalterado) e fallback `history.state.g402PixEntryKey` (com prefixo `'hs:'`) em `savePendingPix()`, `rememberApprovedMpOrder()` e restauração no `DOMContentLoaded`.
  - Modal / bottom-sheet acessível (`role="dialog"`, `aria-modal="true"`, trap de foco, `ESC`, clique no backdrop, `×` grande no mobile, desmarcado por padrão) acionado por todos os pontos que hoje chamam `ensurePassClickwrapAccepted(...)`, mantendo `#pass-clickwrap-consent` inline desmarcado no SSR (compatibilidade com `test_legal_lgpd_gdpr_compliance.php`, `test_monetization_unblock.php` e `pass_pix_resume.cjs`).
  - Precedência de idioma consistente no SSR (`$initialHtmlLang`) e no JS (`resolvedInitialLang` em `DOMContentLoaded`), além de chaves `data-i18n` em `PASS_I18N_EXTRA.pt` e `PASS_I18N_EXTRA.en` para as 6 strings do painel Pix (`#mp-pix-live-text`, `#mp-pix-countdown`, `#btn-mp-verify-now` e `.pix-steps span`) e atualização dinâmica no `applyLang()`.
  - `checkStripeSessionWithPolling()` com backoff progressivo `[2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000]` (~60s), barra/indicador de progresso textual `ux-feedback` localizado (PT/EN) e encerramento limpo ao aprovar/cancelar/expirar ou esgotar tentativas (preservando botão `Refresh Payment Status`).
- Testes automatizados locais cobrindo:
  - Fallback `history.state` (simulando ausência de `window.navigation`) e isolamento entre abas/popups em Playwright (`tests/pass_pix_resume.cjs` ou extensão dedicada).
  - Asserts de SSR `lang="pt-BR"`, `data-i18n` do painel Pix, modal clickwrap desmarcado e backoff Stripe.
  - Reexecução de toda a suíte de pagamentos, compliance legal, E2E e MCP.
- Reempacotamento via `scripts/package_deploy.ps1`.

### Fora do escopo
- Redesign estrutural ou reorganização de `/pass` em abas USD/BRL/Web3.
- Alterações em backend de pagamento (`mercadopago.php`, `stripe.php`), preços, rate limits ou contratos JSON.
- Alterações em `tests/test_legal_lgpd_gdpr_compliance.php` para flexibilizar consentimento.
- Criação de cobranças Pix/Stripe reais em produção.

---

## 6. Riscos e Mitigações

- **Compatibilidade com `tests/pass_pix_resume.cjs`:** manter `window.navigation.currentEntry.key` **exatamente** como chave primária (sem prefixo novo) quando a API existe garante zero regressão nos asserts `tabName && entryKey` e nos testes de isolamento clonado.
- **Conformidade legal (LGPD/GDPR/CDC Art. 49/UE Art. 16(m)):** tanto `#pass-clickwrap-consent` quanto `#pass-clickwrap-modal-consent` nascem **sempre desmarcados** no HTML e toda vez que o modal abre antes do aceite. `grid402_render_clickwrap_consent()` mantém a assinatura e os textos exigidos.
- **Duplo disparo no modal clickwrap:** o botão `"Concordar e continuar"` fecha o modal e executa a ação pendente exatamente uma vez (com guarda booleana em execução).
- **Respeito a `prefers-reduced-motion`:** qualquer animação de barra/entrada do modal/bottom-sheet respeita `@media (prefers-reduced-motion: reduce)`.
