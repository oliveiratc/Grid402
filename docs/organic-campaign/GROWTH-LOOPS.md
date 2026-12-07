# Motor de Growth Loops e Funil AARRR — Grid402

**Base Metodológica:** `growth-engine` (Pirate Metrics AARRR + Viral Loops + K-Factor) adaptado ao modelo sem cadastro/Zero-DB do Grid402.  
**Estágio:** Inicial (validação de tração orgânica e conversão em Pix BRL, Stripe USD e x402 USDC).

---

## 1. Pirate Metrics (AARRR) Calibrado para 90 Dias

| Etapa | Pergunta-Chave | Onde Medir | Meta 30d | Meta 60d | Meta 90d |
|---|---|---|---:|---:|---:|
| **Aquisição** | Como devs, empresas e agentes descobrem o Grid402? | Umami Analytics + Google Search Console + Bing Webmaster | 150–300 sessões orgânicas | 500–900 sessões orgânicas | 1.200–2.000 sessões orgânicas |
| **Ativação** | Quantos experimentam o primeiro valor sem atrito? | Umami (`seo_tool_*`, `api_docs_snippet_copied`) + `/admin` (Sandbox `X-Payment: demo`) | ≥ 40 usos grátis/mês | ≥ 120 usos grátis/mês | ≥ 300 usos grátis/mês |
| **Retenção** | Quem volta a consultar ou recarrega o mesmo token? | `/admin` (recompras/top-ups no mesmo `pass_g402_...` e MAU pagante) | ≥ 3 ativos recorrentes | ≥ 8 ativos recorrentes | ≥ 15 ativos recorrentes |
| **Receita** | Quantos convertem para Pix, Stripe USD ou x402? | `/admin` (Session Passes Pix/Stripe + liquidações x402 on-chain) | 3–8 passes/mês | 10–20 passes/mês | 25–45 passes/mês |
| **Referência** | Quantos trazem novos builders via `/growth`, templates ou badges? | `/growth_admin` (indicações validadas) + Umami (`growth_referral_banner_click`) | ≥ 2 indicações | ≥ 6 indicações | ≥ 15 indicações (`K >= 0.2`) |

---

## 2. Os 3 Loops Orgânicos do Grid402

### Loop 1: Ferramentas Gratuitas → Momento Aha → Session Pass → `/growth`
- **Gatilho:** Usuário encontra `/calculadora-dias-uteis-anbima`, `/verificador-email-b2b`, `/dossie-kyb` ou `/lote-cnpj` no Google ou LinkedIn.
- **Ação:** Resolve um problema imediato gratuitamente (cálculo ANBIMA, verificação de 5 e-mails/dia, amostra real de Dossiê KYB ou prévia grátis de 3 CNPJs no Lote CSV).
- **Conversão:** Ao precisar de volume ou automação (n8n/API), converte em 1 clique para Pix (Micro R\$ 4,90 / Starter R\$ 12 / Finance Pack R\$ 29,90) ou Stripe USD (\$5).
- **Amplificação:** O banner `organic_growth_banner.php` integrado nas 4 ferramentas apresenta o programa `/growth` (`+25 créditos` por indicação / `+100 créditos` builder) sem interromper o fluxo nem sair em PDFs (`no-print`).

### Loop 2: Templates n8n + Pacotes (npm/PyPI/MCP) + Badges SVG
- **Gatilho:** Um desenvolvedor instala `@oliveiratco1/n8n-nodes-grid402`, `grid402-mcp` (`npx -y grid402-mcp`), `pip install grid402` ou importa o workflow JSON de CNPJ+CGU em `examples/n8n/`.
- **Ação:** Compartilha o workflow com clientes/equipe ou embute um Badge SVG dinâmico (`/badge/forex.svg`, `/badge/system.svg`) em READMEs do GitHub.
- **Conversão:** Cada pessoa que abre o workflow ou README vê o link canônico para `grid402.online`, testa via `X-Payment: demo` e gera seu próprio Session Pass.

### Loop 3: Programa de Indicação e Builders (`/growth`)
- **Mecânica já implementada em `public_html/growth.php`:**
  - `referral_reward_credits = 25` créditos por indicação validada;
  - `builder_reward_credits = 100` créditos para builders que integram e atingem `builder_activation_requests = 5`;
  - Proteção antifraude ativa (`self_referral_block = true`, `rewards_pending_validation = true`).
- **Fórmula de K-Factor (Coeficiente Viral):**
  ```text
  K = (% de usuários que indicam) × (média de convites por indicador) × (taxa de conversão do convidado)
  ```
  - **Meta realista 90 dias:** `K = 0.20` (ex.: 20% dos usuários ativos compartilham com 4 contatos e 25% convertem → cada 100 usuários trazem +20 novos usuários organicamente, reduzindo esforço de aquisição em 20%).

---

## 3. Eventos de Telemetria (Umami — Zero-PII)

Todos os eventos são enviados sem nenhum campo pessoal (sem CNPJ, sem e-mail, sem token, sem IP):

| Evento Umami | Onde Dispara | Finalidade |
|---|---|---|
| `organic_guide_cta_click` | CTAs dentro de `/guias` e `/guias/<slug>` | Medir qual guia gera mais passagem para `/pass` ou ferramentas |
| `organic_comparison_cta_click` | CTAs nas 3 páginas `/alternativa-*` | Medir conversão de tráfego de fundo de funil |
| `growth_referral_banner_click` | Clique no card `/growth` via `organic_growth_banner.php` | Medir eficiência do loop de indicação por superfície |
| `api_docs_snippet_copied` | Botões "Copiar" em `seo_landing.php` e `guides.php` | Medir intenção técnica real de integração |
| `seo_tool_anbima_calc` / `seo_tool_email_check` | Ferramentas gratuitas | Medir ativação de topo/meio de funil |

---

## 4. Ritual Semanal de 30 Minutos (Toda Segunda-Feira)

1. **Google Search Console (10 min):** verificar novas URLs indexadas, top 10 queries com impressões e páginas com CTR < 2% para ajuste de `<title>`/`<meta description>`.
2. **Umami Analytics (10 min):** comparar top páginas de entrada orgânica, cliques em `organic_guide_cta_click`, `organic_comparison_cta_click` e `growth_referral_banner_click`.
3. **Painel `/admin` e `/growth_admin` (10 min):** conferir ativações Sandbox, vendas Pix/Stripe/x402 da semana e aprovar recompensas legítimas pendentes no programa `/growth`.
4. **Decisão da semana:** escolher 1 melhoria pequena baseada nos dados (ex.: adicionar uma pergunta real no FAQ de uma LP ou atualizar um bloco citável GEO).
