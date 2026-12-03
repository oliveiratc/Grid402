# PRD: Blindagem de Resiliência CGU (CEIS/CNEP) e CNPJ (BrasilAPI)

**Status:** Aprovado
**Data:** 2026-12-02
**Autor:** Thiago + Agente

## 1. Contexto e problema
Os endpoints brasileiros de maior ticket do Grid402 (`dossier` 10 cr, `compliance` 6 cr, `kyb-audit` 5 cr, `sanctions` 2 cr e `cnpj` 2 cr) dependem hoje de duas integrações públicas gratuitas sem SLA que apresentam gargalos severos sob uso real ou em lote (`/lote-cnpj`, n8n, MCP):

1. **CGU — Portal da Transparência (`public_html/services/compliance.php`):** cada consulta sem cache válido (TTL de 6h) dispara 2 chamadas HTTP síncronas e sequenciais (`/ceis` e `/cnep`, até 8s total) usando 1 única `GRID402_CGU_API_KEY` gratuita (limite ~90 req/min em horário comercial, ou ~45 CNPJs/min). Quando o cache de 6h vence e a API da CGU oscila ou retorna `429`/`503`, o código descarta o cache anterior em disco e devolve `HTTP 503` (estornando os créditos e interrompendo fluxos B2B).
2. **CNPJ — BrasilAPI + MinhaReceita (`public_html/services/cnpj.php`):** possui apenas 2 upstreams (`brasilapi.com.br` e `minhareceita.org`). Se o cache de 7 dias expirou e ambos oscilam, o código ignora o cache válido já salvo em disco e retorna `HTTP 502 UpstreamError`.

Por outro lado, validamos ao vivo que o Portal da Transparência disponibiliza diariamente os arquivos completos de **Dados Abertos em ZIP/CSV** (`/download-de-dados/ceis/YYYYMMDD` ~3,47 MB e `/download-de-dados/cnep/YYYYMMDD` ~207 KB) com `HTTP 200`, sem CAPTCHA e sem rate limit.

## 2. Objetivos
- Eliminar o limite de ~45 CNPJs/min e reduzir a latência média de consultas CGU (CEIS/CNEP) de ~2.000ms para **<5ms** por meio de um **índice local diário Zero-PII**, integrado ao `sync_sanctions.php` já agendado no Cron da Hostinger.
- Reduzir em ~50% a latência do fallback online da CGU executando `/ceis` e `/cnep` em paralelo via `curl_multi`.
- Eliminar quedas desnecessárias de receita implementando **`stale-if-error` transparente** (até **72h** na CGU e **30 dias** no CNPJ), mantendo **fail-closed** (`503`/`502` sem cobrança) para CNPJs nunca vistos ou além da janela máxima.
- Adicionar um **3º upstream gratuito de CNPJ (`publica.cnpj.ws`)** com normalização estrita Zero-QSA/LGPD.

## 3. Não objetivos (fora do escopo)
- Lançamento de novos planos B2B (`business_monthly` R$ 249, planos anuais) e revisão de preços web de `/dossie-kyb` — previstos para o Pilar 2C.
- Processamento assíncrono server-side de CSV em `/lote-cnpj`.
- Armazenamento de dados de Pessoas Físicas (CPFs) presentes nos CSVs da CGU (devem ser descartados na ingestão).

## 4. Público-alvo e personas
- **Cliente B2B / Automação n8n e `/lote-cnpj`:** processa dezenas ou centenas de CNPJs em sequência para onboarding/antifraude e espera alta taxa de sucesso sem estourar `429`/`503` no meio do lote.
- **Agente Autônomo via API/MCP (`dossier` / `compliance` / `kyb-audit` / `cnpj`):** consome dados cadastrais e de sanções com baixa latência e transparência explícita sobre frescor (`source_mode`, `stale`, `data_as_of`).

## 5. Histórias de usuário
- Como **usuário de `/lote-cnpj` ou n8n**, quero consultar dezenas/centenas de CNPJs em sequência sem tomar erro `503`/`429` da CGU no meio do processamento e com latência inferior a 5ms na checagem CEIS/CNEP.
- Como **consumidor de `compliance` / `sanctions` / `dossier`**, quero receber dados de cache recente com sinalização clara (`stale: true`, `data_as_of`) quando a CGU ou BrasilAPI estiverem temporariamente fora do ar, em vez de minha automação quebrar abruptamente.
- Como **operador do Grid402**, quero que a sincronização diária da CGU rode automaticamente dentro do `sync_sanctions.php` já configurado no Cron, descartando 100% de CPFs e sem derrubar OFAC/ONU/UE/UK em caso de falha na CGU.

## 6. Requisitos funcionais
| ID | Requisito | Prioridade (Must/Should/Could) |
|----|-----------|--------------------------------|
| RF01 | **Indexador Local CGU CEIS + CNEP (`public_html/services/cgu_index.php`):** baixar os ZIPs diários oficiais da CGU (`/download-de-dados/ceis/YYYYMMDD` e `/download-de-dados/cnep/YYYYMMDD`, tentando data atual de Brasília e fallback `D-1`), extrair os CSVs (`ZipArchive`), filtrar estritamente registros de Pessoa Jurídica com CNPJ válido de 14 dígitos (**descartando 100% de CPFs — Zero-PII/LGPD**) e gravar atomicamente `cgu_ceis_cnep_index.json` em `GRID402_SANCTIONS_INDEX_DIR`. | Must |
| RF02 | **Integração no `public_html/sync_sanctions.php`:** incorporar a sincronização CGU ao fluxo diário de `sync_sanctions.php` com suporte a `--only=cgu` (CLI) e `?only=cgu` (HTTP autenticado); falha no download/parse da CGU não pode interromper os demais feeds nem apagar um índice CGU anterior válido. | Must |
| RF03 | **Consulta Primária ao Índice Local em `compliance.php`:** quando `cgu_ceis_cnep_index.json` existir e tiver idade `<= 48h` (configurável), resolver CEIS e CNEP localmente em `<5ms` com `source_mode: "local_index"`, `stale: false` e `data_as_of` do snapshot, sem chamar a API online da CGU. | Must |
| RF04 | **Fallback Online Paralelo (`curl_multi`) em `compliance.php`:** quando o índice local estiver ausente ou expirado (`> 48h`), consultar os endpoints `ceis` e `cnep` da API CGU **em paralelo via `curl_multi`**, respeitando o cache de 6h (`source_mode: "live_api"`, `stale: false`). | Must |
| RF05 | **Política `stale-if-error` (72h) e Fail-Closed na CGU (`compliance.php`):** se a API CGU falhar (`429`/`503`/timeout/chave ausente) e existir cache anterior em disco ou índice local com idade `<= 72h`, retornar `HTTP 200` com `stale: true`, `stale_reason: "upstream_unavailable"`, `source_mode: "stale_cache"` e `data_as_of`. Se não existir nem índice nem cache `<= 72h`, manter *fail-closed* `HTTP 503` sem cobrança. | Must |
| RF06 | **3º Fallback Gratuito de CNPJ (`publica.cnpj.ws`) em `cnpj.php`:** ampliar a cadeia em `public_html/services/cnpj.php` para `Cache fresco (7d)` → `BrasilAPI` → `MinhaReceita` → `publica.cnpj.ws`, normalizando a resposta da 3ª fonte para o mesmo schema Zero-QSA/LGPD (inclusive minimização MEI/EI 213-5) e gravando cache válido. | Must |
| RF07 | **Política `stale-if-error` (30d) e Fail-Closed em `cnpj.php`:** se todos os 3 upstreams falharem e existir cache `cnpj_<cnpj>.json` válido em disco com idade `<= 30 dias`, retornar `HTTP 200` com `stale: true`, `stale_reason: "upstream_unavailable"`, `source_mode: "stale_cache"` e `data_as_of`. Caso nunca visto ou `> 30 dias`, manter `HTTP 502` sem cobrança. | Must |
| RF08 | **Configurabilidade em `.env.example`:** documentar `GRID402_CGU_CEIS_URL_TEMPLATE`, `GRID402_CGU_CNEP_URL_TEMPLATE`, `GRID402_CGU_INDEX_MAX_AGE_SECONDS`, `GRID402_CGU_STALE_MAX_AGE_SECONDS` e `GRID402_CNPJ_STALE_MAX_AGE_SECONDS`. | Should |
| RF09 | **Suíte de Testes Offline e CI (`tests/test_cgu_cnpj_resilience.php`):** testar geração e consulta do índice CGU com ZIP/CSV fixture (confirmando 0 CPFs), `curl_multi`, `stale-if-error` CGU (`<=72h` vs `>72h`), normalização de `publica.cnpj.ws` (PJ e MEI), `stale-if-error` CNPJ (`<=30d` vs `>30d`), registrando no `.github/workflows/ci.yml`. | Must |

## 7. Requisitos não funcionais
- **Performance:** lookup no índice local CGU em `< 5ms`; chamadas paralelas `curl_multi` com timeout de 4s; download/parse do sync CGU compatível com o limite de memória PHP da Hostinger (streaming linha a linha via `fgetcsv` sem carregar o CSV inteiro em memória).
- **Zero-PII / LGPD:** descarte rigoroso de qualquer registro de CPF (11 dígitos) nos CSVs da CGU durante a indexação; preservação da remoção de QSA e minimização MEI/EI (213-5) na normalização de `publica.cnpj.ws`.
- **Integridade Atômica:** gravação do índice `cgu_ceis_cnep_index.json` via arquivo temporário + `flock` + `rename` atômico.
- **Compatibilidade Retroativa:** campos existentes de `sanctions`, `compliance`, `kyb-audit`, `dossier` e `cnpj` permanecem intactos; apenas metadados transparentes adicionais (`source_mode`, `stale`, `data_as_of`, `stale_reason` quando aplicável) são acrescentados.
- **Custo de Infraestrutura:** R$ 0 (fontes oficiais gratuitas de Dados Abertos + `publica.cnpj.ws`).

## 8. Fluxos e UX
- **Fluxo Normal CGU (Com Índice Diário Atualizado):** requisição `sanctions` / `compliance` / `dossier` → lê `cgu_ceis_cnep_index.json` (idade <= 48h) → retorna `HTTP 200` em `<5ms` com `source_mode: "local_index"`, `stale: false` e `data_as_of`.
- **Fluxo Degradado CGU (`stale-if-error`):** índice local vencido (>48h) + API CGU retorna `429`/`503` → encontra cache anterior ou índice <= 72h → retorna `HTTP 200` com `stale: true`, `stale_reason: "upstream_unavailable"`, `source_mode: "stale_cache"` e `data_as_of`.
- **Fluxo Degradado CNPJ:** `BrasilAPI` + `MinhaReceita` falham → tenta `publica.cnpj.ws` → se responder `200`, normaliza e retorna fresco; se também falhar e houver `cnpj_<cnpj>.json` <= 30d, retorna `HTTP 200` com `stale: true` e `data_as_of`; se nunca visto, retorna `HTTP 502` sem cobrança.

## 9. Métricas de sucesso
- Latência p95 do sub-serviço CGU (`sanctions`) < 20ms com índice local ativo.
- Redução para próximo de 0% dos erros `503`/`429` da CGU em lotes de `/lote-cnpj` e chamadas `dossier`/`compliance`.
- 0 CPFs presentes no arquivo `cgu_ceis_cnep_index.json`.
- 100% dos cenários de teste passando no CI.

## 10. Riscos, dependências e premissas
- **Mudança de nomes de colunas ou encoding (ISO-8859-1 / `;`) nos CSVs da CGU:** *Mitigação:* parser normaliza BOM, delimitador `;`, acentuação (`mb_convert_encoding` / ISO-8859-1 → UTF-8) e detecta cabeçalhos por substring case-insensitive.
- **Rate limit de `publica.cnpj.ws` (~3 req/min por IP compartilhado):** usado estritamente como **3º fallback** apenas quando `BrasilAPI` e `MinhaReceita` falharem simultaneamente, com timeout curto (`4s`).
- **Execução na Hostinger:** o Cron de `sync_sanctions.php` já existe e executa diariamente em produção; nenhuma nova tarefa cron precisa ser criada.

## 11. Questões em aberto
- Nenhuma — todas as decisões de profundidade, agendamento e política `stale-if-error` foram alinhadas.
