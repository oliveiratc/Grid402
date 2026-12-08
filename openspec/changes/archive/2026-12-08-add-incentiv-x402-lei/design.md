# Design: Integração Incentiv (`eip155:24101` / `incentiv-eoa-tx`) restrita ao `/api/v1/lei`

## Arquitetura e Decisões

1. **`public_html/x402.php` — `grid402_build_accepts()`:**
   - Quando `GRID402_X402_NETWORK !== 'base-sepolia'` e `strtolower(trim((string) $serviceName)) === 'lei'`, acrescentar o objeto `incentiv-eoa-tx` (`extra` serializado como `(object) []` para garantir `{}` em JSON).
   - Manter inalterado o retorno de todos os outros serviços (garante compatibilidade 100% com `test_revenue_engine_v4.php` e `validate_cdp_bazaar.php`).

2. **`public_html/facilitator.php` — Suporte a `eip155:24101` e `incentiv-eoa-tx`:**
   - **Tabela de redes / normalização:** adicionar `'eip155:24101'` (`slug = 'incentiv'`, `asset = '0x16e43840d8d79896a389a3de85ab0b0210c05685'`, `scheme = 'incentiv-eoa-tx'`).
   - **Roteamento de facilitador (`grid402_resolve_facilitator_candidates`):** para `eip155:24101`, retornar exclusivamente o perfil `incentiv` apontando para `GRID402_INCENTIV_FACILITATOR_URL` (`https://x402.incentiv.io`), paths `/verify` e `/settle`, `auth_mode: 'public'` (permite sobrescrita via env em testes).
   - **Decodificação e validação local:**
     - Em `grid402_decode_x402_payload()` e `grid402_validate_exact_requirements()`: aceitar `scheme === 'incentiv-eoa-tx'` quando `network === 'eip155:24101'`, validando `asset`, `payTo`, `amount >= requiredRawUnits` e presença de `payload.signedTransaction` ou `payload.transaction` (hex/string não vazia).
     - **Restrição estrita de escopo:** em `grid402_verify_exact_payment()`, se `authType === 'incentiv_eoa_tx'` e o `$serviceSlug` extraído de `$resourceUrl` não for `'lei'`, rejeitar com HTTP 402 (`IncentivOnlySupportedOnLei`) antes de chamar o facilitador.
     - **Anti-replay:** chave `'incentiv:' . hash('sha256', strtolower($signedTx))` via `grid402_claim_nonce()` antes de `/verify`, e gravação final `'incentiv:' . strtolower($settlementTx)` em `used_txs.json`.
     - **`paymentRequirements`:** construir com `scheme: 'incentiv-eoa-tx'`, `network: 'eip155:24101'`, `asset`, `amount`, `payTo`, `maxTimeoutSeconds: 300`, `extra: (object) []`.

3. **`public_html/services/oracle_signer.php`:**
   - Mapear `'eip155:24101'`, `'24101'` e `'incentiv'` para `settlement_network = 'incentiv'` e `settlement_caip2 = 'eip155:24101'`.

4. **`tests/test_incentiv_x402_lei.php` + `.github/workflows/ci.yml`:**
   - Suíte dedicada validando todos os 4 cenários da spec com mock local do facilitador `x402.incentiv.io` (sem chamadas reais de rede no CI).
