---
name: dashboard-v2-notfound-card
description: New dashboard Not found (404) card (DG6): the 404 log's gate, visitors' addresses of the last 7 days, five with their running total in "times", Redirect, the foot to the log
module: not_found_log
---

## Where is it?
- Card id `notfound`, title "Not found (404)", `bi-sign-dead-end` (the 404 log's icon), category Visitors after Site search, width S, no period. Gallery line "Addresses people ask for that are not there, each with Redirect", sketch `rows`, NEW. In no preset. Plan step DG6 of `dashboard-card-gallery`.
- `includes/dashboard/v2/cards/notfound.php` (`pg_dashboard_v2_card_notfound()`, pure `pg_dashboard_v2_notfound_rows()`), renderer `pgDash.renderers.notfound` in `assets/js/pg_dash_cards_visitors.js`, styles `.pg-dash-found-*` in `pg_dash.src.css`.

## Who is offered it?
- Gate `notfound`, `pg_dashboard_v2_notfound_gate()`: the 404 log's own gate, managers and up (role < 3, `view_not_found_log.php`), while `pg_not_found_log_ready()`. The Visitors right of a role 3 does not open it: the log is not theirs.

## What does it read and show?
- The figure: `COUNT(*)` of `not_found_log` over `pg_not_found_log_where()` with `last_seen` within 7 days (never past the 90-day retention) and `who` = `visitors`: the log's own summary read, narrowed. "addresses asked for in the last 7 days".
- Rows: `pg_not_found_log_page_sql('hits', $since, null, 5, $now, 'visitors')`, most asked first, five (`PG_DASHBOARD_V2_NOTFOUND_ROWS`). The audience is the log's "Visitors" filter, `pg_not_found_log_who_sql()`, which the screen's `pg_not_found_log_where()` and the page read share.
- A row: "/name" in monospace, then `hit_count` as "118 times", "1 time" for one request (`{var:1} time{suffix:1}`, #17115; it read "1 times" before), with ", 40 from search engines" when `crawler_hits` > 0. `hit_count` is a running total since the address was first asked for: a row never says "this week".
- At the row's end: Redirect while nothing answers the address (`pg_not_found_log_answers()`), linking `pg_not_found_log_redirect_url($path, <log with who=visitors>)`, so the short link screen opens filled in and its save lands on the log; else what answers now (Short link, Wildcard, Broken short link, A page / A file answers now), or "In the Recycle Bin" when a binned short link holds the name; a reserved name shows nothing.
- No address: "No visitor asked for a missing address in the last 7 days."
- Foot: "Visitors only" and "404 Log" to `view_not_found_log.php?who=visitors`.

## Tests?
- `tests/dashboard_v2_found_cards_test.php`, `tests/dashboard_v2_site_cards_hunt_test.php` (the singular); the filter in `tests/not_found_log_test.php`.

Related: docs/memory/ui/dashboard-v2-sitesearch-card.md, docs/memory/api/api-seo-not-found.md
