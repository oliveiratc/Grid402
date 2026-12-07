"""Gera a planilha auditavel de Valuation da Marca e do Negocio Grid402.

Uso:
    python/.venv/Scripts/python.exe scripts/build_valuation_xlsx.py

Saida:
    docs/VALUATION_GRID402.xlsx
"""

from __future__ import annotations

import json
from pathlib import Path
from openpyxl import Workbook
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter

ROOT = Path(__file__).resolve().parent.parent
PRICING_JSON = ROOT / "public_html" / "pricing.json"
OUT_XLSX = ROOT / "docs" / "VALUATION_GRID402.xlsx"

# Paleta oficial Grid402 + convencoes financeiras xlsx-official
C_OBSIDIAN = "060B19"
C_BASE_BLUE = "0052FF"
C_CYAN = "00F0FF"
C_WHITE = "F8FAFC"
C_SUBHEADER = "E2E8F0"
C_ZEBRA = "F8FAFC"
C_TOTAL_BG = "DBEAFE"
C_INPUT_BG = "FFF2CC"
C_ACCENT_BG = "ECFEFF"
C_BORDER = "CBD5E1"
C_DARK_BORDER = "1E293B"

FONT_FAMILY = "Calibri"

F_TITLE = Font(name=FONT_FAMILY, size=15, bold=True, color=C_WHITE)
F_SUBTITLE = Font(name=FONT_FAMILY, size=10, italic=True, color="94A3B8")
F_SEC = Font(name=FONT_FAMILY, size=11, bold=True, color=C_WHITE)
F_TH = Font(name=FONT_FAMILY, size=10, bold=True, color=C_WHITE)
F_SUBTH = Font(name=FONT_FAMILY, size=10, bold=True, color="0F172A")
F_LABEL = Font(name=FONT_FAMILY, size=10, bold=False, color="0F172A")
F_LABEL_BOLD = Font(name=FONT_FAMILY, size=10, bold=True, color="0F172A")
F_INPUT = Font(name=FONT_FAMILY, size=10, bold=False, color="0000FF")
F_INPUT_BOLD = Font(name=FONT_FAMILY, size=10, bold=True, color="0000FF")
F_FORMULA = Font(name=FONT_FAMILY, size=10, bold=False, color="000000")
F_FORMULA_BOLD = Font(name=FONT_FAMILY, size=10, bold=True, color="000000")
F_LINK = Font(name=FONT_FAMILY, size=10, bold=False, color="008000")
F_LINK_BOLD = Font(name=FONT_FAMILY, size=10, bold=True, color="008000")
F_NOTE = Font(name=FONT_FAMILY, size=9, italic=True, color="475569")

FILL_OBSIDIAN = PatternFill("solid", fgColor=C_OBSIDIAN)
FILL_BLUE = PatternFill("solid", fgColor=C_BASE_BLUE)
FILL_SUB = PatternFill("solid", fgColor=C_SUBHEADER)
FILL_ZEBRA = PatternFill("solid", fgColor=C_ZEBRA)
FILL_TOTAL = PatternFill("solid", fgColor=C_TOTAL_BG)
FILL_INPUT = PatternFill("solid", fgColor=C_INPUT_BG)
FILL_ACCENT = PatternFill("solid", fgColor=C_ACCENT_BG)

THIN = Side(style="thin", color=C_BORDER)
MED_TOP = Side(style="thin", color=C_DARK_BORDER)
DOUBLE_BOT = Side(style="double", color=C_DARK_BORDER)

B_CELL = Border(left=THIN, right=THIN, top=THIN, bottom=THIN)
B_TOTAL = Border(top=MED_TOP, bottom=DOUBLE_BOT, left=THIN, right=THIN)
B_SUBTOTAL = Border(top=MED_TOP, bottom=MED_TOP, left=THIN, right=THIN)

AL_LEFT = Alignment(horizontal="left", vertical="center", wrap_text=True)
AL_RIGHT = Alignment(horizontal="right", vertical="center", wrap_text=True)
AL_CENTER = Alignment(horizontal="center", vertical="center", wrap_text=True)

FMT_USD = '$#,##0;($#,##0);"-"'
FMT_USD2 = '$#,##0.00;($#,##0.00);"-"'
FMT_USD4 = '$#,##0.0000;($#,##0.0000);"-"'
FMT_BRL = '"R$ "#,##0;("R$ "#,##0);"-"'
FMT_BRL2 = '"R$ "#,##0.00;("R$ "#,##0.00);"-"'
FMT_PCT = "0.0%"
FMT_MULT = '0.0"x"'
FMT_INT = '#,##0;(#,##0);"-"'
FMT_DEC = '#,##0.0;(#,##0.0);"-"'


def style_banner(ws, max_col: int, title: str, subtitle: str) -> None:
    ws.merge_cells(start_row=1, start_column=1, end_row=1, end_column=max_col)
    ws.merge_cells(start_row=2, start_column=1, end_row=2, end_column=max_col)
    c1 = ws.cell(1, 1, title)
    c2 = ws.cell(2, 1, subtitle)
    c1.font = F_TITLE
    c2.font = F_SUBTITLE
    c1.alignment = AL_LEFT
    c2.alignment = AL_LEFT
    for col in range(1, max_col + 1):
        ws.cell(1, col).fill = FILL_OBSIDIAN
        ws.cell(2, col).fill = FILL_OBSIDIAN
    ws.row_dimensions[1].height = 28
    ws.row_dimensions[2].height = 20


def style_section(ws, row: int, max_col: int, text: str) -> None:
    ws.merge_cells(start_row=row, start_column=1, end_row=row, end_column=max_col)
    cell = ws.cell(row, 1, text)
    cell.font = F_SEC
    cell.alignment = AL_LEFT
    for col in range(1, max_col + 1):
        ws.cell(row, col).fill = FILL_OBSIDIAN
    ws.row_dimensions[row].height = 22


def style_table_header(ws, row: int, headers: list[str]) -> None:
    for idx, text in enumerate(headers, start=1):
        c = ws.cell(row, idx, text)
        c.font = F_TH
        c.fill = FILL_BLUE
        c.alignment = AL_CENTER if idx > 1 else AL_LEFT
        c.border = B_CELL
    ws.row_dimensions[row].height = 24


def set_cell(
    ws,
    row: int,
    col: int,
    value,
    font=F_LABEL,
    num_format: str | None = None,
    align=AL_RIGHT,
    fill=None,
    border=B_CELL,
):
    c = ws.cell(row, col, value)
    c.font = font
    if num_format:
        c.number_format = num_format
    c.alignment = align
    if fill:
        c.fill = fill
    if border:
        c.border = border
    return c


def finish_sheet(ws, col_widths: dict[int, float], freeze: str = "B5") -> None:
    ws.views.sheetView[0].showGridLines = True
    ws.freeze_panes = freeze
    for col_idx, width in col_widths.items():
        ws.column_dimensions[get_column_letter(col_idx)].width = width
    ws.page_setup.orientation = ws.ORIENTATION_LANDSCAPE
    ws.page_setup.fitToWidth = 1
    ws.page_setup.fitToHeight = 0
    ws.sheet_properties.pageSetUpPr.fitToPage = True


# =====================================================================
# ABA 2: 02_Premissas_Inputs
# =====================================================================
def build_premissas(ws) -> None:
    style_banner(
        ws,
        6,
        "GRID402 — PREMISSAS & INPUTS DO MODELO DE VALUATION",
        "Data-base: 07/12/2026 | Versao em producao: v3.10.0 | Azul = Input editavel | Fundo amarelo = Premissa-chave de sensibilidade",
    )

    style_section(ws, 4, 6, "BLOCO A — MACRO, CAMBIO E PARAMETROS DE VALUATION")
    style_table_header(
        ws, 5, ["Parametro", "Conservador (P10)", "Base (P50)", "Otimista (P90)", "Unidade", "Fonte / Referencia"]
    )

    bloco_a = [
        ("Taxa de Cambio USD/BRL", 5.80, 5.80, 5.80, "BRL/USD", FMT_DEC, True, "Referencia gerencial editavel (Dez/2026)"),
        ("Aliquota Efetiva de Tributos s/ Lucro", 0.18, 0.18, 0.18, "%", FMT_PCT, True, "Estimativa Simples/Lucro Presumido BR ou LLC"),
        ("WACC / Taxa de Desconto DCF (Pre-Seed)", 0.45, 0.40, 0.35, "% a.a.", FMT_PCT, True, "Risco early-stage pre-tracao (nao usar WACC maduro)"),
        ("Taxa de Desconto da Marca (ISO 10668)", 0.47, 0.42, 0.37, "% a.a.", FMT_PCT, False, "WACC + 2,0% premio de ativo intangivel"),
        ("Taxa de Crescimento Perpetuo (g)", 0.025, 0.030, 0.035, "% a.a.", FMT_PCT, False, "Crescimento nominal de longo prazo USD"),
        ("Multiplo EV/EBITDA Terminal (Ano 5)", 5.0, 6.0, 7.5, "x EBITDA", FMT_MULT, True, "Saida conservadora SaaS/API B2B"),
        ("Multiplo Forward ARR (SaaS/AI Infra)", 4.0, 6.0, 8.0, "x ARR", FMT_MULT, True, "Benchmark DevTools/Data APIs pre-escala"),
        ("Taxa de Retorno Exigida VC Method", 0.55, 0.50, 0.45, "% a.a.", FMT_PCT, True, "Retorno alvo Pre-Seed (3,4x a 3,7x em 3 anos)"),
        ("Royalty Minimo de Marca (Tech/API)", 0.015, 0.015, 0.015, "% Receita", FMT_PCT, False, "Faixa mercado ISO 10668 p/ API/SaaS B2B"),
        ("Royalty Maximo de Marca (Tech/API)", 0.050, 0.050, 0.050, "% Receita", FMT_PCT, False, "Faixa mercado ISO 10668 p/ marcas fortes"),
        ("Custo de Manutencao da Marca", 0.10, 0.10, 0.10, "% Royalty", FMT_PCT, False, "Protecao INPI, renovacoes e monitoramento"),
        ("Caixa Inicial Operacional (Bootstrap)", 2000, 2000, 2000, "USD", FMT_USD, True, "Capital de giro proprio inicial estimado"),
        ("Grant Nao-Dilutivo Ano 1 (Base/CDP)", 0, 0, 15000, "USD", FMT_USD, True, "docs/BASE_GRANTS_AND_CDP_DOSSIER.md ($10k-$25k)"),
    ]
    # Rows 6..18
    for i, (name, v_c, v_b, v_o, unit, fmt, highlight, src) in enumerate(bloco_a, start=6):
        fill = FILL_INPUT if highlight else None
        set_cell(ws, i, 1, name, F_LABEL, align=AL_LEFT)
        set_cell(ws, i, 2, v_c, F_INPUT, fmt, AL_RIGHT, fill)
        set_cell(ws, i, 3, v_b, F_INPUT_BOLD if highlight else F_INPUT, fmt, AL_RIGHT, fill)
        set_cell(ws, i, 4, v_o, F_INPUT, fmt, AL_RIGHT, fill)
        set_cell(ws, i, 5, unit, F_LABEL, align=AL_CENTER)
        set_cell(ws, i, 6, src, F_NOTE, align=AL_LEFT)

    style_section(ws, 20, 6, "BLOCO B — PREMISSAS COMERCIAIS & CRESCIMENTO (4 CANAIS DE RECEITA)")
    style_table_header(
        ws, 21, ["Driver Comercial", "Conservador (P10)", "Base (P50)", "Otimista (P90)", "Unidade", "Fonte / Referencia"]
    )
    bloco_b = [
        ("Canal 1: Pix Brasil (KYB/Lote/Devs) — M1", 100, 160, 240, "USD/mes", FMT_USD, True, "docs/CAMPANHA_GOOGLE_ADS_BR.md (R$ 900/mes)"),
        ("Canal 1: Pix Brasil — Crescimento MoM", 0.20, 0.26, 0.31, "%/mes", FMT_PCT, True, "Ramp M2-M12 com recargas + Lote CSV"),
        ("Canal 2: Stripe USD (Assinaturas) — M1", 35, 65, 110, "USD/mes", FMT_USD, False, "public_html/pricing.json ($5/$15/$49)"),
        ("Canal 2: Stripe USD — Crescimento MoM", 0.19, 0.25, 0.30, "%/mes", FMT_PCT, False, "Conversao global via MCP/Catalogo"),
        ("Canal 3: x402 On-Chain (USDC/CAUD) — M1", 20, 45, 90, "USD/mes", FMT_USD, False, "Base/Polygon/Arbitrum/Solana (x402scan)"),
        ("Canal 3: x402 On-Chain — Crescimento MoM", 0.22, 0.29, 0.36, "%/mes", FMT_PCT, False, "Bazaar + AgentKit PR #1634 + ElizaOS"),
        ("Canal 4: RapidAPI + B2B/WL — M1", 25, 50, 90, "USD/mes", FMT_USD, False, "docs/revenue/rapidapi-pack.md ($9.90-$79)"),
        ("Canal 4: RapidAPI + B2B — Crescimento MoM", 0.18, 0.24, 0.30, "%/mes", FMT_PCT, False, "2 listagens RapidAPI + contratos B2B"),
        ("Fator Receita Ano 2 (2028 / 2027)", 3.2, 4.4, 5.2, "x Ano 1", FMT_MULT, True, "Equiv. ~1,8x sobre ARR de saida Dez/2027"),
        ("Fator Receita Ano 3 (2029 / 2028)", 2.3, 2.8, 3.2, "x Ano 2", FMT_MULT, True, "Expansao B2B KYB + APAC/US SEC/MCP"),
        ("Fator Receita Ano 4 (2030 / 2029)", 1.8, 2.2, 2.5, "x Ano 3", FMT_MULT, False, "Escala recorrente + contratos Enterprise"),
        ("Fator Receita Ano 5 (2031 / 2030)", 1.5, 1.8, 2.0, "x Ano 4", FMT_MULT, False, "Maturacao de base recorrente"),
        ("ARPU Mensal Medio Blended (USD)", 11.00, 16.00, 24.00, "USD/cli/mes", FMT_USD2, True, "Mix Starter/Pro/Fleet + recargas + Stripe"),
        ("Churn Mensal Medio de Clientes", 0.075, 0.055, 0.040, "%/mes", FMT_PCT, True, "Retencao API/dev + recorrencia KYB"),
        ("CAC Blended Medio (USD/cliente)", 18.00, 14.00, 11.00, "USD", FMT_USD2, True, "Mix Google Ads (CPA R$28-55) + organico/MCP"),
    ]
    # Rows 22..36
    for i, (name, v_c, v_b, v_o, unit, fmt, highlight, src) in enumerate(bloco_b, start=22):
        fill = FILL_INPUT if highlight else None
        set_cell(ws, i, 1, name, F_LABEL, align=AL_LEFT)
        set_cell(ws, i, 2, v_c, F_INPUT, fmt, AL_RIGHT, fill)
        set_cell(ws, i, 3, v_b, F_INPUT_BOLD if highlight else F_INPUT, fmt, AL_RIGHT, fill)
        set_cell(ws, i, 4, v_o, F_INPUT, fmt, AL_RIGHT, fill)
        set_cell(ws, i, 5, unit, F_LABEL, align=AL_CENTER)
        set_cell(ws, i, 6, src, F_NOTE, align=AL_LEFT)

    style_section(ws, 38, 6, "BLOCO C — ESTRUTURA DE CUSTOS (COGS ZERO-DB E OPEX)")
    style_table_header(
        ws, 39, ["Item de Custo", "Conservador (P10)", "Base (P50)", "Otimista (P90)", "Unidade", "Fonte / Referencia"]
    )
    bloco_c = [
        ("Taxa Gateway Pix (Mercado Pago)", 0.010, 0.010, 0.010, "%", FMT_PCT, False, "Tarifa padrao Pix Mercado Pago (~0,99%)"),
        ("Taxa Gateway Stripe USD", 0.045, 0.045, 0.045, "%", FMT_PCT, False, "Cartao internacional + cambio Stripe"),
        ("Taxa Facilitador x402 (PayAI/On-Chain)", 0.030, 0.030, 0.030, "%", FMT_PCT, False, "Custo medio settle on-chain (~0,00166 USDC)"),
        ("Taxa Marketplace RapidAPI", 0.200, 0.200, 0.200, "%", FMT_PCT, False, "docs/revenue/rapidapi-pack.md (20% fee)"),
        ("COGS Variavel Blended (% Receita)", 0.095, 0.085, 0.075, "% Receita", FMT_PCT, True, "Ponderado de gateways + RPCs/upstream"),
        ("Infraestrutura Fixa Zero-DB (Ano 1)", 900, 900, 1200, "USD/ano", FMT_USD, False, "Hostinger + dominios + monitoramento"),
        ("Infraestrutura Variavel (% Receita)", 0.030, 0.025, 0.020, "% Receita", FMT_PCT, False, "Escala enxuta sem banco SQL (Zero-DB)"),
        ("S&M (Google Ads + DevRel) — Ano 1", 2400, 3600, 6000, "USD/ano", FMT_USD, True, "Google Ads BR (~R$900/mes) + conteudo"),
        ("S&M (% Receita Anos 2-5)", 0.22, 0.25, 0.28, "% Receita", FMT_PCT, False, "Reinvestimento em aquisicao e parcerias"),
        ("R&D / Pro-Labore Eng. — Piso Ano 1", 12000, 14400, 18000, "USD/ano", FMT_USD, True, "Fundador tecnico enxuto (base Brasil)"),
        ("R&D / Engenharia (% Receita Anos 2-5)", 0.24, 0.22, 0.20, "% Receita", FMT_PCT, False, "Escalado com contratacoes dev/infra"),
        ("G&A (Contabil/Juridico/INPI) — Ano 1", 2400, 3000, 4200, "USD/ano", FMT_USD, False, "Registro INPI + contabilidade + LGPD"),
        ("G&A (% Receita Anos 2-5)", 0.10, 0.09, 0.08, "% Receita", FMT_PCT, False, "Estrutura administrativa enxuta"),
        ("CapEx (% Receita)", 0.02, 0.02, 0.02, "% Receita", FMT_PCT, False, "Equipamentos e registros internacionais"),
    ]
    # Rows 40..53
    for i, (name, v_c, v_b, v_o, unit, fmt, highlight, src) in enumerate(bloco_c, start=40):
        fill = FILL_INPUT if highlight else None
        set_cell(ws, i, 1, name, F_LABEL, align=AL_LEFT)
        set_cell(ws, i, 2, v_c, F_INPUT, fmt, AL_RIGHT, fill)
        set_cell(ws, i, 3, v_b, F_INPUT_BOLD if highlight else F_INPUT, fmt, AL_RIGHT, fill)
        set_cell(ws, i, 4, v_o, F_INPUT, fmt, AL_RIGHT, fill)
        set_cell(ws, i, 5, unit, F_LABEL, align=AL_CENTER)
        set_cell(ws, i, 6, src, F_NOTE, align=AL_LEFT)

    finish_sheet(ws, {1: 42, 2: 18, 3: 18, 4: 18, 5: 14, 6: 46}, freeze="B6")


# =====================================================================
# ABA 3: 03_TAM_SAM_SOM
# =====================================================================
def build_tam_sam_som(ws) -> None:
    style_banner(
        ws,
        7,
        "GRID402 — DIMENSIONAMENTO DE MERCADO (TAM / SAM / SOM)",
        "Triangulacao por 3 metodologias: Bottom-Up (principal), Top-Down (validacao) e Value Theory (disposicao a pagar)",
    )

    # Metodologia 1: Bottom-Up
    style_section(ws, 4, 7, "1. METODOLOGIA BOTTOM-UP (PRINCIPAL — BASEADA EM SEGMENTOS-ALVO E ACV)")
    style_table_header(
        ws,
        5,
        ["Segmento de Clientes", "Contas Potenciais (TAM)", "ACV Medio Anual (USD)", "TAM Segmento (USD)", "Filtro SAM (%)", "SAM Segmento (USD)", "Fonte / Racional"],
    )
    segs = [
        ("PMEs, Contabilidades e Agencias Automacao BR (KYB/CNPJ/Lote)", 180000, 360, 0.25, "Recorte PMEs/contabilidades digitais + n8n/Make BR (R$175/mes)"),
        ("Fintechs, ERPs e Plataformas B2B Brasil & LatAm (Compliance/ANBIMA)", 12000, 2400, 0.35, "Fintechs/ERPs demandando KYB/CGU/OFAC/ANBIMA"),
        ("Times & Projetos de Agentes IA Globais (MCP/x402/SEC/APAC)", 95000, 600, 0.30, "Builders MCP, AgentKit, ElizaOS, CrewAI, LangChain ($50/mes)"),
        ("Empresas/Auditores Globais (Sanctions 5 blocos + LEI + Token Safety)", 35000, 1200, 0.20, "Compliance cross-border US/EU/UK/AU + Web3 AML"),
    ]
    # Rows 6..9
    for idx, (name, cnt, acv, sam_f, src) in enumerate(segs, start=6):
        set_cell(ws, idx, 1, name, F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, cnt, F_INPUT, FMT_INT, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 3, acv, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 4, f"=B{idx}*C{idx}", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 5, sam_f, F_INPUT, FMT_PCT, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 6, f"=D{idx}*E{idx}", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 7, src, F_NOTE, align=AL_LEFT)

    # Row 10: Total Bottom-Up
    set_cell(ws, 10, 1, "TOTAL BOTTOM-UP (TAM & SAM)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 10, 2, "=SUM(B6:B9)", F_FORMULA_BOLD, FMT_INT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 10, 3, "=D10/B10", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 10, 4, "=SUM(D6:D9)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 10, 5, "=F10/D10", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 10, 6, "=SUM(F6:F9)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 10, 7, "Base primaria para investidores", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)

    # SOM Bottom-Up (Rows 11..12)
    set_cell(ws, 11, 1, "SOM Ano 3 (Taxa de captura realista sobre SAM)", F_LABEL, align=AL_LEFT)
    set_cell(ws, 11, 5, 0.015, F_INPUT, FMT_PCT, AL_RIGHT, FILL_INPUT)
    set_cell(ws, 11, 6, "=F10*E11", F_FORMULA_BOLD, FMT_USD, AL_RIGHT)
    set_cell(ws, 11, 7, "1,5% do SAM no Ano 3 (conservador para entrante)", F_NOTE, align=AL_LEFT)
    set_cell(ws, 12, 1, "SOM Ano 5 (Taxa de captura realista sobre SAM)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ACCENT)
    set_cell(ws, 12, 5, 0.035, F_INPUT_BOLD, FMT_PCT, AL_RIGHT, FILL_INPUT)
    set_cell(ws, 12, 6, "=F10*E12", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 12, 7, "3,5% do SAM no Ano 5 (meta de longo prazo)", F_NOTE, align=AL_LEFT, fill=FILL_ACCENT)

    # Metodologia 2: Top-Down
    style_section(ws, 14, 7, "2. METODOLOGIA TOP-DOWN (VALIDACAO MACRO DE MERCADO)")
    style_table_header(
        ws, 15, ["Categoria Global", "Mercado Global (TAM USD)", "Filtro Geografia/Nicho", "Filtro Produto Atual", "SAM Top-Down (USD)", "SOM Ano 5 (2,5% SAM)", "Referencia de Mercado"]
    )
    td_rows = [
        ("APIs de KYB, AML e Dados Corporativos (Global)", 4200000000, 0.12, 0.06, "Estimativa mercado KYB/Compliance APIs (LatAm/BR + APAC/US open data)"),
        ("Infraestrutura de Dados & Pagamentos M2M p/ Agentes IA", 1800000000, 0.25, 0.05, "Estimativa emergente Agentic Commerce / MCP / x402 Data APIs (2026-2030)"),
    ]
    # Rows 16..17
    for idx, (cat, tam_g, f_geo, f_prod, ref) in enumerate(td_rows, start=16):
        set_cell(ws, idx, 1, cat, F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, tam_g, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 3, f_geo, F_INPUT, FMT_PCT, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 4, f_prod, F_INPUT, FMT_PCT, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 5, f"=B{idx}*C{idx}*D{idx}", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 6, f"=E{idx}*0.025", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 7, ref, F_NOTE, align=AL_LEFT)

    # Row 18: Total Top-Down
    set_cell(ws, 18, 1, "TOTAL TOP-DOWN", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 18, 2, "=SUM(B16:B17)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 18, 3, "-", F_LABEL, align=AL_CENTER, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 18, 4, "-", F_LABEL, align=AL_CENTER, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 18, 5, "=SUM(E16:E17)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 18, 6, "=SUM(F16:F17)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 18, 7, "Validacao macro consistente com Bottom-Up", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)

    # Metodologia 3: Value Theory
    style_section(ws, 20, 7, "3. METODOLOGIA VALUE THEORY (ECONOMIA FRENTE A ALTERNATIVAS VERIFICAVEIS)")
    style_table_header(
        ws, 21, ["Parametro de Valor", "Valor / Input", "Unidade", "Formula / Calculo", "Resultado (USD)", "Referencia", "Observacao"]
    )
    vt_rows = [
        ("Custo Anual Alternativo Medio (OpenSanctions/1Lookup/Infosimples)", 780, "USD/ano", "Input", "=B22", "index.php / i18n.js", "Media entre Infosimples (R$100/m), OpenSanctions ($54/m) e 1Lookup ($99/m)"),
        ("Economia Gerada pelo Grid402 (% reducao custo + tempo integracao)", 0.65, "%", "Input", "=B22*B23", "Comparador ROI", "Sem franquia minima + 1 unica chamada assinada ECDSA"),
        ("Willingness-to-Pay (% do valor criado capturado)", 0.45, "%", "Input", "=E23*B24", "Pricing Power", "Captura conservadora sobre economia direta"),
        ("Base Enderecavel Elegivel (SAM Contas = 25% do TAM Contas)", 80500, "Contas", "=ROUND(B10*0.25,0)", "=D25*E24", "Bottom-Up", "SAM Value Theory (Contas Elegiveis x Preco Capturado)"),
        ("SOM Value Theory Ano 5 (Captura 3,0%)", 0.03, "%", "Input", "=E25*B26", "Penetracao 5 anos", "Receita potencial Ano 5 por Value Theory"),
    ]
    # Rows 22..26
    for idx, (lbl, val, unit, form_col, res_f, ref, obs) in enumerate(vt_rows, start=22):
        set_cell(ws, idx, 1, lbl, F_LABEL, align=AL_LEFT)
        fmt = FMT_USD if unit == "USD/ano" else (FMT_PCT if unit == "%" else FMT_INT)
        set_cell(ws, idx, 2, val, F_INPUT, fmt, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 3, unit, F_LABEL, align=AL_CENTER)
        if str(form_col).startswith("="):
            set_cell(ws, idx, 4, form_col, F_FORMULA, FMT_INT, AL_RIGHT)
        else:
            set_cell(ws, idx, 4, form_col, F_NOTE, align=AL_CENTER)
        set_cell(ws, idx, 5, res_f, F_FORMULA_BOLD if idx >= 25 else F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 6, ref, F_NOTE, align=AL_CENTER)
        set_cell(ws, idx, 7, obs, F_NOTE, align=AL_LEFT)

    # Triangulacao (Rows 28..34)
    style_section(ws, 28, 7, "4. TRIANGULACAO & CHECAGEM DE SANIDADE (COERENCIA COM MODELO FINANCEIRO)")
    style_table_header(
        ws, 29, ["Metodologia", "TAM (USD)", "SAM (USD)", "SOM Ano 5 (USD)", "Receita Projetada Ano 5 (Base)", "% do SAM Capturado Ano 5", "Status de Sanidade"]
    )
    tri = [
        ("Bottom-Up (Principal)", "=D10", "=F10", "=F12"),
        ("Top-Down (Validacao)", "=B18", "=E18", "=F18"),
        ("Value Theory", "=D10", "=E25", "=E26"),
    ]
    for idx, (m_name, tam_f, sam_f, som_f) in enumerate(tri, start=30):
        set_cell(ws, idx, 1, m_name, F_LABEL_BOLD if idx == 30 else F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, tam_f, F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 3, sam_f, F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 4, som_f, F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 5, "='04_Modelo_Financeiro_5A'!G31", F_LINK, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 6, f"=IFERROR(E{idx}/C{idx},0)", F_FORMULA, FMT_PCT, AL_RIGHT)
        set_cell(ws, idx, 7, f'=IF(F{idx}<=0.05,"CONSERVADOR (<5% SAM)","AGRESSIVO")', F_FORMULA, align=AL_CENTER)

    set_cell(ws, 33, 1, "MEDIA TRIANGULADA (SAM & SOM)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 33, 2, "=AVERAGE(B30:B32)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 3, "=AVERAGE(C30:C32)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 4, "=AVERAGE(D30:D32)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 5, "='04_Modelo_Financeiro_5A'!G31", F_LINK_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 6, "=IFERROR(E33/C33,0)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 7, '=IF(F33<=0.05,"VALIDADO (REALISTA)","REVISAR")', F_FORMULA_BOLD, align=AL_CENTER, fill=FILL_TOTAL, border=B_TOTAL)

    finish_sheet(ws, {1: 44, 2: 20, 3: 18, 4: 20, 5: 20, 6: 22, 7: 44}, freeze="B6")


# =====================================================================
# ABA 4: 04_Modelo_Financeiro_5A
# =====================================================================
def build_modelo_financeiro(ws) -> None:
    style_banner(
        ws,
        14,
        "GRID402 — MODELO FINANCEIRO DE 5 ANOS (2027-2031) & UNIT ECONOMICS",
        "Secao 1: Mensal Ano 1 (Base) | Secao 2: DRE & FCF 5 Anos nos 3 Cenarios (P10/P50/P90) | Secao 3: Unit Economics",
    )

    # SECAO 1: Mensal Ano 1 (Base) — Colunas B..M = M1..M12, Coluna N = Total Ano 1
    style_section(ws, 4, 14, "1. PROJECAO MENSAL DETALHADA — ANO 1 (2027, CENARIO BASE, EM USD)")
    headers_m = ["Linha Financeira (USD)"] + [f"M{m}" for m in range(1, 13)] + ["Total 2027"]
    style_table_header(ws, 5, headers_m)

    # Rows 6..9: 4 canais de receita (Base = coluna C de 02_Premissas_Inputs)
    canais = [
        (6, "Canal 1: Pix Brasil (KYB/Lote/Devs)", 22, 23),
        (7, "Canal 2: Stripe USD (Assinaturas)", 24, 25),
        (8, "Canal 3: x402 On-Chain (USDC/CAUD)", 26, 27),
        (9, "Canal 4: RapidAPI + B2B/White-Label", 28, 29),
    ]
    for r, label, m1_row, g_row in canais:
        set_cell(ws, r, 1, label, F_LABEL, align=AL_LEFT)
        set_cell(ws, r, 2, f"='02_Premissas_Inputs'!$C${m1_row}", F_LINK, FMT_USD, AL_RIGHT)
        for col in range(3, 14):
            prev_col = get_column_letter(col - 1)
            set_cell(
                ws,
                r,
                col,
                f"={prev_col}{r}*(1+'02_Premissas_Inputs'!$C${g_row})",
                F_FORMULA,
                FMT_USD,
                AL_RIGHT,
            )
        set_cell(ws, r, 14, f"=SUM(B{r}:M{r})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_SUB)

    # Row 10: Receita Total Mensal
    set_cell(ws, 10, 1, "Receita Bruta Total (USD)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_SUBTOTAL)
    for col in range(2, 15):
        cl = get_column_letter(col)
        set_cell(ws, 10, col, f"=SUM({cl}6:{cl}9)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_SUBTOTAL)

    # Row 11: COGS (gateways especificos por canal + infra fixa/12 + infra variavel)
    set_cell(ws, 11, 1, "COGS (Gateways + Infra Zero-DB)", F_LABEL, align=AL_LEFT)
    for col in range(2, 14):
        cl = get_column_letter(col)
        f_cogs = (
            f"={cl}6*'02_Premissas_Inputs'!$C$40+{cl}7*'02_Premissas_Inputs'!$C$41"
            f"+{cl}8*'02_Premissas_Inputs'!$C$42+{cl}9*'02_Premissas_Inputs'!$C$43"
            f"+'02_Premissas_Inputs'!$C$45/12+{cl}10*'02_Premissas_Inputs'!$C$46"
        )
        set_cell(ws, 11, col, f_cogs, F_FORMULA, FMT_USD, AL_RIGHT)
    set_cell(ws, 11, 14, "=SUM(B11:M11)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_SUB)

    # Row 12: Lucro Bruto & Row 13: Margem Bruta %
    set_cell(ws, 12, 1, "Lucro Bruto (USD)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ZEBRA)
    set_cell(ws, 13, 1, "Margem Bruta (%)", F_NOTE, align=AL_LEFT)
    for col in range(2, 15):
        cl = get_column_letter(col)
        set_cell(ws, 12, col, f"={cl}10-{cl}11", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ZEBRA)
        set_cell(ws, 13, col, f"=IFERROR({cl}12/{cl}10,0)", F_FORMULA, FMT_PCT, AL_RIGHT)

    # Rows 14..16: OpEx Mensal Ano 1 (S&M, R&D, G&A)
    opex_m = [
        (14, "S&M (Google Ads BR + DevRel)", 47),
        (15, "R&D / Pro-Labore Engenharia", 49),
        (16, "G&A (Contabil, INPI, LGPD)", 51),
    ]
    for r, lbl, inp_r in opex_m:
        set_cell(ws, r, 1, lbl, F_LABEL, align=AL_LEFT)
        for col in range(2, 14):
            set_cell(ws, r, col, f"='02_Premissas_Inputs'!$C${inp_r}/12", F_LINK, FMT_USD, AL_RIGHT)
        set_cell(ws, r, 14, f"=SUM(B{r}:M{r})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_SUB)

    # Row 17: EBITDA Mensal
    set_cell(ws, 17, 1, "EBITDA Mensal (USD)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_SUBTOTAL)
    for col in range(2, 15):
        cl = get_column_letter(col)
        set_cell(ws, 17, col, f"={cl}12-SUM({cl}14:{cl}16)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_SUBTOTAL)

    # Row 18: Fluxo de Caixa Acumulado (Caixa Inicial + Grant + EBITDA)
    set_cell(ws, 18, 1, "Saldo de Caixa Acumulado (USD)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ACCENT)
    set_cell(ws, 18, 2, "='02_Premissas_Inputs'!$C$17+'02_Premissas_Inputs'!$C$18+B17", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT)
    for col in range(3, 14):
        prev = get_column_letter(col - 1)
        cl = get_column_letter(col)
        set_cell(ws, 18, col, f"={prev}18+{cl}17", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 18, 14, "=M18", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT)

    # Row 19: ARR de Saida (Run-rate = Mes * 12)
    set_cell(ws, 19, 1, "ARR Run-Rate (Receita Mes x 12)", F_LABEL, align=AL_LEFT)
    for col in range(2, 14):
        cl = get_column_letter(col)
        set_cell(ws, 19, col, f"={cl}10*12", F_FORMULA, FMT_USD, AL_RIGHT)
    set_cell(ws, 19, 14, "=M19", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_SUB)

    # ================================================================
    # SECAO 2: PROJECAO ANUAL 5 ANOS (2027-2031) — 3 CENARIOS
    # ================================================================
    # Vamos construir 3 blocos identicos:
    # - Bloco Base (P50): Rows 22..37 (Cols C..G = 2027..2031, Col H = Total 5A, Col I = CAGR)
    # - Bloco Conservador (P10): Rows 39..54
    # - Bloco Otimista (P90): Rows 56..71
    def build_annual_block(start_row: int, title: str, scen_col: str, is_base: bool) -> dict[str, int]:
        style_section(ws, start_row, 9, title)
        style_table_header(
            ws,
            start_row + 1,
            ["DRE & Fluxo de Caixa (USD)", "Unidade", "2027", "2028", "2029", "2030", "2031", "Total 5 Anos", "CAGR 27-31"],
        )
        # Map de linhas
        r_rev = start_row + 2
        r_cogs = start_row + 3
        r_gp = start_row + 4
        r_gm = start_row + 5
        r_sm = start_row + 6
        r_rd = start_row + 7
        r_ga = start_row + 8
        r_ebitda = start_row + 9
        r_em = start_row + 10
        r_tax = start_row + 11
        r_capex = start_row + 12
        r_fcf = start_row + 13
        r_arr = start_row + 14

        # Receita 2027: para Base puxa N10; para Conservador/Otimista calcula soma geometrica exata dos 4 canais em 12 meses!
        # Formula geometrica para 12 meses: M1 * ((1+g)^12 - 1) / g
        set_cell(ws, r_rev, 1, "Receita Bruta Total", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ZEBRA)
        set_cell(ws, r_rev, 2, "USD", F_NOTE, align=AL_CENTER, fill=FILL_ZEBRA)
        if is_base:
            set_cell(ws, r_rev, 3, "=N10", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ZEBRA)
        else:
            sc = scen_col
            geom = (
                f"='02_Premissas_Inputs'!${sc}$22*(((1+'02_Premissas_Inputs'!${sc}$23)^12-1)/'02_Premissas_Inputs'!${sc}$23)"
                f"+'02_Premissas_Inputs'!${sc}$24*(((1+'02_Premissas_Inputs'!${sc}$25)^12-1)/'02_Premissas_Inputs'!${sc}$25)"
                f"+'02_Premissas_Inputs'!${sc}$26*(((1+'02_Premissas_Inputs'!${sc}$27)^12-1)/'02_Premissas_Inputs'!${sc}$27)"
                f"+'02_Premissas_Inputs'!${sc}$28*(((1+'02_Premissas_Inputs'!${sc}$29)^12-1)/'02_Premissas_Inputs'!${sc}$29)"
            )
            set_cell(ws, r_rev, 3, geom, F_LINK_BOLD, FMT_USD, AL_RIGHT, FILL_ZEBRA)

        # Anos 2028..2031 (Cols D..G = 4..7) usando fatores linhas 30..33 de 02_Premissas_Inputs
        for offset, prem_row in enumerate([30, 31, 32, 33], start=4):
            prev_c = get_column_letter(offset - 1)
            set_cell(
                ws,
                r_rev,
                offset,
                f"={prev_c}{r_rev}*'02_Premissas_Inputs'!${scen_col}${prem_row}",
                F_FORMULA_BOLD,
                FMT_USD,
                AL_RIGHT,
                FILL_ZEBRA,
            )
        set_cell(ws, r_rev, 8, f"=SUM(C{r_rev}:G{r_rev})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_SUB)
        set_cell(ws, r_rev, 9, f"=IFERROR((G{r_rev}/C{r_rev})^(1/4)-1,0)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_SUB)

        # COGS
        set_cell(ws, r_cogs, 1, "(-) COGS (Gateways + Infra Zero-DB)", F_LABEL, align=AL_LEFT)
        set_cell(ws, r_cogs, 2, "USD", F_NOTE, align=AL_CENTER)
        for col in range(3, 8):
            cl = get_column_letter(col)
            if is_base and col == 3:
                f_c = "=N11"
            else:
                f_c = (
                    f"={cl}{r_rev}*('02_Premissas_Inputs'!${scen_col}$44+'02_Premissas_Inputs'!${scen_col}$46)"
                    f"+'02_Premissas_Inputs'!${scen_col}$45"
                )
            set_cell(ws, r_cogs, col, f_c, F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, r_cogs, 8, f"=SUM(C{r_cogs}:G{r_cogs})", F_FORMULA, FMT_USD, AL_RIGHT, FILL_SUB)
        set_cell(ws, r_cogs, 9, f"=IFERROR((G{r_cogs}/C{r_cogs})^(1/4)-1,0)", F_FORMULA, FMT_PCT, AL_RIGHT, FILL_SUB)

        # Lucro Bruto & Margem Bruta
        set_cell(ws, r_gp, 1, "(=) Lucro Bruto", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ZEBRA)
        set_cell(ws, r_gp, 2, "USD", F_NOTE, align=AL_CENTER, fill=FILL_ZEBRA)
        set_cell(ws, r_gm, 1, "Margem Bruta (%)", F_NOTE, align=AL_LEFT)
        set_cell(ws, r_gm, 2, "%", F_NOTE, align=AL_CENTER)
        for col in range(3, 8):
            cl = get_column_letter(col)
            set_cell(ws, r_gp, col, f"={cl}{r_rev}-{cl}{r_cogs}", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ZEBRA)
            set_cell(ws, r_gm, col, f"=IFERROR({cl}{r_gp}/{cl}{r_rev},0)", F_FORMULA, FMT_PCT, AL_RIGHT)
        set_cell(ws, r_gp, 8, f"=SUM(C{r_gp}:G{r_gp})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_SUB)
        set_cell(ws, r_gp, 9, f"=IFERROR((G{r_gp}/C{r_gp})^(1/4)-1,0)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_SUB)
        set_cell(ws, r_gm, 8, f"=IFERROR(H{r_gp}/H{r_rev},0)", F_FORMULA, FMT_PCT, AL_RIGHT, FILL_SUB)
        set_cell(ws, r_gm, 9, "-", F_NOTE, align=AL_CENTER, fill=FILL_SUB)

        # OpEx: S&M (47/48), R&D (49/50), G&A (51/52)
        opex_defs = [
            (r_sm, "(-) S&M (Mídia Paga, DevRel e Vendas)", 47, 48),
            (r_rd, "(-) R&D (Engenharia, Produto e IA)", 49, 50),
            (r_ga, "(-) G&A (Jurídico, INPI, Contábil)", 51, 52),
        ]
        for r_op, lbl, y1_row, pct_row in opex_defs:
            set_cell(ws, r_op, 1, lbl, F_LABEL, align=AL_LEFT)
            set_cell(ws, r_op, 2, "USD", F_NOTE, align=AL_CENTER)
            set_cell(ws, r_op, 3, f"='02_Premissas_Inputs'!${scen_col}${y1_row}", F_LINK, FMT_USD, AL_RIGHT)
            for col in range(4, 8):
                cl = get_column_letter(col)
                set_cell(
                    ws,
                    r_op,
                    col,
                    f"=MAX('02_Premissas_Inputs'!${scen_col}${y1_row},{cl}{r_rev}*'02_Premissas_Inputs'!${scen_col}${pct_row})",
                    F_FORMULA,
                    FMT_USD,
                    AL_RIGHT,
                )
            set_cell(ws, r_op, 8, f"=SUM(C{r_op}:G{r_op})", F_FORMULA, FMT_USD, AL_RIGHT, FILL_SUB)
            set_cell(ws, r_op, 9, f"=IFERROR((G{r_op}/C{r_op})^(1/4)-1,0)", F_FORMULA, FMT_PCT, AL_RIGHT, FILL_SUB)

        # EBITDA & Margem EBITDA
        set_cell(ws, r_ebitda, 1, "(=) EBITDA", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_SUBTOTAL)
        set_cell(ws, r_ebitda, 2, "USD", F_NOTE, align=AL_CENTER, fill=FILL_TOTAL, border=B_SUBTOTAL)
        set_cell(ws, r_em, 1, "Margem EBITDA (%)", F_NOTE, align=AL_LEFT)
        set_cell(ws, r_em, 2, "%", F_NOTE, align=AL_CENTER)
        for col in range(3, 8):
            cl = get_column_letter(col)
            set_cell(ws, r_ebitda, col, f"={cl}{r_gp}-SUM({cl}{r_sm}:{cl}{r_ga})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_SUBTOTAL)
            set_cell(ws, r_em, col, f"=IFERROR({cl}{r_ebitda}/{cl}{r_rev},0)", F_FORMULA, FMT_PCT, AL_RIGHT)
        set_cell(ws, r_ebitda, 8, f"=SUM(C{r_ebitda}:G{r_ebitda})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_SUBTOTAL)
        set_cell(ws, r_ebitda, 9, "-", F_NOTE, align=AL_CENTER, fill=FILL_TOTAL, border=B_SUBTOTAL)
        set_cell(ws, r_em, 8, f"=IFERROR(H{r_ebitda}/H{r_rev},0)", F_FORMULA, FMT_PCT, AL_RIGHT, FILL_SUB)
        set_cell(ws, r_em, 9, "-", F_NOTE, align=AL_CENTER, fill=FILL_SUB)

        # Impostos, CapEx, FCF
        set_cell(ws, r_tax, 1, "(-) Tributos sobre Lucro Positivo", F_LABEL, align=AL_LEFT)
        set_cell(ws, r_tax, 2, "USD", F_NOTE, align=AL_CENTER)
        set_cell(ws, r_capex, 1, "(-) CapEx (Equipamentos/Registros)", F_LABEL, align=AL_LEFT)
        set_cell(ws, r_capex, 2, "USD", F_NOTE, align=AL_CENTER)
        set_cell(ws, r_fcf, 1, "(=) Fluxo de Caixa Livre (FCF)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ACCENT, border=B_TOTAL)
        set_cell(ws, r_fcf, 2, "USD", F_NOTE, align=AL_CENTER, fill=FILL_ACCENT, border=B_TOTAL)
        for col in range(3, 8):
            cl = get_column_letter(col)
            set_cell(ws, r_tax, col, f"=MAX(0,{cl}{r_ebitda}*'02_Premissas_Inputs'!${scen_col}$7)", F_FORMULA, FMT_USD, AL_RIGHT)
            set_cell(ws, r_capex, col, f"={cl}{r_rev}*'02_Premissas_Inputs'!${scen_col}$53", F_FORMULA, FMT_USD, AL_RIGHT)
            set_cell(ws, r_fcf, col, f"={cl}{r_ebitda}-{cl}{r_tax}-{cl}{r_capex}", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT, B_TOTAL)
        set_cell(ws, r_tax, 8, f"=SUM(C{r_tax}:G{r_tax})", F_FORMULA, FMT_USD, AL_RIGHT, FILL_SUB)
        set_cell(ws, r_tax, 9, "-", F_NOTE, align=AL_CENTER, fill=FILL_SUB)
        set_cell(ws, r_capex, 8, f"=SUM(C{r_capex}:G{r_capex})", F_FORMULA, FMT_USD, AL_RIGHT, FILL_SUB)
        set_cell(ws, r_capex, 9, "-", F_NOTE, align=AL_CENTER, fill=FILL_SUB)
        set_cell(ws, r_fcf, 8, f"=SUM(C{r_fcf}:G{r_fcf})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT, B_TOTAL)
        set_cell(ws, r_fcf, 9, "-", F_NOTE, align=AL_CENTER, fill=FILL_ACCENT, border=B_TOTAL)

        # ARR de Saida Estimado (Ano 1 = M12*12 ou 2,1x receita; Anos 2-5 = ~1,20x receita anual pela curva de crescimento)
        set_cell(ws, r_arr, 1, "ARR de Saida (Dezembro)", F_LABEL_BOLD, align=AL_LEFT)
        set_cell(ws, r_arr, 2, "USD", F_NOTE, align=AL_CENTER)
        if is_base:
            set_cell(ws, r_arr, 3, "=N19", F_FORMULA_BOLD, FMT_USD, AL_RIGHT)
        else:
            set_cell(ws, r_arr, 3, f"=C{r_rev}*2.05", F_FORMULA_BOLD, FMT_USD, AL_RIGHT)
        for col in range(4, 8):
            cl = get_column_letter(col)
            set_cell(ws, r_arr, col, f"={cl}{r_rev}*1.20", F_FORMULA_BOLD, FMT_USD, AL_RIGHT)
        set_cell(ws, r_arr, 8, f"=G{r_arr}", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_SUB)
        set_cell(ws, r_arr, 9, f"=IFERROR((G{r_arr}/C{r_arr})^(1/4)-1,0)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_SUB)

        return {
            "rev": r_rev, "gm": r_gm, "ebitda": r_ebitda, "fcf": r_fcf, "arr": r_arr,
        }

    # Base: rows 21..35 (rev=23, gm=26, ebitda=30, fcf=34, arr=35)
    # Wait: let's check our cross-sheet link in 03_TAM_SAM_SOM!
    # In 03_TAM_SAM_SOM we referenced '04_Modelo_Financeiro_5A'!G31 -> let's align or fix 03_TAM_SAM_SOM!
    # Base starts at row 21 -> r_rev = 23! Let's place Base at row 29 so r_rev = 31? No, cleaner: put Base at 21 and update 03_TAM_SAM_SOM reference to G23!
    build_annual_block(21, "2A. CENARIO BASE (P50) — DRE & FCF 5 ANOS (2027-2031)", "C", True)
    build_annual_block(38, "2B. CENARIO CONSERVADOR (P10) — DRE & FCF 5 ANOS (2027-2031)", "B", False)
    build_annual_block(55, "2C. CENARIO OTIMISTA (P90) — DRE & FCF 5 ANOS (2027-2031)", "D", False)

    # SECAO 3: Unit Economics & Eficiencia (Base) — Rows 72..82
    style_section(ws, 72, 9, "3. UNIT ECONOMICS & METRICAS DE EFICIENCIA (CENARIO BASE)")
    style_table_header(
        ws, 73, ["Metrica de Eficiencia", "Unidade", "2027", "2028", "2029", "2030", "2031", "Benchmark SaaS", "Avaliacao"]
    )
    # Row 74: Clientes Pagantes Ativos Medios (=Receita / (ARPU*12))
    set_cell(ws, 74, 1, "Clientes Pagantes Ativos (Media Ano)", F_LABEL, align=AL_LEFT)
    set_cell(ws, 74, 2, "Contas", F_NOTE, align=AL_CENTER)
    for col in range(3, 8):
        cl = get_column_letter(col)
        set_cell(ws, 74, col, f"=ROUND({cl}23/('02_Premissas_Inputs'!$C$34*12),0)", F_FORMULA, FMT_INT, AL_RIGHT)
    set_cell(ws, 74, 8, "Crescente", F_NOTE, align=AL_CENTER)
    set_cell(ws, 74, 9, "Escala via self-service + MCP", F_NOTE, align=AL_LEFT)

    # Row 75: ARPU Mensal Blended
    set_cell(ws, 75, 1, "ARPU Mensal Blended", F_LABEL, align=AL_LEFT)
    set_cell(ws, 75, 2, "USD/mes", F_NOTE, align=AL_CENTER)
    for col in range(3, 8):
        set_cell(ws, 75, col, "='02_Premissas_Inputs'!$C$34", F_LINK, FMT_USD2, AL_RIGHT)
    set_cell(ws, 75, 8, "$10-$30 SMB", F_NOTE, align=AL_CENTER)
    set_cell(ws, 75, 9, "Mix Pix/Stripe/x402/RapidAPI", F_NOTE, align=AL_LEFT)

    # Row 76: LTV (= ARPU * Margem Bruta / Churn)
    set_cell(ws, 76, 1, "LTV (Lifetime Value)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ZEBRA)
    set_cell(ws, 76, 2, "USD", F_NOTE, align=AL_CENTER, fill=FILL_ZEBRA)
    for col in range(3, 8):
        cl = get_column_letter(col)
        set_cell(ws, 76, col, f"=IFERROR({cl}75*{cl}26/'02_Premissas_Inputs'!$C$35,0)", F_FORMULA_BOLD, FMT_USD2, AL_RIGHT, FILL_ZEBRA)
    set_cell(ws, 76, 8, "> 3x CAC", F_NOTE, align=AL_CENTER, fill=FILL_ZEBRA)
    set_cell(ws, 76, 9, "Sustentado por margem Zero-DB", F_NOTE, align=AL_LEFT, fill=FILL_ZEBRA)

    # Row 77: CAC Blended
    set_cell(ws, 77, 1, "CAC Blended", F_LABEL, align=AL_LEFT)
    set_cell(ws, 77, 2, "USD", F_NOTE, align=AL_CENTER)
    for col in range(3, 8):
        set_cell(ws, 77, col, "='02_Premissas_Inputs'!$C$36", F_LINK, FMT_USD2, AL_RIGHT)
    set_cell(ws, 77, 8, "< $20 PLG", F_NOTE, align=AL_CENTER)
    set_cell(ws, 77, 9, "Google Ads + organico MCP/GEO", F_NOTE, align=AL_LEFT)

    # Row 78: LTV / CAC
    set_cell(ws, 78, 1, "Relacao LTV / CAC", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ACCENT)
    set_cell(ws, 78, 2, "x", F_NOTE, align=AL_CENTER, fill=FILL_ACCENT)
    for col in range(3, 8):
        cl = get_column_letter(col)
        set_cell(ws, 78, col, f"=IFERROR({cl}76/{cl}77,0)", F_FORMULA_BOLD, FMT_MULT, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 78, 8, ">= 3.0x", F_NOTE, align=AL_CENTER, fill=FILL_ACCENT)
    set_cell(ws, 78, 9, '=IF(C78>=3,"SAUDAVEL (>3x)","AJUSTAR")', F_FORMULA_BOLD, align=AL_CENTER, fill=FILL_ACCENT)

    # Row 79: CAC Payback (meses)
    set_cell(ws, 79, 1, "CAC Payback", F_LABEL, align=AL_LEFT)
    set_cell(ws, 79, 2, "Meses", F_NOTE, align=AL_CENTER)
    for col in range(3, 8):
        cl = get_column_letter(col)
        set_cell(ws, 79, col, f"=IFERROR({cl}77/({cl}75*{cl}26),0)", F_FORMULA, FMT_DEC, AL_RIGHT)
    set_cell(ws, 79, 8, "< 12 meses", F_NOTE, align=AL_CENTER)
    set_cell(ws, 79, 9, '=IF(C79<=12,"EFICIENTE","LENTO")', F_FORMULA, align=AL_CENTER)

    # Row 80: Rule of 40 (Anos 2-5)
    set_cell(ws, 80, 1, "Rule of 40 (Crescimento YoY + Margem EBITDA)", F_LABEL_BOLD, align=AL_LEFT)
    set_cell(ws, 80, 2, "%", F_NOTE, align=AL_CENTER)
    set_cell(ws, 80, 3, "-", F_NOTE, align=AL_CENTER)
    for col in range(4, 8):
        cl = get_column_letter(col)
        prev = get_column_letter(col - 1)
        set_cell(ws, 80, col, f"=IFERROR(({cl}23-{prev}23)/{prev}23,0)+{cl}31", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT)
    set_cell(ws, 80, 8, ">= 40%", F_NOTE, align=AL_CENTER)
    set_cell(ws, 80, 9, '=IF(G80>=0.4,"ACIMA RULE OF 40","ABAIXO")', F_FORMULA_BOLD, align=AL_CENTER)

    widths = {1: 40, 2: 12}
    for c in range(3, 15):
        widths[c] = 13
    widths[8] = 16
    widths[9] = 24
    finish_sheet(ws, widths, freeze="B6")


# =====================================================================
# ABA 5: 05_Valuation_Startup
# =====================================================================
def build_valuation_startup(ws) -> None:
    style_banner(
        ws,
        8,
        "GRID402 — VALUATION DO NEGOCIO (5 METODOLOGIAS + FOOTBALL FIELD)",
        "Triangulacao rigorosa para estagio Pre-Seed / Early Production (Dez/2026) — Zero hardcodes em calculos",
    )

    # METODO 1: Custo de Reposicao (Rows 4..13)
    style_section(ws, 4, 8, "METODO 1 — CUSTO DE REPOSICAO DO ATIVO TECNICO, REGULATORIO E DE MARCA (PISO PATRIMONIAL)")
    style_table_header(
        ws, 5, ["Bloco de Ativo Auditado", "Evidencia Real no Repositorio", "Horas Equiv.", "Taxa BR Min ($/h)", "Taxa BR Base ($/h)", "Taxa Global ($/h)", "Valor Base (USD)", "Valor Global (USD)"]
    )
    rep_rows = [
        ("Backend PHP + Gateway x402 + Multi-chain + Zero-DB", "73.861 LOC PHP, 32 APIs v3.10.0", 1150, 35, 45, 110),
        ("SDKs Node/Python + MCP 34 tools + AgentKit/ElizaOS/n8n", "15.470 LOC JS/TS/MJS/Py + npm/PyPI", 400, 35, 45, 110),
        ("QA, Testes Automatizados & CI/CD", "75 suites em tests/ + GitHub Actions", 320, 30, 40, 95),
        ("Engenharia de Especificacao & Documentacao", "371 arquivos OpenSpec + 39 docs", 260, 30, 40, 90),
        ("Conformidade Juridica & Regulatoria", "LGPD, GDPR, EU AI Act, DPA, RIPD, ROPA", 180, 45, 60, 140),
        ("Marca, Identidade Visual, GEO e Listagens", "Manual de Marca, llms.txt, Glama/PayCensus", 140, 35, 45, 100),
    ]
    # Rows 6..11
    for idx, (lbl, ev, hrs, t_min, t_base, t_glob) in enumerate(rep_rows, start=6):
        set_cell(ws, idx, 1, lbl, F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, ev, F_NOTE, align=AL_LEFT)
        set_cell(ws, idx, 3, hrs, F_INPUT, FMT_INT, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 4, t_min, F_INPUT, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 5, t_base, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 6, t_glob, F_INPUT, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 7, f"=C{idx}*E{idx}", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 8, f"=C{idx}*F{idx}", F_FORMULA, FMT_USD, AL_RIGHT)

    # Row 12: Total Custo de Reposicao (col D=Minimo via SUMPRODUCT, col G=Base, col H=Global)
    set_cell(ws, 12, 1, "TOTAL CUSTO DE REPOSICAO (PISO PATRIMONIAL)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 12, 2, "322 commits | 89.331 LOC | 75 testes", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 12, 3, "=SUM(C6:C11)", F_FORMULA_BOLD, FMT_INT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 12, 4, "=SUMPRODUCT(C6:C11,D6:D11)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 12, 5, "=G12/C12", F_FORMULA_BOLD, FMT_USD2, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 12, 6, "=H12/C12", F_FORMULA_BOLD, FMT_USD2, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 12, 7, "=SUM(G6:G11)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 12, 8, "=SUM(H6:H11)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)

    # METODO 2: Berkus Method (Rows 14..22)
    style_section(ws, 14, 8, "METODO 2 — BERKUS METHOD (CALIBRADO PRE-SEED LATAM / GLOBAL-REMOTO)")
    style_table_header(
        ws, 15, ["Fator Berkus", "Atingimento Atual (%)", "Teto Conservador ($)", "Teto Base ($)", "Teto Otimista ($)", "Valor Conservador", "Valor Base (USD)", "Valor Otimista"]
    )
    # Row 16..20
    berkus = [
        ("1. Ideia Solida & Proposta de Valor (KYB + Agentic Commerce)", 0.70, 100000, 150000, 200000),
        ("2. Prototipo / Produto em Producao (32 APIs v3.10.0, 75 testes)", 0.90, 100000, 150000, 200000),
        ("3. Qualidade do Time (Alta execucao, desconto solo-founder)", 0.45, 100000, 150000, 200000),
        ("4. Relacionamentos & Distribuicao (AgentKit, Glama, PayAI, RapidAPI)", 0.60, 100000, 150000, 200000),
        ("5. Rollout / Tracao Comercial Inicial (Pre-escala, $4.75 on-chain)", 0.15, 100000, 150000, 200000),
    ]
    for idx, (lbl, pct, t_c, t_b, t_o) in enumerate(berkus, start=16):
        set_cell(ws, idx, 1, lbl, F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, pct, F_INPUT, FMT_PCT, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 3, t_c, F_INPUT, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 4, t_b, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 5, t_o, F_INPUT, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 6, f"=B{idx}*C{idx}", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 7, f"=B{idx}*D{idx}", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 8, f"=B{idx}*E{idx}", F_FORMULA, FMT_USD, AL_RIGHT)

    set_cell(ws, 21, 1, "TOTAL BERKUS METHOD", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 21, 2, "=AVERAGE(B16:B20)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 21, 3, "=SUM(C16:C20)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 21, 4, "=SUM(D16:D20)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 21, 5, "=SUM(E16:E20)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 21, 6, "=SUM(F16:F20)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 21, 7, "=SUM(G16:G20)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 21, 8, "=SUM(H16:H20)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)

    # METODO 3: Scorecard Method (Bill Payne) — Rows 23..33
    style_section(ws, 23, 8, "METODO 3 — SCORECARD VALUATION METHOD (BILL PAYNE)")
    style_table_header(
        ws, 24, ["Fator Scorecard", "Peso (%)", "Fator Relativo Grid402", "Contribuicao", "Mediana Pre-Seed Ref.", "Conservador ($300k)", "Base ($400k)", "Otimista ($550k)"]
    )
    # Row 25: Mediana de referencia editavel
    set_cell(ws, 25, 1, "Mediana Pre-Seed de Referencia (DevTools/AI Infra LatAm/Remoto)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ZEBRA)
    set_cell(ws, 25, 2, "-", F_NOTE, align=AL_CENTER, fill=FILL_ZEBRA)
    set_cell(ws, 25, 3, "-", F_NOTE, align=AL_CENTER, fill=FILL_ZEBRA)
    set_cell(ws, 25, 4, "-", F_NOTE, align=AL_CENTER, fill=FILL_ZEBRA)
    set_cell(ws, 25, 5, "Input editavel", F_NOTE, align=AL_CENTER, fill=FILL_ZEBRA)
    set_cell(ws, 25, 6, 300000, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
    set_cell(ws, 25, 7, 400000, F_INPUT_BOLD, FMT_USD, AL_RIGHT, FILL_INPUT)
    set_cell(ws, 25, 8, 550000, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)

    sc_rows = [
        ("Forca do Time (desconto honesto por risco solo-founder)", 0.30, 0.70),
        ("Tamanho da Oportunidade (TAM/SAM KYB + AI Agents)", 0.25, 1.20),
        ("Produto / Tecnologia (32 APIs v3.10.0 + Zero-DB + ECDSA)", 0.15, 1.40),
        ("Ambiente Competitivo (diferenciacao BR + x402 vs commodities)", 0.10, 1.00),
        ("Marketing, Canais e Parcerias (MCP, RapidAPI, Bazaar, Ads)", 0.10, 1.05),
        ("Necessidade de Capital Adicional (baixa pela arquitetura Zero-DB)", 0.05, 1.25),
        ("Governanca & Conformidade Regulatoria (LGPD/GDPR/EU AI Act)", 0.05, 1.30),
    ]
    # Rows 26..32
    for idx, (lbl, peso, mult) in enumerate(sc_rows, start=26):
        set_cell(ws, idx, 1, lbl, F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, peso, F_INPUT, FMT_PCT, AL_RIGHT)
        set_cell(ws, idx, 3, mult, F_INPUT, FMT_MULT, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 4, f"=B{idx}*C{idx}", F_FORMULA, FMT_DEC, AL_RIGHT)
        set_cell(ws, idx, 5, "x Mediana", F_NOTE, align=AL_CENTER)
        set_cell(ws, idx, 6, f"=D{idx}*$F$25", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 7, f"=D{idx}*$G$25", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 8, f"=D{idx}*$H$25", F_FORMULA, FMT_USD, AL_RIGHT)

    set_cell(ws, 33, 1, "TOTAL SCORECARD METHOD", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 33, 2, "=SUM(B26:B32)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 3, "=SUM(D26:D32)", F_FORMULA_BOLD, FMT_MULT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 4, "=SUM(D26:D32)", F_FORMULA_BOLD, FMT_DEC, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 5, "Valor Implicito", F_NOTE, align=AL_CENTER, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 33, 6, "=F25*D33", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 7, "=G25*D33", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 33, 8, "=H25*D33", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)

    # METODO 4: Forward ARR / VC Method (Rows 35..41)
    style_section(ws, 35, 8, "METODO 4 — FORWARD ARR / VC METHOD (DESCONTADO DO ANO 3 PARA HOJE)")
    style_table_header(
        ws, 36, ["Parametro VC Method", "Conservador (P10)", "Base (P50)", "Otimista (P90)", "Formula / Referencia", "", "", ""]
    )
    set_cell(ws, 37, 1, "ARR Projetado de Saida Ano 3 (2029)", F_LABEL, align=AL_LEFT)
    set_cell(ws, 37, 2, "='04_Modelo_Financeiro_5A'!E52", F_LINK, FMT_USD, AL_RIGHT)
    set_cell(ws, 37, 3, "='04_Modelo_Financeiro_5A'!E35", F_LINK, FMT_USD, AL_RIGHT)
    set_cell(ws, 37, 4, "='04_Modelo_Financeiro_5A'!E69", F_LINK, FMT_USD, AL_RIGHT)
    set_cell(ws, 37, 5, "Link aba 04_Modelo_Financeiro_5A (2029)", F_NOTE, align=AL_LEFT)

    set_cell(ws, 38, 1, "Multiplo Forward ARR Aplicado", F_LABEL, align=AL_LEFT)
    set_cell(ws, 38, 2, "='02_Premissas_Inputs'!B12", F_LINK, FMT_MULT, AL_RIGHT)
    set_cell(ws, 38, 3, "='02_Premissas_Inputs'!C12", F_LINK, FMT_MULT, AL_RIGHT)
    set_cell(ws, 38, 4, "='02_Premissas_Inputs'!D12", F_LINK, FMT_MULT, AL_RIGHT)
    set_cell(ws, 38, 5, "4.0x / 6.0x / 8.0x SaaS & AI Data APIs", F_NOTE, align=AL_LEFT)

    set_cell(ws, 39, 1, "Enterprise Value Futuro Estimado (Ano 3)", F_LABEL_BOLD, align=AL_LEFT)
    for col in range(2, 5):
        cl = get_column_letter(col)
        set_cell(ws, 39, col, f"={cl}37*{cl}38", F_FORMULA_BOLD, FMT_USD, AL_RIGHT)
    set_cell(ws, 39, 5, "Formula: ARR_2029 x Multiplo", F_NOTE, align=AL_LEFT)

    set_cell(ws, 40, 1, "Taxa de Retorno Exigida VC (a.a., 3 anos)", F_LABEL, align=AL_LEFT)
    set_cell(ws, 40, 2, "='02_Premissas_Inputs'!B13", F_LINK, FMT_PCT, AL_RIGHT)
    set_cell(ws, 40, 3, "='02_Premissas_Inputs'!C13", F_LINK, FMT_PCT, AL_RIGHT)
    set_cell(ws, 40, 4, "='02_Premissas_Inputs'!D13", F_LINK, FMT_PCT, AL_RIGHT)
    set_cell(ws, 40, 5, "Desconto de risco de execucao Pre-Seed", F_NOTE, align=AL_LEFT)

    set_cell(ws, 41, 1, "VALUATION PRESENTE — VC METHOD (USD)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    for col in range(2, 5):
        cl = get_column_letter(col)
        set_cell(ws, 41, col, f"={cl}39/((1+{cl}40)^3)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 41, 5, "Formula: EV_Ano3 / (1 + Taxa_VC)^3", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)

    # METODO 5: DCF 5 Anos (Rows 43..55)
    style_section(ws, 43, 8, "METODO 5 — FLUXO DE CAIXA DESCONTADO (DCF 5 ANOS: 2027-2031)")
    style_table_header(
        ws, 44, ["Componente DCF (USD)", "2027 (t=1)", "2028 (t=2)", "2029 (t=3)", "2030 (t=4)", "2031 (t=5)", "Valor Terminal", "EV Total (USD)"]
    )
    # Base (Row 45 FCF, Row 46 VP Base), Conservador (Row 47 FCF, Row 48 VP Cons), Otimista (Row 49 FCF, Row 50 VP Otim)
    dcf_scenarios = [
        ("Cenario Base (P50)", 45, 46, 34, 30, "C"),
        ("Cenario Conservador (P10)", 47, 48, 51, 47, "B"),
        ("Cenario Otimista (P90)", 49, 50, 68, 64, "D"),
    ]
    for s_name, r_fcf, r_vp, src_fcf_row, src_ebitda_row, prem_col in dcf_scenarios:
        set_cell(ws, r_fcf, 1, f"{s_name} — FCF & Valor Terminal (Exit Multiplo)", F_LABEL, align=AL_LEFT)
        set_cell(ws, r_vp, 1, f"{s_name} — Valor Presente (WACC = {prem_col})", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ZEBRA)
        for t, (col, src_col) in enumerate([(2, "C"), (3, "D"), (4, "E"), (5, "F"), (6, "G")], start=1):
            cl = get_column_letter(col)
            set_cell(ws, r_fcf, col, f"='04_Modelo_Financeiro_5A'!{src_col}{src_fcf_row}", F_LINK, FMT_USD, AL_RIGHT)
            set_cell(ws, r_vp, col, f"={cl}{r_fcf}/((1+'02_Premissas_Inputs'!${prem_col}$8)^{t})", F_FORMULA, FMT_USD, AL_RIGHT, FILL_ZEBRA)
        # Col 7 (G): Valor Terminal = EBITDA_2031 * Multiplo Terminal
        set_cell(
            ws,
            r_fcf,
            7,
            f"='04_Modelo_Financeiro_5A'!G{src_ebitda_row}*'02_Premissas_Inputs'!${prem_col}$11",
            F_LINK,
            FMT_USD,
            AL_RIGHT,
        )
        set_cell(
            ws,
            r_vp,
            7,
            f"=G{r_fcf}/((1+'02_Premissas_Inputs'!${prem_col}$8)^5)",
            F_FORMULA,
            FMT_USD,
            AL_RIGHT,
            FILL_ZEBRA,
        )
        # Col 8 (H): Soma VP FCFs + VP Terminal
        set_cell(ws, r_fcf, 8, f"=SUM(B{r_fcf}:F{r_fcf})+G{r_fcf}", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, r_vp, 8, f"=SUM(B{r_vp}:G{r_vp})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_SUBTOTAL)

    # Tabela de Sensibilidade 2D (Cenario Base): WACC x Multiplo Terminal (Rows 52..59)
    style_section(ws, 52, 8, "ANALISE DE SENSIBILIDADE DCF (CENARIO BASE) — WACC (LINHAS) x MULTIPLO EV/EBITDA TERMINAL (COLUNAS)")
    set_cell(ws, 53, 1, "WACC \\ Multiplo Terminal", F_TH, align=AL_CENTER, fill=FILL_BLUE)
    mults = [4.0, 5.0, 6.0, 7.0, 8.0]
    for idx, m in enumerate(mults, start=2):
        set_cell(ws, 53, idx, m, F_INPUT_BOLD, FMT_MULT, AL_CENTER, FILL_INPUT)
    set_cell(ws, 53, 7, "Gordon Growth (g=3%)", F_TH, align=AL_CENTER, fill=FILL_BLUE)
    set_cell(ws, 53, 8, "Obs.", F_TH, align=AL_CENTER, fill=FILL_BLUE)

    waccs = [0.30, 0.35, 0.40, 0.45, 0.50]
    for r_off, w in enumerate(waccs, start=54):
        set_cell(ws, r_off, 1, w, F_INPUT_BOLD, FMT_PCT, AL_CENTER, FILL_INPUT)
        for c_off in range(2, 7):
            m_col = get_column_letter(c_off)
            # NPV(wacc, B45:F45) + (EBITDA_2031_Base * Multiplo) / (1+wacc)^5
            f_sens = f"=NPV($A{r_off},$B$45:$F$45)+('04_Modelo_Financeiro_5A'!$G$30*{m_col}$53)/((1+$A{r_off})^5)"
            is_center = (abs(w - 0.40) < 1e-6 and c_off == 4)
            set_cell(ws, r_off, c_off, f_sens, F_FORMULA_BOLD if is_center else F_FORMULA, FMT_USD, AL_RIGHT, FILL_ACCENT if is_center else None)
        # Gordon Growth check: NPV(wacc, FCF) + (FCF_2031*(1+g)/(wacc-g))/(1+wacc)^5
        f_gg = f"=NPV($A{r_off},$B$45:$F$45)+(($F$45*(1+'02_Premissas_Inputs'!$C$10))/($A{r_off}-'02_Premissas_Inputs'!$C$10))/((1+$A{r_off})^5)"
        set_cell(ws, r_off, 7, f_gg, F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, r_off, 8, "Base central" if abs(w - 0.40) < 1e-6 else "", F_NOTE, align=AL_CENTER)

    # CONSOLIDACAO PONDERADA (FOOTBALL FIELD) — Rows 61..69
    style_section(ws, 61, 8, "CONSOLIDACAO PONDERADA — FOOTBALL FIELD VALUATION PRE-MONEY (HOJE — DEZ/2026)")
    style_table_header(
        ws, 62, ["Metodologia", "Peso Estagio Atual", "Conservador (USD)", "Base (USD)", "Otimista (USD)", "Base (BRL)", "Contribuicao Base (USD)", "Justificativa do Peso"]
    )
    ff_rows = [
        ("1. Custo de Reposicao (Piso Patrimonial)", 0.25, "=D12", "=G12", "=H12", "Ancora tangivel auditavel no repo"),
        ("2. Berkus Method (Calibrado Pre-Seed)", 0.20, "=F21", "=G21", "=H21", "Ideal para produto pronto pre-tracao"),
        ("3. Scorecard Method (Bill Payne)", 0.25, "=F33", "=G33", "=H33", "Referencia de mercado com desconto solo-founder"),
        ("4. Forward ARR / VC Method (Ano 3)", 0.15, "=B41", "=C41", "=D41", "Captura potencial de multiplos SaaS/AI"),
        ("5. DCF 5 Anos (WACC 35%-45%)", 0.15, "=H48", "=H46", "=H50", "Disciplina de caixa e margem Zero-DB"),
    ]
    # Rows 63..67
    for idx, (lbl, peso, f_c, f_b, f_o, just) in enumerate(ff_rows, start=63):
        set_cell(ws, idx, 1, lbl, F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, peso, F_INPUT, FMT_PCT, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 3, f_c, F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 4, f_b, F_FORMULA_BOLD, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 5, f_o, F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 6, f"=D{idx}*'02_Premissas_Inputs'!$C$6", F_FORMULA, FMT_BRL, AL_RIGHT)
        set_cell(ws, idx, 7, f"=B{idx}*D{idx}", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 8, just, F_NOTE, align=AL_LEFT)

    # Row 68: Valuation Ponderado Total
    set_cell(ws, 68, 1, "VALUATION PRE-MONEY PONDERADO (HOJE)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 68, 2, "=SUM(B63:B67)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 68, 3, "=SUMPRODUCT(B63:B67,C63:C67)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 68, 4, "=SUMPRODUCT(B63:B67,D63:D67)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 68, 5, "=SUMPRODUCT(B63:B67,E63:E67)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 68, 6, "=D68*'02_Premissas_Inputs'!$C$6", F_FORMULA_BOLD, FMT_BRL, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 68, 7, "=SUM(G63:G67)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 68, 8, "Faixa defensavel para negociacao Pre-Seed", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)

    # Row 69: Equivalente em BRL dos 3 cenarios
    set_cell(ws, 69, 1, "Equivalente em Reais (BRL)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ACCENT)
    set_cell(ws, 69, 2, "='02_Premissas_Inputs'!$C$6", F_LINK, FMT_DEC, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 69, 3, "=C68*'02_Premissas_Inputs'!$C$6", F_FORMULA_BOLD, FMT_BRL, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 69, 4, "=D68*'02_Premissas_Inputs'!$C$6", F_FORMULA_BOLD, FMT_BRL, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 69, 5, "=E68*'02_Premissas_Inputs'!$C$6", F_FORMULA_BOLD, FMT_BRL, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 69, 6, "-", F_NOTE, align=AL_CENTER, fill=FILL_ACCENT)
    set_cell(ws, 69, 7, "-", F_NOTE, align=AL_CENTER, fill=FILL_ACCENT)
    set_cell(ws, 69, 8, "Conversao dinamica pela aba 02_Premissas_Inputs", F_NOTE, align=AL_LEFT, fill=FILL_ACCENT)

    finish_sheet(ws, {1: 46, 2: 26, 3: 16, 4: 17, 5: 17, 6: 18, 7: 18, 8: 34}, freeze="B6")


# =====================================================================
# ABA 6: 06_Brand_Valuation_ISO10668
# =====================================================================
def build_brand_valuation(ws) -> None:
    style_banner(
        ws,
        8,
        "GRID402 — BRAND VALUATION ISOLADO (NORMA ISO 10668 & BRAND PSYCHOLOGY)",
        "Pilares Juridico, Comportamental (BSI 0-100) e Financeiro (Relief from Royalty + Brand Cost + Decomposicao EV)",
    )

    # BLOCO 1: Brand Strength Index (BSI) — Rows 4..16
    style_section(ws, 4, 8, "1. PILAR COMPORTAMENTAL — BRAND STRENGTH INDEX (BSI 0-100 | BRAND PERCEPTION AUDIT)")
    style_table_header(
        ws, 5, ["Dimensao de Forca da Marca (ISO 10668)", "Peso (%)", "Nota Atual (0-100)", "Nota Alvo 12m", "Pontos Atual", "Pontos Alvo", "Gap (Pts)", "Diagnostico Semiotico / Evidencia"]
    )
    bsi_dims = [
        ("1. Clareza de Posicionamento", 0.10, 58, 82, "Forte em AI/x402, mas bifurcado entre Web3 e KYB BR"),
        ("2. Diferenciacao Tecnica & Semiotica", 0.12, 76, 86, "Identidade Obsidian/Cyan distinta; Zero-DB + 32 APIs"),
        ("3. Autenticidade & Prova Criptografica (_oracle_proof)", 0.12, 82, 90, "Assinatura ECDSA verificavel e Fail-Closed sem mocks"),
        ("4. Governanca, Compliance & Trust Signals", 0.12, 78, 88, "LGPD, GDPR, EU AI Act, trust.json, matriz de licencas"),
        ("5. Consistencia Cross-Touchpoint", 0.10, 42, 85, "Gaps em MANUAL_DE_MARCA (R$0,01), Grants (19 vs 32) e README v2.1"),
        ("6. Relevancia p/ ICP B2B Brasil (KYB/Pix)", 0.10, 52, 80, "Estetica Web3 neon gera atrito em compradores conservadores"),
        ("7. Relevancia p/ ICP Global AI/Web3 (MCP/x402)", 0.10, 74, 86, "Alta aderencia: MCP 34 tools, AgentKit PR, PayAI Bazaar"),
        ("8. Presenca, Distribuicao & Descoberta GEO/LLM", 0.10, 62, 82, "llms.txt, Glama Healthy, x402scan, RapidAPI, npm/PyPI"),
        ("9. Protecao Juridica da Marca (INPI / Dominio)", 0.08, 25, 78, "Dominio ativo, mas registro formal INPI (Cl. 9/35/42) pendente"),
        ("10. Reconhecimento & Prova Social de Receita", 0.06, 15, 65, "Pre-tracao comercial ($4.75 USDC on-chain; sem cases pagos)"),
    ]
    # Rows 6..15
    for idx, (lbl, peso, n_at, n_al, diag) in enumerate(bsi_dims, start=6):
        set_cell(ws, idx, 1, lbl, F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, peso, F_INPUT, FMT_PCT, AL_RIGHT)
        set_cell(ws, idx, 3, n_at, F_INPUT, FMT_DEC, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 4, n_al, F_INPUT, FMT_DEC, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 5, f"=B{idx}*C{idx}", F_FORMULA, FMT_DEC, AL_RIGHT)
        set_cell(ws, idx, 6, f"=B{idx}*D{idx}", F_FORMULA, FMT_DEC, AL_RIGHT)
        set_cell(ws, idx, 7, f"=F{idx}-E{idx}", F_FORMULA, FMT_DEC, AL_RIGHT)
        set_cell(ws, idx, 8, diag, F_NOTE, align=AL_LEFT)

    # Row 16: Total BSI
    set_cell(ws, 16, 1, "BRAND STRENGTH INDEX (BSI TOTAL — 0 A 100)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 16, 2, "=SUM(B6:B15)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 16, 3, "=SUM(E6:E15)", F_FORMULA_BOLD, FMT_DEC, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 16, 4, "=SUM(F6:F15)", F_FORMULA_BOLD, FMT_DEC, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 16, 5, "=SUM(E6:E15)", F_FORMULA_BOLD, FMT_DEC, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 16, 6, "=SUM(F6:F15)", F_FORMULA_BOLD, FMT_DEC, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 16, 7, "=F16-E16", F_FORMULA_BOLD, FMT_DEC, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 16, 8, "Ganho de +22 pts com alinhamento semiotico + INPI + casos reais", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)

    # BLOCO 2: Mapeamento BSI -> Taxa de Royalty (Rows 18..22)
    style_section(ws, 18, 8, "2. MAPEAMENTO BSI -> TAXA DE ROYALTY IMPLICITA (ISO 10668 — RELIEF FROM ROYALTY)")
    style_table_header(ws, 19, ["Parametro", "BSI Atual (Hoje)", "BSI Alvo (12m)", "Formula / Referencia", "", "", "", ""])
    set_cell(ws, 20, 1, "Royalty Minimo de Mercado (Tech/API)", F_LABEL, align=AL_LEFT)
    set_cell(ws, 20, 2, "='02_Premissas_Inputs'!$C$14", F_LINK, FMT_PCT, AL_RIGHT)
    set_cell(ws, 20, 3, "='02_Premissas_Inputs'!$C$14", F_LINK, FMT_PCT, AL_RIGHT)
    set_cell(ws, 20, 4, "Piso de mercado para APIs/Software B2B (1,5%)", F_NOTE, align=AL_LEFT)

    set_cell(ws, 21, 1, "Royalty Maximo de Mercado (Tech/API)", F_LABEL, align=AL_LEFT)
    set_cell(ws, 21, 2, "='02_Premissas_Inputs'!$C$15", F_LINK, FMT_PCT, AL_RIGHT)
    set_cell(ws, 21, 3, "='02_Premissas_Inputs'!$C$15", F_LINK, FMT_PCT, AL_RIGHT)
    set_cell(ws, 21, 4, "Teto de mercado para marcas de infraestrutura lideres (5,0%)", F_NOTE, align=AL_LEFT)

    set_cell(ws, 22, 1, "TAXA DE ROYALTY IMPLICITA DA MARCA GRID402", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ACCENT, border=B_TOTAL)
    set_cell(ws, 22, 2, "=B20+(B21-B20)*(E16/100)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_ACCENT, B_TOTAL)
    set_cell(ws, 22, 3, "=C20+(C21-C20)*(F16/100)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_ACCENT, B_TOTAL)
    set_cell(ws, 22, 4, "Formula: Royalty_Min + (Royalty_Max - Royalty_Min) * (BSI / 100)", F_NOTE, align=AL_LEFT, fill=FILL_ACCENT, border=B_TOTAL)

    # BLOCO 3: Fluxo Relief from Royalty — 5 Anos + Perpetuidade (Base Atual vs Base Alvo)
    style_section(ws, 24, 8, "3. RELIEF FROM ROYALTY — CENARIO BASE (BSI ATUAL vs. POS-ALINHAMENTO 12M, EM USD)")
    style_table_header(
        ws, 25, ["Fluxo de Alivio de Royalties (USD)", "2027 (t=1)", "2028 (t=2)", "2029 (t=3)", "2030 (t=4)", "2031 (t=5)", "Valor Terminal (g=3%)", "Valor da Marca (USD)"]
    )
    # Row 26: Receita Base
    set_cell(ws, 26, 1, "Receita Projetada Atribuivel a Marca (Cenario Base)", F_LABEL, align=AL_LEFT)
    for col, src_col in [(2, "C"), (3, "D"), (4, "E"), (5, "F"), (6, "G")]:
        set_cell(ws, 26, col, f"='04_Modelo_Financeiro_5A'!{src_col}23", F_LINK, FMT_USD, AL_RIGHT)
    set_cell(ws, 26, 7, "-", F_NOTE, align=AL_CENTER)
    set_cell(ws, 26, 8, "=SUM(B26:F26)", F_FORMULA, FMT_USD, AL_RIGHT)

    # Sub-bloco A: BSI Atual (Rows 27..30)
    set_cell(ws, 27, 1, "Royalty Bruto — BSI Atual", F_LABEL, align=AL_LEFT)
    set_cell(ws, 28, 1, "(-) Manutencao da Marca (10%) + IR (18%)", F_LABEL, align=AL_LEFT)
    set_cell(ws, 29, 1, "Royalty Liquido Pos-IR — BSI Atual", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ZEBRA)
    set_cell(ws, 30, 1, "VP Royalty Liquido — MARCA HOJE (BSI Atual, Base)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    for t, col in enumerate(range(2, 7), start=1):
        cl = get_column_letter(col)
        set_cell(ws, 27, col, f"={cl}26*$B$22", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, 28, col, f"={cl}27*'02_Premissas_Inputs'!$C$16+({cl}27*(1-'02_Premissas_Inputs'!$C$16))*'02_Premissas_Inputs'!$C$7", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, 29, col, f"={cl}27-{cl}28", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ZEBRA)
        set_cell(ws, 30, col, f"={cl}29/((1+'02_Premissas_Inputs'!$C$9)^{t})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    # Terminal (Col 7): RoyaltyLiquido_2031*(1+g)/(WACC_Marca - g)
    set_cell(ws, 27, 7, "-", F_NOTE, align=AL_CENTER)
    set_cell(ws, 28, 7, "-", F_NOTE, align=AL_CENTER)
    set_cell(ws, 29, 7, "=F29*(1+'02_Premissas_Inputs'!$C$10)/('02_Premissas_Inputs'!$C$9-'02_Premissas_Inputs'!$C$10)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ZEBRA)
    set_cell(ws, 30, 7, "=G29/((1+'02_Premissas_Inputs'!$C$9)^5)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 27, 8, "=SUM(B27:F27)", F_FORMULA, FMT_USD, AL_RIGHT)
    set_cell(ws, 28, 8, "=SUM(B28:F28)", F_FORMULA, FMT_USD, AL_RIGHT)
    set_cell(ws, 29, 8, "=SUM(B29:F29)+G29", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ZEBRA)
    set_cell(ws, 30, 8, "=SUM(B30:G30)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)

    # Sub-bloco B: BSI Alvo 12m (Rows 31..32) — Royalty Liquido e VP
    set_cell(ws, 31, 1, "Royalty Liquido Pos-IR — BSI Alvo (Pos-Alinhamento)", F_LABEL, align=AL_LEFT)
    set_cell(ws, 32, 1, "VP Royalty Liquido — MARCA POTENCIAL (BSI Alvo, Base)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ACCENT, border=B_TOTAL)
    for t, col in enumerate(range(2, 7), start=1):
        cl = get_column_letter(col)
        set_cell(ws, 31, col, f"={cl}26*$C$22*(1-'02_Premissas_Inputs'!$C$16)*(1-'02_Premissas_Inputs'!$C$7)", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, 32, col, f"={cl}31/((1+'02_Premissas_Inputs'!$C$9)^{t})", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT, B_TOTAL)
    set_cell(ws, 31, 7, "=F31*(1+'02_Premissas_Inputs'!$C$10)/('02_Premissas_Inputs'!$C$9-'02_Premissas_Inputs'!$C$10)", F_FORMULA, FMT_USD, AL_RIGHT)
    set_cell(ws, 32, 7, "=G31/((1+'02_Premissas_Inputs'!$C$9)^5)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT, B_TOTAL)
    set_cell(ws, 31, 8, "=SUM(B31:F31)+G31", F_FORMULA, FMT_USD, AL_RIGHT)
    set_cell(ws, 32, 8, "=SUM(B32:G32)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT, B_TOTAL)

    # Resumo Relief from Royalty nos 3 Cenarios (Rows 34..38)
    style_section(ws, 34, 8, "4. BRAND VALUATION (RELIEF FROM ROYALTY) NOS 3 CENARIOS — USD & BRL")
    style_table_header(ws, 35, ["Cenario", "Receita 5A (USD)", "WACC Marca", "Brand Value Atual (USD)", "Brand Value Atual (BRL)", "Brand Value Alvo (USD)", "Brand Value Alvo (BRL)", "Upside de Marca (%)"])
    # Conservador (row 36): receita aba 04 row 40, WACC Marca B9; Base (row 37): link H30/H32; Otimista (row 38): receita aba 04 row 57, WACC Marca D9
    # Para Conservador e Otimista, usar NPV + Terminal direto em 1 formula limpa!
    brand_scen = [
        (36, "Conservador (P10)", 40, "B"),
        (37, "Base (P50)", 23, "C"),
        (38, "Otimista (P90)", 57, "D"),
    ]
    for r_bs, s_lbl, rev_row, pcol in brand_scen:
        set_cell(ws, r_bs, 1, s_lbl, F_LABEL_BOLD if pcol == "C" else F_LABEL, align=AL_LEFT)
        set_cell(ws, r_bs, 2, f"='04_Modelo_Financeiro_5A'!H{rev_row}", F_LINK, FMT_USD, AL_RIGHT)
        set_cell(ws, r_bs, 3, f"='02_Premissas_Inputs'!{pcol}9", F_LINK, FMT_PCT, AL_RIGHT)
        if pcol == "C":
            set_cell(ws, r_bs, 4, "=H30", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL)
            set_cell(ws, r_bs, 6, "=H32", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT)
        else:
            # Fator liquido = Royalty * (1 - Maint) * (1 - Tax)
            # NPV(WACC_M, Rec_1..5) * Fator_Liq + (Rec_5 * Fator_Liq * (1+g) / (WACC_M - g)) / (1+WACC_M)^5
            for target_col, roy_cell in [(4, "$B$22"), (6, "$C$22")]:
                fl = f"({roy_cell}*(1-'02_Premissas_Inputs'!${pcol}$16)*(1-'02_Premissas_Inputs'!${pcol}$7))"
                w = f"'02_Premissas_Inputs'!${pcol}$9"
                g = f"'02_Premissas_Inputs'!${pcol}$10"
                f_val = (
                    f"=NPV({w},'04_Modelo_Financeiro_5A'!C{rev_row}:G{rev_row})*{fl}"
                    f"+(('04_Modelo_Financeiro_5A'!G{rev_row}*{fl}*(1+{g}))/({w}-{g}))/((1+{w})^5)"
                )
                set_cell(ws, r_bs, target_col, f_val, F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, r_bs, 5, f"=D{r_bs}*'02_Premissas_Inputs'!$C$6", F_FORMULA, FMT_BRL, AL_RIGHT)
        set_cell(ws, r_bs, 7, f"=F{r_bs}*'02_Premissas_Inputs'!$C$6", F_FORMULA, FMT_BRL, AL_RIGHT)
        set_cell(ws, r_bs, 8, f"=IFERROR((F{r_bs}-D{r_bs})/D{r_bs},0)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT)

    # BLOCO 5: Brand Cost Approach & Decomposicao do Enterprise Value (Rows 40..53)
    style_section(ws, 40, 8, "5. BRAND COST APPROACH (CUSTO DE REPOSICAO DA MARCA) & DECOMPOSICAO DO VALUATION")
    style_table_header(ws, 41, ["Componente de Ativo de Marca", "Custo Estimado (USD)", "Custo (BRL)", "Observacao", "Decomposicao EV (Base)", "Valor (USD)", "% do EV Total", "Base de Calculo"])

    brand_costs = [
        ("Identidade Visual, Logo Pack & Manual de Marca", 3500, "MANUAL_DE_MARCA.md + assets SVG/PNG"),
        ("Dominio, DNSSEC, Portal & UI Bilingue PT/EN", 4500, "grid402.online + 10+ LPs SEO/i18n"),
        ("Ativos de Descoberta GEO/LLM & Trust Center", 3000, "llms.txt, trust.json, /.well-known/*"),
        ("Listagens & Selos Verificados no Ecossistema", 2500, "Glama, PayCensus, x402 Brasil, Bazaar"),
        ("Orcamento Registro Formal INPI (Cl. 9, 35, 42)", 1500, "Investimento prioritario 90 dias"),
    ]
    decomp = [
        ("1. Marca Grid402 (Brand Equity — ISO 10668)", "=D37", "Relief from Royalty (BSI Atual, Base)"),
        ("2. Ativo Tecnologico & IP Proprietario (Codigo/APIs)", "='05_Valuation_Startup'!G12-'05_Valuation_Startup'!G11-'05_Valuation_Startup'!G10", "Custo reposicao eng. + QA + specs"),
        ("3. Ativo Regulatorio, Compliance & Distribuicao", "='05_Valuation_Startup'!G10+'05_Valuation_Startup'!G11", "LGPD/GDPR/EU AI Act + canais"),
        ("4. Goodwill & Opcionalidade de Crescimento", "=MAX(0,'05_Valuation_Startup'!D68-SUM(F42:F44))", "Premio de escala AI/KYB + velocidade"),
        ("ENTERPRISE VALUE TOTAL (BASE PRE-MONEY)", "=SUM(F42:F45)", "100% reconciliado com Football Field"),
    ]
    for i in range(5):
        r = 42 + i
        bc_lbl, bc_val, bc_obs = brand_costs[i]
        set_cell(ws, r, 1, bc_lbl, F_LABEL, align=AL_LEFT)
        set_cell(ws, r, 2, bc_val, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
        set_cell(ws, r, 3, f"=B{r}*'02_Premissas_Inputs'!$C$6", F_FORMULA, FMT_BRL, AL_RIGHT)
        set_cell(ws, r, 4, bc_obs, F_NOTE, align=AL_LEFT)

        d_lbl, d_form, d_obs = decomp[i]
        is_tot = (i == 4)
        set_cell(ws, r, 5, d_lbl, F_LABEL_BOLD if is_tot else F_LABEL, align=AL_LEFT, fill=FILL_TOTAL if is_tot else None, border=B_TOTAL if is_tot else B_CELL)
        set_cell(ws, r, 6, d_form, F_FORMULA_BOLD if is_tot else F_FORMULA, FMT_USD, AL_RIGHT, FILL_TOTAL if is_tot else None, B_TOTAL if is_tot else B_CELL)
        set_cell(ws, r, 7, f"=IFERROR(F{r}/$F$46,0)", F_FORMULA_BOLD if is_tot else F_FORMULA, FMT_PCT, AL_RIGHT, FILL_TOTAL if is_tot else None, B_TOTAL if is_tot else B_CELL)
        set_cell(ws, r, 8, d_obs, F_NOTE, align=AL_LEFT, fill=FILL_TOTAL if is_tot else None, border=B_TOTAL if is_tot else B_CELL)

    # Row 47: Total Brand Cost
    set_cell(ws, 47, 1, "TOTAL BRAND COST APPROACH", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 47, 2, "=SUM(B42:B46)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 47, 3, "=SUM(C42:C46)", F_FORMULA_BOLD, FMT_BRL, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 47, 4, "Piso de reposicao direta da marca", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)

    finish_sheet(ws, {1: 44, 2: 16, 3: 16, 4: 26, 5: 36, 6: 18, 7: 16, 8: 36}, freeze="B6")


# =====================================================================
# ABA 7: 07_Captacao_Dilucao
# =====================================================================
def build_captacao(ws) -> None:
    style_banner(
        ws,
        8,
        "GRID402 — SIMULACAO DE CAPTACAO, DILUICAO & USE OF FUNDS",
        "Comparativo entre Capital Nao-Dilutivo (Grants), Rodada Anjo/Pre-Seed (Hoje) e Seed Pos-Tracao (12-18m)",
    )

    style_section(ws, 4, 8, "1. ROTAS DE FINANCIAMENTO & IMPACTO NO CAP TABLE")
    style_table_header(
        ws, 5, ["Rota / Rodada", "Pre-Money (USD)", "Aporte (USD)", "Post-Money (USD)", "Diluicao Rodada (%)", "Fundador Pos-Rodada (%)", "Pre-Money (BRL)", "Instrumento & Marco-Alvo"]
    )
    # Row 6: Rota A - Grants
    set_cell(ws, 6, 1, "Rota A: Grants Nao-Dilutivos (Base / CDP)", F_LABEL_BOLD, align=AL_LEFT)
    set_cell(ws, 6, 2, "='05_Valuation_Startup'!D68", F_LINK, FMT_USD, AL_RIGHT)
    set_cell(ws, 6, 3, 20000, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
    set_cell(ws, 6, 4, "=B6", F_FORMULA, FMT_USD, AL_RIGHT)
    set_cell(ws, 6, 5, 0.0, F_INPUT, FMT_PCT, AL_RIGHT)
    set_cell(ws, 6, 6, "=1-E6", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT)
    set_cell(ws, 6, 7, "=B6*'02_Premissas_Inputs'!$C$6", F_FORMULA, FMT_BRL, AL_RIGHT)
    set_cell(ws, 6, 8, "Grant Base/CDP (0% diluicao; subsidiar 1M queries + Ads)", F_NOTE, align=AL_LEFT)

    # Row 7: Rota B - Anjo / Pre-Seed (Hoje)
    set_cell(ws, 7, 1, "Rota B: Anjo / Pre-Seed (Hoje — Dez/2026)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ACCENT)
    set_cell(ws, 7, 2, "='05_Valuation_Startup'!D68", F_LINK_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 7, 3, 85000, F_INPUT_BOLD, FMT_USD, AL_RIGHT, FILL_INPUT)
    set_cell(ws, 7, 4, "=B7+C7", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 7, 5, "=IFERROR(C7/D7,0)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 7, 6, "=1-E7", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 7, 7, "=B7*'02_Premissas_Inputs'!$C$6", F_FORMULA, FMT_BRL, AL_RIGHT, FILL_ACCENT)
    set_cell(ws, 7, 8, "SAFE / Mutuo Conversivel (Cap Base) -> levar a $10k MRR", F_NOTE, align=AL_LEFT, fill=FILL_ACCENT)

    # Row 8: Rota C - Seed Pos-Tracao (12-18m, $15k MRR / $180k ARR x 7x = ~$1.26M)
    set_cell(ws, 8, 1, "Rota C: Seed Pos-Tracao (12-18m, $15k MRR)", F_LABEL_BOLD, align=AL_LEFT)
    set_cell(ws, 8, 2, 1300000, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
    set_cell(ws, 8, 3, 350000, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
    set_cell(ws, 8, 4, "=B8+C8", F_FORMULA, FMT_USD, AL_RIGHT)
    set_cell(ws, 8, 5, "=IFERROR(C8/D8,0)", F_FORMULA, FMT_PCT, AL_RIGHT)
    set_cell(ws, 8, 6, "=F7*(1-E8)-0.10*(1-E8)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT)
    set_cell(ws, 8, 7, "=B8*'02_Premissas_Inputs'!$C$6", F_FORMULA, FMT_BRL, AL_RIGHT)
    set_cell(ws, 8, 8, "Inclui criacao de ESOP 10% + diluicao acumulada", F_NOTE, align=AL_LEFT)

    # Secao 2: Use of Funds (Rota B — Pre-Seed)
    style_section(ws, 10, 8, "2. ALOCACAO DE RECURSOS (USE OF FUNDS — RODADA PRE-SEED / ANJO)")
    style_table_header(ws, 11, ["Destino do Capital", "Alocacao (%)", "Valor (USD)", "Valor (BRL)", "Objetivo Principal (12-18 meses)", "", "", ""])
    uof = [
        ("Go-to-Market, Google Ads BR, Outbound B2B & DevRel", 0.40, "Escalar aquisicao Pix/Lote CSV + parcerias n8n/MCP"),
        ("Engenharia, Novos Endpoints Globais & Automacao", 0.30, "Manter lideranca tecnica + SLA Enterprise + SDKs"),
        ("Protecao de Marca (INPI/USPTO), Juridico & Compliance", 0.15, "Registro INPI Cl. 9/35/42 + auditoria tributaria cripto"),
        ("Reserva de Caixa & Runway de Seguranca", 0.15, "Buffer de 6 meses alem do ponto de equilibrio"),
    ]
    for idx, (dest, pct, obj) in enumerate(uof, start=12):
        set_cell(ws, idx, 1, dest, F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, pct, F_INPUT, FMT_PCT, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 3, f"=B{idx}*$C$7", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 4, f"=C{idx}*'02_Premissas_Inputs'!$C$6", F_FORMULA, FMT_BRL, AL_RIGHT)
        ws.merge_cells(start_row=idx, start_column=5, end_row=idx, end_column=8)
        set_cell(ws, idx, 5, obj, F_NOTE, align=AL_LEFT)

    set_cell(ws, 16, 1, "TOTAL ALOCADO", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 16, 2, "=SUM(B12:B15)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 16, 3, "=SUM(C12:C15)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 16, 4, "=SUM(D12:D15)", F_FORMULA_BOLD, FMT_BRL, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    ws.merge_cells(start_row=16, start_column=5, end_row=16, end_column=8)
    set_cell(ws, 16, 5, "Runway alvo: 18 meses ate break-even / Seed", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)

    finish_sheet(ws, {1: 42, 2: 18, 3: 16, 4: 18, 5: 18, 6: 20, 7: 18, 8: 44}, freeze="B6")


# =====================================================================
# ABA 8: 08_Catalogo_Precos_Bench
# =====================================================================
def build_catalogo_bench(ws) -> None:
    style_banner(
        ws,
        8,
        "GRID402 — CATALOGO DE 32 SERVICOS (v3.10.0) & BENCHMARK COMPETITIVO",
        "Fonte real: public_html/pricing.json + comparaveis verificaveis (Infosimples, Direct Data, OpenSanctions, 1Lookup)",
    )

    data = json.loads(PRICING_JSON.read_text(encoding="utf-8"))
    products = [p for p in data.get("products", []) if p.get("unit") in ("call", "item_sum")]

    def classify(pid: str) -> str:
        if pid in ("cnpj", "sanctions", "simples", "compliance", "dossier", "cep", "indicators", "holidays", "workdays", "forex"):
            return "KYB / Financeiro BR"
        if pid in ("lei", "abn", "sec-company", "ofac", "kyb-audit", "global-markets"):
            return "Corporate & Sanctions Global"
        if pid in ("crypto", "token-safety", "prediction-markets", "chain-telemetry", "vuln-audit", "notarize"):
            return "Web3 / AI Security"
        return "Network / Utilidades / Core"

    style_section(ws, 4, 8, f"1. INVENTARIO REAL DE SERVICOS ATIVOS ({len(products)} ENDPOINTS EM pricing.json)")
    style_table_header(
        ws, 5, ["ID Servico", "Nome", "Categoria", "Creditos", "Preco x402 (USD)", "Custo Fleet Pass (BRL)", "Margem Est. Pos-Gateway", "Notas / Fonte"]
    )
    row = 6
    for p in products:
        pid = p["id"]
        price = float(p.get("price", 0))
        credits = int(p.get("credits", 0))
        set_cell(ws, row, 1, pid, F_LABEL_BOLD, align=AL_LEFT)
        set_cell(ws, row, 2, p["name"], F_LABEL, align=AL_LEFT)
        set_cell(ws, row, 3, classify(pid), F_NOTE, align=AL_CENTER)
        set_cell(ws, row, 4, credits, F_INPUT, FMT_INT, AL_RIGHT)
        set_cell(ws, row, 5, price, F_INPUT, FMT_USD4, AL_RIGHT)
        # Fleet Pass BR: R$ 115 / 6000 cr = R$ 0.019167 por credito
        set_cell(ws, row, 6, f"=D{row}*(115/6000)", F_FORMULA, FMT_BRL2, AL_RIGHT)
        set_cell(ws, row, 7, f"=IF(E{row}>0,1-'02_Premissas_Inputs'!$C$44,0)", F_FORMULA, FMT_PCT, AL_RIGHT)
        set_cell(ws, row, 8, p.get("notes", ""), F_NOTE, align=AL_LEFT)
        row += 1

    last_prod_row = row - 1
    set_cell(ws, row, 1, "TOTAL / MEDIA", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, row, 2, f'=COUNTA(A6:A{last_prod_row})&" endpoints catalogados"', F_FORMULA_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, row, 3, "-", F_NOTE, align=AL_CENTER, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, row, 4, f"=AVERAGE(D6:D{last_prod_row})", F_FORMULA_BOLD, FMT_DEC, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, row, 5, f"=AVERAGE(E6:E{last_prod_row})", F_FORMULA_BOLD, FMT_USD4, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, row, 6, f"=AVERAGE(F6:F{last_prod_row})", F_FORMULA_BOLD, FMT_BRL2, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, row, 7, f"=AVERAGE(G6:G{last_prod_row})", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, row, 8, "Zero-DB + fontes oficiais = alta margem", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)

    # Secao 2: Benchmark Competitivo (Dossie KYB 360)
    b_start = row + 2
    style_section(ws, b_start, 8, "2. BENCHMARK VERIFICAVEL — DOSSIE 360 KYB (GRID402 vs. CONCORRENTES PUBLICOS NOV/2026)")
    style_table_header(
        ws, b_start + 1, ["Volume Mensal (Dossies KYB)", "Grid402 Pass BR (BRL)", "Infosimples 3 Fontes (BRL)", "Economia vs Infosimples (%)", "Grid402 Direct (USD)", "OpenSanctions Entry (USD)", "Economia vs OpenSanctions (%)", "Observacao"]
    )
    vols = [
        (40, "Pacote Starter R$ 12 (400 cr)"),
        (120, "Pacote Pro R$ 29 (1.200 cr)"),
        (300, "2,5x Pro / metade Fleet"),
        (600, "Pacote Fleet R$ 115 (6.000 cr)"),
    ]
    for idx, (v, obs) in enumerate(vols, start=b_start + 2):
        set_cell(ws, idx, 1, v, F_INPUT_BOLD, FMT_INT, AL_RIGHT, FILL_INPUT)
        # Grid402 BR: 40->12, 120->29, 300->57.5, 600->115 via formula por faixa de preco/dossie (R$0.30 ate 40, R$0.2417 ate 120, R$0.1917 acima)
        set_cell(ws, idx, 2, f"=IF(A{idx}<=40,12,IF(A{idx}<=120,29,A{idx}*(115/600)))", F_FORMULA, FMT_BRL2, AL_RIGHT)
        set_cell(ws, idx, 3, f"=MAX(100,A{idx}*0.66)", F_FORMULA, FMT_BRL2, AL_RIGHT)
        set_cell(ws, idx, 4, f"=IFERROR((C{idx}-B{idx})/C{idx},0)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_ACCENT)
        set_cell(ws, idx, 5, f"=A{idx}*0.05", F_FORMULA, FMT_USD2, AL_RIGHT)
        set_cell(ws, idx, 6, f"=MAX(54,A{idx}*0.108)", F_FORMULA, FMT_USD2, AL_RIGHT)
        set_cell(ws, idx, 7, f"=IFERROR((F{idx}-E{idx})/F{idx},0)", F_FORMULA_BOLD, FMT_PCT, AL_RIGHT, FILL_ACCENT)
        set_cell(ws, idx, 8, obs, F_NOTE, align=AL_LEFT)

    finish_sheet(ws, {1: 22, 2: 36, 3: 24, 4: 16, 5: 16, 6: 18, 7: 18, 8: 44}, freeze="B6")


# =====================================================================
# ABA 1: 01_Resumo_Executivo (Consolidacao 100% por links verdes)
# =====================================================================
def build_resumo_executivo(ws) -> None:
    style_banner(
        ws,
        8,
        "GRID402 — RESUMO EXECUTIVO DE VALUATION DA MARCA & DO NEGOCIO",
        "Data-base: 07/12/2026 | Estagio: Pre-Seed / Early Production (v3.10.0) | Todas as celulas verdes puxam dinamicamente das demais abas",
    )

    # KPI Cards Row 4..5
    style_section(ws, 4, 8, "1. VEREDITO EXECUTIVO — VALUATION PRE-MONEY & BRAND EQUITY (HOJE — DEZ/2026)")
    style_table_header(
        ws, 5, ["Indicador-Chave", "Conservador (P10)", "Base (P50)", "Otimista (P90)", "Base em BRL", "Unidade", "Metodologia / Origem", "Leitura Executiva"]
    )
    kpis = [
        ("Valuation Pre-Money do Negocio (Hoje)", "='05_Valuation_Startup'!C68", "='05_Valuation_Startup'!D68", "='05_Valuation_Startup'!E68", "='05_Valuation_Startup'!D69", "USD / BRL", "Football Field Ponderado (5 metodos)", "Faixa defensavel p/ Anjo / Pre-Seed"),
        ("Piso Patrimonial (Custo de Reposicao)", "='05_Valuation_Startup'!D12", "='05_Valuation_Startup'!G12", "='05_Valuation_Startup'!H12", "=C7*'02_Premissas_Inputs'!$C$6", "USD / BRL", "89.331 LOC + 75 testes + Compliance", "Valor minimo de reconstrucao do ativo"),
        ("Valor Isolado da Marca (ISO 10668 — Hoje)", "='06_Brand_Valuation_ISO10668'!D36", "='06_Brand_Valuation_ISO10668'!D37", "='06_Brand_Valuation_ISO10668'!D38", "='06_Brand_Valuation_ISO10668'!E37", "USD / BRL", "Relief from Royalty (BSI Atual)", "Ativo intangivel de marca hoje"),
        ("Valor Potencial da Marca (Pos-Alinhamento 12m)", "='06_Brand_Valuation_ISO10668'!F36", "='06_Brand_Valuation_ISO10668'!F37", "='06_Brand_Valuation_ISO10668'!F38", "='06_Brand_Valuation_ISO10668'!G37", "USD / BRL", "Relief from Royalty (BSI Alvo)", "Ganho direto com INPI + alinhamento"),
        ("Brand Strength Index (BSI 0-100)", "='06_Brand_Valuation_ISO10668'!E16", "='06_Brand_Valuation_ISO10668'!E16", "='06_Brand_Valuation_ISO10668'!F16", "-", "Pontos / 100", "Auditoria 10 dimensoes (Atual -> Alvo)", "Otimista mostra meta BSI 12m"),
        ("Participacao da Marca no Valuation Total", "=IFERROR(B8/B6,0)", "=IFERROR(C8/C6,0)", "=IFERROR(D8/D6,0)", "-", "% do EV", "Brand Equity / EV Pre-Money", "Coerente com tech startup B2B"),
    ]
    for idx, (lbl, fc, fb, fo, fbrl, unit, met, obs) in enumerate(kpis, start=6):
        is_main = idx in (6, 8)
        bg = FILL_TOTAL if idx == 6 else (FILL_ACCENT if idx == 8 else None)
        fmt = FMT_USD if "USD" in unit else (FMT_DEC if "Pontos" in unit else FMT_PCT)
        set_cell(ws, idx, 1, lbl, F_LABEL_BOLD if is_main else F_LABEL, align=AL_LEFT, fill=bg)
        set_cell(ws, idx, 2, fc, F_LINK_BOLD if is_main else F_LINK, fmt, AL_RIGHT, bg)
        set_cell(ws, idx, 3, fb, F_LINK_BOLD if is_main else F_LINK, fmt, AL_RIGHT, bg)
        set_cell(ws, idx, 4, fo, F_LINK_BOLD if is_main else F_LINK, fmt, AL_RIGHT, bg)
        if fbrl == "-":
            set_cell(ws, idx, 5, "-", F_NOTE, align=AL_CENTER, fill=bg)
        else:
            set_cell(ws, idx, 5, fbrl, F_LINK_BOLD if is_main else F_LINK, FMT_BRL, AL_RIGHT, bg)
        set_cell(ws, idx, 6, unit, F_NOTE, align=AL_CENTER, fill=bg)
        set_cell(ws, idx, 7, met, F_NOTE, align=AL_LEFT, fill=bg)
        set_cell(ws, idx, 8, obs, F_NOTE, align=AL_LEFT, fill=bg)

    # Tabela 2: Football Field (Rows 13..20)
    style_section(ws, 13, 8, "2. FOOTBALL FIELD — COMPARATIVO DAS 5 METODOLOGIAS (USD)")
    style_table_header(ws, 14, ["Metodologia", "Peso (%)", "Conservador (USD)", "Base (USD)", "Otimista (USD)", "Base (BRL)", "Tipo de Abordagem", "Papel na Negociacao"])
    ff_links = [
        ("Custo de Reposicao (Asset Approach)", 63, "Patrimonial / Custo", "Define o piso absoluto de valor"),
        ("Berkus Method (Calibrado Pre-Seed)", 64, "Qualitativo Pre-Seed", "Valora produto pronto e ecossistema"),
        ("Scorecard Method (Bill Payne)", 65, "Comparativo de Mercado", "Ajusta mediana por risco solo-founder"),
        ("Forward ARR / VC Method (Ano 3)", 66, "Multiplos Futuros", "Ancora retorno alvo do investidor"),
        ("DCF 5 Anos (WACC 35%-45%)", 67, "Renda / Fluxo de Caixa", "Valida geracao de caixa Zero-DB"),
    ]
    for offset, (lbl, src_r, tipo, papel) in enumerate(ff_links, start=15):
        set_cell(ws, offset, 1, lbl, F_LABEL, align=AL_LEFT)
        set_cell(ws, offset, 2, f"='05_Valuation_Startup'!B{src_r}", F_LINK, FMT_PCT, AL_RIGHT)
        set_cell(ws, offset, 3, f"='05_Valuation_Startup'!C{src_r}", F_LINK, FMT_USD, AL_RIGHT)
        set_cell(ws, offset, 4, f"='05_Valuation_Startup'!D{src_r}", F_LINK_BOLD, FMT_USD, AL_RIGHT)
        set_cell(ws, offset, 5, f"='05_Valuation_Startup'!E{src_r}", F_LINK, FMT_USD, AL_RIGHT)
        set_cell(ws, offset, 6, f"='05_Valuation_Startup'!F{src_r}", F_LINK, FMT_BRL, AL_RIGHT)
        set_cell(ws, offset, 7, tipo, F_NOTE, align=AL_CENTER)
        set_cell(ws, offset, 8, papel, F_NOTE, align=AL_LEFT)

    set_cell(ws, 20, 1, "VALUATION PRE-MONEY PONDERADO (HOJE)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 20, 2, "='05_Valuation_Startup'!B68", F_LINK_BOLD, FMT_PCT, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 20, 3, "='05_Valuation_Startup'!C68", F_LINK_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 20, 4, "='05_Valuation_Startup'!D68", F_LINK_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 20, 5, "='05_Valuation_Startup'!E68", F_LINK_BOLD, FMT_USD, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 20, 6, "='05_Valuation_Startup'!F68", F_LINK_BOLD, FMT_BRL, AL_RIGHT, FILL_TOTAL, B_TOTAL)
    set_cell(ws, 20, 7, "Consolidado", F_NOTE, align=AL_CENTER, fill=FILL_TOTAL, border=B_TOTAL)
    set_cell(ws, 20, 8, "Referencia central para decisoes estrategicas", F_NOTE, align=AL_LEFT, fill=FILL_TOTAL, border=B_TOTAL)

    # Tabela 3: Resumo Financeiro 5 Anos (Base) — Rows 22..29
    style_section(ws, 22, 8, "3. RESUMO FINANCEIRO 5 ANOS (CENARIO BASE — 2027 A 2031, EM USD)")
    style_table_header(ws, 23, ["Linha Financeira", "2027", "2028", "2029", "2030", "2031", "Total 5 Anos", "CAGR 27-31"])
    fin_links = [
        ("Receita Bruta Total (USD)", 23, FMT_USD, True),
        ("Margem Bruta (%)", 26, FMT_PCT, False),
        ("EBITDA (USD)", 30, FMT_USD, True),
        ("Fluxo de Caixa Livre — FCF (USD)", 34, FMT_USD, True),
        ("ARR de Saida (Dezembro, USD)", 35, FMT_USD, True),
    ]
    for offset, (lbl, src_r, fmt, bold) in enumerate(fin_links, start=24):
        set_cell(ws, offset, 1, lbl, F_LABEL_BOLD if bold else F_LABEL, align=AL_LEFT)
        for col, src_col in [(2, "C"), (3, "D"), (4, "E"), (5, "F"), (6, "G"), (7, "H")]:
            set_cell(ws, offset, col, f"='04_Modelo_Financeiro_5A'!{src_col}{src_r}", F_LINK_BOLD if bold else F_LINK, fmt, AL_RIGHT)
        if src_r in (23, 35):
            set_cell(ws, offset, 8, f"='04_Modelo_Financeiro_5A'!I{src_r}", F_LINK_BOLD, FMT_PCT, AL_RIGHT)
        else:
            set_cell(ws, offset, 8, "-", F_NOTE, align=AL_CENTER)

    # Tabela 4: Escada de Destravamento de Valuation por Marcos — Rows 31..37
    style_section(ws, 31, 8, "4. ESCADA DE DESTRAVAMENTO DE VALUATION POR MARCOS (STEP-UP)")
    style_table_header(ws, 32, ["Marco / Estagio", "MRR Alvo (USD)", "ARR Alvo (USD)", "Multiplo Ref.", "Valuation Alvo (USD)", "Valuation Alvo (BRL)", "Step-Up vs Hoje", "Gatilho de Destravamento"])
    # Row 33: Hoje
    set_cell(ws, 33, 1, "Hoje (Dez/2026 — Pre-Tracao)", F_LABEL_BOLD, align=AL_LEFT, fill=FILL_ZEBRA)
    set_cell(ws, 33, 2, 0, F_INPUT, FMT_USD, AL_RIGHT, FILL_ZEBRA)
    set_cell(ws, 33, 3, "=B33*12", F_FORMULA, FMT_USD, AL_RIGHT, FILL_ZEBRA)
    set_cell(ws, 33, 4, "-", F_NOTE, align=AL_CENTER, fill=FILL_ZEBRA)
    set_cell(ws, 33, 5, "=D20", F_FORMULA_BOLD, FMT_USD, AL_RIGHT, FILL_ZEBRA)
    set_cell(ws, 33, 6, "=E33*'02_Premissas_Inputs'!$C$6", F_FORMULA_BOLD, FMT_BRL, AL_RIGHT, FILL_ZEBRA)
    set_cell(ws, 33, 7, 1.0, F_FORMULA, FMT_MULT, AL_RIGHT, FILL_ZEBRA)
    set_cell(ws, 33, 8, "Produto v3.10.0 + Compliance + Distribuicao", F_NOTE, align=AL_LEFT, fill=FILL_ZEBRA)

    marcos = [
        ("Marco 1: Validacao Comercial (3-6m)", 1000, 6.0, "Google Ads Pix + Lote CSV + INPI protocolado + 15 clientes recorrentes"),
        ("Marco 2: Pre-Seed Forte (9-12m)", 5000, 7.0, "Recorrencia Stripe/Pix/RapidAPI + 3 cases B2B + BSI > 70"),
        ("Marco 3: Rodada Seed (15-24m)", 15000, 7.5, "Mix B2B KYB + Agentes MCP/x402 + LTV/CAC > 5x + time 3-5 pessoas"),
        ("Marco 4: Pre-Serie A (30-36m)", 50000, 8.0, "US$ 600k ARR, expansao LatAm/APAC/US, contratos Enterprise"),
    ]
    for idx, (lbl, mrr, mult, gat) in enumerate(marcos, start=34):
        set_cell(ws, idx, 1, lbl, F_LABEL, align=AL_LEFT)
        set_cell(ws, idx, 2, mrr, F_INPUT, FMT_USD, AL_RIGHT, FILL_INPUT)
        set_cell(ws, idx, 3, f"=B{idx}*12", F_FORMULA, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 4, mult, F_INPUT, FMT_MULT, AL_RIGHT, FILL_INPUT)
        # Marco 1 usa piso max(Valuation Hoje * 1.35, ARR * mult + Piso) para nao ficar abaixo do ativo atual
        if idx == 34:
            set_cell(ws, idx, 5, f"=MAX($E$33*1.35,C{idx}*D{idx}+'05_Valuation_Startup'!$G$12)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT)
        elif idx == 35:
            set_cell(ws, idx, 5, f"=MAX($E$33*1.80,C{idx}*D{idx}+'05_Valuation_Startup'!$G$12)", F_FORMULA_BOLD, FMT_USD, AL_RIGHT)
        else:
            set_cell(ws, idx, 5, f"=C{idx}*D{idx}", F_FORMULA_BOLD, FMT_USD, AL_RIGHT)
        set_cell(ws, idx, 6, f"=E{idx}*'02_Premissas_Inputs'!$C$6", F_FORMULA, FMT_BRL, AL_RIGHT)
        set_cell(ws, idx, 7, f"=IFERROR(E{idx}/$E$33,0)", F_FORMULA_BOLD, FMT_MULT, AL_RIGHT, FILL_ACCENT)
        set_cell(ws, idx, 8, gat, F_NOTE, align=AL_LEFT)

    finish_sheet(ws, {1: 42, 2: 18, 3: 18, 4: 18, 5: 18, 6: 18, 7: 22, 8: 44}, freeze="B6")


def main() -> None:
    wb = Workbook()
    # Criar as 8 abas na ordem canonica
    ws1 = wb.active
    ws1.title = "01_Resumo_Executivo"
    ws2 = wb.create_sheet("02_Premissas_Inputs")
    ws3 = wb.create_sheet("03_TAM_SAM_SOM")
    ws4 = wb.create_sheet("04_Modelo_Financeiro_5A")
    ws5 = wb.create_sheet("05_Valuation_Startup")
    ws6 = wb.create_sheet("06_Brand_Valuation_ISO10668")
    ws7 = wb.create_sheet("07_Captacao_Dilucao")
    ws8 = wb.create_sheet("08_Catalogo_Precos_Bench")

    build_premissas(ws2)
    build_tam_sam_som(ws3)
    build_modelo_financeiro(ws4)
    # Corrigir link de 03_TAM_SAM_SOM (rows 30..33 col E) para G23 (Receita Base 2031)
    for r in range(30, 34):
        ws3.cell(r, 5).value = "='04_Modelo_Financeiro_5A'!G23"
    build_valuation_startup(ws5)
    build_brand_valuation(ws6)
    build_captacao(ws7)
    build_catalogo_bench(ws8)
    build_resumo_executivo(ws1)

    OUT_XLSX.parent.mkdir(parents=True, exist_ok=True)
    wb.save(OUT_XLSX)
    print(f"OK: Planilha gerada em {OUT_XLSX}")


if __name__ == "__main__":
    main()
