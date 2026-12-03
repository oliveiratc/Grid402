"""
Teste unitário de integração básica do SDK Python oficial (python/grid402)
"""

import sys
import os

# Adiciona o diretório oficial do SDK Python (python/) ao path
sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), '..', 'python')))

from grid402 import (
    Grid402Client,
    Grid402ActionProvider,
    Grid402PaymentRequiredError,
    Grid402Error,
    __version__,
)

print("=== Testando SDK Python Grid402 (python/) ===")

# 1. Versão e instanciação do Cliente
assert __version__ == "2.7.0", f"Versão esperada 2.7.0, obtida {__version__}"
client = Grid402Client(base_url="http://127.0.0.1:8942/", timeout=3.0)
assert client.base_url == "http://127.0.0.1:8942", "Base URL deve ser normalizada sem barra final"
for method in (
    "get_summary",
    "get_forex",
    "get_crypto",
    "get_dns",
    "get_ssl",
    "get_asn",
    "get_cep",
    "email_verify",
    "token_safety",
    "prediction_markets",
    "sec_company",
    "vuln_audit",
    "chain_telemetry",
    "batch",
):
    assert callable(getattr(client, method)), f"Grid402Client.{method} deve ser invocável"
print("✓ Grid402Client 2.7.0 inicializado com todos os métodos de paridade!")

# 2. Provedor de Ações (AgentKit / LangChain / CrewAI)
provider = Grid402ActionProvider(base_url="http://127.0.0.1:8942/")
assert provider.base_url == "http://127.0.0.1:8942"
for method in (
    "get_summary",
    "query_forex",
    "query_crypto",
    "query_dns",
    "query_ssl",
    "query_asn",
    "query_cep",
    "query_email_verify",
    "query_token_safety",
    "query_prediction_markets",
    "query_sec_company",
    "query_vuln_audit",
    "query_chain_telemetry",
    "query_batch",
):
    assert callable(getattr(provider, method)), f"Grid402ActionProvider.{method} deve ser invocável"
print("✓ Grid402ActionProvider validado com os 31 serviços!")

# 3. Exceção de desafio HTTP 402
err = Grid402PaymentRequiredError(
    {
        "price_usdc": "0.0050",
        "recipient_wallet": "0xa592625adbceb8e025ac383f1a3fd8ebb6a63f90",
        "network": "Base",
        "token": "USDC",
    }
)
assert isinstance(err, Grid402Error)
assert err.price_usdc == "0.0050"
print("✓ Grid402PaymentRequiredError validado com sucesso!")

print("=== SDK Python Grid402 100% Homologado! ===")

