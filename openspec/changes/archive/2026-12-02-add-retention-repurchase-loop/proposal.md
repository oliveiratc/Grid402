# Adicionar Loop de Retenção, Recompra e Visibilidade de Funil (M2M + Humano)

## Por quê
Conforme alinhado no PRD [`openspec/prds/retencao-recompra-m2m-e-humano.md`](../../prds/retencao-recompra-m2m-e-humano.md), o Grid402 perde receita recorrente e retenção em quatro pontos críticos:
1. Agentes autônomos usando Session Pass quebram abruptamente com `HTTP 402` sem aviso prévio de saldo baixo.
2. Agentes usando x402 avulso pagam ~33% de fee de liquidação PayAI sem receber dica programática para migrar para Session Pass USDC (0% fee, <15ms) ou `POST /api/v1/batch`.
3. Compradores Pix e assinantes Mercado Pago não recebem o token `pass_g402_...` por e-mail após a aprovação (template existente está órfão).
4. `/dossie-kyb` e `/lote-cnpj` não possuem CTA de upgrade para assinatura mensal, e `/admin` não exibe o funil real de checkout Pix nem MRR de assinaturas ativas.

## O que muda
- **Headers M2M de saldo baixo e economia x402:** `/api/v1/*` passa a emitir `X-Pass-Remaining` em chamadas com Session Pass, `X-Pass-Low-Balance: true`, `X-Pass-Total` e `X-Pass-Topup-Url` quando saldo `< 15%` ou `<= 5` créditos, e `X-Grid402-Savings-Hint` + `X-Pass-Emit-Url` em chamadas avulsas x402 `HTTP 200` (sem alterar o payload JSON).
- **Aviso de saldo baixo no MCP:** `public_html/mcp.php` e `mcp/tools.mjs` anexam aviso legível de recarga quando detectam `X-Pass-Low-Balance: true`.
- **E-mail transacional via Resend API:** novo módulo `public_html/services/mailer.php` (PHP cURL puro, timeout 5s, fail-safe e Zero-PII) disparado de forma idempotente na aprovação de Pix (`mercadopago.php`) e Assinatura (`mp_subscriptions.php`).
- **CTAs de assinatura mensal nos funis B2B:** banner contextual de `Pro Mensal R$ 29/mês` e `Fleet Mensal R$ 99/mês` em `public_html/dossie_kyb.php` e `public_html/lote_cnpj.php`.
- **Painel real de funil Pix e MRR no `/admin`:** nova seção em `public_html/admin.php` alimentada por `mp_orders.json`, `mp_subscriptions.json` e `metrics.json` (sem sandbox e sem valores hardcoded).

## Impacto
- **Specs afetadas:** `x402-payment-oracle`, `mcp-server`, `mercadopago-checkout`, `human-revenue-funnel`, `admin-dashboard`.
- **Código afetado:** `public_html/index.php`, `public_html/mcp.php`, `mcp/tools.mjs`, `public_html/services/mailer.php` (novo), `public_html/services/mercadopago.php`, `public_html/services/mp_subscriptions.php`, `public_html/dossie_kyb.php`, `public_html/lote_cnpj.php`, `public_html/admin.php`, `.env.example`, `.github/workflows/ci.yml`, `tests/test_retention_repurchase_loop.php` (novo).
- **Fora de escopo:** Checkout Stripe/USD, Solana x402, planos `business_monthly`/anuais, paridade de SDKs e migração para SQLite.
