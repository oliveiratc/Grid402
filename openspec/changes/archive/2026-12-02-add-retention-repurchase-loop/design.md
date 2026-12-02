# Design Técnico: Loop de Retenção, Recompra e Visibilidade de Funil

## 1. Arquitetura Geral
Mantém a arquitetura Zero-DB em PHP 8.1+ (sem dependências Composer) e MCP Node.js, adicionando um único módulo novo (`public_html/services/mailer.php`) e estendendo os fluxos existentes sem quebrar contratos JSON.

## 2. Contratos de Headers M2M (`public_html/index.php`)
- **Função auxiliar:** `grid402_emit_retention_headers(array $authContext): void` chamada imediatamente antes de enviar a resposta `HTTP 200` de endpoints pagos.
- **Session Pass (`mode === 'session_pass'`):**
  - Sempre envia `X-Pass-Remaining: <int>` (saldo após o débito da chamada atual).
  - Calcula `ratio = credits_total > 0 ? (credits_remaining / credits_total) : 0`.
  - Quando `credits_total > 0` e (`ratio < 0.15` ou `credits_remaining <= 5`):
    - `X-Pass-Low-Balance: true`
    - `X-Pass-Total: <int>`
    - `X-Pass-Topup-Url: https://grid402.online/pass`
- **x402 Avulso (`mode === 'x402'` ou `'onchain_tx'`, excluindo `sandbox` e `session_pass`):**
  - `X-Grid402-Savings-Hint: Use Session Pass USDC (0% facilitator fee, <15ms) or POST /api/v1/batch`
  - `X-Pass-Emit-Url: https://grid402.online/pass`
- **Trade-off:** enviar sinais via HTTP headers preserva 100% de compatibilidade com agentes que validam schema JSON estrito (Zod/Pydantic).

## 3. Aviso de Saldo Baixo no MCP (`mcp/tools.mjs` e `public_html/mcp.php`)
- **`mcp/tools.mjs`:** ao receber resposta HTTP da API, lê `res.headers.get('x-pass-low-balance')`, `x-pass-remaining` e `x-pass-topup-url`. Se `x-pass-low-balance === 'true'`, anexa um segundo item de conteúdo textual (ou rodapé claro no texto MCP) com os créditos restantes e a URL de recarga, mantendo o JSON original intacto.
- **`public_html/mcp.php`:** quando executa chamada autenticada com Session Pass e detecta saldo baixo pós-débito (`credits_remaining / credits_total < 0.15` ou `<= 5`), inclui aviso textual complementar na resposta `tools/call` sem remover o payload original.

## 4. Serviço de E-mail Transacional (`public_html/services/mailer.php`)
- **Configuração via `.env`:**
  - `GRID402_RESEND_API_KEY`: chave da API Resend (`re_...`). Se vazia, retorna `['status' => 'skipped_unconfigured', 'sent' => false]` sem erro.
  - `GRID402_MAIL_FROM`: remetente padrão `Grid402 <noreply@grid402.online>`.
  - `GRID402_RESEND_ENDPOINT`: padrão `https://api.resend.com/emails` (permite override ou injeção de transport em testes).
- **Resolução do template:** tenta ler `public_html/templates/email_session_pass.html` (para garantir disponibilidade no deploy de `public_html/` na Hostinger), depois `docs/templates/email_session_pass.html`, e por fim usa fallback HTML embutido seguro.
- **Placeholders interpolados com `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`:**
  - `{{customer_name}}`, `{{amount_display}}`, `{{pass_token}}`, `{{credits_total}}`, `{{tier}}`, `{{expires_at}}`.
- **Idempotência e Zero-PII:**
  - Em `mercadopago.php` (`grid402_mp_finalize_approved_order`): antes de enviar, checa `($order['email_status'] ?? '') === 'sent'`. Após tentativa, persiste `email_status` (`sent` | `failed` | `skipped_unconfigured` | `skipped_no_email`) e `email_sent_at` (ISO-8601) na ordem, **sem gravar o e-mail em texto claro em logs**.
  - Em `mp_subscriptions.php`: persiste `last_email_status` e `last_email_cycle` (ou `email_status` no registro do ciclo/assinatura) para garantir no máximo 1 envio por ativação/ciclo de renovação.
- **Resiliência:** timeout `CURLOPT_CONNECTTIMEOUT = 3`, `CURLOPT_TIMEOUT = 5`. Qualquer exceção/falha HTTP é capturada e devolve `status = 'failed'`, nunca interrompendo o `HTTP 200` do webhook.

## 5. CTAs de Assinatura Mensal (`dossie_kyb.php` e `lote_cnpj.php`)
- Card responsivo e acessível posicionado próximo à seção de pagamento/ação principal em ambas as páginas, destacando `Pro Mensal (R$ 29/mês · 1.500 cr)` e `Fleet Mensal (R$ 99/mês · 6.000 cr)` com link `<a href="/pass#monthly-subscriptions">`.

## 6. Painel Real de Funil & MRR no `/admin` (`public_html/admin.php`)
- Reaproveita `grid402_read_billing_funnel_metrics()` (de `trend_analyzer.php`) e métricas reais de `metrics.json` para renderizar a seção **Funil de Checkout BRL, MRR & Canais**:
  - Cards: `Pix Gerados`, `Pix Pagos`, `Taxa de Conversão (%)`, `Assinaturas Ativas`, `MRR (BRL)` e comparativo `Receita / Chamadas x402 vs. Session Pass`.
  - Estado vazio exibe zeros honestos (`0`, `0,0%`, `R$ 0,00`) sem valores fictícios.
