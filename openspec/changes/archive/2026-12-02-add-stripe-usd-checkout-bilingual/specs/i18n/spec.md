## ADDED Requirements

### Requirement: Página /pass 100% Bilíngue com Roteamento de Pagamento por Idioma e Retorno Stripe
A página `public_html/pass.php` MUST possuir cobertura `data-i18n` em `#monthly-subscriptions` e nos blocos de checkout Stripe USD, priorizando Mercado Pago (Pix/BRL) + USDC em `PT-BR` e Stripe Cartão USD (`$5` / `$15/mo` / `$49/mo`) + USDC em `EN` (com RapidAPI apenas como link secundário), além de consultar `GET /api/v1/pass/stripe-session-status` quando `?stripe_session_id=` estiver presente na URL para exibir o token gerado.

#### Scenario: Renderização bilíngue e seletores de pagamento em /pass
- GIVEN a renderização HTML de `public_html/pass.php`
- WHEN a página é carregada em `PT-BR` ou alternada para `EN`
- THEN `#monthly-subscriptions` e `#stripe-usd-section` MUST conter chaves `data-i18n` correspondentes no dicionário JS (`pt` e `en`) e o fluxo de retorno `?stripe_session_id=` MUST estar ligado a `/api/v1/pass/stripe-session-status`
