# Design

> Copied from Suvadi's design doc (`docs/design.md` in Suvadi) on 14 Dec 2026, trimmed to the design system: Scout keeps
> the same look. Suvadi's lead screens are left out. Where Scout differs, see "Scout differences" at the end.
> The tokens live in `resources/css/app.css`.

A neutral, low-colour dark design. Admins use desktops, but every screen also works on a phone.

## Principles

- **Phone friendly**: every screen works at 360 px wide; nothing important hides behind hover.
- **Dense and fast on desktop**: tables, side-by-side panels.
- **Neutral and calm**: greys carry the layout; one indigo accent marks the main action; status colours appear only on
  badges and charts.
- **Dark only.** All colours are named tokens, so light mode can be added later without redesigning screens.
- **Borders, not shadows**: flat cards with thin borders; shadows only on pop-ups and sheets.

**Built with** Tailwind CSS (tokens set once in `resources/css/app.css`), Livewire and Alpine.js. Tailwind compiles to
one small CSS file at build time, so the server just serves one file.

## Colours

Every colour is a named token; screens use the token, never a raw colour.

| Token | Used for | Value |
| --- | --- | --- |
| `background` | Page | #0a0a0a |
| `card` | Cards, sheets, pop-ups | #171717 |
| `foreground` | Main text | #fafafa |
| `muted` | Subtle fills, hover, tabs | #262626 |
| `muted-foreground` | Labels, times, helper text | #a1a1a1 |
| `border` / `input` | Card edges, dividers / fields | white at 12% / 16% |
| `ring` | Keyboard focus outline | #737373 |
| `primary` (indigo) | Main button, active menu item, links | #6875f6 |
| `destructive` | Delete, errors | #ff6467 |
| `info`, `success`, `warning`, `teal` | Status badges | #33b3f0, #34c46a, #f2a618, #2bb3a6 |

**Badges** are outlined, with a faint tint of the colour and the status written, so colour is never the only signal.

**Charts** use five series colours, in this order: `chart-1` #f54900, `chart-2` #009689, `chart-3` #3a7d96,
`chart-4` #ffb900, `chart-5` #fe9a00.

All text meets WCAG AA contrast (4.5:1 body text, 3:1 large text).

## Typography

**Fonts**: Geist for text, Geist Mono for IDs and codes, Noto Sans Tamil as the fallback (Geist has no Tamil letters).
Fonts are bundled with the app from npm (`@fontsource`), never loaded from Google or a CDN.

| Role | Phone | Desktop | Weight |
| --- | --- | --- | --- |
| Page title | 20 px / 28 | 24 px / 32 | 600 |
| Section title | 16 px / 24 | 18 px / 28 | 600 |
| Body | 14 px / 20 | 14 px / 20 | 400 |
| Label | 14 px / 20 | 14 px / 20 | 500 |
| Caption | 12 px / 16 | 12 px / 16 | 400 (table headers uppercase, wider spacing) |
| KPI number | 24 px | 30 px | 700 |
| Form input | 16 px | 14 px | 400 |

Phone inputs use 16 px so iPhones don't zoom in when a field is tapped.

**Numbers and dates**

- Digits are equal width (`tnum`) in tables and summary cards, so columns line up.
- Counts and money use Indian grouping: 1,23,456 and ₹1,23,456.
- Dates read "2 Nov 2026, 4:30 pm" in India time; within the last day, relative ("35 min ago"), with the full time on
  hover.
- Meta IDs show in Geist Mono.

## Spacing, shape and motion

- **Spacing** on a 4 px grid: 4 px icon to label, 8 px between grouped controls, 16 px inside cards on phones, 24 px on
  desktop and between cards, 32 px between page sections.
- **Corners**: 10 px on cards and sheets (`rounded-lg`), 8 px on buttons and fields (`rounded-md`), 6 px on badges
  (`rounded-sm`).
- **Motion**: 150 ms for hover and menus, 200 ms for sheets and dialogs, 300 ms for charts. Reduced motion turns movement
  off.

## Components (utilities in `app.css`)

`card`, `field`, `label`, `btn-primary` (one per screen), `btn-outline`, `btn-ghost`, `btn-danger`, `badge`, `tnum`,
`th`, `td`.

**Every list, table and chart has four states**: loading (grey placeholder shapes, no spinners), empty (short message
and one action), error (red notice in that panel with Retry), refreshing (the panel dims slightly).

## Accessibility and touch

- Tap targets at least 44 px on phones and 36 px on desktop (`btn` does this).
- Icon-only buttons have a text label for screen readers.
- Clear focus outline for keyboard users; dialogs close with Esc and return focus.
- Form errors appear under the field when leaving it, not on every keystroke.
- Status always shows as text as well as colour.

## Scout differences

Where Scout's design differs from Suvadi's:

- **One admin user**, so no role-based menus. Every page still checks the `use-scout` Gate.
- **Desktop first**, but every screen works at 360 px wide.
- **Menu**: Overview (home), Campaigns, Analytics, Alerts, Settings, Audit log.
  - Desktop (1024 px and up): Suvadi's sidebar, 260 px, collapsible to 64 px icons (button at its top). The choice is
    remembered in a cookie, so the page never jumps.
  - Phone and tablet (under 1024 px): bottom tab bar with Overview, Campaigns, Analytics, More; Alerts, Settings and Audit log are
    under More. (Suvadi as built also switches at 1024 px rather than collapsing the sidebar on tablets.)
- **Top bar**: page title, and the account menu on every size: Change password, Recovery codes, Log out.
- **Login**: as Suvadi's, a centred card with email and password, then the code step. No staff/WhatsApp tab.
- **Empty pages** (until their step is built) show "Nothing here yet" with what will appear there.
- **Alert severity badges**: outlined, with a faint tint and the name written.

| Severity | Colour (outline, tint) | Text colour | Token |
| --- | --- | --- | --- |
| Urgent | #e7000b | #ff6467 (lighter: #e7000b is 3.8:1 on cards) | `severity-urgent`, `severity-urgent-text` |
| Warning | #f2a618 | same | `severity-warning` |
| Info | #0099e0 | same | `severity-info` |
| Resolved | #1eab53 | same | `severity-resolved` |
| Snoozed | #737373 | #a1a1a1 (lighter: #737373 is 3.8:1 on cards) | `severity-snoozed`, `severity-snoozed-text` |

Use `<x-severity-badge severity="urgent" />`.

- **Pages with figures** extend `App\Livewire\DataPage`, which gives them the four states, and show `<x-freshness />`
  ("Meta: updated 5m ago", one line per platform; amber after 45 minutes; the last run's error in red).
- **Campaign status badges** (`<x-campaign-status>`): Live green, Limited by budget and Ending within 48h amber, Not serving red, Scheduled blue, Paused and Ended
  grey. Always-on is teal.
- **Wide tables** become one block per row under 1024 px (Campaigns); day-by-day tables scroll sideways inside their card.
- **Charts**: `window.scoutChart` (Chart.js, loaded only when a page draws a chart). A platform keeps its colour: Meta
  `chart-1`, Google `chart-2`. Platforms are stacked, so the whole column is the total. Every chart has the same figures as a table under it.
