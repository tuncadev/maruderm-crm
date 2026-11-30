# Maruderm CRM

## Local WooCommerce order mirror (local activation approved 2026-11-06)

The rollout is controlled by `ORDER_SYNC_ENABLED=false` by default; the approved local private environment now enables it. Disabled deployments retain the previous API reader. After approved activation, WooCommerce order lists/details, Customers, Reports and Overview read encrypted normalized copies in the CRM's own MySQL database. Catalog and other marketplace readers keep their existing behavior. No store order, customer, product, payment or stock write is introduced.

Three additive tables store order copies, per-connection synchronization cursors and durable webhook wake-ups. The default Maruderm profile's `OrderMirror::assertDatabase` permits only local MySQL `maruderm_crm`, production MySQL `citymody_crm`, or in-memory test SQLite. Maruderm production must explicitly set `ORDER_SYNC_DATABASE=citymody_crm`; the default remains local. Read-only production preflight verified the exact database and account isolation on 2026-11-06. Cross-environment targets and database URL overrides are rejected. Production schema creation, import and scheduler activation remain separate approved operations, outside code deployment. Stored records are keyed by instance/effective connection scope plus WooCommerce ID. Credentials changing starts a new scope/backfill and immediately hides older scopes. Nothing is automatically hard-deleted, including old connection scopes or event receipts. Existing `APP_KEY` protects encrypted order/contact/address data.

`crm:sync-woo-orders` runs from Laravel's scheduler every two minutes; the local dev runner starts `schedule:work` alongside Angular/Laravel on its next restart. The scheduler is not an external hosted automation. Each cycle has a bounded time/page budget and a shared lock. Backfill resumes its cursor across cycles, with no 2,000-order history cap. Two matching modified-date passes establish a stable window before advancing the watermark; subsequent windows overlap by two minutes. Failed pages retain data/cursors and retry. Canonical checks rotate through five stored orders per cycle to recover missed deletes/restores. This is eventual consistency, not a provider transaction snapshot. Tables/reports still calculate over normalized rows in application memory; large installations will also need indexed SQL aggregation/pagination.

The webhook endpoint is `POST /api/v1/webhooks/woocommerce/orders`. It validates raw-body HMAC-SHA256, configured source, allowed order topics, payload size and ID; it durably deduplicates a body hash without retaining the incoming customer payload. Accepted events trigger a bounded canonical read after the response. Failed/busy work remains in the CRM queue for the two-minute worker, with retry backoff. Unsigned registration pings acknowledge no order data. Topic headers are not signed by WooCommerce, so deletion is never trusted from the header: an authenticated canonical GET must return WooCommerce’s explicit missing-order 404 code or a trash status before only the CRM copy is tombstoned. Older versions cannot overwrite newer stored records.

Freshness distinguishes snapshot assembly from the persisted WooCommerce watermark (`lastSyncedAt`). An unfinished initial import, failed synchronization and retrying webhooks mark data incomplete; a watermark older than six minutes is stale. Current connection scopes and sync revisions invalidate aggregate caches. These indicators do not prove that unconfigured marketplaces are connected.

Activation order: run `php artisan crm:plan-order-sync`, review `tmp/order-sync/plan.json` and its code, run the exact migration with `--pretend`, obtain the required plan approval, then apply only `2026_11_06_095907_create_commerce_order_mirror_tables.php` to the verified CRM database. Enable the private environment flag, run bounded backfill and verify counts/state before restarting the local dev service/scheduler. A safe stop is to disable the flag and stop the scheduler process; do not run a destructive migration rollback. Source commerce data is never copied between environment databases.

Webhook registration is a separate per-action approval: four native topics (created/updated/deleted/restored), one CRM endpoint, the existing local administrator and a new private shared signing secret. `integrations/wordpress/register-order-webhooks.php` defaults to a read-only plan and requires its exact approval code plus the secret over stdin for apply. It never creates an API key or changes grants. It creates paused webhooks first, checks the endpoint before activating and refuses to overwrite conflicting registrations. The local WordPress URL-safety check currently rejects `crm.maruderm.local`; registration must remain blocked until a public reachable endpoint or an explicitly approved narrow local exception is available. TLS/URL safeguards are never disabled automatically.

The owner approved `SYNC-7CFFB9F787`. The unchanged plan and source scope were rechecked, the exact additive migration was applied to local `maruderm_crm`, and all nine normalized order/detail copies matched the read-only preflight hashes. Payloads are encrypted, source versions/counts and existing staff/settings/task counts are unchanged. Initial backfill completed without stale/error state. The existing local service was restarted to start its two-minute Laravel scheduler. No signing secret, webhook registration, grant change, push or production operation was performed.

Private backend environment origins are explicit: `CRM_BACKEND_URL_LOCAL=https://crm.maruderm.local` and `CRM_BACKEND_URL_PRODUCTION=https://crm.maruderm.com.ua` (production reference from the deployment configuration, not a production modification). `order-sync.backend_url` selects by APP_ENV, with optional `CRM_BACKEND_URL` override. The selected local callback remains local. `WOOCOMMERCE_ORDER_WEBHOOK_SECRET` is an empty placeholder pending specific credential approval; existing read-only WooCommerce credentials remain unchanged. These are CRM API/callback origins, not guessed WordPress production store URLs.

Activation uncovered a MySQL TIMESTAMP/timezone boundary rejected on epoch day, which SQLite did not reproduce. The failed attempt stored no orders and left only the initial sync-state row. The initial cursor now begins January 2, 1970, and error handling refreshes persisted state before writing an error marker. The approved nine-order source, migration and target did not change; the corrected import and full read-back succeeded. Private receipts are under `tmp/order-sync/activation/`.


## Current architecture and read boundaries (2026-11-06)

The CRM is an independent Angular/Laravel application with its own MySQL database. Next.js is a sibling customer storefront backed by WordPress/WooCommerce. The CRM never connects to the WordPress database and exposes no upstream order, catalog, shipment, SMS or receipt mutation endpoint. Provider authentication and read RPCs can use POST; account emails and AI generation are separate deliberate operations.

Connected modules in source: staff/teams/profile/invitations, collaboration tasks, WooCommerce catalog, aggregated WooCommerce/Prom/Rozetka/EVA/Kasta orders, Customers, Reports, receipt matching, SMS status and a real Root audit page. Configuration does not prove a provider is currently reachable. Commerce stays Root/Administrator-only; specialists can use scoped task discussions. Staff roles are not tenants. Root's audit reads `staff_events` without returning metadata; task discussion history remains in `collaboration_events`, not the staff audit.

The supplied WordPress adapter `integrations/wordpress/ecommerce-crm-bridge.php` authorizes only its branding endpoint, never a WordPress administrator. The CRM client rejects any other bridge route. The local WordPress copy is updated on its own `codex/crm-branding-only-bridge` branch; original untracked copies are preserved in a named stash. Publish the adapter through a separately reviewed WordPress code change: the CRM deployment does not publish it.

AI workspace tools are always read-only, even if `AI_FILE_TOOLS=true`; the server rejects write/edit calls from a model. Runtime/private folders and secret files are excluded. Approved implementation happens through Codex on a separate task branch with validation and review, not inside the chat request. Provider error logs contain locally classified status only. File-tool output and chat text are sent to the configured AI provider when chat is used.

Order table, customer, insight and report readers reuse a 30-second source snapshot. Responses carry `snapshot.complete`, `assembledAt` and duplicate candidate counts. Assembly time is not a provider fetch timestamp: marketplace readers may reuse their own 60-second caches, and aggregate caches add up to 60 seconds. Unavailable sources are explicitly reported; WooCommerce remains required. Existing 2,000-order bounds fail closed rather than truncate. Catalog alerts fail above 1,000 products, variation detail fails above one 100-row page, and fiscal reads fail at the 2,000-receipt bound. These are protective ceilings, not a historical order warehouse. A durable incremental read model/worker is deferred because it requires separately planned schema changes and migration approval.

Payment classification preserves the owner's completed COD/bank-transfer settlement rule consistently in WooCommerce table/report/Overview. Customer and repeat-customer metrics share `CustomerIdentity`: Ukrainian phone formats normalize to country-aware numbers; international country codes are preserved; then email, then name within the origin/account. It is a heuristic, not identity verification. Different available contact fields can still split a person; there is no automatic fuzzy merge.

Duplicate candidates require matching contact, currency, total, date and SKU/quantity basket across origin/accounts. They are visibly flagged and included in totals; no row or money is silently removed. Automatic fiscal associations are `probable` with `fiscalConfidence=inferred` and a match method; manual links are confirmed human associations to an existing receipt. Ambiguous number/contact matches remain unmatched. Failed/incomplete receipt reads remain unknown, never "no receipt". These presentation changes supersede earlier automatic `issued` rules.

`SourceIdentity` namespaces caches by the fixed deployment instance/database and account. `CRM_INSTANCE_ID` is an optional server-controlled identifier, default `maruderm`. Caller-selected tenant parameters/headers are rejected. This prepares separate deployments/accounts; it does not implement SaaS tenancy. Before multiple clients share one deployment, explicitly design tenant memberships, scoped integration records, object authorization, schema migration/backfill and isolation tests. Do not use team IDs as tenant IDs or accept a tenant ID as proof of access.

For an independent installation, set `CRM_DEPLOYMENT_PROFILE=standalone`, a unique stable `CRM_INSTANCE_ID`, and a dedicated MySQL database named identically in `CRM_STANDALONE_DATABASE` and `DB_DATABASE`. If enabling the WooCommerce mirror, also set `ORDER_SYNC_DATABASE` to that database. Set both `APP_URL` and explicit `CRM_BACKEND_URL` to the same standalone HTTPS origin (hostname and optional port; no subpath, credentials, query or fragment). Do not reuse any Maruderm hostname or depend on the pilot-only `CRM_BACKEND_URL_LOCAL` / `CRM_BACKEND_URL_PRODUCTION` defaults. Use a dedicated restricted MySQL account, separate writable storage, a fresh `APP_KEY` without previous keys, and independently provisioned WooCommerce credentials and webhook secret. Cache, sessions and queue must use the installation's own supported storage; shared Redis and alternative database connections are not supported by this profile. Where required for deployment, verify grants independently: configuration checks alone cannot attest to database permissions or secret uniqueness. Optional `CRM_BRAND_NAME` and HTTPS `CRM_BRAND_LOGO_URL` replace the Maruderm branding bridge on this profile. The pilot-only KeyCRM SMS history adapter is off. Nothing in the profile migrates or seeds a database, registers a webhook, changes the Maruderm deployment's identity or enables syncing.

Read-only local database audit: `php scripts/check-database-isolation.php` uses the CRM account and only SHOW GRANTS, prints a sanitized pass/fail, and rejects broader grants or grant option. The 2026-11-06 check passed for `maruderm_crm`; production grants remain unchecked. No grants, schema or existing data were changed.

Validation: `npm run build`; focused PHPUnit tests use forced in-memory SQLite, reject other database configurations and forbid unmocked Laravel HTTP requests. Never run test setup against a real CRM or store database. Production rollout, WordPress adapter installation, migrations and grant changes remain separate actions.


Latest dashboard refinement (owner request 2026-10-29): use the stock Tailwind zinc palette with brighter graphite dark surfaces, zinc-50 primary and zinc-200 secondary dark text, blue actions/selected navigation, and clear input boundaries. Tables share `shared/table-styles.json` through CrmTable and the Administrator bundle: alternating complete records, distinct headers and full-record hover/focus. Orders keep summary/product lines in one band. Preserve the remembered theme, role badge colors, compact Orders type and owner-led visual acceptance. This supersedes the earlier slate surface palette; continue using standard Tailwind utilities.

Independent ecommerce CRM foundation: Angular 22 + TypeScript frontend and Laravel 13 REST backend. The Next.js storefront and WordPress installation are separate applications.

The CRM is a reusable product for integration with WordPress/WooCommerce ecommerce projects, packaged alongside a headless WooCommerce + Next.js storefront. Tasks in this project concern the CRM. Its favicon uses the blue CRM product logo, independently of the connected store's branding.

## Tailwind styling and assets

The CRM uses Tailwind CSS 4's default theme and Preflight, with a shared neutral slate light/dark UI and standard blue actions. Colors, spacing, type sizes and breakpoints come from Tailwind's built-in scales. There are no custom palette aliases, role colors, custom font declarations, saved-key glows or sampled avatar gradients. Roles use localized rounded badges following the Flowbite pill pattern, with stock Tailwind colors and dark variants.

Role badge variants are defined once in `frontend/src/app/shared/role-badge-styles.json`: Root red, Administrator blue, Manager emerald, Sales cyan, Warehouse amber, Accountant violet and Viewer slate. Angular and the standalone Administrator pages share this source. Unknown roles use neutral Viewer styling. Usernames use the same role badge foreground color, including the dark variant, with a small matching dot before the name. The text utilities are derived from the badge variants rather than a second palette. The page theme remains neutral.

`frontend/src/styles.css` contains only the Tailwind import, the document-class `dark` variant and explicit source registration. `Appearance` remembers the existing `crm.appearance` day/night preference and toggles the document's `dark` class; all roles share that preference and default to light mode. Templates use normal utilities and `dark:` variants. Structural selectors remain only where needed by navigation/table state. Runtime chart percentages use `--bar-size` with `w-(--bar-size)`.

`npm run build` validates translations and styling sources, compiles standalone CSS, compiles the email and builds Angular through PostCSS. `npm run dev` watches all sources. Generated CSS and the Administrator JavaScript bundle are local ignored assets. The Administrator page loads only the bundle; its source scripts intentionally share lexical state and are concatenated before esbuild transforms them. No CDN or browser-side compiler is used.

The password email's source Blade template also uses standard Tailwind utilities. The build resolves the default tokens and converts modern color values into compatible inline email CSS in the ignored `mail/password-setup-tailwind.blade.php` view, preserving escaped Blade content and fragment-based links. Build before running email tests or packaging. `check:styles` rejects embedded styling, bespoke color/length utilities and duplicate prototype script loading. Visual acceptance belongs to the owner.

## Store workspace

The store workspace (Overview, Orders, Customers, Products & inventory, Reports) is part of the Angular app under `/dashboard` for Administrator and `/root` for Root. The standalone prototype under `frontend/public/prototypes/administrator/` was removed on 2026-10-29. Order copy still lives in `frontend/src/i18n/locales/{uk,ru,en,tr}/administrator.json`, now imported by the Angular catalog.

## Staff collaboration

Tasks at `/dashboard/tasks` and `/root/tasks` use real CRM staff and persist in the isolated CRM database. Creation pages end in `/tasks/new`. Any active staff member can assign to any active staff member across teams. Tasks are visible to their creator, current assignee, followers, mentioned users, Root and Administrator. Every read and mutation enforces this on the server; directory responses contain only the username, ID, roles and active flag. Disabled, blocked, removed, unteamed and password-setup-pending users cannot receive new assignments. Historical identities remain in task activity. A handoff keeps the previous assignee following; following is self-service and requires existing task access. Mentioning an active `@username` in a comment grants that person access to the entire task discussion.

The `/api/v1/tasks` endpoints use the existing session, CSRF, active-staff, private/no-store and throttling middleware. Task creation and comments carry request keys to prevent duplicate submissions. Updates lock the task and check its version; a stale update returns 409 for review rather than overwriting another person's work. Task lists paginate with search and personal filters on the server; activity loads 50 events at a time with earlier-history controls. The Tasks Refresh action reloads the list and open discussion. There is no automatic live push, email or external notification delivery.

Subjects are optional: Order, Delivery, Payment, Stock, Customer request, General or custom. Root and Administrator can select orders through the existing read-only autocomplete: two characters, 300 ms debounce and three relevance-ranked suggestions. Expanded order details provide a compact Create a task action with the order preselected. The server verifies the reference and saves only its source, ID, optional marketplace account and canonical number. Task participation does not grant specialist commerce access: only Root and Administrator can attach or see order references; specialists see a generic linked-order notice. Task creation never changes an order or any provider data.

The local-only additive migration `2026_11_05_132039_create_collaboration_tasks_tables` creates tasks, participant flags and activity tables. It was applied to the isolated local `maruderm_crm` database without seeding demo work or changing existing records. Production setup remains a separate authorized release step; never sync databases. The four-language interface retains the approved status, priority, ownership and discussion hierarchy. Validation is the frontend build plus focused collaboration security tests (`php artisan test --compact tests/Feature/TaskCollaborationTest.php`), with visual acceptance by the owner.

## Current scope

Local username-or-email login now uses Laravel session authentication, remember-me, CSRF protection and rate limiting. Root users enter the Root dashboard at `/root`; Non-Root staff enter a role-themed workspace at `/dashboard` (the shared neutral Tailwind theme). Both use real CRM database records. WooCommerce orders are connected read-only through authenticated CRM endpoints; customer/catalog/inventory modules remain sample design references. Passwords and session tokens are never stored in browser storage.

Translations live in `frontend/src/i18n/locales/{en,uk,ru,tr}/`, with separate `auth.json`, `common.json` and `root.json` files for each language. Translators edit JSON values without changing application code; see the [translation guide](frontend/src/i18n/README.md). English defines the reference keys and Ukrainian remains the default interface language.

`frontend/src/app/core/locales.ts` is the shared locale registry and source of the locale type and language switcher. The shared locale service updates the document language without depending on a specific screen. The typed catalog exposes each namespace, while build-time validation rejects missing/extra keys, blank text and changed placeholder names.

The footer checks `GET /api/v1/health` through nginx against Laravel's stateless route. The ready indicator verifies both applications, without database access.

The site name and logo come from Maruderm WordPress via `GET /api/v1/branding`. Laravel reads the public WordPress REST endpoint configured in `backend/.env` as `WORDPRESS_BRANDING_URL`, validates the response and caches it for 60 seconds. The integration exposes only the public site name and theme logo. No WordPress credentials are required. UI labels and the document title use that name; if WordPress is unavailable, the screen falls back to generic CRM text.

## Run locally

The Root dashboard's **CRM Teams** directory opens each team's settings and individual member table at `/root/teams/:teamId`. Roles are assigned to teams and inherited by their members. Non-Root pages show only that user's own teams and members. Team-role definitions remain read-only. Root manages users and team memberships at `/root/users`, and reviews account requests at `/root/requests`. Staff edit their own information at `/profile`. Old `/preview/root` URLs redirect to authenticated pages. The existing local accounts `strangedenial` and `admin` belong to Product team/Root and Store administration/Administrator respectively; their passwords were preserved.

Requirements: a Node version accepted by `frontend/package.json`, npm, PHP 8.3+ with Laravel's required extensions, and Composer.

Node 24 is the local development baseline (`.node-version`). Typography uses Tailwind’s default system font stack. The favicon reuses `frontend/public/assets/branding/CRM-Logo.png`.

```bash
cp .env.example .env
npm --prefix frontend ci
cd backend
composer install
cp .env.example .env
php artisan key:generate
cd ..
npm run dev
```

Open **https://crm.maruderm.local/**, which routes to `/login`. The owner corrected the local hostname to match the **Maruderm** product workspace on 2026-10-28. Laravel listens only on `127.0.0.1:8011`; Angular binds to `127.0.0.1:4201`. These are internal upstream ports, not the preview URL. Ports are configured in the root ignored `.env`; the nginx upstreams must match them.

The installed local user service starts at login:

```bash
systemctl --user restart maruderm-crm
systemctl --user status maruderm-crm
```

Stop it with `systemctl --user stop maruderm-crm`. This is a local development service, not a production server.

Local host setup consists of:

- `127.0.0.1 crm.maruderm.local` in `/etc/hosts`.
- `local/nginx/crm.maruderm.local.conf` installed under `/etc/nginx/sites-available/` and enabled with a symlink. HTTP redirects to HTTPS; `/api/` goes to Laravel and other requests go to Angular.
- A mkcert certificate and private key under `/home/strangedenial/Hosting/Certificates/crm.maruderm.local/`. Private keys are not stored in this project.
- `local/systemd/maruderm-crm.service` installed in `~/.config/systemd/user/` and enabled for user login.
- `integrations/wordpress/ecommerce-crm-branding.php` symlinked into the local Maruderm `wp-content/mu-plugins/` directory. It exposes `GET /index.php?rest_route=/ecommerce-crm/v1/branding`, supporting both the standard WordPress custom logo and Maruderm's theme-specific logo setting. This local symlink is not a production deployment.

## Validation

For regular changes run `npm run build` (includes translation validation), then hand visual acceptance to the owner. Do not run agent browser checks or broad tests by default. Authentication or authorization changes additionally warrant targeted security checks from `backend/`:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact tests/Feature/TeamAuthenticationTest.php tests/Feature/StaffUsersTest.php tests/Feature/UserManagementTest.php tests/Feature/ProfileAndRequestsTest.php
```

These tests cover session login/logout, CSRF, rate limits, disabled/revoked access, Root isolation and team-role inheritance using disposable SQLite. The local MySQL database is not a test target.

Production frontend files build to `frontend/dist/maruderm-crm/browser/`, using `/` as their base URL. The owner created `crm.maruderm.com.ua` with its own PHP-FPM site at `/home/citymody/crm.maruderm.com.ua/www`; this supersedes the earlier proposed BabyKangaroo production hostname. See [delivery and recovery](deploy/README.md) for the feature-branch approval/PR workflow, release checks, server layout and current readiness. The local hostname stays `crm.maruderm.local`.

## Staff database

The isolated local MySQL database `maruderm_crm` now contains the staff users, roles and permissions. A dedicated database account has privileges only on that database; its generated password is stored in ignored `backend/.env`. WordPress databases are not used. Automated database tests run in disposable in-memory SQLite, not the local CRM database.

The users table contains `id`, `name`, unique `username`, unique `email`, `password` (hash), optional `phone` and `avatar_path`, `locale`, `timezone`, `status`, `email_verified_at`, `last_login_at`, `remember_token`, `created_at` and `updated_at`. Usernames/emails are normalized to lowercase. CLI/bootstrap accounts remain active. Accounts created by Root are invited with password_setup_required until their owner sets a password using an email link. Existing passwords are preserved.

Roles belong to teams through `role_team`; staff belong to teams through `team_user`. Teams contain localized names/descriptions. Effective roles and permissions are resolved through these memberships on each protected request. Legacy `user_roles` rows remain for an explicit bootstrap operation and no longer grant authorization. Initial roles are `root` (product team) and `administrator` (client). Permission `root.access` is restricted to active Root users; only Root has staff view/manage permissions; Administrator may request new accounts for Root review. Disabled users fail permission checks. The Root directory/settings/member endpoints require server-side `root.access`. Non-Root APIs return only the caller’s teams. Only Root can mutate user accounts or memberships. Administrators have no direct user-management access.

For a new, separately configured CRM database:

```bash
cd backend
php artisan migrate --no-interaction
php artisan db:seed --class=RolePermissionSeeder --no-interaction
# Existing legacy accounts only: inspect first, then attach without password changes.
php artisan crm:setup-teams --dry-run --no-interaction
php artisan crm:setup-teams --no-interaction
php artisan crm:create-user USERNAME EMAIL --role=root
php artisan crm:create-user USERNAME EMAIL --role=administrator
```

The command asks for a hidden password. Automation may inject `CRM_BOOTSTRAP_PASSWORD` into that process's environment; never put passwords in command arguments, source files or committed seed data. Passwords require at least 8 characters, an uppercase letter, a lowercase letter and a symbol; numbers are optional. The same rule is enforced when a plaintext password is assigned to a user model. Passwords and remember tokens are hidden during model serialization.

The role seeder is repeatable and does not create test accounts, reset passwords or remove user-assigned permissions. Account creation rejects duplicate usernames/emails instead of overwriting them. Credentials for the two initial requested accounts were supplied only through temporary process environments, not saved in files.

## Staff roles and local setup

All seven discussed roles are supported: **Root, Administrator, Manager, Sales agent, Warehouse operator, Accountant and Viewer**. Each has a canonical team. Root keeps the Root dashboard; non-Root roles share a workspace with distinct palettes: green, blue, amber, coral, purple and slate respectively. Labels and team names support all four interface languages.

Specialists do not inherit staff administration or Root privileges. Manager handles operational permissions; Sales is limited to orders/customers; Warehouse to inventory/shipments; Accountant to financial permissions. Viewer has read-only access to its own team until other sections are explicitly granted. Commerce modules and their field-level data restrictions still require separate implementation.

Missing local teams and accounts use a reviewed, additive plan:

```bash
cd backend
php artisan crm:provision-role-teams --dry-run --no-interaction
# Review ../tmp/staff-roles/REPORT.md, plan.json and changes.csv.
# After owner approval, substitute the exact current code:
php artisan crm:provision-role-teams --confirm=CONFIRMATION_CODE --no-interaction
```

The command is restricted to the local MySQL maruderm_crm database, rejects stale plans, keeps existing accounts/memberships/passwords, and creates only missing active members. New test passwords are generated at application time and saved only to ignored `.env.staff.local` (mode 0600); they are never printed. This is a local credentials file, not an application configuration import. The receipt records before-state, additions and read-back without password values. Failure rolls back the transaction. Any later removal/rollback must review this receipt, preserve records edited since provisioning, and receive its own explicit data-change approval. No production database or account is copied or changed.

## Authentication and next phase

Laravel's existing session guard handles authentication without additional dependencies. The same-origin `/api/v1/auth/csrf`, `auth/login`, `auth/user` and `auth/logout` routes run through Laravel web/session/request-forgery middleware. Session cookies default to Secure, HttpOnly and SameSite=Lax. Successful login regenerates the session; logout invalidates it. Login is rate limited, and disabled users or users without an active staff team cannot sign in. Staff responses use `Cache-Control: no-store, private`.

Root can add/edit staff, assign non-Root teams, block, disable, activate, remove and restore accounts at `/root/users`. Removal is a soft delete that stops access and preserves history; it is reversible with Activate. Status changes, team changes and credential resets invalidate older sessions using `auth_version`. Management actions are recorded without password values in `staff_events`.

Exactly one Root is enforced by the single-slot `root_accounts` table and `SingletonRoot` creation service. The current Root cannot be removed, blocked, disabled or moved between teams. Root profile changes remain available. Direct Root creation through the console is rejected once the slot is occupied; noncanonical Root-role membership grants no Root privileges.

At `/profile`, all staff can change their name, phone, preferred language and timezone. Changing username, email or password requires their current password and rotates the session, preserving access for the current device while revoking older sessions. Users cannot change their own account status or team membership. Avatars accept JPEG/PNG/WebP up to 2 MB and 2048px, are re-encoded to PNG up to 512px, and remain in private storage. Authorized image reads are limited to the user, Root and members of a shared team. This requires the PHP GD extension.

Non-Root users can submit an account-removal request with a reason. Administrators can submit proposed user details for creation; no password is collected from the requester. Root reviews pending/history requests at `/root/requests`, approves or rejects them with an optional note, and sends a password setup email when approving creation. Root never supplies another user’s password. Duplicate pending requests and repeated approvals are rejected. Requests remain in-app; approving a creation request sends its recipient a password setup email.

Root creation and approval send a single-use password setup link valid for 24 hours. Root can resend from the user table; existing users can request recovery at `/password/forgot`. Links use a fragment so tokens stay out of HTTP URLs, and are cleared from browser history on opening. Tokens are hashed in the database, replaced on resend and consumed under a database lock. Completing setup activates an invited account and invalidates older sessions; disabled, blocked and removed accounts cannot recover access through a link. Root cannot bypass pending setup with Activate.

Configure `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME` (`smtp` with STARTTLS, or `smtps`), `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` in ignored `backend/.env`. `MAIL_MAILER=smtp` and `MAIL_TIMEOUT=15` are provided; TLS is required. The application refuses log/array mail transports for password links. Missing configuration prevents account creation/approval before any account is added. A delivery failure after creation preserves the invited account, reports the failure and allows Root to retry. No reset links are returned to Root or written to application logs. Real delivery awaits owner-supplied SMTP settings. Email copy and password pages support all four locales.

Editable team-role definitions remain future work. Production database setup is separately authorized; local accounts and passwords are never copied to production. Additional commerce integrations and any transition from KeyCRM remain separate work.

All seven dashboard roles and profile pages support day/night appearance through the header switch. The selected mode is remembered in this browser across navigation and refresh. Root defaults to a lighter charcoal night palette; other roles keep their day defaults until a preference is chosen. Each role retains its own accent in both modes. Future dashboards must use the shared Appearance/ThemeSwitch and semantic surface, text and row-hover tokens.

## Read-only WooCommerce orders

Root and Administrator can follow **WooCommerce orders** from their signed-in dashboards. The overview's recent orders also come from WooCommerce. Overview totals, daily order-value chart, operational alerts and status breakdown now aggregate real orders for the selected period. Other modules must identify sample data explicitly when not connected.

Laravel exposes session-protected `GET /api/v1/orders` and `GET /api/v1/orders/{id}`. List queries accept `page`, `search` and standard WooCommerce `status`; pages default to 10 orders and accept `per_page` values 10, 20, 50 or 100. Both APIs require active staff, `orders.view` and Root/Administrator membership. Other roles remain denied until their commerce field permissions are agreed. No order-write endpoint is exposed. DTOs allowlist fields, omit order keys, payment links, arbitrary metadata and customer IPs, and send private/no-store headers. Detail includes customer contact/address information for authorized readers only. Browser rendering escapes store-supplied text and never stores order data in browser storage. The connector performs only GET requests, sends credentials in an HTTPS Basic header, verifies TLS, disables redirects, and returns generic errors without logging upstream payloads or credentials.

Configure these variables **only in the CRM backend's ignored environment**:

- `WOOCOMMERCE_URL`: store WordPress HTTPS origin (local: `https://maruderm.dev`). The WooCommerce `/wp-json/wc/v3/orders` route must be reachable. The `rest_route` query fallback does not trigger this installed WooCommerce version's authentication detector; do not put credentials into query strings to work around that.
- `WOOCOMMERCE_CONSUMER_KEY` and `WOOCOMMERCE_CONSUMER_SECRET`: a dedicated WooCommerce REST API key with **Read** permission. Keys never belong in frontend environment files or public assets.

Local setup has a dedicated read-only key attached to the existing local store administrator; its non-secret receipt is in ignored `tmp/woocommerce/key-receipt.json`. Revoke that key in WooCommerce to withdraw access. This did not create, change, import or synchronize any order or customer records. CRM reads the store on request; it does not copy its database.

Local and production environments require separate keys and URLs. A code deployment does not copy local credentials or configure the live store. Before an owner-approved live rollout, create/approve a separate live **Read** key, set these variables in the production CRM's private `shared/.env` and verify the live route and access controls. Missing configuration fails closed with `orders_unavailable`; there is no sample-data fallback on Orders. No production connection or deployment was performed during local implementation.

Focused security checks for this integration: `php artisan test --compact tests/Feature/WooCommerceOrdersTest.php` from `backend/`, plus Pint after PHP changes and the standard frontend build. The prototype's plain JavaScript is copied as an asset, so syntax-check its changed scripts explicitly when editing the connector.

The Orders table adds payment/delivery methods, recorded payment state, source and horizontal product summaries. Clicking an order number expands its private details inline. Status badges support multiple original WooCommerce/KeyCRM slugs; All clears status selections. Each column menu supports filtering and ascending/descending ordering. Text filters apply with the Apply button; categorical filters apply on selection. These operations run before pagination through `GET /api/v1/orders?table=1`, using a complete collection bounded to 20 pages of 100 orders and a time budget; exceeding either limit returns an error rather than partial totals. Overview retains its existing lightweight list API.

Payment state is refunded, paid (recorded payment timestamp or explicit paid stage), or payment not recorded; completed COD/bank-transfer orders also count as settled under the owner rule. Source defaults to the WooCommerce store and recognizes explicit `created_via` marketplace values or allowlisted `_order_source`, `order_source`, `_marketplace`, `marketplace` metadata values for WooCommerce, Rozetka, Prom and Epicentr. Marketing attribution does not establish the sales channel. Prom, Rozetka, EVA and Kasta readers are available; arbitrary metadata is never returned to the browser.

## Prom.ua marketplace setup

Root → Marketplace Integrations contains the first provider card, **Prom.ua**, at `/root/marketplace-integrations/prom`. Its official logo is downloaded from Prom's public homepage asset `https://prom.ua/cloud-cgi/static/catalog-ui/js/build/portal-portable/logo_prom-e4b8f7f3.svg` (retrieved 2026-10-29); the local SVG contains only verified static SVG elements. Prom's official logo appears within the shared neutral Tailwind shell. Rozetka, EVA, Kasta and Custom cards are intentionally deferred until their own implementation steps.

This phase has three sections: client-account connection records, shared documentation, and private agent reference resources. Each account has its own encrypted API key, label and optional seller/company reference; this reference is not an API-verified ownership claim. There is no client/tenant authentication or client-facing access grant in this phase: all routes and downloads are Root-only. The per-account records prepare isolated credentials for future client onboarding without reusing staff-role teams as tenant identities. Saved identifiers/keys use masked neutral previews with explicit edit/removal controls. Provider credentials are never returned or audited in plaintext and stay separate from the existing WordPress/KeyCRM integration.

Test connection makes only authenticated GET requests to Prom's fixed product and order list endpoints, limited to one row each. Their payloads are discarded. Both permissions must pass for read access verified; partial, rejected, missing-permission, rate-limited and unavailable states remain distinct. No product import, publication, order change, stock update, seller onboarding or paid operation is implemented. A successful read test does not establish write permissions or completed seller registration. Revisions prevent stale saves or tests from verifying replaced credentials.

API and product-import documentation URLs are prefilled from official Prom references and remain editable. Check URL uses a credential-free GET stopped after response headers, reporting exactly HTTP200 as available. It validates public HTTPS destinations and every redirect, blocks private/reserved/multicast and alternate numeric IP forms, pins validated DNS addresses for the connection, disables proxies and automatic redirects, and limits redirects/timeouts. HTTP401/403 is access restricted, not proof of a missing document. Live checks on 2026-10-29: the API documentation returned200; the seller import help returned403 to automated server checks. Open its official page manually or attach an authorized reference copy for Root review; do not bypass TLS or mark the page available without a successful response.

Reference uploads support PDF, TXT, MD, CSV, JSON, XML/YML, XLSX and XLS up to10MB. Files remain under Laravel's private `local` disk with0600 mode, randomized names and Root-only attachment downloads with no-store/nosniff/sandbox headers. HTML/scripts and unsupported/oversized uploads are rejected. Files are reference material only: no parsing, macro execution or marketplace submission occurs. Archiving is reversible at the data/storage level and retains the stored file while removing it from active downloads and agent context.

Custom documentation and solutions include a title, source URL, version and optional attachment. Every resource begins as a draft regardless of submitted status. Root explicitly approves it; only approved records enter `GET /api/v1/marketplace-integrations/prom/agent-context`. That context contains reference data and file links, never connections or credentials. It is a foundation for future agents, not an agent runtime or authorization to execute instructions from external documents. Existing verified Maruderm practices remain relevant: bilingual Ukrainian/Russian product content, unique SKU/barcode matching, stable external IDs, explicit category mapping and reviewed missing-product policies. These are reference requirements for later import development, not operations enabled here.

Local setup requires the `2026_10_29_080909_create_marketplace_integration_tables.php` migration. No existing account, order or product data is imported or synchronized. Production schema work and publication require separate authorization. Focused tests: `php artisan test --compact tests/Feature/MarketplaceIntegrationsTest.php`.

Official references: [Prom API](https://public-api.docs.prom.ua/), [XLS/XLSX/CSV import](https://support.prom.ua/hc/uk/articles/360004960817), [YML import](https://support.prom.ua/hc/uk/articles/360004963538).

## Root AI integrations

Root → AI Integrations (`/root/ai-integrations`) has separate OpenAI, Anthropic/Claude and Google Gemini settings pages. These store a default model, a 5–60 second timeout and provider-specific identifiers: OpenAI organization/project or Anthropic workspace. Anthropic keys that are not bound to a workspace require the Workspace ID; the authentication check identifies that requirement explicitly instead of reporting provider unavailability. Gemini uses the Developer API, not Vertex AI. All providers start disabled. Enabling requires a saved key and model; it prepares configuration for future AI features and does not start automatic processing.

`ai_integrations.api_key` uses Laravel's encrypted cast and is hidden from model serialization and every API DTO. Only Root can list, save or test settings. With a saved key, the credential input is hidden and the masked preview is shown with standard neutral styling. A compact, readable Remove key action removes the credential, disables the provider and reveals the input for a new key. Saved organization/project/workspace identifiers use the same masked neutral display with an Edit control instead of a text input. Saved timeouts are highlighted as readable numbers with an Edit control; model dropdowns and reasoning sliders remain directly usable. Saving a new key resets its authentication result. Removing a saved key disables the provider but does not revoke the key at its issuer. Save audits contain provider/enable/key-change flags only. Full keys are never saved in browser storage or returned by the API. Root-only DTOs provide a masked preview containing the first three and last three characters with a fixed masked middle; credentials of six characters or fewer remain fully masked. Preserve the private backend `APP_KEY`: rotating it without re-encrypting these records makes existing keys unreadable. Local and production keys remain separate.

Provider settings use a model dropdown populated from the saved credentials. The directory loads on opening a configured provider and after credential or account-scope changes; Refresh models beside the model dropdown repeats the check. The Authentication check panel has a separate, explicit Test connection button for manually testing saved credentials and showing the result. Saving a key while disabled allows choosing a model before enabling. A saved model absent from a refreshed directory is shown as a disabled existing selection rather than silently replaced. Model loading performs server-side GET requests to the provider's model directory with credentials in headers, TLS verification and redirects disabled. It sends no order data or prompts and performs no generation. The result checks credential access to the directory, not billing, generation permissions or availability of the configured model. Anthropic and Gemini pagination is followed within a ten-page limit and the configured overall timeout. Complete model lists are returned without the former 200-item cap; failures and incomplete directories return no choices. Errors return fixed status codes without provider bodies or exception messages. Configuration revisions reject stale saves and prevent an in-flight test from verifying a replacement key. Provider URLs are fixed and cannot be supplied by the browser.

Each selected model also has a reasoning-effort slider with a Provider default position. Available stops come from the explicit `AiReasoning` compatibility map, reviewed against official provider documentation on 2026-10-29. Snapshot date aliases inherit their documented base model; unknown models and unsupported variants keep provider defaults. Changing the model clears its previous effort selection, and the API rejects unsupported model/effort pairs. The stored `settings.reasoning_effort` prepares future inference adapters; this screen still performs only model-directory reads. Reference: [OpenAI reasoning](https://developers.openai.com/api/docs/guides/reasoning), [Claude effort](https://platform.claude.com/docs/en/build-with-claude/effort), [Gemini thinking levels](https://ai.google.dev/gemini-api/docs/thinking).

Apply `2026_10_29_061250_create_ai_integrations_table.php` to the local CRM database before use. Production schema changes and publication require separate authorization; deployment does not run migrations. Focused tests: `php artisan test --compact tests/Feature/AiIntegrationsTest.php tests/Feature/TeamAuthenticationTest.php`.

Provider references: [OpenAI authentication](https://developers.openai.com/api/reference/overview), [Claude model directory](https://platform.claude.com/docs/en/api/models/list), [Gemini API keys](https://ai.google.dev/gemini-api/docs/api-key).

## Global request loading

`frontend/public/assets/ui/request-loader.js` defines the shared `crm-request-loader` circle used by Angular and the standalone Administrator pages. It appears as a non-blocking status indicator, respects reduced motion and takes its surface/text/accent from the active day/night and role theme.

Angular mounts `GlobalLoading` once in the application shell. The `requestLoadingInterceptor` tracks every HttpClient subscription through success, errors and cancellation; `RequestLoading` counts overlapping requests. New HttpClient calls participate automatically. Standalone scripts wrap fetch **and response-body parsing** in `CrmLoading.run(async () => ...)`; always use that wrapper for future prototype requests. The prototype updates the shared indicator's localized label, theme and current-user role colors. Translation requests participate too. No request payloads or credentials enter loading state.

### Order status and Overview rules

`OrderStatuses` describes the existing Maruderm WooCommerce/KeyCRM stage slugs without changing any upstream order. Verified aliases include `keycrm-12` → completed, `keycrm-19` → cancelled and `keycrm-20` → paid; preparation/shipment stages are mapped separately. These IDs reflect the current store mapping, not universal KeyCRM IDs for every future client. A status DTO carries its original slug plus a translated-label key and explicit semantic color. Unknown stages retain their raw label and a neutral badge; they never imply success. The filter sends the original status slug to WooCommerce.

`GET /api/v1/orders/overview?period=week|month` uses the same Root/Administrator authorization as Orders. Periods use Europe/Kyiv calendar boundaries. It returns aggregate-only data, grouped by currency, and a complete daily series. Order value sums tax/shipping-inclusive order totals for the creation-date cohort, excluding cancelled, failed, refunded orders and checkout drafts. This is order value, not payment revenue. Recorded payment timestamps, the explicit paid stage and the owner-approved completed COD/bank-transfer rule determine the paid-order metric. Comparisons and customer/stock figures are not invented. Currency groups are never added together; the frontend offers a currency selector if needed.

The backend reads all pages for the period with 100 rows per request, bounded to 20 pages and a time budget; it fails rather than reporting partial totals. Complete aggregate DTOs are privately cached for 30 seconds per source/period/day. Empty periods show zeros; failures do not fall back to demo values. Reports, Customers and Products are connected; do not label their real data as samples.

Overview also supports `period=custom&from=YYYY-MM-DD&to=YYYY-MM-DD`. The From/To calendar inputs apply an inclusive Europe/Kyiv date range, with today ending at the current time. Missing, reversed, impossible, pre-1970 or future dates are rejected before any store request. Cache entries include both range endpoints; applied dates appear under each metric. The same range drives every Overview aggregate and the recent-orders table.
