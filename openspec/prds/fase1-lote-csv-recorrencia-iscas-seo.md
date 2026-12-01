# PRD: Grid402 Fase 1 — Lote CSV de CNPJs, Recarga/Assinatura Recorrente e Ferramentas Isca de SEO

**Status:** Aprovado  
**Data:** 2026-12-01  
**Autor:** Thiago Campos + Agente  

---

## 1. Contexto e problema

O Grid402 (`https://grid402.online`) já possui infraestrutura estável com 31 micro-serviços operantes, arquitetura Zero-DB na Hostinger, pagamentos multi-chain x402, checkout Pix/Cartão via Mercado Pago (`Micro R$ 4,90` a `Fleet R$ 115,00`) e gerador web de Dossiê 360º KYB (`/dossie-kyb`). Apesar da maturidade técnica, o faturamento orgânico em BRL enfrenta três gargalos práticos de produto:

1. **Ticket baixo e trabalho manual em consultas corporativas:** hoje `/dossie-kyb` consulta apenas 1 CNPJ por vez. Escritórios contábeis, BPOs financeiros, factorings, FIDCs e times de compras precisam higienizar dezenas ou centenas de CNPJs de uma só vez e não têm uma interface self-service para subir um CSV e baixar a planilha enriquecida com situação RFB, Simples/MEI, sanções CGU (CEIS/CNEP) e veredito determinístico.
2. **Churn técnico e ausência de receita recorrente (MRR):** quando os créditos de um `pass_g402_...` acabam, o cliente precisa comprar um novo token e atualizar manualmente suas automações (n8n, Make, ERP, MCP). Além disso, não há opção de recarga (`top-up`) no mesmo token, alerta proativo de saldo baixo nas respostas HTTP nem assinatura mensal automática via Mercado Pago para empresas que desejam previsibilidade.
3. **Baixa captura de tráfego orgânico de topo/meio de funil:** o site possui 6 landing pages estáticas de API, mas nenhuma ferramenta interativa gratuita de alta busca no Google Brasil (como calculadora de dias úteis ANBIMA/D+N ou verificador gratuito de e-mail B2B MX/SPF/DMARC) capaz de atrair decisores diariamente e convertê-los para o `finance_pack`, Session Pass Pix ou API/n8n.
4. **Pequenos atritos de conversão no `/pass`:** o texto do banner Pix ainda sugere preenchimento de e-mail (embora já opcional), o link pós-compra cita `25 APIs` (quando o catálogo já tem `31`), e o HTML/i18n precisa garantir exibição imediata consistente em PT-BR para visitantes brasileiros.

*(A Fase 2 — Checkout USD próprio via Stripe Checkout — será especificada em PRD dedicado logo após a conclusão desta Fase 1.)*

---

## 2. Objetivos

- **Aumentar o ticket médio e a conversão B2B:** disponibilizar o enriquecimento em lote `/lote-cnpj` para até **500 CNPJs por envio**, consumindo créditos do Session Pass (`2 cr` cadastral ou `10 cr` Dossiê 360º KYB) com prévia gratuita dos 3 primeiros CNPJs e Pix inline dimensionado automaticamente para o tamanho do arquivo.
- **Eliminar churn técnico e inaugurar MRR em BRL:** permitir **recarga (`top-up`) no mesmo token `pass_g402_...`** (Pix, Cartão Mercado Pago e USDC), emitir sinalização proativa de saldo baixo e oferecer **2 planos de assinatura mensal cumulativa via Mercado Pago Preapproval** (`Pro Mensal R$ 29/mês = 1.500 cr/mês` e `Fleet Mensal R$ 99/mês = 6.000 cr/mês`).
- **Ampliar aquisição orgânica qualificada:** publicar **2 ferramentas gratuitas interativas 100% SSR em PT-BR** (`/calculadora-dias-uteis-anbima` e `/verificador-email-b2b`) indexadas no `sitemap.xml` e IndexNow, com funil direto para `finance_pack`, Session Pass Pix e APIs correspondentes.
- **Corrigir fricções de conversão em `/pass`:** atualizar copy (e-mail opcional, 31 APIs, suporte a `?topup=pass_g402_...` e aba/seção de Assinatura Mensal).

---

## 3. Não objetivos (fora do escopo)

- **Checkout USD próprio via Stripe:** explicitamente reservado para a **Fase 2** (PRD e change OpenSpec separados).
- **Sistema de login/contas com senha:** preservado o modelo sem cadastro baseado no token `pass_g402_...` e persistência unificada (`grid402_active_pass_token` / cookie `g402_pass_token`).
- **Processamento assíncrono server-side com filas/workers ou banco SQL:** toda a persistência permanece **Zero-DB** (JSON + `flock(LOCK_EX)` fora do `public_html`), e o lote CSV é orquestrado pelo navegador sem armazenar arquivos CSV de clientes no servidor.
- **Emissão automática de NF-e:** fora de escopo nesta entrega (mantidos extrato Zero-PII JSON/CSV e comprovante Mercado Pago).
- **Páginas comparativas SEO adicionais ou consulta gratuita de sanções CGU:** fora do escopo da Fase 1 (apenas as 2 ferramentas interativas aprovadas entram agora).

---

## 4. Público-alvo e personas

1. **Analista Financeiro / Contador / BPO / Factoring (Brasil):** precisa higienizar planilhas com 20 a 500 CNPJs (clientes, fornecedores ou sacados) para checar situação cadastral, Simples Nacional e sanções CGU sem escrever código, baixando Excel/CSV pronto e PDF individual quando houver alerta.
2. **Desenvolvedor / Agência de Automação (n8n, Make, ERPs, IA):** mantém fluxos em produção usando `pass_g402_...` e não quer que a automação pare por falta de saldo nem trocar chaves toda vez que recarregar; prefere recarga em 1 clique no mesmo token ou assinatura mensal com créditos cumulativos.
3. **Analista de Cobrança / Tesouraria / SDR B2B (busca orgânica Google):** pesquisa no Google *"calculadora dias úteis ANBIMA D+N"* ou *"verificar se e-mail existe MX SPF DMARC"*, resolve a necessidade imediata grátis na ferramenta e descobre que pode automatizar via API/n8n por centavos no Pix.

---

## 5. Histórias de usuário

- **HU01 (Lote CSV):** Como analista de crédito/BPO, quero subir um arquivo CSV ou colar até 500 CNPJs em `/lote-cnpj`, ver automaticamente quantos CNPJs válidos existem e uma prévia gratuita dos 3 primeiros, escolher entre consulta Cadastral (`2 cr`) ou Dossiê 360º KYB (`10 cr`), pagar via Pix inline se não tiver saldo suficiente e baixar o CSV enriquecido (compatível com Excel) além de poder imprimir o resumo ou o PDF individual de qualquer CNPJ.
- **HU02 (Recarga no mesmo token):** Como dev com automação no n8n, quero clicar em um link de recarga (`/pass?topup=pass_g402_...`) e pagar via Pix/Cartão/USDC para somar novos créditos e estender a validade **no mesmo token `pass_g402_...`**, sem precisar alterar variáveis de ambiente nos meus workflows.
- **HU03 (Alerta de saldo baixo):** Como operador de automações/agentes, quero receber cabeçalhos HTTP e aviso no `/payment-dashboard` quando meu Session Pass ficar com saldo baixo (`< 15%` ou `<= 20 créditos`), já contendo o link direto de recarga daquele token.
- **HU04 (Assinatura mensal BRL):** Como empresa usuária recorrente, quero assinar o plano **Pro Mensal (R$ 29/mês — 1.500 cr/mês)** ou **Fleet Mensal (R$ 99/mês — 6.000 cr/mês)** via Mercado Pago e receber automaticamente os créditos cumulativos todo mês no mesmo `pass_g402_...`, podendo consultar o status e cancelar quando quiser.
- **HU05 (Calculadora ANBIMA gratuita):** Como analista financeiro vindo do Google, quero acessar `/calculadora-dias-uteis-anbima`, calcular contagem de dias úteis ou projeção `D+N`/`D-N` com lista de feriados bancários sem cadastro, e ver o exemplo pronto para automatizar via `finance_pack` (R$ 29,90 = 10.000 cálculos).
- **HU06 (Verificador de E-mail B2B gratuito):** Como SDR/profissional de marketing vindo do Google, quero acessar `/verificador-email-b2b`, testar até 5 e-mails por dia gratuitamente (sintaxe, MX, SPF, DMARC, descartável e score 0–100 sem gravar meu e-mail em disco) e encontrar o caminho direto para validar listas via API/n8n/Session Pass.

---

## 6. Requisitos funcionais

| ID | Requisito | Prioridade |
|----|-----------|------------|
| **RF01** | **Página Self-Service de Lote CSV de CNPJs (`GET /lote-cnpj` -> `public_html/lote_cnpj.php`):** Disponibilizar interface 100% SSR em PT-BR com upload de `.csv`/`.txt` ou caixa de texto para colar lista, extração automática de CNPJs (detecção de coluna/separador `,` `;` `\t` quebra de linha), validação matemática local dos dígitos verificadores, deduplicação automática, teto rígido de **500 CNPJs válidos por envio** e seleção de modo: **Cadastral (`/api/v1/cnpj`, 2 cr/CNPJ)** ou **Dossiê 360º KYB (`/api/v1/dossier`, 10 cr/CNPJ)**. | Must |
| **RF02** | **Prévia Grátis, Cálculo de Créditos e Pix Inline no `/lote-cnpj`:** Antes de debitar créditos, exibir prévia gratuita real dos até **3 primeiros CNPJs válidos** (usando a prévia HTTP 402 de `/api/v1/dossier` ou `/api/v1/cnpj`), calcular o total exato de créditos necessários (`valid_count × rate`), comparar com o saldo do `pass_g402_...` ativo (via `GET /api/v1/pass/balance`) e, quando faltar saldo, sugerir automaticamente o menor pacote Pix suficiente (`micro`, `starter`, `pro` ou `fleet`) com checkout **Pix inline** (emissão nova ou recarga direta no token ativo). | Must |
| **RF03** | **Processamento Progressivo Resiliente e Exportação no `/lote-cnpj`:** Processar os CNPJs no navegador com concorrência controlada (`2–3` requisições simultâneas), cabeçalho `Idempotency-Key` determinístico por lote+CNPJ, barra de progresso em tempo real, botões de pausar/retomar, contagem de sucessos/falhas (sem cobrar itens que retornem HTTP != 200) e 3 saídas: (a) **download CSV UTF-8 com BOM** protegido contra CSV Injection (`=`, `+`, `-`, `@`), (b) **relatório resumo imprimível (`@media print` A4)** e (c) **botão por linha** para baixar/abrir o PDF oficial individual (`POST /api/v1/dossier/pdf` quando modo Dossiê 360º ou link `/dossie-kyb?cnpj=...`). | Must |
| **RF04** | **Motor de Recarga (`topUpPass`) em `PassStorageInterface` / `JsonFlockPassRepository`:** Adicionar método atômico `topUpPass(string $token, int $creditsToAdd, int $extendDays, string $idempotencyRef, array $meta = []): array` protegido por `flock(LOCK_EX)` que valida a assinatura HMAC do token, impede duplicidade por `idempotencyRef` (ex.: `mp_order_id`, `mp_payment_id` ou `tx_hash`), soma `credits_total` e `credits_remaining`, recalcula `expires_at = max(expires_at_atual, now + extendDays)`, preserva `daily_credit_limit`/`allowed_endpoints` e registra evento `topup` (ou `subscription_renewal`) em `pass_statements.json`. | Must |
| **RF05** | **Fluxo de Recarga no Mesmo Token via Pix, Cartão MP e Web3 (`/pass` + API):** Estender `POST /api/v1/pass/mp-pix`, `POST /api/v1/pass/mp-checkout`, `POST /api/v1/pass/mp-webhook`, `GET /api/v1/pass/mp-status` e `POST /api/v1/pass-emitir` para aceitar parâmetro opcional `topup_token` (`pass_g402_...`). Validar formato e existência do token antes de criar a cobrança; ao confirmar o pagamento, executar `topUpPass()` de forma idempotente no token informado (nunca emitindo token novo) e retornar `topup_applied: true`, `credits_added` e `credits_remaining`. Na UI `/pass`, suportar `?topup=pass_g402_...` e alternância clara entre *"Criar novo Session Pass"* e *"Recarregar meu token atual"*. | Must |
| **RF06** | **Sinalização Proativa de Saldo Baixo:** Ao consumir créditos de um Session Pass em qualquer rota `/api/v1/*`, quando `credits_remaining <= max(20, ceil(credits_total * 0.15))`, emitir cabeçalhos HTTP `X-Grid402-Credits-Remaining`, `X-Grid402-Low-Balance: true` e `X-Grid402-Topup-Url: https://grid402.online/pass?topup=<token>&method=pix` (sem vazar token em logs JSONL) e exibir banner/CTA de recarga em 1 clique no `/payment-dashboard` e `/lote-cnpj`. Expor os novos headers em `Access-Control-Expose-Headers` no `.htaccess`. | Must |
| **RF07** | **Assinatura Mensal Recorrente BRL via Mercado Pago Preapproval:** Criar `public_html/services/mp_subscriptions.php` (persistência Zero-DB em `private_data/mp_subscriptions.json` sob `flock(LOCK_EX)`, incluída na allowlist de `backup_manager.php`) suportando 2 planos mensais cumulativos: `pro_monthly` (**R$ 29,00/mês → 1.500 créditos/mês**) e `fleet_monthly` (**R$ 99,00/mês → 6.000 créditos/mês**). Expor rotas: `POST /api/v1/pass/mp-subscribe` (cria assinatura Preapproval vinculada a novo pass ou `topup_token` existente, suportando `GRID402_MP_SANDBOX=true`), `GET /api/v1/pass/mp-subscription-status` (consulta status e token vinculado), `POST /api/v1/pass/mp-subscription-cancel` (cancela assinatura autenticada pelo `pass_g402_...` vinculado) e suporte no webhook `POST /api/v1/pass/mp-webhook` para eventos `subscription_preapproval` e `subscription_authorized_payment` com verificação fail-closed de HMAC, consulta ativa à API do MP, crédito mensal cumulativo idempotente no mesmo `pass_g402_...` (estendendo validade em +45 dias a cada ciclo pago) e alerta no Telegram. | Must |
| **RF08** | **Ferramenta Isca SEO #1 — Calculadora Gratuita de Dias Úteis ANBIMA (`GET /calculadora-dias-uteis-anbima`):** Criar página 100% SSR em PT-BR (`public_html/calculadora_anbima.php`) + endpoint público interno sem cobrança `GET /api/v1/tools/anbima-calc` (reutilizando `services/workdays.php` e `services/holidays.php`, 100% determinístico e custo zero de upstream), suportando: (a) contagem de dias úteis entre 2 datas, (b) projeção de vencimento `D+N` / `D-N` e (c) checagem de data pontual + lista de feriados bancários do período. Incluir Schema.org `WebApplication` JSON-LD, exemplos cURL/n8n e CTA de conversão direta para o **`finance_pack` (R$ 29,90 = 10.000 cálculos)** e `/api-dias-uteis-anbima`. | Must |
| **RF09** | **Ferramenta Isca SEO #2 — Verificador Gratuito de E-mail B2B (`GET /verificador-email-b2b`):** Criar página 100% SSR em PT-BR (`public_html/verificador_email.php`) + endpoint público `POST /api/v1/tools/email-check` (reutilizando `services/email_verify.php` em modo estritamente Zero-PII, sem gravar e-mail em disco/logs), protegido por rate-limit dedicado de **5 consultas/dia por IP HMAC** (HTTP `429` amigável com CTA Pix/Session Pass ao atingir o teto). Exibir score `0–100`, veredito (`VALID`/`RISKY`/`INVALID`), MX, SPF, DMARC, provedor gratuito, descartável e CTA para `/pass?tier=starter&method=pix`, n8n e `/zero-pii-email-verification-api`. | Must |
| **RF10** | **Higiene de Conversão no `/pass`, Roteamento, Sitemap, Navegação e Analytics:** Atualizar `public_html/pass.php` (seção de Assinatura Mensal BRL, seletor de Recarga no mesmo token, remover menção de e-mail obrigatório no banner Pix, corrigir `"Browse all 25 APIs"` → `"Browse all 31 APIs"`, preservar testes existentes), registrar novas rotas em `public_html/.htaccess`, `public_html/router.php`, `tests/router.php`, `public_html/sitemap.xml`, `public_html/includes/nav.php` (atalho `/lote-cnpj`) e disparar eventos Umami (`batch_csv_start`, `batch_csv_complete`, `pass_topup_start`, `mp_subscribe_start`, `seo_tool_anbima_calc`, `seo_tool_email_check`). | Should |
| **RF11** | **Observabilidade no `/admin` e Backup Zero-DB:** Incluir `mp_subscriptions.json` na allowlist crítica de `public_html/services/backup_manager.php` e exibir resumo sanitizado de assinaturas ativas e recargas no painel `/admin` (`metrics.php` / `admin.php`). | Should |

---

## 7. Requisitos não funcionais

- **Arquitetura Zero-DB e Hostinger:** PHP 8.1+ puro, zero banco SQL, zero dependências Composer novas, persistência em JSON sob `GRID402_STORAGE_DIR` (com `flock(LOCK_EX)` e gravação atômica).
- **Zero-PII e LGPD/GDPR:**
  - Nenhum arquivo CSV enviado em `/lote-cnpj` é enviado ou gravado em disco no servidor; o parsing e a montagem do CSV de saída ocorrem 100% no navegador.
  - `/api/v1/tools/email-check` nunca grava o e-mail em texto claro em logs, métricas ou cache (apenas hash HMAC para rate-limit por IP).
  - `X-Grid402-Topup-Url` nunca é registrado em `requests.jsonl`.
- **Segurança Financeira e Idempotência:**
  - Webhook Mercado Pago mantém validação HMAC **fail-closed** em produção (`HTTP 401` se assinatura inválida ou segredo ausente) e consulta ativa à API do Mercado Pago antes de creditar qualquer recarga ou parcela recorrente.
  - `topUpPass()` garante idempotência estrita por `idempotencyRef` sob `flock(LOCK_EX)`: webhooks duplicados ou polling repetido nunca creditam o pass duas vezes.
  - Exportação CSV aplica neutralização OWASP (`=`, `+`, `-`, `@`, `\t`, `\r`) em todas as células de texto.
  - Cancelamento de assinatura exige posse do token `pass_g402_...` vinculado (comparação em tempo constante `hash_equals`).
- **Performance e Confiabilidade:**
  - `/calculadora-dias-uteis-anbima` responde em `< 50 ms` (100% local/determinístico).
  - `/lote-cnpj` respeita concorrência máxima de 3 requisições paralelas com retry automático em erro transitório usando o mesmo `Idempotency-Key` (sem cobrança dupla) e pausa graciosa em HTTP 402/429.
- **Acessibilidade e SEO:**
  - Todas as novas páginas SSR têm `<html lang="pt-BR">`, `<title>` e `<meta name="description">` únicos, um único `<h1>`, `rel="canonical"`, Schema.org JSON-LD (`WebApplication`), contraste WCAG AA, `label` associado a cada controle e navegação completa por teclado.

---

## 8. Fluxos e UX

### Fluxo A — Enriquecimento em Lote CSV (`/lote-cnpj`)
1. Usuário acessa `/lote-cnpj`, arrasta um `.csv`/`.txt` ou cola uma lista de CNPJs.
2. O navegador extrai, normaliza e valida dígitos verificadores localmente, exibindo resumo: *X válidos, Y duplicados removidos, Z inválidos descartados* (limitando a 500 válidos com aviso claro se exceder).
3. Usuário seleciona **Modo Cadastral (`2 cr/CNPJ`)** ou **Modo Dossiê 360º KYB (`10 cr/CNPJ`)** e vê o custo total em créditos + prévia gratuita real dos 3 primeiros CNPJs.
4. **Se tem Session Pass com saldo suficiente:** clica em **"Iniciar Enriquecimento"** → acompanha barra de progresso e tabela em tempo real (com pausa/retomar) → baixa CSV/Excel enriquecido, imprime relatório resumo ou gera PDF individual por linha.
5. **Se não tem pass ou falta saldo:** o card mostra o déficit exato e o botão **"Pagar via Pix agora (R$ X)"** já pré-selecionando o pacote mínimo adequado (e em modo `topup` se já houver pass ativo). Ao aprovar o Pix, o lote libera e executa imediatamente.
6. **Estados de erro / vazio:** arquivo vazio ou sem CNPJs válidos exibe erro orientado sem chamadas de rede; se algum CNPJ retornar HTTP 503/404 upstream, a linha fica marcada como erro estornado (0 crédito debitado) e pode ser reprocessada com 1 clique no botão **"Reprocessar falhas"**.

### Fluxo B — Recarga no Mesmo Token (`Top-Up`) e Assinatura Mensal (`/pass`)
1. Usuário abre `/pass?topup=pass_g402_...` (via link do alerta de saldo baixo, `/payment-dashboard` ou `/lote-cnpj`) ou marca a opção **"Recarregar token existente"** em `/pass` (pré-preenchida com o token salvo no `localStorage`).
2. A página consulta `GET /api/v1/pass/balance` e exibe saldo atual + validade atual do token.
3. **Escolha Avulsa (Pix / Cartão / USDC):** escolhe pacote → paga → `topUpPass()` soma os créditos e estende a validade no mesmo token → UI exibe novo saldo sem alterar o código do token.
4. **Escolha Recorrente (Assinatura Mensal BRL):** alterna para **"Assinatura Mensal (Créditos Cumulativos)"**, escolhe `Pro Mensal (R$ 29/mês · 1.500 cr)` ou `Fleet Mensal (R$ 99/mês · 6.000 cr)` → informa e-mail obrigatório do pagador (exigido pelo Preapproval do Mercado Pago) → redireciona ao checkout de assinatura do MP → após autorização/pagamento da 1ª parcela, o webhook/status emite ou recarrega o `pass_g402_...` e exibe painel de gerenciamento/cancelamento em `/payment-dashboard`.
5. **Estados de erro:** token inválido ou inexistente bloqueia a criação da cobrança com HTTP `400`/`404` antes de chamar o Mercado Pago; assinatura em status `paused`/`cancelled` não recebe novos créditos mensais.

### Fluxo C — Ferramentas Isca de SEO (`/calculadora-dias-uteis-anbima` e `/verificador-email-b2b`)
1. Visitante chega via busca orgânica do Google e testa imediatamente na primeira dobra sem cadastro.
2. Na **Calculadora ANBIMA**, recebe resultado completo (dias úteis, dias corridos, data final D+N, tabela de feriados bancários no intervalo) + snippet pronto cURL/n8n + CTA **"Automatize 10.000 cálculos por R$ 29,90 no Pix (`finance_pack`)"**.
3. No **Verificador de E-mail B2B**, recebe badge de veredito (`VALID`/`RISKY`/`INVALID`), score 0–100, tabela MX/SPF/DMARC/Descartável e contador de cota gratuita restante (`X/5 hoje`). Ao atingir `5/5`, exibe card amigável com CTA **"Continue validando por R$ 0,03/e-mail via Pix (R$ 12 = 400 validações)"**.

---

## 9. Métricas de sucesso

- **Adoção e receita do Lote CSV (30 dias):** ≥ 50 arquivos processados, taxa de conclusão de lotes pagos ≥ 90% e ticket médio de compras originadas em `/lote-cnpj` ≥ `R$ 29,00` (vs. `R$ 12,00` atual).
- **Retenção via Recarga e Assinatura (30–60 dias):** ≥ 20% dos compradores de Session Pass realizando recarga no mesmo token (`top-up`) ou aderindo à assinatura mensal; ≥ 5 assinaturas ativas (`Pro Mensal` ou `Fleet Mensal`).
- **Aquisição orgânica pelas ferramentas isca (30–60 dias):** indexação de 100% das novas URLs no Google/Bing, ≥ 300 execuções mensais somadas nas 2 ferramentas gratuitas e conversão ≥ 3% de cliques para `/pass` ou `/api-*`.
- **Confiabilidade técnica:** 100% dos cenários das specs cobertos por testes automatizados PHP sem regressão na suíte existente, `0` créditos duplicados em testes de concorrência/replay de webhook e `openspec validate --all --strict` com 0 erros.

---

## 10. Riscos, dependências e premissas

| Risco / Dependência | Impacto | Mitigação |
|---|---|---|
| Rate-limit de fontes públicas de CNPJ (BrasilAPI/ReceitaWS/CGU) durante lotes de 500 CNPJs | Médio | Concorrência limitada a `2–3` no navegador, aproveitamento do cache 24h de `dossier.php`/`cnpj.php`, estorno automático em falha HTTP != 200 e botão "Reprocessar falhas". |
| Requisitos da API Mercado Pago Preapproval (`/preapproval`) exigindo `payer_email` válido e plano/valor mínimo | Alto | Exigir campo de e-mail válido especificamente no fluxo de assinatura mensal, oferecer modo `GRID402_MP_SANDBOX=true` completo para testes e validar payload contra documentação oficial do Mercado Pago. |
| Duplicidade de créditos em webhooks repetidos ou race condition entre webhook e polling | Alto | Trava exclusiva `flock(LOCK_EX)` em `mp_orders.json`, `mp_subscriptions.json` e `session_passes.json` com controle idempotente por `payment_id`/`authorized_payment_id`. |
| Abuso automatizado do verificador gratuito de e-mail (`/api/v1/tools/email-check`) | Médio | Rate-limit estrito de `5/dia` por IP HMAC + validação RFC prévia + bloqueio de consultas em massa sem Session Pass. |
| Perda de dados de assinaturas em incidente na Hostinger | Alto | Inclusão imediata de `mp_subscriptions.json` na allowlist do backup automático criptografado (`backup_manager.php`). |

**Premissas:**
- A conta Mercado Pago de produção já configurada (`GRID402_MP_ACCESS_TOKEN` e `GRID402_MP_WEBHOOK_SECRET`) possui permissão para criação de assinaturas (`/preapproval`) além de Pix/Checkout Pro.
- O deploy continua sendo realizado via Git Auto-Deployment / `scripts/package_deploy.ps1` para a Hostinger com `GRID402_STORAGE_DIR` fora do `public_html`.

---

## 11. Questões em aberto

- [ ] Aprovação deste PRD pelo usuário para avançar à **Etapa 3 (criação da change OpenSpec da Fase 1: `proposal.md`, delta specs, `design.md` e `tasks.md`)**.
- [ ] Confirmar após a conclusão da Fase 1 o início do PRD da **Fase 2 (Checkout USD próprio via Stripe Checkout)**.
