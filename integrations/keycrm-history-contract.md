# KeyCRM historical archive: acceptance contract

**OZG-48. Offline design only.** This is not authorization to export real records, query providers, migrate, or cut over. The existing WooCommerce mirror is not a historical KeyCRM archive. Synthetic fixtures show how the archive behaves, not which records a vendor can export.

## Scope inventory

Inventory each account from its earliest recoverable period through the migration snapshot; no recent-date cutoff. Never infer that an unsupported, blank, or truncated export means zero records. Verify where each field is authoritative. Preserve original values and conflicting evidence rather than guessing.

| Family | Inputs or authority to verify | What would block completeness |
|---|---|---|
| Accounts, channels, orders and lines | KeyCRM history and marketplace/Woo reference IDs, channel/account attribution | Hidden states, deleted/archived orders, missing early periods or missing line IDs, values and currencies |
| Buyers and contacts | Stable KeyCRM buyer IDs, company/relationship IDs, all phones and emails | Capped exported contact columns; joining different people by phone or email without independent identity evidence |
| Products, variants, stock and movements | Source SKU aliases and original IDs, locations, balances and dated movement records | Current stock cannot reconstruct movements; merged or deleted SKU visibility remains unknown |
| Payments, refunds, adjustments | KeyCRM records and linked financial-provider settlement IDs with event semantics | Missing partial refunds/reversals, undecided rounding/scale, unexplained exact count or monetary gap |
| Shipments and delivery events | KeyCRM references and carrier event chain, original/replacement/return IDs | Current TTN or final status alone cannot establish the complete history |
| Fiscal receipts and corrections | KeyCRM fiscal links and original provider documents/IDs | Missing fiscal refunds/cancellations; a print URL or display code alone is not a stable relation |
| Custom fields, notes, tags and timeline | Definitions, values, actors and timestamped changes | Current state is not history. Not all actions appear in KeyCRM audit; event absence is not evidence an action never occurred |
| Messages and attachments | Connected-channel inventory, original message identifiers and file bytes | Current export might omit messages, bytes, file size or parent link; an expiring URL or thumbnail does not count |
| Lifecycle and disposition | Explicit export/API behavior or authorized alternative recovery | Unknown archived, deleted, masked or merged records, retention or legal constraints |

Maintain a capability worksheet per required family/account: **verified, partial, not exposed, or unverified**. Record scope, supported export interface/version, evidence, known exclusions, and an owner and route for recovery. A partial or unverified required family blocks cutover until recovered or handled via an explicit lawful, owner-approved exception with its impact recorded. Never invent unavailable historical events.

## Inputs required before a real run

1. **Authorization and boundaries.** Approve exact accounts, providers, read-only permissions, archive destination, access roles and retention policy. A tightly bounded, masked schema probe is a separate decision from bulk export. Avoid logging raw records, credentials, or bearer links.
2. **Coverage and independent totals.** For every required family, inventory stable identifiers, parent references, supported date/status filters, timestamp and timezone semantics, archive/deletion visibility, pagination and end-of-list behavior, file bytes and limits. Obtain independent account/year/family counts, and provider/type/currency control totals; name the control's source and method. Target totals alone are not source controls.
3. **Sealed inputs and delta.** Give the archive a snapshot ID and immutable scope. Record the earliest observed source date, cursor/window boundaries and completeness, original schema or revision, page order and hashes, and file sizes/hashes. For moving APIs without a frozen snapshot, reconcile deterministic windows and overlap and prove coverage before sealing. Capture and reconcile the delta from the sealed snapshot through cutover.
4. **Identity and field mapping.** Use the tuple of source, account, family, and external ID. Store original identifiers/timestamps and private provenance. Typed links must be account-scoped or independently verified across sources; do not join on display number. Keep separate financial entry IDs, original currency/scale and signed minor units. Never net different types or currencies into one control.
5. **Restore environment.** Use isolated database/account, app keys, private storage and empty queues. Disable outgoing writes and block provider networks used for payments, fiscal events, shipments, SMS, mail and WooCommerce callbacks. Before real data arrives, establish encrypted storage and backups, least privilege, access audit, retention controls and tested restore. A URL or temporary preview does not prove the original file is recoverable.

## Pass gates

- Verify every immutable source page against the manifest. Commit each page and its checkpoint together; a retry cannot duplicate or replace an already committed page with different bytes. Compare restored content to source checksums, not only copied checkpoints.
- Compare to independently provided per-account/year/family source counts and per-account/provider/type/currency control totals. Keep exact signed minor units. Explain every conflict, missing parent, missing file and period gap; unresolved required gaps or unexplained mismatches block cutover.
- Interrupt and resume; then restore into a fresh destination. Prove account-scoped read-only search and timelines for oldest, middle and recent examples. Verify original relationships and attachment bytes against hashes, with representative allowed and denied roles and audit behavior.
- Report only scope, counts and differences, financial aggregates, digest evidence, error categories and coverage decisions. No record-level customer details, notes, message payloads, secrets or file bodies.
- Keep KeyCRM active until archive acceptance and separate operational parity, monitoring, rollback and owner cutover gates pass.

## Offline evidence

From the backend directory run: vendor/bin/phpunit tests/Unit/KeyCrmHistoryMigrationContractTest.php. The fixture covers durable checkpoints, replay, older periods, overlapping account IDs, signed amounts and separate currencies, original file digests, restored timeline recall, redacted aggregate reports and explicit capability blockers. It uses only temporary SQLite and synthetic records. It does not attest to real KeyCRM coverage, archive security controls, supported production workflows or migration readiness.

### Blank capability worksheet and offline check

The test-only worksheet factory is in backend/tests/Fixtures/SyntheticHistoryCapabilityWorksheet.php. Call its blank method with synthetic account aliases to generate one unverified row per required family/account. The required scope is supplied separately to the blocker check, so a missing row is not silently waived. Fill a verified row only after evidence covers the lifetime including archived states (and original bytes for attachments), and an independent count or monetary control from a different reference, method, and observer agrees.

The offline checker cross-checks references against a separately supplied evidence catalog keyed by opaque fixture IDs. Catalog records bind account, family, scope end, method, observer, count, and the relevant lifetime/attachment evidence or signed currency controls. It rejects absent evidence, copied controls, count mismatches, missing rows and invalid amounts. Tests pass only on registered synthetic evidence; even a structurally valid real worksheet would still require review of genuine evidence, not just labels or references. Do not paste customer data, links, or secrets into this worksheet.

Run from backend: vendor/bin/phpunit tests/Unit/KeyCrmHistoryCapabilityWorksheetTest.php.
