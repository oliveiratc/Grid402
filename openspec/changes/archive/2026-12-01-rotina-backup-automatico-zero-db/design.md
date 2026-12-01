# Design Técnico: Rotina de Backup Automático Zero-DB

## 1. Arquitetura e Fluxo de Dados

```text
Hostinger Cron (30 6 * * * UTC)
   │
   ▼
public_html/cron/backup_storage.php (CLI estrito)
   │
   ├──► public_html/services/backup_manager.php
   │       ├── 1. Coleta allowlist com flock(LOCK_SH) + validação UTF-8/JSON
   │       ├── 2. Gera manifest.json (SHA-256, bytes, mtime)
   │       ├── 3. Compacta em arquivo .zip/.tar.gz temporário
   │       ├── 4. Criptografa em AES-256-GCM (.g402bak)
   │       ├── 5. Grava atomicamente em GRID402_BACKUP_DIR + .htaccess fallback
   │       └── 6. Aplica rotação GFS local (7 diários + 4 semanais)
   │
   ├──► public_html/services/backup_offsite_clients.php (PHP puro: Telegram sendDocument + GitHub Privado)
   │       ├── 1. Envia .g402bak como documento no Telegram (<= 49 MB)
   │       └── 2. Envia via GitHub Contents API (oliveiratc/grid402-backups) e aplica rotação GFS
   │
   ├──► public_html/services/gcs_client.php (Opcional futuro: JWT RS256 + OAuth2 + cURL)
   │       └── Upload e rotação GFS caso GRID402_BACKUP_GCS_* esteja configurado
   │
   ├──► Grava backup_status.json atomicamente em GRID402_PRIVATE_DIR
   │
   └──► Se erro local, erro GCS ou atraso > 28h:
           └── grid402_send_telegram_admin_alert() (com cooldown)

Cockpit /admin (admin.php + admin_insights.php + admin_cockpit_view.php)
   └── Lê backup_status.json, calcula frescor (>28h), dispara alerta se atrasado
       e renderiza card de saúde do backup via GET /admin?api=stats
```

---

## 2. Decisões Técnicas e Estruturas

### 2.1. Allowlist de Arquivos Críticos
Arquivos incluídos quando existentes em `GRID402_PRIVATE_DIR`:
- `session_passes.json`, `pass_statements.json`, `mp_orders.json`, `used_txs.json`, `used_nonces.json`
- `payment_failures.json`, `pass_reengagement_queue.json`, `admin_auth.json`, `admin_recovery_rate.json`
- `metrics.json`, `growth.json`, `trends_history.json`, `uptime_history.json`, `monitor_state.json`
- `requests.jsonl`, `requests.jsonl.1`

Arquivos/pastas explicitamente excluídos: `.env`, `sanctions_index/`, `backups/`, `*_cache.json`, `cep_*.json`, `cnpj_*.json`, `dossier_*.json`, `simples_*.json`, `sanctions_*.json`, `summary_free.json`, `telemetry_paid.json`.

### 2.2. Formato Binário `.g402bak` e Chave AES-256-GCM
- **Variável:** `GRID402_BACKUP_ENCRYPTION_KEY` no `.env`.
  - Aceita 64 caracteres hexadecimais (32 bytes) ou prefixo `base64:` cujo payload decodifica para exatamente 32 bytes.
- **Layout do arquivo `.g402bak`:**
  - Bytes `0..7`: Magic + Versão = `G402BAK1` (8 bytes ASCII)
  - Bytes `8..19`: IV aleatório = `random_bytes(12)` (12 bytes)
  - Bytes `20..35`: Auth Tag GCM = 16 bytes
  - Bytes `36..N`: Ciphertext produzido por `openssl_encrypt($archiveBytes, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'G402BAK1', 16)`
- **Compactação:** bundle JSON estruturado (`manifest` + `files_b64`) compactado com `gzencode($json, 6)` via `ext-zlib` (universal em Windows/Linux/Hostinger, sem depender de `ext-zip` e imune a path traversal na extração). Contém `manifest` (`schema_version`, `created_at`, `files[]` com `name`, `size`, `sha256`, `mtime`) e o conteúdo dos arquivos da allowlist.

### 2.3. Nomenclatura e Retenção GFS (Local e GCS)
- Aos domingos (`gmdate('w') === '0'` em UTC, ou configurável por data fornecida nos testes), o snapshot recebe o prefixo semanal:
  - Diário: `grid402_daily_YYYYMMDD_HHMMSS.g402bak`
  - Semanal: `grid402_weekly_YYYYMMDD_HHMMSS.g402bak`
- Retenção aplicada separadamente por categoria (ordenado lexicograficamente por timestamp decrescente):
  - Mantém os **7** mais recentes `grid402_daily_*.g402bak`.
  - Mantém os **4** mais recentes `grid402_weekly_*.g402bak`.
- Diretório local padrão (`grid402_get_backup_dir()`):
  1. `GRID402_BACKUP_DIR` do `.env`, se definido.
  2. Caso `GRID402_STORAGE_DIR` esteja fora de `public_html`, `dirname(GRID402_PRIVATE_DIR) . '/grid402_backups'`.
  3. Caso contrário (ambiente local/fallback), `GRID402_PRIVATE_DIR . '/backups'` com `.htaccess` obrigatório contendo `Require all denied` / `Deny from all`.

### 2.4. Cliente GCS em PHP Puro (`gcs_client.php`)
- Credenciais aceitas via `.env`:
  - `GRID402_BACKUP_GCS_BUCKET` (ex.: `grid402-backups-prod`)
  - `GRID402_BACKUP_GCS_PREFIX` (padrão: `storage/`)
  - `GRID402_BACKUP_GCS_SA_FILE` (caminho fora de `public_html` para o JSON da Service Account) **ou** par `GRID402_BACKUP_GCS_SA_EMAIL` + `GRID402_BACKUP_GCS_PRIVATE_KEY` (PEM com `\n`).
- Autenticação:
  - Header JWT `{"alg":"RS256","typ":"JWT"}`, Claims `iss`, `scope: "https://www.googleapis.com/auth/devstorage.read_write"`, `aud: "https://oauth2.googleapis.com/token"`, `iat`, `exp` (+3600s).
  - Assinatura via `openssl_sign($signingInput, $sig, $privateKey, OPENSSL_ALGO_SHA256)`.
  - Troca via `POST https://oauth2.googleapis.com/token` (`grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer`).
- Operações GCS JSON API:
  - Upload: `POST https://storage.googleapis.com/upload/storage/v1/b/{bucket}/o?uploadType=media&name={urlEncodedObject}` com `Content-Type: application/octet-stream`.
  - Listagem: `GET https://storage.googleapis.com/storage/v1/b/{bucket}/o?prefix={prefix}`.
  - Exclusão (rotação): `DELETE https://storage.googleapis.com/storage/v1/b/{bucket}/o/{urlEncodedObject}`.
- **Testabilidade:** `gcs_client.php` aceitará um `$httpTransport` callable opcional para mockar respostas OAuth2/GCS em `tests/test_backup_manager.php` sem depender de rede.

### 2.5. Estrutura de `backup_status.json` e Alerta de Frescor (`> 28h`)
Salvo atomicamente em `GRID402_PRIVATE_DIR . '/backup_status.json'`:
```json
{
  "schema_version": 1,
  "status": "ok",
  "last_run_at": "2026-12-01T06:30:05+00:00",
  "last_success_at": "2026-12-01T06:30:05+00:00",
  "last_alert_at": null,
  "artifact_name": "grid402_daily_20261201_063000.g402bak",
  "tier": "daily",
  "size_bytes": 184320,
  "files_count": 14,
  "sha256": "...",
  "local_ok": true,
  "gcs_ok": true,
  "gcs_configured": true,
  "retention": { "local_kept": 8, "gcs_kept": 8 },
  "error": ""
}
```
- **Checagem de frescor (`grid402_get_backup_health()`):**
  - Calcula `age_hours` a partir de `last_success_at` (ou `null` se nunca rodou).
  - Se `last_success_at !== null` e `age_hours > 28`: `is_stale = true` e status efetivo `stale`, disparando `grid402_send_telegram_admin_alert()` com cooldown de 12 horas gravado em `backup_alert_state.json` (evitando acoplar escrita na leitura de status sem controle).
- **Segurança no `/admin`:** `grid402_get_backup_health()` nunca retorna caminhos absolutos de disco, chaves ou nome completo de chave privada.

### 2.6. Hardening de Empacotamento e Git
- `.gitignore`: adicionar `*.g402bak`, `**/grid402_backups/`, `*-sa-key.json`, `gcs-credentials*.json`.
- `scripts/package_deploy.ps1`: adicionar `*.g402bak` e `*gcs*sa*.json` em `$sensitivePatterns` para garantir que nenhum snapshot ou credencial entre no ZIP de deploy da Hostinger.
