## ADDED Requirements

### Requirement: Descarte Estrito de CPFs (Zero-PII) e Sincronização Atômica CGU
O indexador `public_html/services/cgu_index.php`, integrado ao `public_html/sync_sanctions.php`, MUST baixar e processar os ZIPs/CSVs diários da CGU (CEIS/CNEP) descartando 100% dos registros de CPF (apenas CNPJs PJ de 14 dígitos são persistidos) e gravando `cgu_ceis_cnep_index.json` atomicamente sem derrubar outros feeds nem apagar índice válido anterior em caso de falha.

#### Scenario: Ingestão de CSVs CEIS/CNEP descarta CPFs e indexa apenas PJs
- GIVEN fixtures ZIP/CSV de CEIS e CNEP contendo mistura de CPFs (11 dígitos) e CNPJs válidos (14 dígitos)
- WHEN `grid402_cgu_sync_index` executa a sincronização
- THEN `cgu_ceis_cnep_index.json` MUST indexar apenas os CNPJs válidos, registrar `skipped_cpf > 0` e MUST NOT conter nenhum CPF em disco

#### Scenario: Falha no download CGU preserva índice anterior e não quebra sync_sanctions.php
- GIVEN um índice CGU válido já salvo em disco e uma falha de rede no download seguinte
- WHEN o sync é executado
- THEN o índice válido anterior MUST permanecer intacto e os feeds internacionais em `sync_sanctions.php` MUST continuar normalmente
