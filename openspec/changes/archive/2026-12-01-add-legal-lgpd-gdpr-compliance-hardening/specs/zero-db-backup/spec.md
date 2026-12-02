# Spec Delta

## MODIFIED Requirements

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
