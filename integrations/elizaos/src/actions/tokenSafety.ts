/**
 * Ação ElizaOS: Auditoria Multi-Chain de Segurança de Token (/api/v1/token-safety)
 */

import { Grid402Client, resolveGrid402PassToken } from '../client.js';

export const checkTokenSafetyAction = {
  name: 'CHECK_TOKEN_SAFETY',
  similes: [
    'TOKEN_SAFETY',
    'AUDIT_TOKEN',
    'HONEYPOT_CHECK',
    'DEFI_TOKEN_RISK',
    'VERIFICAR_TOKEN',
  ],
  description:
    'Executa auditoria determinística de segurança e liquidez DEX de tokens EVM (0x...) e Solana (Base58) via GoPlus Security + DexScreener nas redes Base, Ethereum, Polygon, Arbitrum e Solana.',
  validate: async (_runtime: any, _message: any) => true,
  handler: async (runtime: any, message: any, _state?: any, _options?: any, callback?: any) => {
    try {
      const passToken = resolveGrid402PassToken(runtime);
      const client = new Grid402Client({ passToken });

      const text: string = message?.content?.text || '';
      const evmMatch = text.match(/0x[a-fA-F0-9]{40}/);
      const solMatch = !evmMatch ? text.match(/\b[1-9A-HJ-NP-Za-km-z]{32,44}\b/) : null;
      const address =
        message?.content?.address ||
        evmMatch?.[0] ||
        solMatch?.[0] ||
        '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913';

      let chain: string | undefined = message?.content?.chain;
      if (!chain) {
        if (/\bsolana\b|\bsol\b/i.test(text) && !evmMatch) chain = 'solana';
        else if (/\bethereum\b|\beth\b/i.test(text)) chain = 'ethereum';
        else if (/\bpolygon\b|\bmatic\b/i.test(text)) chain = 'polygon';
        else if (/\barbitrum\b|\barb\b/i.test(text)) chain = 'arbitrum';
        else if (/\bbase\b/i.test(text)) chain = 'base';
      }

      const res: any = await client.tokenSafety({ address, chain });

      const outputText =
        `🪙 Auditoria de Segurança de Token (Grid402):\n` +
        `• Endereço: ${res.address || address}\n` +
        `• Rede: ${res.chain || chain || 'auto'}\n` +
        `• Veredito: ${res.verdict || 'N/A'} (Score: ${res.risk_score ?? res.score ?? 'N/A'}/100)\n` +
        `• Honeypot: ${res.is_honeypot === true ? '🚨 SIM' : res.is_honeypot === false ? '✅ NÃO' : 'N/A'}\n` +
        `• Liquidez DEX: ${res.liquidity_usd !== undefined ? `$${res.liquidity_usd}` : 'N/A'}`;

      if (callback) {
        callback({ text: outputText, content: res });
      }
      return true;
    } catch (err: any) {
      if (callback) {
        callback({ text: `Falha na auditoria de token no Grid402: ${err.message}` });
      }
      return false;
    }
  },
  examples: [
    [
      {
        user: '{{user1}}',
        content: {
          text: 'Verifique a segurança do token 0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913 na Base',
        },
      },
      {
        user: '{{agentName}}',
        content: {
          text: 'Auditando contrato e liquidez DEX via Grid402 Token Safety...',
          action: 'CHECK_TOKEN_SAFETY',
        },
      },
    ],
  ],
};
