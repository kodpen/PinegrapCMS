---
name: search-console-screen-messages
description: Google Search Console screen and dashboard cards: when the tiles compare with the period before, the average position's change in places, and the messages its link, download and sitemap buttons leave
module: search_console
---

## When do the tiles show a change against the period before?
- Only when the download reaches back to the first day of that period: `pg_gsc_comparable(pg_gsc_oldest_day(), previous_from)`, the oldest `kind = 'site'` day against `pg_gsc_period()`'s `previous_from`.
- Why: linking reads the last 97 days and the daily job never reads further back (`pg_gsc_sync_range()`, `search-console-download.md`), so for about 90 days after linking the 90-day choice compared with a period mostly never downloaded; its missing days counted as zero and showed a large, false growth (issue #5865).
- A tile with no change shows no "against the N days before" note either.
- The dashboard's Google search card (`pg_dashboard_v2_gsearch_changes()`) and the classic Search Console widget (widget 31) keep the same guard: without it they showed a false "+900%" for about three months after linking or a restore; no change note when it fails (issue #12869).
- A low-traffic site whose first days have no impressions has no rows for them, so its oldest day is later and the comparison waits a few days longer: the safe side.

## How is a change in the average position written?
- In places, never as a percentage, on all three screens: "up N places" when the position number fell (a higher rank, good), "down N places" when it rose, "no change" when both positions read the same to one decimal.
- The places are measured between the positions rounded to one decimal, as the tiles show them: before, 7.06 against 7.14 (both shown 7.1) read "up 0.1 places" (bug hunt, `workflow/bug-hunt-areas-visitmap-position.md`). One pure helper words it: `pg_gsc_position_change($now, $before)` (direction, places, good, text; null when either position is 0 or there is none before).
- Visitors › Google Search tile: `pg_visitors_google_position_change()` (`includes/visitors/google.php`) draws it with the arrow up for a higher rank. Search Console screen: `search_console_change(..., true)`, coloured, before "against the N days before". Dashboard › Google Search card: `pg_dashboard_v2_position_change()`. Clicks, impressions and click rate keep their percentages.
- Why: owner decision 2026-12-10 (issue #14756, PR #14780). Before, Visitors showed a percentage of the rank with a down arrow for a better rank, and Search Console a signed "+1.2" for a worse one, good or bad by colour only.

## What does a button that cannot act say?
- Link the site with an account that is no longer usable (removed in another tab, not connected for Search Console): error "The selected Google account is no longer connected for Search Console."
- Download now or Resubmit the sitemap when the site was unlinked meanwhile: error "The site is not linked to Search Console."
- Before #5867 all three reloaded the screen silently.

## Who may link, as the screen says it?
- `role <= 2`: Administrator, Designer, Manager; the text names all three with the panel's role names (Turkish "menajer"), and the Turkish setup texts add no product name (#5866).
