# Tasks: `add-incentiv-x402-lei`

- [x] **1. `public_html/x402.php`:** Adicionar oferta `incentiv-eoa-tx` (`eip155:24101`, USDC `0x16e43840d8D79896A389a3De85aB0B0210C05685`, `payTo: GRID402_WALLET_ADDRESS`, `maxTimeoutSeconds: 300`, `extra: (object) []`) em `grid402_build_accepts()` somente quando `$serviceName === 'lei'`.
- [x] **2. `public_html/facilitator.php`:**
  - [x] Registrar `eip155:24101` (`incentiv`) e roteamento público para `https://x402.incentiv.io` (`/verify` e `/settle`, configurável via `GRID402_INCENTIV_FACILITATOR_URL` para testes).
  - [x] Suportar `scheme: 'incentiv-eoa-tx'` no decode, validação local (`asset`, `payTo`, `amount >= requiredRawUnits`, `signedTransaction`/`transaction`), anti-replay (`incentiv:<sha256>` + `used_txs.json`) e montagem de `paymentRequirements` com `extra: (object) []`.
  - [x] Bloquear uso de `incentiv-eoa-tx` fora do endpoint `lei` (incluindo `/pass` e `/pass-emitir`).
- [x] **3. `public_html/services/oracle_signer.php`:** Adicionar `eip155:24101` / `incentiv` ao mapeamento de `settlement_network` e `settlement_caip2`.
- [x] **4. Testes e CI:** Criar `tests/test_incentiv_x402_lei.php` cobrindo 402 do `/lei` vs outros endpoints, verify+settle mockado, anti-replay, bloqueio fora do `/lei` e binding em `/api/v1/verify`; registrar no `.github/workflows/ci.yml`.
- [x] **5. Verificação:** Executar lint PHP e suítes relevantes (`test_incentiv_x402_lei.php`, `test_x402_exact_parsing.php`, `test_x402_exact_settlement.php`, `test_settlement_binding_proof.php`, `test_revenue_engine_v4.php`).
