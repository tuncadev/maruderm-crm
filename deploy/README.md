# CRM delivery and recovery

Owner workflow, 2026-10-28: work and commit locally on a feature branch, obtain approval before pushing, open a PR to `master`, then let the owner merge. Do not use the global direct-master workflow for this repository.

## Repository and checks

- Private repository: `tuncadev/maruderm-crm`; local remote: `git@github-tuncadev:tuncadev/maruderm-crm.git`.
- `github-tuncadev` is the Tunca personal identity, verified as `tuncadev` / `tunca.development@gmail.com`. Use `IdentitiesOnly=yes`. API credentials must be verified separately; an inherited token can differ from the saved CLI login.
- `CI / Validate CRM` builds Angular, validates translations, runs Laravel/Pint, tests the release manager and rejects formatter changes. The actual required GitHub check context is `Validate CRM`.
- The production workflow listens only for **merged** PRs targeting `master`, checks out the exact merge commit, reruns validation and builds a production runtime archive. Closed unmerged PRs and feature-branch pushes do not deploy. `DEPLOY_ENABLED=true` is also required.
- Initial bootstrap `master` contains the previously accepted application. Deployment automation is introduced in its own reviewed feature PR. Nothing should be merged by an agent without explicit owner authorization.

## Production architecture

```text
/home/citymody/crm.maruderm.com.ua/
  www/
    index.php                  Stable PHP launcher
    current -> ../releases/<sha>/backend/public
    <hashed JS/CSS>             Immutable assets retained for cached pages
    assets/, fonts/, index.html, release.json -> current/...
  releases/<sha>/backend/       Private Laravel application and production vendor
  shared/.env                  Production-only configuration, mode 0600
  shared/storage/              Persistent Laravel runtime data
  deploy-incoming/             Private checked archives / release script
  deploy-state/                Locks, previous pointers, private logs, original placeholder
```

PHP-FPM uses **PHP 8.4**, verified through the actual site's process; the default SSH CLI is 8.3. Deployment commands explicitly use `/usr/local/php84/bin/php`. The hoster's default FPM configuration routes unknown paths to `index.php` and ignores `.htaccess`. An HTML-only hosting placeholder returns 403 at `/` because `index.php` is the default index. See [provider documentation](https://www.ukraine.com.ua/wiki/hosting/web-servers/php-fpm/).

Laravel serves the compiled Angular shell for `/`, `/login` and other frontend routes, while unknown `/api/` paths return JSON 404. Nginx serves static assets directly. Only the public directory is linked under `www`; Laravel source, vendor, `.env`, logs and storage are outside the document root. The stable launcher reads the live pointer each request so new releases do not depend on clearing PHP's realpath cache or restarting the shared pool.

## Activation

1. Build and validate a committed revision in Actions. Production Composer install excludes development packages.
2. Package runtime files only and calculate SHA-256. Local `.env` files, database contents, source maps and credentials are not deployment inputs.
3. Upload using the dedicated CRM Actions key and pinned server host key; serialize deploys with both Actions concurrency and a server-side file lock.
4. Validate the checksum and archive paths, prepare private env/storage links and runtime config, then smoke-test the candidate on a temporary loopback PHP server. Verify API health, Angular shell, a real JS asset and revision marker.
5. Preserve the original hosting placeholder on first activation. Atomically replace the public-only `www/current` pointer and verify public HTTPS API/SPA/JS/revision responses.
6. On failed activation, restore the previous pointer automatically; on a failed first activation, restore the original placeholder. Keep current, previous and one older complete code release. Never prune shared data.

The deploy script **never runs migrations, seeders, account creation, database imports or WordPress operations**. Database changes require separate, explicitly authorized production work; local staff accounts are not copied to production.

## Configuration and current limitations

Actions secrets: `SSH_PRIVATE_KEY` (dedicated deployment identity) and `SSH_KNOWN_HOSTS`. The server password is not copied to GitHub. The key is marked `restrict` in `authorized_keys`, disabling forwarding/PTY features; commands still run as the shared hosting user, so this is not per-site OS isolation.

`shared/.env` is created privately with a new production app key, `APP_ENV=production`, `APP_DEBUG=false`, secure cookies, file sessions/cache and log-only mail. Database credentials are deliberately unset until production database setup is authorized. Existing local account passwords are never stored in source or deployment settings.

The production WordPress origin is `https://wp.maruderm.com.ua`. Its new public branding adapter is not yet installed there (verified HTTP 404); publishing that WordPress integration requires its own reviewed source deployment. The CRM handles this with its documented generic-branding fallback. Do not call production branding connected until the adapter is deployed and read back. Session authentication and role-specific dashboards are implemented locally. Production authentication still requires separately authorized staff database setup; deployment never copies local accounts or provisions that database.

Check the repository variables and actual remote pointer before saying deployment is enabled or an application is live. While setup is awaiting the owner's initial push approval, the repository may still be empty and `DEPLOY_ENABLED` remains false.

## Manual rollback

Read the current pointer, identify the live full SHA, then run over the approved hosting SSH connection:

```bash
python3 /home/citymody/crm.maruderm.com.ua/deploy-incoming/release.py rollback FULL_LIVE_SHA
```

Rollback refuses if the supplied SHA is not currently live. Verify the previous `/release.json`, `/login` and `/api/v1/health` after recovery. It never changes the database. The release script is available server-side after the first Actions upload.

## Local verification

```bash
npm run build
npm run check:backend
npm run test:i18n
python3 -m unittest discover -s deploy/tests
```

For a local packaged-runtime exercise, install production Composer dependencies in an ignored temporary directory and set `CRM_RUNTIME_VENDOR` when running `node deploy/package.mjs FULL_SHA`. Release-manager overrides `CRM_APP_ROOT`, `CRM_PHP` and `CRM_ORIGIN` exist for sandbox tests only; production Actions uses the fixed CRM host paths. Never point tests at production or the real local CRM database.

The runtime package includes Laravel email views and the four backend language catalogs; these are needed by the staff invitation/password-link workflow. Production WooCommerce orders require separate Read credentials in `shared/.env` and an independently provisioned CRM staff database. Code publication does not supply either from local data.
