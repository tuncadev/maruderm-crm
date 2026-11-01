# Вчасно.Каса (Vchasno Kasa) Cloud API — software cash register (PRRO)

Collected 2026-11-01 for the CRM Vchasno integration. Source: the official wiki
https://wiki-kasa.vchasno.ua/uk/cloud/CloudAPI (Markdown view: https://wiki-kasa.vchasno.ua/s/uk/cloud/CloudAPI).
Older Postman collection (no longer updated): https://documenter.getpostman.com/view/26351974/2s93shy9To.
The separate Вчасно.ЕДО (e-documents) API is out of scope; its spec is a Google Doc linked from https://vchasno.ua/integration/.

## Connection
| | |
|---|---|
| Endpoint | `POST https://kasa.vchasno.ua/api/v3/fiscal/execute` (one endpoint for every task; env `VCHASNO_API_BASE_URL`) |
| Headers | `Content-Type: application/json`, `Authorization: <PRRO token>` — **no `Bearer` prefix** |
| Token | One per cash register: cabinet → Дії з касою → Налаштування каси → блок «Токен». Shown once (hashed); regenerating invalidates the old one. |
| Signing key | Fiscalization also needs the cashier/stamp key uploaded at https://kasa.vchasno.ua/app/storage-keys |
| Test register | The cabinet has a test register with its own token; its receipts are not sent to the tax service (ДПС). |
| Timeout | Use 25 s (server handles ДПС timeouts); typical response ≤ 1 s |
| Currency | UAH only; prices include tax |

## CRM connection test (no fiscal side effect)
`{"fiscal": {"task": 18}}` — register status. Does not contact ДПС. Expect `res == 0` and
`info.fisid`, `info.isFis` (0 test / 1 fiscal), `info.shift_status` (-1 unknown, 0 closed, 1 open), `info.online_status` (0 online, 1 offline).
Never use tasks 0, 1, 2, 3, 4, 11, 14, 15, 16 as a test: they open shifts or create fiscal documents.

## Request envelope
| Key | Type | Notes |
|---|---|---|
| `dt` | string | `YYYYMMDDHHMMSS`; optional; must be ≥ the previous receipt's date |
| `tag` | string | Unique per request to prevent duplicate receipts (server makes a uuid if empty) |
| `source` | string | Free-form caller name for logs |
| `fiscal` | object | **required** — `task`, `subtask` (1 prepayment, 2 postpayment), `cashier`, `receipt`, `cash` |
| `userinfo` | object | `{email, phone: "+380XXXXXXXXX"}` — where to send the receipt link |
| `post_payment_of_check_fn` | string | Prepayment fiscal number for a postpayment receipt (subtask 2) |

### Task codes (`fiscal.task`)
| Code | Meaning |
|---|---|
| 0 | Open shift (also opened automatically before the first receipt) |
| 1 | Sales receipt (`subtask` 1 prepayment / 2 postpayment) |
| 2 | Return receipt |
| 3 | Service cash-in (`cash`) |
| 4 | Service cash-out (`cash`) |
| 10 | X report |
| 11 | Z report — closes the shift (must close within 24 h) |
| 14 | Cash withdrawal receipt (`cash`) |
| 15 | Money transfer receipt (`receipt` + `psp_id`, `psp_name`, `psp_code`) |
| 16 | Transfer payout receipt (`receipt` + `cash`) |
| 18 | Register status (service request, read-only) |

### `fiscal.receipt`
`sum` (float, required, total after discounts) · `round` · `comment_up` · `comment_down` · `rows[]` (required) · `pays[]` (required) ·
`disc` + `disc_type` (0 amount, 1 percent) · `discounts[]` (`disc`, `disc_type`, `disc_name`) · `rows_pre_payment[]` ·
National cashback returns: `purchase_receipt_fisn`, `purchase_rro_fisn`, `purchase_receipt_dt` (`YYYYMMDD`).

`rows[]`: `code` (SKU), `code1` (barcode), `code2` (UKTZED), `code3` (DKPP), `code_a` / `code_aa[]` (excise stamps), `name` **req**, `cnt` **req** (≤3 dp),
`price` **req**, `disc` **req**, `cost` **req** (cnt × price before discount), `taxgrp` **req**, `comment`.

`pays[]`: `type` **req**, `sum` **req**, `comment`, `change` (cash), card: `paysys`, `rrn`, `cardmask`, `term_id`, `bank_name`, `bank_id`, `auth_code`; `oper_type`, `commission`, `purchase_dt`.

`cash` (tasks 3, 4, 14, 16): `type` **req**, `sum` **req**, `comment_up`, `comment_down`, `rrn` + `bank_id` (required for 4 and 16), task 14 card fields.

### Tax groups (`taxgrp`)
1 ПДВ 20% · 2 Без ПДВ · 3 ПДВ 20% + акциз 5% · 4 ПДВ 7% · 5 ПДВ 0% · 6 Без ПДВ + акциз 5% · 7 Не є об'єктом ПДВ · 8 ПДВ 20% + ПФ 7.5% · 9 ПДВ 14%

### Payment types (`pays.type`, `cash.type`)
0 cash · 1 non-cash · 2 card · 3 prepayment · 4 postpayment · 5 credit · 6 certificate · 8 cheque · 11 bonus points · 12 credit repayment ·
13 QR transfer · 14 card transfer · 15 account transfer · 16 internet acquiring · 17 LiqPay · 18 ROZETKA Pay · 19 Portmone · 20 NovaPay · custom codes set in the cabinet.

## Response envelope
| Key | Notes |
|---|---|
| `ver` | schema version (6) |
| `source`, `tag`, `task`, `type` | echoes |
| `device` | register fiscal number |
| `dt` | execution time |
| `res` | `0` OK, `>0` error code |
| `res_action` | 0 OK · 1 failed, retry · 2 failed + collision, retry · 3 stop, fix manually |
| `errortxt` | human-readable error |
| `error_extra` | validation details or null |
| `warnings[]` | `{code, wtxt}` to show the cashier |
| `info` | task-specific output |

`info` for receipts: `fisid`, `doccode` (fiscal number), `docno`, `dataid`, `shift_link`, `cashier`, `isoffline`, `safe` (cash in drawer), `dtype` (0 test / 1 fiscal), `qr` (e-receipt link), `cancelid`, `mac`.
`info` for open shift: adds `shift_id`. For X/Z: `taxes[]`, `pays[]`, `money[]`, `cash[]`, `summary{base_p, base_m, taxex_p, taxex_m, disc_p, disc_m}`, `receipt{count_p, count_m, last_docno_p, last_docno_m}`, `lastcheck{packnum, docnum, fisnum, packtype}`, `money_transfer[]`.

## Not verified
Error code table («Опис помилок»), whether task 10 has side effects, meaning of response `type`, `sign_status` values other than -1.
