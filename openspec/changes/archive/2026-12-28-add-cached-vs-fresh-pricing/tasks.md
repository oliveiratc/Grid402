## 1. Testes

- [x] 1.1 Estender `tests/test_cost_quote.php` com cenários de modos cached e fresh, constantes e repasse de `bypassCache`

## 2. Implementação

- [x] 2.1 `config.php`: preço cached como padrão, constantes `*_FRESH` e helper `grid402_request_wants_fresh()`
- [x] 2.2 `index.php`: seleção de preço por modo e repasse de `fresh` a `cnpj` e `sanctions`
- [x] 2.3 `x402.php`: `quote.modes` para `cnpj` e `sanctions`
- [x] 2.4 Catálogo e `collector.php` com `price_usdc` cached e `fresh_price_usdc`

## 3. Verificação e deploy

- [x] 3.1 Rodar suíte completa de testes PHP
- [ ] 3.2 Atualizar o `.env` de produção (`GRID402_PRICE_CNPJ=0.0050`, `GRID402_USDC_CNPJ_RAW=5000`) antes do deploy
- [ ] 3.3 Gerar pacote com `scripts/package_deploy.ps1` e publicar
