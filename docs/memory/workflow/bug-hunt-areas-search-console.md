---
name: bug-hunt-areas-search-console
description: Bug hunt of the Google Search Console connection (2026-12-02): what was fixed, what read clean, the issue it opened
---

## Which area and files?
- Linking, unlinking, the job switch, the daily download and its resume, the screen's tiles, comparison, by-day chart text, top lists and buttons: `includes/fn/search_console.php`, `search_console.php`, `seo_search_job.php`.
- Hunted in PR #12868 `[iş] Bug hunt — Search Console`.

## What was fixed?
- `synced_to` held the last day asked for, not the last day Google gave figures for: a day Google published more than three days late was never downloaded and counted as zero; "Figures up to" named a day without figures (`visitors/search-console-download.md`).
- The first download read 90 days, while the 90-day period ends two or three days before yesterday: its first days counted as zero for three months after linking or a restore. The window is 97 days.
- The top searches and pages grouped by the text column, whose collation merged "ödev" and "odev", "/Page" and "/page": grouped by `row_key` now.

## What read clean?
- The 3-day re-read, the window bound, a run stopped by its budget (nothing saved, the same days read again), the empty-table restart after a restore.
- `pg_gsc_period()`, `pg_gsc_comparable()`, `pg_gsc_change()`, CTR and average position with zero impressions, the position change shown as a difference.
- The property pick: URL-prefix first, then the closest domain property, unverified entries skipped, scheme/host case and the closing slash; www and non-www are different properties by design. The domain page filter, the meta token, the sitemap address.
- Unlink: rows and setup cleared, the verification code kept on purpose; the job stays in the dispatch list and does nothing while unlinked. A property change on relink clears the rows.

## What was left as an issue?
- #12869: the dashboard's Search Console card and classic widget compare with a period never downloaded (no `pg_gsc_comparable()`), showing a false growth.
