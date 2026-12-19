"""
Cliente HTTP oficial para a API de Micropagamentos Grid402.
"""

from typing import Any, Dict, List, Optional, Union
import hashlib
import json
import ssl
import urllib.error
import urllib.parse
import urllib.request

from grid402.exceptions import Grid402Error, Grid402PaymentRequiredError
from grid402.models import OracleVerificationResult, WorkdaysResponse


DEFAULT_ENDPOINT = "https://grid402.online"
DEFAULT_RAPIDAPI_HOST = "grid402-open-data-kyb-ai-utilities.p.rapidapi.com"
GRID402_ORACLE_WALLET = "0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90"
DEFAULT_ORACLE_PUBKEY = """-----BEGIN PUBLIC KEY-----
MFYwEAYHKoZIzj0CAQYFK4EEAAoDQgAEq8MF77hj4TAO3ktuRu5GPRdXQP9m9JhO
c89Y7XGoNGECnG/UiuoqDB/Y7/2s9ww3J7zJ8mC83Zc/Kd0FeDutaQ==
-----END PUBLIC KEY-----"""


def canonicalize_payload(data: Any) -> Any:
    """Normaliza recursivamente o objeto ordenando chaves e excluindo metadados transientes."""
    if data is None or not isinstance(data, (dict, list)):
        return data
    exclude = {"_oracle_proof", "sandbox_info", "_x402_settlement"}
    if isinstance(data, list):
        return [canonicalize_payload(item) for item in data]
    clean: Dict[str, Any] = {}
    for k in sorted(data.keys()):
        if k not in exclude:
            clean[k] = canonicalize_payload(data[k])
    return clean


def compute_data_hash(data: Any) -> str:
    """Calcula o hash SHA-256 em hexadecimal prefixado com 0x do payload normalizado."""
    clean = canonicalize_payload(data)
    serialized = json.dumps(clean, separators=(",", ":"), sort_keys=True, ensure_ascii=False)
    digest = hashlib.sha256(serialized.encode("utf-8")).hexdigest()
    return f"0x{digest}"


def verify_oracle_proof(
    response: Any,
    expected_oracle_address: Optional[str] = None,
    oracle_public_key: Optional[str] = None,
) -> OracleVerificationResult:
    """Valida a prova criptografica de oraculo emitida pelo Grid402."""
    if hasattr(response, "_raw_data") and isinstance(response._raw_data, dict):
        data_dict = response._raw_data
    elif hasattr(response, "model_dump"):
        data_dict = response.model_dump(exclude_none=True, by_alias=True)
    elif isinstance(response, dict):
        data_dict = dict(response)
    else:
        return OracleVerificationResult(valid=False, error="InvalidPayloadType")

    proof_raw = data_dict.get("_oracle_proof")
    if not proof_raw or not isinstance(proof_raw, dict):
        return OracleVerificationResult(valid=False, error="MissingProofBlock")

    computed_hash = compute_data_hash(data_dict)
    received_hash = proof_raw.get("data_hash")

    if computed_hash != received_hash:
        return OracleVerificationResult(
            valid=False,
            error="DataHashMismatch",
            expected_hash=computed_hash,
            received_hash=received_hash,
        )

    expected_addr = (expected_oracle_address or GRID402_ORACLE_WALLET).lower()
    proof_addr = str(proof_raw.get("oracle_address") or "").lower()
    if expected_addr and proof_addr != expected_addr:
        return OracleVerificationResult(
            valid=False,
            error="OracleAddressMismatch",
            oracle_address=proof_addr,
        )

    timestamp = int(proof_raw.get("timestamp") or 0)
    is_sandbox = bool(proof_raw.get("sandbox"))
    mode_str = "sandbox" if is_sandbox else "mainnet"
    message_to_sign = f"{computed_hash}:{timestamp}:{mode_str}".encode("utf-8")

    sig_hex = str(proof_raw.get("signature") or "").replace("0x", "")
    if not sig_hex:
        return OracleVerificationResult(valid=False, error="MissingSignature")

    try:
        sig_bytes = bytes.fromhex(sig_hex)
    except ValueError:
        return OracleVerificationResult(valid=False, error="MalformedSignatureHex")

    pub_pem = (oracle_public_key or DEFAULT_ORACLE_PUBKEY).encode("utf-8")

    try:
        from cryptography.hazmat.primitives.serialization import load_pem_public_key
        from cryptography.hazmat.primitives.asymmetric import ec
        from cryptography.hazmat.primitives import hashes

        pubkey = load_pem_public_key(pub_pem)
        pubkey.verify(sig_bytes, message_to_sign, ec.ECDSA(hashes.SHA256()))

        return OracleVerificationResult(
            valid=True,
            oracle_address=proof_addr,
            timestamp=timestamp,
            sandbox=is_sandbox,
        )
    except Exception as exc:
        return OracleVerificationResult(
            valid=False,
            error=f"InvalidSignature: {exc}",
            oracle_address=proof_addr,
            timestamp=timestamp,
            sandbox=is_sandbox,
        )


class Grid402Client:
    """
    Cliente Python para consumo das ferramentas públicas do Grid402.
    
    Suporta modo de producao na Base Mainnet, modo Sandbox gratuito para testes
    e tratamento estruturado de desafios HTTP 402.
    """

    def __init__(
        self,
        base_url: str = DEFAULT_ENDPOINT,
        sandbox: bool = False,
        payment_tx_hash: Optional[str] = None,
        session_pass: Optional[str] = None,
        rapidapi_key: Optional[str] = None,
        rapidapi_host: Optional[str] = None,
        timeout: int = 10,
        raise_for_payment: bool = False,
    ):
        """
        Inicializa uma nova instancia do Grid402Client.
        
        Args:
            base_url: Endereco base da API do Grid402.
            sandbox: Se True, ativa o modo Sandbox gratuito para homologacao sem custo.
            payment_tx_hash: Hash de transacao USDC opcional padrao para as requisicoes.
            session_pass: Token pass_g402_... opcional para chamadas pre-pagas em <15ms.
            rapidapi_key: Chave X-RapidAPI-Key opcional para assinaturas RapidAPI Hub.
            rapidapi_host: Host proxy RapidAPI (default: grid402-open-data-kyb-ai-utilities.p.rapidapi.com).
            timeout: Tempo limite em segundos para cada requisicao HTTP.
            raise_for_payment: Se True, lanca Grid402PaymentRequiredError ao receber HTTP 402.
                              Se False, retorna o dicionario com o desafio e dados parciais.
        """
        import os
        self.base_url = base_url.rstrip("/")
        self.sandbox = sandbox
        self.session_pass = session_pass or os.environ.get("GRID402_SESSION_PASS") or None
        self.rapidapi_key = rapidapi_key or os.environ.get("GRID402_RAPIDAPI_KEY") or None
        raw_rapid_host = rapidapi_host or os.environ.get("GRID402_RAPIDAPI_HOST") or DEFAULT_RAPIDAPI_HOST
        self.rapidapi_host = raw_rapid_host.replace("https://", "").replace("http://", "").split("/")[0].strip()
        self.payment_tx_hash = payment_tx_hash or self.session_pass
        self.timeout = timeout
        self.raise_for_payment = raise_for_payment

    def _get_ssl_context(self) -> ssl.SSLContext:
        return ssl.create_default_context()

    def _request(
        self,
        path: str,
        params: Optional[Dict[str, Any]] = None,
        payment_tx_hash: Optional[str] = None,
        method: str = "GET",
        json_body: Optional[Dict[str, Any]] = None,
    ) -> Dict[str, Any]:
        """Executa a requisicao HTTP para a API Grid402."""
        filtered_params = {k: v for k, v in (params or {}).items() if v is not None}
        query_string = urllib.parse.urlencode(filtered_params)

        headers = {
            "Accept": "application/json",
            "User-Agent": "Grid402-Python-SDK/2.8.0",
        }

        active_tx_hash = payment_tx_hash or self.payment_tx_hash
        use_rapidapi_proxy = bool(self.rapidapi_key and not active_tx_hash)

        effective_base_url = self.base_url
        if use_rapidapi_proxy:
            if ".p.rapidapi.com" in self.base_url:
                parsed = urllib.parse.urlparse(self.base_url)
                rapid_host_header = parsed.netloc or self.rapidapi_host
            else:
                effective_base_url = f"https://{self.rapidapi_host}"
                rapid_host_header = self.rapidapi_host
            headers["X-RapidAPI-Key"] = str(self.rapidapi_key).strip()
            headers["X-RapidAPI-Host"] = rapid_host_header
        elif active_tx_hash:
            headers["X-Payment"] = active_tx_hash
        elif self.sandbox:
            headers["X-Payment"] = "demo"

        url = f"{effective_base_url}{path}"
        if query_string:
            url += f"?{query_string}"

        req_method = method.upper()
        req_data: Optional[bytes] = None
        if json_body is not None:
            if req_method == "GET":
                req_method = "POST"
            headers["Content-Type"] = "application/json"
            req_data = json.dumps(json_body).encode("utf-8")

        req = urllib.request.Request(url, data=req_data, headers=headers, method=req_method)
        ctx = self._get_ssl_context()

        try:
            with urllib.request.urlopen(req, context=ctx, timeout=self.timeout) as response:
                return json.loads(response.read().decode("utf-8"))
        except urllib.error.HTTPError as exc:
            raw_body = exc.read().decode("utf-8")
            try:
                error_data = json.loads(raw_body)
            except Exception:
                error_data = {"error": raw_body, "status_code": exc.code}

            if exc.code == 402:
                if self.raise_for_payment:
                    raise Grid402PaymentRequiredError(error_data) from exc
                error_data["payment_required"] = True
                return error_data

            raise Grid402Error(
                f"Erro na API Grid402 (HTTP {exc.code}): {error_data.get('error') or raw_body}"
            ) from exc
        except urllib.error.URLError as exc:
            raise Grid402Error(f"Falha de conexao com {self.base_url}: {exc.reason}") from exc

    def get_summary(self) -> Dict[str, Any]:
        """Consulta o resumo e status operacional consolidado do Grid402 (gratuito)."""
        return self._request("/status")

    def get_forex(self, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Consulta cotacoes fiduciarias oficiais em tempo real de USD, EUR e GBP para BRL."""
        return self._request("/api/v1/forex", payment_tx_hash=payment_tx_hash)

    def get_crypto(
        self, symbol: Optional[str] = None, payment_tx_hash: Optional[str] = None
    ) -> Dict[str, Any]:
        """Consulta precos de mercado spot de criptoativos em tempo real."""
        params = {"symbol": symbol} if symbol else {}
        return self._request("/api/v1/crypto", params=params, payment_tx_hash=payment_tx_hash)

    def get_dns(self, domain: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Executa resolucao DNS autoritativa de registros A, AAAA, MX, TXT, NS e CNAME."""
        return self._request("/api/v1/dns", params={"domain": domain}, payment_tx_hash=payment_tx_hash)

    def get_ssl(self, host: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Inspeciona e valida o certificado TLS e SSL na porta 443 de um host remoto."""
        return self._request("/api/v1/ssl", params={"host": host}, payment_tx_hash=payment_tx_hash)

    def get_asn(
        self, ip: Optional[str] = None, payment_tx_hash: Optional[str] = None
    ) -> Dict[str, Any]:
        """Consulta inteligencia de rede BGP, identificando numero de ASN e organizacao."""
        params = {"ip": ip} if ip else {}
        return self._request("/api/v1/asn", params=params, payment_tx_hash=payment_tx_hash)

    def get_cep(self, code: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Consulta a base publica de enderecamento postal brasileiro e codigo IBGE por CEP."""
        return self._request("/api/v1/cep", params={"code": code}, payment_tx_hash=payment_tx_hash)

    def get_cnpj(self, cnpj: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Consulta dados cadastrais publicos de Pessoa Juridica na Receita Federal."""
        return self._request("/api/v1/cnpj", params={"cnpj": cnpj}, payment_tx_hash=payment_tx_hash)

    def get_indicators(self, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Consulta indicadores economicos oficiais (Selic, CDI e IPCA) do Banco Central e IBGE."""
        return self._request("/api/v1/indicators", payment_tx_hash=payment_tx_hash)

    def get_holidays(
        self, year: Optional[int] = None, payment_tx_hash: Optional[str] = None
    ) -> Dict[str, Any]:
        """Consulta calendario oficial de feriados nacionais e bancarios (ANBIMA e Febraban)."""
        params = {"year": year} if year is not None else {}
        return self._request("/api/v1/holidays", params=params, payment_tx_hash=payment_tx_hash)

    def get_workdays(
        self,
        start_date: Optional[str] = None,
        end_date: Optional[str] = None,
        days: Optional[int] = None,
        date: Optional[str] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Any:
        """Calcula dias uteis financeiros e projecoes de vencimento na convencao ANBIMA."""
        params: Dict[str, Any] = {}
        if start_date is not None:
            params["start_date"] = start_date
        if end_date is not None:
            params["end_date"] = end_date
        if days is not None:
            params["days"] = days
        if date is not None:
            params["date"] = date
        raw = self._request("/api/v1/workdays", params=params, payment_tx_hash=payment_tx_hash)
        if isinstance(raw, dict) and raw.get("status") == "success":
            inst = WorkdaysResponse(**raw)
            inst._raw_data = raw
            return inst
        return raw

    def get_sanctions(self, cnpj: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Consulta sancoes administrativas nos cadastros CEIS e CNEP da CGU."""
        clean = "".join(ch for ch in str(cnpj or "") if ch.isdigit())
        return self._request("/api/v1/sanctions", params={"cnpj": clean}, payment_tx_hash=payment_tx_hash)

    def get_simples(self, cnpj: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Consulta enquadramento no Simples Nacional e MEI (SIMEI)."""
        clean = "".join(ch for ch in str(cnpj or "") if ch.isdigit())
        return self._request("/api/v1/simples", params={"cnpj": clean}, payment_tx_hash=payment_tx_hash)

    def get_compliance(self, cnpj: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Calcula o Compliance Score 360 (0 a 100) cruzando Receita Federal e CGU."""
        clean = "".join(ch for ch in str(cnpj or "") if ch.isdigit())
        return self._request("/api/v1/compliance", params={"cnpj": clean}, payment_tx_hash=payment_tx_hash)

    def get_dossier_360(self, cnpj: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Dossie 360 KYB Premium com Veredito Sintetizado para IA (APPROVED, FLAGGED, REJECTED)."""
        clean = "".join(ch for ch in str(cnpj or "") if ch.isdigit())
        return self._request("/api/v1/dossier", params={"cnpj": clean}, payment_tx_hash=payment_tx_hash)

    def get_dossier(self, cnpj: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Alias para get_dossier_360."""
        return self.get_dossier_360(cnpj, payment_tx_hash=payment_tx_hash)

    def get_domain_audit(self, domain: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Auditoria completa de infraestrutura de dominio (DNS + TLS/SSL + BGP/ASN)."""
        return self._request("/api/v1/domain-audit", params={"domain": domain}, payment_tx_hash=payment_tx_hash)

    def get_kyb_audit(self, cnpj: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Auditoria corporativa global KYB em chamada unica (CNPJ + OFAC/ONU + GLEIF LEI)."""
        clean = "".join(ch for ch in str(cnpj or "") if ch.isdigit())
        return self._request("/api/v1/kyb-audit", params={"cnpj": clean}, payment_tx_hash=payment_tx_hash)

    def get_market_snapshot(self, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Panorama financeiro e macroeconomico consolidado em chamada unica."""
        return self._request("/api/v1/market-snapshot", payment_tx_hash=payment_tx_hash)

    def get_lei(self, lei: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Consulta identidade corporativa internacional oficial (ISO 17442) via GLEIF."""
        return self._request("/api/v1/lei", params={"lei": lei.strip()}, payment_tx_hash=payment_tx_hash)

    def get_ofac(self, target: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Triagem de sancoes globais (OFAC SDN / ONU) e risco AML Web3."""
        return self._request("/api/v1/ofac", params={"target": target.strip()}, payment_tx_hash=payment_tx_hash)

    def notarize(self, content: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Carimbo do tempo criptografico M2M e prova de existencia SHA-256 assinada com ECDSA."""
        return self._request("/api/v1/notarize", params={"content": content}, payment_tx_hash=payment_tx_hash)

    def get_global_markets(
        self,
        market: Optional[str] = None,
        base: Optional[str] = None,
        date: Optional[str] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Calendario de liquidacao de bolsas globais (US, EU, UK, BR) e taxas de cambio BCE."""
        params = {"market": market, "base": base, "date": date}
        return self._request("/api/v1/global-markets", params=params, payment_tx_hash=payment_tx_hash)

    def extract(
        self,
        url: str,
        max_chars: Optional[int] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Extrai paginas web publicas HTTP/HTTPS para Markdown limpo pronto para LLMs e RAG."""
        params: Dict[str, Any] = {"url": url}
        if max_chars is not None:
            params["max_chars"] = max_chars
        return self._request("/api/v1/extract", params=params, payment_tx_hash=payment_tx_hash)

    def email_verify(self, email: str, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Audita entregabilidade de e-mail B2B estritamente Zero-PII via POST JSON (RFC, MX, SPF, DMARC, disposable)."""
        return self._request(
            "/api/v1/email-verify",
            method="POST",
            json_body={"email": str(email or "").strip()},
            payment_tx_hash=payment_tx_hash,
        )

    def token_safety(
        self,
        chain: Optional[str] = None,
        address: Optional[str] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Auditoria multi-chain de seguranca de token e liquidez DEX (GoPlus + DexScreener)."""
        if address is None and chain is not None:
            address = chain
            chain = None
        params: Dict[str, Any] = {}
        if chain is not None and str(chain).strip():
            params["chain"] = str(chain).strip()
        if address is not None and str(address).strip():
            params["address"] = str(address).strip()
        return self._request("/api/v1/token-safety", params=params, payment_tx_hash=payment_tx_hash)

    def prediction_markets(
        self,
        query: Optional[str] = None,
        limit: Optional[int] = None,
        source: Optional[str] = None,
        status: Optional[str] = None,
        q: Optional[str] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Consulta agregador normalizado de mercados preditivos (Polymarket Gamma + Kalshi v2)."""
        search_q = q if q is not None else query
        params: Dict[str, Any] = {}
        if search_q is not None and str(search_q).strip():
            params["q"] = str(search_q).strip()
        if limit is not None:
            params["limit"] = limit
        if source is not None and str(source).strip():
            params["source"] = str(source).strip()
        if status is not None and str(status).strip():
            params["status"] = str(status).strip()
        return self._request("/api/v1/prediction-markets", params=params, payment_tx_hash=payment_tx_hash)

    def sec_company(
        self,
        ticker: Optional[str] = None,
        cik: Optional[str] = None,
        limit: Optional[int] = None,
        forms: Optional[str] = None,
        include_facts: Optional[bool] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Consulta perfil corporativo, filings (10-K/10-Q/8-K) e fatos XBRL na SEC EDGAR."""
        params: Dict[str, Any] = {}
        if ticker is not None and str(ticker).strip():
            params["ticker"] = str(ticker).strip()
        if cik is not None and str(cik).strip():
            params["cik"] = str(cik).strip()
        if limit is not None:
            params["limit"] = limit
        if forms is not None and str(forms).strip():
            params["forms"] = str(forms).strip()
        if include_facts is not None:
            params["include_facts"] = "true" if include_facts else "false"
        return self._request("/api/v1/sec-company", params=params, payment_tx_hash=payment_tx_hash)

    def vuln_audit(
        self,
        package: Optional[str] = None,
        ecosystem: str = "npm",
        version: Optional[str] = None,
        vuln_id: Optional[str] = None,
        id: Optional[str] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Auditoria deterministica de vulnerabilidades por pacote ou CVE/GHSA (OSV.dev + CISA KEV)."""
        target_id = id if id is not None else vuln_id
        params: Dict[str, Any] = {}
        if target_id is not None and str(target_id).strip() and not (package and str(package).strip()):
            params["id"] = str(target_id).strip()
        else:
            if package is not None and str(package).strip():
                params["package"] = str(package).strip()
            if ecosystem is not None and str(ecosystem).strip():
                params["ecosystem"] = str(ecosystem).strip()
            if version is not None and str(version).strip():
                params["version"] = str(version).strip()
            if target_id is not None and str(target_id).strip():
                params["id"] = str(target_id).strip()
        return self._request("/api/v1/vuln-audit", params=params, payment_tx_hash=payment_tx_hash)

    def chain_telemetry(
        self,
        protocol: Optional[str] = None,
        chain: Optional[str] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Telemetria multi-chain em tempo real (bloco/slot RPC, gas e TVL DeFiLlama)."""
        params: Dict[str, Any] = {}
        if protocol is not None and str(protocol).strip():
            params["protocol"] = str(protocol).strip()
        if chain is not None and str(chain).strip():
            params["chain"] = str(chain).strip()
        return self._request("/api/v1/chain-telemetry", params=params, payment_tx_hash=payment_tx_hash)

    def batch(
        self,
        items: List[Dict[str, Any]],
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Executa de 1 a 5 consultas pagas em lote unico via POST /api/v1/batch."""
        return self._request(
            "/api/v1/batch",
            method="POST",
            json_body={"items": list(items)},
            payment_tx_hash=payment_tx_hash,
        )

    def abn(
        self,
        abn: Optional[str] = None,
        acn: Optional[str] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Consulta registro corporativo australiano (ABN/ACN) via ASIC Company Dataset."""
        params: Dict[str, Any] = {}
        if abn is not None and str(abn).strip():
            params["abn"] = "".join(str(abn).split())
        if acn is not None and str(acn).strip():
            params["acn"] = "".join(str(acn).split())
        return self._request("/api/v1/abn", params=params, payment_tx_hash=payment_tx_hash)

    def bcb_sgs(
        self,
        series: Union[int, str],
        last: Optional[int] = None,
        start: Optional[str] = None,
        end: Optional[str] = None,
        payment_tx_hash: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Consulta qualquer serie temporal SGS do Banco Central do Brasil."""
        params: Dict[str, Any] = {"series": str(series).strip()}
        if last is not None:
            params["last"] = last
        if start is not None and str(start).strip():
            params["start"] = str(start).strip()
        if end is not None and str(end).strip():
            params["end"] = str(end).strip()
        return self._request("/api/v1/bcb-sgs", params=params, payment_tx_hash=payment_tx_hash)

    def inflation_br(self, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Pacote curado de inflacao e indexadores contratuais (IPCA, INPC, IGP-M, IGP-DI)."""
        return self._request("/api/v1/inflation-br", payment_tx_hash=payment_tx_hash)

    def macro_br(self, payment_tx_hash: Optional[str] = None) -> Dict[str, Any]:
        """Pacote curado macro e credito do Brasil (IBC-Br, TR, reservas, juros medios, inadimplencia)."""
        return self._request("/api/v1/macro-br", payment_tx_hash=payment_tx_hash)
    get_token_safety = token_safety
    get_prediction_markets = prediction_markets
    get_sec_company = sec_company
    get_vuln_audit = vuln_audit
    get_chain_telemetry = chain_telemetry
    get_batch = batch
    get_abn = abn
    get_bcb_sgs = bcb_sgs
    get_inflation_br = inflation_br
    get_macro_br = macro_br
    get_email_verify = email_verify

    def get_pass_balance(self, token: Optional[str] = None) -> Dict[str, Any]:
        """Consulta gratuita em tempo real do saldo de creditos e Spend Controls de um Session Pass."""
        t = token or self.session_pass or self.payment_tx_hash or ""
        return self._request("/api/v1/pass/balance", params={"token": t})

    def get_pass_statement(
        self,
        token: Optional[str] = None,
        endpoint: Optional[str] = None,
        outcome: Optional[str] = None,
    ) -> Dict[str, Any]:
        """Consulta gratuita do extrato Zero-PII (ate 200 lancamentos recentes) de um Session Pass."""
        t = token or self.session_pass or self.payment_tx_hash or ""
        return self._request("/api/v1/pass/statement", params={"token": t, "endpoint": endpoint, "outcome": outcome})

    def verify_proof(
        self,
        response: Any,
        expected_oracle_address: Optional[str] = None,
        oracle_public_key: Optional[str] = None,
    ) -> OracleVerificationResult:
        """Valida a prova matematica de autenticidade emitida pelo oraculo Grid402."""
        return verify_oracle_proof(response, expected_oracle_address=expected_oracle_address, oracle_public_key=oracle_public_key)

