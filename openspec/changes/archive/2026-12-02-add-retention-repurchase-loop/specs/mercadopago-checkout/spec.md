## ADDED Requirements

### Requirement: Envio Idempotente de E-mail Transacional via Resend API
O sistema MUST disponibilizar um serviço de e-mail transacional (`public_html/services/mailer.php`) via Resend API (PHP cURL puro, timeout máximo de 5s) e dispará-lo automaticamente uma única vez ao aprovar uma ordem Pix/Checkout em `mercadopago.php` ou ativar/renovar assinatura em `mp_subscriptions.php`, utilizando o template `email_session_pass.html` com escape HTML obrigatório e sem registrar o endereço de e-mail em texto claro nos logs.

#### Scenario: Ordem Pix aprovada com Resend configurado e e-mail do pagador
- GIVEN `GRID402_RESEND_API_KEY` configurada e uma ordem Pix aprovada com e-mail válido do pagador e `email_status` diferente de `sent`
- WHEN o webhook finaliza a ordem e emite/recarrega o Session Pass
- THEN o sistema MUST enviar o e-mail contendo o token `pass_g402_...`, plano, créditos e validade
- AND MUST persistir `email_status: "sent"` e `email_sent_at` na ordem

#### Scenario: Replay de webhook para ordem já notificada
- GIVEN uma ordem aprovada que já possui `email_status: "sent"`
- WHEN o webhook do Mercado Pago é reprocessado para a mesma ordem
- THEN o sistema MUST NOT disparar um segundo e-mail

#### Scenario: Falha de rede da Resend ou chave ausente (Fail-Safe)
- GIVEN `GRID402_RESEND_API_KEY` vazia OU a API da Resend retornando erro/timeout
- WHEN o webhook aprova uma ordem Pix ou assinatura
- THEN o Session Pass MUST ser emitido/recarregado normalmente e o webhook MUST concluir sem erro fatal
- AND a ordem MUST registrar `email_status: "skipped_unconfigured"` ou `"failed"`
