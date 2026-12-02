# Procedimento Operacional de Atendimento a Direitos dos Titulares — DSAR (Grid402)

> **Aviso Legal Obrigatório:** Procedimento interno de governança operacional. Recomenda-se validação periódica por advogado(a) e DPO quanto a prazos e exceções legais de retenção.

**Base normativa:** LGPD Art. 18 (prazo máximo de **15 dias** para declaração completa) · GDPR Arts. 12 e 15–22 (prazo máximo de **1 mês / 30 dias**).  
**Canal oficial:** `GRID402_DPO_EMAIL` (configurado no `.env` e exibido em `/privacy`, `/cookies`, `/dpa`, `/trust` e rodapés de checkout).

---

## 1. Fluxo de Atendimento (Passo a Passo)
1. **Recebimento e Registro:** Protocolar o pedido recebido em `GRID402_DPO_EMAIL` anotando data/hora UTC, canal, tipo de pedido (acesso, confirmação, correção, eliminação, revogação de consentimento, opt-out de domínio ou oposição outbound) e prazo limite (`D+15` LGPD / `D+30` GDPR).
2. **Verificação de Identidade Proporcional:**
   - Para `/growth`: confirmar propriedade pelo próprio e-mail cadastrado ou `builder_id`.
   - Para assinaturas/pedidos Mercado Pago: validar `subscription_id` / `order_id` + correspondência do `SHA-256(email)` armazenado em `payer_email_hash`.
   - Para opt-out de domínio em `/api/v1/extract`: validar domínio oficial via registro TXT DNS ou e-mail institucional do domínio (`admin@`, `postmaster@`, `legal@`).
3. **Execução Técnica conforme Categoria:**
   - **Eliminação / Revogação no `/growth`:** Executar o script CLI oficial:
     ```bash
     php scripts/dsar_erase_growth.php --identifier=titular@empresa.com
     ```
     (Chama `grid402_growth_delete_builder_pii()`, anonimizando `name`, `email`, `url`, `actor_id` e `wallet_last4` em `growth.json`).
   - **Cancelamento de Assinatura BRL:** Orientar autoatendimento em `/pass` ou `/payment-dashboard` informando `subscription_id` + `pass_token` ou `email`, ou acionar `grid402_mp_sub_cancel()`.
   - **Opt-out de Domínio (`/extract`):** Adicionar o domínio à variável `GRID402_EXTRACT_BLOCKED_DOMAINS` no `.env` ou em `extract_optout_domains.json` no storage privado (retorna `HTTP 403 DomainOptOut` antes de qualquer requisição).
   - **Logs Operacionais (`requests.jsonl`):** Logs contêm apenas IP truncado/HMAC sem PII nominal e são expurgados automaticamente após **180 dias** (`Marco Civil Art. 15` obriga guarda sob sigilo por 6 meses — informar o titular caso a retenção legal aplicável ainda esteja em curso para registros de conexão).
   - **Backups:** Backups enviados a Telegram/GitHub não contêm arquivos PII (`pii_segregated: true`); snapshots locais e GCS seguem ciclo de rotação GFS (7 diários + 4 semanais).
4. **Resposta Formal ao Titular:** Confirmar a conclusão das providências, explicando de forma clara os dados anonimizados/excluídos e eventuais obrigações legais de guarda (ex.: registros fiscais ou Marco Civil Art. 15).
