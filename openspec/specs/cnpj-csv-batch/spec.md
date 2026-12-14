# cnpj-csv-batch Specification

## Purpose
Disponibilizar interface self-service `/lote-cnpj` 100% SSR em PT-BR para validação, prévia gratuita, enriquecimento cadastral/KYB em lote de até 500 CNPJs via navegador (Zero-PII), checkout Pix inline dimensionado e exportação segura em CSV UTF-8 BOM, resumo imprimível e PDF individual.

## Requirements

### Requirement: Interface Self-Service de Lote CSV de CNPJs (/lote-cnpj)
O sistema SHALL disponibilizar `GET /lote-cnpj` (`public_html/lote_cnpj.php`) 100% SSR em PT-BR com upload `.csv`/`.txt` ou colagem de lista, extração, validação matemática e deduplicação local de CNPJs no navegador (sem gravar o CSV no servidor), teto de **500 CNPJs válidos** e seleção entre **Modo Cadastral (`/api/v1/cnpj`, 2 cr/CNPJ)** e **Modo Dossiê 360º KYB (`/api/v1/dossier`, 10 cr/CNPJ)**.

#### Scenario: Renderização SSR acessível de /lote-cnpj em português
- **GIVEN** um visitante acessando `GET /lote-cnpj`
- **WHEN** o servidor processa a requisição
- **THEN** retorna HTTP 200 com `<html lang="pt-BR">`, um único `<h1>`, `meta description` exclusiva, JSON-LD, formulário acessível com `<label>` para upload de arquivo e caixa de texto, seletor de modo (`cnpj` = 2 cr e `dossier` = 10 cr) e nenhuma gravação de arquivo de lote em `private_data/`

#### Scenario: Validação local rejeita lista vazia ou acima de 500 CNPJs válidos
- **GIVEN** o usuário interagindo com a página `/lote-cnpj`
- **WHEN** envia texto sem nenhum CNPJ válido ou um arquivo com mais de 500 CNPJs válidos únicos
- **THEN** a interface informa a quantidade de válidos, duplicados removidos e inválidos descartados
- **AND** bloqueia o início do processamento quando houver `0` CNPJs válidos ou quando exceder o limite de `500` CNPJs válidos por envio

#### Scenario: Alternância de modo recalcula créditos necessários
- **GIVEN** uma lista validada com 25 CNPJs únicos em `/lote-cnpj`
- **WHEN** o usuário alterna entre Modo Cadastral (`2 cr/CNPJ`) e Modo Dossiê 360º KYB (`10 cr/CNPJ`)
- **THEN** a estimativa exibida atualiza imediatamente de `50 créditos` para `250 créditos` (e vice-versa)

---

### Requirement: Prévia Gratuita, Saldo e Pix Inline no /lote-cnpj
Antes de consumir créditos, `/lote-cnpj` SHALL exibir prévia gratuita real dos até **3 primeiros CNPJs válidos** via `POST /api/v1/tools/cnpj-preview`, consultar o saldo em `GET /api/v1/pass/balance` e, quando faltar saldo, sugerir o menor pacote Pix suficiente (`micro`, `starter`, `pro` ou `fleet`) com checkout **Pix inline** (emissão nova ou `topup_token`).

#### Scenario: Prévia gratuita dos 3 primeiros CNPJs sem consumir créditos
- **GIVEN** um visitante sem Session Pass ou com Session Pass ativo carregando 10 CNPJs válidos em `/lote-cnpj`
- **WHEN** aciona a geração de prévia gratuita
- **THEN** a página consulta até os 3 primeiros CNPJs sem enviar credenciais de pagamento, recebendo apenas CNPJ, razão social e situação cadastral quando disponíveis
- **AND** exibe os dados prévios sem debitar créditos e permite tentar novamente quando uma fonte estiver indisponível
- **AND** o servidor limita a 3 CNPJs distintos por IP por dia UTC, com até 3 tentativas por CNPJ e um teto global de 3.000 tentativas diárias

#### Scenario: Saldo insuficiente sugere pacote mínimo e abre Pix inline
- **GIVEN** um lote exigindo `250 créditos` e um visitante sem pass (ou com pass contendo `40 créditos`)
- **WHEN** a tela calcula o saldo necessário
- **THEN** destaca o déficit de créditos e pré-seleciona o menor pacote Mercado Pago suficiente (ex.: `starter` 400 cr para déficit <= 400)
- **AND** gera QR Code Pix inline via `POST /api/v1/pass/mp-pix` (enviando `topup_token` caso exista pass ativo) liberando o lote automaticamente após confirmação em `/api/v1/pass/mp-status`

#### Scenario: Saldo suficiente libera execução imediata
- **GIVEN** um usuário com `pass_g402_...` cujo saldo em `GET /api/v1/pass/balance` cobre o custo total do lote
- **WHEN** a lista é validada
- **THEN** o botão **"Iniciar Enriquecimento"** fica habilitado sem exigir nova compra

---

### Requirement: Processamento Progressivo Resiliente e Exportação Segura no /lote-cnpj
O cliente `/lote-cnpj` SHALL processar consultas no navegador com concorrência máxima de 2–3 requisições, `Idempotency-Key` determinístico, barra de progresso, **Pausar/Retomar** e **Reprocessar falhas** (sem cobrar HTTP != 200), oferecendo download **CSV UTF-8 BOM** anti-CSV-injection, resumo `@media print` A4 e botão de **PDF individual** por linha.

#### Scenario: Processamento progressivo envia Idempotency-Key e permite reprocessar falhas
- **GIVEN** um lote em execução com 10 CNPJs em `/lote-cnpj`
- **WHEN** 9 consultas retornam HTTP 200 e 1 retorna HTTP 503
- **THEN** a barra de progresso contabiliza `9 sucessos` e `1 falha`, exibe os resultados obtidos em tabela
- **AND** cada requisição envia `Idempotency-Key` determinístico para evitar cobrança dupla em retentativas
- **AND** o usuário pode acionar **"Reprocessar falhas"** para tentar novamente apenas o CNPJ que falhou
- **AND** a interface soma os débitos confirmados pelo gateway por CNPJ e consulta o saldo novamente depois que as requisições terminam, inclusive ao pausar
- **AND** o mesmo passe e a mesma chave de lote preservam a idempotência financeira por 24 horas, enquanto a resposta assinada continua disponível para replay pelo TTL padrão da API

#### Scenario: Exportação CSV aplica UTF-8 BOM e neutraliza fórmulas OWASP
- **GIVEN** resultados de lote contendo razão social iniciando com `=`, `+`, `-` ou `@`
- **WHEN** o usuário baixa o arquivo CSV enriquecido em `/lote-cnpj`
- **THEN** o arquivo inicia com BOM UTF-8 (`\xEF\xBB\xBF`)
- **AND** células cujo conteúdo inicia com `=`, `+`, `-`, `@`, `\t` ou `\r` recebem prefixo `'` para neutralizar execução de fórmulas no Excel

#### Scenario: Ação por linha gera PDF individual ou abre dossiê
- **GIVEN** uma linha concluída com sucesso na tabela de resultados de `/lote-cnpj`
- **WHEN** o usuário aciona o botão de PDF individual daquela linha
- **THEN** no modo Dossiê 360º KYB o navegador envia o payload assinado (`_oracle_proof`) para `POST /api/v1/dossier/pdf` para download binário `.pdf` (ou abre `/dossie-kyb?cnpj=...` no modo cadastral)
