# Delivery and fiscal API references

Collected 2026-11-01 (owner request) so the Meest, Ukrposhta, Checkbox and Vchasno integrations can be built later without re-researching.
Each file lists base URLs, credentials, the read-only call the CRM uses as its connection test, and the operations available.

| Provider | Group | File | Credentials entered in Root › Integrations |
|---|---|---|---|
| Meest Express | Delivery | [meest.md](meest.md) + [meest-contract.swagger.json](meest-contract.swagger.json) | login, password, contract ID (optional) |
| Ukrposhta | Delivery | [ukrposhta.md](ukrposhta.md) | eCom bearer, tracking bearer, counterparty token, sandbox switch |
| Checkbox | Fiscal | [checkbox.md](checkbox.md) | license key, cashier login, cashier password |
| Вчасно.Каса | Fiscal | [vchasno.md](vchasno.md) | cash register token |

The CRM currently only stores the credentials and runs read-only connection tests. Creating shipments, receipts or shifts needs separate owner approval.
