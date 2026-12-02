# Spec Delta

## MODIFIED Requirements

### Requirement: Cobertura Completa de Conteúdo, Modais e Card de Conversão x402 (REQ-I18N-003)
Todos os textos estáticos e dinâmicos da interface pública (Hero, micro-serviços, Calculadora de ROI, Playground, Card de Desbloqueio Web3 x402, Console, Modais, páginas `/terms`, `/privacy`, `/cookies`, `/dpa`, `/trust`, checkboxes clickwrap, Classificação Determinística do Dossiê e Rodapé) SHALL possuir versão em português e inglês em `public_html/assets/js/i18n.js`, sem uso do caractere `&` literal em textos descritivos.

#### Scenario: Abertura de modais e desafio 402 em Inglês
- GIVEN que o idioma ativo é Inglês (`en`)
- WHEN o usuário recebe um desafio HTTP 402 no Playground ou abre o modal Web3
- THEN todos os títulos, botões de desbloqueio em 1 clique, QR Code e termos legais devem ser exibidos em inglês.

#### Scenario: Páginas legais e rótulos de conformidade alternam entre PT-BR e EN
- **GIVEN** que o usuário acessa `/terms`, `/privacy`, `/cookies`, `/dpa`, `/trust` ou `/dossie-kyb`
- **WHEN** alterna o seletor de idioma entre `EN` e `PT`
- **THEN** o texto completo da política, consentimentos clickwrap, identificação do operador e rótulo `Classificação Determinística de Regras (Pronta para IA)` / `Deterministic Rule-Based Classification (AI-Ready)` SHALL atualizar imediatamente sem `&` literal nas chaves descritivas.

### Requirement: Extrato Detalhado e Exportação CSV/JSON no /payment-dashboard (REQ-I18N-004)
A página pública `/payment-dashboard` SHALL receber o token `pass_g402_...` preferencialmente via cookie seguro `g402_pass_token` ou formulário `POST` (redirecionando via `302` para URL limpa sem `?token=` se acessada via `GET ?token=` legado), exibindo a tabela de extrato recente com filtros por `endpoint` e `outcome`, aviso sobre retenção de `200` eventos com link de suporte (`contato@grid402.online`) e exportação CSV/JSON sem propagar `?token=` em URLs de navegação, totalmente traduzida em Inglês padrão e Português (`PT`).

#### Scenario: Consulta e troca de idioma no extrato do /payment-dashboard
- **GIVEN** um cliente acessando `/payment-dashboard` com token válido via cookie/`POST` (ou acessando `GET /payment-dashboard?token=pass_g402_...` legado)
- **WHEN** a requisição é processada em Inglês padrão e alternada para Português via seletor `PT | EN`
- **THEN** o acesso GET com `?token=` SHALL gravar o cookie seguro e redirecionar (`HTTP 302`) para `/payment-dashboard` sem `?token=` na URL
- **AND** o HTML SHALL apresentar os rótulos em Inglês por padrão, botões válidos de exportação CSV e JSON sem expor `?token=` na navegação da página, estado vazio amigável quando sem resultados e tradução integral via chaves no `public_html/assets/js/i18n.js`.
