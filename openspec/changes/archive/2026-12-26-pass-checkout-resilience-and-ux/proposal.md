# Proposal

## Why

A auditoria de código do checkout `/pass` (`public_html/pass.php`) identificou quatro falhas concretas que prejudicam a conversão e a resiliência dos pagamentos (com `39` pedidos Pix BRL e apenas `1` aprovado — `2,6%` — e `6` checkouts Stripe USD com `0` aprovados no acumulado): perda do QR Code Pix em recarregamentos no Safari/iOS, Firefox e navegadores in-app por dependência exclusiva de `window.navigation`; bloqueio e rolagem forçada para o topo devido ao checkbox clickwrap isolado; mistura de textos PT-BR e EN em links Pix/BRL sem `&lang=pt`; e polling curto demais (`5 × 2s = 10s`) no retorno da Stripe. Corrigir esses quatro pontos agora reduz a fricção crítica de compra sem alterar preços, contratos de backend ou requisitos legais.

## What Changes

- Adicionar fallback cross-browser em `savePendingPix()`, `rememberApprovedMpOrder()` e restauração no `DOMContentLoaded` usando `history.state` (UUID persistido via `history.replaceState`) combinado com `tabName` em `window.name`, mantendo `window.navigation.currentEntry.key` como mecanismo primário no Chromium/Edge para isolamento estrito entre abas/popups.
- Substituir o bloqueio com rolagem para o topo em `ensurePassClickwrapAccepted()` por um modal/bottom-sheet contextual acessível junto à ação do usuário (com resumo do plano selecionado, checkbox legal **desmarcado por padrão** cobrindo CDC Art. 49 / Diretiva 2011/83/UE Art. 16(m) e botão `"Concordar e continuar"` / `"Agree & continue"` que executa o checkout pendente em seguida), mantendo `#pass-clickwrap-consent` inline no SSR desmarcado por padrão.
- Corrigir a precedência de idioma em `/pass` no SSR (`<html lang="pt-BR">`) e no JS (`resolvedInitialLang` / `applyLang()`) para priorizar PT-BR em `?method=pix|card` ou tiers BRL (exceto quando `?lang=en` for explícito) e migrar as 6 strings PT-BR hardcoded do painel Pix para `data-i18n` em `PT-BR` e `EN`.
- Ampliar `checkStripeSessionWithPolling()` de `5 × 2s` (`10s`) para backoff progressivo de aproximadamente `60s` (`2s, 2s, 3s, 5s, 8s, 10s, 15s, 15s`) com feedback textual de progresso localizado e preservação do botão manual `Refresh Payment Status` / `Atualizar Status do Pagamento`.
- Estender a cobertura automatizada local (Playwright `history.state` sem `window.navigation`, assertions SSR/i18n/clickwrap/backoff Stripe) e reempacotar o zip de deploy.

## Capabilities

### New Capabilities

*(Nenhuma nova capability criada — todas as mudanças evoluem capabilities existentes.)*

### Modified Capabilities

- `mercadopago-checkout`: adiciona requisito de persistência e retomada cross-browser do Pix pendente/aprovado (fallback `history.state` + `window.name`) e atualiza o requisito de aceite clickwrap para suportar modal/bottom-sheet contextual desmarcado por padrão sem rolagem forçada.
- `i18n`: atualiza o requisito `Página /pass 100% Bilíngue com Roteamento de Pagamento por Idioma e Retorno Stripe` para garantir precedência PT-BR em URLs Pix/BRL sem `?lang=en`, eliminar as 6 strings hardcoded do painel Pix via `data-i18n` e especificar o polling progressivo (~60s) com feedback localizado no retorno da Stripe.

## Impact

- **Código afetado:** `public_html/pass.php` (apenas UI, JS de estado/i18n/polling e atributos SSR `<html lang>` + `data-i18n`).
- **Testes afetados/adicionados:** `tests/pass_pix_resume.cjs` (manter regressão Chromium + validar cenário sem `window.navigation`) e suíte de assertions PHP/HTTP para `/pass` (`tests/test_pass_checkout_ux.php` ou extensão de teste existente), além da reexecução de `test_mercadopago_checkout.php`, `test_stripe_usd_checkout.php`, `test_legal_lgpd_gdpr_compliance.php`, `test_monetization_unblock.php`, `test_pix_dedupe_and_429_cro.php` e `test_pass_pix_coverage_source_http.php`.
- **Backend / APIs / Segurança:** nenhuma alteração em `mercadopago.php`, `stripe.php`, `legal_footer.php`, preços, rate limits ou contratos JSON; sem impacto em PII ou segredos `.env`.
- **Deploy:** reempacotar `dist/grid402_hostinger_deploy.zip` via `scripts/package_deploy.ps1` após aprovação e implementação.
