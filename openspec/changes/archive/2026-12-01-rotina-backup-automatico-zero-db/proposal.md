# Proposta: Rotina de Backup Automático Zero-DB (Local + Google Cloud Storage)

## Por quê

O Grid402 armazena todo o seu estado financeiro, operacional e de auditoria em arquivos JSON/JSONL dentro de `GRID402_STORAGE_DIR` (ou `public_html/private_data/` em ambiente local), sem banco de dados relacional. Hoje não existe rotina automática de backup: o Git exclui dados de runtime por segurança e o utilitário manual `scripts/verify_storage_integrity.php --backup` copia apenas arquivos `*.json` para uma subpasta local sem criptografia, sem `requests.jsonl`, sem retenção e sem cópia off-site. Qualquer falha de disco, exclusão acidental ou sobrescrita corrompida na Hostinger coloca em risco saldos de Session Pass, extratos, pedidos Pix e trilhas de auditoria.

## O que muda

- **Serviço central de backup (`public_html/services/backup_manager.php`):** coleta consistente (`flock(LOCK_SH)`) dos arquivos críticos definidos em allowlist estrita, validação UTF-8/JSON, geração de `manifest.json` com `SHA-256`, compactação, criptografia autenticada **AES-256-GCM** (formato `.g402bak`) e rotação **GFS (7 diários + 4 semanais)**.
- **Clientes off-site gratuitos em PHP puro (`public_html/services/backup_offsite_clients.php`):** dupla redundância sem custo (sem cartão/billing):
  1. **Telegram Bot (`sendDocument`)**: envia o artefato `.g402bak` criptografado diretamente para o chat/canal configurado.
  2. **Repositório privado no GitHub (`oliveiratc/grid402-backups`)**: envia e aplica rotação GFS (7 diários + 4 semanais) via Contents REST API usando Fine-Grained Token dedicado.
- **Cliente Google Cloud Storage opcional (`public_html/services/gcs_client.php`):** suporte mantido para uso opcional caso o operador ative billing no GCP no futuro.
- **Provisionamento off-site:** repositório privado `oliveiratc/grid402-backups` criado no GitHub.
- **Script Cron diário (`public_html/cron/backup_storage.php`):** execução CLI estrita (diária `30 6 * * *` UTC / 03:30 BRT), gravação atômica de `backup_status.json`, alerta no Telegram em falhas/warnings e detecção de frescor (`> 28h` sem sucesso).
- **Script CLI de restauração (`scripts/restore_backup.php`):** suporte a `--file`, `--dry-run`, `--force` e `--target`, validando tag GCM + `SHA-256` do manifesto e criando snapshot pré-restore automático antes de sobrescrever.
- **Visibilidade no Cockpit `/admin` (`public_html/admin.php`, `public_html/includes/admin_cockpit_view.php`, `public_html/services/admin_insights.php`):** bloco `backup` sanitizado em `GET /admin?api=stats`, alerta automático de frescor `> 28h` e card de saúde do último backup.
- **Hardening, documentação e testes:** atualização de `.env.example`, `.gitignore`, `scripts/package_deploy.ps1`, `DEPLOY.md` e nova suíte `tests/test_backup_manager.php`.

## Capacidades

### Novas Capacidades
- `zero-db-backup`: Pipeline completo de snapshot consistente, criptografia AES-256-GCM, retenção GFS local e off-site no Google Cloud Storage, monitoramento de frescor, alertas no Telegram e restauração CLI verificada com `--dry-run`.

### Capacidades Modificadas
- `admin-dashboard`: Exposição do status sanitizado do último backup em `GET /admin?api=stats`, integração com alertas operacionais de atraso (`> 28h`) e exibição de card de saúde do backup no cockpit `/admin`.

## Impacto

- **Arquivos novos:** `public_html/services/backup_manager.php`, `public_html/services/backup_offsite_clients.php`, `public_html/services/gcs_client.php`, `public_html/cron/backup_storage.php`, `scripts/restore_backup.php`, `tests/test_backup_manager.php`.
- **Arquivos modificados:** `public_html/admin.php`, `public_html/includes/admin_cockpit_view.php`, `public_html/services/admin_insights.php`, `.env.example`, `.gitignore`, `scripts/package_deploy.ps1`, `DEPLOY.md`.
- **Riscos e cuidados:** perda da variável `GRID402_BACKUP_ENCRYPTION_KEY` inviabiliza a descriptografia dos pacotes — será exigida guarda em cofre externo no `DEPLOY.md`; `.env`, chaves, caches voláteis e `sanctions_index/` permanecem estritamente fora do pacote de backup.
