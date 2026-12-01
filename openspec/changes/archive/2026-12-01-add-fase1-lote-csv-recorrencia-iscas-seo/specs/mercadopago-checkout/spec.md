# Delta Spec: mercadopago-checkout

## ADDED Requirements

### Requirement: Motor Atômico de Recarga no Mesmo Session Pass (topUpPass)
A interface `PassStorageInterface` e `JsonFlockPassRepository` (`public_html/services/pass_repository.php`) SHALL expor `topUpPass(string $token, int $creditsToAdd, int $extendDays, string $idempotencyRef, array $meta = []): array` sob `flock(LOCK_EX)`, validando HMAC do token, impedindo duplicidade por `idempotencyRef`, somando créditos, estendendo `expires_at`, preservando Spend Controls e registrando `topup` ou `subscription_renewal` em `pass_statements.json`.

#### Scenario: Recarga válida soma créditos e estende validade preservando Spend Controls
- **GIVEN** um Session Pass ativo `pass_g402_...` com `20 créditos` restantes, `daily_credit_limit: 500` e `allowed_endpoints: ["cnpj", "dossier"]`
- **WHEN** `topUpPass()` é executado com `400 créditos`, `180 dias` e `idempotencyRef: "mp_order_123"`
- **THEN** `credits_remaining` passa para `420`, `credits_total` soma `+400`, `expires_at` é estendido para pelo menos `now + 180 dias`
- **AND** `daily_credit_limit` e `allowed_endpoints` permanecem inalterados
- **AND** um evento com `outcome: "topup"` e `credits_after: 420` é gravado em `pass_statements.json`

#### Scenario: Replay com mesmo idempotencyRef não duplica créditos
- **GIVEN** uma recarga já aplicada com `idempotencyRef: "mp_order_123"` em um Session Pass
- **WHEN** `topUpPass()` é chamado novamente com o mesmo `idempotencyRef: "mp_order_123"`
- **THEN** o método retorna `ok: true` e `idempotent: true` sem somar créditos novamente e sem duplicar lançamento no extrato

#### Scenario: Token inválido ou inexistente é rejeitado
- **GIVEN** um token malformado ou inexistente em `session_passes.json`
- **WHEN** `topUpPass()` é invocado
- **THEN** retorna `ok: false` com erro explícito sem modificar nenhum arquivo de storage

---

### Requirement: Recarga no Mesmo Token via Pix, Cartão Mercado Pago e Web3
Os fluxos `mp-pix`, `mp-checkout`, `mp-webhook`, `mp-status` e `pass-emitir` MUST aceitar `topup_token` (`pass_g402_...`) opcional, validar sua existência antes de cobrar e aplicar `topUpPass()` idempotente na confirmação sem gerar novo token, retornando `topup_applied: true`, `credits_added` e `credits_remaining`. Em `/pass`, a UI SHALL suportar `?topup=pass_g402_...`.

#### Scenario: Pagamento Pix com topup_token recarrega o mesmo pass na aprovação
- **GIVEN** um Session Pass válido existente `pass_g402_abc...` e Mercado Pago configurado (ou transporte mockado)
- **WHEN** o cliente envia `POST /api/v1/pass/mp-pix` com `{"tier":"starter","topup_token":"pass_g402_abc..."}` e o webhook confirma `approved`
- **THEN** `mp_orders.json` vincula a ordem ao `topup_token`
- **AND** na confirmação, `topUpPass()` soma `+400 créditos` diretamente em `pass_g402_abc...`
- **AND** `GET /api/v1/pass/mp-status` retorna `pass_token: "pass_g402_abc..."`, `topup_applied: true` e `credits_added: 400`

#### Scenario: topup_token inválido ou inexistente falha antes de cobrar no Mercado Pago
- **GIVEN** Mercado Pago configurado
- **WHEN** o cliente envia `POST /api/v1/pass/mp-pix` ou `POST /api/v1/pass/mp-checkout` com `topup_token` inválido ou não encontrado
- **THEN** o servidor retorna HTTP 400 ou HTTP 404 sem chamar a API do Mercado Pago

#### Scenario: Top-up Web3 em /api/v1/pass-emitir credita no token informado
- **GIVEN** uma transação USDC válida ainda não utilizada em `used_txs.json` e um `topup_token` válido existente
- **WHEN** o cliente envia `POST /api/v1/pass-emitir` com `txHash` e `topup_token`
- **THEN** o servidor aplica `topUpPass()` de forma idempotente no `topup_token` informado e retorna `topup_applied: true`

#### Scenario: Abertura de /pass?topup=... pré-seleciona recarga sem disparar cobrança
- **GIVEN** um visitante acessando `GET /pass?topup=pass_g402_abc...`
- **WHEN** a página é renderizada
- **THEN** o modo de recarga no token informado é destacado automaticamente sem disparar `POST /api/v1/pass/mp-pix` antes do clique do usuário

---

### Requirement: Sinalização Proativa de Saldo Baixo em Chamadas de Session Pass
Ao consumir créditos de um Session Pass em `/api/v1/*` com `credits_remaining <= max(20, ceil(credits_total * 0.15))`, o gateway SHALL emitir `X-Grid402-Credits-Remaining`, `X-Grid402-Low-Balance: true` e `X-Grid402-Topup-Url` (sem vazar o token em `requests.jsonl`), expor esses cabeçalhos no CORS e exibir CTA de recarga em `/payment-dashboard`.

#### Scenario: Consumo que atinge faixa de saldo baixo emite cabeçalhos proativos
- **GIVEN** um Session Pass com `400` créditos totais e `21` créditos restantes
- **WHEN** uma chamada autenticada consome `2 créditos` em `/api/v1/cnpj`, deixando `19` créditos restantes
- **THEN** a resposta HTTP 200 inclui `X-Grid402-Credits-Remaining: 19`, `X-Grid402-Low-Balance: true` e `X-Grid402-Topup-Url` com `?topup=pass_g402_...`
- **AND** o log gravado em `requests.jsonl` SHALL NOT conter o token `pass_g402_...` nem a URL com o token

#### Scenario: Consumo com saldo confortável omite alerta de saldo baixo
- **GIVEN** um Session Pass com `400` créditos totais e `350` créditos restantes
- **WHEN** uma chamada consome `1 crédito`
- **THEN** a resposta inclui `X-Grid402-Credits-Remaining: 349` e SHALL NOT incluir `X-Grid402-Low-Balance: true`

---

### Requirement: Assinatura Mensal Recorrente Cumulativa BRL via Mercado Pago Preapproval
O serviço `public_html/services/mp_subscriptions.php` (`mp_subscriptions.json` Zero-PII) MUST oferecer `pro_monthly` (**R$ 29/mês · 1.500 cr**) e `fleet_monthly` (**R$ 99/mês · 6.000 cr**) via `mp-subscribe`, `mp-subscription-status`, `mp-subscription-cancel` e `mp-subscription-sandbox-approve`, tratando webhooks `subscription_preapproval` e `subscription_authorized_payment` com HMAC fail-closed, crédito cumulativo idempotente e +45 dias de validade.

#### Scenario: Criação de assinatura mensal exige e-mail válido e plano suportado
- **GIVEN** `GRID402_MP_ACCESS_TOKEN` configurado (ou transporte mockado / sandbox ativo)
- **WHEN** o cliente envia `POST /api/v1/pass/mp-subscribe` com `{"plan":"pro_monthly","email":"financeiro@empresa.com.br"}`
- **THEN** o servidor valida o e-mail, cria o registro Preapproval no Mercado Pago (ou em sandbox) para `R$ 29,00/mês`, persiste a assinatura em `mp_subscriptions.json` com `payer_email_hash` e `payer_email_masked` (sem texto claro completo) e retorna HTTP 200 com `subscription_id`, `plan: "pro_monthly"` e `init_point`
- **AND** requisições sem e-mail válido ou com plano inválido são rejeitadas com HTTP 400

#### Scenario: Webhook de ciclo recorrente pago credita créditos cumulativos de forma idempotente
- **GIVEN** uma assinatura ativa `pro_monthly` vinculada ao token `pass_g402_xyz...` com `200 créditos` restantes
- **WHEN** `POST /api/v1/pass/mp-webhook` recebe evento `subscription_authorized_payment` com assinatura HMAC válida e consulta ativa ao MP confirma pagamento `approved` de `R$ 29,00`
- **THEN** `topUpPass()` soma `+1.500 créditos` cumulativos (totalizando `1.700 créditos` restantes) e estende a validade em pelo menos `+45 dias`
- **AND** um segundo webhook ou polling com o mesmo `authorized_payment_id` não credita novamente

#### Scenario: Assinatura cancelada exige posse do token vinculado e bloqueia novos créditos
- **GIVEN** uma assinatura ativa vinculada a `pass_g402_xyz...`
- **WHEN** um cliente envia `POST /api/v1/pass/mp-subscription-cancel` com token divergente
- **THEN** o servidor retorna HTTP 403
- **AND** quando envia o token `pass_g402_xyz...` correto, a assinatura é cancelada no Mercado Pago e marcada como `cancelled` em `mp_subscriptions.json`, impedindo créditos futuros em notificações posteriores

#### Scenario: Endpoint de simulação sandbox de assinatura é bloqueado em produção
- **GIVEN** `GRID402_MP_SANDBOX=false`
- **WHEN** um cliente chama `POST /api/v1/pass/mp-subscription-sandbox-approve`
- **THEN** o servidor retorna HTTP 403 Forbidden
