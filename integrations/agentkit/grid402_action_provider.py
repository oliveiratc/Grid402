"""
Grid402 Action Provider para Coinbase AgentKit (Python)

Permite que agentes autonomos com carteiras CDP (Coinbase Developer Platform)
na rede Base ou Session Pass pre-pago consultem todos os 31 micro-servicos
do Grid402 com auto-liquidacao x402 e confirmacao on-chain.
"""

from typing import Any, Dict, List, Optional
import json
import os
import ssl
import time
import urllib.error
import urllib.parse
import urllib.request

try:
    from pydantic import BaseModel, Field

    class CnpjInput(BaseModel):
        cnpj: str = Field(description="Numero do CNPJ (14 digitos com ou sem pontuacao)")

    class CepInput(BaseModel):
        code: str = Field(description="Numero do CEP brasileiro (8 digitos)")

    class DnsInput(BaseModel):
        domain: str = Field(description="Nome de dominio para resolucao DNS")

    class SslInput(BaseModel):
        host: str = Field(description="Nome de host para inspecao de certificado TLS/SSL")

    class AsnInput(BaseModel):
        ip: str = Field(description="Endereco IP para consulta de BGP e numero ASN")

    class IndicatorsInput(BaseModel):
        pass

    class HolidaysInput(BaseModel):
        year: Optional[int] = Field(default=None, description="Ano de referencia para feriados (ex: 2026)")

    class WorkdaysInput(BaseModel):
        start_date: str = Field(description="Data inicial no formato AAAA-MM-DD")
        end_date: Optional[str] = Field(default=None, description="Data final no formato AAAA-MM-DD")
        days: Optional[int] = Field(default=None, description="Quantidade de dias uteis para adicao")

    class ExtractInput(BaseModel):
        url: str = Field(description="URL publica HTTP/HTTPS para extracao em Markdown")
        max_chars: Optional[int] = Field(default=None, description="Limite maximo de caracteres (500-25000)")

    class EmailVerifyInput(BaseModel):
        email: str = Field(description="Endereco de e-mail corporativo para auditoria Zero-PII via POST JSON")

    class TokenSafetyInput(BaseModel):
        address: str = Field(description="Endereco do token (EVM 0x... ou Solana Base58)")
        chain: Optional[str] = Field(default=None, description="Rede opcional: base, ethereum, polygon, arbitrum, solana")

    class PredictionMarketsInput(BaseModel):
        q: Optional[str] = Field(default=None, description="Filtro opcional de palavra-chave")
        source: Optional[str] = Field(default=None, description="Fonte: all, polymarket, kalshi")
        status: Optional[str] = Field(default=None, description="Status: active ou closed")
        limit: Optional[int] = Field(default=None, description="Limite maximo de mercados (1-20)")

    class SecCompanyInput(BaseModel):
        ticker: Optional[str] = Field(default=None, description="Ticker da empresa nos EUA (ex: AAPL)")
        cik: Optional[str] = Field(default=None, description="Codigo CIK SEC (1 a 10 digitos)")
        forms: Optional[str] = Field(default=None, description="Formularios SEC separados por virgula (ex: 10-K,10-Q)")
        limit: Optional[int] = Field(default=None, description="Limite maximo de filings (1-25)")
        include_facts: Optional[bool] = Field(default=None, description="Incluir fatos financeiros XBRL US-GAAP")

    class VulnAuditInput(BaseModel):
        ecosystem: Optional[str] = Field(default=None, description="Ecossistema (npm, PyPI, Go, Maven, Packagist, crates.io)")
        package: Optional[str] = Field(default=None, description="Nome do pacote a auditar")
        version: Optional[str] = Field(default=None, description="Versao especifica do pacote (opcional)")
        id: Optional[str] = Field(default=None, description="ID direto CVE ou GHSA (opcional)")

    class ChainTelemetryInput(BaseModel):
        chain: Optional[str] = Field(default="base", description="Rede alvo: base, ethereum, polygon, arbitrum ou solana")

    class BatchInput(BaseModel):
        items: List[Dict[str, Any]] = Field(description="Lista de 1 a 5 sub-requisicoes {service, params}")

    class VerifyInput(BaseModel):
        payload: Any = Field(description="Payload JSON contendo a chave _oracle_proof a ser verificada")

except ImportError:
    class BaseModel:  # type: ignore
        pass

    class CnpjInput(BaseModel):  # type: ignore
        pass

    class CepInput(BaseModel):  # type: ignore
        pass

    class DnsInput(BaseModel):  # type: ignore
        pass

    class SslInput(BaseModel):  # type: ignore
        pass

    class AsnInput(BaseModel):  # type: ignore
        pass

    class IndicatorsInput(BaseModel):  # type: ignore
        pass

    class HolidaysInput(BaseModel):  # type: ignore
        pass

    class WorkdaysInput(BaseModel):  # type: ignore
        pass

    class ExtractInput(BaseModel):  # type: ignore
        pass

    class EmailVerifyInput(BaseModel):  # type: ignore
        pass

    class TokenSafetyInput(BaseModel):  # type: ignore
        pass

    class PredictionMarketsInput(BaseModel):  # type: ignore
        pass

    class SecCompanyInput(BaseModel):  # type: ignore
        pass

    class VulnAuditInput(BaseModel):  # type: ignore
        pass

    class ChainTelemetryInput(BaseModel):  # type: ignore
        pass

    class BatchInput(BaseModel):  # type: ignore
        pass

    class VerifyInput(BaseModel):  # type: ignore
        pass


GRID402_ORACLE_WALLET = "0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90"
BASE_USDC_CONTRACT = "0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913"


def _encode_erc20_transfer_data(recipient: str, raw_units: int) -> str:
    clean_recipient = str(recipient or "").lower().replace("0x", "").rjust(64, "0")
    amount_hex = hex(int(raw_units))[2:].rjust(64, "0")
    return f"0xa9059cbb{clean_recipient}{amount_hex}"


class Grid402ActionProvider:
    """Provedor de acoes do Grid402 compativel com Coinbase AgentKit e LangChain."""

    def __init__(
        self,
        base_url: str = "https://grid402.online",
        sandbox: bool = False,
        session_pass: Optional[str] = None,
    ):
        self.base_url = base_url.rstrip("/")
        self.sandbox = sandbox
        self.session_pass = session_pass or os.environ.get("GRID402_SESSION_PASS") or None

    def _get_ssl_context(self) -> ssl.SSLContext:
        return ssl.create_default_context()

    def _send_and_confirm_usdc(
        self,
        wallet_provider: Any,
        recipient: str,
        price_usdc: str,
        raw_units: int,
        token_contract: str,
    ) -> str:
        if callable(getattr(wallet_provider, "send_transaction", None)):
            calldata = _encode_erc20_transfer_data(recipient, raw_units)
            transfer_result = wallet_provider.send_transaction(
                {"to": token_contract, "data": calldata, "value": 0}
            )
        elif callable(getattr(wallet_provider, "transfer", None)):
            transfer_result = wallet_provider.transfer(
                to=recipient,
                amount=price_usdc,
                asset_id="usdc",
            )
        else:
            raise RuntimeError("wallet_provider deve implementar send_transaction() ou transfer().")

        if isinstance(transfer_result, str):
            tx_hash = transfer_result
        elif isinstance(transfer_result, dict):
            tx_hash = str(
                transfer_result.get("transaction_hash")
                or transfer_result.get("transactionHash")
                or transfer_result.get("hash")
                or ""
            )
        else:
            tx_hash = str(
                getattr(transfer_result, "transaction_hash", None)
                or getattr(transfer_result, "hash", None)
                or transfer_result
            )

        wait_fn = getattr(transfer_result, "wait", None)
        wait_receipt_fn = getattr(wallet_provider, "wait_for_transaction_receipt", None)
        if callable(wait_fn):
            wait_fn()
        elif callable(wait_receipt_fn):
            wait_receipt_fn(tx_hash)
        else:
            time.sleep(2.5)

        return tx_hash

    def _execute_with_settlement(
        self,
        path: str,
        params: Optional[Dict[str, Any]] = None,
        wallet_provider: Any = None,
        method: str = "GET",
        json_body: Optional[Dict[str, Any]] = None,
        extra_headers: Optional[Dict[str, str]] = None,
    ) -> Dict[str, Any]:
        params = params or {}
        query_string = urllib.parse.urlencode({k: v for k, v in params.items() if v is not None and v != ""})
        url = f"{self.base_url}{path}"
        if query_string:
            url += f"?{query_string}"

        headers = {
            "Accept": "application/json",
            "User-Agent": "Grid402-CoinbaseAgentKit-Python/2.1",
        }
        if extra_headers:
            headers.update(extra_headers)

        if self.session_pass:
            headers["X-Payment"] = str(self.session_pass).strip()
        elif self.sandbox:
            headers["X-Payment"] = "demo"

        req_method = method.upper()
        req_data: Optional[bytes] = None
        if json_body is not None:
            if req_method == "GET":
                req_method = "POST"
            headers["Content-Type"] = "application/json"
            req_data = json.dumps(json_body).encode("utf-8")

        req = urllib.request.Request(url, data=req_data, headers=headers, method=req_method)
        ctx = self._get_ssl_context()

        # 1. Primeira requisicao
        try:
            with urllib.request.urlopen(req, context=ctx, timeout=12) as response:
                return json.loads(response.read().decode("utf-8"))
        except urllib.error.HTTPError as e:
            # 2. Se retornou HTTP 402 Payment Required
            if e.code == 402:
                challenge = json.loads(e.read().decode("utf-8"))

                if wallet_provider is not None and not self.sandbox:
                    price_usdc = str(challenge.get("price_usdc", "0.0050"))
                    raw_units = int(challenge.get("price_raw_units") or round(float(price_usdc) * 1_000_000) or 5000)
                    recipient = str(challenge.get("recipient_wallet") or GRID402_ORACLE_WALLET)
                    token_contract = str(challenge.get("token_contract") or BASE_USDC_CONTRACT)

                    try:
                        tx_hash = self._send_and_confirm_usdc(
                            wallet_provider, recipient, price_usdc, raw_units, token_contract
                        )

                        headers["X-Payment"] = tx_hash
                        retry_req = urllib.request.Request(url, data=req_data, headers=headers, method=req_method)
                        try:
                            with urllib.request.urlopen(retry_req, context=ctx, timeout=12) as retry_res:
                                status_code = getattr(retry_res, "status", 200)
                                data = json.loads(retry_res.read().decode("utf-8"))
                                if status_code == 200:
                                    data["_x402_settlement"] = {
                                        "settled": True,
                                        "tx_hash": tx_hash,
                                        "price_usdc": price_usdc,
                                        "network": "Base",
                                        "token": "USDC",
                                    }
                                    return data
                                return {
                                    "payment_required": status_code == 402,
                                    "error": f"Post-payment request failed with HTTP {status_code}",
                                    "http_status": status_code,
                                    "server_response": data,
                                    "_x402_settlement": {
                                        "settled": False,
                                        "tx_hash": tx_hash,
                                        "price_usdc": price_usdc,
                                        "network": "Base",
                                        "token": "USDC",
                                    },
                                }
                        except urllib.error.HTTPError as retry_err:
                            retry_raw = retry_err.read().decode("utf-8")
                            try:
                                retry_data = json.loads(retry_raw)
                            except Exception:
                                retry_data = {"raw_body": retry_raw}
                            return {
                                "payment_required": retry_err.code == 402,
                                "error": f"Post-payment request failed with HTTP {retry_err.code}",
                                "http_status": retry_err.code,
                                "server_response": retry_data,
                                "_x402_settlement": {
                                    "settled": False,
                                    "tx_hash": tx_hash,
                                    "price_usdc": price_usdc,
                                    "network": "Base",
                                    "token": "USDC",
                                },
                            }
                    except Exception as pay_err:
                        challenge["payment_error"] = str(pay_err)
                        challenge["payment_required"] = True
                        return challenge

                return challenge
            raise

    def get_summary(self) -> Dict[str, Any]:
        return self._execute_with_settlement("/status")

    def query_cnpj(self, cnpj: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/cnpj", {"cnpj": cnpj}, wallet_provider)

    def query_cep(self, code: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/cep", {"code": code}, wallet_provider)

    def query_forex(self, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/forex", {}, wallet_provider)

    def query_crypto(self, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/crypto", {}, wallet_provider)

    def query_dns(self, domain: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/dns", {"domain": domain}, wallet_provider)

    def query_ssl(self, host: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/ssl", {"host": host}, wallet_provider)

    def query_asn(self, ip: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/asn", {"ip": ip}, wallet_provider)

    def query_indicators(self, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/indicators", {}, wallet_provider)

    def query_holidays(self, year: Optional[int] = None, wallet_provider: Any = None) -> Dict[str, Any]:
        params: Dict[str, Any] = {}
        if year is not None:
            params["year"] = str(year)
        return self._execute_with_settlement("/api/v1/holidays", params, wallet_provider)

    def query_workdays(
        self,
        start_date: str,
        end_date: Optional[str] = None,
        days: Optional[int] = None,
        wallet_provider: Any = None,
    ) -> Dict[str, Any]:
        params: Dict[str, Any] = {"start_date": start_date}
        if end_date:
            params["end_date"] = end_date
        if days is not None:
            params["days"] = str(days)
        return self._execute_with_settlement("/api/v1/workdays", params, wallet_provider)

    def query_sanctions(self, cnpj: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/sanctions", {"cnpj": cnpj}, wallet_provider)

    def query_simples(self, cnpj: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/simples", {"cnpj": cnpj}, wallet_provider)

    def query_compliance(self, cnpj: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/compliance", {"cnpj": cnpj}, wallet_provider)

    def query_dossier_360(self, cnpj: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/dossier", {"cnpj": cnpj}, wallet_provider)

    def query_domain_audit(self, domain: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/domain-audit", {"domain": domain}, wallet_provider)

    def query_kyb_audit(self, cnpj: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/kyb-audit", {"cnpj": cnpj}, wallet_provider)

    def query_market_snapshot(self, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/market-snapshot", {}, wallet_provider)

    def query_lei(self, lei: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/lei", {"lei": lei}, wallet_provider)

    def query_ofac(self, target: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/ofac", {"target": target}, wallet_provider)

    def query_notarize(self, content: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/notarize", {"content": content}, wallet_provider)

    def query_global_markets(
        self, market: Optional[str] = None, base: Optional[str] = None, date: Optional[str] = None, wallet_provider: Any = None
    ) -> Dict[str, Any]:
        return self._execute_with_settlement(
            "/api/v1/global-markets", {"market": market, "base": base, "date": date}, wallet_provider
        )

    def query_extract(self, url: str, max_chars: Optional[int] = None, wallet_provider: Any = None) -> Dict[str, Any]:
        params: Dict[str, Any] = {"url": url}
        if max_chars is not None:
            params["max_chars"] = str(max_chars)
        return self._execute_with_settlement("/api/v1/extract", params, wallet_provider)

    def query_email_verify(self, email: str, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement(
            "/api/v1/email-verify",
            params={},
            wallet_provider=wallet_provider,
            method="POST",
            json_body={"email": str(email or "").strip()},
        )

    def query_token_safety(
        self,
        address: str,
        chain: Optional[str] = None,
        wallet_provider: Any = None,
    ) -> Dict[str, Any]:
        known_chains = {"base", "ethereum", "eth", "polygon", "matic", "arbitrum", "arb", "solana", "sol"}
        addr_val = str(address or "").strip()
        chain_val = str(chain).strip() if chain is not None else ""
        if addr_val.lower() in known_chains and chain_val and (chain_val.startswith("0x") or len(chain_val) >= 32):
            addr_val, chain_val = chain_val, addr_val
        params: Dict[str, Any] = {"address": addr_val}
        if chain_val:
            params["chain"] = chain_val
        return self._execute_with_settlement("/api/v1/token-safety", params, wallet_provider)

    def query_prediction_markets(
        self,
        q: Optional[str] = None,
        source: Optional[str] = None,
        status: Optional[str] = None,
        limit: Optional[int] = None,
        query: Optional[str] = None,
        wallet_provider: Any = None,
    ) -> Dict[str, Any]:
        search_q = q if q is not None else query
        params: Dict[str, Any] = {}
        if search_q is not None and str(search_q).strip():
            params["q"] = str(search_q).strip()
        if source is not None and str(source).strip():
            params["source"] = str(source).strip()
        if status is not None and str(status).strip():
            params["status"] = str(status).strip()
        if limit is not None:
            params["limit"] = str(limit)
        return self._execute_with_settlement("/api/v1/prediction-markets", params, wallet_provider)

    def query_sec_company(
        self,
        ticker: Optional[str] = None,
        cik: Optional[str] = None,
        forms: Optional[str] = None,
        limit: Optional[int] = None,
        include_facts: Optional[bool] = None,
        wallet_provider: Any = None,
    ) -> Dict[str, Any]:
        params: Dict[str, Any] = {}
        if ticker is not None and str(ticker).strip():
            params["ticker"] = str(ticker).strip()
        if cik is not None and str(cik).strip():
            params["cik"] = str(cik).strip()
        if forms is not None and str(forms).strip():
            params["forms"] = str(forms).strip()
        if limit is not None:
            params["limit"] = str(limit)
        if include_facts is not None:
            params["include_facts"] = "true" if include_facts else "false"
        return self._execute_with_settlement("/api/v1/sec-company", params, wallet_provider)

    def query_vuln_audit(
        self,
        package: Optional[str] = None,
        ecosystem: Optional[str] = None,
        version: Optional[str] = None,
        id: Optional[str] = None,
        wallet_provider: Any = None,
    ) -> Dict[str, Any]:
        params: Dict[str, Any] = {}
        if id is not None and str(id).strip() and not (package and str(package).strip()):
            params["id"] = str(id).strip()
        else:
            if ecosystem is not None and str(ecosystem).strip():
                params["ecosystem"] = str(ecosystem).strip()
            elif package is not None and str(package).strip():
                params["ecosystem"] = "npm"
            if package is not None and str(package).strip():
                params["package"] = str(package).strip()
            if version is not None and str(version).strip():
                params["version"] = str(version).strip()
            if id is not None and str(id).strip():
                params["id"] = str(id).strip()
        return self._execute_with_settlement("/api/v1/vuln-audit", params, wallet_provider)

    def query_chain_telemetry(
        self,
        chain: str = "base",
        protocol: Optional[str] = None,
        wallet_provider: Any = None,
    ) -> Dict[str, Any]:
        params: Dict[str, Any] = {"chain": str(chain or "base").strip() or "base"}
        if protocol is not None and str(protocol).strip():
            params["protocol"] = str(protocol).strip()
        return self._execute_with_settlement("/api/v1/chain-telemetry", params, wallet_provider)

    def query_batch(
        self,
        items: List[Dict[str, Any]],
        idempotency_key: Optional[str] = None,
        wallet_provider: Any = None,
    ) -> Dict[str, Any]:
        extra_headers = {"Idempotency-Key": idempotency_key} if idempotency_key else None
        return self._execute_with_settlement(
            "/api/v1/batch",
            params={},
            wallet_provider=wallet_provider,
            method="POST",
            json_body={"items": list(items)},
            extra_headers=extra_headers,
        )

    def query_abn(
        self,
        abn: Optional[str] = None,
        acn: Optional[str] = None,
        wallet_provider: Any = None,
    ) -> Dict[str, Any]:
        params: Dict[str, Any] = {}
        if abn is not None and str(abn).strip():
            params["abn"] = "".join(ch for ch in str(abn) if ch.isdigit())
        if acn is not None and str(acn).strip():
            params["acn"] = "".join(ch for ch in str(acn) if ch.isdigit())
        return self._execute_with_settlement("/api/v1/abn", params, wallet_provider)

    def query_bcb_sgs(
        self,
        series: int,
        last: Optional[int] = None,
        start: Optional[str] = None,
        end: Optional[str] = None,
        wallet_provider: Any = None,
    ) -> Dict[str, Any]:
        params: Dict[str, Any] = {"series": int(series)}
        if last is not None:
            params["last"] = int(last)
        if start is not None and str(start).strip():
            params["start"] = str(start).strip()
        if end is not None and str(end).strip():
            params["end"] = str(end).strip()
        return self._execute_with_settlement("/api/v1/bcb-sgs", params, wallet_provider)

    def query_inflation_br(self, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/inflation-br", {}, wallet_provider)

    def query_macro_br(self, wallet_provider: Any = None) -> Dict[str, Any]:
        return self._execute_with_settlement("/api/v1/macro-br", {}, wallet_provider)

    def verify_proof(self, payload: Any) -> Dict[str, Any]:
        url = f"{self.base_url}/api/v1/verify"
        post_data = payload if isinstance(payload, str) else json.dumps(payload)
        req = urllib.request.Request(
            url,
            data=post_data.encode("utf-8"),
            headers={
                "Content-Type": "application/json",
                "Accept": "application/json",
                "User-Agent": "Grid402-CoinbaseAgentKit-Python/2.1",
            },
            method="POST",
        )
        ctx = self._get_ssl_context()
        with urllib.request.urlopen(req, context=ctx, timeout=10) as resp:
            return json.loads(resp.read().decode("utf-8"))

    # Aliases no padrao snake_case das ferramentas MCP
    get_cnpj = query_cnpj
    get_cep = query_cep
    get_forex = query_forex
    get_crypto = query_crypto
    get_dns = query_dns
    get_ssl = query_ssl
    get_asn = query_asn
    get_indicators = query_indicators
    get_holidays = query_holidays
    get_workdays = query_workdays
    get_sanctions = query_sanctions
    get_simples = query_simples
    get_compliance = query_compliance
    get_dossier_360 = query_dossier_360
    get_domain_audit = query_domain_audit
    get_kyb_audit = query_kyb_audit
    get_market_snapshot = query_market_snapshot
    get_lei = query_lei
    get_ofac = query_ofac
    notarize = query_notarize
    get_global_markets = query_global_markets
    extract = query_extract
    email_verify = query_email_verify
    token_safety = query_token_safety
    get_token_safety = query_token_safety
    prediction_markets = query_prediction_markets
    get_prediction_markets = query_prediction_markets
    sec_company = query_sec_company
    get_sec_company = query_sec_company
    vuln_audit = query_vuln_audit
    get_vuln_audit = query_vuln_audit
    chain_telemetry = query_chain_telemetry
    get_chain_telemetry = query_chain_telemetry
    batch = query_batch
    get_batch = query_batch
    abn = query_abn
    get_abn = query_abn
    bcb_sgs = query_bcb_sgs
    get_bcb_sgs = query_bcb_sgs
    inflation_br = query_inflation_br
    get_inflation_br = query_inflation_br
    macro_br = query_macro_br
    get_macro_br = query_macro_br
    verify_proof_alias = verify_proof
