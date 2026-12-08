# Delta Spec: Incentiv `incentiv-eoa-tx` (`eip155:24101`) no `/api/v1/lei`

## Cenários

### 1. Desafio HTTP 402 no `/api/v1/lei`
- **Dado** uma requisição não paga para `GET /api/v1/lei?lei=HWUPKR0MPOU8FGXBT394`
- **Quando** `GRID402_X402_NETWORK` não for `base-sepolia`
- **Então** o `accepts[]` (no JSON e no header `PAYMENT-REQUIRED`) DEVE incluir, além das ofertas padrão, uma entrada:
  - `scheme`: `"incentiv-eoa-tx"`
  - `network`: `"eip155:24101"`
  - `asset`: `"0x16e43840d8D79896A389a3De85aB0B0210C05685"`
  - `amount`: `"10000"` (equivalente a `requiredRawUnits` do `/lei`)
  - `payTo`: `GRID402_WALLET_ADDRESS` (`0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`)
  - `maxTimeoutSeconds`: `300`
  - `extra`: `{}` (objeto JSON vazio)
- **E** para qualquer outro endpoint (ex.: `/api/v1/extract`, `/api/v1/cnpj`, `/api/v1/pass`), `grid402_build_accepts()` NÃO DEVE incluir `incentiv-eoa-tx`.

### 2. Verificação e Liquidação via `https://x402.incentiv.io`
- **Dado** um payload `x402Version: 2` com `accepted.scheme = "incentiv-eoa-tx"`, `accepted.network = "eip155:24101"`, `accepted.asset = "0x16e43840d8D79896A389a3De85aB0B0210C05685"`, `accepted.payTo = GRID402_WALLET_ADDRESS`, `accepted.amount >= 10000`, e `payload.signedTransaction` (ou `payload.transaction`) presente
- **Quando** a requisição for para `/api/v1/lei`
- **Então** o gateway valida localmente os requisitos, reserva chave anti-replay antes do settle, chama `POST https://x402.incentiv.io/verify` com `{ x402Version: 2, paymentPayload, paymentRequirements }` (sem header `Authorization`), verifica `isValid === true`, e após execução chama `POST https://x402.incentiv.io/settle`, exigindo `success === true` e `transaction` não vazio.

### 3. Restrição de Endpoint e Anti-Replay
- **Dado** um payload `incentiv-eoa-tx` enviado para `/api/v1/pass`, `/api/v1/pass-emitir` ou qualquer endpoint diferente de `/api/v1/lei`
- **Então** o pagamento DEVE ser rejeitado (HTTP 402/403) antes de chamar `/settle`.
- **Dado** o reenvio do mesmo `signedTransaction` / `transaction` em `/api/v1/lei`
- **Então** o gateway DEVE rejeitar com HTTP 403 (`category: "replay"`).

### 4. Binding Criptográfico de Liquidação
- **Dado** uma liquidação bem-sucedida em `eip155:24101`
- **Então** `grid402_extract_settlement_binding()` DEVE retornar `settlement_network = "incentiv"`, `settlement_caip2 = "eip155:24101"` e `settlement_tx` normalizado, incluído em `_billing` antes de `grid402_sign_data()` e confirmado por `POST /api/v1/verify` (`settlement_bound: true`).
