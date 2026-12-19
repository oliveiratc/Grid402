"""
Suite de testes automatizados para o SDK Grid402.
"""

from typing import Any, Dict
import json
import os
import sys
import unittest
from unittest.mock import MagicMock, patch

# Garante que a arvore local python/ tenha precedencia sobre instalacoes previas no ambiente
sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), "..")))

from grid402 import (
    AsnInput,
    CepInput,
    CnpjInput,
    DnsInput,
    Grid402ActionProvider,
    Grid402Client,
    Grid402Error,
    Grid402PaymentRequiredError,
    HolidayItem,
    HolidaysInput,
    HolidaysResponse,
    IndicatorsResponse,
    SslInput,
    WorkdaysHolidayItem,
    WorkdaysInput,
    WorkdaysResponse,
    DEFAULT_ORACLE_PUBKEY,
    GRID402_ORACLE_WALLET,
    OracleProof,
    OracleVerificationResult,
    compute_data_hash,
    verify_oracle_proof,
    __version__,
)


TEST_ORACLE_PRIVKEY_PEM = b"""-----BEGIN PRIVATE KEY-----
MIGEAgEAMBAGByqGSM49AgEGBSuBBAAKBG0wawIBAQQgbx7yBcDIEAJOTpIxrSji
FuMG+zevhna+MX1NMJ1+yZ+hRANCAARmHsUjjU6W0zb8/uaJbQv8PQ4ToXMRBGTZ
gmgw8Rc7+YqJnqhKLmX0wIi9L9bsigil7fPURX2thUSwAM6AceQn
-----END PRIVATE KEY-----"""

TEST_ORACLE_PUBKEY_PEM = """-----BEGIN PUBLIC KEY-----
MFYwEAYHKoZIzj0CAQYFK4EEAAoDQgAEZh7FI41OltM2/P7miW0L/D0OE6FzEQRk
2YJoMPEXO/mKiZ6oSi5l9MCIvS/W7IoIpe3z1EV9rYVEsADOgHHkJw==
-----END PUBLIC KEY-----"""


def generate_signed_payload(data: dict, is_sandbox: bool = False) -> dict:
    import time
    from cryptography.hazmat.primitives.serialization import load_pem_private_key
    from cryptography.hazmat.primitives.asymmetric import ec
    from cryptography.hazmat.primitives import hashes

    data_hash = compute_data_hash(data)
    timestamp = int(time.time())
    mode_str = "sandbox" if is_sandbox else "mainnet"
    msg = f"{data_hash}:{timestamp}:{mode_str}".encode("utf-8")

    privkey = load_pem_private_key(TEST_ORACLE_PRIVKEY_PEM, password=None)
    sig_bytes = privkey.sign(msg, ec.ECDSA(hashes.SHA256()))

    signed = dict(data)
    signed["_oracle_proof"] = {
        "oracle_address": GRID402_ORACLE_WALLET,
        "timestamp": timestamp,
        "data_hash": data_hash,
        "signature": "0x" + sig_bytes.hex(),
        "algorithm": "secp256k1-sha256",
        "sandbox": is_sandbox,
    }
    return signed


class TestGrid402SDK(unittest.TestCase):
    """Testes de integridade de modelos, cliente e provedor de acoes do Grid402."""

    def test_version_and_exports(self) -> None:
        """Verifica versao semantica e exportacoes principais."""
        self.assertEqual(__version__, "2.8.0")
        self.assertTrue(issubclass(Grid402PaymentRequiredError, Grid402Error))

    def test_pydantic_models(self) -> None:
        """Valida schemas Pydantic de entrada."""
        cnpj = CnpjInput(cnpj="00000000000191")
        self.assertEqual(cnpj.cnpj, "00000000000191")

        cep = CepInput(code="01310100")
        self.assertEqual(cep.code, "01310100")

        dns = DnsInput(domain="base.org")
        self.assertEqual(dns.domain, "base.org")

        ssl_model = SslInput(host="google.com")
        self.assertEqual(ssl_model.host, "google.com")

        asn_model = AsnInput(ip="1.1.1.1")
        self.assertEqual(asn_model.ip, "1.1.1.1")

        holidays_input = HolidaysInput(year=2026)
        self.assertEqual(holidays_input.year, 2026)

        ind_resp = IndicatorsResponse(
            status="success",
            service="indicators",
            timestamp="2026-11-08T11:50:40Z",
            indicators={
                "selic_target": 13.75,
                "selic_daily": 13.65,
                "cdi_annual": 13.65,
                "cdi_daily": 0.0508,
                "ipca_12m": 4.58,
                "ipca_monthly": 0.44,
                "reference_date": "2026-11-08",
                "ipca_reference_month": "2026-10",
            },
            source="Banco Central do Brasil e IBGE",
        )
        self.assertEqual(ind_resp.indicators.selic_target, 13.75)

        hol_resp = HolidaysResponse(
            status="success",
            service="holidays",
            year=2026,
            total_holidays=1,
            holidays=[
                HolidayItem(
                    date="2026-01-01",
                    name="Confraternizacao Universal",
                    type="national",
                    day_of_week="Quinta-feira",
                    is_banking_holiday=True,
                )
            ],
            source="Calendario Nacional e ANBIMA / Febraban",
        )
        self.assertEqual(len(hol_resp.holidays), 1)
        self.assertTrue(hol_resp.holidays[0].is_banking_holiday)

        workdays_input = WorkdaysInput(start_date="2026-11-06", days=5)
        self.assertEqual(workdays_input.start_date, "2026-11-06")
        self.assertEqual(workdays_input.days, 5)

        workdays_resp = WorkdaysResponse(
            status="success",
            service="workdays",
            mode="projection",
            convention="ANBIMA D+0 exclusivo no inicio e inclusivo no fim",
            start_date="2026-11-06",
            target_date="2026-11-13",
            workdays=5,
            calendar_days=7,
            start_is_workday=True,
            target_is_workday=True,
            holidays_in_projection=[],
            tariff_usdc="0.0050",
        )
        self.assertEqual(workdays_resp.workdays, 5)
        self.assertEqual(workdays_resp.target_date, "2026-11-13")
        self.assertEqual(workdays_resp.get("service"), "workdays")
        self.assertEqual(workdays_resp["mode"], "projection")

    def test_client_sandbox_headers(self) -> None:
        """Verifica se o modo Sandbox envia o cabecalho de demonstracao."""
        client = Grid402Client(sandbox=True)
        self.assertTrue(client.sandbox)

        # Mock de urllib.request.urlopen para inspecionar cabecalhos sem bater na rede
        mock_response = MagicMock()
        mock_response.read.return_value = b'{"status": "sandbox_ok"}'
        mock_response.__enter__.return_value = mock_response

        with patch("urllib.request.urlopen", return_value=mock_response) as mock_urlopen:
            res = client.get_cnpj("00000000000191")
            self.assertEqual(res, {"status": "sandbox_ok"})

            req_arg = mock_urlopen.call_args[0][0]
            self.assertEqual(req_arg.headers.get("X-payment"), "demo")

    def test_client_raise_for_payment(self) -> None:
        """Verifica lancamento de Grid402PaymentRequiredError quando raise_for_payment=True."""
        client = Grid402Client(sandbox=False, raise_for_payment=True)

        challenge_body = (
            b'{"status": 402, "message": "Payment Required", "price_usdc": "0.0050", '
            b'"recipient_wallet": "0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90", '
            b'"preview_data": {"sample": true}}'
        )

        import urllib.error
        http_error = urllib.error.HTTPError(
            url="https://grid402.online/api/v1/forex",
            code=402,
            msg="Payment Required",
            hdrs={},  # type: ignore
            fp=MagicMock(read=MagicMock(return_value=challenge_body)),
        )

        with patch("urllib.request.urlopen", side_effect=http_error):
            with self.assertRaises(Grid402PaymentRequiredError) as ctx:
                client.get_forex()

            err = ctx.exception
            self.assertEqual(err.price_usdc, "0.0050")
            self.assertEqual(err.recipient, "0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90")
            self.assertIsNotNone(err.preview_data)
            self.assertTrue(err.preview_data.get("sample"))

    def test_agentkit_auto_settlement(self) -> None:
        """Simula auto-liquidacao on-chain com carteira CDP moderna (send_transaction) e fallback legado (transfer)."""
        provider = Grid402ActionProvider(sandbox=False)

        challenge_bytes = (
            b'{"price_usdc": "0.0100", "price_raw_units": 10000, '
            b'"recipient_wallet": "0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90"}'
        )
        success_bytes = b'{"razao_social": "BANCO DO BRASIL SA", "cnpj": "00000000000191"}'

        import urllib.error

        # 1. Caminho moderno CDP AgentKit v0.1+: send_transaction ERC-20 + wait_for_transaction_receipt
        mock_modern_wallet = MagicMock(spec=["send_transaction", "wait_for_transaction_receipt"])
        mock_modern_wallet.send_transaction.return_value = "0xmocked_modern_tx_hash_999"

        challenge_error_1 = urllib.error.HTTPError(
            url="https://grid402.online/api/v1/cnpj",
            code=402,
            msg="Payment Required",
            hdrs={},  # type: ignore
            fp=MagicMock(read=MagicMock(return_value=challenge_bytes)),
        )
        success_response_1 = MagicMock()
        success_response_1.status = 200
        success_response_1.read.return_value = success_bytes
        success_response_1.__enter__.return_value = success_response_1

        with patch("urllib.request.urlopen", side_effect=[challenge_error_1, success_response_1]):
            res = provider.query_cnpj("00000000000191", wallet_provider=mock_modern_wallet)
            mock_modern_wallet.send_transaction.assert_called_once()
            tx_payload = mock_modern_wallet.send_transaction.call_args[0][0]
            self.assertEqual(tx_payload["to"], "0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913")
            self.assertTrue(tx_payload["data"].startswith("0xa9059cbb"))
            mock_modern_wallet.wait_for_transaction_receipt.assert_called_once_with("0xmocked_modern_tx_hash_999")
            self.assertEqual(res.get("razao_social"), "BANCO DO BRASIL SA")
            self.assertTrue(res.get("_x402_settlement", {}).get("settled"))
            self.assertEqual(res.get("_x402_settlement", {}).get("tx_hash"), "0xmocked_modern_tx_hash_999")

        # 2. Fallback legado: wallet com apenas transfer() + transfer_result.wait()
        mock_legacy_wallet = MagicMock(spec=["transfer"])
        mock_transfer = MagicMock(spec=["transaction_hash", "wait"])
        mock_transfer.transaction_hash = "0xmocked_tx_hash_12345"
        mock_legacy_wallet.transfer.return_value = mock_transfer

        challenge_error_2 = urllib.error.HTTPError(
            url="https://grid402.online/api/v1/cnpj",
            code=402,
            msg="Payment Required",
            hdrs={},  # type: ignore
            fp=MagicMock(read=MagicMock(return_value=challenge_bytes)),
        )
        success_response_2 = MagicMock()
        success_response_2.status = 200
        success_response_2.read.return_value = success_bytes
        success_response_2.__enter__.return_value = success_response_2

        with patch("urllib.request.urlopen", side_effect=[challenge_error_2, success_response_2]):
            res_legacy = provider.query_cnpj("00000000000191", wallet_provider=mock_legacy_wallet)
            mock_legacy_wallet.transfer.assert_called_once_with(
                to="0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90",
                amount="0.0100",
                asset_id="usdc",
            )
            mock_transfer.wait.assert_called_once()
            self.assertEqual(res_legacy.get("razao_social"), "BANCO DO BRASIL SA")
            self.assertTrue(res_legacy.get("_x402_settlement", {}).get("settled"))
            self.assertEqual(res_legacy.get("_x402_settlement", {}).get("tx_hash"), "0xmocked_tx_hash_12345")

    def test_client_indicators_and_holidays(self) -> None:
        """Verifica chamadas a get_indicators e get_holidays no Grid402Client."""
        client = Grid402Client(sandbox=True)

        mock_resp_indicators = MagicMock()
        mock_resp_indicators.read.return_value = b'{"status": "success", "service": "indicators"}'
        mock_resp_indicators.__enter__.return_value = mock_resp_indicators

        mock_resp_holidays = MagicMock()
        mock_resp_holidays.read.return_value = b'{"status": "success", "service": "holidays", "year": 2026}'
        mock_resp_holidays.__enter__.return_value = mock_resp_holidays

        with patch("urllib.request.urlopen", side_effect=[mock_resp_indicators, mock_resp_holidays]) as mock_urlopen:
            res_ind = client.get_indicators()
            self.assertEqual(res_ind.get("service"), "indicators")

            res_hol = client.get_holidays(year=2026)
            self.assertEqual(res_hol.get("service"), "holidays")

            calls = mock_urlopen.call_args_list
            self.assertIn("/api/v1/indicators", calls[0][0][0].full_url)
            self.assertIn("/api/v1/holidays?year=2026", calls[1][0][0].full_url)

    def test_client_workdays(self) -> None:
        """Verifica chamada get_workdays no Grid402Client retornando WorkdaysResponse."""
        client = Grid402Client(sandbox=True)

        mock_resp = MagicMock()
        mock_resp.read.return_value = (
            b'{"status": "success", "service": "workdays", "mode": "projection", '
            b'"convention": "ANBIMA D+0 exclusivo", "start_date": "2026-11-06", '
            b'"target_date": "2026-11-13", "workdays": 5, "calendar_days": 7, '
            b'"start_is_workday": true, "target_is_workday": true, "tariff_usdc": "0.0050"}'
        )
        mock_resp.__enter__.return_value = mock_resp

        with patch("urllib.request.urlopen", return_value=mock_resp) as mock_urlopen:
            res = client.get_workdays(start_date="2026-11-06", days=5)
            self.assertIsInstance(res, WorkdaysResponse)
            self.assertEqual(res.workdays, 5)
            self.assertEqual(res.target_date, "2026-11-13")
            self.assertEqual(res.get("service"), "workdays")

            req_arg = mock_urlopen.call_args[0][0]
            self.assertIn("/api/v1/workdays", req_arg.full_url)
            self.assertIn("start_date=2026-11-06", req_arg.full_url)
            self.assertIn("days=5", req_arg.full_url)

    def test_hash_determinism(self) -> None:
        """Verifica se compute_data_hash e deterministico independente da ordem de chaves."""
        obj_a = {"status": "success", "service": "workdays", "workdays": 5}
        obj_b = {"workdays": 5, "service": "workdays", "status": "success"}
        self.assertEqual(compute_data_hash(obj_a), compute_data_hash(obj_b))
        self.assertTrue(compute_data_hash(obj_a).startswith("0x"))

    def test_oracle_proof_verification_success(self) -> None:
        """Verifica validacao positiva de resposta autentica assinada pelo oraculo."""
        client = Grid402Client()
        data = {"status": "success", "service": "workdays", "workdays": 5}
        signed = generate_signed_payload(data, is_sandbox=False)

        res = client.verify_proof(signed, oracle_public_key=TEST_ORACLE_PUBKEY_PEM)
        self.assertTrue(res.valid)
        self.assertEqual(res.oracle_address, GRID402_ORACLE_WALLET.lower())
        self.assertFalse(res.sandbox)

    def test_oracle_proof_tampered_payload(self) -> None:
        """Verifica rejeicao de payload adulterado acusando DataHashMismatch."""
        client = Grid402Client()
        data = {"status": "success", "service": "workdays", "workdays": 5}
        signed = generate_signed_payload(data, is_sandbox=False)

        signed["workdays"] = 6

        res = client.verify_proof(signed, oracle_public_key=TEST_ORACLE_PUBKEY_PEM)
        self.assertFalse(res.valid)
        self.assertEqual(res.error, "DataHashMismatch")

    def test_oracle_proof_wrong_oracle_address(self) -> None:
        """Verifica rejeicao de carteira de oraculo divergente da esperada."""
        client = Grid402Client()
        data = {"status": "success", "service": "workdays", "workdays": 5}
        signed = generate_signed_payload(data, is_sandbox=False)

        res = client.verify_proof(signed, expected_oracle_address="0x000000000000000000000000000000000000dead", oracle_public_key=TEST_ORACLE_PUBKEY_PEM)
        self.assertFalse(res.valid)
        self.assertEqual(res.error, "OracleAddressMismatch")

    def test_oracle_proof_invalid_signature(self) -> None:
        """Verifica rejeicao de assinatura forjada ou corrompida."""
        client = Grid402Client()
        data = {"status": "success", "service": "workdays", "workdays": 5}
        signed = generate_signed_payload(data, is_sandbox=False)

        signed["_oracle_proof"]["signature"] = "0x1234567890abcdef"

        res = client.verify_proof(signed, oracle_public_key=TEST_ORACLE_PUBKEY_PEM)
        self.assertFalse(res.valid)

    def test_client_rapidapi_proxy_routing(self) -> None:
        """V-08: Verifica roteamento pelo proxy RapidAPI com X-RapidAPI-Key e X-RapidAPI-Host."""
        client = Grid402Client(rapidapi_key="rapid_key_test_123")
        mock_response = MagicMock()
        mock_response.read.return_value = b'{"status": "success", "service": "forex"}'
        mock_response.__enter__.return_value = mock_response

        with patch("urllib.request.urlopen", return_value=mock_response) as mock_urlopen:
            res = client.get_forex()
            self.assertEqual(res.get("service"), "forex")
            req_arg = mock_urlopen.call_args[0][0]
            self.assertEqual(
                req_arg.full_url,
                "https://grid402-open-data-kyb-ai-utilities.p.rapidapi.com/api/v1/forex",
            )
            self.assertEqual(req_arg.headers.get("X-rapidapi-key"), "rapid_key_test_123")
            self.assertEqual(
                req_arg.headers.get("X-rapidapi-host"),
                "grid402-open-data-kyb-ai-utilities.p.rapidapi.com",
            )
            self.assertNotIn("X-payment", req_arg.headers)

        custom_client = Grid402Client(
            rapidapi_key="rapid_key_custom_456",
            rapidapi_host="https://brazil-kyb-cnpj-cgu-sanctions-anbima-workdays-api.p.rapidapi.com/",
        )
        with patch("urllib.request.urlopen", return_value=mock_response) as mock_urlopen:
            custom_client.get_cnpj("00000000000191")
            req_arg = mock_urlopen.call_args[0][0]
            self.assertTrue(
                req_arg.full_url.startswith(
                    "https://brazil-kyb-cnpj-cgu-sanctions-anbima-workdays-api.p.rapidapi.com/api/v1/cnpj"
                )
            )
            self.assertEqual(
                req_arg.headers.get("X-rapidapi-host"),
                "brazil-kyb-cnpj-cgu-sanctions-anbima-workdays-api.p.rapidapi.com",
            )

    def test_oracle_proof_sandbox_mode(self) -> None:
        """Verifica validacao de prova emitida em modo Sandbox."""
        client = Grid402Client(sandbox=True)
        data = {"status": "success", "service": "indicators", "selic": "10.75"}
        signed = generate_signed_payload(data, is_sandbox=True)

        res = client.verify_proof(signed, oracle_public_key=TEST_ORACLE_PUBKEY_PEM)
        self.assertTrue(res.valid)
        self.assertTrue(res.sandbox)

    def test_client_four_new_services_v2_8_0(self) -> None:
        """Verifica abn, bcb_sgs, inflation_br e macro_br (paridade 35/35) com User-Agent 2.8.0."""
        client = Grid402Client(sandbox=True)

        def _make_resp(payload: Dict[str, Any]) -> MagicMock:
            resp = MagicMock()
            resp.read.return_value = json.dumps(payload).encode("utf-8")
            resp.__enter__.return_value = resp
            return resp

        responses = [
            _make_resp({"status": "success", "service": "abn"}),
            _make_resp({"status": "success", "service": "abn"}),
            _make_resp({"status": "success", "service": "bcb-sgs"}),
            _make_resp({"status": "success", "service": "bcb-sgs"}),
            _make_resp({"status": "success", "service": "inflation-br"}),
            _make_resp({"status": "success", "service": "macro-br"}),
        ]

        with patch("urllib.request.urlopen", side_effect=responses) as mock_urlopen:
            self.assertEqual(client.abn(abn="53 004 085 616").get("service"), "abn")
            self.assertEqual(client.get_abn(acn="004085616").get("service"), "abn")
            self.assertEqual(client.bcb_sgs(432, last=12).get("service"), "bcb-sgs")
            self.assertEqual(
                client.get_bcb_sgs("189", start="2024-01-01", end="2024-06-30").get("service"),
                "bcb-sgs",
            )
            self.assertEqual(client.inflation_br().get("service"), "inflation-br")
            self.assertEqual(client.get_macro_br().get("service"), "macro-br")

            calls = mock_urlopen.call_args_list
            self.assertEqual(len(calls), 6)
            for call in calls:
                req = call[0][0]
                self.assertEqual(req.get_method(), "GET")
                self.assertEqual(req.headers.get("User-agent"), "Grid402-Python-SDK/2.8.0")

            self.assertIn("/api/v1/abn?abn=53004085616", calls[0][0][0].full_url)
            self.assertIn("/api/v1/abn?acn=004085616", calls[1][0][0].full_url)
            self.assertIn("/api/v1/bcb-sgs?", calls[2][0][0].full_url)
            self.assertIn("series=432", calls[2][0][0].full_url)
            self.assertIn("last=12", calls[2][0][0].full_url)
            self.assertIn("series=189", calls[3][0][0].full_url)
            self.assertIn("start=2024-01-01", calls[3][0][0].full_url)
            self.assertIn("end=2024-06-30", calls[3][0][0].full_url)
            self.assertTrue(calls[4][0][0].full_url.endswith("/api/v1/inflation-br"))
            self.assertTrue(calls[5][0][0].full_url.endswith("/api/v1/macro-br"))
    def test_client_six_new_services_and_user_agent(self) -> None:
        """Verifica User-Agent 2.8.0 e chamadas aos 6 novos servicos no Grid402Client."""
        client = Grid402Client(sandbox=True)

        def _make_resp(payload: Dict[str, Any]) -> MagicMock:
            resp = MagicMock()
            resp.read.return_value = json.dumps(payload).encode("utf-8")
            resp.__enter__.return_value = resp
            return resp

        responses = [
            _make_resp({"status": "success", "service": "token-safety", "verdict": "SAFE"}),
            _make_resp({"status": "success", "service": "token-safety", "chain": "solana"}),
            _make_resp({"status": "success", "service": "prediction-markets", "markets": []}),
            _make_resp({"status": "success", "service": "sec-company", "cik": "0000320193"}),
            _make_resp({"status": "success", "service": "vuln-audit", "verdict": "CLEAN"}),
            _make_resp({"status": "success", "service": "vuln-audit", "id": "CVE-2021-44228"}),
            _make_resp({"status": "success", "service": "chain-telemetry", "chain": "base"}),
            _make_resp({"status": "success", "service": "batch", "results": []}),
        ]

        with patch("urllib.request.urlopen", side_effect=responses) as mock_urlopen:
            r_ts = client.token_safety("base", "0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913")
            self.assertEqual(r_ts.get("verdict"), "SAFE")

            r_ts_sol = client.token_safety(address="EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v")
            self.assertEqual(r_ts_sol.get("chain"), "solana")

            r_pm = client.prediction_markets(query="bitcoin", limit=5)
            self.assertEqual(r_pm.get("service"), "prediction-markets")

            r_sec = client.sec_company(ticker="AAPL", cik="0000320193")
            self.assertEqual(r_sec.get("cik"), "0000320193")

            r_va_pkg = client.vuln_audit("lodash", ecosystem="npm", version="4.17.20")
            self.assertEqual(r_va_pkg.get("verdict"), "CLEAN")

            r_va_id = client.vuln_audit(id="CVE-2021-44228")
            self.assertEqual(r_va_id.get("id"), "CVE-2021-44228")

            r_ct = client.chain_telemetry(protocol="aave", chain="base")
            self.assertEqual(r_ct.get("chain"), "base")

            batch_items = [
                {"service": "dns", "params": {"domain": "base.org"}},
                {"service": "chain-telemetry", "params": {"chain": "base"}},
            ]
            r_batch = client.batch(batch_items)
            self.assertEqual(r_batch.get("service"), "batch")

            calls = mock_urlopen.call_args_list
            self.assertEqual(len(calls), 8)

            for call in calls:
                req = call[0][0]
                self.assertEqual(req.headers.get("User-agent"), "Grid402-Python-SDK/2.8.0")

            # 1. token_safety (chain + address)
            req_ts = calls[0][0][0]
            self.assertEqual(req_ts.get_method(), "GET")
            self.assertIn("/api/v1/token-safety?", req_ts.full_url)
            self.assertIn("chain=base", req_ts.full_url)
            self.assertIn("address=0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913", req_ts.full_url)

            # 2. token_safety (auto-deteccao sem chain)
            req_ts_sol = calls[1][0][0]
            self.assertIn("address=EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v", req_ts_sol.full_url)
            self.assertNotIn("chain=", req_ts_sol.full_url)

            # 3. prediction_markets
            req_pm = calls[2][0][0]
            self.assertEqual(req_pm.get_method(), "GET")
            self.assertIn("/api/v1/prediction-markets?", req_pm.full_url)
            self.assertIn("q=bitcoin", req_pm.full_url)
            self.assertIn("limit=5", req_pm.full_url)

            # 4. sec_company
            req_sec = calls[3][0][0]
            self.assertEqual(req_sec.get_method(), "GET")
            self.assertIn("/api/v1/sec-company?", req_sec.full_url)
            self.assertIn("ticker=AAPL", req_sec.full_url)
            self.assertIn("cik=0000320193", req_sec.full_url)

            # 5. vuln_audit (pacote)
            req_va_pkg = calls[4][0][0]
            self.assertEqual(req_va_pkg.get_method(), "GET")
            self.assertIn("/api/v1/vuln-audit?", req_va_pkg.full_url)
            self.assertIn("package=lodash", req_va_pkg.full_url)
            self.assertIn("ecosystem=npm", req_va_pkg.full_url)
            self.assertIn("version=4.17.20", req_va_pkg.full_url)

            # 6. vuln_audit (CVE ID)
            req_va_id = calls[5][0][0]
            self.assertIn("/api/v1/vuln-audit?id=CVE-2021-44228", req_va_id.full_url)

            # 7. chain_telemetry
            req_ct = calls[6][0][0]
            self.assertEqual(req_ct.get_method(), "GET")
            self.assertIn("/api/v1/chain-telemetry?", req_ct.full_url)
            self.assertIn("protocol=aave", req_ct.full_url)
            self.assertIn("chain=base", req_ct.full_url)

            # 8. batch (POST JSON)
            req_batch = calls[7][0][0]
            self.assertEqual(req_batch.get_method(), "POST")
            self.assertEqual(req_batch.full_url, "https://grid402.online/api/v1/batch")
            self.assertEqual(req_batch.headers.get("Content-type"), "application/json")
            self.assertEqual(json.loads(req_batch.data.decode("utf-8")), {"items": batch_items})

    def test_client_email_verify_post_zero_pii(self) -> None:
        """Verifica que email_verify envia POST JSON Zero-PII sem email na query string."""
        client = Grid402Client(sandbox=True)

        mock_resp = MagicMock()
        mock_resp.read.return_value = b'{"status": "success", "service": "email-verify", "score": 95}'
        mock_resp.__enter__.return_value = mock_resp

        with patch("urllib.request.urlopen", return_value=mock_resp) as mock_urlopen:
            res = client.email_verify("  alice@example.com  ")
            self.assertEqual(res.get("score"), 95)

            req_arg = mock_urlopen.call_args[0][0]
            self.assertEqual(req_arg.get_method(), "POST")
            self.assertEqual(req_arg.full_url, "https://grid402.online/api/v1/email-verify")
            self.assertNotIn("?", req_arg.full_url)
            self.assertNotIn("alice", req_arg.full_url)
            self.assertEqual(req_arg.headers.get("Content-type"), "application/json")
            self.assertEqual(req_arg.headers.get("User-agent"), "Grid402-Python-SDK/2.8.0")
            self.assertEqual(json.loads(req_arg.data.decode("utf-8")), {"email": "alice@example.com"})

    def test_agentkit_new_services_and_post_zero_pii(self) -> None:
        """Verifica novos metodos e POST Zero-PII no Grid402ActionProvider (incluindo retry POST 402)."""
        provider = Grid402ActionProvider(sandbox=True)

        def _make_resp(payload: Dict[str, Any]) -> MagicMock:
            resp = MagicMock()
            resp.status = 200
            resp.read.return_value = json.dumps(payload).encode("utf-8")
            resp.__enter__.return_value = resp
            return resp

        responses = [
            _make_resp({"service": "email-verify", "score": 98}),
            _make_resp({"service": "token-safety", "verdict": "SAFE"}),
            _make_resp({"service": "prediction-markets", "markets": []}),
            _make_resp({"service": "sec-company", "ticker": "AAPL"}),
            _make_resp({"service": "vuln-audit", "verdict": "CLEAN"}),
            _make_resp({"service": "chain-telemetry", "chain": "base"}),
        ]

        with patch("urllib.request.urlopen", side_effect=responses) as mock_urlopen:
            self.assertEqual(provider.email_verify("bob@corp.com").get("score"), 98)
            self.assertEqual(provider.token_safety("base", "0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913").get("verdict"), "SAFE")
            self.assertEqual(provider.prediction_markets("bitcoin", limit=3).get("service"), "prediction-markets")
            self.assertEqual(provider.sec_company(ticker="AAPL").get("ticker"), "AAPL")
            self.assertEqual(provider.vuln_audit("lodash", ecosystem="npm").get("verdict"), "CLEAN")
            self.assertEqual(provider.chain_telemetry(chain="base").get("chain"), "base")

            email_req = mock_urlopen.call_args_list[0][0][0]
            self.assertEqual(email_req.get_method(), "POST")
            self.assertEqual(email_req.full_url, "https://grid402.online/api/v1/email-verify")
            self.assertNotIn("bob", email_req.full_url)
            self.assertEqual(json.loads(email_req.data.decode("utf-8")), {"email": "bob@corp.com"})
            self.assertEqual(email_req.headers.get("User-agent"), "Grid402-Python-SDK/2.8.0")

        # Testa retry POST apos 402 para batch no ActionProvider
        import urllib.error

        prod_provider = Grid402ActionProvider(sandbox=False)
        mock_wallet = MagicMock(spec=["send_transaction", "wait_for_transaction_receipt"])
        mock_wallet.send_transaction.return_value = "0xbatch_tx_hash"

        challenge_err = urllib.error.HTTPError(
            url="https://grid402.online/api/v1/batch",
            code=402,
            msg="Payment Required",
            hdrs={},  # type: ignore
            fp=MagicMock(read=MagicMock(return_value=b'{"price_usdc": "0.0100", "price_raw_units": 10000}')),
        )
        batch_ok = _make_resp({"service": "batch", "results": [{"ok": True}]})
        items = [{"service": "dns", "params": {"domain": "base.org"}}]

        with patch("urllib.request.urlopen", side_effect=[challenge_err, batch_ok]) as mock_urlopen:
            res_batch = prod_provider.query_batch(items, wallet_provider=mock_wallet)
            self.assertTrue(res_batch.get("_x402_settlement", {}).get("settled"))
            self.assertEqual(len(mock_urlopen.call_args_list), 2)
            retry_req = mock_urlopen.call_args_list[1][0][0]
            self.assertEqual(retry_req.get_method(), "POST")
            self.assertEqual(retry_req.headers.get("X-payment"), "0xbatch_tx_hash")
            self.assertEqual(retry_req.headers.get("Content-type"), "application/json")
            self.assertEqual(json.loads(retry_req.data.decode("utf-8")), {"items": items})


if __name__ == "__main__":
    unittest.main()

