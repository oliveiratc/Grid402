# PRD: Checkout Cartão USD Nativo (Stripe), E-mail Bilíngue e /pass Internacionalizado

**Status:** Aprovado
**Data:** 2026-12-02
**Autor:** Thiago + Agente

## 1. Contexto e problema
O Grid402 está em validação inicial (< R$ 500/mês) com predominância de tráfego global vindo de agentes e desenvolvedores internacionais (MCP, GitHub, npm, PyPI). Hoje existe um vazamento crítico nesse canal:
1. **Redirecionamento obrigatório para o RapidAPI:** visitantes em inglês (`EN`) que entram em `/pass` sem carteira USDC são enviados para fora do site (RapidAPI), onde o Grid402 perde 20% de taxa por transação, perde o e-mail/relacionamento do comprador e não consegue ofertar top-up nem assinatura própria do Session Pass (`pass_g402_...`).
2. **Assinaturas bloqueadas em PT-BR/BRL:** a seção `#monthly-subscriptions` em `public_html/pass.php` está hardcoded em português e só aceita Mercado Pago (BRL).
3. **E-mail pós-compra apenas em português:** compradores internacionais precisam receber o token e as instruções de uso em inglês via Resend.

Como a conta Stripe Brasil já está ativa (CPF, com repasse em BRL), é possível habilitar **Stripe Checkout em USD** diretamente no `/pass` com ~94% de margem líquida, recebendo via Cartão, Apple Pay e Google Pay.

## 2. Objetivos
- Substituir o redirecionamento obrigatório para RapidAPI pelo **Stripe Checkout USD nativo** direto em `/pass` (`Starter $5`, `Pro Monthly $15/mês`, `Fleet Monthly $49/mês`).
- Emitir e recarregar Session Passes `pass_g402_...` de forma segura (HMAC `Stripe-Signature`) e idempotente após confirmação do webhook Stripe, com retorno imediato do token na tela de sucesso.
- Internacionalizar 100% a página `/pass` (PT-BR → Pix/Assinatura MP + USDC; EN → Stripe USD + USDC) e tornar bilíngue (`pt-BR` / `en`) o envio de e-mail transacional via Resend (`mailer.php`).
- Dar visibilidade real no `/admin` para vendas, conversão e MRR em USD ao lado dos indicadores em BRL.

## 3. Não objetivos (fora do escopo)
- Substituir o Mercado Pago em cobranças BRL (Pix e Assinaturas BRL continuam exclusivamente no Mercado Pago).
- Implementar Stripe Customer Billing Portal para troca de cartão ou faturas customizadas nesta entrega.
- Implementar os tiers B2B/Anuais BRL (`business_monthly` R$ 249, planos anuais) e `stale-if-error` CGU/BrasilAPI — previstos para o Pilar 2C.
- Alterar preços de endpoints M2M ou x402.

## 4. Público-alvo e personas
- **Desenvolvedor / Builder Global (EN — API / MCP / SDKs):** encontra o Grid402 via GitHub/MCP/npm/PyPI, prefere pagar `$5` avulso ou `$15/$49` por mês no cartão/Apple Pay sem configurar wallet crypto, e espera receber o token na hora na tela e por e-mail em inglês.
- **Comprador Brasileiro (PT-BR):** continua utilizando Pix e Assinaturas BRL via Mercado Pago sem qualquer mudança ou perda de fluxo.
- **Fundador / Operador do Grid402 (Admin):** acompanha no `/admin` o funil de checkout BRL e USD, conversões e MRR consolidado por moeda.

## 5. Histórias de usuário
- Como **desenvolvedor internacional em `/pass`**, quero escolher `Starter ($5 / 1.000 créditos)`, `Pro Monthly ($15/mês / 3.500 créditos)` ou `Fleet Monthly ($49/mês / 15.000 créditos)` e pagar com cartão em USD (ou recarregar um pass existente) para começar a usar o Session Pass imediatamente.
- Como **comprador via Stripe USD**, quero visualizar meu token `pass_g402_...` logo ao voltar do Stripe Checkout e receber o mesmo token e instruções por e-mail em inglês para integrá-lo ao meu agente sem risco de perda.
- Como **usuário alternando o idioma em `/pass`**, quero que toda a interface (incluindo assinaturas mensais e planos) acompanhe o idioma escolhido (`PT-BR` vs. `EN`), priorizando os meios de pagamento adequados à minha moeda.
- Como **fundador**, quero que webhooks da Stripe sejam validados por assinatura criptográfica (`Stripe-Signature`) e que renovações e vendas USD apareçam no `/admin` sem duplicação de créditos.

## 6. Requisitos funcionais
| ID | Requisito | Prioridade (Must/Should/Could) |
|----|-----------|--------------------------------|
| RF01 | **Serviço Stripe Checkout USD (`public_html/services/stripe.php`):** implementar cliente em PHP cURL puro (zero Composer) suportando os 3 tiers USD: `starter_usd` (`$5` / `1.000 cr` / `180d`, com suporte a `topup_pass_token` em pass compatível), `pro_monthly_usd` (`$15/mês` / `3.500 cr` cumulativos / `+45d`) e `fleet_monthly_usd` (`$49/mês` / `15.000 cr` cumulativos / `+45d`), configurando `statement_descriptor` / `statement_descriptor_suffix` como `GRID402`. | Must |
| RF02 | **Rotas de API Stripe (`public_html/index.php` e `.htaccess`):** expor `POST /api/v1/pass/stripe-checkout`, `POST /api/v1/pass/stripe-webhook` e `GET /api/v1/pass/stripe-session-status`, retornando HTTP `503` claro (fail-safe) se `GRID402_STRIPE_SECRET_KEY` não estiver configurada. | Must |
| RF03 | **Validação Criptográfica de Webhook (`Stripe-Signature`):** validar obrigatoriamente o header `Stripe-Signature` via HMAC-SHA256 com `GRID402_STRIPE_WEBHOOK_SECRET`, janela máxima de timestamp de `300s` e comparação em tempo constante (`hash_equals`), rejeitando qualquer payload inválido/expirado com HTTP `400`. | Must |
| RF04 | **Idempotência, Emissão/Top-Up e Renovações (`stripe_orders.json` / `stripe_subscriptions.json`):** processar de forma atômica (`flock`) e idempotente os eventos `checkout.session.completed`, `invoice.paid` e `customer.subscription.deleted`, garantindo que replays de webhook ou múltiplas consultas de status nunca emitam passes ou créditos duplicados. | Must |
| RF05 | **E-mail Transacional Bilíngue (`mailer.php` + `email_session_pass_en.html`):** criar `public_html/templates/email_session_pass_en.html`, adicionar suporte a idioma (`lang: 'pt-BR' | 'en'`) em `public_html/services/mailer.php` e disparar em inglês (`en`) nas aprovações/renovações Stripe USD (preservando `pt-BR` no Mercado Pago, idempotência, fail-safe e Zero-PII). | Must |
| RF06 | **Internacionalização de `/pass` e Fluxo Pós-Checkout (`public_html/pass.php`):** adicionar atributos `data-i18n` em `#monthly-subscriptions` e nos novos cards Stripe USD; exibir Mercado Pago (BRL) + USDC como padrão em `PT-BR` e Stripe Checkout USD + USDC como padrão em `EN` (com RapidAPI apenas como link secundário discreto); consultar `/api/v1/pass/stripe-session-status` no retorno `?stripe_session_id=...` para exibir o token `pass_g402_...` gerado. | Must |
| RF07 | **Funil e MRR USD no `/admin` (`admin.php` + `trend_analyzer.php`):** ler `stripe_orders.json` e `stripe_subscriptions.json` (ignorando registros de teste/sandbox quando aplicável) para exibir checkouts USD gerados vs. pagos, conversão (%), assinaturas USD ativas e MRR em USD ao lado do funil BRL, mantendo zeros honestos no estado vazio. | Must |
| RF08 | **Atualização de `CHECKOUT_OPTIONS` no MCP (`mcp/tools.mjs`):** atualizar as opções retornadas em erros `402` para destacar o Checkout Cartão USD nativo (`$5`, `$15/mo`, `$49/mo` em `https://grid402.online/pass`) ao lado de Pix BRL e `MCPTRY50`. | Should |
| RF09 | **Documentação de Ambiente (`.env.example`):** documentar `GRID402_STRIPE_SECRET_KEY`, `GRID402_STRIPE_WEBHOOK_SECRET`, `GRID402_STRIPE_CURRENCY` e `GRID402_STRIPE_SUCCESS_URL` / `CANCEL_URL` opcionais. | Should |
| RF10 | **Suíte Automatizada e CI (`tests/test_stripe_usd_checkout.php`):** criar testes cobrindo criação de checkout (avulso, top-up e assinatura), verificação HMAC `Stripe-Signature` (válida, inválida, expirada), idempotência em `checkout.session.completed` / `invoice.paid`, envio de e-mail em inglês e métricas USD no `/admin`, integrando no `.github/workflows/ci.yml`. | Must |

## 7. Requisitos não funcionais
- **Segurança:** chaves `sk_live_...` / `whsec_...` nunca aparecem em HTML, respostas JSON ou logs; validação `hash_equals` obrigatória em `Stripe-Signature`; bloqueio de `topup` em passes com `locked_limits` incompatíveis (mesma proteção contra arbitragem do `finance_pack`); Zero-PII em logs (limpar `customer_email` após envio do e-mail).
- **Performance e Confiabilidade:** timeouts rigorosos nas chamadas cURL à API da Stripe (`connecttimeout = 4s`, `timeout = 10s`); suporte a transport injetável para testes offline 100% determinísticos.
- **Compatibilidade Retroativa:** nenhum fluxo existente do Mercado Pago (Pix/Assinatura BRL) ou x402/USDC pode sofrer alteração de contrato.
- **Acessibilidade e Responsividade:** cards Stripe USD e seletores em `/pass` devem seguir os padrões de contraste, labels acessíveis e layout responsivo já usados na página.

## 8. Fluxos e UX
- **Fluxo EN (Cartão USD):** Usuário acessa `https://grid402.online/pass` (em inglês) → vê **Credit Card / Apple Pay (USD)** com `Starter $5 (1,000 cr)`, `Pro Monthly $15/mo (3,500 cr)` e `Fleet Monthly $49/mo (15,000 cr)` (ou informa um pass existente para top-up no Starter) → clica para pagar → é redirecionado para a URL segura do Stripe Checkout → após pagar, volta para `/pass?stripe_session_id={CHECKOUT_SESSION_ID}` → a página consulta `GET /api/v1/pass/stripe-session-status`, exibe o token `pass_g402_...` para copiar na hora e o cliente recebe o e-mail em inglês via Resend.
- **Fluxo PT-BR:** Usuário vê Pix / Cartão BRL e Assinaturas Mensais BRL via Mercado Pago normalmente, com alternância opcional caso mude o seletor de idioma para EN.
- **Fluxo Fail-Safe (sem chave Stripe no `.env`):** `POST /api/v1/pass/stripe-checkout` responde HTTP `503` com mensagem clara sem gerar erro 500 PHP, e os fluxos USDC / Mercado Pago continuam 100% operacionais.

## 9. Métricas de sucesso
- Redução de 100% do redirecionamento obrigatório de usuários `/pass` para o RapidAPI.
- Conversão das primeiras compras `Starter $5` e assinaturas `Pro $15/mês` / `Fleet $49/mês` nos primeiros 30 dias após ativação das chaves Stripe.
- 0 eventos de webhook Stripe perdidos ou creditados em duplicidade.
- 100% das compras Stripe USD com e-mail entregue em inglês via Resend.

## 10. Riscos, dependências e premissas
- **Configuração no Painel Stripe (usuário):** criar a conta/subconta `Grid402` no login Stripe atual, definir `GRID402` no descriptor da fatura, gerar a Secret Key (`sk_live_...`) e cadastrar o webhook `https://grid402.online/api/v1/pass/stripe-webhook` (eventos `checkout.session.completed`, `invoice.paid`, `customer.subscription.deleted`) para obter `whsec_...` e colar no `.env` da Hostinger.
- **Divergência cambial / taxas:** Stripe cobra taxa internacional + conversão BRL no repasse; valores dos pacotes em USD (`$5 / $15 / $49`) já comportam margem superior a 90%.

## 11. Questões em aberto
- Nenhuma — todas as decisões de canal, precificação USD e e-mail bilíngue foram alinhadas.
