# PRD: Retenção, Recompra e Visibilidade de Funil (M2M + Humano)

**Status:** Aprovado
**Data:** 2026-12-02
**Autor:** Thiago + Agente

## 1. Contexto e problema
O Grid402 encontra-se em estágio de validação inicial (< R$ 500/mês), com a maior parte da receita atual originada de **agentes autônomos globais pagando via x402/USDC (API/MCP)** e um funil humano brasileiro (Pix/Assinatura em `/pass`, `/dossie-kyb` e `/lote-cnpj`) submonetizado.

A auditoria de faturamento identificou 4 vazamentos diretos de retenção e recompra que impedem dobrar (+100%) a receita:
1. **Quebra abrupta em agentes com Session Pass:** respostas pagas com Session Pass não sinalizam saldo baixo antes de atingir zero, fazendo agentes falharem em produção com `HTTP 402` sem chance de recarga proativa.
2. **Margem corroída em chamadas avulsas x402:** agentes recorrentes pagando requisição a requisição via facilitador PayAI sofrem taxa de liquidação de ~0,00166 USDC (~33% em chamadas de 0,0050 USDC), sem receber qualquer dica programática para migrar para Session Pass USDC (0% fee, <15ms) ou `POST /api/v1/batch`.
3. **Abandono pós-compra no canal Pix/Assinatura:** o template `docs/templates/email_session_pass.html` existe, mas não há envio de e-mail após a aprovação do pagamento. Se o comprador fecha a aba do navegador, perde o token `pass_g402_...`.
4. **Ausência de upgrade para recorrência e cegueira no `/admin`:** as páginas de maior intenção B2B (`/dossie-kyb` e `/lote-cnpj`) não oferecem assinatura mensal (`Pro R$ 29/mês` / `Fleet R$ 99/mês`), e o painel `/admin` não exibe o funil real de checkout (`Pix gerado → pago`) nem MRR de assinaturas ativas.

## 2. Objetivos
- Reduzir quebras inesperadas de agentes com Session Pass ao sinalizar saldo baixo (`< 15%`) via headers HTTP e avisos no MCP antes do esgotamento.
- Incentivar a migração de agentes x402 recorrentes para Session Pass USDC (`$2/$5/$20`) e `POST /api/v1/batch` via headers não-intrusivos, aumentando ticket médio e margem líquida.
- Garantir entrega confiável e idempotente do token `pass_g402_...` por e-mail (via Resend API) em 100% das compras Pix e assinaturas aprovadas quando configurado.
- Aumentar a conversão de usuários web B2B para planos recorrentes inserindo CTAs de assinatura mensal em `/dossie-kyb` e `/lote-cnpj`.
- Dar visibilidade real no `/admin` para o funil de checkout BRL (`mp_orders.json`), MRR/assinantes ativos (`mp_subscriptions.json`) e comparação de receita x402 vs. Session Pass.

## 3. Não objetivos (fora do escopo)
- Implementação de checkout com cartão em USD (Stripe/LemonSqueezy) — previsto para a Fase 2.
- Ativação de Solana x402 em produção (`GRID402_SOLANA_X402_ENABLED`) — previsto para a Fase 2.
- Criação de novos planos `business_monthly` (R$ 249/mês), planos anuais ou alteração de preços de `/dossie-kyb` e `/lote-cnpj` — previsto para a Fase 2.
- Paridade dos 6 novos serviços nos SDKs Node/Python/n8n/ElizaOS/AgentKit — previsto para a Fase 2.
- Migração da persistência JSON/`flock` para SQLite ou refatoração estrutural de `public_html/index.php`.
- Envio de e-mails de marketing em massa ou campanhas de drip/newsletter.

## 4. Público-alvo e personas
- **Desenvolvedor / Operador de Agente Autônomo (Global — x402 / MCP):** integra o Grid402 em agentes (Claude, Cursor, ElizaOS, AgentKit, scripts Python/Node) pagando em USDC ou Session Pass; valoriza sinais machine-readable em headers HTTP e avisos claros no MCP sem quebra de schema JSON.
- **Comprador B2B / Analista Brasileiro (Web — Pix / Assinatura):** acessa `/pass`, `/dossie-kyb` ou `/lote-cnpj`, paga via Pix/Cartão no Mercado Pago e precisa receber o token de acesso por e-mail e ter um caminho claro para plano mensal quando faz múltiplas consultas.
- **Fundador / Operador do Grid402 (Admin):** acessa `/admin` para acompanhar diariamente a conversão de Pix, MRR de assinaturas e divisão de receita entre x402 e Session Pass.

## 5. Histórias de usuário
- Como **operador de agente autônomo com Session Pass**, quero receber headers HTTP (`X-Pass-Low-Balance`, `X-Pass-Remaining`, `X-Pass-Topup-Url`) e aviso no MCP quando meu saldo ficar abaixo de 15% para recarregar o token antes que minhas automações falhem com `402`.
- Como **desenvolvedor usando x402 avulso**, quero receber uma dica não-intrusiva nos headers HTTP sobre economia com Session Pass USDC e `batch` para reduzir meu custo por chamada e latência sem quebrar meu parser JSON.
- Como **comprador via Pix ou Assinatura Mercado Pago**, quero receber meu token `pass_g402_...` e instruções de uso automaticamente por e-mail assim que o pagamento for aprovado para nunca perder meu acesso.
- Como **usuário de `/dossie-kyb` ou `/lote-cnpj`**, quero ver uma opção clara de assinatura mensal (`Pro R$ 29/mês` / `Fleet R$ 99/mês`) com o comparativo de economia para migrar para recorrência quando faço consultas frequentes.
- Como **fundador do Grid402**, quero visualizar no `/admin` o funil real de Pix (gerados vs. pagos e taxa de conversão), MRR/assinantes ativos e receita x402 vs. Session Pass para tomar decisões baseadas em dados reais.

## 6. Requisitos funcionais
| ID | Requisito | Prioridade (Must/Should/Could) |
|----|-----------|--------------------------------|
| RF01 | **Headers de Saldo Baixo em Session Pass:** em toda requisição autenticada via Session Pass em `/api/v1/*`, quando `credits_remaining / credits_total < 0.15` (ou `credits_remaining <= 5`, o que ocorrer primeiro, com `credits_total > 0`), a API deve incluir os headers `X-Pass-Low-Balance: true`, `X-Pass-Remaining: <int>`, `X-Pass-Total: <int>` e `X-Pass-Topup-Url: https://grid402.online/pass`. Quando o saldo for >= 15% e > 5, deve enviar apenas `X-Pass-Remaining` (sem `X-Pass-Low-Balance`). | Must |
| RF02 | **Aviso de Saldo Baixo no MCP (Hosted PHP + stdio Node):** quando uma chamada de tool em `public_html/mcp.php` ou `mcp/tools.mjs` receber `X-Pass-Low-Balance: true`, o MCP deve anexar um bloco de aviso legível ao final do texto retornado (ou campo `_billing_notice` sem remover os dados originais) informando créditos restantes e URL de recarga. | Must |
| RF03 | **Hint de Economia em Chamadas Avulsas x402:** em respostas `HTTP 200` pagas via x402 avulso (não Session Pass e não Sandbox), a API deve retornar headers não-intrusivos `X-Grid402-Savings-Hint: Use Session Pass USDC (0% facilitator fee, <15ms) or POST /api/v1/batch` e `X-Pass-Emit-Url: https://grid402.online/pass`, preservando 100% intacto o corpo JSON da resposta. | Must |
| RF04 | **Serviço de E-mail Transacional via Resend API:** criar `public_html/services/mailer.php` (PHP puro + cURL, sem dependências Composer) lendo `GRID402_RESEND_API_KEY` e `GRID402_MAIL_FROM` (padrão `Grid402 <noreply@grid402.online>`), renderizando `docs/templates/email_session_pass.html` com placeholders dinâmicos (plano, créditos, validade, token e URL do dashboard). | Must |
| RF05 | **Disparo Idempotente Pós-Pix e Pós-Assinatura:** ao aprovar uma ordem em `mercadopago.php` (`mp-webhook` / confirmação) ou ativar/renovar assinatura em `mp_subscriptions.php`, se houver e-mail do pagador, disparar o e-mail uma única vez, persistindo `email_status` (`sent` / `failed` / `skipped_unconfigured` / `skipped_no_email`) e `email_sent_at` no registro da ordem/ciclo para impedir envios duplicados em replays de webhook. | Must |
| RF06 | **Fail-Safe e Zero-PII no E-mail:** se `GRID402_RESEND_API_KEY` estiver vazia, ou se a API da Resend retornar erro/timeout (timeout máximo de 5s), o webhook de pagamento deve concluir normalmente com HTTP 200 (nunca falhar a emissão do pass). O endereço de e-mail do comprador nunca deve ser gravado em texto claro em logs (`requests.jsonl`, `error_log` ou mensagens de erro). | Must |
| RF07 | **CTA de Assinatura Mensal em `/dossie-kyb` e `/lote-cnpj`:** adicionar um banner/card contextual nas páginas `public_html/dossie_kyb.php` e `public_html/lote_cnpj.php` destacando os planos recorrentes (`Pro Mensal R$ 29/mês — 1.500 cr` e `Fleet Mensal R$ 99/mês — 6.000 cr`) com link direto para `/pass#monthly-subscriptions`, respeitando o padrão visual e acessibilidade da página. | Must |
| RF08 | **Painel de Funil Real de Checkout e MRR no `/admin`:** adicionar seção no `public_html/admin.php` (alimentada pela leitura real de `mp_orders.json`, `mp_subscriptions.json` e `metrics.json`, excluindo registros sandbox) exibindo: (a) Pix/Checkout gerados vs. aprovados vs. pendentes e taxa de conversão (%); (b) assinaturas ativas e MRR em BRL; (c) receita/volume por canal (x402 vs. Session Pass). | Must |
| RF09 | **Documentação de Variáveis de Ambiente:** documentar `GRID402_RESEND_API_KEY` e `GRID402_MAIL_FROM` em `.env.example`. | Should |
| RF10 | **Cobertura de Testes Automatizados no CI:** adicionar suíte de testes PHP (com mock/stub de transporte HTTP para Resend, sem chamadas reais externas) cobrindo RF01–RF08 e incluí-la em `.github/workflows/ci.yml`. | Must |

## 7. Requisitos não funcionais
- **Performance:** o envio de e-mail via Resend deve ter timeout rigoroso (`CURLOPT_CONNECTTIMEOUT = 3`, `CURLOPT_TIMEOUT = 5`) para não travar webhooks do Mercado Pago; headers M2M não podem adicionar I/O de disco extra (usar dados já carregados do pass na requisição).
- **Segurança e Privacidade (LGPD / Zero-PII):** `GRID402_RESEND_API_KEY` jamais aparece em logs, HTML ou respostas JSON; e-mails de pagadores não são persistidos em logs nem exibidos em `/admin`; escape HTML obrigatório (`htmlspecialchars`) ao interpolar valores no template de e-mail.
- **Compatibilidade Retroativa:** nenhum campo existente no body JSON de `/api/v1/*` pode ser removido ou alterado de tipo; sinais M2M vão exclusivamente em headers HTTP (e no MCP como aviso complementar).
- **Acessibilidade e Responsividade:** os CTAs em `/dossie-kyb`, `/lote-cnpj` e os novos cards do `/admin` devem manter contraste adequado, navegação por teclado e layout responsivo (mobile e desktop).
- **Custo de Infraestrutura:** R$ 0 adicional (Resend Free Tier até 3.000 e-mails/mês; PHP nativo na Hostinger).

## 8. Fluxos e UX
- **Fluxo M2M — Saldo Baixo:** Agente chama `/api/v1/cnpj` com `X-Payment: pass_g402_...` → Gateway debita créditos → Saldo restante cai para 10% (ex.: 40/400) → Resposta HTTP 200 retorna dados normalmente + headers `X-Pass-Low-Balance: true`, `X-Pass-Remaining: 40`, `X-Pass-Total: 400`, `X-Pass-Topup-Url: https://grid402.online/pass`. Se via MCP, o cliente também vê aviso textual de recarga.
- **Fluxo M2M — x402 Avulso:** Agente paga via x402 EIP-3009 → Resposta HTTP 200 retorna dados normalmente + headers `X-Grid402-Savings-Hint` e `X-Pass-Emit-Url`.
- **Fluxo Humano — Pós-Pix/Assinatura:** Webhook MP confirma pagamento → Pass é emitido/recarregado → Se `email_status !== 'sent'` e há e-mail do pagador:
  - Se `GRID402_RESEND_API_KEY` presente → chama Resend API → grava `email_status: 'sent'` (ou `'failed'` em erro) sem afetar resposta 200 do webhook.
  - Se `GRID402_RESEND_API_KEY` ausente → grava `email_status: 'skipped_unconfigured'`.
  - Em replay do mesmo webhook → detecta `email_status === 'sent'` e não reenvia.
- **Fluxo Admin — Estado Vazio:** quando ainda não existem ordens em `mp_orders.json` ou assinaturas em `mp_subscriptions.json`, o `/admin` exibe zeros (`0`, `0,0%`, `R$ 0,00`) e indicador de ausência de dados reais, nunca números fictícios.

## 9. Métricas de sucesso
- **Recompra / Retenção M2M:** aumento na proporção de top-ups e emissões de Session Pass USDC sobre o total de receita x402 nos 30 dias após deploy.
- **Entrega de Acesso Humano:** taxa de envio bem-sucedido de e-mail transacional >= 98% nas ordens Pix/Assinatura aprovadas (após configurar `GRID402_RESEND_API_KEY`) e 0 envios duplicados.
- **Conversão para Recorrência:** aumento de cliques para `/pass#monthly-subscriptions` originados de `/dossie-kyb` e `/lote-cnpj` e ativação das primeiras assinaturas mensais.
- **Observabilidade de Receita:** 100% dos indicadores de funil Pix e MRR no `/admin` refletindo dados reais dos arquivos de storage.

## 10. Riscos, dependências e premissas
- **Dependência externa (Resend):** exige conta criada, domínio `grid402.online` verificado via DNS (SPF/DKIM na Hostinger) e `GRID402_RESEND_API_KEY` configurada no `.env` de produção. *Mitigação:* comportamento *fail-safe* permite deploy imediato mesmo antes da configuração DNS/chave.
- **Risco de entrega em spam:** e-mails transacionais contendo token sem DKIM/SPF configurado podem cair em spam. *Mitigação:* validar domínio na Resend antes de ativar a chave em produção.
- **Risco de quebra de clientes MCP/API:** clientes rígidos podem falhar se o JSON de resposta mudar. *Mitigação:* todos os sinais em `/api/v1/*` vão exclusivamente via headers HTTP; o body JSON permanece inalterado.

## 11. Questões em aberto
- [ ] Você já possui conta na Resend com o domínio `grid402.online` verificado ou prefere fazer o deploy com `fail-safe` agora e configurar o DNS/chave em seguida?
