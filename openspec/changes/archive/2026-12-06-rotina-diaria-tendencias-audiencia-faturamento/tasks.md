# Tasks: Rotina Diária de Tendências de Audiência e Faturamento

- [x] **1. Coletor e Motor de Análise (`public_html/services/trend_analyzer.php`)**
  - [x] 1.1 Implementar cliente para consulta à API do Umami Analytics (visitors, pageviews, metrics) com suporte a credenciais do `.env`.
  - [x] 1.2 Implementar agregador interno de requisições (`metrics.json`, `requests.jsonl`, `mp_orders.json`, `session_passes.json`).
  - [x] 1.3 Integrar dados do `x402scan_cache.json`.
  - [x] 1.4 Implementar cálculo de deltas percentuais D-1, D-7 e classificação de tendência.
  - [x] 1.5 Implementar persistência atômica dos snapshots em `private_data/trends_history.json`.

- [x] **2. Script de Automação Diária e Telegram (`public_html/cron/daily_trend_report.php`)**
  - [x] 2.1 Criar o script de execução para CLI e Cron diário.
  - [x] 2.2 Integrar notificação executiva via Telegram (`grid402_notify_telegram_trend()`).

- [x] **3. Backend Admin e Endpoints (`public_html/admin.php`)**
  - [x] 3.1 Adicionar rota autenticada `POST /admin?api=generate_trend_report`.
  - [x] 3.2 Incluir dados de tendências no payload `GET /admin?api=stats`.

- [x] **4. Interface do Cockpit Admin (`public_html/includes/admin_cockpit_view.php`)**
  - [x] 4.1 Adicionar a aba "Tendências" na navegação do Cockpit.
  - [x] 4.2 Criar componentes de exibição: Cards de tendência D-1/D-7, gráfico/tabela dos últimos 30 dias, funil de conversão e UTMs.
  - [x] 4.3 Implementar botão "Gerar Relatório Agora" com feedback visual assíncrono.

- [x] **5. Execução do Primeiro Resultado & Testes Automatizados**
  - [x] 5.1 Executar a rotina imediatamente e persistir o snapshot de 29/11/2026.
  - [x] 5.2 Criar suite de testes em `tests/test_trend_analyzer.php` e validar execução completa sem regressão.
