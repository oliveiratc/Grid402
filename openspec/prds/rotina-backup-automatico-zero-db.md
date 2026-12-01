# PRD: Rotina de Backup Automático Zero-DB (Local + Google Cloud Storage)

**Status:** Concluído e Arquivado (2026-12-01)  
**Data:** 2026-12-01  
**Autor:** Thiago Campos + Antigravity  

---

## 1. Contexto e Problema

O Grid402 opera com arquitetura **Zero-DB** em shared hosting (LiteSpeed na Hostinger), persistindo todo o estado operacional, financeiro e de auditoria em arquivos JSON e JSONL dentro de `GRID402_STORAGE_DIR` (ou `public_html/private_data/` como fallback local).

Entre os arquivos críticos em produção que sustentam o negócio estão:
- **Financeiro e Créditos:** `session_passes.json`, `pass_statements.json`, `mp_orders.json`, `used_txs.json`, `used_nonces.json`, `payment_failures.json`, `pass_reengagement_queue.json`.
- **Métricas, Histórico e Auditoria:** `metrics.json`, `growth.json`, `trends_history.json`, `uptime_history.json`, `requests.jsonl`, `requests.jsonl.1`.
- **Operação e Segurança:** `admin_auth.json`, `admin_recovery_rate.json`, `monitor_state.json`.

Atualmente, **não existe rotina automática de backup** no projeto:
1. O repositório Git exclui intencionalmente `.env`, backups e arquivos de runtime por segurança (`.gitignore`), portanto dados de produção não são versionados.
2. O utilitário existente [`scripts/verify_storage_integrity.php`](../../scripts/verify_storage_integrity.php) (`--backup`) é apenas manual, copia somente `*.json` (ignorando `requests.jsonl` e `requests.jsonl.1`), grava dentro do próprio diretório local sem criptografia e não possui política de retenção nem cópia externa (off-site).
3. Sem cópia off-site automatizada, criptografada e com validação de restauração, qualquer falha de disco, exclusão acidental ou sobrescrita corrompida na Hostinger coloca em risco histórico financeiro, saldos de Session Pass e trilhas de auditoria.

---

## 2. Objetivos

1. **Snapshot Consistente e Criptografado:**
   - Gerar pacotes diários contendo todos os arquivos críticos de estado e auditoria, com leitura consistente (`flock(LOCK_SH)`), validação UTF-8/JSON pré-empacotamento, manifesto com hashes `SHA-256` por arquivo e criptografia **AES-256-GCM**.
2. **Armazenamento Dual (Local + Off-site no Google Cloud Storage):**
   - Persistir cópia local fora do `public_html` (`GRID402_BACKUP_DIR`, com proteção `.htaccess` caso ocorra fallback interno).
   - Enviar cópia off-site diretamente do cron em **PHP puro** (`openssl_sign` JWT RS256 + `cURL` para a GCS JSON API), sem dependências Composer e sem expor endpoint HTTP público.
3. **Política de Retenção GFS (Grandfather-Father-Son):**
   - Manter **7 snapshots diários + 4 snapshots semanais** (domingos), aplicando rotação automática tanto no disco local quanto no bucket GCS.
4. **Restauração Testável e Segura (`--dry-run`):**
   - Disponibilizar utilitário CLI (`scripts/restore_backup.php`) para descriptografar, validar integridade (tag GCM + `SHA-256` do manifesto) e restaurar o storage com snapshot pré-restore automático antes de sobrescrever arquivos.
5. **Observabilidade Ativa (Telegram + Cockpit `/admin`):**
   - Registrar metadados de cada execução em `backup_status.json`, alertar no Telegram em caso de falha ou atraso (`> 28h` sem sucesso) e exibir um card de saúde do último backup no painel `/admin`.

---

## 3. Não Objetivos (Fora do Escopo)

- **Segredos e `.env` no pacote de backup:** variáveis de ambiente, chaves privadas e credenciais de Service Account **não** serão incluídas nos snapshots (devem ser guardadas separadamente em cofre de senhas).
- **Dados reconstruíveis ou caches voláteis:** `sanctions_index/` (reconstruível via `sync_sanctions.php`) e caches (`*_cache.json`, `cep_*`, `cnpj_*`, `dossier_*`, `simples_*`, `sanctions_*.json`, `summary_free.json`, `telemetry_paid.json`) ficam fora do pacote para manter o backup enxuto e rápido.
- **Dependências Composer no `public_html`:** toda a integração com GCS e criptografia deve rodar em PHP 8.1+ padrão (`ext-openssl`, `ext-curl`, `ext-json`, `ext-zlib`/`PharData`).
- **Endpoint HTTP para download de backups:** nenhum arquivo de backup ou rota de download será exposto via web.
- **Migração para banco SQL:** a solução preserva integralmente a arquitetura Zero-DB.

---

## 4. Histórias de Usuário

- **HU01 (Operador — Backup Automático):** Como operador, quero que um cron diário na Hostinger gere automaticamente um snapshot criptografado dos dados críticos e o envie para o Google Cloud Storage sem minha intervenção.
- **HU02 (Operador — Retenção Controlada):** Como operador, quero que o sistema mantenha os últimos 7 backups diários e 4 backups semanais (GFS) automaticamente, evitando lotar o disco da Hostinger ou acumular custos no GCS.
- **HU03 (Operador — Restauração Segura):** Como operador, diante de um incidente, quero executar um comando CLI com `--dry-run` para validar um arquivo de backup criptografado e restaurá-lo com segurança sabendo que um pré-backup do estado atual é feito antes.
- **HU04 (Operador — Alerta Proativo):** Como operador, quero receber um alerta imediato no Telegram se o backup local falhar, se o upload para o GCS falhar ou se passarem mais de 28 horas sem um backup bem-sucedido.
- **HU05 (Operador — Visibilidade no `/admin`):** Como operador, quero ver no cockpit `/admin` um card indicando se o último backup está saudável, quando rodou, seu tamanho e se a cópia off-site no GCS foi confirmada.

---

## 5. Requisitos Funcionais

| ID | Requisito | Prioridade |
|---|---|---|
| **RF01** | **Serviço de Backup (`public_html/services/backup_manager.php`):** Coletar os arquivos críticos definidos na allowlist (`session_passes.json`, `pass_statements.json`, `mp_orders.json`, `used_txs.json`, `used_nonces.json`, `metrics.json`, `growth.json`, `trends_history.json`, `uptime_history.json`, `admin_auth.json`, `admin_recovery_rate.json`, `payment_failures.json`, `pass_reengagement_queue.json`, `monitor_state.json`, `requests.jsonl`, `requests.jsonl.1`), usando leitura consistente (`flock(LOCK_SH)`), validando UTF-8/JSON válido dos `.json` e gerando `manifest.json` com tamanho, timestamp e `SHA-256` de cada item. | Must |
| **RF02** | **Compactação e Criptografia AES-256-GCM:** Empacotar os arquivos e o `manifest.json` em arquivo compactado (`.tar.gz` / `.zip`) e criptografar em formato versionado (`magic` + versão + IV 12 bytes + tag GCM 16 bytes + ciphertext) usando `openssl_encrypt(..., 'aes-256-gcm', ...)` com chave dedicada `GRID402_BACKUP_ENCRYPTION_KEY` (32 bytes / hex ou base64 no `.env`). | Must |
| **RF03** | **Armazenamento Local e Rotação GFS:** Gravar o artefato criptografado de forma atômica (arquivo temporário + `rename`) em `GRID402_BACKUP_DIR` (padrão fora do `public_html`, ex.: `dirname(GRID402_STORAGE_DIR) . '/grid402_backups'`; caso caia em fallback interno, garantir `.htaccess` com `Deny from all` / `Require all denied`) e aplicar retenção GFS (7 diários + 4 semanais de domingo). | Must |
| **RF04** | **Cliente GCS em PHP Puro (`public_html/services/gcs_client.php`):** Autenticar Service Account via JWT RS256 assinado com `openssl_sign` (`SHA256`), trocar pelo token OAuth2 em `https://oauth2.googleapis.com/token` e realizar upload multipart/media, listagem e exclusão (rotação GFS) via Google Cloud Storage JSON API usando apenas `cURL`. | Must |
| **RF05** | **Provisionamento de Bucket Privado no GCS:** Verificar/criar bucket privado dedicado no GCP com Uniform Bucket-Level Access, Public Access Prevention (`enforced`) e Lifecycle Rule compatível de segurança, mantendo credenciais via variáveis `.env` (`GRID402_BACKUP_GCS_BUCKET`, `GRID402_BACKUP_GCS_PREFIX`, `GRID402_BACKUP_GCS_SA_EMAIL`, `GRID402_BACKUP_GCS_PRIVATE_KEY` ou caminho para JSON da Service Account fora do `public_html`). | Must |
| **RF06** | **Script Cron (`public_html/cron/backup_storage.php`):** Executável via CLI/Cron diário (`30 6 * * *` UTC = 03:30 BRT), bloqueando acesso HTTP direto (apenas CLI ou token `GRID402_CRON_SECRET` se aplicável — preferencialmente CLI estrito), persistindo o resultado em `backup_status.json` com gravação atômica e disparando alerta no Telegram em caso de falha ou warning. | Must |
| **RF07** | **Monitoramento de Frescor (`> 28h`):** Verificar na rotina de monitoramento/status (e no cron/health check) se o último backup bem-sucedido tem mais de 28 horas; em caso positivo, sinalizar estado degradado em `backup_status.json` e enviar alerta único (anti-spam/cooldown) no Telegram. | Must |
| **RF08** | **Script de Restauração CLI (`scripts/restore_backup.php`):** Aceitar parâmetros `--file=<caminho>`, `--dry-run`, `--force` e `--target=<dir>`; validar cabeçalho, descriptografar com `GRID402_BACKUP_ENCRYPTION_KEY`, verificar `SHA-256` de cada arquivo contra `manifest.json` e, antes de restaurar (quando não for `--dry-run`), criar snapshot pré-restore do diretório atual. | Must |
| **RF09** | **Card de Saúde no Cockpit `/admin` (`admin.php` + `admin_cockpit_view.php`):** Expor metadados sanitizados de `backup_status.json` em `GET /admin?api=stats` (sem expor caminhos internos sensíveis ou chaves) e exibir card visual no `/admin` com status (`OK`, `DEGRADADO/ATRASADO`, `FALHA`), data/hora do último backup, tamanho do pacote, arquivos incluídos e status Local/GCS. | Must |
| **RF10** | **Documentação e Testes Automatizados:** Atualizar `.env.example` e `DEPLOY.md` (incluindo instruções de cron, GCS e guarda da `GRID402_BACKUP_ENCRYPTION_KEY` em cofre externo fora da Hostinger) e criar suíte `tests/test_backup_manager.php` cobrindo empacotamento, criptografia/descriptografia AES-256-GCM, adulteração de tag/hash, rotação GFS, mock de upload GCS, restauração `--dry-run` e frescor `> 28h`. | Should |

---

## 6. Requisitos Não Funcionais

- **Segurança:**
  - Nenhuma chave (`GRID402_BACKUP_ENCRYPTION_KEY`, chave privada da Service Account GCS) ou conteúdo de backup pode ser gravado em logs, respostas HTTP ou repositório Git.
  - Arquivos gerados localmente devem ter permissões restritas (`0600`/`0700` quando suportado pelo ambiente) e diretório protegido fora do `DocumentRoot`.
  - O script `restore_backup.php` deve exigir execução exclusivamente em CLI (`php_sapi_name() === 'cli'`).
- **Confiabilidade e Gravação Atômica:**
  - Todas as escritas de artefatos e de `backup_status.json` devem usar gravação em arquivo temporário + `rename()`.
  - Falha no upload para o GCS **não** deve descartar o backup local já validado; o status deve registrar `local_ok: true` e `gcs_ok: false` com erro sanitizado e disparo de alerta no Telegram.
- **Performance e Limites de Shared Hosting:**
  - Tempo de execução alvo `< 30s` e consumo controlado de memória (`<= 128 MB`) ao excluir caches voláteis e `sanctions_index/`.
  - Timeouts explícitos nas requisições HTTP para OAuth2/GCS (`connect_timeout <= 5s`, `timeout <= 30s`).
- **Compatibilidade:**
  - PHP 8.1+ padrão, compatível com LiteSpeed/CLI da Hostinger e Windows/Linux em desenvolvimento local.

---

## 7. Riscos e Mitigações

| Risco | Impacto | Mitigação |
|---|---|---|
| Perda da `GRID402_BACKUP_ENCRYPTION_KEY` | Alto (backups criptografados tornam-se irrecuperáveis) | Documentação explícita no `DEPLOY.md` exigindo backup da chave em cofre de senhas fora da Hostinger; validação clara de formato no boot do script. |
| Escrita concorrente em JSON/JSONL durante o snapshot | Médio (arquivo truncado ou JSON inválido) | Uso de `flock(LOCK_SH)` na leitura, validação `json_decode` antes de empacotar e falha explícita caso algum arquivo crítico esteja corrompido. |
| Falha silenciosa do Cron da Hostinger | Alto (falsa sensação de segurança) | Gravação de `backup_status.json`, verificação de atraso `> 28h` integrada ao monitoramento e alerta no Telegram + destaque visual no `/admin`. |
| Indisponibilidade temporária da API do GCS | Médio (sem cópia off-site no dia) | Backup local continua garantido e válido; `backup_status.json` registra falha parcial e envia alerta imediato no Telegram. |
| Crescimento de `requests.jsonl` ao longo do tempo | Baixo/Médio (pacote maior e upload mais lento) | Compactação prévia à criptografia (alta taxa de compressão em JSON/JSONL) e preservação apenas de `requests.jsonl` e `requests.jsonl.1` conforme rotação já existente. |

---

## 8. Critérios de Sucesso

1. `php public_html/cron/backup_storage.php` executa com código `0`, gera arquivo criptografado local com extensão dedicada (ex.: `.g402bak`) dentro de `GRID402_BACKUP_DIR`, envia ao bucket GCS configurado e grava `backup_status.json` com `status = "ok"`.
2. `php scripts/restore_backup.php --file=<backup> --dry-run` descriptografa em memória/diretório temporário isolado, valida a tag GCM e 100% dos hashes `SHA-256` do `manifest.json` sem alterar dados de produção.
3. `php scripts/restore_backup.php --file=<backup> --force` restaura integralmente os arquivos críticos após gerar snapshot pré-restore.
4. A política GFS mantém no máximo 7 snapshots diários + 4 semanais ao simular múltiplos ciclos consecutivos, tanto localmente quanto no GCS.
5. Falha simulada (chave ausente, erro GCS ou atraso `> 28h`) dispara notificação no Telegram e reflete imediatamente no card de saúde do painel `/admin`.
6. Todos os cenários automatizados em `tests/test_backup_manager.php` passam sem regressão na suíte existente.
