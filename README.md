# Maruderm CRM

Independent ecommerce CRM foundation: Angular 22 + TypeScript frontend and Laravel 13 REST backend. The Next.js storefront and WordPress installation are separate applications.

## Current scope

Local login and Root team-management **previews only**, with Ukrainian/Russian/English/Turkish language switching and responsive layouts. The login preview includes password visibility. Submitting the form only displays a preview notice: credentials are never sent or persisted. There are no authentication endpoints or connected order/customer/inventory services.

Translations live in `frontend/src/i18n/locales/{en,uk,ru,tr}/`, with separate `auth.json` and `common.json` files for each language. Translators edit JSON values without changing application code; see the [translation guide](frontend/src/i18n/README.md). English defines the reference keys and Ukrainian remains the default interface language.

`frontend/src/app/core/locales.ts` is the shared locale registry and source of the locale type and language switcher. The shared locale service updates the document language without depending on a specific screen. The typed catalog exposes each namespace, while build-time validation rejects missing/extra keys, blank text and changed placeholder names.

The footer checks `GET /api/v1/health` through nginx against Laravel's stateless route. The ready indicator verifies both applications, without database access.

The site name and logo come from Maruderm WordPress via `GET /api/v1/branding`. Laravel reads the public WordPress REST endpoint configured in `backend/.env` as `WORDPRESS_BRANDING_URL`, validates the response and caches it for 60 seconds. The integration exposes only the public site name and theme logo. No WordPress credentials are required. UI labels and the document title use that name; if WordPress is unavailable, the screen falls back to generic CRM text.

## Run locally

The static Root dashboard is available at `/preview/root`, with a distinct charcoal/blue theme. Its **CRM Teams** directory opens each example team's settings and individual member table at `/preview/root/teams/:teamId`. The preview describes team-assigned roles inherited by members. All teams, names and member emails are fictional fixtures; settings are read-only, and team persistence, inherited backend authorization and authentication remain unconnected. Existing staff user-role data is unchanged. The shared dashboard shell preserves branding, navigation and language switching between these pages.

Requirements: a Node version accepted by `frontend/package.json`, npm, PHP 8.3+ with Laravel's required extensions, and Composer.

Node 24 is the local development baseline (`.node-version`). Fonts and favicon are copied from the existing Maruderm storefront and served locally.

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

Open **https://crm.kangaroo.local/**, which routes to `/login`. The owner confirmed this hostname should use **Maruderm** branding. Laravel listens only on `127.0.0.1:8011`; Angular binds to `127.0.0.1:4201`. These are internal upstream ports, not the preview URL. Ports are configured in the root ignored `.env`; the nginx upstreams must match them.

The installed local user service starts at login:

```bash
systemctl --user restart maruderm-crm
systemctl --user status maruderm-crm
```

Stop it with `systemctl --user stop maruderm-crm`. This is a local development service, not a production server.

Local host setup consists of:

- `127.0.0.1 crm.kangaroo.local` in `/etc/hosts`.
- `local/nginx/crm.kangaroo.local.conf` installed under `/etc/nginx/sites-available/` and enabled with a symlink. HTTP redirects to HTTPS; `/api/` goes to Laravel and other requests go to Angular.
- A mkcert certificate and private key under `/home/strangedenial/Hosting/Certificates/crm.kangaroo.local/`. Private keys are not stored in this project.
- `local/systemd/maruderm-crm.service` installed in `~/.config/systemd/user/` and enabled for user login.
- `integrations/wordpress/ecommerce-crm-branding.php` symlinked into the local Maruderm `wp-content/mu-plugins/` directory. It exposes `GET /index.php?rest_route=/ecommerce-crm/v1/branding`, supporting both the standard WordPress custom logo and Maruderm's theme-specific logo setting. This local symlink is not a production deployment.

## Validation

```bash
npm run build
npm run check:i18n
npm run test:i18n
npm run check:backend
```

Production frontend files build to `frontend/dist/maruderm-crm/browser/`, using `/` as their base URL. The owner created `crm.maruderm.com.ua` with its own PHP-FPM site at `/home/citymody/crm.maruderm.com.ua/www`; this supersedes the earlier proposed BabyKangaroo production hostname. See [delivery and recovery](deploy/README.md) for the feature-branch approval/PR workflow, release checks, server layout and current readiness. The local hostname stays `crm.kangaroo.local`.

## Staff database

The isolated local MySQL database `maruderm_crm` now contains the staff users, roles and permissions. A dedicated database account has privileges only on that database; its generated password is stored in ignored `backend/.env`. WordPress databases are not used. Automated database tests run in disposable in-memory SQLite, not the local CRM database.

The users table contains `id`, `name`, unique `username`, unique `email`, `password` (hash), optional `phone` and `avatar_path`, `locale`, `timezone`, `status`, `email_verified_at`, `last_login_at`, `remember_token`, `created_at` and `updated_at`. Usernames/emails are normalized to lowercase. Newly created local accounts are active, default to Ukrainian and Europe/Kyiv, and have no fabricated email-verification or login timestamps.

Roles are separate from users: `roles`, `permissions`, `role_permissions` and `user_roles` support multiple roles per user. Initial roles are `root` (product team) and `administrator` (client). Permission `root.access` is restricted to active Root users; both roles have staff view/manage permissions. Disabled users fail permission checks. These are server-side authorization primitives; no user-management API or menu is exposed yet.

For a new, separately configured CRM database:

```bash
cd backend
php artisan migrate --no-interaction
php artisan db:seed --class=RolePermissionSeeder --no-interaction
php artisan crm:create-user USERNAME EMAIL --role=root
php artisan crm:create-user USERNAME EMAIL --role=administrator
```

The command asks for a hidden password. Automation may inject `CRM_BOOTSTRAP_PASSWORD` into that process's environment; never put passwords in command arguments, source files or committed seed data. Passwords require at least 8 characters, an uppercase letter, a lowercase letter and a symbol; numbers are optional. The same rule is enforced when a plaintext password is assigned to a user model. Passwords and remember tokens are hidden during model serialization.

The role seeder is repeatable and does not create test accounts, reset passwords or remove user-assigned permissions. Account creation rejects duplicate usernames/emails instead of overwriting them. Credentials for the two initial requested accounts were supplied only through temporary process environments, not saved in files.

## Next phase

The login screen remains a preview. Next comes Laravel Sanctum session authentication, Root's separate menu and client administration screens. User-management mutations must check the acting user's permissions, prevent Administrators from managing Root accounts and protect the last active Root before those endpoints are enabled. Commerce integrations, ownership of stock/order fields, and any transition from KeyCRM remain separate planned work.
