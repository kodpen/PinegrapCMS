---
name: list-seo-details
description: On the Pages and Products lists the Details panel shows the row's stored SEO analysis as its last section, whichever cell was clicked; showing a row never recalculates, the run buttons do
module: list_table
---

## Where does a row's SEO analysis show?
- Owner (2026-12-08, `workflow/decisions-made-product-185.md`): in the Details panel with the row, whichever cell was clicked or the keyboard is on, as the panel's last section: a `pg-group-label` with the column's heading ("SEO") over the score line and the checklist. Before, it loaded only on a click on the score, which the owner found inconsistent. Built by #14286.
- Owner (2026-11-13): no drawer of its own; the analysis stays in the Details panel, because too many click targets made the table hard to use (channel 25 #2222).
- Below 1024 px the sheet shows the same section; the panel closed asks for nothing.

## How is it loaded?
- The SEO cell's link carries `data-pg-details-load` (`get_seo_analysis.php?…&fragment=checklist`, `pg_list_table_seo_cell()`); the driver asks with `read=stored` added (`storedUrl()`). `showDetails()` (`pg_list_table.js`) finds that cell in the row (hidden column too) and puts `Driver.detailsLoad()`'s box in the section.
- One ask a shown row: the box stays while the panel redraws for that row and goes when another row is shown (`test_list_seo_details_load_once_per_row`). A click on the score selects the row, opens the panel and brings the section into sight (`Driver.detailsFrom()`).
- A failed load says so in the section: "session expired" for 401, 403 or a followed redirect, else the generic line (`ui/panel-load-failures.md`).

## Does showing a row recalculate the score?
- No. `read=stored` without an `action` makes `get_seo_analysis.php` answer from the stored `seo_analysis` and skip `pg_seo_recalculate()`. Why: before, every load recalculated, and a walk down the list with the arrow keys would recalculate each row it passed. Pinned by `test_list_seo_details_show_does_not_recalculate`.
- Refresh score (`action=score`) and Analyze HTML (`action=structure`) recalculate as before, through `pg_seo_render_run_script()`, which the two list screens print; the fragment's `pg-details-loaded` event lets that script copy the fresh score into the row.
- A record never scored shows the checklist's own "will be calculated" line.

## What does the score say on hover, focus and to a screen reader?
- One label, on the link: "SEO Score: 62/100. Click to see the analysis.", or "SEO score has not been calculated yet. Click to see the analysis." (`pg_seo_link_name()`); its accessible name and its tooltip are the same text. The bar inside carries no title of its own there (`pg_seo_render_bar($row, false)`): the panel makes a hover label of every `title`, and the bar's and the link's lay on each other so the score could not be read (#21757).
- The worst findings, once in the bar's label, are read in the Details panel. The Content review list draws the bar without a link, so there it keeps its own title with them.
- It is a tooltip (`data-bs-toggle="tooltip"`), which opens on the keyboard's focus too; the list driver binds it in rows that arrive later (`bindTooltips()`, `pg_list_table.js`) and hides it once the click has opened the panel.
- A fresh score brings the label with it: `data-pg-seo-name` on the bar's template, put on the link by `pg_seo_apply_fresh()`.

## How wide are the list screens?
- `pg-measure-list`, taken by every root list screen (`view_*.php` but the form designer, `erp_*.php` lists, `mail_queue.php`): as wide as its columns, 1700 px to the window (an open details panel added), centred, the name column taking the slack; the toolbar search is 300 px (`look-page-widths.md`). `tests/look_list_screens_test.php` pins both.

Related: docs/memory/ui/list-table-layout.md, docs/memory/ui/details-panel-rule.md, docs/memory/ui/seo-panel-run-buttons.md, docs/memory/ui/panel-load-failures.md
