---
name: dashboard-v2-seo-tile
description: The new dashboard greeting card's "Average SEO score" tile: the SEO health card's pages and records through pg_seo_site_score(), "–" while none is scored, the critical pages under 30 it opens
module: seo
---

## What does the tile read?
- Figure `seo` of `includes/dashboard/v2/figures.php`, gate `staff`, list `view_pages.php`. Default tile of the presets' greetings (`page_greeting.php`).
- `pg_dashboard_v2_figure_raw('seo')` calls `pg_seo_site_score()` (`includes/fn/seo_record.php`), the function the SEO health card reads (`dashboard-v2-seo-card.md`): the Pages screen's rows (`pg_seo_pages_summary_rows()`: archived folders and the Recycle Bin out) and the scored public records, averaged by `pg_seo_pages_average()`. Tile and card show the same number.
- Before #17146 (issue #17121) the tile ran its own `AVG(seo_score) … WHERE seo_analysis_current = 1` on `page`: it counted Recycle Bin and archived pages, left records out, and showed 0 with nothing scored.

## What does it show with no page scored?
- No number: the value is null and the tile draws "–" (`pg_dashboard_v2_tile_value()`), with the card's wording "No page is scored yet" as its note, tone plain. A real average of 0 still shows 0.

## What is critical?
- Scored pages under `PG_SEO_CRITICAL_SCORE` (30), counted by `pg_seo_pages_average()` (`critical`) over the pages alone: the note says "pages" and the tile then opens `view_pages.php?filter=seo_critical`, where a record has no row (#23521; it counted records too and opened every page). Next up's row reads the same count. Stale or never scored pages never count. The note reads "N pages critical"; tone warn when any is critical or the average is under 50, good from 80.

## Tests?
- `tests/dashboard_v2_figures_test.php` (empty case, "–"), `tests/dashboard_v2_seo_forms_cards_test.php` (critical, the shared read).

Related: docs/memory/ui/dashboard-v2-seo-card.md, docs/memory/visitors/seo-record-screens.md
