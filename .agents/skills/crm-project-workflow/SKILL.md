---
name: crm-project-workflow
description: Work on the Maruderm Angular/Laravel CRM, including translation corrections, staff roles, local services and PR-based delivery. Use only for this CRM, not its WordPress or Next.js siblings.
---

# CRM project workflow

## Resolve the correct application

- Root: `/home/strangedenial/Hosting/maruderm/maruderm.crm`. Read its `AGENTS.md` and only the matching subtree rules; Laravel has a nested `backend/AGENTS.md`.
- This is independent of `maruderm.next` and `maruderm.dev`. Do not build or deploy those siblings for CRM-only changes.
- Local URL is `https://crm.kangaroo.local`, intentionally using Maruderm WordPress branding. Production hostname is `crm.maruderm.com.ua`. The earlier BabyKangaroo production hostname was superseded by the owner's actual server setup.
- `systemctl --user status/restart maruderm-crm` manages local Angular and Laravel. Nginx configuration and the unit's source copies live under `local/`; the actual site uses the existing mkcert CA. Do not disable TLS checks. Node HTTPS checks need `--use-system-ca`.

## Change the requested layer

- Every table uses the shared full-row hover/focus-within background from frontend/src/styles.css. Set --table-row-hover on the containing dashboard theme; keep it visibly distinct from the normal table surface. Do not add tables without this row state.

- UI: `frontend/src/app/`; shared language registry: `frontend/src/app/core/locales.ts`.
- Translators: `frontend/src/i18n/locales/{en,uk,ru,tr}/{auth,common,root}.json`. Read `frontend/src/i18n/README.md`; preserve keys and `{site}` variables. English defines the schema, Ukrainian is the default. Add a namespace only with its real feature.
- WordPress branding: Laravel `/api/v1/branding` reads the public REST adapter from `integrations/wordpress/ecommerce-crm-branding.php`; the local MU-plugin is a symlink. WordPress may use `get_theme_mod('logo')` rather than `custom_logo`. Never substitute a copied logo for a broken connection without reporting it.
- CRM's own supplied mark is `frontend/public/assets/branding/CRM-Logo.png`. Reuse the existing `.crm-mark` display wrapper: the original PNG has transparent margins and is intentionally preserved byte-for-byte.
- The complete discussed roles are Root, Administrator, Manager, Sales agent, Warehouse operator, Accountant and Viewer. Read RoleName for canonical slugs and permission scope; do not give specialists Administrator permissions. Use the existing staff shell and core/roles.ts palettes.
- Populate missing role/team accounts only through the reviewed local crm:provision-role-teams dry run and matching confirmation code. The plan/report/CSV and receipt live under tmp/staff-roles. New generated credentials are stored only in ignored .env.staff.local (0600), never echoed; existing credentials remain unchanged.
- Staff: isolated MySQL `maruderm_crm`, its own database account in ignored `backend/.env`. Root is the product team; Administrator is the client. Both have staff permissions inherited through their teams; only Root has `root.access`, and disabled/unassigned users fail authorization. Legacy user_roles grants are not evaluated. Use crm:setup-teams --dry-run before explicitly attaching legacy staff; repeated seed runs do not restore removed memberships or reset team roles. Initial accounts already exist locally. Never reseed passwords or publish their credentials.
- Password rules are centralized in Laravel and model writes: minimum eight characters, uppercase/lowercase and a symbol; digits optional. New accounts use `CreateStaffUser` / `crm:create-user` with hidden or process-only passwords.
- Session authentication and team-derived permissions are connected locally. Root uses /root and all non-Root roles /dashboard; /preview/root redirects to protected /root. APIs use Laravel web middleware and CSRF cookies, not browser-stored tokens. Root can read all teams; Non-Root staff can read only /api/v1/my-teams. Team/member editing endpoints remain absent. The last active Root must be protected and Administrators prevented from managing Root before mutation endpoints are enabled.

## Validate proportionally

- Owner rule (2026-10-28): regular Maruderm changes require only the relevant build, with visual acceptance handed to the owner. Do not run agent browser checks or broad tests by default.
- `npm run build` includes all four translation catalogs. Authentication/authorization changes additionally warrant `php artisan test --compact tests/Feature/TeamAuthenticationTest.php tests/Feature/StaffUsersTest.php` from backend; explain the access-control reason. Tests use disposable SQLite, never the local CRM database.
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
