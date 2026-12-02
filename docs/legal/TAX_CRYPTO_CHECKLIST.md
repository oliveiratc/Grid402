# Checklist Tributário, Contábil e Cripto-Regulatório (Grid402)

> **Aviso Legal Obrigatório:** Este documento é um **checklist preparatório** de organização documental e operacional. **NÃO substitui parecer contábil ou tributário oficial** — deve ser integralmente validado e parametrizado por **contador(a) e advogado(a) tributarista habilitados** de acordo com o regime societário da empresa titular do `.env`.

---

## 1. Enquadramento Societário e Emissão Fiscal (Brasil)
- [ ] **Formalização Cadastral:** Preencher `.env` (`GRID402_LEGAL_NAME`, `GRID402_LEGAL_DOC` — CNPJ/CPF regularizado, `GRID402_LEGAL_ADDRESS`) refletindo exatamente o contrato social / cartão CNPJ utilizado nos gateways de pagamento (Mercado Pago) e páginas legais (`/terms`, `/privacy`, `/dpa`, rodapés).
- [ ] **CNAE e Tributação (SaaS / API / Licenciamento vs. Serviço):** Confirmar com o contador os CNAEs adequados (ex.: desenvolvimento/licenciamento de software ou tratamento de dados/APIs) e o regime tributário (Simples Nacional, Lucro Presumido ou Lucro Real), bem como alíquota de ISS / PIS / COFINS / IRPJ / CSLL aplicável às vendas de Session Pass BRL.
- [ ] **Emissão de NFS-e / Comprovante Fiscal:** Definir fluxo de emissão de Nota Fiscal de Serviços Eletrônica para compradores BRL (Mercado Pago Pix, Checkout Pro e assinaturas recorrentes) a partir dos registros conciliados em `mp_orders.json` / extrato Mercado Pago (incluindo tratamento de estornos CDC Art. 49).

## 2. Recebimentos em Criptoativos (HTTP x402 / USDC Multi-Chain)
- [ ] **Contabilização e Câmbio de Receita em Stablecoin (USDC):** Alinhar com a contabilidade o reconhecimento de receita em BRL na data do recebimento on-chain na carteira receptora oficial (`GRID402_RECIPIENT_WALLET` — Base, Polygon, Arbitrum, Solana), utilizando taxa oficial de conversão (PTAX BCB).
- [ ] **Obrigações Acessórias (Receita Federal — IN RFB nº 1.888/2019 e sucessoras):** Avaliar obrigatoriedade de declaração mensal de operações com criptoativos quando realizadas fora de exchange nacional (wallet autocustodial / protocolo x402 via facilitadores PayAI/CDP) acima do limite normativo vigente, além da apuração de eventual ganho de capital na conversão cripto → fiat ou cripto → cripto.
- [ ] **Preços de Exportação / IVA Digital Exterior:** Caso haja faturamento relevante para tomadores B2B no exterior ou na União Europeia, validar com contador regras de exportação de serviços e eventual impacto de regimes de VAT/IVA de serviços digitais no destino.

## 3. Governança Bancária e Segurança Financeira
- [ ] **Separação Patrimonial:** Manter carteira operacional receptora (`GRID402_RECIPIENT_WALLET`) segregada de patrimônio pessoal e realizar varredura contábil periódica das entradas on-chain comparando com `used_txs.json` e `metrics.json`.
- [ ] **Direito de Arrependimento (CDC Art. 49) & Provisionamento:** Registrar em fluxo financeiro a política de reembolso integral para créditos não utilizados dentro de 7 dias corridos em compras BRL e manter conciliação transparente no `/payment-dashboard`.
