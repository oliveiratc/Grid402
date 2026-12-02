# LIA — Avaliação de Legítimo Interesse (Legitimate Interest Assessment — Grid402)

> **Aviso Legal Obrigatório:** Este documento serve como minuta técnica de fundamentação (Teste de Balanceamento) e **deve ser validado por advogado(a) habilitado(a) antes da execução de campanhas comerciais ou novas finalidades baseadas em legítimo interesse**.

**Fundamento legal:** LGPD (Lei nº 13.709/2018, Art. 7º, IX e Art. 10) · GDPR (Regulamento (UE) 2016/679, Art. 6(1)(f)) · Diretiva ePrivacy (2002/58/CE, Art. 13).

---

## 1. Atividade Avaliada A: Segurança Cibernética, Anti-Replay e Prevenção a Fraudes (API & Gateway)
1. **Propósito (Legitimidade):** Prevenir ataques de repetição (`replay attack`) de comprovantes `X-Payment` on-chain, mitigar abuso de cota gratuita (Sandbox) e bloquear SSRF em `/api/v1/extract`.
2. **Necessidade:** Não há alternativa menos intrusiva capaz de impedir gasto duplo ou SSRF do que armazenar temporariamente `txHash`/nonce público já transmitido em blockchain e hash `HMAC-SHA256` do IP com janela expirável.
3. **Balanceamento e Salvaguardas:**
   - IPs em logs são irreversivelmente truncados / pseudonimizados;
   - Lookups externos de GeoIP permanecem **desabilitados por padrão**;
   - Expurgo automático após **180 dias** (`GRID402_LOG_RETENTION_DAYS=180`).
   - **Parecer LIA-A:** Legítimo interesse **favorável** e proporcional.

---

## 2. Atividade Avaliada B: Prospecção B2B Direta (Outbound — `docs/revenue/b2b-outbound-playbook.md`)
1. **Propósito (Legitimidade):** Divulgar utilitários corporativos B2B (KYB, CNPJ, APIs M2M) a tomadores de decisão empresariais (contabilidade, automação, compliance).
2. **Limitações Estritas e Necessidade (GDPR / ePrivacy / LGPD Art. 10):**
   - Aplicável **exclusivamente a contatos corporativos/profissionais** no contexto estrito da função empresarial (B2B), nunca a consumidores finais (B2C) sem opt-in;
   - **Proibido** o uso de listas compradas ilegalmente, scraping em massa de redes sociais/WhatsApp ou automação de disparo não solicitado em mensageiros privados (WhatsApp);
   - Na União Europeia/EEE, observar regras nacionais de opt-in vs. *soft opt-in* sob a Diretiva ePrivacy antes de envio de cold e-mail a endereços nominais individuais.
3. **Balanceamento e Salvaguardas Obrigatórias:**
   - Transparência imediata identificando o controlador (`GRID402_LEGAL_NAME`), origem pública/profissional do contato e link de **Privacidade** (`/privacy`);
   - Mecanismo de **opt-out gratuito e imediato** em 1 clique em todas as mensagens (cabeçalho SMTP `List-Unsubscribe` + link visível ou resposta `"STOP"` / `"Descadastrar"`);
   - Registro imediato do opt-out em lista de supressão permanente (blocklist de contato) sem novas abordagens.
   - **Parecer LIA-B:** Condicionalmente favorável **somente para B2B estrito fora de jurisdições que exijam opt-in prévio absoluto** e desde que 100% acompanhado de opt-out imediato e lista de supressão.
