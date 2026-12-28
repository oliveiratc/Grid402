## Why

A análise competitiva mostrou concorrentes brasileiros cobrando metade do preço do Grid402 em CNPJ básico e sanções (US$ 0,005 e US$ 0,003 a 0,010). O Grid402 já serve CNPJ a partir de cache de 7 dias, mas cobra o mesmo valor de uma consulta ao vivo. A Limitguard separa `cached` e `fresh`. Separar os dois modos permite igualar o preço de entrada sem sacrificar a receita de quem exige dado em tempo real.

## What Changes

- `cnpj` e `sanctions` passam a ter dois modos de cobrança:
  - **cached** (padrão): `0,0050 USDC` (1 crédito), pode servir cache.
  - **fresh** (`?fresh=1`): `0,0100 USDC` (2 créditos), ignora o cache e consulta a fonte oficial.
- O gateway repassa `fresh` aos serviços como `bypassCache`.
- O bloco `quote` do 402 informa os dois modos.
- Catálogo e collector passam a listar o preço cached como padrão e `fresh_price_usdc`.
- **Impacto de receita aceito pelo operador:** o preço padrão do CNPJ cai de 0,0100 para 0,0050.
- Variáveis de ambiente `GRID402_PRICE_CNPJ` e `GRID402_USDC_CNPJ_RAW` passam a representar o modo cached; novas `GRID402_PRICE_CNPJ_FRESH` e `GRID402_USDC_CNPJ_FRESH_RAW`.

## Capabilities

### New Capabilities
- `cached-fresh-pricing`: cobrança diferenciada por frescor dos dados em `cnpj` e `sanctions`.

### Modified Capabilities

Nenhuma.

## Impact

- `public_html/config.php`, `public_html/index.php`, `public_html/collector.php`, `public_html/x402.php`.
- Deploy: o `.env` de produção PRECISA ser atualizado, senão sobrescreve o novo padrão.
- Fora de escopo: `kyb-audit`, `dossier`, `compliance` e `batch` (mantêm preço atual) e novas listas de sanções.
