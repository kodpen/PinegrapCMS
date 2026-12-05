---
name: bug-hunt-areas-page-vitals
description: Bug hunt of real-user page speed (page_vitals.php, pg_vitals.src.js, Speed section, reports/vitals) on 2026-12-05: two faults fixed, what read clean
module: page_vitals
---

## Why this area?
- Coordinator (2026-12-05): moved here from content review, which #13562 and #13315 had hunted already.

## What did the hunt fix?
- A page opened in a background tab sent as its LCP the time until the visitor turned to the tab (minutes; above 60 s the whole beacon was dropped). The script now keeps no LCP painted after the page was first hidden, and a prerendered page counts from its activation (`page-vitals-beacon.md`).
- With good and needs-work samples and no poor one, the p75 spread the good bucket over its whole range: a site whose views mostly had no layout shift read CLS about 0.08. The good bucket now follows the mean the sum leaves it (`page-vitals-figures.md`).
- Tests: `tests/vitals_beacon_script_test.php` (the script under Node with a stub browser), `tests/vitals_figures_test.php`.

## What read clean?
- The signature and its day window, the rate limit, `pg_vitals_parse()`, the upsert and its key, the 400-day sweep, `pg_vitals_where_sql()`, the page sort, the Speed section's filters and trend, the dashboard tile's 7-day window, the `reports/vitals` parameters (checked by the route schema), the shared request with the clicks script.

## What was left as designed?
- One beacon a page view, on the first hiding: what happens after a visitor returns to the tab is not sent (`page-vitals-beacon.md`).
- INP is the longest interaction, not the 98th percentile; a figure over its limit drops the whole beacon.
