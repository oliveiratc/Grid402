# Spec: Internacionalização e Seletor de Idioma (i18n)

## Purpose
Define o sistema de internacionalização bilíngue (Português e Inglês) da interface pública do Grid402 com detecção de idioma, alternância instantânea no DOM e persistência de preferência do usuário.

## Requirements

### Requirement: Seletor de Idioma no Cabeçalho (REQ-I18N-001)
O cabeçalho da interface pública SHALL conter um seletor acessível permitindo alternar entre Português (`PT`) e Inglês (`EN`), indicando visualmente o idioma ativo e disparando a tradução imediata no DOM sem recarregar a página.

#### Scenario: Alternância para Inglês
- GIVEN que o usuário está na interface pública do Grid402
- WHEN clicar na opção "EN"
- THEN o texto de todos os elementos com chave de tradução deve mudar para inglês e a opção EN deve ficar destacada

#### Scenario: Retorno para Português
- GIVEN que o usuário está visualizando a interface em inglês
- WHEN clicar na opção "PT"
- THEN todos os textos devem voltar para o português do Brasil

---

### Requirement: Persistência de Preferência (REQ-I18N-002)
A preferência de idioma do usuário SHALL ser armazenada em `localStorage` sob a chave `grid402_lang` e restaurada automaticamente em novos acessos, mantendo Inglês (`en`) como idioma primário padrão inicial.

#### Scenario: Primeiro acesso sem preferência salva
- GIVEN que um usuário novo acessa o site pela primeira vez sem `grid402_lang` definido
- WHEN a página é carregada
- THEN o idioma exibido deve ser Inglês (`en`)

#### Scenario: Persistência após recarregamento
- GIVEN que o usuário alterou o idioma para Português (`pt`)
- WHEN recarregar a página ou abrir uma nova aba
- THEN o site deve ser renderizado diretamente em Português (`pt`)

---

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

### Requirement: Página /pass 100% Bilíngue com Roteamento de Pagamento por Idioma e Retorno Stripe
A página `public_html/pass.php` MUST cobrir com `data-i18n` `#monthly-subscriptions`, `#stripe-usd-section` e todas as strings do painel Pix (`#mp-pix-live-text`, `#mp-pix-countdown`, `#btn-mp-verify-now` e `.pix-steps span`), priorizar PT-BR no SSR (`lang="pt-BR"`) e JS em `?method=pix|card` ou tier BRL (exceto `?lang=en`), priorizar Stripe USD + USDC em `EN` (RapidAPI secundário) e fazer polling progressivo (~60s) em `?stripe_session_id=`.

#### Scenario: Renderização bilíngue e seletores de pagamento em /pass
- **GIVEN** a renderização HTML de `public_html/pass.php`
- **WHEN** a página é carregada em `PT-BR` ou alternada para `EN`
- **THEN** `#monthly-subscriptions` e `#stripe-usd-section` MUST conter chaves `data-i18n` correspondentes no dicionário JS (`pt` e `en`) e o fluxo de retorno `?stripe_session_id=` MUST estar ligado a `/api/v1/pass/stripe-session-status`

#### Scenario: URLs Pix ou tiers BRL sem lang explícito renderizam integralmente em PT-BR
- **GIVEN** um visitante acessando `/pass?tier=micro&method=pix` ou `/pass?tier=starter` sem `?lang=en`
- **WHEN** o HTML SSR é entregue e o script de inicialização executa no navegador
- **THEN** o atributo `<html lang>` SSR MUST ser `pt-BR`
- **AND** `resolvedInitialLang` no `DOMContentLoaded` MUST resolver para `pt` mesmo que `currentLanguage` global tenha valor padrão `en` (exceto se `?lang=en` for passado explicitamente na URL)
- **AND** todos os rótulos do painel Pix e do modal clickwrap contextual MUST aparecer em Português do Brasil sem mistura com Inglês

#### Scenario: Alternância de idioma atualiza todas as strings dinâmicas e estáticas do painel Pix
- **GIVEN** a página `/pass` aberta com ou sem QR Code Pix ativo
- **WHEN** o usuário alterna o seletor de idioma entre `PT` e `EN`
- **THEN** `#mp-pix-live-text`, `#mp-pix-countdown`, `#btn-mp-verify-now` e os 3 rótulos de `.pix-steps span` MUST refletir imediatamente o idioma escolhido via chaves `data-i18n` sem caractere `&` literal nos textos descritivos

#### Scenario: Retorno Stripe executa polling progressivo de aproximadamente 60 segundos com feedback visual
- **GIVEN** um usuário retornando de pagamento para `/pass?stripe_session_id=cs_test_123`
- **WHEN** o status inicial da sessão retorna `pending` nas primeiras consultas e só é aprovado depois de 10 segundos (por exemplo, na 5ª ou 6ª tentativa)
- **THEN** `checkStripeSessionWithPolling()` MUST consultar `/api/v1/pass/stripe-session-status` seguindo a cadência `[2000, 2000, 3000, 5000, 8000, 10000, 15000, 15000]` ms (~60s totais) exibindo progresso textual localizado (`attempt/total` e estado de espera)
- **AND** caso o token seja emitido durante a janela, MUST exibir o Session Pass imediatamente; caso todas as tentativas permaneçam `pending`, MUST manter visível o botão manual `Refresh Payment Status` / `Atualizar Status do Pagamento`
