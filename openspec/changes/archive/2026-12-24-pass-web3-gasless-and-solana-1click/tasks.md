# Tasks: pass-web3-gasless-and-solana-1click

- [x] 1.1 Adicionar rota `api/v1/pass/solana-context` em `public_html/.htaccess`.
- [x] 1.2 Implementar endpoint gratuito `GET /api/v1/pass/solana-context` em `public_html/index.php` (validação Base58 + `getLatestBlockhash` + `getTokenAccountsByOwner` para `owner` e carteira recebedora).
- [x] 1.3 Suportar `topup_token` opcional em `case 'pass':` de `public_html/index.php` (validando formato/existência antes da liquidação e repassando para emissão/recarga).
- [x] 2.1 Implementar fluxo EVM Gasless (`eth_signTypedData_v4` EIP-3009) em `connectAndPayWeb3Pass` de `public_html/pass.php` para Base, Polygon e Arbitrum, com fallback automático para `eth_sendTransaction` (exceto `code === 4001`).
- [x] 2.2 Implementar fluxo Solana 1-Click em `public_html/pass.php` (carregamento dinâmico de `@solana/web3.js` via jsDelivr, chamada a `/api/v1/pass/solana-context`, montagem da instrução SPL Transfer, `signAndSendTransaction` e polling em `/api/v1/pass-emitir`).
- [x] 3.1 Adicionar testes automatizados cobrindo `solana-context` e `topup_token` em `/api/v1/pass`.
- [x] 3.2 Executar bateria de testes (`verify_storage_integrity.php`, `test_maturity_and_m2m_controls.php`, `openspec validate --all --strict`) e gerar pacote `scripts/package_deploy.ps1`.
