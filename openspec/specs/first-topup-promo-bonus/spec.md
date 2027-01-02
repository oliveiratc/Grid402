# first-topup-promo-bonus Specification

## Purpose

Controla a concessão de 50% de créditos bônus na primeira compra avulsa de Session Pass via Pix (Mercado Pago) ou Stripe (`starter_usd`), com cupons rastreáveis de criadores, teto global atômico e deduplicação anti-abuso Zero-PII.

## Requirements

### Requirement: Elegibilidade de Bônus de 50% na Primeira Compra Avulsa
O sistema SHALL conceder bônus de 50% em créditos apenas na primeira compra avulsa paga via Mercado Pago (`micro`: `50 → 75`, `starter`: `400 → 600`, `pro`: `1200 → 1800`, `fleet`: `6000 → 9000`) ou Stripe (`starter_usd`: `1000 → 1500`), excluindo `finance_pack`, top-ups e assinaturas.

#### Scenario: Primeira compra Pix Starter com cupom válido aplica 50% de bônus
- **GIVEN** uma campanha ativa com vagas disponíveis e comprador sem uso prévio registrado
- **WHEN** o usuário cria um Pix `starter` (`R$ 12,00`) com `coupon_code` válido e o webhook confirma `approved`
- **THEN** o Session Pass emitido SHALL conter `600` créditos (`400` base + `200` bônus)

#### Scenario: Primeira compra Stripe starter_usd com cupom válido aplica 50% de bônus
- **GIVEN** uma campanha ativa e comprador sem uso prévio
- **WHEN** o usuário inicia checkout `starter_usd` (`US$ 5,00`) com `coupon_code` válido e o webhook confirma pagamento
- **THEN** o Session Pass emitido SHALL conter `1500` créditos (`1000` base + `500` bônus)

#### Scenario: Exclusão de finance_pack, top-up e assinaturas recorrentes
- **WHEN** o usuário informa `coupon_code` em `finance_pack`, em requisição com `topup_token`, ou em `pro_monthly_usd`/`fleet_monthly_usd`
- **THEN** o sistema SHALL rejeitar o bônus com erro explícito de inelegibilidade ou emitir apenas os créditos base sem acréscimo promocional

### Requirement: Cupons Rastreáveis de Criadores com Teto Global e Anti-Abuso Zero-PII
O sistema SHALL aceitar cupons rastreáveis (`?ref=CODIGO` / `coupon_code`), aplicar teto global atômico via `flock`, impedir reuso por HMAC-SHA256 irreversível de e-mail normalizado e IP confiável, e nunca gravar PII em texto claro no arquivo promocional.

#### Scenario: Bloqueio de segundo uso pelo mesmo e-mail ou IP (HMAC)
- **GIVEN** um comprador cujo `email_hmac` ou `ip_hmac` já resgatou o bônus de 1ª recarga
- **WHEN** tenta criar nova compra com cupom promocional
- **THEN** o sistema SHALL negar o bônus (`first_topup_already_used`) e manter o pacote sem acréscimo

#### Scenario: Teto global de resgates respeitado sob concorrência
- **GIVEN** uma campanha com `max_claims = 1`
- **WHEN** dois processos disparam criação/reserva de cupom simultaneamente
- **THEN** apenas uma reserva SHALL ser aceita e o arquivo de controle SHALL registrar apenas hashes HMAC e contadores agregados

### Requirement: Efetivação Idempotente Somente Após Pagamento Confirmado
O sistema SHALL reservar o benefício na criação do pedido e efetivar os créditos bônus apenas uma única vez após confirmação oficial do gateway (`approved`/`paid`), liberando reservas expiradas ou falhas.

#### Scenario: Webhook duplicado não duplica créditos bônus
- **GIVEN** pedido com bônus de 50% já efetivado no primeiro webhook `approved`
- **WHEN** o gateway reenvia o mesmo evento de webhook
- **THEN** o sistema SHALL manter o mesmo Session Pass e a mesma contagem de créditos sem conceder novo bônus
