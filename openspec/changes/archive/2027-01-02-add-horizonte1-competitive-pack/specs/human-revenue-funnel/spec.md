# Spec Delta

## ADDED Requirements

### Requirement: Matriz "Preço Aberto vs. Sob Consulta com CNPJ" em `/comparar-kyb-brasil`
A página `/comparar-kyb-brasil` SHALL exibir uma matriz comparativa entre modelo de preço aberto unitário e gateways fechados "sob consulta com CNPJ" (com data de referência e seção honesta de limites), sem citar concorrentes por nome.

#### Scenario: Comparativo atualizado sem menção nominal a concorrente
- **WHEN** um visitante ou crawler acessa `GET /comparar-kyb-brasil`
- **THEN** o HTML retorna HTTP 200 contendo matriz *"Preço Aberto vs. Sob Consulta com CNPJ"*, data de referência, custo unitário real das novas APIs e SHALL NOT conter o termo `"apibrasil"` ou `"api brasil"`

### Requirement: Inclusão de `/apis-para-lovable` no Roteamento e Sitemap
O roteador (`router.php`, `.htaccess`) e o `public_html/sitemap.xml` SHALL expor a rota `/apis-para-lovable` com URL canônica absoluta e links internos a partir das páginas de conversão.

#### Scenario: Rota e sitemap contemplam /apis-para-lovable
- **WHEN** `public_html/sitemap.xml` e `public_html/router.php` são inspecionados
- **THEN** ambos SHALL conter entrada válida para `/apis-para-lovable`

### Requirement: Rodapé Institucional Público Condicional via Variáveis `.env`
Os rodapés públicos (`index.php`, `pass.php`, `comparar.php`, `apis_lovable.php` e `catalog.php`) SHALL exibir `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC` e `GRID402_LEGAL_ADDRESS` via `grid402_legal_identity()` somente quando preenchidos, ocultando essas linhas quando `is_placeholder` for verdadeiro.

#### Scenario: Rodapé público oculta placeholders quando `.env` está vazio
- **GIVEN** `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC` e `GRID402_LEGAL_ADDRESS` não definidas no ambiente
- **WHEN** o HTML público de `/`, `/pass`, `/comparar-kyb-brasil` ou `/apis-para-lovable` é renderizado
- **THEN** o rodapé SHALL manter marca, contato e link `/trust` e SHALL NOT exibir texto literal `"a configurar no .env"`

#### Scenario: Rodapé público exibe identidade legal quando `.env` está preenchido
- **GIVEN** `GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC` e `GRID402_LEGAL_ADDRESS` configuradas no ambiente
- **WHEN** qualquer página pública com o rodapé global é renderizada
- **THEN** o rodapé SHALL exibir os três valores escapados contra XSS
