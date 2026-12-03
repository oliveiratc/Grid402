## ADDED Requirements

### Requirement: Paridade de 31 Serviços, POST Zero-PII e Unificação no Python SDK
O SDK Python ativo (`python/`, versão `2.7.0`) MUST implementar os métodos `token_safety`, `prediction_markets`, `sec_company`, `vuln_audit`, `chain_telemetry` e `batch`, MUST enviar `email_verify` via `POST /api/v1/email-verify` com corpo JSON (Zero-PII), e o diretório legado duplicado `sdk/python/` MUST ser removido do repositório sem referências quebradas.

#### Scenario: Chamada aos 6 novos serviços e email_verify POST no Python SDK
- GIVEN uma instância de `Grid402Client` (`2.7.0`) com transporte HTTP mockado
- WHEN o código chama `token_safety`, `prediction_markets`, `sec_company`, `vuln_audit`, `chain_telemetry`, `batch` e `email_verify`
- THEN `batch` e `email_verify` MUST usar `POST` com payload JSON (`items` / `email`) e `email_verify` MUST NOT enviar `email` na query string

#### Scenario: Ausência do diretório legado sdk/python/
- GIVEN o repositório atualizado do Grid402
- WHEN é executada a checagem de diretórios e referências em docs/CI
- THEN `sdk/python/` MUST NOT existir e nenhuma referência ativa de instalação ou publicação MUST apontar para `sdk/python`
