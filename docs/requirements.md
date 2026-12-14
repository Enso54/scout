# Scout: requirements

## Purpose

An in-house watchdog for the hospital's paid ads. It notices when ads stop running, or are about to, and tells the
team in Zoho Cliq. It also gives the owner a simple view of which ads work and which waste money. One admin user
(Timothy).

## Phase 1

- **Meta alerts to Cliq.** Every 15 minutes, collect ad data from the Meta Marketing API and post alerts to a Zoho Cliq
  channel when ads stop running or are about to. Google Ads comes later, after Meta works.
- **Dashboard.** Alert history.
- **Owner analytics.** Best and worst ads, and waste signals.
- **Login and security.** One admin user (more kinds later, behind the `use-scout` Gate). Email + password + TOTP
  two-step login, first-login steps, no email (users are created and reset with artisan commands), a write-once audit
  log, rate limits and security headers as in Suvadi.

## Phase 2

- Facebook and Instagram comment moderation.

## Hosting

A guest on a shared 2 GB server later, alongside other apps, so keep it small: an on-demand PHP-FPM pool, the cron
scheduler, and no queue worker (slow work runs after the response with `defer()` or from the scheduler). No Redis.

## Build order

1. **Skeleton**: Laravel, Livewire, Tailwind, Docker devbox, CI, docs. *(done)*
2. **Login**: Fortify + TOTP two-factor, with Suvadi's first-login steps; users managed with `scout:user:*` commands;
   audit log; app shell with placeholder pages. *(done)*
3. **Meta collector** + history backfill.
4. **Rules engine** + settings screen + Cliq alerts.
5. **Daily summary** + self-health checks.
6. **Dashboard** + analytics.
