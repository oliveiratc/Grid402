# Spec Delta

## MODIFIED Requirements

### Requirement: Assinatura Mensal Recorrente Cumulativa BRL via Mercado Pago Preapproval
O serviço `public_html/services/mp_subscriptions.php` (`mp_subscriptions.json` Zero-PII) MUST oferecer `pro_monthly` (**R$ 29/mês · 1.500 cr**) e `fleet_monthly` (**R$ 99/mês · 6.000 cr**) via `mp-subscribe`, `mp-subscription-status`, `mp-subscription-cancel` e `mp-subscription-sandbox-approve`, tratando webhooks `subscription_preapproval` e `subscription_authorized_payment` com HMAC fail-closed, crédito cumulativo idempotente, +45 dias de validade e cancelamento também por verificação de `subscription_id` + e-mail além do `pass_token`.

#### Scenario: Criação de assinatura mensal exige e-mail válido e plano suportado
- **GIVEN** `GRID402_MP_ACCESS_TOKEN` configurado (ou transporte mockado / sandbox ativo)
- **WHEN** o cliente envia `POST /api/v1/pass/mp-subscribe` com `{"plan":"pro_monthly","email":"financeiro@empresa.com.br"}`
- **THEN** o servidor valida o e-mail, cria o registro Preapproval no Mercado Pago (ou em sandbox) para `R$ 29,00/mês`, persiste a assinatura em `mp_subscriptions.json` com `payer_email_hash` e `payer_email_masked` (sem texto claro completo) e retorna HTTP 200 com `subscription_id`, `plan: "pro_monthly"` e `init_point`
- **AND** requisições sem e-mail válido ou com plano inválido são rejeitadas com HTTP 400.

#### Scenario: Webhook de ciclo recorrente pago credita créditos cumulativos de forma idempotente
- **GIVEN** uma assinatura ativa `pro_monthly` vinculada ao token `pass_g402_xyz...` com `200 créditos` restantes
- **WHEN** `POST /api/v1/pass/mp-webhook` recebe evento `subscription_authorized_payment` com assinatura HMAC válida e consulta ativa ao MP confirma pagamento `approved` de `R$ 29,00`
- **THEN** `topUpPass()` soma `+1.500 créditos` cumulativos (totalizando `1.700 créditos` restantes) e estende a validade em pelo menos `+45 dias`
- **AND** um segundo webhook ou polling com o mesmo `authorized_payment_id` não credita novamente.

#### Scenario: Assinatura cancelada exige posse do token vinculado e bloqueia novos créditos
- **GIVEN** uma assinatura ativa vinculada a `pass_g402_xyz...` e registrada com `payer_email_hash`
- **WHEN** um cliente envia `POST /api/v1/pass/mp-subscription-cancel` com token divergente e sem e-mail correspondente
- **THEN** o servidor retorna HTTP 403
- **AND** quando envia o token `pass_g402_xyz...` correto OU envia `subscription_id` acompanhado do `email` exato correspondente ao `payer_email_hash`, a assinatura é cancelada no Mercado Pago e marcada como `cancelled` em `mp_subscriptions.json`, impedindo créditos futuros em notificações posteriores.

#### Scenario: Endpoint de simulação sandbox de assinatura é bloqueado em produção
- **GIVEN** `GRID402_MP_SANDBOX=false`
- **WHEN** um cliente chama `POST /api/v1/pass/mp-subscription-sandbox-approve`
- **THEN** o servidor retorna HTTP 403 Forbidden.

## ADDED Requirements

### Requirement: Aceite Clickwrap, Arrependimento CDC/UE e Identificação Legal no Checkout
As interfaces de checkout (`/pass`, `/dossie-kyb`, `/lote-cnpj`) SHALL exigir aceite explícito por checkbox vinculado aos Termos e Privacidade antes de iniciar cobrança, exibir identificação legal parametrizada do operador e informar a regra de arrependimento de 7 dias (Brasil) e início imediato (UE).

#### Scenario: Checkout bloqueia pagamento sem aceite de termos e exibe regras de arrependimento
- **WHEN** um visitante acessa `/pass`, `/dossie-kyb` ou `/lote-cnpj` para iniciar um pagamento Pix, Cartão ou Assinatura
- **THEN** a interface SHALL exibir checkbox obrigatório de aceite de `/terms` e `/privacy` (incluindo ciência da regra CDC Art. 49 de 7 dias e solicitação expressa de início imediato nos termos da Diretiva UE 2011/83/UE Art. 16(m)) e manter o disparo de cobrança bloqueado enquanto não marcado
- **AND** o rodapé SHALL exibir a identificação legal e canal de DPO parametrizados em `.env`.
