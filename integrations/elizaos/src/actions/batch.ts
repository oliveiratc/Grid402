/**
 * Ação ElizaOS: Execução Multi-Serviço em Lote via POST /api/v1/batch
 */

import { Grid402Client, resolveGrid402PassToken } from '../client.js';
import { BatchItem } from '../types.js';

export const executeBatchAction = {
  name: 'EXECUTE_BATCH_QUERY',
  similes: [
    'BATCH_QUERY',
    'GRID402_BATCH',
    'MULTI_SERVICE_BATCH',
    'EXECUTAR_LOTE',
  ],
  description:
    'Executa de 1 a 5 consultas pagas do Grid402 em uma única chamada POST /api/v1/batch (máx. 2 no sandbox) com cobrança exata pela soma dos itens e estorno automático por falha no Session Pass.',
  validate: async (_runtime: any, _message: any) => true,
  handler: async (runtime: any, message: any, _state?: any, _options?: any, callback?: any) => {
    try {
      const passToken = resolveGrid402PassToken(runtime);
      const client = new Grid402Client({ passToken });

      let items: BatchItem[] | undefined = Array.isArray(message?.content?.items)
        ? message.content.items
        : undefined;

      if (!items) {
        const text: string = message?.content?.text || '';
        const jsonMatch = text.match(/\[[\s\S]*\]/);
        if (jsonMatch) {
          try {
            const parsed = JSON.parse(jsonMatch[0]);
            if (Array.isArray(parsed) && parsed.length > 0) {
              items = parsed;
            }
          } catch {
            // fallback abaixo
          }
        }
      }

      if (!items || !items.length) {
        items = [
          { service: 'dns', params: { domain: 'base.org' } },
          { service: 'chain-telemetry', params: { chain: 'base' } },
        ];
      }

      const res: any = await client.batch({
        items,
        idempotencyKey: message?.content?.idempotencyKey,
      });

      const summary = res.batch_summary || {};
      const outputText =
        `📦 Execução em Lote Grid402 (POST /api/v1/batch):\n` +
        `• Itens enviados: ${summary.total_items ?? items.length}\n` +
        `• Sucesso: ${summary.succeeded ?? 'N/A'} | Falhas: ${summary.failed ?? 0}\n` +
        `• Créditos cobrados: ${summary.total_credits_charged ?? 'N/A'}`;

      if (callback) {
        callback({ text: outputText, content: res });
      }
      return true;
    } catch (err: any) {
      if (callback) {
        callback({ text: `Falha na execução em lote no Grid402: ${err.message}` });
      }
      return false;
    }
  },
  examples: [
    [
      {
        user: '{{user1}}',
        content: {
          text: 'Execute um batch consultando dns de base.org e chain-telemetry da Base',
        },
      },
      {
        user: '{{agentName}}',
        content: {
          text: 'Executando lote multi-serviço via POST /api/v1/batch no Grid402...',
          action: 'EXECUTE_BATCH_QUERY',
        },
      },
    ],
  ],
};
