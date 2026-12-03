## ADDED Requirements

### Requirement: Validador de Prontidão Solana x402 e Desafio 402 Multi-Chain
O sistema MUST fornecer o script CLI somente leitura `scripts/check_solana_readiness.php` capaz de verificar via RPC Solana o saldo SOL (> 0) da carteira oficial, a existência da ATA SPL USDC (`EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v`) e a emissão do requisito `solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp` no desafio `HTTP 402` quando `GRID402_SOLANA_X402_ENABLED=true`.

#### Scenario: Carteira Solana pronta com SOL, ATA USDC e flag habilitada
- GIVEN uma carteira Solana oficial com saldo SOL > 0, ATA SPL USDC existente no RPC e `GRID402_SOLANA_X402_ENABLED=true`
- WHEN `check_solana_readiness.php` é executado
- THEN o script MUST reportar status pronto (`exit code 0`), confirmar presença de `solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp` no desafio `402` e MUST NOT expor segredos ou chaves privadas

#### Scenario: Carteira sem SOL ou sem ATA SPL USDC
- GIVEN um retorno RPC indicando `lamports = 0` OU ausência da ATA SPL USDC
- WHEN `check_solana_readiness.php` é executado
- THEN o script MUST retornar falha clara (`exit code 1`) apontando exatamente qual pré-requisito falta
