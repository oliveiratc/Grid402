# Guia de Deploy na Hostinger // Grid402

Este documento detalha o passo a passo para colocar o **Grid402** em produção no LiteSpeed da Hostinger.

---

## 📦 1. Pacote de Produção Gerado
O pacote otimizado já foi gerado e se encontra em:
👉 `dist/grid402_hostinger_deploy.zip` (pacote ZIP com caminhos POSIX, ~3,6 MB)

Ele contém estritamente os arquivos de produção necessários:
* `.htaccess` (roteamento, CORS e compressão)
* `index.php` (porteiro x402 e landing page)
* `collector.php` (motor paralelo de coleta cURL Multi)
* `config.php` (catálogo e constantes)
* `x402.php` (validação on-chain na Base)
* `llms.txt` (manifesto para IA)
* `private_data/.htaccess` (bloqueio total de acesso direto)

*(Se precisar recriar o zip a qualquer momento, execute `powershell -ExecutionPolicy Bypass -File scripts\package_deploy.ps1`)*.

---

## 🚀 2. Passo a Passo no hPanel da Hostinger

### Passo 2.1: Upload dos Arquivos
1. Acesse o **hPanel da Hostinger** (https://hpanel.hostinger.com).
2. Vá em **Sites ➔ Gerenciar ➔ Gerenciador de Arquivos** (ou acesse via FTP).
3. Abra a pasta `public_html/`.
4. Faça o upload do arquivo `grid402_hostinger_deploy.zip`.
5. Clique com o botão direito no arquivo zip e selecione **Extrair** (direto na pasta `public_html`).
6. Após extrair, você pode excluir o arquivo `.zip`.

### Passo 2.2: Criar o Arquivo `.env` Seguro
1. No Gerenciador de Arquivos, navegue até a pasta **um nível acima de `public_html/`** (a pasta raiz do seu usuário, ex.: `/home/u123456789/`).
2. Crie um novo arquivo com o nome exato `.env`.
3. Cole as seguintes configurações preenchendo sua carteira e chave:

```ini
GRID402_WALLET_ADDRESS=0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90
GRID402_CRON_SECRET=crie_um_token_secreto_longo_aqui_123456
GRID402_BASE_RPC_URL=https://mainnet.base.org
GRID402_USDC_CONTRACT=0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913
GRID402_USDC_REQUIRED_RAW=5000
GRID402_PRICE_DISPLAY=0.0050
GRID402_TIMEOUT_MS=2800
GRID402_CONNECT_TIMEOUT_MS=1500
GRID402_FACILITATOR_MODE=settle
GRID402_TELEGRAM_BOT_TOKEN=seu_token_do_botfather
GRID402_TELEGRAM_CHAT_ID=seu_chat_id_telegram
```
*(Nota: O `config.php` detecta automaticamente este arquivo fora da raiz pública, impedindo que visitantes ou robôs tenham acesso aos seus segredos)*.

---

### Passo 2.3: Configurar a Tarefa Cron (Coleta Autônoma e Índice de Sanções)
1. No hPanel, vá em **Avançado ➔ Tarefas Cron** (Cron Jobs).
2. Selecione o tipo de cron: **Comum (Custom)**.
3. Configure o coletor de telemetria a cada 2 minutos (`*/2 * * * *`):
```bash
/usr/bin/php /home/u637629962/domains/grid402.online/public_html/collector.php >/dev/null 2>&1
```
4. Configure o sincronizador diário de sanções (OFAC / ONU / UE / UK FCDO), por exemplo `15 3 * * *`:
```bash
/usr/bin/php /home/u637629962/domains/grid402.online/public_html/sync_sanctions.php >/dev/null 2>&1
```
5. Configure o **Backup Automático Zero-DB** (diário `30 6 * * *` UTC = 03:30 BRT):
```bash
/usr/bin/php /home/u637629962/domains/grid402.online/public_html/cron/backup_storage.php >/dev/null 2>&1
```
6. Configure o **Fechamento Diário de Tendências** (diário `55 2 * * *` UTC = 23:55 BRT):
```bash
/usr/bin/php /home/u637629962/domains/grid402.online/public_html/cron/daily_trend_report.php >/dev/null 2>&1
```
*(Substitua `u637629962` pelo nome de usuário da sua conta Hostinger, visível no topo do Gerenciador de Arquivos)*.
7. Clique em **Salvar**.

### Passo 2.4: Backup Criptografado (AES-256-GCM) e Off-site Gratuito (Telegram + GitHub Privado)
1. Gere uma chave exclusiva de 32 bytes (64 caracteres hex):
   ```bash
   php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
   ```
2. Preencha `GRID402_BACKUP_ENCRYPTION_KEY` no `.env` fora de `public_html`. **Guarde uma cópia dessa chave em um cofre de senhas fora da Hostinger** (sem ela os arquivos `.g402bak` são irrecuperáveis).
3. **Off-site 1 — Telegram (Custo zero):** já reutiliza `GRID402_TELEGRAM_BOT_TOKEN` e `GRID402_TELEGRAM_CHAT_ID` (ou configure `GRID402_BACKUP_TELEGRAM_CHAT_ID` para um canal privado separado). O cron envia o `.g402bak` criptografado via `sendDocument` automaticamente.
4. **Off-site 2 — Repositório privado GitHub (`oliveiratc/grid402-backups`, Custo zero):**
   - No GitHub (`Settings → Developer settings → Personal access tokens → Fine-grained tokens`), gere um token restrito **apenas ao repositório `oliveiratc/grid402-backups`** com permissão **`Contents: Read and write`**.
   - Preencha `GRID402_BACKUP_GITHUB_REPO=oliveiratc/grid402-backups` e `GRID402_BACKUP_GITHUB_TOKEN` no `.env`. O cron aplicará automaticamente a retenção GFS (7 diários + 4 semanais).
5. *(Opcional futuro — Google Cloud Storage)*: caso venha a ativar billing no GCP, basta preencher `GRID402_BACKUP_GCS_BUCKET`, `GRID402_BACKUP_GCS_SA_FILE` (ou email/chave) no `.env`.
6. Para validar integridade ou restaurar via CLI:
   ```bash
   php scripts/restore_backup.php --file=/caminho/do/grid402_daily_YYYYMMDD_HHMMSS.g402bak --dry-run
   php scripts/restore_backup.php --file=/caminho/do/grid402_daily_YYYYMMDD_HHMMSS.g402bak --force
   ```

---

## 🔍 3. Verificação de Funcionamento

Após o deploy e a primeira execução do cron (em até 2 minutos):

### A. Teste de Navegador
Acesse no navegador:
👉 `https://grid402.online`
*Você deverá ver a Landing Page dark-mode com status ao vivo dos serviços e latências.*

### B. Teste do Manifesto de IA
Acesse:
👉 `https://grid402.online/llms.txt`

### C. Teste do Desafio x402 via cURL
No terminal da sua máquina:
```bash
curl -i -H "Accept: application/json" https://grid402.online/telemetry
```
*Deve retornar `HTTP/1.1 402 Payment Required` com o endereço da sua carteira e o valor de 0.0050 USDC.*

### D. Teste do Resumo Gratuito
```bash
curl -H "Accept: application/json" https://grid402.online/status?format=json
```
*Deve retornar HTTP 200 em menos de 30ms com as métricas consolidadas dos serviços brasileiros.*

