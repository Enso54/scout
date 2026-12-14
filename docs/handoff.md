# Scout: handoff

## Status

Steps 1 (skeleton) and 2 (login and the app shell) are built. No Meta code, alerts or analytics yet.

What exists:

- Laravel 13 (PHP 8.3), Livewire 4 (class-based components), Tailwind CSS 4 via Vite, MariaDB 10.11. India time in
  the app (`APP_TIMEZONE=Asia/Kolkata`); the server clock stays on UTC. Sessions, cache and queue on the database; no
  Redis, no queue worker.
- **Login** (Fortify, copied from Suvadi): email + password, then a code from an authenticator app (or a recovery
  code) on one box. No registration, no "remember me", no password reset by email. Only the routes in
  `routes/fortify.php` exist.
- **First-login steps** (`App\Support\FirstLogin`): temporary password → own password → authenticator app → recovery
  codes shown once and confirmed saved. Nothing else opens (pages: `RequireFirstLoginSetup`; Livewire actions:
  `FirstLoginHook`) until all three are done; logging out always works.
- **Users** are managed only with artisan commands (below). One kind of user; every page and Livewire action checks the
  `use-scout` Gate (route middleware, `render()` and each action), so roles can be added later.
- **Account menu** (top bar): Change password (logs out other devices), Recovery codes (view or make new ones, only
  after typing the password; 5 tries a minute; shown for 10 minutes), Log out.
- **Rate limits** (Suvadi's numbers, in Laravel): password step 5 a minute per email + address and 20 a minute per
  address; code step, counted separately, 5 a minute per waiting login + address.
- **Session limits** (`SessionLimits`, as Suvadi): 30 minutes idle (`SESSION_LIFETIME`), 12 hours at most
  (`SCOUT_SESSION_HOURS`).
- **Audit log** (`App\Models\AuditLog`, write-once: model events and the query builder refuse updates and deletes):
  logins, failed logins, wrong codes, logouts, password changes, two-step set up, recovery codes saved / viewed /
  regenerated, and the three user commands. The Audit log page lists them newest first, 50 a page, with a filter.
- **Security**: Suvadi's security headers (CSP with a nonce, `X-Frame-Options`, HSTS on https...) on every page;
  Cloudflare's address ranges as the only trusted proxies (`bootstrap/trusted-proxies.php`); production will sit behind
  Cloudflare at scout.vanchilingam.com. Typed secrets are never flashed back (`dontFlash`), and the PHP image keeps
  function arguments out of stack traces (`zend.exception_ignore_args`).
- **App shell** (`resources/views/layouts/app.blade.php`, see docs/design.md, "Scout differences"): sidebar on desktop
  (260 px, collapsible to 64 px, remembered), bottom tab bar with More on phones. Alerts, Analytics, Campaigns and
  Settings are placeholders ("Nothing here yet"). Alert severity tokens and `<x-severity-badge>` are ready.
- `config/scout.php` reads the `META_*` settings; nothing uses them yet.
- Docker devbox (project `scout`): app on 8100, Vite on 5174, scheduler, MariaDB with no host port.
- CI: install, build, audits, Pint, tests on SQLite and MariaDB.

## Start and stop (devbox)

First time:

```bash
cp .env.example .env
```

In `.env`, set `DB_PASSWORD=devpass` (the devbox database password from `docker-compose.yml`). Leave the `META_*`
values empty for now. Then:

```bash
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose run --rm vite sh -c "npm install && npm run build"
```

Every day after that:

```bash
docker compose up -d       # start
docker compose down        # stop (the database volume scout_db is kept)
```

After pulling this branch: `docker compose up -d --build` (the PHP image changed), then
`docker compose exec app composer install`, `docker compose exec app php artisan migrate` and the `npm run build` line
above.

## Users

```bash
docker compose exec app php artisan scout:user:create you@example.com "Your Name"   # prints a temporary password once
docker compose exec app php artisan scout:user:reset you@example.com                # new temporary password, two-step off, logged out everywhere
docker compose exec app php artisan scout:user:remove you@example.com               # asks first; --force to skip
```

**First user on the devbox:** run `scout:user:create`, open http://localhost:8100, log in with the temporary password,
then follow the three steps: choose your own password (12+ characters), scan the QR code with an authenticator app and
type its 6-digit code, then save the recovery codes and tick the box.

Lost phone or forgotten password: `scout:user:reset`, then the first-login steps again (new key, new recovery codes).
A reset or removal also ends a login that is waiting at the code screen.

## Tests

```bash
docker compose exec app php artisan test
```

They run on an in-memory SQLite database. To run them on MariaDB, as in CI:

```bash
docker compose exec -e DB_CONNECTION=mariadb -e DB_DATABASE=scout_test -e DB_USERNAME=scout -e DB_PASSWORD=devpass app php artisan test
```

Code style: `docker compose exec app vendor/bin/pint --test`.

## Decisions and pitfalls

- **Database password lives in `.env`, not in compose.** `php artisan serve` drops environment variables that `.env`
  also defines, so a password set only in `docker-compose.yml` never reaches web requests.
- The app container runs as your host user (UID 1000), so `vendor/` and `storage/` stay owned by you.
- **A half-finished login is tied to the user's secrets.** When the password is right, the session keeps a stamp of the
  user's password, two-step key and remember token (`User::loginStamp()`). `TwoFactorChallenge` sends the code screen
  back to the login page when the stamp no longer matches, so `scout:user:reset` and `scout:user:remove` end it.
- **Never write a password, code, key or recovery code** to logs, the audit log, flash messages or exceptions.
  `NoSecretsTest` runs every login flow and checks logs, audit entries and the session. Mark new parameters that carry
  secrets `#[\SensitiveParameter]`. On the server, set `zend.exception_ignore_args = On` as the devbox image does.
- `assertSessionHasErrors()` uses up the flashed errors in this Laravel version: check the page instead when a test
  needs them on the next request.
- Tailwind scans only `resources/views` and `app/` (not compiled views in `storage/`), so the CSS doesn't depend on
  whatever error pages happen to be compiled.

## Next: step 3, Meta collector

Collect ad accounts, campaigns, ad sets, ads and insights from the Meta Marketing API every 15 minutes (scheduler),
plus a history backfill. Follow the Meta rules in `CLAUDE.md` (IDs not names, paise vs rupees, follow paging, never log
URLs or tokens). The Campaigns page can start showing what was collected.
