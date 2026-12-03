## ADDED Requirements

### Requirement: Paridade de 31 Serviços nas Integrações n8n, ElizaOS e AgentKit
As integrações oficiais (`integrations/n8n-nodes-grid402` v1.1.0, `integrations/elizaos` v1.1.0 e `integrations/agentkit`) MUST suportar todos os 31 serviços da API Grid402, incluindo `token-safety`, `prediction-markets`, `sec-company`, `vuln-audit`, `chain-telemetry`, `batch` e `POST /api/v1/email-verify`.

#### Scenario: Operações e actions disponíveis em n8n, ElizaOS e AgentKit
- GIVEN os pacotes compilados/carregados de `n8n-nodes-grid402`, `elizaos` e `agentkit`
- WHEN um workflow ou agente consulta o catálogo de operações/actions disponíveis
- THEN todas as 6 novas rotas (`token-safety`, `prediction-markets`, `sec-company`, `vuln-audit`, `chain-telemetry`, `batch`) e `email-verify` via `POST` MUST estar registradas e passar nos testes de build/estrutura

### Requirement: Templates PLG 1-Clique em examples/
O diretório `examples/` MUST disponibilizar 3 templates prontos orientados a casos de uso pagos de alto volume (DeFi Guardrails, DevSecOps CI/CD com `vuln-audit` e workflow n8n KYB/FinOps com `batch`), devidamente documentados em `examples/README.md` com o preço corrigido do CNPJ (`0.0100 USDC`).

#### Scenario: Existência e validade estrutural dos 3 templates em examples/
- GIVEN o diretório `examples/`
- WHEN os templates são validados (sintaxe JS/YAML/JSON e documentação em `examples/README.md`)
- THEN `defi_guardrails.mjs`, `github_action_vuln_audit.yml` e `n8n_kyb_finops_workflow.json` MUST existir, passar na validação sintática e `examples/README.md` MUST referenciá-los com o preço correto do CNPJ (`0.0100 USDC`)
