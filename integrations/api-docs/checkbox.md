# Checkbox API — software cash register (PRRO)

Collected 2026-11-01 for the CRM Checkbox integration. Source: the official OpenAPI document
https://api.checkbox.in.ua/api/openapi.json (OpenAPI 3.1, `info.version` 2.110.1). Swagger UI: https://api.checkbox.in.ua/api/docs.
Wiki: https://wiki.checkbox.ua/uk/api/specification (not reachable from the build machine).

## Connection
| | |
|---|---|
| Base URL | `https://api.checkbox.in.ua/api/v1` (env `CHECKBOX_API_BASE_URL`). `api.checkbox.ua` is an alias (unverified). |
| Credentials | **Cash register license key** (cabinet → Каси → ключ ліцензії) plus either the **cashier PIN code** (cabinet → Касири; used by the CRM when set) or the **cashier's own login + password** (not the my.checkbox.ua account). The cashier's KEP signing key must be set up in the Checkbox cabinet/agent. |
| Sign-in | `POST /cashier/signin` `{"login","password"}` → `access_token` (JWT). PIN: `POST /cashier/signinPinCode` `{"pin_code"}` + `X-License-Key`. |
| Sign-out | `POST /cashier/signout` (205) |
| Auth headers | `Authorization: Bearer <access_token>` for cashier calls; `X-License-Key: <license key>` for register calls |
| Client headers | `X-Client-Name`, `X-Client-Version` (identify the integration), `X-Device-ID` (blocks duplicates), `X-Access-Key` (authorized integrations only) |
| Errors | 403 `HTTPError` (`{"message"}`), 422 `HTTPValidationError` (FastAPI `detail[]`), 429 on a receipt that is still being created |

## CRM connection test (no fiscal side effect)
1. `GET /cash-registers/info` with `X-License-Key` → the register (fiscal number, address, `is_test`/offline flags). Checks the license key.
2. `POST /cashier/signinPinCode` `{"pin_code"}` + `X-License-Key` (or `POST /cashier/signin` `{login,password}`) → token; `GET /cashier/me` (Bearer) → cashier profile. Checks login/password.
3. `POST /cashier/signout` to drop the token.
Avoid `go-online`, `go-offline`, `ask-offline-codes`, `ping-tax-service` and anything that opens/closes shifts or creates receipts.

## Operations
**Cashier:** `GET /cashier/me` · `GET /cashier/shift` (active shift) · `GET /cashier/tax` (tax rates) · `GET /cashier/check-signature`

**Cash registers:** `GET /cash-registers/info` (license) · `GET /cash-registers` (`in_use`, `fiscal_number`, `limit`≤1000, `offset`) · `GET /cash-registers/{id}` ·
`GET /cash-registers/shifts` (license; `statuses`, `from_date`, `to_date`) · receipt template + logo · offline: `get-offline-codes-count`, `get-offline-codes`, `get-offline-time`, `ask-offline-codes`, `go-offline`, `go-online` · `POST /cash-registers/ping-tax-service` (contacts ДПС, returns DONE)

**Shifts:** `GET /shifts` · `POST /shifts` (open; license; 202, state CREATED → OPENED after KEP signing, poll `GET /shifts/{id}` or `/cashier/shift`) ·
`GET /shifts/{id}` · `POST /shifts/close` (Z report; 202, CLOSING → CLOSED) · `POST /shifts/{id}/close` (senior cashier, license)

**Receipts:** `POST /receipts/sell` (sale **and** return — `is_return: true`; 201 `ReceiptModel`, emailed if `delivery.email` set) · `POST /receipts/bulk-sell` ·
`POST /receipts/sell-offline` · `POST /receipts/service` (cash in `+sum`, cash out `-sum`) · `GET /receipts/{id}` · `GET /receipts` (`fiscal_code`, `serial`) ·
`GET /receipts/search` (dates, shift/branch/register filters) · renderings `GET /receipts/{id}/pdf | html | text | png | qrcode` (paths from the public SDKs; unverified in the spec excerpt)

Sell payload outline (from public SDKs, field names unverified against the schema excerpt):
```json
{ "id": "uuid", "goods": [{ "good": { "code": "SKU", "name": "Item", "price": 12345, "tax": [8] }, "quantity": 1000, "discounts": [] }],
  "payments": [{ "type": "CASH" | "CASHLESS" | "CARD", "value": 12345, "label": "Готівка" }],
  "delivery": { "email": "client@example.com" }, "discounts": [], "is_return": false }
```
Amounts are integer kopecks; quantity is ×1000.

**Organization:** `GET /organization`, `/organization/receipt-config`, `/organization/sms-billing`, `/organization/cashiers`, `/organization/billing-status` (license)

**Reports:** X report — `POST /reports` (unverified); Z report is produced by closing the shift.

## Not verified
Exact schema fields (`components/schemas` were not readable), dev/sandbox base URL, rate limits, webhook support, report endpoints.
