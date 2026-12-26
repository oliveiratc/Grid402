# Spec Delta

## MODIFIED Requirements

### Requirement: Página /pass 100% Bilíngue com Roteamento de Pagamento por Idioma e Retorno Stripe
A página `public_html/pass.php` MUST cobrir com `data-i18n` `#monthly-subscriptions`, `#stripe-usd-section` e todas as strings do painel Pix (`#mp-pix-live-text`, `#mp-pix-countdown`, `#btn-mp-verify-now` e `.pix-steps span`), priorizar PT-BR no SSR (`lang="pt-BR"`) e JS em `?method=pix|card` ou tier BRL (exceto `?lang=en`), priorizar Stripe USD + USDC em `EN` (RapidAPI secundário) e fazer polling progressivo (~60s) em `?stripe_session_id=`.

#### Scenario: Renderização bilíngue e seletores de pagamento em /pass
- **GIVEN** a renderização HTML de `public_html/pass.php`
- **WHEN** a página é carregada em `PT-BR` ou alternada para `EN`
- **THEN** `#monthly-subscriptions` e `#stripe-usd-section` MUST conter chaves `data-i18n` correspondentes no dicionário JS (`pt` e `en`) e o fluxo de retorno `?stripe_session_id=` MUST estar ligado a `/api/v1/pass/stripe-session-status`

#### Scenario: URLs Pix ou tiers BRL sem lang explícito renderizam integralmente em PT-BR
- **GIVEN** um visitante acessando `/pass?tier=micro&method=pix` ou `/pass?tier=starter` sem `?lang=en`
- **WHEN** o HTML SSR é entregue e o script de inicialização executa no navegador
- **THEN** o atributo `<html lang>` SSR MUST ser `pt-BR`
- **AND** `resolvedInitialLang` no `DOMContentLoaded` MUST resolver para `pt` mesmo que `currentLanguage` global tenha valor padrão `en` (exceto se `?lang=en` for passado explicitamente na URL)
- **AND** todos os rótulos do painel Pix e do modal clickwrap contextual MUST aparecer em Português do Brasil sem mistura com Inglês

#### Scenario: Alternância de idioma atualiza todas as strings dinâmicas e estáticas do painel Pix
- **GIVEN** a página `/pass` aberta com ou sem QR Code Pix ativo
- **WHEN** o usuário alterna o seletor de idioma entre `PT` e `EN`
- **THEN** `#mp-pix-live-text`, `#mp-pix-countdown`, `#btn-mp-verify-now` e os 3 rótulos de `.pix-steps span` MUST refletir imediatamente o idioma escolhido via chaves `data-i18n` sem caractere `&` literal nos textos descritivos

#### Scenario: Retorno Stripe executa polling progressivo de aproximadamente 60 segundos com feedback visual
- **GIVEN** um usuário retornando de pagamento para `/pass?stripe_session_id=cs_test_123`
- **WHEN** o status inicial da sessão retorna `pending` nas primeiras consultas e só é aprovado depois de 10 segundos (por exemplo, na 5ª ou 6ª tentativa)
- **THEN** `checkStripeSessionWithPolling()` MUST consultar `/api/v1/pass/stripe-session-status` seguindo a cadência `[2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000]` ms (~60s totais) exibindo progresso textual localizado (`attempt/total` e estado de espera)
- **AND** caso o token seja emitido durante a janela, MUST exibir o Session Pass imediatamente; caso todas as tentativas permaneçam `pending`, MUST manter visível o botão manual `Refresh Payment Status` / `Atualizar Status do Pagamento`
