---
name: dashboard-v2-seo-card
description: New dashboard SEO health card (DG7): staff only, the average score of the scored pages and records with its bar, a row per Pages filter with a count, a Records row, the Pages screen's shared read
module: seo
---

## Where is it?
- Card id `seo`, title "SEO health", `bi-clipboard2-pulse`, category Content after File Management, width S, no period, no compare. Gallery line "The average SEO score and what pages miss, each a Pages filter", sketch `gauge`, NEW. In no preset. Plan step DG7 of `dashboard-card-gallery`.
- `includes/dashboard/v2/cards/seo.php` (`pg_dashboard_v2_card_seo()`, pure `pg_dashboard_v2_seo_rows()`, `pg_dashboard_v2_seo_label()`), renderer `pgDash.renderers.seo` in `assets/js/pg_dash_cards_content.js`, styles "SEO health and Form submissions cards" (`.pg-dash-seo-*`) in `pg_dash.src.css`, `--pgd-*` only.

## Who is offered it?
- Gate `seo`, `pg_dashboard_v2_seo_gate()`: staff (role < 3), who see the Pages screen's SEO strip it repeats, while `pg_seo_schema_ready()` (root `seo.php`). A user (role 3) never: their Pages list is cut to their folders, so a site-wide count would tell of pages they cannot open.

## What does it read?
- `pg_seo_pages_summary_rows()` (`includes/fn/seo.php`): the read `view_pages.php` did inline, made shared; the Pages screen now calls `pg_seo_pages_summary(pg_seo_pages_summary_rows())`, so both count alike. Archived folders and the Recycle Bin out, `public` per folder; it also reads `seo_score`, which the summary ignores.
- Pages, records and average come from `pg_seo_site_score()` (`includes/fn/seo_record.php`), which the greeting's Average SEO score tile reads too, so both show one number (#17121, `dashboard-v2-seo-tile.md`).
- Counts: `pg_seo_pages_summary()`. Average: `pg_seo_pages_average()`, the rounded mean of `seo_score` over the scored pages (`seo_checked_at` > 0 and not marked stale) and the scored public records (`pg_seo_record_summary()`, `visitors/seo-record-screens.md`), with how many that is and how many score under 30 (`critical`, used by the tile).

## What does it show?
- Figure: the average, "average score of N pages" ("N pages and records" while a record is scored); none scored: "–" and "No page is scored yet". Under it a bar as long as the score (`--pgd-chart-1` on `--pgd-track`, the drawing's `d-hb`), `role="img"` named "Average SEO score: N of 100".
- Rows, in the drawing's order, only those above 0 (as the strip leaves 0 out), so at most five filter rows: No description (`seo_sitemap_no_description`), No title (`seo_sitemap_no_title`), No H1 heading (`seo_no_h1`), Pictures without alt text (`seo_img_no_alt`), Not scored or out of date (`seo_not_calculated`). Each row is a link to `view_pages.php?filter=<filter>` with its count in bold. Title and description count site map pages only; the row's title says so.
- After them "Records", the count of scored records, linking to Submitted Forms narrowed to their forms, where each shows its score.
- "Not scored or out of date" and not the drawing's "Not scored yet": the count includes stale scores, as the filter lists them.
- No row: "Nothing is missing on the pages.", or "There is no page yet." while nothing is scored either (`pg_dashboard_v2_seo_none()`). No foot, as drawn: the rows are the links.

## Tests?
- `tests/dashboard_v2_seo_forms_cards_test.php`; the shared read in `tests/seo_pages_summary_test.php`.

Related: docs/memory/ui/dashboard-v2-seo-tile.md, docs/memory/ui/dashboard-v2-forms-card.md, docs/memory/visitors/sitemap-listed-pages.md, docs/memory/ui/pages-list-bulk-edit-fixes.md
