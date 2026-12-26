# Spec Delta

## MODIFIED Requirements

### Requirement: Coleta consistente via allowlist e manifesto SHA-256
O serviço de backup (`public_html/services/backup_manager.php`) SHALL coletar exclusivamente os arquivos críticos de estado e auditoria presentes na allowlist (incluindo `mcp_metrics.json`, além de passes, pedidos, assinaturas, tx/nonces, métricas, growth, tendências, uptime, auth, falhas, reengajamento, monitor e logs `requests.jsonl*`), excluindo `.env`, `sanctions_index/` e caches voláteis.

#### Scenario: Snapshot com leitura consistente e manifesto válido
- **WHEN** o serviço inicia um snapshot sobre o diretório de storage contendo arquivos válidos e arquivos de cache/segredos
- **THEN** cada arquivo da allowlist existente é lido sob trava compartilhada `flock(LOCK_SH)`
- **AND** todo arquivo `.json` incluído é validado quanto a UTF-8 válido e `json_decode` sem erros antes do empacotamento
- **AND** é gerado um `manifest.json` dentro do pacote listando nome, tamanho em bytes, timestamp de modificação e hash `SHA-256` de cada arquivo
- **AND** arquivos `.env`, `sanctions_index/` e caches (`*_cache.json`, `cep_*`, `cnpj_*`, `dossier_*`, `simples_*`, `sanctions_*.json`, `summary_free.json`, `telemetry_paid.json`) não são incluídos no pacote

#### Scenario: Arquivo crítico JSON corrompido impede snapshot silencioso
- **WHEN** um arquivo `.json` presente na allowlist contém JSON malformado ou UTF-8 inválido
- **THEN** o serviço aborta a geração do pacote sem sobrescrever backups existentes
- **AND** retorna erro explícito identificando o arquivo inválido para registro em `backup_status.json` e alerta no Telegram

#### Scenario: Arquivo mp_subscriptions.json é incluído no snapshot e no manifest.json
- **WHEN** `mp_subscriptions.json` válido existe no storage e um backup é gerado
- **THEN** `mp_subscriptions.json` consta no pacote criptografado e possui entrada com `sha256` válido em `manifest.json`

#### Scenario: Snapshot inclui mcp_metrics.json como artefato Zero-PII
- **WHEN** `grid402_backup_allowlist()` é avaliada e um backup é gerado com `mcp_metrics.json` válido
- **THEN** `mcp_metrics.json` integra o snapshot completo e também o artefato off-site Zero-PII (Telegram/GitHub), permanecendo ausente de `grid402_backup_pii_files()`
