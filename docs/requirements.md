# Scout: requirements

## Purpose

An in-house watchdog for the hospital's paid ads. It notices when ads stop running, or are about to, and tells the
team in Zoho Cliq. It also gives the owner a simple view of which ads work and which waste money. One admin user
(Timothy).

## Phase 1

- **Meta alerts to Cliq.** Every 15 minutes, collect ad data from the Meta Marketing API and post alerts to a Zoho Cliq
  channel when ads stop running or are about to. Google Ads is collected the same way (step 4).
- **Dashboard.** Spend and the spending limit, campaigns with their real status, alert history.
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
3. **Meta collector, history backfill and the basic dashboard**: Overview, Campaigns, and best and worst ads. *(done)*
4. **Google Ads**: collector, history from 1 Jan 2025, and Google beside Meta on every page. *(done)*
5. **Rules engine** + settings screen + Cliq alerts (uses the delivery snapshots, change history and always-on marks
   collected since step 3).
6. **Daily summary** + self-health checks.
7. **More analytics**: waste signals.

## What the figures mean

- **Status** is worked out by Scout, not taken from Meta (old campaigns still say ACTIVE there). *Live*: campaign, ad set
  and ad are all active and the ad set is within its start and end times. *Ending within 48h*: live, and nothing in it
  runs longer. *Scheduled*: active, starting later. *Ended*: every ad set (the active ones, if any) is past its end, or
  the campaign was archived or deleted. *Paused*: the rest, including ads Meta refused.
- **Google status** comes from Google's own statuses, dates and approvals. *Live*: enabled and serving, with an enabled ad group
  and an enabled, approved ad (Performance Max: an enabled asset group). *Live, limited by budget*: live, but Google says the
  budget holds it back. *Not serving*: switched on, but nothing can show (ads refused, for example).
- **Spending limit**: `amount_spent` is spend since the limit was set or reset. The run-out date uses the average of the
  last 30 full days.
- **Last 7 / 30 days** are full days up to yesterday, as in Ads Manager. **Clicks** are all clicks.
- **Best and worst ads**: ads that spent ₹500 or more (`analytics_min_spend`), ranked per objective. Awareness: cost per
  1,000 reach, with each day's reach added up. Engagement: cost per post engagement. Traffic: cost per link click. Leads:
  cost per lead, where a lead is a form or website lead, a phone call or a chat started, because most of the hospital's
  leads campaigns ask for calls or WhatsApp chats. An ad with no results ranks worst.
- **Best and worst Google ads**: grouped by campaign type. Each group is judged on its own: by cost per conversion if that group
  recorded conversions in the chosen period, otherwise Search by cost per click (then CTR), Video by cost per view, Demand Gen
  and Display by cost per 1,000 impressions, and any other type by cost per click. The page shows which. Performance Max has no
  ads, so its campaigns are compared.
- **Google conversions** are whatever the account's goals count. In 2026 nearly all of Performance Max's were map
  "Directions" clicks, so its cost per conversion can't be compared with Search's, which are mostly leads and calls.
- **Always-on** campaigns are marked on their page (kept in Scout, audit-logged), by campaign ID.
