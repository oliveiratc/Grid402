## Context

O preço é decidido no gateway (`index.php`) antes do desafio 402 e antes de debitar créditos, a partir de `$apiParam`. `grid402_service_cnpj` e `grid402_service_sanctions` já aceitam `$bypassCache`, mas o gateway nunca o ativava.

## Goals / Non-Goals

**Goals:**
- Preço de entrada competitivo sem remover a opção de dado ao vivo.
- Menor mudança possível: reaproveitar `bypassCache`.

**Non-Goals:**
- Alterar `kyb-audit`, `dossier`, `compliance`, `simples`, `batch`.
- Garantir que o modo cached sempre sirva cache (ele pode consultar a fonte em cache miss; o cliente paga o preço cached).

## Decisions

1. **Modo por parâmetro, não por estado do cache.** O preço precisa ser conhecido antes da consulta, então o modo vem de `?fresh=1`, não de verificar se existe cache. Evita cobrança variável imprevisível.
2. **Helper `grid402_request_wants_fresh()`** em `config.php`, único ponto de interpretação do parâmetro (aceita `1`, `true`, `yes`).
3. **Constantes**: `GRID402_PRICE_CNPJ`/`GRID402_USDC_CNPJ_RAW` viram o preço cached; novas `*_FRESH` para o modo ao vivo. Sanções usam literais `0.0050`/`0.0100`.
4. **Catálogo**: `price_usdc` = cached e novo campo `fresh_price_usdc`.
5. **Batch intocado**: continua com a tabela própria de créditos.

## Risks / Trade-offs

- **Queda de receita no CNPJ padrão (-50%)** → aceita pelo operador; compensada por volume e por fresh a preço cheio.
- **`.env` de produção sobrescreve o padrão** → registrar no checklist de deploy.
- **Quem já pagava 0,0100 e usava `/pass` verá o crédito render o dobro** → comportamento desejado.
- Clientes que dependem de dado ao vivo sem saber do `fresh` recebem cache de até 7 dias → o resultado já expõe `cached`, `cache_age_seconds` e `data_as_of`.
