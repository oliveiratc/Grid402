# Spec Delta

## ADDED Requirements

### Requirement: Persistência e Retomada Cross-Browser do Pix Pendente e Aprovado
O checkout `/pass` MUST persistir e retomar cobranças Pix pendentes (`g402_pending_mp_pix`) e aprovadas (`g402_approved_mp_order`) em `sessionStorage` vinculadas simultaneamente à aba (`window.name`) e à entrada do histórico, utilizando `window.navigation.currentEntry.key` como mecanismo primário quando disponível e fallback `history.state.g402PixEntryKey` (gravado via `history.replaceState` com prefixo `hs:`) quando a Navigation API estiver ausente (Safari/iOS, Firefox e navegadores in-app).

#### Scenario: Retomada no Chromium usa window.navigation.currentEntry.key como primário
- **GIVEN** um navegador com suporte a `window.navigation.currentEntry.key`
- **WHEN** o usuário gera um Pix em `/pass` e recarrega a aba ou retorna de outra rota na mesma entrada de histórico
- **THEN** o registro salvo em `sessionStorage` MUST preservar `tabName` e o `entryKey` nativo de `window.navigation.currentEntry.key` sem prefixo adicional
- **AND** o QR Code, o countdown restante e o polling MUST ser restaurados sem criar novo pedido `POST /api/v1/pass/mp-pix`

#### Scenario: Retomada em navegador sem window.navigation usa history.state e tabName
- **GIVEN** um navegador onde `window.navigation` está indisponível (como Safari/iOS, Firefox ou webview in-app)
- **WHEN** o usuário gera um Pix em `/pass` e recarrega a página ou retorna via histórico na mesma aba
- **THEN** `savePendingPix()` MUST gravar um identificador UUID com prefixo `hs:` em `history.state.g402PixEntryKey` (preservando outras propriedades existentes em `history.state`) e `tabName` em `window.name`
- **AND** no `DOMContentLoaded` o QR Code, o código Copia e Cola, o countdown e o polling MUST ser restaurados normalmente

#### Scenario: Popup ou aba independente sem chave de histórico correspondente permanece isolada
- **GIVEN** uma aba original com cobrança Pix pendente persistida (seja via `window.navigation` ou via fallback `history.state`)
- **WHEN** um popup (`window.open`), uma nova aba ou uma aba com `sessionStorage` ou `window.name` copiados isoladamente abre `/pass`
- **THEN** a página não deve restaurar o QR Code nem iniciar polling do pedido alheio e MUST limpar a referência inválida em `sessionStorage`

#### Scenario: Ordem aprovada também persiste com fallback history.state sem window.navigation
- **GIVEN** um navegador sem `window.navigation` e uma cobrança Pix recém-aprovada na mesma aba
- **WHEN** `rememberApprovedMpOrder()` é executado e o usuário recarrega a página antes de copiar o token
- **THEN** `g402_approved_mp_order` MUST persistir com `tabName` e `entryKey` (`hs:<uuid>`) e permitir restaurar o status aprovado da mesma entrada de histórico

## MODIFIED Requirements

### Requirement: Aceite Clickwrap, Arrependimento CDC/UE e Identificação Legal no Checkout
As interfaces (`/pass`, `/dossie-kyb`, `/lote-cnpj`) SHALL exigir aceite explícito em checkbox vinculado a `/terms` e `/privacy` antes de cobrar, exibir identificação legal do operador e informar arrependimento em 7 dias (BR) e início imediato (UE). Em `/pass`, se desmarcado ao pagar, a UI SHALL abrir modal/bottom-sheet contextual desmarcado por padrão, sem rolagem forçada.

#### Scenario: Checkout bloqueia pagamento sem aceite de termos e exibe regras de arrependimento
- **WHEN** um visitante acessa `/pass`, `/dossie-kyb` ou `/lote-cnpj` para iniciar um pagamento Pix, Cartão ou Assinatura
- **THEN** a interface SHALL exibir checkbox obrigatório de aceite de `/terms` e `/privacy` (incluindo ciência da regra CDC Art. 49 de 7 dias e solicitação expressa de início imediato nos termos da Diretiva UE 2011/83/UE Art. 16(m)) e manter o disparo de cobrança bloqueado enquanto não marcado
- **AND** o rodapé SHALL exibir a identificação legal e canal de DPO parametrizados em `.env`.

#### Scenario: Modal contextual de consentimento em /pass evita rolagem forçada e prossegue após aceite explícito
- **GIVEN** um visitante em `/pass` com `#pass-clickwrap-consent` desmarcado
- **WHEN** clica em qualquer botão de pagamento (`Pix`, `Checkout Pro`, `Assinatura MP`, `Stripe USD` ou `Web3`)
- **THEN** a página não deve disparar cobrança nem rolar para o topo, e MUST abrir um diálogo modal/bottom-sheet (`role="dialog"`, `aria-modal="true"`) exibindo o resumo do plano selecionado e o checkbox legal `#pass-clickwrap-modal-consent` desmarcado por padrão
- **AND** ao marcar o checkbox do modal e clicar em `"Concordar e continuar"` / `"Agree and continue"`, o sistema MUST sincronizar `#pass-clickwrap-consent`, fechar o modal e executar imediatamente a ação de checkout pendente exatamente uma vez

#### Scenario: Fechamento do modal sem aceite não dispara cobrança e preserva checkbox desmarcado
- **GIVEN** o modal contextual de consentimento aberto em `/pass`
- **WHEN** o usuário fecha pelo botão `×`, clica no backdrop ou pressiona `Escape` sem confirmar
- **THEN** nenhuma requisição de pagamento é enviada, ambos os checkboxes permanecem desmarcados e o foco retorna ao botão de pagamento acionado originalmente
