# Tasks: Rotina Diária de Tendências de Audiência e Faturamento

- [ ] **1. Coletor e Motor de Análise (`public_html/services/trend_analyzer.php`)**
  - [ ] 1.1 Implementar cliente para consulta à API do Umami Analytics (visitors, pageviews, metrics) com suporte a credenciais do `.env`.
  - [ ] 1.2 Implementar agregador interno de requisições (`metrics.json`, `requests.jsonl`, `mp_orders.json`, `session_passes.json`).
  - [ ] 1.3 Integrar dados do `x402scan_cache.json`.
  - [ ] 1.4 Implementar cálculo de deltas percentuais D-1, D-7 e classificação de tendência.
  - [ ] 1.5 Implementar persistência atômica dos snapshots em `private_data/trends_history.json`.

- [ ] **2. Script de Automação Diária e Telegram (`public_html/cron/daily_trend_report.php`)**
  - [ ] 2.1 Criar o script de execução para CLI e Cron diário.
  - [ ] 2.2 Integrar notificação executiva via Telegram (`grid402_notify_telegram_trend()`).

- [ ] **3. Backend Admin e Endpoints (`public_html/admin.php`)**
  - [ ] 3.1 Adicionar rota autenticada `POST /admin?api=generate_trend_report`.
  - [ ] 3.2 Incluir dados de tendências no payload `GET /admin?api=stats`.

- [ ] **4. Interface do Cockpit Admin (`public_html/includes/admin_cockpit_view.php`)**
  - [ ] 4.1 Adicionar a aba "Tendências" na navegação do Cockpit.
  - [ ] 4.2 Criar componentes de exibição: Cards de tendência D-1/D-7, gráfico/tabela dos últimos 30 dias, funil de conversão e UTMs.
  - [ ] 4.3 Implementar botão "Gerar Relatório Agora" com feedback visual assíncrono.

- [ ] **5. Execução do Primeiro Resultado & Testes Automatizados**
  - [ ] 5.1 Executar a rotina imediatamente e persistir o snapshot de 29/11/2026.
  - [ ] 5.2 Criar suite de testes em `tests/test_trend_analyzer.php` e validar execução completa sem regressão.
