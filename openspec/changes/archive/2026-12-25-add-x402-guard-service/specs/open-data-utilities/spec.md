## ADDED Requirements

### Requirement: Pre-payment x402 v2 challenge inspection API (`x402-guard`)
O sistema SHALL disponibilizar o endpoint `POST /api/v1/x402-guard` (`0.0050 USDC` / `1 crédito` / `5000` raw units na escala `v2_5000`) para inspeção pré-pagamento *stateless* e sem custódia de desafios HTTP `402` v2 (header `PAYMENT-REQUIRED` Base64 ou objeto JSON), aplicando validação anti-SSRF, checagem de USDC canônico na Base, validação de `payTo`, consistência de origem, teto de preço e detecção de *prompt injection*, retornando `_meta` e assinatura ECDSA `_oracle_proof`.

#### Scenario: Desafio x402 v2 válido na Base retorna ALLOW assinado
- **GIVEN** um payload JSON contendo um desafio `x402Version: 2` válido na rede `eip155:8453` com USDC canônico (`0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913`), `payTo` válido e `targetUrl` pública consistente
- **WHEN** um agente envia `POST /api/v1/x402-guard` com `X-Payment` válido (Session Pass, x402 ou `demo`)
- **THEN** o sistema SHALL responder HTTP `200` com `verdict: "ALLOW"`, `canonical_asset: true`, `risk_score: 0`, `_meta` e `_oracle_proof` verificável.

#### Scenario: USDC falso, payTo zero ou prompt injection retornam BLOCK
- **GIVEN** um desafio com contrato de token não canônico na Base, endereço `payTo` zero ou `description` contendo instrução maliciosa de *prompt injection*
- **WHEN** o cliente envia `POST /api/v1/x402-guard` com autorização válida
- **THEN** o sistema SHALL responder HTTP `200` com `verdict: "BLOCK"` e código correspondente em `reasons[]` (`NON_CANONICAL_ASSET`, `INVALID_PAYTO_ADDRESS` ou `PROMPT_INJECTION_DETECTED`).

#### Scenario: Payload inválido, maior que 64 KB ou SSRF rejeitado antes da cobrança
- **GIVEN** uma requisição com corpo acima de `65536` bytes, desafio ausente ou `targetUrl` apontando para `http://127.0.0.1/`, `http://169.254.169.254/`, `http://2130706433/` ou `file:///etc/passwd`
- **WHEN** a requisição chega em `POST /api/v1/x402-guard`
- **THEN** o sistema SHALL retornar HTTP `400` (ou `413` acima de 64 KB) antes de debitar Session Pass ou liquidar pagamento x402.

#### Scenario: Desafio HTTP 402 sem pagamento retorna tarifa exata de 0.0050 USDC e preview
- **GIVEN** uma requisição para `/api/v1/x402-guard` sem cabeçalho de pagamento
- **WHEN** o porteiro x402 avalia a chamada
- **THEN** o sistema SHALL responder HTTP `402` anunciando `5000` raw units (`0.0050 USDC` / 1 crédito), carteira oficial `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90` e bloco `preview`.

#### Scenario: Enriquecimento opcional com índice local de sanções nunca mascara índice ausente
- **GIVEN** uma requisição com `enrich: true` quando o índice local `sanctions_index/` existe (ou está ausente)
- **WHEN** `x402_guard.php` avalia o endereço `payTo`
- **THEN** com índice presente e endereço sancionado SHALL retornar `verdict: "BLOCK"` (`SANCTIONED_PAYTO`), e com índice ausente SHALL informar explicitamente `enrichment.sanctions_checked: false` sem declarar o endereço como limpo.
