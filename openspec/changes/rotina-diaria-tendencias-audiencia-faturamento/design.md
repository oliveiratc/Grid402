# Design: Rotina Diária de Tendências de Audiência e Faturamento

## Arquitetura e Fluxo de Dados

```mermaid
flowchart TD
    A[Cron Diário 23:55 BRT / Botão Admin] --> B[cron/daily_trend_report.php]
    B --> C[services/trend_analyzer.php]
    C --> D[Umami API REST / Local Cache]
    C --> E[Grid402 Private Data / metrics.json / requests.jsonl]
    C --> F[services/x402scan.php / x402scan_cache.json]
    C --> G[private_data/trends_history.json]
    B --> H[services/x402.php -> Telegram @GRIG402BOT]
    I[Operador acessa /admin] --> J[admin_cockpit_view.php: Aba Tendências]
    J --> G
```

## Estrutura de Armazenamento (`trends_history.json`)
```json
{
  "version": "1.0",
  "updated_at": "2026-11-29T23:55:00Z",
  "days": {
    "2026-11-29": {
      "date": "2026-11-29",
      "revenue": {
        "today_usdc": 0.1550,
        "today_brl": 0.87,
        "paid_requests": 10,
        "x402scan_txs": 10,
        "x402scan_volume_usdc": 0.1550,
        "wallets_balance_total_usdc": 6.7509,
        "comparison_d1_pct": 233.3
      },
      "audience": {
        "umami_visitors": 12,
        "umami_visits": 23,
        "umami_pageviews": 43,
        "umami_bounce_rate_pct": 61.0,
        "umami_avg_time_sec": 284,
        "m2m_total_requests": 10408,
        "m2m_challenges_402": 100,
        "comparison_visitors_d1_pct": 71.4
      },
      "funnel": {
        "home": 20,
        "catalog_or_pass": 3,
        "paid_converted": 1
      },
      "top_utm": {
        "source": "linkedin",
        "medium": "post2_n8n",
        "campaign": "finance_pack",
        "views": 2
      },
      "summary_text": "Retomada de receita (+233% vs D-1) com 10 liquidações pagas e alta de +71% em visitantes únicos."
    }
  }
}
```

## Decisões Técnicas
1. **Zero-DB & Atomic Writes:** Uso padrão de `grid402_atomic_write()` para prevenir race conditions.
2. **Resiliência a Falhas Externas:** Se o Umami estiver indisponível ou sem credenciais no `.env`, o coletor preserva o último snapshot web ou computa apenas os dados M2M e on-chain, marcando `umami_status: "offline"`.
3. **Segurança de Acesso:** Endpoint `/admin?api=generate_trend_report` requer autenticação ativa de administrador com validação de token CSRF para requisições POST.
