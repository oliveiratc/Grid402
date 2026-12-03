/**
 * Plugin Oficial Grid402 para ElizaOS
 */

import { getForexRateAction } from './actions/forex.js';
import { getCryptoPriceAction } from './actions/crypto.js';
import { getGlobalMarketsAction } from './actions/globalMarkets.js';
import { checkSanctionsAction } from './actions/sanctions.js';
import { lookupLeiAction } from './actions/lei.js';
import { lookupCnpjAction } from './actions/cnpj.js';
import { getDossier360Action } from './actions/dossier.js';
import { checkTokenSafetyAction } from './actions/tokenSafety.js';
import { getPredictionMarketsAction } from './actions/predictionMarkets.js';
import { getChainTelemetryAction } from './actions/chainTelemetry.js';
import { lookupSecCompanyAction } from './actions/secCompany.js';
import { auditVulnerabilityAction } from './actions/vulnAudit.js';
import { executeBatchAction } from './actions/batch.js';
import { grid402Provider } from './providers/grid402Provider.js';

export * from './types.js';
export * from './client.js';
export {
  getForexRateAction,
  getCryptoPriceAction,
  getGlobalMarketsAction,
  checkSanctionsAction,
  lookupLeiAction,
  lookupCnpjAction,
  getDossier360Action,
  checkTokenSafetyAction,
  getPredictionMarketsAction,
  getChainTelemetryAction,
  lookupSecCompanyAction,
  auditVulnerabilityAction,
  executeBatchAction,
  grid402Provider,
};

export const grid402Plugin = {
  name: 'grid402',
  description: 'Grid402 Open Data, Web3 Security, SEC EDGAR, Vuln Audit, Prediction Markets, Batch and Compliance Hub for ElizaOS agents with Multi-Chain x402 settlement',
  actions: [
    getForexRateAction,
    getCryptoPriceAction,
    getGlobalMarketsAction,
    checkSanctionsAction,
    lookupLeiAction,
    lookupCnpjAction,
    getDossier360Action,
    checkTokenSafetyAction,
    getPredictionMarketsAction,
    getChainTelemetryAction,
    lookupSecCompanyAction,
    auditVulnerabilityAction,
    executeBatchAction,
  ],
  providers: [grid402Provider],
  evaluators: [],
};

export default grid402Plugin;

