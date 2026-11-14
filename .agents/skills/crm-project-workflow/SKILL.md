---
name: crm-project-workflow
description: Work on the Maruderm Angular/Laravel CRM, including translation corrections, staff roles, local services and PR-based delivery. Use only for this CRM, not its WordPress or Next.js siblings.
---

# CRM project workflow

Atelier design port (owner approval 2026-10-29): every role uses the shared AppShell (`frontend/src/app/shared/app-shell.*`) from `ui-concepts/concept-1-atelier.html`; Root follows `concept-6-root.html`. Dark mode uses zinc-950 pages, zinc-900 cards and zinc-800 borders, superseding the brighter graphite surfaces. Shared class strings live in `shared/ui.ts`; copy lives in the `atelier` namespace. Screens without a connected module (customers, products, audit log, store overview figures) are static design samples and must stay labelled as sample data. Inputs keep zinc-500 borders for 3:1 contrast.

Earlier dashboard refinement (owner request 2026-10-29): use the stock Tailwind zinc palette with brighter graphite dark surfaces, zinc-50 primary and zinc-200 secondary dark text, blue actions/selected navigation, and clear input boundaries. Tables share `shared/table-styles.json` through CrmTable and the Administrator bundle: alternating complete records, distinct headers and full-record hover/focus. Orders keep summary/product lines in one band. Preserve the remembered theme, role badge colors, compact Orders type and owner-led visual acceptance. This supersedes the earlier slate surface palette; continue using standard Tailwind utilities.

## Default Tailwind theme supersedes earlier visual rules (2026-10-29)

- Latest username refinement: shared UserLabel and standalone usernames inherit their own primary-role badge foreground utilities, including dark variants, with an aria-hidden `me-1 h-1.5 w-1.5 rounded-full bg-current` dot. Use roleTextClasses derived from the existing badge variant strings; no new palette or username-specific color map. Keep canonical role precedence and ordinary editable inputs.

- Owner refinement: role badges now use Flowbite-style rounded pills with default Tailwind colors. The single source is `frontend/src/app/shared/role-badge-styles.json`, consumed by the Angular RoleBadge helper and injected into the Administrator bundle. Root red / Administrator blue / Manager emerald / Sales cyan / Warehouse amber / Accountant violet / Viewer slate, including dark variants and a neutral fallback. Keep page themes neutral; usernames follow the latest refinement below. The prototype build watches the shared badge file.

- Use only Tailwind's standard palette, spacing, typography, breakpoints and Preflight. Current baseline is neutral slate with blue actions, shared across roles. No custom theme color aliases, per-role palettes, username dots/colors, saved-key glows, Prom tint, custom font resources or sampled avatar backgrounds. This explicitly supersedes historical visual requirements below.
- Appearance now controls only the remembered day/night preference and the document's `dark` class. Use `dark:` utilities; do not call the removed Appearance.styles(). Roles remain localized badge components and identities use the matching badge foreground, with the same permission and precedence logic.
- Prefer standard utilities to arbitrary values. Keep runtime chart widths in `--bar-size` and consume them with `w-(--bar-size)`. Keep contain-fit avatars with standard size/ratio utilities. The normal build validates sources, email output and bundled assets; owner handles visual acceptance.

## Tailwind styling (owner direction 2026-10-29)

- All CRM UI and the password email use Tailwind 4. Use templates/host utilities and Tailwind default theme tokens. Keep whole utility names literal; standalone prototype maps are scanned by both Tailwind builds. Do not add component CSS or embedded styles. Static Flowbite-style badges use standard Tailwind utilities; no extra theme aliases or runtime dependency is needed.
- `npm run build` runs translation/style checks, compiles standalone Tailwind CSS, builds the email's inline output, bundles the Administrator scripts and builds Angular. Generated files are ignored; deployment packaging includes the built assets/view. `npm run dev` watches all sources. See README for source/output paths and default Tailwind theme usage.
- Preserve theme, role and identity colors, 4:5 contain-fit avatars, full-row hover/focus, local logo artwork, accessibility, four languages and existing API/state behavior. Dynamic presentation values belong in CSS variables, not generated utility fragments or direct style assignments.

## Resolve the correct application

- Root: `/home/strangedenial/Hosting/maruderm/maruderm.crm`. Read its `AGENTS.md` and only the matching subtree rules; Laravel has a nested `backend/AGENTS.md`.
- This is independent of `maruderm.next` and `maruderm.dev`. Do not build or deploy those siblings for CRM-only changes.
- Local URL is `https://crm.maruderm.local`, using Maruderm WordPress branding; owner corrected the previous BabyKangaroo local hostname on 2026-10-28. Production hostname is `crm.maruderm.com.ua`. The earlier BabyKangaroo production hostname was superseded by the owner's actual server setup.
- `systemctl --user status/restart maruderm-crm` manages local Angular and Laravel. Nginx configuration and the unit's source copies live under `local/`; the actual site uses the existing mkcert CA. Do not disable TLS checks. Node HTTPS checks need `--use-system-ca`.

## Change the requested layer

- Identities use shared/user-label.ts with the matching role foreground and a leading dot; canonical STAFF_ROLES precedence and role DTOs remain authoritative.

- Display localized roles through the shared colored RoleBadge component; list all seven roles in Teams.

- All screens use the shared remembered light/dark mode, Appearance.mode(), ThemeSwitch and Tailwind dark variants; no per-role palette/style objects remain.

- Every table retains full-row hover/focus-within states using standard slate utilities.

- UI: `frontend/src/app/`; shared language registry: `frontend/src/app/core/locales.ts`.
- Translators: `frontend/src/i18n/locales/{en,uk,ru,tr}/{auth,common,root}.json`. Read `frontend/src/i18n/README.md`; preserve keys and `{site}` variables. English defines the schema, Ukrainian is the default. Add a namespace only with its real feature.
- WordPress branding: Laravel `/api/v1/branding` reads the public REST adapter from `integrations/wordpress/ecommerce-crm-branding.php`; the local MU-plugin is a symlink. WordPress may use `get_theme_mod('logo')` rather than `custom_logo`. Never substitute a copied logo for a broken connection without reporting it.
- CRM's own supplied mark is `frontend/public/assets/branding/CRM-Logo.png`. Reuse the existing `.crm-mark` display wrapper: the original PNG has transparent margins and is intentionally preserved byte-for-byte.
- The complete discussed roles are Root, Administrator, Manager, Sales agent, Warehouse operator, Accountant and Viewer. Read RoleName for canonical slugs and permission scope; do not give specialists Administrator permissions. Use the existing staff shell and core/roles.ts palettes.
- Populate missing role/team accounts only through the reviewed local crm:provision-role-teams dry run and matching confirmation code. The plan/report/CSV and receipt live under tmp/staff-roles. New generated credentials are stored only in ignored .env.staff.local (0600), never echoed; existing credentials remain unchanged.
- Staff: isolated MySQL `maruderm_crm`, its own database account in ignored `backend/.env`. Root is the product team; Administrator is the client. Both have staff permissions inherited through their teams; only Root has `root.access`, and disabled/unassigned users fail authorization. Legacy user_roles grants are not evaluated. Use crm:setup-teams --dry-run before explicitly attaching legacy staff; repeated seed runs do not restore removed memberships or reset team roles. Initial accounts already exist locally. Never reseed passwords or publish their credentials.
- Password rules are centralized in Laravel and model writes: minimum eight characters, uppercase/lowercase and a symbol; digits optional. New accounts use `CreateStaffUser` / `crm:create-user` with hidden or process-only passwords.
- Session authentication and team-derived permissions are connected locally. Root uses /root and all non-Root roles /dashboard; /preview/root redirects to protected /root. APIs use Laravel web middleware and CSRF cookies, not browser-stored tokens. Root can read all teams; Non-Root staff can read only /api/v1/my-teams. Root user management is /root/users; request review is /root/requests. All staff have /profile. Only Root creates/edits users or changes memberships/status; Administrator submits creation requests, others can request self-removal with a reason. Team-role definition editing remains absent. Exactly one canonical Root is enforced by root_accounts and SingletonRoot; protect it from every status/removal/membership operation. Other Root-role memberships never confer Root access. Never bypass these services from a new creation path.

## Profiles and account controls

- Root create/approval uses ManageStaffUsers to create invited accounts with random inaccessible credentials and password_setup_required=true. PasswordLinks preflights SMTP before creation and reports post-creation delivery failures honestly. User input from Root prohibits password fields; trusted CLI/bootstrap remains separate. The recipient sets their password through /password/set using a single-use fragment token valid strictly less than 24 hours. Resend replaces tokens, consumption locks the token/user records and rotates auth_version/remember_token. Status restoration must not bypass setup. Existing accounts keep their passwords.
- SMTP placeholders belong in ignored backend/.env (0600), mirrored safely in backend/.env.example; SMTP with TLS is required, log/array/fallback forbidden for reset links. Never log notification/SMTP exceptions containing bearer URLs. Backend email translations live in backend/lang/{uk,ru,en,tr}/password_setup.php, interface copy in the password JSON namespace. Test with Notification::fake; real delivery is pending owner configuration. PasswordEmailLinksTest covers expiry/replay/status restrictions and mail failure.

- StaffUserInput/ManageStaffUsers restrict mutation fields and apply Root-only authorization. Account removals are soft deletes; only Root can restore. Audit data never contains passwords or password hashes.
- ActiveStaff checks auth_version stored on login; profile credential changes must refresh the authenticated guard instance as well as the session version. Password/identity/team/status changes invalidate older sessions.
- AvatarController validates and re-encodes uploads using GD, stores PNGs with explicit private visibility and authorizes every read. Preserve randomized paths, content-type/nosniff/CSP headers and no-store responses.
- Staff requests deduplicate pending actions. Creation approval sends an email setup link; neither Root nor requester supplies the password. Rejecting a request does not mutate the account.

## Validate proportionally

- Owner rule (2026-10-28): regular Maruderm changes require only the relevant build, with visual acceptance handed to the owner. Do not run agent browser checks or broad tests by default.
- `npm run build` includes all four translation catalogs. Authentication/authorization changes additionally warrant `php artisan test --compact tests/Feature/TeamAuthenticationTest.php tests/Feature/StaffUsersTest.php tests/Feature/UserManagementTest.php tests/Feature/ProfileAndRequestsTest.php` from backend; explain the access-control reason. Tests use disposable SQLite, never the local CRM database.
- After editing PHP, use `vendor/bin/pint --dirty --format agent`. Preserve built-in CI/deployment checks without duplicating them locally.
- Laravel SetCacheHeaders skips POST requests: preserve NoStoreStaffResponses for every staff response, including authentication mutations. Factory models need refresh() before relying on database-default status in authorization assertions.
- Secret-file creation must explicitly chmod and verify 0600 before writing; do not rely only on umask, because the local project directory can inherit broader ACL permissions. Read back the final mode independently.
- Local credential/auth checks must not print cookies, headers, passwords, tokens or env values. Output selected status codes and yes/no findings only.
- Await all checks before finishing the task log. A successful script launch is not a passed validation.

## Deliver through the owner's approval gates

- Every new feature gets a new branch. Fetch and compare against origin/master before starting and before committing; check whether a rebase is needed. Before an approved push, inspect unmerged origin PRs and potential conflicts; stop on conflicts.
- Read `AGENTS.md` for the current workflow. Work and commit locally on `codex/<feature>`, obtain approval before push, then open a PR to `master`. Never auto-merge or apply the global direct-master workflow here.
- Remote: `git@github-tuncadev:tuncadev/maruderm-crm.git`, verified as `tuncadev` / `tunca.development@gmail.com`. Use `IdentitiesOnly=yes`; verify the API credential separately. Do not expose auth-status output or use One-V credentials.
- Deployment instructions live in `deploy/README.md`; inspect current workflow files and repository variables instead of assuming the initial setup is already pushed, enabled or live. Merged PRs are the intended production trigger; closing unmerged PRs must not deploy.
- Database synchronization is prohibited. Code deployment does not migrate, seed, create users or copy a local database. Production app data and integrations require their own authorized setup.

- Owner identity clarification (2026-10-28): dashboard topbars show only the colored dot + username beside the avatar, without a separate role badge. Identity rows have one dotted, role-colored username; show a distinct display name only as secondary plain text, and omit it when it duplicates the username (case-insensitive). Avoid two dotted labels for one person. This supersedes earlier name-color/topbar role-badge guidance.

- Owner account-control placement (2026-10-28): Send password reset link, Block, Disable and Remove belong inside User Edit, not the user-list row. Reset targets the saved account email; require saving email edits first. Keep status confirmations, Root/self protections and 24-hour single-use server expiry. Removed rows retain Activate for restoration because they are not editable.

- Avatars use standard Tailwind sizing, aspect-4/5, rounded-lg and object-contain; private avatar storage and validation remain unchanged.

- Sampled avatar gradients were removed by the default-theme direction; do not restore the old directive.

- **2026-10-28, CRM local hostname:** carried the earlier BabyKangaroo hostname into Maruderm work without flagging the mismatch. Owner corrected it to `crm.maruderm.local`. Keep nginx, certificate paths, hosts, Angular allowed hosts, Laravel APP_URL and preview links aligned; product/workspace identity mismatches should be surfaced before sharing links.

- **2026-10-28, CRM login diagnostics:** a Node HTTPS probe omitted the documented system CA flag, and a model probe guessed `isRoot()` instead of the existing `isRootAccount()`. Neither changed credentials. Use Python’s trusted system HTTPS client or `node --use-system-ca`, inspect existing model methods before invoking them, and report only statuses/booleans from authentication probes. A hostname change does not reset passwords; distinguish hash mismatch from account status and session failures before proposing a reset.

## Read-only WooCommerce order integration

- Orders in the Administrator HTML reference and its recent-orders panel read the local store through Laravel `/api/v1/orders` and `/api/v1/orders/{id}`. Root/Administrator only initially; preserve active-session, orders.view and explicit role gates. Other commerce modules remain samples.
- Use `WooCommerceOrders` for server-only GET requests. Base URL and Read API keys live in ignored backend/.env; live has separate credentials in private shared/.env after approval. Do not copy databases or local secrets to production. No order writes are authorized by this read integration.
- Use the actual `/wp-json/wc/v3/orders` path: this installed WooCommerce checks REQUEST_URI for `wp-json/wc/` before consuming Basic credentials. An index.php?rest_route request reached the endpoint but returned WordPress invalid_username because WooCommerce authentication never ran. Never move keys into URL queries as a workaround. Local pretty REST route was verified.
- Run the focused WooCommerceOrdersTest security cases, Pint for PHP and the frontend build. Static connector JavaScript is copied without compilation; `node --check` on edited scripts is useful. Keep errors generic and personal order data out of logs/browser storage.
- During initial setup a patch and an Artisan test invocation used the wrong working-directory prefix. Use absolute paths for scripted edits and run backend Artisan commands in backend, separately from root-relative writes. No secret values were emitted or order records changed.

- Static prototype initialization waits for DOMContentLoaded so all deferred modules are defined before fetched translations invoke their renderers; avoid timing-dependent startup between scripts and fetch responses.

- **2026-10-29, command locations:** the parent Maruderm workspace is not a Git repository, and the CRM root is not the Composer project. Git runs from `maruderm.crm`; Composer/Artisan run from `maruderm.crm/backend`. Discovery commands at the wrong roots failed without changing files; always set the matching working directory.

- **2026-10-29, AI settings test creation:** repeated a backend-prefixed write target while the shell already ran inside backend; the write failed, and the following commands checked only the generated scaffold. Recreated the test file from the repository root and ran the real suite successfully. Use absolute paths for heredoc targets and run validation in a separate tool call after a successful write.

- **2026-10-29, AI model pagination tests:** fake callbacks accessed missing first-page cursor offsets directly, raising warnings that the connection service correctly converted to unavailable results. Use null-coalescing or offsetExists for optional Http client Request query parameters; assert every page and the complete returned directory.

- **2026-10-29, Claude credentials:** an Anthropic key not bound to a workspace returned HTTP400 requesting anthropic-workspace-id. The generic status had called this provider unavailability. Recognize the required-workspace response without returning provider bodies, flag Workspace ID as required, and keep the saved key and enable state unchanged. Do not diagnose a key as invalid from a generic400 or guess the owner's workspace. Verified with a real model-directory GET; no generation.

- **2026-10-29, Prom setup:** Prom served its SVG logo with gzip encoding even to a minimal urllib client; validate response encoding before checking SVG markup. Initial validation rejected compressed bytes safely. Decode gzip, then check the SVG for scripts, event attributes, foreign objects and external references before saving. Documentation availability is separate from accuracy/authentication: API docs returned200; the public import-help endpoint returned403 to the credential-free server check and must display restricted.
- **2026-10-29, marketplace validation:** initial tests reused an exhausted wildcard HTTP fake and mocked bracketed IPv6 hosts as public DNS names. Fixed the fake sequence and normalized IPv6 literals before private-IP checks, adding alternate numeric-IP protection. Test real scopes/results rather than allowing safe exception handling to conceal fixture errors.

- **2026-10-29, Tailwind migration lessons:** prototype tags can span template-literal interpolations and some identities/notes are created through DOM APIs; retain complete literal utility strings for those paths as well as static markup. Keep Root collapsed/menu variants at the original specificity so mobile layout overrides still apply. Component ancestry/theme states must survive conversion. The email compiler uses the installed `@tailwindcss/node` API with its required `onDependency` callback. Run commands relative to their explicit project/frontend/backend directory. Build success does not replace owner visual acceptance.

- The tracked CRM skill sits under an ignored `.agents` parent. Stage its updates with `git add -u -- .agents/skills/crm-project-workflow/SKILL.md`; normal explicit-path staging can return an ignored-path error after staging other files. Inspect the index, and never force-add the whole directory.

- **2026-10-29, default-theme cleanup lessons:** protect template interpolations when normalizing classes; punctuation such as a ternary colon is executable syntax. Close Angular control-flow blocks explicitly. Match prototype script tags by src even when extra attributes exist, and load only the bundled entrypoint; the style guard now enforces this. Merge duplicate class attributes from conversion. The email compiler resolves default Tailwind variables with nested fallbacks and converts them to email-compatible inline declarations. Replace existing files with update patches, not delete/add operations for the same path in a single patch.

- **2026-10-29, CRM shared table theme (Codex):** Angular rejected an imported JSON property as static directive host `class` metadata. **Lesson:** bind host `[class]` to a directive property for shared imported class strings; literal static host metadata cannot evaluate the JSON property. The normal build caught the issue before commit.

- **2026-10-29, CRM color contrast calculation (Codex):** the first token parser assumed numeric OKLCH lightness and hue; Tailwind uses percentage lightness and `none` for achromatic hue. **Lesson:** parse the installed token syntax explicitly before calculating contrast. Corrected calculation passed all nine selected text/surface pairs; this is not a project-wide conformance audit.

- **2026-11-02, TurboSMS setup (Codex):** Composer/Artisan were initially invoked from the workspace root and root-relative reads from backend. **Lesson:** run backend commands in the explicit backend directory and frontend/root reads in the project root; list actual test filenames before opening them. TurboSMS tests must use GET /user/balance.json with a Bearer token and check response_code, since API errors also return HTTP 200; never use message/send for a connection test.

- **2026-11-02, CRM Communications category (Codex):** first build caught a missing translation for the new connection kind on the Root dashboard. **Lesson:** when extending a shared kind union, update every typed label map, including atelier.kinds, in all four locales.

- **2026-11-02, TurboSMS branding (Codex):** initially used the public homepage mark and an orange band; the owner supplied the blue member logo. **Lesson:** use https://turbosms.ua/img/member/logo.png for this CRM and standard blue brand utilities.

- **2026-11-02, production SMS research (Codex):** a script inventory attempted to read __pycache__ as a file, and a public JS bundle needed gzip decoding before UTF-8 decoding. Both failed without data changes. **Lesson:** filter inventories with is_file(); inspect content encoding or gzip magic before decoding remote assets.

- **2026-11-02, verified production SMS reads:** KeyCRM app GET /conversations/messages/by_client/{client_id} returns historical outgoing turbo_sms messages with state and external_id. Eight sampled external_id UUIDs were accepted by TurboSMS GET /message/status.json and confirmed Delivered. This is the authenticated internal app API, not a documented OpenAPI route. Results are customer-level, without an explicit order foreign key in the sampled messages; require order audit/time or message-reference evidence before assigning them to a specific order. Production WordPress stores _keycrm_order_id but had no SMS metadata/tables/order notes in the inspection. Never equate an empty message result to proven Not sent.

- **2026-11-02, SMS Status implementation (Codex):** early diagnostics guessed a test filename, assumed a legacy KeyCRM env value was the current OpenAPI key (one 401, then stopped), and inferred methods/payloads before observing them (a rejected POST to the read-only batch metadata URL). Direct Node fetch probes also returned TypeError while the installed Playwright request client worked. **Lesson:** inventory files; validate legacy credential purpose once; observe actual read requests and response shapes before implementing. The verified full order list is GET /orders with filters[status_id] covering every status, not an unfiltered autocomplete/search query. Reuse isRootAccount() from existing reader authorization.

- **SMS Status column (2026-11-02):** GET /api/v1/orders/sms-status enriches up to three visible references per request after the table loads. KeyCrmSmsHistory uses ignored backend KEYCRM_SMS_USERNAME/KEYCRM_SMS_PASSWORD for the fixed hzlglobal2026 app host; token cache is encrypted. It indexes all statuses, correlates outgoing turbo_sms records against unique order send actions within 10 seconds across the customer’s orders, and verifies external_id through TurboSMS GET /message/status.json. Ambiguity/incomplete/failed reads remain Unknown; no matching records are not proof of Not sent. No SMS sending or KeyCRM data writes are implemented. Production env configuration is separate.

- **Canonical status presentation (owner request 2026-11-02):** all status labels and payment-method labels now use shared/StatusLabels, shared/status-mappings.json and i18n/locales/{locale}/statuses.json. Normalize upstream codes/descriptions to canonical keys; do not render provider text/raw codes or add ad hoc per-component mappings. Orders, Overview, Reports, customer history, stock, accounts/requests, integration checks, AI checks and sidebar states use the registry. Unknown codes get a localized fallback. The build checks alias targets and four-locale parity. All 13 payment descriptions in the live order inventory were mapped, including NovaPay, Visa/Mastercard, online payment and seller-account transfer. Existing business-state/tone mappings remain unchanged.

- **2026-11-02, status migration (Codex):** TypeScript rejected dot access to DELIVERY_ICONS.unknown under noPropertyAccessFromIndexSignature. Use DELIVERY_ICONS['unknown'] for the safe icon fallback.

- **Read-only scope audit (2026-11-02):** current commerce clients read orders/catalog/SMS/receipts and status/directories; non-GET provider calls are authentication/session actions, Nova Poshta read RPC, Vchasno task 18 register status, or a fixed GraphQL branding query. No current commerce path sends SMS, creates shipments/receipts, or updates provider orders/products. This is not a global read-only mode: CRM account/settings/profile/manual fiscal-link writes, account emails and AI generation remain. Local AI_FILE_TOOLS was true; production at 16cf1298 had it false. 61 focused provider/access tests passed with mocks. Recheck configuration/revision before repeating runtime claims. Diagnostic lesson: inventory exact files and put rg flags before --.

- **2026-11-02, CRM release lesson (Codex):** gh variable get is unavailable on this machine; deployment enablement is read with gh api repos/tuncadev/maruderm-crm/actions/variables/DEPLOY_ENABLED --jq .value. Production SMS setup is targeted credential configuration, never a database import.

- **2026-11-05, CRM Tasks preview (Codex):** added a lazy route before creating its component files. The running Angular watcher cached the unresolved import and continued serving the previous bundle although a separate production build passed. **Lesson:** create lazy component files before adding routes; when the owner reports missing new navigation after a passing build, inspect dev compilation and restart the local service if it retains a failed resolution. Verify the served bundle, not just the production build.

- **2026-11-05, CRM order autocomplete (Codex):** the earlier picker requested a page size of 5, but the existing order controller accepts only 10/20/50/100. Corrected the autocomplete to request 10 and display the top 3 after server ranking. An initial edit command also used project-root paths while running from backend and failed without changing files. **Lesson:** check request validation before reusing an API and use an explicit project-root working directory for multi-layer edits.

## Real staff collaboration (owner approval 2026-11-05)

- Tasks are persistent local CRM data through session-protected `/api/v1/tasks`; the sample actor switcher and reset behavior are removed. All active staff can assign across teams. Readers/writers are creator, assignee, followers, mentioned users, Root and Administrator. Server-scoped lookup protects every endpoint, including follow/comment/history. Unfollowing cannot enroll outsiders; handoffs keep the outgoing assignee following.
- Task directory identities are minimal username/ID/roles/active data, with no email, phone, team details or password fields. Do not grant users.view/users.manage. Mentions are resolved server-side from active usernames and grant task discussion access. Inactive accounts remain historical identities but are unavailable for assignment.
- Preserve Root/Administrator commerce boundaries: verify order references on creation and redact references/search for other roles. No provider writes or specialist order permissions are added by task assignment.
- New additive schema is `2026_11_05_132039_create_collaboration_tasks_tables`, applied locally only. Do not seed demo tasks or copy databases. No production release is authorized by local wiring.
- Task mutations use row locking, versions and activity records; create/comment request keys protect retries. Frontend errors retain draft text. Refresh reloads the board and selected discussion; there is no live push or email delivery. Run the normal build and focused TaskCollaborationTest for access-control work; owner performs visual acceptance.
- Implementation lessons: hydrate database-default fields with refresh() before presenting a newly created task (version must be 1, never null). Reload selected task details when refreshing a board, not only the summary list. Run Pint from backend or use its full path; a project-root vendor/bin/pint command failed without changing source.

## Read-boundary hardening, 2026-11-06

- The WordPress bridge adapter is branding-only, AI tools cannot edit files, customer identity/payment evidence is shared, and source snapshots/caches are account/instance scoped. Follow README's current architecture section; older scope descriptions above are historical.
- Keep possible duplicates included and visibly labelled; automatic fiscal links are inferred/probable. The real Root audit exposes recorded staff event codes without metadata. No full SaaS tenant boundary or incremental warehouse exists yet.
- Verification lesson: use explicit project-root paths for multi-file edits and backend working directories only for backend-relative commands. Two initial path-mismatched commands failed before writes; corrected paths and isolated checks completed the intended work.

- Hardening build lesson: when adding origin/account identity to a row, update narrow Pick types and order-picker DTO mapping together. Angular caught the omitted optional origin field; corrected before the final build. Run Pint from backend with its actual vendor path.

## Local order mirror preparation, 2026-11-06

- OrderMirror and WooOrderSync implement opt-in encrypted CRM-only WooCommerce persistence. Other marketplaces keep their existing readers. Polling is Laravel everyTwoMinutes; dev runner starts schedule:work. Migration/import activation and new signing credentials require the separately recorded approvals. Read README for pending runtime state.
- Tests force ORDER_SYNC_ENABLED=false by default and new sync tests enable it explicitly. HTTP fakes reject stray requests. A deliberate foreign-target guard test must restore database.default in finally before RefreshDatabase teardown; an initial fixture omitted that restoration and teardown attempted a blocked MySQL connection. No schema/data writes occurred. Restore test configuration even when expecting an exception.
- Inspect optional HTTP query keys with null coalescing; reconciliation requests do not carry modified_after. Reuse one Http sequence for fail/retry scenarios instead of stacking wildcard fakes.

- **2026-11-06, approved local mirror activation:** the MySQL session rejected epoch-day `1970-01-01 00:00:01` for the initial TIMESTAMP cursor. SQLite checks did not catch the timezone-boundary restriction; no orders were imported before the error. Use January 2 for the initial cursor and refresh the persisted sync state before saving an error marker, so rejected dirty cursor fields are not retried by the catch block. Check partial database state before resuming; preserve the existing approved schema and source scope.

- **2026-11-13, CRM report chart (Codex):** a read-only lookup guessed `backend/app/Commerce/OrderReport.php`; the actual file is `backend/app/OrderReport.php`. Inventory exact source paths with `rg --files` before reading them. The failed lookup made no changes.

- **2026-11-13, CRM calendar research (Codex):** a combined read-only search included the removed `ui-concepts` directory. Inventory current reference directories before searching historical UI paths; the matching heatmap remains in `frontend/src/app/features/staff/overview.html`.

- **2026-11-13, CRM weekday heatmap (Codex):** one fixture expected 09:00 UTC on October 26 at 12:00 Kyiv, overlooking the October 25 daylight-saving change. The focused test caught it; corrected to 11:00 Kyiv. Use date-specific IANA timezone offsets in hour-group assertions, especially around DST boundaries.

- **2026-11-13, CRM report popups (Codex):** owner review found hover cards behind later glass cards. Backdrop blur creates a stacking context, so a child popup z-index cannot lift it over sibling sections. Report sections now rise while a `data-report-popup` descendant is present. Apply popup layering at the containing card as well as the popup; owner performs visual acceptance.

- **2026-11-13, CRM/private analytics (Codex):** chmod(0600) on existing project env files masked their named PHP ACLs and made the reader return 503. Restored PHP read access with the existing ACLs, verified anonymous/bad-key rejection and an authenticated aggregate read. Preserve ACLs when updating existing env files; do not change permissions blindly. Discovery also guessed Branding/WordPressBranding source filenames, and one ACL command repeated backend/ while already in backend; inventory exact paths and use absolute paths for cross-project operations.
