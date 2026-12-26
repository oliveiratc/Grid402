# zero-db-backup Specification

## Purpose
Garantir backup automático, consistente e criptografado (AES-256-GCM) do armazenamento Zero-DB crítico do Grid402, com retenção GFS local e dupla redundância off-site gratuita (Telegram Bot + repositório privado GitHub, além de suporte opcional ao Google Cloud Storage), restauração CLI verificada e observabilidade no cockpit `/admin`.

## Requirements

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

### Requirement: Compactação e criptografia autenticada AES-256-GCM
O pacote compactado contendo os arquivos da allowlist e o `manifest.json` SHALL ser criptografado com **AES-256-GCM** usando chave de 32 bytes configurada em `GRID402_BACKUP_ENCRYPTION_KEY`, produzindo artefato binário versionado `.g402bak`.

#### Scenario: Geração de artefato `.g402bak` autenticado
- **WHEN** `GRID402_BACKUP_ENCRYPTION_KEY` possui 32 bytes válidos (64 caracteres hexadecimais ou prefixo `base64:` decodificando 32 bytes)
- **THEN** o pacote compactado é criptografado com `openssl_encrypt(..., 'aes-256-gcm', ...)` usando IV aleatório de 12 bytes (`random_bytes(12)`) e tag de autenticação de 16 bytes
- **AND** o arquivo final inicia com o cabeçalho versionado `G402BAK1`, seguido por IV (12 bytes), tag GCM (16 bytes) e ciphertext

#### Scenario: Chave ausente ou inválida bloqueia a execução
- **WHEN** `GRID402_BACKUP_ENCRYPTION_KEY` está ausente, vazia ou não decodifica para exatamente 32 bytes
- **THEN** o serviço recusa gerar backup em texto claro
- **AND** registra erro de configuração sem expor o valor de variáveis sensíveis nos logs

#### Scenario: Adulteração de ciphertext ou tag falha na autenticação
- **WHEN** um único byte do IV, da tag GCM ou do ciphertext de um arquivo `.g402bak` é alterado
- **THEN** a descriptografia falha imediatamente na verificação da tag autenticada antes de extrair qualquer arquivo

---

### Requirement: Armazenamento local protegido e retenção GFS
O artefato criptografado SHALL ser gravado atomicamente fora do `public_html` (`GRID402_BACKUP_DIR`), com proteção `.htaccess` em eventual fallback interno, aplicando rotação **GFS (7 diários + 4 semanais)** aos snapshots locais.

#### Scenario: Gravação atômica fora do DocumentRoot e proteção de fallback
- **WHEN** o backup local é salvo no diretório configurado em `GRID402_BACKUP_DIR`
- **THEN** a escrita ocorre em arquivo temporário seguido de `rename()` atômico para o nome final (`grid402_daily_YYYYMMDD_HHMMSS.g402bak` ou `grid402_weekly_YYYYMMDD_HHMMSS.g402bak` aos domingos)
- **AND** caso o diretório de backup esteja sob `public_html`, um `.htaccess` com bloqueio total (`Require all denied` / `Deny from all`) é garantido no diretório

#### Scenario: Política GFS preserva 7 diários e 4 semanais
- **WHEN** existem mais de 7 arquivos `grid402_daily_*.g402bak` ou mais de 4 arquivos `grid402_weekly_*.g402bak` no diretório local
- **THEN** a rotação mantém exatamente os 7 diários mais recentes e os 4 semanais mais recentes por timestamp do nome do arquivo
- **AND** remove apenas os excedentes mais antigos

---

### Requirement: Envio off-site em PHP puro (Telegram + Repositório Privado GitHub + GCS opcional)
Os clientes off-site (`public_html/services/backup_offsite_clients.php` e `public_html/services/gcs_client.php`) SHALL enviar cópias criptografadas `.g402bak` via PHP puro (`cURL`) sem dependências Composer e sem expor endpoint HTTP, aplicando segregação estrita de PII:
- **Local e GCS (opcional):** recebem o snapshot completo criptografado com todos os arquivos da allowlist e rotação GFS (7 diários + 4 semanais).
- **Telegram (`sendDocument`) e GitHub Privado (`oliveiratc/grid402-backups`):** recebem exclusivamente o artefato criptografado **Zero-PII** (excluindo `growth.json`, `mp_subscriptions.json`, `mp_orders.json` e `pass_reengagement_queue.json`).

#### Scenario: Upload e rotação GFS off-site gratuitos bem-sucedidos
- **WHEN** Telegram, GitHub privado e GCS estão configurados sobre um storage contendo `session_passes.json`, `growth.json`, `mp_subscriptions.json` e `mp_orders.json`
- **THEN** o snapshot local e o enviado ao GCS contêm todos os arquivos da allowlist (incluindo `mp_subscriptions.json` e `growth.json`)
- **AND** o pacote `.g402bak` enviado ao Telegram (`sendDocument`) e ao GitHub (`PUT /repos/{owner}/{repo}/contents/...`) SHALL omitir `growth.json`, `mp_subscriptions.json`, `mp_orders.json` e `pass_reengagement_queue.json`
- **AND** o cliente GitHub lista o prefixo e remove excedentes conforme a regra GFS (7 diários + 4 semanais), registrando `pii_segregated: true` em `backup_status.json`.

#### Scenario: Falha em destino off-site preserva backup local e notifica operador
- **WHEN** o envio ou rotação falha em qualquer destino off-site configurado (Telegram, GitHub ou GCS) por timeout, HTTP `>= 400` ou erro de rede
- **THEN** o backup local já validado permanece preservado em `GRID402_BACKUP_DIR`
- **AND** `backup_status.json` registra `local_ok: true`, a flag do destino com erro como `false` e status `degraded` com mensagem sanitizada (sem expor tokens)
- **AND** um alerta operacional é disparado no Telegram.

### Requirement: Execução via Cron CLI, frescor > 28h e alertas Telegram
O script `public_html/cron/backup_storage.php` SHALL executar exclusivamente em modo CLI/Cron, gravar `backup_status.json` atomicamente e acionar alertas no Telegram em falha, degradação ou atraso superior a 28 horas.

#### Scenario: Acesso HTTP direto ao script de cron é bloqueado
- **WHEN** `public_html/cron/backup_storage.php` é requisitado via HTTP/navegador (`php_sapi_name() !== 'cli'`)
- **THEN** o script responde `HTTP 403 Forbidden` e encerra imediatamente sem executar backup

#### Scenario: Detecção de backup atrasado (> 28h) dispara alerta único com cooldown
- **WHEN** a rotina de monitoramento verifica `backup_status.json` e o último backup bem-sucedido (`last_success_at`) tem mais de 28 horas (ou nunca ocorreu com histórico existente)
- **THEN** o estado efetivo do backup é marcado como `stale` (atrasado)
- **AND** um alerta é enviado no Telegram respeitando janela de cooldown para evitar spam a cada polling do painel

---

### Requirement: Restauração CLI segura com --dry-run e snapshot pré-restore
O utilitário `scripts/restore_backup.php` SHALL validar integralmente o backup criptografado antes de tocar nos arquivos de destino e criar um snapshot pré-restore ao restaurar com `--force`.

#### Scenario: Validação completa em modo --dry-run sem alterar destino
- **WHEN** o operador executa `php scripts/restore_backup.php --file=<caminho.g402bak> --dry-run`
- **THEN** o script verifica o cabeçalho `G402BAK1`, descriptografa via AES-256-GCM, confere o `manifest.json` e valida o `SHA-256` de 100% dos arquivos extraídos em diretório temporário isolado
- **AND** nenhum arquivo do diretório de destino é criado, sobrescrito ou removido

#### Scenario: Restauração com --force cria pré-backup antes de sobrescrever
- **WHEN** o operador executa `php scripts/restore_backup.php --file=<caminho.g402bak> --force`
- **THEN** após validar a tag GCM e todos os hashes `SHA-256` do manifesto, o script salva um snapshot pré-restore dos arquivos atuais existentes no destino
- **AND** grava os arquivos restaurados de forma atômica no diretório de destino e remove arquivos temporários ao concluir
