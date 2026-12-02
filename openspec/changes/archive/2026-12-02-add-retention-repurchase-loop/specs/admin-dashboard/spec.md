## ADDED Requirements

### Requirement: Painel Real de Funil de Checkout BRL, MRR e Canais no /admin
O painel administrativo (`public_html/admin.php`) MUST exibir uma seção dedicada ao funil real de checkout e receita recorrente alimentada por `mp_orders.json`, `mp_subscriptions.json` e `metrics.json` (excluindo registros sandbox), apresentando Pix gerados, pagos, taxa de conversão (%), assinaturas ativas, MRR em BRL e divisão x402 vs. Session Pass.

#### Scenario: Painel /admin com ordens e assinaturas reais
- GIVEN registros reais em `mp_orders.json` (ex.: 4 ordens, 2 aprovadas) e 1 assinatura ativa em `mp_subscriptions.json` (R$ 29,00)
- WHEN o administrador carrega `/admin`
- THEN o painel MUST exibir taxa de conversão `50,0%` (2/4), `1` assinatura ativa e MRR `R$ 29,00`

#### Scenario: Painel /admin sem dados de pagamento (estado vazio)
- GIVEN ausência de ordens reais em `mp_orders.json` e `mp_subscriptions.json`
- WHEN o administrador carrega `/admin`
- THEN o painel MUST exibir zeros honestos (`0`, `0,0%`, `R$ 0,00`) sem números fictícios
