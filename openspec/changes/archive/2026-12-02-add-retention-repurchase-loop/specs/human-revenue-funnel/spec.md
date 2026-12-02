## ADDED Requirements

### Requirement: CTA de Assinatura Mensal nos Funis Web B2B
As páginas `public_html/dossie_kyb.php` e `public_html/lote_cnpj.php` MUST exibir um bloco contextual destacando os planos de assinatura mensal (`Pro Mensal R$ 29/mês` e `Fleet Mensal R$ 99/mês`) com link direto para `/pass#monthly-subscriptions`.

#### Scenario: Visitante acessa /dossie-kyb ou /lote-cnpj
- GIVEN um usuário acessando `/dossie-kyb` ou `/lote-cnpj`
- WHEN a página é renderizada
- THEN o HTML MUST conter o CTA de assinatura mensal com menção a `R$ 29` / `R$ 99` e link apontando para `/pass#monthly-subscriptions`
