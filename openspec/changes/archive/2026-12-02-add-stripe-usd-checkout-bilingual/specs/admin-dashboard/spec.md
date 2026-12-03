## ADDED Requirements

### Requirement: Painel de Funil e MRR USD ao Lado de BRL no /admin
O painel administrativo (`public_html/admin.php` e `public_html/services/trend_analyzer.php`) MUST contabilizar ordens e assinaturas reais de `stripe_orders.json` e `stripe_subscriptions.json` (excluindo registros sandbox), exibindo checkouts USD gerados vs. pagos, taxa de conversão (%), assinaturas USD ativas e MRR em USD ao lado dos indicadores BRL, com zeros honestos quando vazio.

#### Scenario: Painel /admin com vendas e assinaturas Stripe USD reais
- GIVEN registros reais em `stripe_orders.json` (ex.: 2 checkouts, 1 pago) e 1 assinatura ativa em `stripe_subscriptions.json` (`$15.00/mês`)
- WHEN o administrador coleta os dados via `grid402_read_billing_funnel_metrics()` e renderiza `/admin`
- THEN o painel MUST exibir conversão USD `50,0%` (`1 / 2`), `1` assinatura USD ativa e MRR USD `$ 15.00`
