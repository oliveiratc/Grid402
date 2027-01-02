# vibe-coding-landing Specification

## Purpose

Fornece uma landing page transacional SSR em português (`/apis-para-lovable`) otimizada para SEO e AEO, permitindo que builders de Lovable, Cursor, Bolt, v0 e n8n integrem APIs públicas brasileiras verificáveis em minutos.

## Requirements

### Requirement: Página Dedicada `/apis-para-lovable` em Estrutura SEO/AEO
O sistema SHALL servir `GET /apis-para-lovable` com HTTP 200, `<html lang="pt-BR">`, único `<h1>`, blockquote de definição AEO (25–40 palavras) logo após o `<h1>`, snippets prontos para Lovable, Cursor, Bolt, v0 e n8n, instrução MCP em 1 clique, comparativo honesto, FAQ (>= 6 itens, < 50 palavras cada) e JSON-LD.

#### Scenario: Renderização SSR e metadados SEO/AEO válidos
- **WHEN** um visitante ou crawler acessa `GET /apis-para-lovable`
- **THEN** o servidor SHALL retornar HTTP 200 com `<title>`, `<meta name="description">`, `rel="canonical"` absoluto, único `<h1>`, blockquote de extração AEO e JSON-LD (`SoftwareApplication` e `FAQPage`) válidos

#### Scenario: Cobertura dos 5 ecossistemas de vibe coding e CTA Pix com bônus
- **WHEN** o HTML de `GET /apis-para-lovable` é inspecionado
- **THEN** a página SHALL conter instruções e snippets copiáveis para **Lovable**, **Cursor**, **Bolt**, **v0** e **n8n**, comando MCP `npx -y grid402-mcp`, tabela honesta apontando ao menos um caso onde outra abordagem é mais adequada e CTA para `/pass` com oferta de bônus de 50% na 1ª recarga

#### Scenario: FAQ respeita extração concisa para mecanismos de resposta
- **WHEN** os itens de FAQ de `/apis-para-lovable` são avaliados
- **THEN** SHALL existir ao menos 6 perguntas e respostas autossuficientes com menos de 50 palavras por resposta, sem uso de adjetivos proibidos ou urgência falsa
