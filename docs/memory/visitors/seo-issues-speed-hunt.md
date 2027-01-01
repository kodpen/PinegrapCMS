---
name: seo-issues-speed-hunt
description: Bug hunt of the SEO issues list and the page speed reports (2026-12-13): duplicate counts from live pages only, a JSON-LD @type list read; what read clean
module: seo
---

## What did the hunt cover?
- The page checks (`pg_seo_evaluate_meta()` in `seo.php`, `pg_seo_analyze_html()` in `seo_structure.php`), when they are rebuilt (`seo_score_job.php`, `pg_seo_analyze_batch()`, the save of Edit Page), the stored findings and `GET /seo/issues`.
- Page speed: `includes/fn/page_vitals.php`, `pg_vitals.src.js`, the Visitors Speed section, the dashboard speed tile, `GET /reports/vitals`.
- Clicks and scrolling: `includes/fn/page_clicks.php`, `pg_clicks.src.js`, `includes/visitors/clicks.php`, `GET /reports/page-clicks`.

## What was fixed?
- "Title is duplicated" / "Description is duplicated" counted pages in the Recycle Bin and in archived folders, so a page that replaced a binned one read "used on 2 pages" with no second page on the site. The counts now read the live pages, the set of the SEO summary (`pg_seo_duplicate_source_sql()`).
- A product whose JSON-LD gave `@type` as a list (`["Product", "Thing"]`) was never checked for price and availability, and the list raised a PHP warning. Each name of the list is read now.

## What read clean?
- Vitals: beacon parse, signature by day, rate limit, upsert, buckets, sweep, the p75 estimate, page order, trend, the API's window and figures.
- Clicks: parse, folding, the 200-element bound and its "other" row, reach and half depth, the section's list and page view, the API.
- Meta checks (lengths, uniqueness, filler, inherited pages, slug, indexability), the score composition and group weights, the speed group, the issue labels, the a11y split of `seo_issue`.

## What was left?
- `GET /seo/issues` (category seo) lists the structure and link rows of a page binned or made private until its next structure pass forgets them; the a11y category is scoped (`api_seo_issues_a11y_scope_sql()`). Not changed: the pass clears them once the page's timestamp moves. Its meta findings leave the Recycle Bin and archived folders out (`api/api-seo-issues-list.md`).

Related: docs/memory/visitors/page-vitals-beacon.md, docs/memory/visitors/page-clicks-script.md, docs/memory/core/recycle-bin-offline.md
