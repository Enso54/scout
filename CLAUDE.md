# Scout: notes for Claude Code

In-house watchdog for Dr Vanchilingam Hospital's paid ads (Meta first, Google beside it). Every 15 minutes it collects ad
data from the Meta Marketing API and the Google Ads API, posts alerts to a Zoho Cliq channel when ads stop running or are about to, and shows
alert history plus a few owner analytics views. One admin user. Phase 2: Facebook/Instagram comment moderation.
Read `docs/handoff.md` first (status, how to run it, what's next); the plan is in `docs/requirements.md`.

## Ground rules

- **Suvadi is read-only.** `/home/timothy/suvadi` is a separate app. Use it only as a reference for patterns, Docker
  setup, CI and styling. Never change anything there. Never copy its `.env`, data or secrets. Copy files into Scout;
  never link or import from Suvadi's folder.
- **Never open, read or print any `.env` file**, or anything under `/home/timothy/.scout/`. Use `.env.example` for
  variable names.
- **No secrets** in code, commits, logs, test fixtures or output. (`phpunit.xml` blanks every `META_*` and `GOOGLE_ADS_*` value, so tests
  never see real credentials.)
- **No pull requests.** Push the branch and stop.

## Stack

Laravel 13 on PHP 8.3, Livewire 4 (class-based components: `app/Livewire` + `resources/views/livewire`), Tailwind CSS 4
via Vite, MariaDB 10.11. Login with Fortify + TOTP two-step login, copied from Suvadi.

- **No Redis and no queue worker.** Slow work runs after the response (`defer()`) or from the scheduler. Sessions, cache
  and queue use the `database` driver; don't dispatch queued jobs, nothing would run them. Keep `SESSION_DOMAIN` empty.
- **Time:** the server clock stays on UTC; the app works in India time (`APP_TIMEZONE=Asia/Kolkata`, as Suvadi does).
  Server cron times are UTC; times stored and shown by the app are India time.
- **Small footprint:** production is a guest on a shared 2 GB server (on-demand PHP pool, scheduler, no worker).
- **Styling:** dark theme only, copied from Suvadi's design system (`docs/design.md`). Use the tokens in
  `resources/css/app.css` (`bg-card`, `text-muted-foreground`, `border-border`, `btn-primary`...), never raw colours.
  Every screen works at 360 px wide. Fonts (Geist, Geist Mono, Noto Sans Tamil) are bundled from npm (`@fontsource`),
  never loaded from a CDN. Run `npm run build` after changing classes in views.
- Settings of our own live in `config/scout.php` (read from `.env`).

## Login and security rules

- **Every page and Livewire action checks the `use-scout` Gate**: in the route (`can:use-scout`), in `render()` and in
  each action (`$this->authorize('use-scout')`). `GateTest` fails if a logged-in route lacks it.
- **First-login steps** (`App\Support\FirstLogin`) block every page and action until done; don't add exceptions.
- **Audit log** (`App\Models\AuditLog::record()`) is write-once; the model and its query builder throw on update or
  delete. Keep it that way. Record security events there.
- **Never write a password, login code, TOTP secret or recovery code** to logs, audit entries, session flash or
  exceptions. Reset Livewire password fields after use; mark secret parameters `#[\SensitiveParameter]`.
  `NoSecretsTest` checks this.
- Users are managed only with `scout:user:create|reset|remove`; there is no registration or email reset.
- Only the Fortify routes in `routes/fortify.php` exist. Don't turn Fortify's own routes back on.

## Meta rules

- Key everything on Meta IDs, never names (names repeat).
- Ad-account money fields (`balance`, `amount_spent`, `spend_cap`) are strings in **paise**; Insights `spend` is in
  **rupees**.
- Every list call must follow paging.
- **Read-only**: call Meta only through `App\Meta\MetaClient`, which can only GET, sends the token in a header, follows
  paging by cursor, watches the rate limit and redacts errors. Pages never call Meta; they read Scout's tables.
- Campaign status comes only from `Campaign::currentStatus()`; Meta's campaign `effective_status` is not a delivery signal.
- Meta's `paging.next` URL contains the access token, so never log, store or display request or paging URLs, and redact
  `access_token` in any HTTP logging.

## Google rules

- **Read-only**: call Google Ads only through `App\Google\GoogleClient` (GAQL queries, `App\Google\Query`). No developer token.
- Every request counts against a daily limit shared by all copies of Scout: combine fields, don't add queries lightly.
- `cost_micros` is millionths of a rupee. Performance Max has no ads: its figures are at campaign level (`level`).
- Never log, store or show the access token, refresh token or client secret (the cached access token is encrypted).

## Devbox

Everything runs in Docker, compose project `scout` (containers, network and volume are `scout-*`, never Suvadi's).

| Service | Host port | Notes |
| --- | --- | --- |
| app | 8100 | `php artisan serve` (Suvadi uses 8000) |
| vite | 5174 | profile `frontend`, live CSS (Suvadi uses 5173) |
| scheduler | none | `php artisan schedule:work` |
| db | **none** | MariaDB 10.11, reachable only from the other containers |

```bash
docker compose up -d                                          # start (app, scheduler, db)
docker compose down                                           # stop
docker compose exec app php artisan test                      # tests (SQLite in memory)
docker compose exec app php artisan scout:meta:collect        # one collector run (the scheduler does it 4 times an hour)
docker compose exec app php artisan scout:google:collect      # the same for Google
docker compose exec app php artisan scout:user:create you@example.com "Name"   # a user (temporary password, shown once)
docker compose run --rm vite sh -c "npm install && npm run build"   # rebuild CSS
docker compose --profile frontend up vite                     # live CSS while editing views
```

## Git workflow

One branch per task. Commit in small, clear steps, run the tests, push the branch, and stop: no pull requests.
Update `docs/requirements.md` and `docs/handoff.md` in the same branch as the code. Don't edit `vendor/` or commit `.env`.
