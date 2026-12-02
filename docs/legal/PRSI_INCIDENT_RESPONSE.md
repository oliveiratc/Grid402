# PRSI — Plano de Resposta a Incidentes de Segurança e Vazamento de Dados (Grid402)

> **Aviso Legal Obrigatório:** Documento operacional de resposta a incidentes. Prazos regulatórios (ANPD e autoridades da UE) e comunicados públicos **devem ser revisados e conduzidos em conjunto com assessoria jurídica especializada e DPO**.

**Referência normativa:** LGPD Art. 48 · Resolução CD/ANPD nº 15/2024 (prazo de **3 dias úteis**) · GDPR Art. 33 (prazo de **72 horas**) · DPA B2B Grid402 (notificação ao Controlador em até **48 horas**).

---

## 1. Papéis e Acionamento
- **Coordenador Técnico de Incidente:** Responsável operacional de infraestrutura/código.
- **Encarregado de Dados (DPO):** `GRID402_DPO_NAME` (`GRID402_DPO_EMAIL`).
- **Canal de Reporte Externo / Segurança:** `GRID402_SUPPORT_EMAIL` e `/.well-known/security.txt`.

## 2. Classificação de Severidade
- **P0 (Crítico):** Comprometimento de chave privada/`.env`, acesso não autorizado ao storage privado (`private_data/`), adulteração de pacotes `.g402bak` ou exposição de dados pessoais (ex.: `growth.json`, e-mails ou hashes vinculáveis).
- **P1 (Alto):** Falha de controle de acesso, regressão SSRF, vazamento de tokens `pass_g402_...` em logs/URLs públicos ou indisponibilidade prolongada.
- **P2 (Médio/Baixo):** Erro isolado sem exposição de dados ou tentativa bloqueada de abuso.

## 3. Protocolo em 5 Fases (Playbook de Ação)
1. **Detecção e Triagem (0–2h):** Validar alerta de integridade/backup (`backup_status.json`), logs `requests.jsonl` (`X-Request-Id`) e auditoria de alterações no servidor. Preservar evidências antes de sobrescrever registros.
2. **Contenção Imediata (2–6h):**
   - Rotacionar imediatamente segredos potencialmente expostos (`GRID402_ORACLE_PRIVATE_KEY`, `GRID402_ADMIN_KEY`, `GRID402_BACKUP_ENCRYPTION_KEY`, `GRID402_MP_ACCESS_TOKEN`, `GRID402_CGU_API_KEY`, `GRID402_CRON_SECRET`);
   - Revogar sessões administrativas e invalidar passes comprometidos, se aplicável;
   - Bloquear origem ofensora ou desabilitar rota afetada via `.htaccess`/configuração.
3. **Avaliação de Risco aos Titulares e Escopo (6–24h):**
   - Determinar quais arquivos foram acessados (lembrando que `mp_orders.json`/`mp_subscriptions.json` guardam apenas `SHA-256` de e-mail, e backups Telegram/GitHub não contêm arquivos PII);
   - Identificar titulares/clientes B2B afetados e se houve risco relevante ou dano potencial.
4. **Notificação Legal e Contratual:**
   - **Clientes B2B sob DPA (`/dpa`):** Notificar em até **48 horas** após confirmação de impacto em dados processados em seu nome;
   - **Autoridade Supervisora UE (GDPR Art. 33):** Em até **72 horas** quando aplicável a titulares no EEE e houver risco;
   - **ANPD e Titulares (LGPD Art. 48 / Res. ANPD nº 15/2024):** Comunicar no prazo de **3 (três) dias úteis** (ou prazo legal vigente) em caso de risco ou dano relevante, descrevendo natureza dos dados, medidas técnicas adotadas, riscos e orientações aos titulares.
5. **Erradicação, Recuperação e Pós-Incidente:**
   - Restaurar estado validado a partir de snapshot `.g402bak` íntegro (Local/GCS) usando `scripts/restore_backup.php --dry-run` e `--force`;
   - Criar teste automatizado de regressão evitando recorrência e registrar lições aprendidas.
