## Context

`grid402_respond_402` (`public_html/x402.php`) monta o payload 402 com `preview` e `locked_fields`. O custo em créditos já existe como `credits_cost = ceil(raw/5000)`. Os pacotes de Session Pass estão descritos apenas como texto em `fiat_and_card_checkout`.

## Goals / Non-Goals

**Goals:**
- Quote determinístico, derivado do preço real do serviço (sem números duplicados que possam divergir).
- Zero impacto em fluxo de pagamento.

**Non-Goals:**
- Mudar preços, criar cached vs fresh, ampliar fontes de sanções.
- Citar concorrentes por nome ou preços de terceiros (não verificáveis).

## Decisions

1. **Helper puro `grid402_build_cost_quote(?string $service, string $priceDisplay, int $priceRaw): array`** em `x402.php`. Facilita teste unitário sem HTTP.
2. **Tabela de pacotes** `grid402_session_pass_credit_tiers()` com créditos por pacote (`micro` 50, `starter` 400, `pro` 1200, `fleet` 6000, `starter_usd` 1000, `pro_monthly_usd` 3500, `fleet_monthly_usd` 15000). Chamadas = `floor(credits / credits_cost)`.
3. **Includes e comparativo** em mapa estático por serviço, em inglês (idioma primário da API), sem preços de terceiros.
4. **Injeção** no payload logo após `conversion`, via `$payload['quote']`. O HTML paywall ignora o campo desconhecido, sem regressão.
5. **MCP**: apenas texto de `description`, mantendo 38 ferramentas.

## Risks / Trade-offs

- Divergência futura entre créditos dos pacotes e a tabela do helper → mitigado por teste que compara com os valores documentados.
- Aumento de poucas centenas de bytes no 402 → aceitável.
