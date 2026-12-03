## ADDED Requirements

### Requirement: Paridade de 31 Serviços e POST Zero-PII no Node SDK
O SDK Node/TS (`sdk/node/`, versão `2.10.0`) MUST expor os métodos `tokenSafety`, `predictionMarkets`, `secCompany`, `vulnAudit`, `chainTelemetry` e `batch` com tipagem completa em `grid402.d.ts`, e MUST enviar `emailVerify` via `POST /api/v1/email-verify` com corpo JSON sem expor o e-mail em query string.

#### Scenario: Chamada aos 6 novos serviços no Node SDK (ESM e CJS)
- GIVEN uma instância configurada de `Grid402Client` (`2.10.0`) com `fetch` interceptado
- WHEN o consumidor chama `tokenSafety`, `predictionMarkets`, `secCompany`, `vulnAudit`, `chainTelemetry` e `batch`
- THEN cada método MUST acionar o respectivo endpoint `/api/v1/*` (`GET` com query params corretos nos 5 primeiros e `POST /api/v1/batch` com `{ items }` no último) e enviar `User-Agent: Grid402-Node-SDK/2.10.0`

#### Scenario: Verificação de e-mail Zero-PII via POST no Node SDK
- GIVEN uma instância de `Grid402Client`
- WHEN o consumidor chama `emailVerify('dev@empresa.com')`
- THEN o SDK MUST enviar `POST /api/v1/email-verify` com corpo JSON `{"email":"dev@empresa.com"}` e MUST NOT incluir `email=` na URL
