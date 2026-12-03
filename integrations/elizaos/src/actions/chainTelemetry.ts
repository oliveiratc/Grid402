/**
 * Ação ElizaOS: Telemetria Multi-Chain RPC + DeFiLlama TVL (/api/v1/chain-telemetry)
 */

import { Grid402Client, resolveGrid402PassToken } from '../client.js';

export const getChainTelemetryAction = {
  name: 'GET_CHAIN_TELEMETRY',
  similes: [
    'CHAIN_TELEMETRY',
    'NETWORK_TELEMETRY',
    'GAS_BLOCK_TVL',
    'TELEMETRIA_REDE',
    'DEFILLAMA_TVL',
  ],
  description:
    'Consulta altura de bloco/slot, gas/priority fees, latência RPC e TVL DeFiLlama em tempo real para Base, Ethereum, Polygon, Arbitrum e Solana.',
  validate: async (_runtime: any, _message: any) => true,
  handler: async (runtime: any, message: any, _state?: any, _options?: any, callback?: any) => {
    try {
      const passToken = resolveGrid402PassToken(runtime);
      const client = new Grid402Client({ passToken });

      const text: string = message?.content?.text || '';
      let chain: string = message?.content?.chain || 'base';
      if (!message?.content?.chain) {
        if (/\bsolana\b|\bsol\b/i.test(text)) chain = 'solana';
        else if (/\bethereum\b|\beth\b/i.test(text)) chain = 'ethereum';
        else if (/\bpolygon\b|\bmatic\b/i.test(text)) chain = 'polygon';
        else if (/\barbitrum\b|\barb\b/i.test(text)) chain = 'arbitrum';
      }

      const res: any = await client.chainTelemetry({ chain });
      const outputText =
        `📡 Telemetria Multi-Chain (Grid402):\n` +
        `• Rede: ${res.chain || chain}\n` +
        `• Bloco / Slot: ${res.block_height ?? res.slot ?? res.block_number ?? 'N/A'}\n` +
        `• Gas / Fee: ${res.gas_price_gwei ?? res.priority_fee_microlamports ?? 'N/A'}\n` +
        `• TVL (DeFiLlama): ${res.tvl_usd !== undefined ? `$${res.tvl_usd}` : 'N/A'}\n` +
        `• Latência RPC: ${res.rpc_latency_ms !== undefined ? `${res.rpc_latency_ms}ms` : 'N/A'}`;

      if (callback) {
        callback({ text: outputText, content: res });
      }
      return true;
    } catch (err: any) {
      if (callback) {
        callback({ text: `Falha ao consultar telemetria da rede no Grid402: ${err.message}` });
      }
      return false;
    }
  },
  examples: [
    [
      { user: '{{user1}}', content: { text: 'Qual a telemetria atual de bloco, gas e TVL da rede Base?' } },
      {
        user: '{{agentName}}',
        content: {
          text: 'Consultando RPC público e DeFiLlama via Grid402...',
          action: 'GET_CHAIN_TELEMETRY',
        },
      },
    ],
  ],
};
