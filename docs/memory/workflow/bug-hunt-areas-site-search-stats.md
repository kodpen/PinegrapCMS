---
name: bug-hunt-areas-site-search-stats
description: Bug hunt of the site search statistics (2026-12-05, #13799): click-only terms left out of the term list and count; the Turkish capital I fold sent to #13804; what read clean
module: site_search_stats
---

## What was the area?
- `includes/fn/site_search_stats.php`, the Site Search section of Visitors (`includes/visitors/site_search.php`), the Site search dashboard card (`includes/dashboard/v2/cards/sitesearch.php`, `pg_dash_cards_visitors.js`), the click beacon in `page_view.php`, `visitor_search.php`, the sweep in `job.php`, and their tests.

## What did it fix?
- A result click on a day without a counted search of its term (searched before midnight, clicked after) adds a row with 0 searches. Most searched terms listed such a term with 0 searches, the Search terms tile counted it, and the dashboard card could show it. `pg_site_search_terms_sql('top')` now has `HAVING SUM(searches) > 0`, `pg_site_search_summary_sql()` counts `DISTINCT CASE WHEN searches > 0 THEN term END`. Its click still counts in Result clicks.

## What became an issue?
- #13804: `pg_site_search_term()` lower-cases a capital `I` to `i`, so a Turkish `IŞIK` is kept as `işik`, apart from `ışık`. The fold is a behaviour choice and changes the row key.

## What read clean?
- Term fold: whitespace (NBSP, U+3000 too) folded, invalid UTF-8 gives '' and counts nothing, 100 characters, the key `sha1(day|term)`.
- Counting: once a day per visit and term; staff, crawlers, the SEO and index renders not counted; `page_view.php` runs `init.php`, so the staff rule holds for clicks; the widget counts on the first page only, after `offset`; a promoted result counts as a result.
- Click script: hrefs compared with `getAttribute('href')` against the raw result addresses (section anchors and `?back=` included), all strings JSON-hex escaped; a posted array fails the signature check.
- Report: period days bound on both ends, terms escaped by `pg_visitors_table()`, the dashboard card writes text with `textContent`, its periods (Today, 7, 30 days) match the overview presets of its link; the old `visitor_search.php` keeps the period.
- Sweep: 5,000 rows a pass within 5 seconds, the state file written only when through, so a long backlog resumes on the next job run.

## What was left as it is?
- Searching writes `site_search_seen` (an array) into the session, which `pg_page_cache_session_anonymous()` does not allow, so a visitor who searched gets uncached pages for the rest of the visit. Not checked whether `software.urls` already does the same on those pages (`platform/page-cache-gate.md`).

Related: docs/memory/visitors/site-search-rollup.md, docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-site-search.md
