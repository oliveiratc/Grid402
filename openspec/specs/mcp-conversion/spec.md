# mcp-conversion Specification

## Purpose

Otimizar a conversão e o onboarding do canal MCP do Grid402: oferecer uma degustação automática no `/mcp` hospedado, retornar preview acionável nas respostas `402`, documentar o Remote MCP em `/pass`, `/agents` e na home, e manter os manifestos e a documentação do `grid402-mcp` consistentes (37 tools / 35 serviços).

## Requirements

### Requirement: Degustação e Preview no /mcp Hospedado
`MCP_AUTO_TRIAL_DAILY_LIMIT` MUST default to `0` (immediate `@x402/mcp` challenge per IP, overridable via `GRID402_MCP_AUTO_TRIAL_DAILY_LIMIT`). Unpaid `PaymentRequired` responses MUST include a `preview` block and concise English checkout CTAs.

#### Scenario: Primeira chamada gratuita por IP no /mcp
- **WHEN** `GRID402_MCP_AUTO_TRIAL_DAILY_LIMIT` está configurado maior que `0` e um cliente MCP chama uma ferramenta de dados sem credencial pela primeira vez no dia
- **THEN** o servidor executa a consulta em modo `mcp_sandbox` e retorna os dados com `_trial_notice`

#### Scenario: Chamada bloqueada após esgotar o trial
- **WHEN** o cliente não possui cota de auto-trial disponível (padrão `0` ou cota diária esgotada) e chama sem pagamento
- **THEN** o servidor retorna `PaymentRequired` com `_meta["x402/error"]`, cabeçalho `PAYMENT-REQUIRED`, `preview` do serviço e links diretos de checkout (Stripe USD, Pix BRL e x402 v2)

### Requirement: Onboarding Remote MCP em /pass, /agents e Home
`pass.php`, `agents.php` e `index.php` MUST expose copy-paste Remote MCP configuration (`https://grid402.online/mcp` with `Authorization: Bearer <token>`) and replace the broken Smithery 404 tab.

#### Scenario: Sucesso na compra de Session Pass
- **WHEN** um usuário conclui a compra de um Session Pass em `/pass`
- **THEN** a tela exibe o snippet JSON pronto para Remote MCP além de cURL e stdio

#### Scenario: Aba Remote MCP na home
- **WHEN** um visitante abre as opções de integração na home (`index.php`)
- **THEN** encontra a aba Remote MCP (Zero Install) funcional no lugar da aba Smithery 404

### Requirement: Padronização grid402-mcp e Metadados (38 tools / 36 serviços)
`mcp/tools.mjs` MUST present `CHECKOUT_OPTIONS` in clear English (keeping Pix BRL option), and all manifests/docs MUST consistently state 38 tools and 36 services without `&` in protected docs.

#### Scenario: Validação de paridade e documentação
- **WHEN** a suíte de testes (`test_agentkit_integration.php`, `test_mcp.mjs`) é executada
- **THEN** todos os manifestos e READMEs passam sem `&` e com contagem consistente de 38 tools e 36 serviços

### Requirement: Telemetria Estruturada do Funil /mcp (Zero-DB e Zero-PII)
O servidor `/mcp` MUST registrar de forma atômica e Zero-PII os eventos de `initialize`, `tools/list`, `tools/call` gratuitas, desafios `402`, execuções `sandbox`, falhas por categoria fixa e conversões pagas (`channel === 'mcp'`) em `mcp_metrics.json`, com séries diárias no fuso `America/Sao_Paulo` e retenção máxima de 60 dias.

#### Scenario: Descoberta e chamada gratuita registradas no funil
- **WHEN** um cliente MCP executa `initialize`, `tools/list` e `tools/call` para `grid402_summary`
- **THEN** `mcp_metrics.json` incrementa atomicamente os respectivos contadores do dia e do acumulado sem armazenar IP bruto, token, email ou payload

#### Scenario: Chamada paga ou desafio 402 com cardinalidade controlada
- **WHEN** um cliente MCP aciona uma ferramenta paga (recebendo `402`, falha ou `200` pago) ou uma ferramenta desconhecida
- **THEN** ferramentas válidas incrementam suas métricas por `tool`, ferramentas desconhecidas são agrupadas em `_unknown` e categorias de falha usam exclusivamente o conjunto fechado permitido

#### Scenario: Resistência à concorrência e rotação de logs
- **WHEN** múltiplas requisições simultâneas atingem `/mcp` ou `requests.jsonl` é rotacionado ao atingir 10 MB
- **THEN** `mcp_metrics.json` mantém JSON íntegro via `flock(LOCK_EX)` e preserva os contadores acumulados e dos últimos 7 dias

### Requirement: Recuperação Acionável em Erros 402 e 429 (MCP e REST)
Respostas de falha de pagamento (`402` para `insufficient_funds` ou `payment_rejected`) e de cota esgotada (`429` para `sandbox_rate_limited`) em `/mcp` e nas APIs REST MUST incluir o objeto aditivo `recovery_options` com alternativas multi-chain USDC, Session Pass (Stripe USD e Pix BRL) e RapidAPI, sem quebrar campos `x402 v2` existentes.

#### Scenario: Falha insufficient_funds em /mcp
- **WHEN** um cliente MCP envia uma prova `x402` que falha por `insufficient_funds`
- **THEN** a resposta preserva `_meta["x402/error"]` e `PAYMENT-REQUIRED`, inclui `_meta["grid402/recovery"]` com `reason_category: "insufficient_funds"`, redes USDC alternativas, URLs de Session Pass e RapidAPI, e destaca orientação de recuperação no texto de erro

#### Scenario: Falha insufficient_funds em REST
- **WHEN** um cliente REST recebe HTTP `402` por `insufficient_funds` ou `payment_rejected` em `/api/v1/*`
- **THEN** o JSON mantém `x402Version: 2`, `accepts[]` e `message`, e adiciona `recovery_options` e `upgrade_to_production` com alternativas multi-chain, Stripe USD, Pix Micro/Starter e RapidAPI

#### Scenario: Limite diário de Sandbox (429) em /mcp
- **WHEN** um cliente MCP atinge o limite diário `sandbox_rate_limited` (`429`)
- **THEN** a resposta inclui `_meta["grid402/recovery"]` com `reason_category: "sandbox_rate_limited"`, `retry_after_seconds` quando disponível e links diretos para Micro (`R$ 4,90`), Starter (`R$ 12` / `$5 USD`) e RapidAPI
