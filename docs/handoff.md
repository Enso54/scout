# Scout: handoff

## Status

Step 1 of 6 (skeleton) is built. There are no features yet: no login, no Meta code, no alerts.

What exists:

- Laravel 13 (PHP 8.3) with Livewire 4 (class-based components) and Tailwind CSS 4 via Vite.
- One placeholder page at `/` (`App\Livewire\Home`) and Laravel's health route `/up`.
- Suvadi's design system, copied: colour tokens, fonts (Geist, Geist Mono, Noto Sans Tamil, bundled from npm) and base
  styles in `resources/css/app.css`; the rules in `docs/design.md`.
- India time in the app (`APP_TIMEZONE=Asia/Kolkata`); the server clock stays on UTC.
- Sessions, cache and queue on the database. No Redis, no queue worker.
- `config/scout.php` reads the `META_*` settings from `.env`. Nothing uses them yet.
- Docker devbox (`docker-compose.yml`, project name `scout`): app on port 8100, Vite on 5174, scheduler, and MariaDB
  10.11 with no host port.
- CI (`.github/workflows/ci.yml`): install, build assets, `composer audit`, `npm audit`, Pint, tests on SQLite and on
  MariaDB. Actions are pinned to commit SHAs. Dependabot (`.github/dependabot.yml`) proposes composer, npm and action
  updates weekly.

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

Open http://localhost:8100. Health check: http://localhost:8100/up.

Every day after that:

```bash
docker compose up -d       # start
docker compose down        # stop (the database volume scout_db is kept)
docker compose ps          # db shows 3306/tcp with no host port
```

Live CSS while editing views: `docker compose --profile frontend up vite` (port 5174).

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
- The app container runs as your host user (UID 1000), so `vendor/` and `storage/` stay owned by you, not root.
- The skeleton's generated `CLAUDE.md`/`AGENTS.md` (Laravel Boost notes) were left out in favour of our own `CLAUDE.md`.

## Next: step 2, login

Fortify with TOTP two-factor and Suvadi's first-login steps (read Suvadi's `app/Livewire/Setup`, `FirstLoginTest` and
`RequireFirstLoginSetup` for the pattern). One admin user, created by an artisan command.
