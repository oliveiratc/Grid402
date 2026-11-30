# Change: Rotina Diária de Tendências de Audiência e Faturamento

## Contexto
O operador necessita de uma visão consolidada e automatizada que cruze diariamente a audiência web humana (Umami Analytics), as requisições M2M da API interna (Grid402 Engine) e o faturamento multichain indexado publicamente (x402scan), com histórico persistido e disponibilização no Portal Admin e Telegram.

## O que será feito
1. Criar o serviço `public_html/services/trend_analyzer.php` responsável por compilar dados analíticos do Umami, do motor interno (`metrics.json`, `requests.jsonl`, `growth.json`, `session_passes.json`) e do `x402scan`, calculando indicadores de tendência (D-1, D-7, D-30).
2. Persistir os snapshots diários de forma atômica em `public_html/private_data/trends_history.json`.
3. Criar o script de rotina diária `public_html/cron/daily_trend_report.php` (executável via CLI / Cron diário) que fecha o balanço diário e despacha notificação executiva no Telegram.
4. Integrar o endpoint autenticado `POST /admin?api=generate_trend_report` e expor `trends` em `GET /admin?api=stats`.
5. Adicionar a nova aba **"Tendências"** no cockpit administrativo (`public_html/includes/admin_cockpit_view.php`), permitindo visualização de KPIs de crescimento, comparativos percentuais e botão para disparo imediato.
6. Gerar e gravar o **primeiro resultado imediatamente** para a data atual (29/11/2026).
7. Criar a suíte de testes automatizados `tests/test_trend_analyzer.php` para garantir 100% de cobertura e estabilidade.

## Critérios de Aceite
- [ ] O serviço `trend_analyzer.php` gera snapshots diários completos com fallback gracioso caso Umami ou x402scan estejam inacessíveis.
- [ ] O arquivo `trends_history.json` armazena histórico estruturado por data (`YYYY-MM-DD`) com gravação atômica.
- [ ] A aba "Tendências" no `/admin` renderiza os cards executivos, a tabela histórica e o funil de páginas.
- [ ] O botão "Gerar Relatório Agora" atualiza o relatório e devolve feedback em tempo real.
- [ ] O primeiro relatório referente a 29/11/2026 é registrado com sucesso.
- [ ] Todos os testes automatizados são aprovados sem quebrar o suite existente.
