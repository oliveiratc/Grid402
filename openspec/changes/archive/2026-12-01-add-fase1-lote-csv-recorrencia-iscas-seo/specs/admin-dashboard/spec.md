# Delta Spec: admin-dashboard

## ADDED Requirements

### Requirement: Visibilidade de Assinaturas Mensais e Recargas no Cockpit /admin
O endpoint autenticado `GET /admin?api=stats` e a interface do cockpit `/admin` (`public_html/admin.php`, `public_html/includes/admin_cockpit_view.php`, `public_html/metrics.php`) SHALL expor e renderizar um resumo sanitizado `subscriptions` contendo total de assinaturas por status (`active`, `paused`, `cancelled`, `pending`), MRR estimado em BRL, total de ciclos renovados e total de recargas (`topups`) aplicadas, sem expor `payer_email` completo nem tokens `pass_g402_...` integrais.

#### Scenario: GET /admin?api=stats retorna resumo sanitizado de assinaturas e recargas
- **GIVEN** operador autenticado no `/admin` e registros válidos em `mp_subscriptions.json` e `mp_orders.json`
- **WHEN** requisita `GET /admin?api=stats`
- **THEN** a resposta HTTP 200 inclui o bloco `subscriptions` com `active_count`, `mrr_brl`, `renewals_total` e `topups_total`
- **AND** nenhum `payer_email` em texto claro nem token `pass_g402_...` completo aparece no payload JSON
