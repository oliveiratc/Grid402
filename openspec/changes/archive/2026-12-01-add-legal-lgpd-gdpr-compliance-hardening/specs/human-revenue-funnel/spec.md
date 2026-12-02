# Spec Delta

## MODIFIED Requirements

### Requirement: Pacotes Operacionais de Distribuição Paga e Prospecção B2B (`docs/revenue/`)
O repositório MUST conter a documentação pronta para execução comercial da Onda 2 em `docs/revenue/`, cobrindo `rapidapi-pack.md`, `n8n-creator-submission.md`, `b2b-outbound-playbook.md` e `directory-checklist.md`, garantindo em `b2b-outbound-playbook.md` conformidade com LGPD (LIA, opt-out obrigatório e vedação de coleta abusiva) e ePrivacy / WhatsApp não solicitado.

#### Scenario: Disponibilidade dos pacotes comerciais em docs/revenue/
- **GIVEN** o operador iniciando a Onda 2 de tração comercial
- **WHEN** verifica o diretório `docs/revenue/`
- **THEN** os 4 arquivos (`rapidapi-pack.md`, `n8n-creator-submission.md`, `b2b-outbound-playbook.md` e `directory-checklist.md`) existem e contêm instruções completas, preços coerentes (`R$ 12 / R$ 29 / R$ 115` e `0.0050–0.0500 USDC`) e scripts prontos para uso
- **AND** `b2b-outbound-playbook.md` SHALL conter seção explícita de conformidade LGPD/ePrivacy exigindo base legal de Legítimo Interesse (LIA), identificação do remetente, instrução funcional de opt-out e proibição de scraping abusivo ou spam via WhatsApp/e-mail em massa.

### Requirement: Geração Binária de PDF 1.4 do Dossiê KYB Autenticada por `_oracle_proof` (`POST /api/v1/dossier/pdf`)
O gateway MUST expor `POST /api/v1/dossier/pdf` sobre gerador **PDF 1.4 nativo em PHP puro** (`public_html/services/dossier_pdf.php`, sem dependências externas), validando `_oracle_proof` com `grid402_verify_oracle_proof()` antes de devolver download `%PDF-1.4` com QR Code vetorial, imprimindo exatamente as bases auditadas reais (`CGU CEIS e CNEP`, sem Acordos de Leniência), o rótulo determinístico e a identificação legal do operador via `.env`.

#### Scenario: Download de PDF válido para Dossiê autenticado por _oracle_proof sem gravar em disco
- **GIVEN** um payload de Dossiê 360º KYB assinado por `grid402_sign_data()` com `_oracle_proof` íntegro
- **WHEN** é enviado via `POST /api/v1/dossier/pdf`
- **THEN** o servidor retorna HTTP `200` com `Content-Type: application/pdf`, `Content-Disposition: attachment` e corpo iniciando com `%PDF-1.4` e terminando com `%%EOF`
- **AND** o PDF inclui cabeçalho Grid402, Classificação Determinística de Regras, score, blocos completos, QR Code vetorial, identificação legal parametrizada e indicação fidedigna `CGU CEIS e CNEP` (sem citar `Acordos de Leniencia`), sem gravar arquivo temporário de dossiê em `private_data/`.

#### Scenario: Rejeição de payload adulterado ou sem assinatura válida do oráculo
- **GIVEN** um payload enviado para `POST /api/v1/dossier/pdf` sem `_oracle_proof` ou com `verdict.score` ou `cnpj` adulterados
- **WHEN** o servidor valida a prova criptográfica
- **THEN** SHALL recusar com HTTP `403` (`InvalidOracleProof`) e SHALL NOT retornar arquivo `application/pdf`.

#### Scenario: Geração de PDF para amostra ilustrativa recebe marcação obrigatória de amostra
- **GIVEN** a requisição `POST /api/v1/dossier/pdf` com o CNPJ de demonstração oficial e indicador de amostra ilustrativa
- **WHEN** o servidor gera o PDF
- **THEN** retorna HTTP `200` com `%PDF-1.4` válido exibindo a marcação `AMOSTRA ILUSTRATIVA` no documento.

### Requirement: Higiene de Conversão no /pass, Navegação, Sitemap e Eventos Umami
A página `/pass` SHALL exibir seletor de recarga (`?topup=`), seção de **Assinatura Mensal BRL**, banner Pix sem instrução de e-mail obrigatório, aceite clickwrap e link atualizado para `"31 APIs"`. As rotas `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`, `/cookies` e `/dpa` MUST constar em `.htaccess`, `router.php`, `tests/router.php` e `sitemap.xml`, e os eventos `umami.track` SHALL NOT enviar `cnpj` ou `order_id`.

#### Scenario: /pass exibe copy atualizada, seletor de recarga e assinaturas mensais
- **GIVEN** um visitante acessando `GET /pass` ou `GET /dossie-kyb`
- **WHEN** o HTML SSR e scripts inline são renderizados
- **THEN** `/pass` contém referência atualizada para `31 APIs`, não instrui preenchimento obrigatório de e-mail no banner Pix, exibe opções de recarga no token existente e cards de assinatura mensal (`R$ 29/mês` e `R$ 99/mês`)
- **AND** nenhum evento `umami.track` em `pass.php` ou `dossie_kyb.php` SHALL enviar `cnpj` ou `order_id` para o Umami Cloud.

#### Scenario: Sitemap e roteadores cobrem todas as novas páginas e ferramentas
- **GIVEN** `public_html/sitemap.xml`, `public_html/.htaccess`, `public_html/router.php` e `tests/router.php`
- **WHEN** inspecionados ou requisitados
- **THEN** listam e roteiam `/lote-cnpj`, `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`, `/cookies` e `/dpa` com HTTP 200
- **AND** `public_html/includes/nav.php` inclui link acessível para `/lote-cnpj` e os rodapés legais exibem links para `/terms`, `/privacy`, `/cookies`, `/dpa` e `/trust`.
