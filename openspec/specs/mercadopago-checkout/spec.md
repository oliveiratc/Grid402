# mercadopago-checkout Specification

## Purpose
Definir o fluxo oficial de compra e emissão automática de Session Passes pré-pagos x402 em BRL via Mercado Pago (Pix transparente e Checkout Pro com confirmação via webhook e HMAC-SHA256) na plataforma Grid402.

## Requirements

### Requirement: Catálogo de Pacotes em BRL na Interface
O sistema MUST disponibilizar os 4 pacotes oficiais em BRL na escala `v2_5000` (`micro` R$ 4,90 / 50 cr / 90d, `starter` R$ 12,00 / 400 cr / 180d, `pro` R$ 29,00 / 1.200 cr / 180d e `fleet` R$ 115,00 / 6.000 cr / 365d) em `/pass`, mantendo os 3 pacotes Web3 USDC (`2 / 5 / 20 USDC`) e sem disparar `startMpPix()` automaticamente ao abrir `/pass?method=pix` ou `autopix=1`.

#### Scenario: Renderização dos pacotes BRL em /pass
- **GIVEN** um usuário acessa `GET /pass`
- **WHEN** a página é renderizada
- **THEN** ela exibe os pacotes `Micro` (R$ 4,90 · 50 créditos / 5 dossiês), `Starter` (R$ 12,00 · 400 créditos / 40 dossiês), `Pro` (R$ 29,00 · 1.200 créditos) e `Fleet` (R$ 115,00 · 6.000 créditos) com botões para **Pagar com Pix** e **Pagar com Cartão (Mercado Pago)**

#### Scenario: Abertura de /pass com method=pix não dispara cobrança automática
- **GIVEN** um visitante acessa `GET /pass?tier=starter&method=pix` ou `GET /pass?tier=starter&autopix=1`
- **WHEN** a página termina de carregar no navegador
- **THEN** a interface destaca visualmente o pacote solicitado sem executar `POST /api/v1/pass/mp-pix` antes do clique explícito do usuário

### Requirement: Criação de Cobrança Pix Transparente
O endpoint `POST /api/v1/pass/mp-pix` MUST validar o pacote (`micro`, `starter`, `pro` ou `fleet`), nunca utilizar endereço do domínio `grid402.online` como fallback de `payer.email`, criar o pagamento Pix na API `/v1/payments` (ou sandbox), persistir a ordem em `private_data/mp_orders.json` sob `flock(LOCK_EX)` e retornar `order_id`, `qr_code`, `qr_code_base64`, `qr_mime` e `expires_at`.

#### Scenario: Geração de Pix para pacote válido
- **GIVEN** `GRID402_MP_ACCESS_TOKEN` configurado (ou transporte mockado)
- **WHEN** o cliente envia `POST /api/v1/pass/mp-pix` com `{"tier":"pro","email":"dev@empresa.com.br"}`
- **THEN** o servidor retorna HTTP 200 com `order_id`, `tier: "pro"`, `amount_brl: 29`, `credits: 1200`, `qr_code`, `qr_code_base64` e `qr_mime`, gravando a ordem com status `pending`

#### Scenario: Geração de Pix para o novo pacote micro (R$ 4,90)
- **GIVEN** `GRID402_MP_ACCESS_TOKEN` configurado (ou transporte mockado)
- **WHEN** o cliente envia `POST /api/v1/pass/mp-pix` com `{"tier":"micro","email":"compras@empresa.com.br"}`
- **THEN** o servidor retorna HTTP 200 com `order_id`, `tier: "micro"`, `amount_brl: 4.9`, `credits: 50`, `qr_code`, `qr_code_base64` e `qr_mime`, gravando a ordem com status `pending`

#### Scenario: Cobrança Pix sem e-mail nunca envia endereço do domínio grid402.online
- **GIVEN** `GRID402_MP_ACCESS_TOKEN` configurado (ou transporte mockado)
- **WHEN** uma chamada envia `POST /api/v1/pass/mp-pix` com `{"tier":"starter","email":""}`
- **THEN** o campo `payer.email` enviado à API `/v1/payments` SHALL NOT conter `@grid402.online`

#### Scenario: Pacote inválido rejeitado
- **GIVEN** qualquer configuração ativa
- **WHEN** o cliente envia `POST /api/v1/pass/mp-pix` com `{"tier":"inexistente"}`
- **THEN** o servidor retorna HTTP 400 sem chamar a API do Mercado Pago

#### Scenario: Gateway não configurado fora do modo sandbox
- **GIVEN** `GRID402_MP_ACCESS_TOKEN` vazio e `GRID402_MP_SANDBOX=false`
- **WHEN** o cliente envia `POST /api/v1/pass/mp-pix`
- **THEN** o servidor retorna HTTP 503 informando que o checkout em BRL ainda não está configurado

### Requirement: Criação de Preferência Checkout Pro (Cartão / Saldo MP)
O endpoint `POST /api/v1/pass/mp-checkout` MUST aceitar os pacotes `micro`, `starter`, `pro` e `fleet` e criar uma preferência no Mercado Pago (`/checkout/preferences`) com o valor fixo em BRL, `external_reference` igual ao `order_id` e `back_urls` apontando para `/pass?mp_order=<order_id>`, retornando `order_id` e `checkout_url`.

#### Scenario: Criação de preferência Checkout Pro válida
- **GIVEN** `GRID402_MP_ACCESS_TOKEN` configurado (ou transporte mockado)
- **WHEN** o cliente envia `POST /api/v1/pass/mp-checkout` com `{"tier":"fleet"}`
- **THEN** o servidor retorna HTTP 200 com `order_id` e `checkout_url`, e a preferência enviada ao Mercado Pago contém `unit_price: 115`, `currency_id: "BRL"` e `external_reference` igual ao `order_id`

#### Scenario: Criação de preferência Checkout Pro válida para pacote micro
- **GIVEN** `GRID402_MP_ACCESS_TOKEN` configurado (ou transporte mockado)
- **WHEN** o cliente envia `POST /api/v1/pass/mp-checkout` com `{"tier":"micro"}`
- **THEN** o servidor retorna HTTP 200 com `order_id` e `checkout_url`, e a preferência enviada ao Mercado Pago contém `unit_price: 4.9`, `currency_id: "BRL"` e `external_reference` igual ao `order_id`

### Requirement: Webhook com Validação HMAC e Verificação Ativa
O endpoint `POST /api/v1/pass/mp-webhook` MUST validar a assinatura `x-signature` quando `GRID402_MP_WEBHOOK_SECRET` estiver definida, consultar ativamente `GET /v1/payments/{id}` no Mercado Pago e, quando `status === 'approved'` e o `external_reference` corresponder a uma ordem válida, emitir o `pass_g402_...` de forma idempotente.

#### Scenario: Webhook aprovado emite Session Pass
- GIVEN uma ordem `pending` registrada em `mp_orders.json` e `GET /v1/payments/998877` retornando `status: "approved"` com `external_reference` igual ao `order_id` e `transaction_amount` compatível
- WHEN `POST /api/v1/pass/mp-webhook` recebe a notificação com assinatura válida
- THEN a ordem é atualizada para `approved` e um token `pass_g402_...` com os créditos do pacote é emitido e vinculado à ordem.

#### Scenario: Webhook com assinatura HMAC inválida é rejeitado
- GIVEN `GRID402_MP_WEBHOOK_SECRET` configurada
- WHEN `POST /api/v1/pass/mp-webhook` recebe header `x-signature` inválido
- THEN o servidor retorna HTTP 401 e não consulta nem aprova a ordem.

---

### Requirement: Consulta de Status (Polling) e Idempotência
O endpoint `GET /api/v1/pass/mp-status?order_id=...` MUST retornar o status atual da ordem e, caso esteja `approved`, retornar o token `pass_g402_...` emitido, os créditos e a validade. Se a ordem estiver `pending` e receber `payment_id` (retorno do Checkout Pro) ou já possuir `mp_payment_id`, MUST consultar o Mercado Pago para atualizar e emitir o token de forma idempotente.

#### Scenario: Polling após aprovação retorna o mesmo token sem duplicar
- GIVEN uma ordem já aprovada via webhook com `pass_token: "pass_g402_abc..."`
- WHEN o frontend chama `GET /api/v1/pass/mp-status?order_id=...` repetidamente (e/ou um segundo webhook chega com o mesmo `payment_id`)
- THEN todas as chamadas retornam o mesmo `pass_token` sem criar um segundo registro em `pass_registry.json`.

---

### Requirement: Modo Sandbox para Testes Sem Credenciais Reais
Quando `GRID402_MP_SANDBOX=true`, o sistema MUST permitir simular a criação de Pix/Checkout Pro e aprovar uma ordem de teste via `POST /api/v1/pass/mp-sandbox-approve`, emitindo um Session Pass marcado como `sandbox: true`. Quando `GRID402_MP_SANDBOX=false`, `mp-sandbox-approve` MUST retornar HTTP 403.

#### Scenario: Aprovação simulada em modo sandbox
- GIVEN `GRID402_MP_SANDBOX=true` e uma ordem criada via `mp-pix`
- WHEN o cliente envia `POST /api/v1/pass/mp-sandbox-approve` com `{"order_id":"..."}`
- THEN a ordem passa para `approved` e retorna um `pass_g402_...` válido com `sandbox: true`.

#### Scenario: Bloqueio do endpoint sandbox em produção
- GIVEN `GRID402_MP_SANDBOX=false`
- WHEN o cliente envia `POST /api/v1/pass/mp-sandbox-approve`
- THEN o servidor retorna HTTP 403.

### Requirement: Validação de Disponibilidade do Gateway Mercado Pago na Interface
As páginas `/pass` e `/dossie-kyb` MUST verificar no servidor se `GRID402_MP_ACCESS_TOKEN` está configurado ou `GRID402_MP_SANDBOX=true` antes de habilitar ações de checkout BRL, exibindo aviso claro e redirecionando para Web3 USDC / RapidAPI USD quando o gateway estiver indisponível.

#### Scenario: Interface indica indisponibilidade quando token MP está ausente em produção
- **GIVEN** `GRID402_MP_SANDBOX=false` e `GRID402_MP_ACCESS_TOKEN` vazio
- **WHEN** um visitante acessa `GET /pass` ou `GET /dossie-kyb`
- **THEN** a página informa que o checkout BRL via Mercado Pago está indisponível e desabilita os botões de disparo Pix/Cartão BRL preservando as alternativas ativas

### Requirement: Saída Fiat em USD via RapidAPI no `/pass` e na Home
As páginas `/pass` (`public_html/pass.php`) e a seção de compra da Home (`public_html/index.php`) MUST exibir um CTA claro de pagamento com **Cartão de Crédito em USD via RapidAPI** apontando para `https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities`.

#### Scenario: Visitante internacional encontra opção Cartão USD no `/pass` e na Home
- **GIVEN** um visitante acessando `GET /pass` ou `GET /`
- **WHEN** o HTML SSR é renderizado
- **THEN** ambas as páginas SHALL conter link externo (`rel="noopener noreferrer"`) com texto explícito de Cartão USD apontando para `https://rapidapi.com/oliveiratc/api/grid402-open-data-kyb-ai-utilities`

### Requirement: Mercado Pago webhook shall verify signature fail-closed
O endpoint do webhook do Mercado Pago SHALL validar a assinatura HMAC de forma estrita em ambiente de produção, rejeitando notificações sem chave configurada ou com assinatura inválida.

#### Scenario: Webhook recebido sem webhook secret configurado em producao
- **WHEN** uma requisição POST é enviada a `/api/v1/pass/mp-webhook` em produção e `GRID402_MP_WEBHOOK_SECRET` não está definido
- **THEN** o sistema retorna HTTP 503 e aborta o processamento sem aprovar pedidos

#### Scenario: Assinatura de webhook expirada ou fraudulenta
- **WHEN** uma requisição POST contém timestamp `ts` com desvio superior a 300 segundos ou HMAC divergente
- **THEN** o sistema responde com HTTP 401 Unauthorized e não altera o estado da ordem

### Requirement: Webhook response shall not leak session pass tokens
O manipulador do webhook SHALL retornar exclusivamente confirmação genérica de recebimento sem incluir dados sensíveis ou tokens de clientes pagantes no corpo da resposta HTTP.

#### Scenario: Confirmacao bem sucedida de webhook
- **WHEN** um webhook de pagamento aprovado é processado com sucesso
- **THEN** o endpoint responde com corpo `{"ok": true}` e não inclui a chave `pass_token`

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

### Requirement: Aceite Clickwrap, Arrependimento CDC/UE e Identificação Legal no Checkout
As interfaces (`/pass`, `/dossie-kyb`, `/lote-cnpj`) SHALL exigir aceite explícito em checkbox vinculado a `/terms` e `/privacy` antes de cobrar, exibir identificação legal do operador e informar arrependimento em 7 dias (BR) e início imediato (UE). Em `/pass`, se desmarcado ao pagar, a UI SHALL abrir modal/bottom-sheet contextual desmarcado por padrão, sem rolagem forçada.

#### Scenario: Checkout bloqueia pagamento sem aceite de termos e exibe regras de arrependimento
- **WHEN** um visitante acessa `/pass`, `/dossie-kyb` ou `/lote-cnpj` para iniciar um pagamento Pix, Cartão ou Assinatura
- **THEN** a interface SHALL exibir checkbox obrigatório de aceite de `/terms` e `/privacy` (incluindo ciência da regra CDC Art. 49 de 7 dias e solicitação expressa de início imediato nos termos da Diretiva UE 2011/83/UE Art. 16(m)) e manter o disparo de cobrança bloqueado enquanto não marcado
- **AND** o rodapé SHALL exibir a identificação legal e canal de DPO parametrizados em `.env`.

#### Scenario: Modal contextual de consentimento em /pass evita rolagem forçada e prossegue após aceite explícito
- **GIVEN** um visitante em `/pass` com `#pass-clickwrap-consent` desmarcado
- **WHEN** clica em qualquer botão de pagamento (`Pix`, `Checkout Pro`, `Assinatura MP`, `Stripe USD` ou `Web3`)
- **THEN** a página não deve disparar cobrança nem rolar para o topo, e MUST abrir um diálogo modal/bottom-sheet (`role="dialog"`, `aria-modal="true"`) exibindo o resumo do plano selecionado e o checkbox legal `#pass-clickwrap-modal-consent` desmarcado por padrão
- **AND** ao marcar o checkbox do modal e clicar em `"Concordar e continuar"` / `"Agree and continue"`, o sistema MUST sincronizar `#pass-clickwrap-consent`, fechar o modal e executar imediatamente a ação de checkout pendente exatamente uma vez

#### Scenario: Fechamento do modal sem aceite não dispara cobrança e preserva checkbox desmarcado
- **GIVEN** o modal contextual de consentimento aberto em `/pass`
- **WHEN** o usuário fecha pelo botão `×`, clica no backdrop ou pressiona `Escape` sem confirmar
- **THEN** nenhuma requisição de pagamento é enviada, ambos os checkboxes permanecem desmarcados e o foco retorna ao botão de pagamento acionado originalmente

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

### Requirement: Persistência e Retomada Cross-Browser do Pix Pendente e Aprovado
O checkout `/pass` MUST persistir e retomar cobranças Pix pendentes (`g402_pending_mp_pix`) e aprovadas (`g402_approved_mp_order`) em `sessionStorage` vinculadas simultaneamente à aba (`window.name`) e à entrada do histórico, utilizando `window.navigation.currentEntry.key` como mecanismo primário quando disponível e fallback `history.state.g402PixEntryKey` (gravado via `history.replaceState` com prefixo `hs:`) quando a Navigation API estiver ausente (Safari/iOS, Firefox e navegadores in-app).

#### Scenario: Retomada no Chromium usa window.navigation.currentEntry.key como primário
- **GIVEN** um navegador com suporte a `window.navigation.currentEntry.key`
- **WHEN** o usuário gera um Pix em `/pass` e recarrega a aba ou retorna de outra rota na mesma entrada de histórico
- **THEN** o registro salvo em `sessionStorage` MUST preservar `tabName` e o `entryKey` nativo de `window.navigation.currentEntry.key` sem prefixo adicional
- **AND** o QR Code, o countdown restante e o polling MUST ser restaurados sem criar novo pedido `POST /api/v1/pass/mp-pix`

#### Scenario: Retomada em navegador sem window.navigation usa history.state e tabName
- **GIVEN** um navegador onde `window.navigation` está indisponível (como Safari/iOS, Firefox ou webview in-app)
- **WHEN** o usuário gera um Pix em `/pass` e recarrega a página ou retorna via histórico na mesma aba
- **THEN** `savePendingPix()` MUST gravar um identificador UUID com prefixo `hs:` em `history.state.g402PixEntryKey` (preservando outras propriedades existentes em `history.state`) e `tabName` em `window.name`
- **AND** no `DOMContentLoaded` o QR Code, o código Copia e Cola, o countdown e o polling MUST ser restaurados normalmente

#### Scenario: Popup ou aba independente sem chave de histórico correspondente permanece isolada
- **GIVEN** uma aba original com cobrança Pix pendente persistida (seja via `window.navigation` ou via fallback `history.state`)
- **WHEN** um popup (`window.open`), uma nova aba ou uma aba com `sessionStorage` ou `window.name` copiados isoladamente abre `/pass`
- **THEN** a página não deve restaurar o QR Code nem iniciar polling do pedido alheio e MUST limpar a referência inválida em `sessionStorage`

#### Scenario: Ordem aprovada também persiste com fallback history.state sem window.navigation
- **GIVEN** um navegador sem `window.navigation` e uma cobrança Pix recém-aprovada na mesma aba
- **WHEN** `rememberApprovedMpOrder()` é executado e o usuário recarrega a página antes de copiar o token
- **THEN** `g402_approved_mp_order` MUST persistir com `tabName` e `entryKey` (`hs:<uuid>`) e permitir restaurar o status aprovado da mesma entrada de histórico
