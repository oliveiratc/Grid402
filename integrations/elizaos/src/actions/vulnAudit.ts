/**
 * Ação ElizaOS: Auditoria de Vulnerabilidades OSV.dev + CISA KEV (/api/v1/vuln-audit)
 */

import { Grid402Client, resolveGrid402PassToken } from '../client.js';

export const auditVulnerabilityAction = {
  name: 'AUDIT_VULNERABILITY',
  similes: [
    'VULN_AUDIT',
    'CHECK_CVE',
    'AUDIT_PACKAGE_SECURITY',
    'OSV_CISA_KEV',
    'AUDITAR_VULNERABILIDADE',
  ],
  description:
    'Executa auditoria determinística de vulnerabilidades e exploração ativa combinando OSV.dev e catálogo CISA KEV por pacote (npm, PyPI, Go, Maven, Packagist, crates.io) ou ID (CVE/GHSA).',
  validate: async (_runtime: any, _message: any) => true,
  handler: async (runtime: any, message: any, _state?: any, _options?: any, callback?: any) => {
    try {
      const passToken = resolveGrid402PassToken(runtime);
      const client = new Grid402Client({ passToken });

      const text: string = message?.content?.text || '';
      const idMatch = text.match(/\b((?:CVE|GHSA)-[A-Za-z0-9\-]+)\b/i);
      const id: string | undefined = message?.content?.id || idMatch?.[1]?.toUpperCase();

      let ecosystem: string | undefined = message?.content?.ecosystem;
      let pkg: string | undefined = message?.content?.package;
      const version: string | undefined = message?.content?.version;

      if (!id && !pkg) {
        const ecoMatch = text.match(/\b(npm|pypi|pip|go|golang|maven|packagist|composer|cargo|crates\.io|nuget|rubygems)\b/i);
        ecosystem = ecoMatch ? ecoMatch[1] : 'npm';
        const pkgMatch = text.match(/(?:pacote|package|lib|biblioteca)\s+([@a-zA-Z0-9._\-/]+)/i);
        pkg = pkgMatch ? pkgMatch[1] : 'lodash';
      }

      const res: any = await client.vulnAudit({ id, ecosystem, package: pkg, version });

      const outputText =
        `🔍 Auditoria de Vulnerabilidades OSV + CISA KEV (Grid402):\n` +
        `• Alvo: ${id || `${ecosystem || 'npm'}:${pkg}`}${version ? `@${version}` : ''}\n` +
        `• Veredito: ${res.verdict || 'N/A'}\n` +
        `• Vulnerabilidades: ${res.vulnerability_count ?? (Array.isArray(res.vulnerabilities) ? res.vulnerabilities.length : 0)}\n` +
        `• Em CISA KEV (exploração ativa): ${res.cisa_kev_count ?? 0}`;

      if (callback) {
        callback({ text: outputText, content: res });
      }
      return true;
    } catch (err: any) {
      if (callback) {
        callback({ text: `Falha na auditoria de vulnerabilidades no Grid402: ${err.message}` });
      }
      return false;
    }
  },
  examples: [
    [
      { user: '{{user1}}', content: { text: 'Audite vulnerabilidades do CVE-2021-44228 no OSV e CISA KEV' } },
      {
        user: '{{agentName}}',
        content: {
          text: 'Consultando OSV.dev e catálogo CISA KEV via Grid402...',
          action: 'AUDIT_VULNERABILITY',
        },
      },
    ],
  ],
};
