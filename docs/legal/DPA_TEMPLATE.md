# Minuta de Acordo de Tratamento de Dados B2B — DPA (Grid402)

> **Aviso Legal Obrigatório:** Esta minuta acompanha a versão pública resumida em `/dpa` (`public_html/includes/legal_pages.php`) e **deve ser revisada e validada por advogado(a) antes de assinatura bilateral com clientes enterprise**.

**Partes:**
- **CONTRATANTE (Controlador):** Cliente pessoa jurídica que utiliza APIs do Grid402 com envio eventual de parâmetros pessoais.
- **CONTRATADA (Operadora nos fluxos transientes):** `GRID402_LEGAL_NAME` (`GRID402_LEGAL_DOC`), com endereço em `GRID402_LEGAL_ADDRESS`, DPO `GRID402_DPO_NAME` (`GRID402_DPO_EMAIL`).

---

## Cláusula 1 — Objeto e Escopo
1. Este DPA integra os Termos de Uso (`/terms`) sempre que o Controlador submeter dados pessoais transitórios às rotas do Grid402, em especial:
   - `POST /api/v1/email-verify` (validação sintática, MX, SPF e DMARC em memória RAM);
   - `POST /api/v1/notarize` (cálculo SHA-256 e assinatura ECDSA secp256k1 em memória RAM);
   - `GET /api/v1/extract` (conversão transiente de URLs públicas para Markdown).
2. Nos endpoints puramente corporativos (`/api/v1/cnpj`, `/compliance`, `/dossier`, `/ofac`, `/lei`), o escopo é restrito a Pessoas Jurídicas e dados abertos, sendo dados pessoais de sócios/CPFs excluídos ou mascarados (`213-5` MEI) conforme `/privacy`.

## Cláusula 2 — Instruções e Sigilo (LGPD Art. 39 / GDPR Art. 28)
1. A Operadora tratará os dados enviados pelo Controlador estritamente para executar a chamada solicitada, **sem retenção em disco** dos payloads de e-mail, texto a notarizar ou conteúdo extraído.
2. O Controlador declara possuir base legal válida (LGPD Art. 7º / GDPR Art. 6º) para consultar os endereços ou URLs submetidos e orienta suas integrações a usar `POST` JSON no `/api/v1/email-verify`.

## Cláusula 3 — Medidas Técnicas e Organizacionais (TOMs)
- TLS/HTTPS obrigatório com HSTS e validação estrita de certificados (`GRID402_SSL_VERIFY=true`);
- Cookies funcionais `HttpOnly; SameSite=Lax`, sem compartilhamento via URL (`?token=`);
- Diretórios e arquivos privados restritos (`0700`/`0600`), backups criptografados na origem em **AES-256-GCM**, segregação **Zero-PII** para canais secundários (Telegram/GitHub) e expurgo de logs operacionais em **180 dias**;
- Proteção SSRF e bloqueio editorial/opt-out de domínios em `/api/v1/extract`.

## Cláusula 4 — Suboperadores e Transferência Internacional
O Controlador autoriza de forma geral os suboperadores listados publicamente em `/privacy` e `/dpa` (Infraestrutura Hostinger, Mercado Pago, redes/facilitadores x402, Umami sem cookies e Google Cloud Storage criptografado). Transferências internacionais aplicam as **Cláusulas-Padrão Contratuais da UE (Decisão 2021/914/UE)** e a **Resolução CD/ANPD nº 19/2024**, no que couber.

## Cláusula 5 — Incidentes e Direitos dos Titulares
1. A Operadora notificará o Controlador sem demora injustificada e em até **48 (quarenta e oito) horas** após confirmar incidente de segurança com impacto relevante sobre dados tratados sob este DPA.
2. Solicitações DSAR endereçadas ao DPO (`GRID402_DPO_EMAIL`) serão cooperativamente atendidas dentro dos prazos legais aplicáveis (15 dias LGPD / 30 dias GDPR).
