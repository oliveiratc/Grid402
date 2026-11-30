# PRD: Rotina Diária de Tendências de Audiência e Faturamento

**Status:** Aprovado para especificação OpenSpec  
**Data:** 2026-11-29  
**Autor:** Thiago Campos + Antigravity  

---

## 1. Contexto e Problema

O Grid402 coleta telemetria em múltiplos silos analíticos e operacionais:
1. **Tráfego Web Humano:** monitorado via Umami Analytics (`https://umami...`), englobando visitantes únicos, sessões, visualizações, taxas de rejeição, funis de conversão de páginas (`/` -> `/catalog` / `/pass`), distribuição geográfica e campanhas UTM.
2. **Tráfego M2M e Consumo de APIs:** registrado localmente no servidor em `public_html/private_data/requests.jsonl`, `metrics.json` e `growth.json`, capturando status HTTP (`200`, `402 Desafio`, `429 Sandbox`), latências e serviços mais consumidos.
3. **Índice On-Chain Público:** indexado pelo diretório **x402scan** (`https://www.x402scan.com/server/00294038-51ff-4073-ab29-c59fca221a50`), cobrindo transações, volume acumulado em USDC e compradores únicos multichain (Base + Solana).
4. **Receita Fiat e Passes:** ordens de recarga via Pix / Mercado Pago (`mp_orders.json`) e utilização de saldos de créditos (`session_passes.json`).

Atualmente, não existe um consolidado diário que calcule as **taxas de variação (D-1, D-7, D-30)**, gere um **score de tendência (Alta, Estável, Queda)** e correlacione o tráfego humano do Umami com as conversões de API e receita on-chain. O operador precisa acessar manualmente 3 a 4 ferramentas diferentes para entender se a audiência e o faturamento estão crescendo.

---

## 2. Objetivos

1. **Unificar a Coleta em Serviço Especializado (`public_html/services/trend_analyzer.php`):**
   - Consolidar em um snapshot estruturado os dados de: Umami (via API REST ou fallback para snapshot manual), Grid402 interno (`metrics.json`, `requests.jsonl`, `session_passes.json`) e `x402scan` (`x402scan_cache.json`).
   - Persistir o histórico diário em `public_html/private_data/trends_history.json` (mantendo até 90 dias com gravação atômica).
2. **Automação Diária e Sob Demanda (`public_html/cron/daily_trend_report.php`):**
   - Execução diária programada (Cron às 23:55 BRT / 02:55 UTC) para fechar as métricas do dia.
   - Suporte a disparo manual direto pelo Portal Admin através de endpoint autenticado (`POST /admin?api=generate_trend_report` ou botão `"Gerar Relatório Agora"`).
   - O primeiro resultado (snapshot de 29/11/2026) gerado imediatamente.
3. **Disponibilização no Portal Admin (`admin.php` + `admin_cockpit_view.php`):**
   - Nova aba dedicada **"Tendências"** no Cockpit Admin.
   - Cards executivos com tendências calculadas (Faturamento, Volume M2M, Audiência Web, Taxa de Conversão).
   - Tabela e gráficos comparativos das janelas D-1 (vs. ontem), D-7 (vs. semana anterior) e D-30.
   - Visualização do funil de conversão e campanhas UTM ativas.
4. **Alerta Executivo no Telegram:**
   - Despacho automático de resumo condensado de tendência via bot `@GRIG402BOT` ao fechar o relatório diário.

---

## 3. Não Objetivos (Fora do Escopo)

- Substituir a interface nativa completa do Umami Analytics (apenas os dados essenciais de funil, visitantes e UTMs serão espelhados).
- Criação de bancos de dados relacionais SQL (arquitetura 100% Zero-DB mantida via JSON seguro em `private_data`).
- Automação de campanhas de tráfego pago (apenas leitura analítica de UTMs existentes).

---

## 4. Histórias de Usuário

- **HU01:** Como operador, quero acessar a aba "Tendências" no `/admin` e ver de imediato se o faturamento e a audiência de hoje estão maiores ou menores que os de ontem e da semana passada.
- **HU02:** Como operador, quero que todos os dias às 23:55 BRT o sistema feche o balanço do dia, registre no histórico e envie um resumo executivo no meu Telegram.
- **HU03:** Como operador, quero poder clicar em "Gerar Relatório Agora" a qualquer momento no `/admin` para sincronizar os dados do Umami, do x402scan e do servidor em tempo real.
- **HU04:** Como operador, quero visualizar a evolução do funil de conversão (quantos visitantes viram a Home, quantos foram para o catálogo/pass e quantos converteram em chamadas pagas).

---

## 5. Requisitos Funcionais

| ID | Requisito | Prioridade |
|---|---|---|
| **RF01** | **Serviço de Análise (`trend_analyzer.php`):** Função `grid402_generate_trend_snapshot(?string $date = null, bool $force = false): array` compilando Umami, métricas internas e x402scan. | Must |
| **RF02** | **Integração Umami API:** Cliente HTTP em `trend_analyzer.php` para consultar `stats`, `pageviews`, `metrics` (páginas, países, UTMs) da API do Umami usando credenciais do `.env` (`UMAMI_API_CLIENT_ENDPOINT`, `UMAMI_WEBSITE_ID`, `UMAMI_API_KEY`). Fallback gracioso para dados locais caso Umami esteja offline. | Must |
| **RF03** | **Persistência Atômica Zero-DB:** Armazenamento em `private_data/trends_history.json` com histórico dos últimos 90 dias, campos indexados por data (`YYYY-MM-DD`) e indicador de variação percentual. | Must |
| **RF04** | **Script de Cron (`cron/daily_trend_report.php`):** Executável via CLI e Cron, gerando o relatório do dia e disparando notificação Telegram (`grid402_notify_telegram_trend()`). | Must |
| **RF05** | **Endpoint no Admin (`admin.php`):** Endpoint autenticado `POST /admin?api=generate_trend_report` e inclusão do bloco `trends` no retorno de `GET /admin?api=stats`. | Must |
| **RF06** | **Interface Cockpit Admin (`admin_cockpit_view.php`):** Nova aba "Tendências" com seletor de abas, cards de KPI com variação percentual colorida (+ verde, - vermelho), tabela histórica diária e breakdown de funil/UTM. | Must |
| **RF07** | **Primeiro Snapshot Imediato:** Execução imediata salvando o estado de 29/11/2026 com os dados das telas e do x402scan coletados. | Must |
| **RF08** | **Testes Automatizados:** Testes unitários e de integração em `tests/test_trend_analyzer.php` cobrindo cálculo de variações, resiliência sem Umami, gravação atômica e segurança no `/admin`. | Must |

---

## 6. Requisitos Não Funcionais

- **Resiliência e Timeout:** Chamadas externas para a API do Umami e x402scan com timeout máximo de 4s; falhas externas não podem interromper o carregamento do portal admin.
- **Segurança:** Acesso restrito a administradores autenticados com sessão ativa; proteção contra CSRF em requisições POST; mascaramento de dados sensíveis conforme LGPD.
- **Performance:** Leitura do histórico `trends_history.json` em `< 3ms` no carregamento normal da aba.
- **Compatibilidade:** PHP 8.1+ sem dependências de pacotes Composer externos; compatível com o ambiente Hostinger.
