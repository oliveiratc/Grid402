/**
 * Ação ElizaOS: Mercados de Previsão Normalizados Polymarket + Kalshi (/api/v1/prediction-markets)
 */

import { Grid402Client, resolveGrid402PassToken } from '../client.js';

export const getPredictionMarketsAction = {
  name: 'GET_PREDICTION_MARKETS',
  similes: [
    'PREDICTION_MARKETS',
    'POLYMARKET_KALSHI',
    'MERCADOS_PREVISAO',
    'ODDS_MERCADO',
    'PREDICTION_ODDS',
  ],
  description:
    'Consulta probabilidades implícitas normalizadas (0-100%), volume 24h e liquidez agregados do Polymarket e Kalshi via Grid402.',
  validate: async (_runtime: any, _message: any) => true,
  handler: async (runtime: any, message: any, _state?: any, _options?: any, callback?: any) => {
    try {
      const passToken = resolveGrid402PassToken(runtime);
      const client = new Grid402Client({ passToken });

      const text: string = message?.content?.text || '';
      let source: string | undefined = message?.content?.source;
      if (!source) {
        if (/\bpolymarket\b/i.test(text)) source = 'polymarket';
        else if (/\bkalshi\b/i.test(text)) source = 'kalshi';
      }
      const status: string | undefined = message?.content?.status || (/\bclosed\b|\bencerrad/i.test(text) ? 'closed' : undefined);
      const limit: number = Number(message?.content?.limit) || 5;

      let q: string | undefined = message?.content?.q || message?.content?.query;
      if (!q) {
        const kwMatch = text.match(/(?:sobre|about|for|para|buscar|mercado[s]?\s+(?:de|sobre)?)\s+([a-zA-Z0-9\-\s]{2,40})/i);
        if (kwMatch) q = kwMatch[1].trim();
      }

      const res: any = await client.predictionMarkets({ q, source, status, limit });
      const markets: any[] = Array.isArray(res.markets) ? res.markets : [];
      const lines = markets.slice(0, 5).map((m: any) => {
        const prob = m.yes_probability !== undefined ? `${m.yes_probability}%` : 'N/A';
        return `• [${m.source || 'market'}] ${m.question || m.title || 'N/A'} — Sim: ${prob}`;
      });

      const outputText =
        `🔮 Mercados de Previsão Normalizados (Grid402):\n` +
        (lines.length ? lines.join('\n') : '• Nenhum mercado encontrado para o filtro informado.');

      if (callback) {
        callback({ text: outputText, content: res });
      }
      return true;
    } catch (err: any) {
      if (callback) {
        callback({ text: `Falha ao consultar mercados de previsão no Grid402: ${err.message}` });
      }
      return false;
    }
  },
  examples: [
    [
      { user: '{{user1}}', content: { text: 'Quais as odds nos mercados de previsão sobre bitcoin?' } },
      {
        user: '{{agentName}}',
        content: {
          text: 'Consultando Polymarket e Kalshi via Grid402...',
          action: 'GET_PREDICTION_MARKETS',
        },
      },
    ],
  ],
};
