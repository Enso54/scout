# Scout: handoff

## Status

Steps 1 (skeleton), 2 (login and the app shell), 3 (Meta collector, history backfill, basic dashboard) and 4 (Google Ads
in the same tables and pages) are built. No alerts (step 5) yet.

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
  (260 px, collapsible to 64 px, remembered), bottom tab bar with More on phones. Alerts and Settings are placeholders
  ("Nothing here yet"). Alert severity tokens and `<x-severity-badge>` are ready.
- **Meta collector** (`app/Meta`, read-only): `scout:meta:collect` at 7, 22, 37 and 52 past each hour. See below.
- **Google collector** (`app/Google`, read-only): `scout:google:collect` at 9, 24, 39 and 54 past each hour. See below.
- **History backfill**: `scout:meta:backfill` and `scout:google:backfill`, by hand, once each.
- **Dashboard**: Overview (home), Campaigns with a page per campaign, Analytics (best and worst ads), with Meta and Google
  side by side. They read Scout's own tables only, never Meta or Google.
- Docker devbox (project `scout`): app on 8100, Vite on 5174, scheduler, MariaDB with no host port.
- CI: install, build, audits, Pint, tests on SQLite and MariaDB.

## Start and stop (devbox)

First time:

```bash
cp .env.example .env
```

In `.env`, set `DB_PASSWORD=devpass` (the devbox database password from `docker-compose.yml`). For the collector, also
fill in the `META_*` and `GOOGLE_ADS_*` values (`META_GRAPH_VERSION`, `GOOGLE_ADS_API_VERSION` and
`GOOGLE_ADS_LOGIN_CUSTOMER_ID` can stay blank). Then:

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

## Meta collector

```bash
docker compose exec app php artisan scout:meta:collect     # one run now (the scheduler does this 4 times an hour)
docker compose exec app php artisan scout:meta:backfill    # the history; run it again if it stops, it carries on
```

Each `collect` run is about 15 API calls and saves:

| Table | What |
| --- | --- |
| `collector_runs` | one row per run: status (running, success, stopped = rate limit, failed), API calls, redacted error |
| `ad_accounts`, `ad_account_history` | the account now, and a row per run. Money in paise (`_paise`) |
| `campaigns`, `ad_sets`, `ads` | latest state by Meta ID, with `first_seen_at` / `last_seen_at`, issues and review feedback |
| `ad_changes` | a row whenever a status or an end time changes |
| `ad_insights_daily` | one row per ad and day; spend in rupees. Today every run; the last 3 days once an hour |
| `delivery_snapshots` | today's impressions so far, per campaign live or shown today (0 is kept: it is the signal) |

`campaign_settings` (always-on) is our own, apart from what the collector overwrites. `backfill_chunks` holds the months
the backfill has done.

- **`App\Models\Campaign::currentStatus()`** is the one place that decides Live, Ending, Scheduled, Paused or Ended. The
  rules engine should use it too. Load `adSets.ads` first.
- **Missed runs** need nothing: a run after a gap refreshes every day missed (up to 28; beyond that, run the backfill).
- **Deleted things**: Meta refuses to list them, so whatever is missing from a complete list is marked `DELETED`. Ads
  known only from old figures have the status `UNKNOWN` until the next run. Neither is ever live.
- **Rate limits**: above 75% used it waits between calls, above 95% the run stops and says why in `collector_runs`.
- **Quality rankings**: Meta gives them for about six weeks only, and asking for older ones makes calls three times
  slower, so they are requested only for the last 60 days.
- **Timezone**: Meta says `Asia/Calcutta`; `App\Support\Timezone` turns it into `Asia/Kolkata`, because PHP on Ubuntu may
  not know the old name (the devbox image does, so only CI and the server would fail).
- **Locks** are files (`storage/framework/scout-<platform>-*.lock`), which the system frees when a run is killed.
- **Errors**: `MetaException` redacts its message and never carries the original exception, whose text has the URL. Don't
  log or rethrow anything from the HTTP client directly.

## Google collector

```bash
docker compose exec app php artisan scout:google:collect     # one run now (the scheduler does this 4 times an hour)
docker compose exec app php artisan scout:google:backfill    # 1 Jan 2025 to yesterday; run it again if it stops
```

It fills the same tables as Meta, with `platform` = `google`. What differs:

| Table | Google |
| --- | --- |
| `campaigns` | `channel_type` (Search, Performance Max...), `serving_status`, `status_reasons`; the primary status is in `effective_status` |
| `ad_sets` | ad groups, and Performance Max asset groups (`type` = `ASSET_GROUP`) |
| `ads` | `type`, `approval_status`, `review_status`; an ad without a name gets its first headline |
| `ad_insights_daily` | per ad (`level` = `ad`); Performance Max per campaign (`level` = `campaign`, `ad_id` = `campaign-<id>`) |
| `asset_group_insights_daily` | an asset group's share of its campaign: detail only, never added to totals |
| `conversion_actions` | name, status, category, primary or secondary, last conversion; once a day |
| `api_usage` | requests sent per day and hour |

- **Access**: OAuth client + refresh token, no developer token (Google ended those on 9 Sep 2026). The access token is kept
  in the cache, encrypted, until 5 minutes before it expires. `GoogleClient` can only run GAQL queries (`App\Google\Query`).
- **Requests**: 3 in an ordinary run (2 without Performance Max), 3 more once an hour (the last 3 days), 2 more once a day
  (all ad groups, conversion actions): about 460 a day. The backfill needs 3 a month of history.
- **Limit**: Google allows 2,880 a day (Explorer access), sliding over 24 hours and shared by the devbox and the server.
  Each copy counts only its own requests and stops at `scout.google.daily_cap` (2,000). Two copies at full cap would pass
  Google's limit, but normal use is far below. The cap or `RESOURCE_EXHAUSTED` ends the run as `stopped`, with the reason.
- **Status** (`App\Google\Status`, through `Campaign::currentStatus()`): adds *Live, limited by budget* and *Not serving*. Use
  `CampaignStatus::isRunning()` for "showing ads now".
- **Zero rows**: a query with the day in WHERE but not in SELECT lists every campaign or ad, with zeros; that is how one query
  gives both the list and today's figures.
- **New Google values** arrive as `UNKNOWN` until the API version is raised. Unknown reasons are dropped.

### Troubleshooting

- **"Could not reach Google Ads"** on the devbox: AdGuard was blocking `googleads.googleapis.com`; it has been allowlisted.
  Check that the allowlist entry is still there.
- **`invalid_grant`**: the refresh token was revoked or has expired; make a new one and put it in `.env`.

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

## Next: step 5

The rules engine, the Settings screen and Cliq alerts, for both platforms. Use `Campaign::currentStatus()`,
`delivery_snapshots`, `ad_changes` and the always-on marks.
