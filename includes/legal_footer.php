<?php
/**
 * Grid402 // Helpers SSR compartilhados para Clickwrap (CDC/Diretiva UE) e Rodapé Legal Dinâmico (.env)
 */

declare(strict_types=1);

if (!defined('GRID402_EXEC')) {
    http_response_code(403);
    exit('Acesso direto proibido.');
}

if (!function_exists('grid402_render_clickwrap_consent')) {
    function grid402_render_clickwrap_consent(string $checkboxId = 'g402-clickwrap-consent', string $extraStyle = ''): string {
        $safeId = htmlspecialchars($checkboxId, ENT_QUOTES, 'UTF-8');
        $styleAttr = 'margin:0 0 1rem;padding:.75rem .9rem;border-radius:10px;background:rgba(15,23,42,.72);border:1px solid rgba(56,189,248,.28);' . $extraStyle;
        return '<div class="g402-clickwrap-box no-print" style="' . htmlspecialchars($styleAttr, ENT_QUOTES, 'UTF-8') . '">'
            . '<label for="' . $safeId . '" style="display:flex;align-items:flex-start;gap:.6rem;cursor:pointer;font-size:.81rem;line-height:1.45;color:#CBD5E1;margin:0;">'
            . '<input type="checkbox" id="' . $safeId . '" name="legal_consent" value="1" required style="width:16px;height:16px;margin-top:.18rem;accent-color:#10B981;flex-shrink:0;">'
            . '<span data-i18n-html="legal.clickwrap.label">'
            . 'Li e concordo com os <a href="/terms" target="_blank" rel="noopener" style="color:#00F0FF;">Termos de Uso</a>, '
            . '<a href="/privacy" target="_blank" rel="noopener" style="color:#00F0FF;">Política de Privacidade</a> e '
            . '<a href="/cookies" target="_blank" rel="noopener" style="color:#00F0FF;">Política de Cookies</a>. '
            . 'Para consumidores no Brasil, aplica-se o direito de arrependimento em 7 dias corridos (CDC Art. 49) para saldo não utilizado; '
            . 'para consumidores na União Europeia, solicito e consinto com a execução digital imediata ciente da perda do direito de desistência após o consumo dos créditos (Diretiva 2011/83/UE Art. 16(m)).'
            . '</span>'
            . '</label>'
            . '</div>';
    }
}

if (!function_exists('grid402_render_legal_footer')) {
    function grid402_render_legal_footer(): string {
        $id = function_exists('grid402_legal_identity')
            ? grid402_legal_identity()
            : [
                'legal_name' => 'Grid402',
                'legal_doc' => 'Identificacao pendente de configuracao no .env',
                'legal_address' => 'Endereco pendente de configuracao no .env',
                'dpo_name' => 'Encarregado de Dados (DPO)',
                'dpo_email' => 'privacidade@grid402.online',
                'support_email' => 'contato@grid402.online',
            ];

        $isPlaceholder = !empty($id['is_placeholder']);
        $name = htmlspecialchars((string) $id['legal_name'], ENT_QUOTES, 'UTF-8');
        $doc = htmlspecialchars((string) $id['legal_doc'], ENT_QUOTES, 'UTF-8');
        $addr = htmlspecialchars((string) $id['legal_address'], ENT_QUOTES, 'UTF-8');
        $dpoName = htmlspecialchars((string) $id['dpo_name'], ENT_QUOTES, 'UTF-8');
        $dpoEmail = htmlspecialchars((string) $id['dpo_email'], ENT_QUOTES, 'UTF-8');
        $supEmail = htmlspecialchars((string) $id['support_email'], ENT_QUOTES, 'UTF-8');
        $brand = htmlspecialchars((string) ($id['operator_brand'] ?? 'Grid402 Network Intelligence'), ENT_QUOTES, 'UTF-8');

        $identityLine = !$isPlaceholder
            ? '<div><strong>' . $name . '</strong> · Documento: ' . $doc . ' · Endereço: ' . $addr . '</div>'
            : '<div><strong>' . $brand . '</strong></div>';

        return '<footer class="g402-legal-footer no-print" style="margin-top:3rem;padding-top:1.5rem;border-top:1px solid rgba(148,163,184,.16);font-size:.82rem;color:#9AA6B8;line-height:1.6;">'
            . '<div style="display:flex;flex-wrap:wrap;gap:1.15rem;margin-bottom:.75rem;">'
            . '<a href="/terms" style="color:#E2E8F0;text-decoration:none;">Termos de Uso</a>'
            . '<a href="/privacy" style="color:#E2E8F0;text-decoration:none;">Privacidade (LGPD/GDPR)</a>'
            . '<a href="/cookies" style="color:#E2E8F0;text-decoration:none;">Cookies</a>'
            . '<a href="/dpa" style="color:#E2E8F0;text-decoration:none;">DPA B2B</a>'
            . '<a href="/trust" style="color:#E2E8F0;text-decoration:none;">Trust &amp; Transparência</a>'
            . '<a href="/apis-para-lovable" style="color:#22D3EE;text-decoration:none;">APIs para Lovable</a>'
            . '<a href="/payment-dashboard" style="color:#E2E8F0;text-decoration:none;">Extrato &amp; Assinaturas</a>'
            . '</div>'
            . $identityLine
            . '<div>Suporte: <a href="mailto:' . $supEmail . '" style="color:#22D3EE;text-decoration:none;">' . $supEmail . '</a> · Encarregado / DPO (' . $dpoName . '): <a href="mailto:' . $dpoEmail . '" style="color:#22D3EE;text-decoration:none;">' . $dpoEmail . '</a></div>'
            . '</footer>';
    }
}
