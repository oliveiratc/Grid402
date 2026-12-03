# PRD: Paridade Global de 31 Serviços nos SDKs/Integrações, Templates PLG e Ativação Solana x402

**Status:** Aprovado
**Data:** 2026-12-02
**Autor:** Thiago + Agente

## 1. Contexto e problema
O Grid402 encontra-se em validação inicial (< R$ 500/mês), com a maior parcela dos pagantes atuais originada de **agentes autônomos globais operando via x402/USDC e MCP**. A auditoria de distribuição revelou três gargalos que travam a duplicação (+100%) do volume de consultas pagas nesse canal:

1. **Defasagem severa entre a API real (31 serviços) e os SDKs/Integrações (6–25 serviços):** os 6 endpoints de maior demanda global em USD/USDC (`token-safety`, `prediction-markets`, `sec-company`, `vuln-audit`, `chain-telemetry`, `batch`) existem apenas no MCP e HTTP cru — estão ausentes no SDK Node (`grid402@2.9.0`), SDK Python (`python@2.6.0`), `n8n-nodes-grid402@1.0.2`, `elizaos@1.0.1` e `agentkit`. Além disso, `emailVerify` / `email_verify` ainda chama `GET /api/v1/email-verify?email=...`, rota depreciada por Zero-PII/LGPD.
2. **Duplicação arriscada do SDK Python:** o repositório mantém simultaneamente `python/` (v2.6.0, ativo) e `sdk/python/` (v2.3.0, legado ainda citado em documentos de divulgação), criando risco de publicar ou instalar versão obsoleta.
3. **Solana x402 desativada apesar da carteira já financiada:** a 4ª rede x402 (maior ecossistema de volume de agentes no PayAI Bazaar) já existe no código, mas segue desligada por flag (`GRID402_SOLANA_X402_ENABLED=false`) sem um validador automatizado de pré-voo (saldo SOL, ATA SPL USDC e desafio `402`).

## 2. Objetivos
- Alcançar **100% de paridade dos 31 serviços** (incluindo os 6 novos serviços globais e migração de `email-verify` para `POST`) no Node SDK, Python SDK, n8n, ElizaOS e AgentKit.
- Eliminar definitivamente a duplicação do SDK Python removendo `sdk/python/` legado e atualizando todas as referências no repositório e CI.
- Disponibilizar **3 templates 1-clique orientados a casos de uso pagos de alto volume** (DeFi Guardrails, DevSecOps CI/CD e KYB/FinOps) para acelerar aquisição orgânica (PLG).
- Validar on-chain a prontidão da carteira Solana oficial (SOL + ATA SPL USDC) e validar os testes de fluxo `402` com `GRID402_SOLANA_X402_ENABLED=true`, deixando a ativação em produção pronta e segura.

## 3. Não objetivos (fora do escopo)
- Execução manual de `npm publish` ou `twine upload` (o escopo entrega versões, builds, documentação e CI prontos para publicação via release/tag).
- Checkout Cartão USD nativo (Stripe/LemonSqueezy) — previsto para o Pilar 2B.
- Novos planos B2B (`business_monthly`/anuais), ajuste de preços web em `/dossie-kyb` e `stale-if-error` CGU — previstos para o Pilar 2C.
- Alteração de preços ou criação de novos endpoints na API PHP.

## 4. Público-alvo e personas
- **Desenvolvedor de Agentes Crypto/DeFi (Global — ElizaOS / AgentKit / Node / Python):** consome `token-safety`, `chain-telemetry`, `prediction-markets`, `ofac` e `batch` pagando em USDC (Base, Polygon, Arbitrum e Solana).
- **Engenheiro DevSecOps / FinOps (Global — CI/CD / Python / Node):** integra `vuln-audit` (OSV + CISA KEV) em pull requests e `sec-company` / `market-snapshot` em pipelines de pesquisa via Session Pass.
- **Integrador No-Code / Automação (n8n):** constrói fluxos B2B (KYB/CNPJ/Dossiê + `batch`) e fluxos globais usando o nó oficial `n8n-nodes-grid402`.

## 5. Histórias de usuário
- Como **desenvolvedor Node/TS ou Python**, quero chamar os 6 novos serviços (`token-safety`, `prediction-markets`, `sec-company`, `vuln-audit`, `chain-telemetry`, `batch`) e `POST /api/v1/email-verify` com tipagem e sem quebrar minhas chamadas existentes para adotar todo o catálogo Grid402.
- Como **criador de agente ElizaOS ou AgentKit**, quero actions nativas para `token-safety`, `prediction-markets`, `chain-telemetry`, `sec-company`, `vuln-audit` e `batch` para construir bots DeFi/research pagando via x402.
- Como **usuário de n8n**, quero operar todos os 31 serviços no nó `n8n-nodes-grid402` e importar templates prontos de KYB/FinOps para colocar automações pagas em produção em minutos.
- Como **fundador do Grid402**, quero um script automatizado que valide saldo SOL + ATA SPL USDC na carteira oficial e testes confirmando o desafio `402` com Solana habilitada para ativar `GRID402_SOLANA_X402_ENABLED=true` com segurança.

## 6. Requisitos funcionais
| ID | Requisito | Prioridade (Must/Should/Could) |
|----|-----------|--------------------------------|
| RF01 | **Paridade Node/TS SDK (`sdk/node/`):** adicionar métodos `tokenSafety`, `predictionMarkets`, `secCompany`, `vulnAudit`, `chainTelemetry` e `batch`; migrar `emailVerify` internamente de `GET` para `POST /api/v1/email-verify` (mantendo assinatura retrocompatível); atualizar `grid402.d.ts`, `User-Agent`, versão `2.9.0 → 2.10.0`, `sdk/node/README.md` e `sdk/README.md`. | Must |
| RF02 | **Paridade Python SDK (`python/`) + Remoção de `sdk/python/`:** adicionar métodos `token_safety`, `prediction_markets`, `sec_company`, `vuln_audit`, `chain_telemetry` e `batch` em `python/grid402/client.py`; migrar `email_verify` para `POST /api/v1/email-verify`; atualizar versão `2.6.0 → 2.7.0`, `User-Agent` e `python/README.md`; remover integralmente `sdk/python/` e atualizar todas as referências em docs/scripts/CI. | Must |
| RF03 | **Paridade `integrations/n8n/` (`n8n-nodes-grid402`):** adicionar operações para os 6 novos serviços (`token-safety`, `prediction-markets`, `sec-company`, `vuln-audit`, `chain-telemetry`, `batch`), migrar `email-verify` para `POST`, atualizar versão `1.0.2 → 1.1.0` e validar build TypeScript (`npm run build`). | Must |
| RF04 | **Paridade `integrations/elizaos/`:** adicionar actions para `token-safety`, `prediction-markets`, `chain-telemetry`, `sec-company`, `vuln-audit` e `batch`, exportar no plugin principal, atualizar versão `1.0.1 → 1.1.0` e validar build/testes. | Must |
| RF05 | **Paridade `integrations/agentkit/`:** adicionar suporte/actions aos 6 novos serviços (`token-safety`, `prediction-markets`, `chain-telemetry`, `sec-company`, `vuln-audit`, `batch`) e `POST /email-verify`, atualizando README/exemplos do pacote. | Must |
| RF06 | **Template 1 — DeFi Guardrails (`examples/`):** criar script/template pronto executando verificação pré-swap (`token-safety` + `chain-telemetry` + `ofac`) com suporte a Session Pass e x402, acompanhado de instruções de uso. | Must |
| RF07 | **Template 2 — DevSecOps CI/CD (`examples/`):** criar workflow GitHub Actions de referência usando `vuln-audit` (OSV + CISA KEV) para auditar dependências de `package.json`/`requirements.txt` em PRs via `GRID402_SESSION_PASS`. | Must |
| RF08 | **Template 3 — KYB BR / FinOps Research (`examples/`):** criar template n8n (JSON importável) / script de referência utilizando `batch` + `dossier` (KYB) e `sec-company` + `prediction-markets` (FinOps), atualizando `examples/README.md` (incluindo correção do preço do CNPJ para `0.0100 USDC`). | Must |
| RF09 | **Validador de Prontidão Solana x402 (`scripts/check_solana_readiness.php`):** criar script CLI PHP que consulta o RPC Solana configurado para a carteira oficial (`GRID402_SOLANA_WALLET`), verifica saldo SOL > 0, verifica existência da ATA SPL USDC (`EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v`) e valida que o desafio `HTTP 402` inclui a rede `solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp` quando `GRID402_SOLANA_X402_ENABLED=true`. | Must |
| RF10 | **Prontidão de Ativação Solana em Config/Docs:** atualizar `.env.example` e documentação de ativação Solana com o comando do validador pré-voo e passos claros para ligar `GRID402_SOLANA_X402_ENABLED=true` em produção. | Should |
| RF11 | **Testes Automatizados e CI:** adicionar testes cobrindo os 6 novos métodos e `POST /email-verify` no Node SDK, Python SDK e integrações, além de testes do validador/desafio Solana x402; garantir que `.github/workflows/ci.yml` execute todas as suítes com sucesso. | Must |

## 7. Requisitos não funcionais
- **Compatibilidade Retroativa:** zero breaking changes nas assinaturas existentes de `sdk/node` e `python` (`emailVerify` / `email_verify` mudam apenas o verbo HTTP interno para `POST` com body JSON).
- **Zero-PII:** `emailVerify` / `email_verify` em todos os SDKs e integrações nunca deve enviar e-mail em query string (`?email=...`), usando exclusivamente `POST` com JSON body.
- **Segurança:** `scripts/check_solana_readiness.php` é estritamente somente leitura (não assina transações, não expõe chaves privadas nem segredos do `.env` na saída).
- **Qualidade de Build:** todos os pacotes JS/TS (`sdk/node`, `integrations/n8n`, `integrations/elizaos`, `integrations/agentkit`) e Python (`python/`) devem passar nos respectivos linters/builds/testes locais e no CI.

## 8. Fluxos e UX
- **Fluxo SDK (`Node` / `Python`):** desenvolvedor chama `client.tokenSafety({ chain: 'base', address: '0x...' })` ou `client.batch([{ service: 'cnpj', params: { cnpj: '...' } }])` → SDK envia requisição autenticada (`X-Payment` / x402 / Sandbox) → recebe payload tipado + `_oracle_proof`.
- **Fluxo Template DevSecOps:** usuário copia o YAML do exemplo para `.github/workflows/`, define `GRID402_SESSION_PASS` nos Secrets do repo → cada PR consulta `/api/v1/vuln-audit` e falha/comenta se houver CVE crítico/CISA KEV.
- **Fluxo Solana Pré-Voo:** operador executa `php scripts/check_solana_readiness.php` → script imprime status claro (`SOL balance`, `USDC ATA`, `402 challenge solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp`) e retorna exit code `0` (pronto) ou `1` (pendência específica).

## 9. Métricas de sucesso
- 100% dos 31 serviços presentes e testados em Node SDK, Python SDK, n8n, ElizaOS e AgentKit.
- 0 referências quebradas a `sdk/python/` em todo o repositório.
- 3 templates validados e documentados em `examples/README.md`.
- `php scripts/check_solana_readiness.php` retornando exit code `0` contra a carteira Solana oficial em mainnet.
- Aumento de consultas pagas via SDKs/Integrações e entrada das primeiras liquidações pagas via Solana x402 após deploy.

## 10. Riscos, dependências e premissas
- **Dependência de RPC público Solana:** RPCs públicos (`api.mainnet-beta.solana.com`) podem sofrer rate limit eventual. *Mitigação:* `scripts/check_solana_readiness.php` suporta `GRID402_SOLANA_RPC_URL` customizável e fallback de RPCs públicos com timeout controlado.
- **Builds de pacotes TypeScript em integrações (`n8n`, `elizaos`, `agentkit`):** podem exigir `npm install` local ou dependências específicas. *Mitigação:* validar `package.json` de cada pacote antes de editar e garantir compatibilidade com Node 20 do CI.
- **Risco de regressão ao remover `sdk/python/`:** scripts ou workflows antigos podem apontar para `sdk/python/`. *Mitigação:* grep global por `sdk/python` em todo o repositório antes de finalizar.

## 11. Questões em aberto
- Nenhuma — todas as decisões de escopo, remoção do legado `sdk/python/` e prontidão Solana foram alinhadas no Grill-me.
