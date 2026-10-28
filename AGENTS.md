# Maruderm CRM

## Git and deployment workflow (owner request 2026-10-28)

- Every new feature uses a new branch. Fetch and compare with `origin/master` before starting and again before committing; determine whether a rebase is needed. Before any approved push, inspect open origin PRs and potential conflicts. Stop on conflicts for owner instructions.
- Owner direction (2026-10-28): organize CRM users into teams with team-assigned roles inherited by members. The local CRM now persists teams, team roles and memberships; users inherit permissions through teams. Root has the team directory/settings/member pages, Non-Root roles have distinct themed workspaces showing only their own teams. Legacy user_roles rows are retained solely for explicit bootstrap; they no longer grant access.
- Role dashboards must be visually distinct, including their theme colors, so the active workspace is immediately recognizable. Root uses a dark charcoal theme with blue accents; Administrator uses a pale green theme. The owner authorized local authentication and real teams on 2026-10-28.
- This project overrides the global direct-master integration workflow: create a local `codex/<feature>` branch from updated `master`, work and validate locally, and commit task files locally.
- Obtain the owner's approval before pushing a feature branch. Approval to create/configure this repository does not authorize merging a PR or deploying the application before its PR is merged.
- After an approved push, open a PR to `master`. Do not merge it unless the owner explicitly requests that. Never push application changes directly to `master`.
- Merged PRs to `master` trigger the production deployment workflow. Closing a PR without merging and pushes to feature branches do not deploy.
- Initial repository bootstrap is the existing accepted CRM application on `master`; deployment automation is reviewed on its own feature branch/PR.
- Use only `git@github-tuncadev:tuncadev/maruderm-crm.git` and the `tuncadev` GitHub identity (`tunca.development@gmail.com`). Do not use One-V credentials or remotes.
- Read `.agents/skills/crm-project-workflow/SKILL.md` for repeatable feature/translation/staff work, and `deploy/README.md` before deployment work. Preserve the distinction between prepared automation, an approved push, a merged PR and an actually verified live release.

## Architecture and local work

- Owner UI rule (2026-10-28): every CRM table must visibly change the full row background on hover to a contrasting theme-appropriate color. Reuse the global tbody row rule and inherited --table-row-hover token; maintain the equivalent focus-within state for keyboard navigation.

- Full discussed staff role list: Root, Administrator, Manager, Sales agent, Warehouse operator, Accountant and Viewer. Maintain one canonical team per role; do not silently reduce this list to Root/Administrator. Role-to-team mapping and permissions are centralized in RoleName and localized team data in config/staff-teams.php.
- Non-Root dashboards share the staff shell with distinct per-role palettes and visible role labels. Operational/financial permission names define future module boundaries; they do not imply connected commerce modules. Specialist roles do not receive users.view/users.manage or root.access.
- Local population uses crm:provision-role-teams --dry-run, then the exact reviewed --confirm code. It preserves existing accounts and writes newly generated test credentials only to ignored .env.staff.local with mode 0600. Never print that file or reset existing passwords.

- Independent Angular frontend (`frontend/`) and Laravel REST backend (`backend/`). This is a sibling of the Next.js storefront, not part of its deployment.
- Read `README.md` for local startup and current acceptance scope. Shared Maruderm working rules apply.
- Read the nested `backend/AGENTS.md` before backend work and the relevant entries in `.agents/lessons.md` before similar work.
- All interface copy must support Ukrainian, Russian, English and Turkish. Ukrainian is the default. English and Turkish were explicitly requested on 2026-10-28. Use the shared locale registry in `frontend/src/app/core/locales.ts`; every screen must provide all four translations.
- Store translated interface text in `frontend/src/i18n/locales/<locale>/<namespace>.json`, never in component TypeScript or templates. Follow `frontend/src/i18n/README.md`. English is the reference key structure. Keep matching keys and placeholders in all locales; run `npm run check:i18n` after translation changes (also automatic before production builds).
- Owner scope, 2026-10-28: local username/email session login, WordPress branding, persisted teams and all seven role dashboards. Team settings and members are read-only; user/team editing remains a future phase. No order, customer, inventory or KeyCRM integration is connected.
- Local URL: `https://crm.kangaroo.local`. Owner confirmed Maruderm WordPress supplies branding despite the BabyKangaroo hostname. Do not silently change the connected project.
- Login now sends credentials only to the same-origin Laravel session endpoint after CSRF initialization. Never store passwords or authentication tokens in browser storage or logs. Session cookies are Secure, HttpOnly and SameSite=Lax. Preserve Laravel request-forgery middleware, login throttling, session regeneration/logout invalidation and backend active-staff/Root authorization.
- Staff data lives in the isolated local MySQL `maruderm_crm` database, accessed by its own scoped database account through ignored `backend/.env`. Do not connect to any WordPress database.
- Roles and permissions use `roles`, `permissions`, `role_permissions`, `teams`, `role_team` and `team_user`. `user_roles` is legacy bootstrap data only. Root belongs to the product team; Administrator belongs to the client. Use Laravel authorization, including `root.access`, rather than relying on menu visibility.
- New users are created through `CreateStaffUser` / `php artisan crm:create-user`; the role option selects the matching canonical team, without a direct user-role grant. Passwords require at least 8 characters, uppercase and lowercase letters and a symbol; digits are optional. Password creation and model updates enforce the same default rule. Never commit initial credentials or silently reset existing account passwords in seeders.
- Do not sync databases between environments. Local-only work does not authorize production publication.
- Regular changes require only `npm run build`; visual acceptance belongs to the owner. Do not run agent browser checks or broad tests by default. Authentication/authorization changes additionally warrant the targeted backend security tests (state the reason). No Next.js checks are needed for this separate application.
