## ADDED Requirements

### Requirement: Descoberta IA de Guias Editoriais e Páginas Comparativas (`llms.txt` e `robots.txt`)
O servidor MUST expor o hub editorial `/guias`, o guia técnico em inglês `/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp` e as páginas comparativas na documentação `public_html/llms.txt` (redigida integralmente em inglês e estritamente sem o caractere `&`) e liberar explicitamente `Allow: /guias` em `public_html/robots.txt`.

#### Scenario: Presença de `/guias` em `llms.txt` sem ampersand e em `robots.txt`
- **GIVEN** um crawler de LLM ou agente de IA requisitando `GET /llms.txt` e `GET /robots.txt`
- **WHEN** o servidor retorna ambos os arquivos
- **THEN** `/llms.txt` SHALL listar `https://grid402.online/guias` e `https://grid402.online/guias/how-ai-agents-pay-for-apis-with-x402-and-mcp` em inglês, preservando zero ocorrências do caractere `&`
- **AND** `/robots.txt` SHALL incluir `Allow: /guias` mantendo liberados os principais crawlers de busca por IA (`GPTBot`, `OAI-SearchBot`, `ClaudeBot`, `PerplexityBot`).
