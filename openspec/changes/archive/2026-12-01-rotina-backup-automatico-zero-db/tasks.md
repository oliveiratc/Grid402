# Tasks: Rotina de Backup Automático Zero-DB (Local + Google Cloud Storage)

## 1. Infraestrutura Off-site (Custo Zero)
- [x] 1.1 Criar repositório privado dedicado no GitHub (`oliveiratc/grid402-backups`) via MCP e documentar a alternativa gratuita (Telegram `sendDocument` + GitHub Privado, mantendo GCS como opcional futuro).
- [x] 1.2 Documentar no `DEPLOY.md` o uso do Telegram Bot, Fine-Grained Token do GitHub restrito a `oliveiratc/grid402-backups` (e opção GCS) no `.env` da Hostinger.

## 2. Serviço Core de Backup e Criptografia (`public_html/services/backup_manager.php`)
- [x] 2.1 Implementar definição da allowlist de arquivos críticos e resolução segura de `GRID402_BACKUP_DIR` (fora de `public_html`, com `.htaccess` em fallback).
- [x] 2.2 Implementar leitura consistente (`flock(LOCK_SH)`), validação UTF-8/JSON antes do empacotamento e geração de `manifest.json` com `SHA-256`.
- [x] 2.3 Implementar compactação e criptografia/descriptografia **AES-256-GCM** no formato versionado `G402BAK1` com validação estrita de `GRID402_BACKUP_ENCRYPTION_KEY` (32 bytes).
- [x] 2.4 Implementar rotação GFS (**7 diários + 4 semanais** aos domingos) no diretório local e gravação atômica de `backup_status.json`.

## 3. Cliente Google Cloud Storage em PHP Puro (`public_html/services/gcs_client.php`)
- [x] 3.1 Implementar geração de JWT RS256 (`openssl_sign`) e troca por `access_token` OAuth2 via `cURL` (com suporte a `$httpTransport` injetável para testes).
- [x] 3.2 Implementar upload de objeto (`uploadType=media`), listagem por prefixo e exclusão para aplicar rotação GFS no bucket GCS.
- [x] 3.3 Integrar upload off-site ao fluxo do `backup_manager.php` preservando o backup local e sinalizando estado `degraded` em caso de erro de rede/API.

## 4. Cron Diário e Monitoramento de Frescor (`> 28h`)
- [x] 4.1 Criar `public_html/cron/backup_storage.php` com bloqueio HTTP (`403` fora de CLI), execução do ciclo completo de backup e saída estruturada de log sem expor segredos.
- [x] 4.2 Integrar disparo de alerta operacional no Telegram (`grid402_send_telegram_admin_alert`) para falhas locais, falhas no GCS e atraso `> 28h` (com cooldown anti-spam).
- [x] 4.3 Expor `grid402_get_backup_health()` em `public_html/services/backup_manager.php` (consumido por `admin.php`) com sanitização de campos.

## 5. Utilitário CLI de Restauração (`scripts/restore_backup.php`)
- [x] 5.1 Criar `scripts/restore_backup.php` aceitando `--file`, `--dry-run`, `--force` e `--target`, restrito a CLI.
- [x] 5.2 Implementar validação de cabeçalho `G402BAK1`, tag AES-256-GCM e 100% dos hashes `SHA-256` do `manifest.json` antes de qualquer escrita.
- [x] 5.3 Implementar criação de snapshot pré-restore antes de sobrescrever arquivos existentes quando executado com `--force`.

## 6. Painel Admin (`/admin`)
- [x] 6.1 Incluir bloco sanitizado `backup` no JSON de `GET /admin?api=stats` em `public_html/admin.php`.
- [x] 6.2 Adicionar card visual **Saúde do Backup** em `public_html/includes/admin_cockpit_view.php` (status `OK`/`DEGRADADO`/`ATRASADO`/`FALHA`, timestamp, tamanho, contagem de arquivos e status Local/GCS) com atualização via polling JS.

## 7. Hardening e Documentação
- [x] 7.1 Atualizar `.env.example` com todas as variáveis `GRID402_BACKUP_*`.
- [x] 7.2 Atualizar `.gitignore` e `$sensitivePatterns` em `scripts/package_deploy.ps1` para bloquear `*.g402bak` e credenciais GCS.
- [x] 7.3 Atualizar `DEPLOY.md` com agendamento do cron (`30 6 * * *`), configuração do GCS e instrução obrigatória de guarda da `GRID402_BACKUP_ENCRYPTION_KEY` em cofre externo.

## 8. Testes e Verificação Final
- [x] 8.1 Criar `tests/test_backup_manager.php` cobrindo allowlist/exclusão de `.env` e caches, AES-256-GCM, falha por adulteração, JSON corrompido, rotação GFS (local e GCS mockado), frescor `> 28h`, `--dry-run`, `--force` com pré-restore e payload sanitizado em `/admin?api=stats`.
- [x] 8.2 Executar `tests/test_backup_manager.php` e a suíte de testes existente (`tests/test_admin_dashboard.php`), além de validar `scripts/package_deploy.ps1`.
