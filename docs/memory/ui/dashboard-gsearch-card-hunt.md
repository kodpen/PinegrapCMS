---
name: dashboard-gsearch-card-hunt
description: Bug hunt of the dashboard's Google Search card (gsearch) and widget 31 (2026-12-19): the four faults fixed, what read clean
---

## Which area and files?
- `includes/dashboard/v2/cards/gsearch.php`, `includes/dashboard/widgets/widget_31.php`, the read helpers of `includes/fn/search_console.php`, the period pill in `assets/js/pg_dash.js` / `pg_dash_edit.js`. PR #16670 `[iş] Bug hunt — dashboard Google Search card`.

## What was fixed?
- The period pill said "Today" over the last day with figures (two or three days back) and "Last 30 Days" over 28 days. A card may carry its own names: `pg_dashboard_v2_card_periods($id)` (`v2/cards.php`), sent as the card's `periods` in the dashboard config; Google Search's are "Latest day", "Last 7 Days", "Last 28 Days". "Latest day" is short so the pill and "…" stay on one line at 390 px in Turkish ("Son gün").
- The Click rate tile had no change while the Search Console screen and Visitors show it: `pg_dashboard_v2_gsearch_changes()` now gives `ctr` in percent, under the same comparable guard; none when the period before had no impressions.
- The top searches' ties came back in MySQL's order, so the card's three could differ from the screen's first rows: `pg_gsc_top()` orders `clicks DESC, impressions DESC, name ASC, row_key ASC`.
- The latest day alone showed one date twice under the tiles: `pg_dashboard_v2_gsearch_range()`.

## What read clean?
- Period end at `pg_gsc_latest_day()`, same-length non-overlapping period before, never synced (empty message), gaps counted as zero as on the screen.
- Click rate as summed clicks over summed impressions, position weighted by impressions, zero impressions ("–"), position change in places with its direction.
- Card, widget 31 and the screen share `pg_gsc_period()`, `pg_gsc_totals()`, `pg_gsc_comparable()`.
- Query text through `textContent` (card) and `h()` (widget 31); link on the card's span; gate role < 3 or `manage_visitors`, card hidden without the connection; three queries a load.

## What was left?
- The top list also lists searches with impressions and no click under "Top searches"; the "no click" message shows only with no searches at all. Not changed: the screen lists them the same way.
