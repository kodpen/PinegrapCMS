---
name: bug-hunt-areas-visits-no-page
description: Bug hunt of visits that showed no page (2026-12-10): the empty landing name of #14789 and the Visits tile's "N of them saw no page" of #14805; no fault found, what was read and what is left
---

## Which area was it?
- "Visits that showed no page": a visit whose `landing_page_name` stayed `''` (no longer a home page entrance, PR #14789) and the quiet line "N of them saw no page" under the Visits figure (PR #14805), on the Visitors screen's Traffic, Content and Pages and Google sections, the landing page alerts, the dashboard's Visitor summaries card, over periods and empty data.

## What was fixed?
- Nothing: no fault a user meets was found in the area.

## What was read and found clean?
- `pg_visitor_no_page_visits()`, `pg_visitor_no_page_sql()`, `pg_visitor_no_page_line()`: the same split as `pg_visitor_totals()`, a summary day without the `landing_page_name` dimension read from the rows, the summary's rest row (value `''`, `is_rest = 1`) kept out, bad input and a missing summary counting 0.
- The dashboard card: `$visits` from `visitor_stats_hourly`, raised for every inserted visitor row (`pg_record_visitor_session()`), so the hourly figure and the no-page count cover the same rows; the window from the period's first day to now matches the hours the figure sums. `visitor_figures.php` is loaded by `functions.php`. `pgDash.tiles()` writes `detail` as text, never HTML.
- The Traffic tile: the count over `from_ts` to `to_ts - 1`, the line escaped by `pg_visitors_tile()`.
- `pg_visitor_page_key('')` and `pg_visitor_pages_join()`: a Google address is never empty (`pg_gsc_page_label()` gives at least `/`), so the root still joins the home page.
- `pg_visitors_alerts_fold()`: Google rows carry full addresses, never `''`, so skipping an empty value drops no Google page.
- `pg_visitors_content_fold_landing()`, `pg_visitors_content_home_names()`, the content backfill's `landing_page_name <> ''`; `pg_home_page_group_expression()` has no caller left.
- `update_visitor_page_data()` names the row from the page drawn (the record's own address via `pg_visitor_record_landing_name()`, never `''`), and the page cache beacon (`page_view.php`) names it the same way.
- The engagement card's last visits draw no page name for `''`; its "on the site now" pages leave `''` out.

## What is left?
- A summary day keeps the top 100 values of a dimension: when `''` fell outside them the day counts 0 such visits (stated in `visitors/visit-without-page.md`, not changed).
- The breakdown's `''` row takes one of the depth slots of the Content and Pages lists, so they read one page fewer than their depth; the lists show far fewer rows than they read, not changed.
- The landing page alert names the home page by its own page name, not "Home page", since live tracking records that name: a wording matter, not changed.
