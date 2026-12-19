---
name: dashboard-engagement-card-hunt
description: Bug hunt of the new dashboard's Online Engagement card (2026-12-19): the home page split over its aliases, the newest second left off the bars, the figure and bar labels; what read clean
---

## Which area was it?
- `includes/dashboard/v2/cards/engagement.php` (the card, its Users part), its renderer in `assets/js/pg_dash_cards_visitors.js`, the part refresh in `pg_dash.js`, widget 4's window and role rule. Read against `dashboard-v2-engagement-card.md` and `dashboard-v2-engagement-users.md`.

## What was fixed?
- "Pages they came in on" grouped the raw `landing_page_name`, so the home page came as two or three rows ("/", "index.php", its own name), each with part of its visits, and could fall out of the five.
- Now `pg_dashboard_v2_entry_pages()` reads 25 groups (`PG_DASHBOARD_V2_ENTRY_PAGES_READ`) and folds the root's aliases and every home page into one row under the first home page's name (`pg_dashboard_v2_landing_label()`, the aliases of `pg_home_page_group_expression()`); "Last visits" names its pages the same way.
- A visit started in the very second of the read was counted by the query but fell on minute 30, past the last bar, so it was neither drawn nor in "N visits in the last 30 minutes". The window is now the 1,800 seconds ending on `$now` (`$from = $now - 1800 + 1`) and starts after `$now` are not read.
- The round figure was the raw count ("1234" beside "1.234 people on the site now"); it is `pg_format_number()`. The newest bar's tip read "1 minutes ago"; it is `{var:1} minute{suffix:1} ago` with the number formatted.
- Tests: `tests/dashboard_engagement_card_hunt_test.php`.

## What read clean?
- The headline, the pages and widget 4 use the same 20-minute `stop_timestamp` window and the same rows; the bars count starts of 30 minutes by design. Bars are Unix seconds against `time()`, so no time zone enters them.
- Names are drawn with `pgDash.el()` text, never HTML; a deleted page keeps its recorded name; a failed query gives an empty list (`db_items()` returns an array).
- Last visits: plain-text relative time and the site-time clock; empty site sends `empty` only with the Users part off.
- Users part: `user_role >=` the reader's role (Designer 1 sees Managers, never the reverse), the reader left out, read once a minute and drawn from the kept answer between reads, Start Chat only with `chat` above zero and `window.pgChatOpenWith` present (`backend.src.js`), names as text. Nothing writes, so no CSRF token is needed.

## What was left?
- Times are PHP's `time()` against rows written with MySQL's `UNIX_TIMESTAMP()`; a database on another host with a skewed clock shifts the windows. Not seen on a site; left.

Related: docs/memory/ui/dashboard-v2-engagement-card.md, docs/memory/workflow/bug-hunt.md
