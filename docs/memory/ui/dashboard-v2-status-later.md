---
name: dashboard-v2-status-later
description: The new dashboard's System Status card comes after the page when its ten-minute cache is stale: the frame and skeleton, api.php dashboard_status, what the answer keeps, Try again (PF5, #17254)
module: system_status
---

## When is the System Status card drawn with the page?
- Only when `pg_system_status_cache_read()` (`includes/fn/system_status.php`) answers: `data/temp/system_status_cache.json` fresh by `pg_system_status_cache_fresh()` and the server rules signature unchanged. `page.php` passes that array to `pg_dashboard_v2_status()`, which then runs no check.
- Otherwise `pg_dashboard_v2_status_later()` (`includes/dashboard/v2/page_status.php`) draws the card's frame: same id `pg_dash_status`, head and title, `data-off`/`hidden` of the top section, `aria-busy`, `data-pg-later`, and a `.pg-dash-skeleton`.

## Why?
- `get_system_status_checks()` builds every ten minutes inside the request that asks. The build hashes the software's files (hourly), fetches the GitHub tree (every 12 h, 3+10 s limits), walks the folders for write permissions (budget up to 10 s) and probed the CA store (5 s). `welcome.php` was slow on five of six sites (127 of 215 hits, average 2.2 s, longest 19.7 s).
- Sandbox, 100,000 orders: first paint on a stale cache 0.45 s → 0.17 s (median of 7); warm 0.19 → 0.17 s.

## How does the card arrive?
- An inline script posts `{action: "dashboard_status"}` to `api.php`. `pg_panel_dashboard_status()` (`includes/panel/dashboard.php`, exempt, no token, read) checks the session, closes it before the checks and answers `html` = `pg_dashboard_v2_status($user)` (empty for role 3 and up).
- The answer replaces the frame with jQuery (`$.parseHTML(…, true)`, so the gauge's flow script and the Release Notes dialog come with it) and keeps the frame's `data-off`/`hidden` at that moment.
- A failed request turns the skeleton into "This card could not be loaded." with a quiet `pg-button` "Try again".

## What is not covered?
- The edit mode's Show/Hide toggle in the card head is drawn by `pg_dash_edit.js` `drawStatus()`; if the answer lands while editing, the new head has no toggle until the next draw.
- The old dashboard never drew the status on the server: its widget 2 comes from `get_widget_data`.
