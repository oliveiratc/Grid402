## ADDED Requirements

### Requirement: Headers de Saldo Baixo em Session Pass
O sistema MUST emitir o header `X-Pass-Remaining` em toda resposta `HTTP 200` paga via Session Pass em `/api/v1/*`, e MUST emitir os headers `X-Pass-Low-Balance: true`, `X-Pass-Total` e `X-Pass-Topup-Url: https://grid402.online/pass` quando o saldo restante pós-débito for menor que 15% de `credits_total` ou menor ou igual a 5 créditos (com `credits_total > 0`).

#### Scenario: Saldo do Session Pass abaixo de 15% após débito
- GIVEN um Session Pass válido com `credits_total = 400` e `credits_remaining = 50` (12,5%) após o débito da requisição
- WHEN o cliente conclui uma chamada paga `HTTP 200` em `/api/v1/*`
- THEN a resposta MUST incluir `X-Pass-Low-Balance: true`, `X-Pass-Remaining: 50`, `X-Pass-Total: 400` e `X-Pass-Topup-Url: https://grid402.online/pass`
- AND o corpo JSON da resposta MUST permanecer inalterado

#### Scenario: Saldo do Session Pass saudável (>= 15% e > 5 créditos)
- GIVEN um Session Pass válido com `credits_total = 400` e `credits_remaining = 200` (50%) após o débito
- WHEN o cliente conclui uma chamada paga `HTTP 200` em `/api/v1/*`
- THEN a resposta MUST incluir `X-Pass-Remaining: 200`
- AND a resposta MUST NOT incluir o header `X-Pass-Low-Balance`

### Requirement: Hint de Economia em Chamadas Avulsas x402
O sistema MUST emitir headers não-intrusivos `X-Grid402-Savings-Hint` e `X-Pass-Emit-Url: https://grid402.online/pass` em respostas `HTTP 200` pagas via x402 avulso (excluindo Session Pass e Sandbox), sem alterar o corpo JSON da resposta.

#### Scenario: Chamada paga via x402 avulso
- GIVEN um agente autônomo que paga uma consulta em `/api/v1/*` via x402 avulso
- WHEN a API retorna `HTTP 200`
- THEN a resposta MUST incluir `X-Grid402-Savings-Hint` mencionando Session Pass USDC e `POST /api/v1/batch`, além de `X-Pass-Emit-Url: https://grid402.online/pass`
- AND o corpo JSON da resposta MUST permanecer compatível com clientes existentes
