"""Audita formulas, recalcula via Excel COM (se disponivel) e extrai os numeros exatos de docs/VALUATION_GRID402.xlsx.

Uso:
    python/.venv/Scripts/python.exe scripts/verify_valuation_xlsx.py
"""

from __future__ import annotations

import json
import re
import subprocess
import sys
from pathlib import Path
from openpyxl import load_workbook

ROOT = Path(__file__).resolve().parent.parent
XLSX_PATH = ROOT / "docs" / "VALUATION_GRID402.xlsx"
EXCEL_ERRORS = ("#REF!", "#DIV/0!", "#VALUE!", "#NAME?", "#N/A", "#NUM!", "#NULL!")


def recalc_via_excel_com(path: Path) -> bool:
    ps = f"""
$path = '{str(path)}'
try {{
  $excel = New-Object -ComObject Excel.Application -ErrorAction Stop
  $excel.Visible = $false
  $excel.DisplayAlerts = $false
  $wb = $excel.Workbooks.Open($path)
  $excel.CalculateFullRebuild()
  $wb.Save()
  $wb.Close($false)
  $excel.Quit()
  [System.Runtime.Interopservices.Marshal]::ReleaseComObject($wb) | Out-Null
  [System.Runtime.Interopservices.Marshal]::ReleaseComObject($excel) | Out-Null
  Write-Output 'RECALC_OK'
}} catch {{
  Write-Output ('RECALC_FAIL: ' + $_.Exception.Message)
  exit 1
}}
"""
    res = subprocess.run(
        ["powershell", "-NoProfile", "-Command", ps],
        capture_output=True,
        text=True,
        timeout=60,
    )
    return res.returncode == 0 and "RECALC_OK" in res.stdout


def audit_workbook(path: Path) -> dict:
    wb_f = load_workbook(path, data_only=False)
    sheet_names = wb_f.sheetnames
    formula_count = 0
    syntax_issues = []
    sheet_ref_re = re.compile(r"'([^']+)'!")

    for sname in sheet_names:
        ws = wb_f[sname]
        for row in ws.iter_rows():
            for cell in row:
                val = cell.value
                if isinstance(val, str) and val.startswith("="):
                    formula_count += 1
                    if val.count("(") != val.count(")"):
                        syntax_issues.append(f"{sname}!{cell.coordinate}: parenteses desbalanceados ({val})")
                    for ref in sheet_ref_re.findall(val):
                        if ref not in sheet_names:
                            syntax_issues.append(f"{sname}!{cell.coordinate}: aba inexistente '{ref}'")

    recalc_ok = recalc_via_excel_com(path)
    wb_v = load_workbook(path, data_only=True)
    eval_errors = []
    for sname in wb_v.sheetnames:
        ws = wb_v[sname]
        for row in ws.iter_rows():
            for cell in row:
                v = cell.value
                if isinstance(v, str) and any(err in v for err in EXCEL_ERRORS):
                    eval_errors.append(f"{sname}!{cell.coordinate}: {v}")

    def g(sheet: str, coord: str):
        return wb_v[sheet][coord].value

    summary = {
        "file": str(path),
        "sheets": sheet_names,
        "sheet_count": len(sheet_names),
        "formula_count": formula_count,
        "excel_com_recalculated": recalc_ok,
        "syntax_issues": syntax_issues,
        "eval_errors": eval_errors,
        "status": "OK" if (not syntax_issues and not eval_errors and recalc_ok) else "ERRORS_FOUND",
        "key_numbers": {
            "fx_usd_brl": g("02_Premissas_Inputs", "C6"),
            "tam_sam_som": {
                "bottom_up_tam": g("03_TAM_SAM_SOM", "D10"),
                "bottom_up_sam": g("03_TAM_SAM_SOM", "F10"),
                "bottom_up_som_y3": g("03_TAM_SAM_SOM", "F11"),
                "bottom_up_som_y5": g("03_TAM_SAM_SOM", "F12"),
                "top_down_tam": g("03_TAM_SAM_SOM", "B18"),
                "top_down_sam": g("03_TAM_SAM_SOM", "E18"),
                "top_down_som_y5": g("03_TAM_SAM_SOM", "F18"),
                "value_theory_sam": g("03_TAM_SAM_SOM", "E25"),
                "value_theory_som_y5": g("03_TAM_SAM_SOM", "E26"),
                "triangulated_sam": g("03_TAM_SAM_SOM", "C33"),
                "triangulated_som_y5": g("03_TAM_SAM_SOM", "D33"),
                "base_y5_share_of_sam": g("03_TAM_SAM_SOM", "F33"),
            },
            "financials_base": {
                "m1_rev": g("04_Modelo_Financeiro_5A", "B10"),
                "m12_rev": g("04_Modelo_Financeiro_5A", "M10"),
                "y1_arr_exit": g("04_Modelo_Financeiro_5A", "N19"),
                "rev_2027_2031": [g("04_Modelo_Financeiro_5A", f"{c}23") for c in "CDEFG"],
                "gm_2027_2031": [g("04_Modelo_Financeiro_5A", f"{c}26") for c in "CDEFG"],
                "ebitda_2027_2031": [g("04_Modelo_Financeiro_5A", f"{c}30") for c in "CDEFG"],
                "fcf_2027_2031": [g("04_Modelo_Financeiro_5A", f"{c}34") for c in "CDEFG"],
                "arr_2027_2031": [g("04_Modelo_Financeiro_5A", f"{c}35") for c in "CDEFG"],
                "ltv_y1": g("04_Modelo_Financeiro_5A", "C76"),
                "cac_y1": g("04_Modelo_Financeiro_5A", "C77"),
                "ltv_cac_y1": g("04_Modelo_Financeiro_5A", "C78"),
                "payback_months_y1": g("04_Modelo_Financeiro_5A", "C79"),
                "rule_of_40_y5": g("04_Modelo_Financeiro_5A", "G80"),
            },
            "financials_cons_rev_2027_2031": [g("04_Modelo_Financeiro_5A", f"{c}40") for c in "CDEFG"],
            "financials_opt_rev_2027_2031": [g("04_Modelo_Financeiro_5A", f"{c}57") for c in "CDEFG"],
            "valuation_methods_usd": {
                "replacement_cost": [g("05_Valuation_Startup", "D12"), g("05_Valuation_Startup", "G12"), g("05_Valuation_Startup", "H12")],
                "berkus": [g("05_Valuation_Startup", "F21"), g("05_Valuation_Startup", "G21"), g("05_Valuation_Startup", "H21")],
                "scorecard": [g("05_Valuation_Startup", "F33"), g("05_Valuation_Startup", "G33"), g("05_Valuation_Startup", "H33")],
                "vc_forward_arr": [g("05_Valuation_Startup", "B41"), g("05_Valuation_Startup", "C41"), g("05_Valuation_Startup", "D41")],
                "dcf_5y": [g("05_Valuation_Startup", "H48"), g("05_Valuation_Startup", "H46"), g("05_Valuation_Startup", "H50")],
                "weighted_premoney_usd": [g("05_Valuation_Startup", "C68"), g("05_Valuation_Startup", "D68"), g("05_Valuation_Startup", "E68")],
                "weighted_premoney_brl": [g("05_Valuation_Startup", "C69"), g("05_Valuation_Startup", "D69"), g("05_Valuation_Startup", "E69")],
                "dcf_sens_40_6x": g("05_Valuation_Startup", "D56"),
                "dcf_sens_gordon_40": g("05_Valuation_Startup", "G56"),
            },
            "brand_iso10668": {
                "bsi_atual": g("06_Brand_Valuation_ISO10668", "E16"),
                "bsi_alvo": g("06_Brand_Valuation_ISO10668", "F16"),
                "royalty_atual": g("06_Brand_Valuation_ISO10668", "B22"),
                "royalty_alvo": g("06_Brand_Valuation_ISO10668", "C22"),
                "brand_value_atual_usd": [g("06_Brand_Valuation_ISO10668", "D36"), g("06_Brand_Valuation_ISO10668", "D37"), g("06_Brand_Valuation_ISO10668", "D38")],
                "brand_value_alvo_usd": [g("06_Brand_Valuation_ISO10668", "F36"), g("06_Brand_Valuation_ISO10668", "F37"), g("06_Brand_Valuation_ISO10668", "F38")],
                "brand_value_atual_brl_base": g("06_Brand_Valuation_ISO10668", "E37"),
                "brand_value_alvo_brl_base": g("06_Brand_Valuation_ISO10668", "G37"),
                "brand_upside_pct": g("06_Brand_Valuation_ISO10668", "H37"),
                "brand_cost_usd": g("06_Brand_Valuation_ISO10668", "B47"),
                "brand_share_of_ev_base": g("01_Resumo_Executivo", "C11"),
                "ev_decomp_usd": [g("06_Brand_Valuation_ISO10668", f"F{r}") for r in range(42, 47)],
                "ev_decomp_pct": [g("06_Brand_Valuation_ISO10668", f"G{r}") for r in range(42, 47)],
            },
            "fundraising": {
                "preseed_premoney": g("07_Captacao_Dilucao", "B7"),
                "preseed_raise": g("07_Captacao_Dilucao", "C7"),
                "preseed_postmoney": g("07_Captacao_Dilucao", "D7"),
                "preseed_dilution": g("07_Captacao_Dilucao", "E7"),
                "seed_founder_after": g("07_Captacao_Dilucao", "F8"),
            },
            "step_up_milestones_usd": [g("01_Resumo_Executivo", f"E{r}") for r in range(33, 38)],
            "step_up_multiples": [g("01_Resumo_Executivo", f"G{r}") for r in range(33, 38)],
        },
    }
    return summary


if __name__ == "__main__":
    res = audit_workbook(XLSX_PATH)
    print(json.dumps(res, indent=2, ensure_ascii=False))
    if res["status"] != "OK":
        sys.exit(1)
