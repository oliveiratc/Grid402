# ROPA — Registro das Operações de Tratamento de Dados Pessoais (Grid402)

> **Aviso Legal Obrigatório:** Este documento é uma base operacional elaborada a partir da arquitetura implementada no projeto Grid402 e **exige revisão e aprovação final por advogado(a) habilitado(a) e/ou Encarregado de Dados (DPO)** antes de apresentação à ANPD ou autoridades europeias de proteção de dados.

**Controlador / Operador:** Conforme variáveis `.env` (`GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC`, `GRID402_LEGAL_ADDRESS`)  
**Encarregado (DPO):** `GRID402_DPO_NAME` — `GRID402_DPO_EMAIL`  
**Base normativa:** LGPD (Lei nº 13.709/2018, Art. 37) · GDPR (Regulamento (UE) 2016/679, Art. 30) · Marco Civil da Internet (Lei nº 12.965/2014, Art. 15).

---

## 1. Inventário de Atividades de Tratamento

| ID | Atividade / Fluxo | Papel do Grid402 | Categorias de Dados | Finalidade | Base Legal (LGPD / GDPR) | Retenção | Armazenamento / Segregação |
|---|---|---|---|---|---|---|---|
| **AT-01** | Consultas Corporativas CNPJ / KYB (`/api/v1/cnpj`, `/compliance`, `/dossier`) | Controlador (dados públicos) / Operador (input cliente) | Dados de PJ (Receita Federal, Simples, CGU CEIS/CNEP). Em **MEI (`213-5`)**: supressão de CPF na razão social e mascaramento para Município/UF. | Enriquecimento cadastral e compliance empresarial B2B. | Dados de PJ fora do escopo PF (LGPD Art. 1º / GDPR Recital 14); Execução de contrato (Art. 7º, V / Art. 6(1)(b)). | Cache técnico temporário sem persistência nominal de CPF/QSA. | Storage privado (`0700`/`0600`). |
| **AT-02** | Sanções Internacionais (`/api/v1/ofac`, `/kyb-audit`) | Controlador | Índice restrito a **Pessoas Jurídicas e endereços cripto** (OFAC SDN, ONU, EU FSFi, UK OFSI). Pessoas naturais são descartadas na ingestão (`sanctions_index.php`). | Triagem de sanções empresariais e compliance AML em criptoativos. | Cumprimento de dever regulatório B2B / Legítimo interesse (LGPD Art. 7º, IX / GDPR Art. 6(1)(f)). | Atualização contínua do índice (`schema_version: 2`). | `sanctions_index/` local sem nomes de PF em `ent_*.json`. |
| **AT-03** | Verificador de E-mail B2B (`/api/v1/email-verify`, `/verificador-email-b2b`) | Operador (transiente) | Endereço de e-mail consultado via `POST` JSON (processado apenas em RAM). | Validação RFC, MX, SPF, DMARC e detecção de domínios descartáveis. | Execução de contrato / Instrução do Controlador B2B (LGPD Art. 7º, V e 39 / GDPR Art. 28). | **Zero retenção em disco** do e-mail consultado. `GET ?email=` depreciado. | Volátil (RAM apenas). |
| **AT-04** | Extração Web (`/api/v1/extract`) e Notarização (`/api/v1/notarize`) | Operador (transiente) | URL pública (respeitando `GRID402_EXTRACT_BLOCKED_DOMAINS`) ou hash SHA-256 calculado em RAM. | Conversão para Markdown e atestação criptográfica ECDSA. | Execução de contrato (Art. 7º, V / Art. 6(1)(b)). | **Zero retenção** de payload ou Markdown em disco. | Volátil (RAM apenas). |
| **AT-05** | Pagamentos BRL (Pix / Checkout Pro / Assinaturas MP) | Controlador | Token pseudônimo `pass_g402_...`, ID do pedido, **hash SHA-256 do e-mail** (`payer_email_hash`), valor e status. | Emissão de Session Pass, cobrança, estorno CDC Art. 49 e cancelamento alternativo. | Execução de contrato e obrigação fiscal (LGPD Art. 7º, II e V / GDPR Art. 6(1)(b),(c)). | Vigência do passe + prazo legal fiscal/contábil. | `mp_orders.json`, `mp_subscriptions.json` (restritos a Local + GCS; **excluídos** de Telegram/GitHub). |
| **AT-06** | Pagamentos On-Chain HTTP x402 (USDC / Base / Polygon / Arbitrum / Solana) | Controlador | Endereço de carteira pública, `txHash`, assinatura EIP-3009/Permit2 e valor. | Liquidação atômica de chamadas e proteção anti-replay (`used_txs.json`, `used_nonces.json`). | Execução de contrato e prevenção à fraude (LGPD Art. 7º, V e IX / GDPR Art. 6(1)(b),(f)). | Anti-replay 7+ dias / registros contábeis on-chain públicos. | Storage privado (`0700`/`0600`). |
| **AT-07** | Programa Builders & Referrals (`/growth`) | Controlador | Nome, e-mail, URL de projeto, `privacy_consent` e timestamp (builders); últimos 4 dígitos / actor ID (referrals). | Análise, atribuição e bonificação de parceiros integradores. | **Consentimento explícito** (`privacy_consent === true`) — LGPD Art. 7º, I / GDPR Art. 6(1)(a). | Até revogação/solicitação DSAR (`grid402_growth_delete_builder_pii()`). | `growth.json` (restrito a Local + GCS; **excluído** de Telegram/GitHub). |
| **AT-08** | Logs Operacionais de Acesso e Segurança (`logger.php`) | Controlador | Timestamp, método, endpoint, status HTTP, `X-Request-Id`, IP truncado / HMAC-SHA256. GeoIP externo desligado por padrão. | Observabilidade, mitigação de abuso e cumprimento do Marco Civil Art. 15. | Obrigação legal (MCI Art. 15 / LGPD Art. 7º, II) e Segurança (Art. 7º, IX). | **180 dias** com poda e expurgo automatizados (`grid402_purge_expired_logs(180)`). | `requests.jsonl` + `requests_archive_*.jsonl` (`0600`). |

---

## 2. Medidas Técnicas e Organizacionais (TOMs)
- TLS obrigatório em trânsito, HSTS, CSP sem fontes externas (Google Fonts removido) e cabeçalho honesto `X-Data-Protection-Policy`.
- Cookie `g402_pass_token` marcado como `HttpOnly`, `SameSite=Lax`, `Secure` (HTTPS), eliminando exposição de `?token=` em URLs e histórico.
- Backups locais e Google Cloud Storage (GCS) criptografados na origem em **AES-256-GCM** (`.g402bak`); Telegram e GitHub recebem exclusivamente pacote **Zero-PII** (`pii_segregated: true`).
