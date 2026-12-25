# Design Técnico: `x402-guard` no Grid402 (PHP Zero-DB)

## 1. Princípio de implementação
Portar exclusivamente as regras puras e determinísticas do `@402guard/core` (~300 linhas PHP 8.1+ sem dependências externas e sem exigir `mbstring`) para `public_html/services/x402_guard.php`, integrando com a infraestrutura existente do Grid402.

## 2. Contrato de API (`POST /api/v1/x402-guard`)

### Entrada JSON (máx. 64 KB)
```json
{
  "paymentRequiredHeader": "<Base64 JSON opcional do header PAYMENT-REQUIRED>",
  "challenge": { "...objeto PaymentRequired x402 v2 opcional..." },
  "targetUrl": "https://api.exemplo.com/v1/data",
  "policy": {
    "maxAmountAtomic": "500000",
    "trustedPayTo": ["0x..."],
    "expectedPayTo": "0x...",
    "allowedNetworks": ["eip155:8453", "eip155:84532"],
    "blocklistDomains": [],
    "blocklistPayTo": []
  },
  "enrich": false
}
```
- Validação estrutural e proteção anti-SSRF executam **antes** de cobrar ou debitar `Session Pass`.
- Headers sensíveis (`PAYMENT-SIGNATURE`, `Authorization`, `Cookie`) jamais são lidos pelo inspetor nem persistidos em disco/log.
- Nota: `PAYMENT-SIGNATURE` **só** é tratado pela camada externa do porteiro (`public_html/index.php`) para cobrar o próprio uso do serviço `x402-guard` — nunca pelo corpo inspecionado.

### Saída HTTP 200 (assinada com `_meta` e `_oracle_proof`)
```json
{
  "verdict": "ALLOW",
  "risk_score": 0,
  "reasons": [],
  "suggested_max_amount": "500000",
  "checked_at": "2026-12-24T23:55:00Z",
  "network": "eip155:8453",
  "canonical_asset": true,
  "enrichment": {
    "mode": "deterministic_only",
    "sanctions_checked": false,
    "token_safety_checked": false
  },
  "_meta": { "...proveniência padrão Grid402..." },
  "_oracle_proof": { "...assinatura ECDSA secp256k1 por referência..." }
}
```

## 3. Regras e composição com serviços existentes
1. **Camada determinística obrigatória (sem latência externa):**
   - `parseChallenge` (Base64/Base64url/JSON, `x402Version === 2`, teto 64 KB, `accepts[]` não vazio).
   - Anti-SSRF estrito: esquemas `http`/`https`, sem credenciais, bloqueio de `localhost`, `.local`, `.internal`, `metadata.google.internal`, faixas IPv4/IPv6 privadas/reservadas e IPs ofuscados (decimal/hex/octal).
   - Validação de USDC canônico Base Mainnet (`0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913`) e Base Sepolia (`0x036CbD53842c5426634e7929541eC2318f3dCF7e`).
   - Validação de `payTo` EVM (regex + bloqueio de zero address).
   - Consistência `targetUrl` vs. `resource.url`, `expectedPayTo` / `trustedPayTo`, blocklists, *sanity check* de preço (`maxAmountAtomic`, padrão `500000`), punycode/homógrafos e regexes combinadas de *prompt injection*.
2. **Camada de enriquecimento opcional (`enrich: true` ou flags futuras):**
   - Se `payTo` for EVM válido e o índice local de sanções (`sanctions_index.php`) estiver disponível e fresco, consulta localmente em memória/shard Zero-DB (`sanctions_checked: true`). Se houver hit confirmado, eleva para `BLOCK` (`SANCTIONED_PAYTO`).
   - Se o índice local estiver ausente em chamada `enrich: true` paga, não inventa `"limpo"`: marca explicitamente `sanctions_checked: false` e `enrichment_warnings[]` (preservando transparência *fail-safe* — **nunca** mascarar ausência de índice como aprovação AML!).
   - Se `asset` não for USDC canônico e `enrich: true`, pode anexar resumo de `token_safety.php` (reaproveitando cache de 300s sem acoplar erro de rede ao bloqueio `NON_CANONICAL_ASSET`).

## 4. Segurança e conformidade Grid402
- Carteira oficial única: `0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90`.
- `grid402_sign_data($result, $isSandbox)` chamado **por referência** (retorno `void`), após `grid402_attach_provenance_meta($result, 'x402-guard')`.
- Nenhuma dependência de `mbstring`: validar UTF-8 com `preg_match('//u', $raw) === 1`.
- Documentações `README.md`, `mcp/README.md`, `integrations/agentkit/README.md` e `smithery.yaml` sem o caractere `&`.
- `Idempotency-Key` verificado antes do débito do Session Pass ou liquidação PayAI.
- Zero persistência em disco do payload bruto do desafio enviado pelo cliente (apenas estatísticas agregadas existentes do `collector.php`).
