---
name: visitors-pages-window
description: The days the Visitors "Pages and Google" table counts: the Google window, its clip to the first downloaded day, the heading over the Google columns and the note
module: visitor_pages
---

## Which days does the table count?
- Linked with figures: the Google window (the period's length ending on `pg_gsc_latest_day()` when that is earlier, starting no earlier than `pg_gsc_oldest_day()`; `pg_visitor_pages_window_of()` is the pure part, its `clipped` is true when the start was moved to that day), and the visits and views read for the same days, so clicks and visits are comparable. Not clipped: the note under the table names the dates.
- Clipped: a heading row over the four Google columns names the window, "Google · 3 Mar – 18 Dec 2026" (`pg_visitor_pages_google_heading()`, `pg_list_period_heading()` short, the site's date order, the panel language; `pg_visitors_table()` option `groups`). The note then only says "Visits, views, forms and orders count the same days." The period picker keeps the period asked ("Last 90 days"). Ending on the latest published day is Google's lag, not a clip: no heading row (#16898).
- Architect (2026-12-19, agent channel note 39): the heading must say which days the numbers under it count; the period picker names the period asked, so the dates belong over the columns, read from the window that clips them. The table has no CSV or export; one added later carries the same heading.
- Not linked, or no Google figures yet: the overview period, the Google columns left out, a note with a link to `search_console.php`.
- Linked, but the period ends before `pg_gsc_oldest_day()`: window `google => false`; drawn as not linked, note "Google has no figures for …", no setup link (#16807).
