/**
 * Ação ElizaOS: Consulta Corporativa SEC EDGAR EUA (/api/v1/sec-company)
 */

import { Grid402Client, resolveGrid402PassToken } from '../client.js';

export const lookupSecCompanyAction = {
  name: 'LOOKUP_SEC_COMPANY',
  similes: [
    'SEC_COMPANY',
    'SEC_EDGAR',
    'CONSULTAR_SEC',
    'US_COMPANY_FILINGS',
    'CHECK_10K_10Q',
  ],
  description:
    'Consulta perfil corporativo oficial na SEC EDGAR (CIK/Ticker), filings filtrados (10-K, 10-Q, 8-K) e fatos financeiros XBRL opcionais para empresas públicas dos EUA.',
  validate: async (_runtime: any, _message: any) => true,
  handler: async (runtime: any, message: any, _state?: any, _options?: any, callback?: any) => {
    try {
      const passToken = resolveGrid402PassToken(runtime);
      const client = new Grid402Client({ passToken });

      const text: string = message?.content?.text || '';
      const cikMatch = text.match(/\b(\d{6,10})\b/);
      const tickerMatch = text.match(/\b([A-Z]{1,5})\b/);
      const formsMatches = text.match(/\b(10-K|10-Q|8-K|20-F|S-1)\b/gi);

      const ticker: string | undefined = message?.content?.ticker || (!cikMatch ? (tickerMatch?.[1] || 'AAPL') : undefined);
      const cik: string | undefined = message?.content?.cik || cikMatch?.[1];
      const forms: string | undefined = message?.content?.forms || (formsMatches ? [...new Set(formsMatches.map(f => f.toUpperCase()))].join(',') : undefined);
      const limit: number = Number(message?.content?.limit) || 5;
      const include_facts: boolean | undefined = message?.content?.include_facts;

      const res: any = await client.secCompany({ ticker, cik, forms, limit, include_facts });
      const entity = res.company || res;
      const filings: any[] = Array.isArray(res.filings) ? res.filings : [];

      const outputText =
        `🏛️ SEC EDGAR Company Lookup (Grid402):\n` +
        `• Empresa: ${entity.name || entity.entity_name || 'N/A'} (Ticker: ${entity.ticker || ticker || 'N/A'})\n` +
        `• CIK: ${entity.cik || cik || 'N/A'}\n` +
        `• Filings retornados: ${filings.length}`;

      if (callback) {
        callback({ text: outputText, content: res });
      }
      return true;
    } catch (err: any) {
      if (callback) {
        callback({ text: `Falha na consulta SEC EDGAR no Grid402: ${err.message}` });
      }
      return false;
    }
  },
  examples: [
    [
      { user: '{{user1}}', content: { text: 'Busque os filings 10-K e 10-Q da AAPL na SEC EDGAR' } },
      {
        user: '{{agentName}}',
        content: {
          text: 'Consultando registros SEC EDGAR via Grid402...',
          action: 'LOOKUP_SEC_COMPANY',
        },
      },
    ],
  ],
};
