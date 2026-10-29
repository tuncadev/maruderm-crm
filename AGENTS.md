# Maruderm CRM

Latest dashboard refinement (owner request 2026-10-29): use the stock Tailwind zinc palette with brighter graphite dark surfaces, zinc-50 primary and zinc-200 secondary dark text, blue actions/selected navigation, and clear input boundaries. Tables share `shared/table-styles.json` through CrmTable and the Administrator bundle: alternating complete records, distinct headers and full-record hover/focus. Orders keep summary/product lines in one band. Preserve the remembered theme, role badge colors, compact Orders type and owner-led visual acceptance. This supersedes the earlier slate surface palette; continue using standard Tailwind utilities.

## Current visual baseline (owner direction 2026-10-29)

- Username refinement (2026-10-29): displayed usernames use their own canonical role badge foreground color in day/night modes, with an aria-hidden `me-1 h-1.5 w-1.5 rounded-full bg-current` dot before the text. Derive text utilities from the shared badge variants through roleTextClasses; no duplicate color palette. Apply through shared UserLabel and the standalone identity renderer. Page themes remain neutral; editable field values stay ordinary inputs.

- Role badge refinement (2026-10-29): use the owner-supplied Flowbite rounded pill structure with standard Tailwind colors. Shared `frontend/src/app/shared/role-badge-styles.json` defines base utilities and all seven role variants for Angular and the standalone Administrator pages. Root red, Administrator blue, Manager emerald, Sales cyan, Warehouse amber, Accountant violet, Viewer slate; unknown roles use the Viewer styling. Include dark variants and localized text. This is a narrow exception to neutral role badges, not permission to restore per-role page palettes.

Use Tailwind's default theme, palette, spacing, typography, breakpoints and Preflight. The CRM currently uses a shared neutral slate light/dark theme with standard blue actions. This direction supersedes every earlier requirement for bespoke role palettes, colored usernames/dots, purple Prom surfaces, saved-key glows, fixed pixel metrics, custom fonts or sampled avatar gradients. Keep explicit role labels and accessible states; do not restore the old colors or add custom theme aliases. Use `dark:` utilities and the existing remembered day/night preference. Avatar images remain contain-fit with a standard `aspect-4/5` frame. Use standard utilities rather than arbitrary color/length values; runtime chart percentages may use `w-(--bar-size)`. Source selectors used for real navigation/table states are allowed. Only the owner performs visual acceptance; regular validation remains the build.

## Accessibility across the entire project (owner request 2026-10-29)

- Apply WCAG 2.2 Level A/AA to every current and future screen, component, form, theme and interaction. Aim for applicable AAA criteria where practical. This includes Root, every staff role, standalone pages, and all supported languages in both day/night modes.
- Choose theme, text, placeholder, hover and focus colors for at least 4.5:1 contrast for ordinary text, 3:1 for qualifying large text, and 3:1 for essential UI boundaries and indicators. Color and glow must never be the only way to communicate state.
- Use readable, scalable typography; preserve text resizing to 200%, text spacing, and reflow at 320 CSS pixels. WCAG specifies no universal minimum font size: do not mistake tiny text with passing contrast for a readable interface. Keep action labels clearly legible, keyboard operable and visibly focused, with accessible names and at least 24×24 CSS-pixel targets or an applicable WCAG exception.
- Follow applicable WCAG 3 draft guidance when practical, without weakening WCAG 2.2 requirements or claiming WCAG 3 conformance while it remains a working draft. References: https://www.w3.org/TR/WCAG22/ and https://www.w3.org/WAI/standards-guidelines/wcag/wcag3-intro/.
- Preserve the owner's build-only validation/visual-acceptance policy. Run additional focused accessibility validation when explicitly requested or materially necessary; do not claim project-wide conformance from a build or isolated checks.

## Git and deployment workflow (owner request 2026-10-28)

- Every new feature uses a new branch. Fetch and compare with `origin/master` before starting and again before committing; determine whether a rebase is needed. Before any approved push, inspect open origin PRs and potential conflicts. Stop on conflicts for owner instructions.
- Owner direction (2026-10-28): organize CRM users into teams with team-assigned roles inherited by members. The local CRM now persists teams, team roles and memberships; users inherit permissions through teams. Root has the team directory/settings/member pages, Non-Root roles have distinct themed workspaces showing only their own teams. Legacy user_roles rows are retained solely for explicit bootstrap; they no longer grant access.
- Role dashboards share the standard Tailwind theme; the active role remains explicitly labeled.
- This project overrides the global direct-master integration workflow: create a local `codex/<feature>` branch from updated `master`, work and validate locally, and commit task files locally.
- Obtain the owner's approval before pushing a feature branch. Approval to create/configure this repository does not authorize merging a PR or deploying the application before its PR is merged.
- After an approved push, open a PR to `master`. Do not merge it unless the owner explicitly requests that. Never push application changes directly to `master`.
- Merged PRs to `master` trigger the production deployment workflow. Closing a PR without merging and pushes to feature branches do not deploy.
- Initial repository bootstrap is the existing accepted CRM application on `master`; deployment automation is reviewed on its own feature branch/PR.
- Use only `git@github-tuncadev:tuncadev/maruderm-crm.git` and the `tuncadev` GitHub identity (`tunca.development@gmail.com`). Do not use One-V credentials or remotes.
- Read `.agents/skills/crm-project-workflow/SKILL.md` for repeatable feature/translation/staff work, and `deploy/README.md` before deployment work. Preserve the distinction between prepared automation, an approved push, a merged PR and an actually verified live release.

## Architecture and local work

- Owner styling direction (2026-10-29): the entire CRM uses Tailwind CSS 4 only. Author utilities in templates/host classes or complete literal prototype class maps; do not reintroduce component CSS, inline stylesheets, Flowbite or another styling framework. `frontend/src/styles.css` contains Tailwind imports/source registration, theme aliases and local font resources only. Runtime palette/avatar/chart values use CSS variables consumed by utilities. `npm run build` compiles standalone CSS, the Administrator JavaScript bundle and the generated email view before Angular. `npm run dev` watches all of them. Read README's Tailwind section before extending the pipeline.

- Render identities through shared/user-label.ts using their own role badge foreground color and leading dot. Keep canonical STAFF_ROLES precedence and the existing role DTOs; do not derive identity from the currently viewed team.

- Render localized roles through shared/role-badge.ts with the shared Flowbite-style role badge. The Teams directory still lists all seven roles.

- Every current/future screen supports shared light/dark modes through Appearance.mode(), ThemeSwitch and Tailwind dark variants. The same remembered preference applies to every role; Appearance no longer supplies palette/style objects.

- Owner password policy (2026-10-28): Root never supplies passwords for other users. Root-created/approved accounts remain invited with password_setup_required until a single-use email link is consumed within 24 hours. Root resends links; recovery is public and rate limited. Only SMTP with TLS delivers links, never log/array/fallback transports. Keep bearer links out of API responses, logs, browser storage and HTTP query strings. Existing CLI/bootstrap passwords remain unchanged. Configure mail only in ignored backend/.env; production setup is separate.

- Owner account rules (2026-10-28): exactly one Root account. root_accounts has a single allowed primary-key slot and references the canonical Root user. Root cannot be blocked, disabled, removed, or reassigned through application code; self-service profile edits remain allowed. CreateStaffUser/SingletonRoot also enforce this for CLI account creation.
- Only Root creates or edits accounts or changes status/team membership through /root/users. Administrator can request user creation from /profile; other users can request their own removal with a reason. Root reviews /root/requests. Requests never change accounts before approval.
- All staff can edit /profile and upload avatars. Identity/password changes require current password, rotate the current session and invalidate other sessions via auth_version. Avatar uploads accept JPEG/PNG/WebP up to 2 MB/2048px, re-encode privately to PNG up to 512px and are served only to self, Root or shared-team members. Never expose private storage directly.
- Removal is reversible soft deletion; Activate restores an account. Do not hard-delete user records or erase avatar/audit/request history without a separately authorized data operation. Profile input cannot alter status, teams, auth_version or avatar_path.

- Tables must retain full-row hover and focus-within backgrounds using standard slate utilities.

- Full discussed staff role list: Root, Administrator, Manager, Sales agent, Warehouse operator, Accountant and Viewer. Maintain one canonical team per role; do not silently reduce this list to Root/Administrator. Role-to-team mapping and permissions are centralized in RoleName and localized team data in config/staff-teams.php.
- Non-Root dashboards share the staff shell with the shared Tailwind theme and visible role labels. Operational/financial permission names define future module boundaries; they do not imply connected commerce modules. Specialist roles do not receive users.view/users.manage or root.access.
- Local population uses crm:provision-role-teams --dry-run, then the exact reviewed --confirm code. It preserves existing accounts and writes newly generated test credentials only to ignored .env.staff.local with mode 0600. Never print that file or reset existing passwords.

- Independent Angular frontend (`frontend/`) and Laravel REST backend (`backend/`). This is a sibling of the Next.js storefront, not part of its deployment.
- Read `README.md` for local startup and current acceptance scope. Shared Maruderm working rules apply.
- Read the nested `backend/AGENTS.md` before backend work and the relevant entries in `.agents/lessons.md` before similar work.
- All interface copy must support Ukrainian, Russian, English and Turkish. Ukrainian is the default. English and Turkish were explicitly requested on 2026-10-28. Use the shared locale registry in `frontend/src/app/core/locales.ts`; every screen must provide all four translations.
- Store translated interface text in `frontend/src/i18n/locales/<locale>/<namespace>.json`, never in component TypeScript or templates. Follow `frontend/src/i18n/README.md`. English is the reference key structure. Keep matching keys and placeholders in all locales; run `npm run check:i18n` after translation changes (also automatic before production builds).
- Owner scope, 2026-10-28: local username/email session login, WordPress branding, persisted teams and all seven role dashboards. Team-role definitions remain read-only; Root manages users and memberships, and users manage their own profile. Administrator submits creation requests for Root approval. Owner authorized read-only WooCommerce order integration on 2026-10-28. Local CRM reads local WooCommerce; production requires its own private URL/key and separate publication approval. Customer/catalog/inventory/KeyCRM integration remains unconnected.
- Local URL: `https://crm.maruderm.local`. Owner corrected the local hostname on 2026-10-28; CRM belongs to the Maruderm product workspace. Maruderm WordPress continues to supply store branding.
- Login now sends credentials only to the same-origin Laravel session endpoint after CSRF initialization. Never store passwords or authentication tokens in browser storage or logs. Session cookies are Secure, HttpOnly and SameSite=Lax. Preserve Laravel request-forgery middleware, login throttling, session regeneration/logout invalidation and backend active-staff/Root authorization.
- Staff data lives in the isolated local MySQL `maruderm_crm` database, accessed by its own scoped database account through ignored `backend/.env`. Do not connect to any WordPress database.
- Roles and permissions use `roles`, `permissions`, `role_permissions`, `teams`, `role_team` and `team_user`. `user_roles` is legacy bootstrap data only. Root belongs to the product team; Administrator belongs to the client. users.view/users.manage/root.access are Root-only regardless of legacy role-permission rows. Use Laravel authorization rather than menu visibility.
- New users are created through `CreateStaffUser` / `php artisan crm:create-user`; the role option selects the matching canonical team, without a direct user-role grant. Passwords require at least 8 characters, uppercase and lowercase letters and a symbol; digits are optional. Password creation and model updates enforce the same default rule. Never commit initial credentials or silently reset existing account passwords in seeders.
- Do not sync databases between environments. Local-only work does not authorize production publication.
- Regular changes require only `npm run build`; visual acceptance belongs to the owner. Do not run agent browser checks or broad tests by default. Authentication/authorization changes additionally warrant the targeted backend security tests (state the reason). No Next.js checks are needed for this separate application.

- Owner identity clarification (2026-10-28): dashboard topbars show only the colored dot + username beside the avatar, without a separate role badge. Identity rows have one dotted, role-colored username; show a distinct display name only as secondary plain text, and omit it when it duplicates the username (case-insensitive). Avoid two dotted labels for one person. This supersedes earlier name-color/topbar role-badge guidance.

- Owner account-control placement (2026-10-28): Send password reset link, Block, Disable and Remove belong inside User Edit, not the user-list row. Reset targets the saved account email; require saving email edits first. Keep status confirmations, Root/self protections and 24-hour single-use server expiry. Removed rows retain Activate for restoration because they are not editable.

- Avatars use standard width utilities, aspect-4/5, rounded-lg and object-contain. Keep the full image visible without distortion, and preserve private storage and server validation.

- The sampled-avatar background directive has been removed under the default-theme direction. Do not restore custom color sampling/gradients.

- WooCommerce orders (owner scope 2026-10-28): read-only list/details and recent orders use Laravel session-protected `/api/v1/orders`, initially Root/Administrator only. Do not grant specialist order fields without an explicit role decision. Credentials stay in ignored backend/.env, with separate local and production keys; never put them in URLs or frontend files. Keep the WooCommerce connection GET-only, TLS verified, redirect-disabled, DTO-allowlisted and private/no-store. Other prototype data remains sample. See README for connection and validation details.
