# RIPD / DPIA — Relatório de Impacto à Proteção de Dados Pessoais (Grid402)

> **Aviso Legal Obrigatório:** Este relatório técnico-jurídico reflete as salvaguardas implementadas no sistema e **deve ser revisado, validado e assinado por advogado(a) especialista em Privacidade/LGPD/GDPR e DPO designado** antes de apresentação formal a autoridades ou clientes enterprise.

**Referência normativa:** LGPD (Lei nº 13.709/2018, Art. 5º, XVII e Art. 38) · GDPR (Regulamento (UE) 2016/679, Art. 35) · EU AI Act (Transparência e não automatização decisória de alto risco).

---

## 1. Escopo e Necessidade da Avaliação
Embora o foco principal do Grid402 seja dados corporativos (Pessoas Jurídicas), protocolos de rede e fontes governamentais abertas, o hub opera fluxos específicos com contato tangencial com dados pessoais ou pseudonimizados que justificam a manutenção preventiva deste RIPD/DPIA:
1. Enriquecimento cadastral de **MEIs** (Natureza Jurídica `213-5`, cujo nome empresarial inclui historicamente o CPF e endereço residencial do microempreendedor);
2. Índice de sanções financeiras internacionais e endereços blockchain;
3. Verificador transiente de e-mails (`/api/v1/email-verify`);
4. Checkout BRL Mercado Pago (`payer_email_hash`), Programa `/growth`, cookies de sessão e telemetria de acesso.

## 2. Análise de Riscos e Controles Mitigadores Implementados

| Risco Identificado | Probabilidade Residual | Severidade | Salvaguarda Técnica Implementada |
|---|---|---|---|
| **Exposição de CPF e endereço residencial de MEI (`213-5`)** em respostas JSON/PDF de CNPJ e Dossiê KYB. | Baixa | Alta | `public_html/services/cnpj.php` identifica `213-5` / `"MEI"`, suprime padrão de 11 dígitos CPF da razão social e mascara `logradouro`, `numero`, `complemento` e `cep` deixando apenas Município e UF (`endereco_mascarado_lgpd: true`). |
| **Falsos positivos nominais ou inclusão indevida de Pessoas Naturais em triagem de Sanções**. | Baixa | Alta | `public_html/services/sanctions_index.php` descarta registros `<INDIVIDUAL>` / `Individual` nos 4 feeds (OFAC, ONU, EU, UK) mantendo carteiras cripto com rótulo anônimo; `grid402_sanctions_lookup_entity()` bloqueia correspondência por substring curta e exige limite de palavra completo. |
| **Vazamento de e-mail ou token em URLs, logs HTTP e histórico de navegador**. | Baixa | Média/Alta | `/api/v1/email-verify` adota `POST` JSON como padrão (com `Deprecation: true` no `GET` legado); `/payment-dashboard` grava cookie `g402_pass_token` (`HttpOnly`) e redireciona com `HTTP 302` removendo `?token=` da URL; eventos Umami removem `{ cnpj }` e `order_id`. |
| **Reidentificação via dados sintéticos em caso de indisponibilidade oficial (CGU / BCB)**. | Eliminada | Alta | Remoção integral de mocks em produção (`compliance.php` retorna `HTTP 503` sem CGU key ou falha upstream; `forex.php`, `indicators.php`, `asn.php`, `crypto.php` e `global_markets.php` não possuem valores sintéticos hardcoded). |
| **Extravasamento de dados pessoais para plataformas de backup secundárias (Telegram / GitHub)**. | Muito Baixa | Alta | `backup_manager.php` segrega `growth.json`, `mp_subscriptions.json`, `mp_orders.json` e `pass_reengagement_queue.json`, enviando somente bundle **Zero-PII** (`pii_segregated: true`, AES-256-GCM) para Telegram/GitHub e snapshot completo criptografado apenas para Local/GCS. |
| **Retenção indefinida de logs operacionais e chamadas de terceiros sem consentimento**. | Baixa | Média | `logger.php` rotaciona com data e executa `grid402_purge_expired_logs(180)`; Google Fonts removido 100%; GeoIP externo exige opt-in explícito; `/growth` exige `privacy_consent === true` com comando CLI DSAR (`scripts/dsar_erase_growth.php`). |
| **Uso do score do Dossiê como decisão automatizada única (LGPD Art. 20 / GDPR Art. 22 / EU AI Act)**. | Baixa | Média | Renomeação para **"Classificação Determinística de Regras (Pronta para IA)"**, avisos explícitos de natureza meramente informativa sem decisão autônoma vinculante ou concessão de crédito. |

## 3. Conclusão de Proporcionalidade
Os controles implementados por design (**Privacy by Design & Default**) reduzem os riscos residuais a patamar aceitável frente às finalidades declaradas, dispensando armazenamento permanente de documentos civis ou perfis comportamentais de pessoas físicas.
