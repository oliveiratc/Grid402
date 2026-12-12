# mcp-conversion Specification

## Purpose

Otimizar a conversão e o onboarding do canal MCP do Grid402: oferecer uma degustação automática no `/mcp` hospedado, retornar preview acionável nas respostas `402`, documentar o Remote MCP em `/pass`, `/agents` e na home, e manter os manifestos e a documentação do `grid402-mcp` consistentes (37 tools / 35 serviços).

## Requirements

### Requirement: Degustação e Preview no /mcp Hospedado
`MCP_AUTO_TRIAL_DAILY_LIMIT` MUST default to `1` (1 free daily call per IP for data tools, never for `grid402_pass`, overridable via `GRID402_MCP_AUTO_TRIAL_DAILY_LIMIT`). Unpaid `PaymentRequired` responses MUST include a `preview` block and concise English checkout CTAs.

#### Scenario: Primeira chamada gratuita por IP no /mcp
- **WHEN** um cliente MCP chama uma ferramenta de dados sem credencial pela primeira vez no dia
- **THEN** o servidor executa a consulta em modo `mcp_sandbox` e retorna os dados com `_trial_notice`

#### Scenario: Chamada bloqueada após esgotar o trial
- **WHEN** o cliente já consumiu sua cota diária de auto-trial no `/mcp` e chama sem pagamento
- **THEN** o servidor retorna `PaymentRequired` com `preview` do serviço e links diretos de checkout (Stripe USD, Pix BRL e x402 v2)

### Requirement: Onboarding Remote MCP em /pass, /agents e Home
`pass.php`, `agents.php` e `index.php` MUST expose copy-paste Remote MCP configuration (`https://grid402.online/mcp` with `Authorization: Bearer <token>`) and replace the broken Smithery 404 tab.

#### Scenario: Sucesso na compra de Session Pass
- **WHEN** um usuário conclui a compra de um Session Pass em `/pass`
- **THEN** a tela exibe o snippet JSON pronto para Remote MCP além de cURL e stdio

#### Scenario: Aba Remote MCP na home
- **WHEN** um visitante abre as opções de integração na home (`index.php`)
- **THEN** encontra a aba Remote MCP (Zero Install) funcional no lugar da aba Smithery 404

### Requirement: Padronização grid402-mcp e Metadados (37 tools / 35 serviços)
`mcp/tools.mjs` MUST present `CHECKOUT_OPTIONS` in clear English (keeping Pix BRL option), and all manifests/docs MUST consistently state 37 tools and 35 services without `&` in protected docs.

#### Scenario: Validação de paridade e documentação
- **WHEN** a suíte de testes (`test_agentkit_integration.php`, `test_mcp.mjs`) é executada
- **THEN** todos os manifestos e READMEs passam sem `&` e com contagem consistente
