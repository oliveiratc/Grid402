# Delta Spec: admin-dashboard

## ADDED Requirements

### Requirement: Exposição sanitizada do status de backup em /admin?api=stats
O endpoint autenticado `GET /admin?api=stats` (`public_html/admin.php`) SHALL incluir o bloco `backup` derivado de `backup_status.json` e da checagem de frescor (`> 28h`), omitindo caminhos absolutos sensíveis de sistema, chaves de criptografia e credenciais GCS.

#### Scenario: Resposta JSON inclui resumo de saúde do backup sem segredos
- **WHEN** um administrador autenticado consulta `GET /admin?api=stats`
- **THEN** o JSON retornado contém a chave `backup` com `status` (`ok`, `degraded`, `stale`, `failed` ou `never`), `last_run_at`, `last_success_at`, `age_hours`, `is_stale`, `artifact_name`, `size_bytes`, `files_count`, `local_ok`, `telegram_ok`, `telegram_configured`, `github_ok`, `github_configured`, `gcs_ok`, `gcs_configured` e `error` sanitizado
- **AND** nenhuma chave (`GRID402_BACKUP_ENCRYPTION_KEY`), token (Telegram/GitHub), credencial de Service Account ou caminho absoluto interno do servidor é exposto na resposta

---

### Requirement: Card de saúde do último backup no Cockpit /admin
A interface do cockpit (`public_html/includes/admin_cockpit_view.php`) SHALL exibir um card dedicado de **Saúde do Backup** refletindo o estado atual do backup local e off-site (GCS).

#### Scenario: Card exibe status visual para estado saudável, degradado, atrasado ou falha
- **WHEN** o operador acessa o cockpit `/admin`
- **THEN** o card exibe badge de status colorido (`OK` em verde, `DEGRADADO` ou `ATRASADO (>28h)` em âmbar, `FALHA` em vermelho, `AGUARDANDO` se nunca executado)
- **AND** exibe data/hora da última execução bem-sucedida, tamanho formatado do pacote, quantidade de arquivos protegidos e indicadores independentes para **Local**, **Telegram**, **GitHub** e **GCS** (quando configurado)
- **AND** atualiza os valores automaticamente quando o polling de `GET /admin?api=stats` retorna novos dados
