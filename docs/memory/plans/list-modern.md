---
name: list-modern
description: Plan (2026-12-08): every list on the table driver and its Details panel take the drawn modern look, and the SEO analysis shows in the panel with the row; one step LM1, then the close-out
---

## Why?
- Owner (2026-12-08, `workflow/decisions-made-product-185.md`): the lists were built at 16 px with framed, coloured row buttons, not as the look's sheet drew them, and the SEO analysis showed only after a click on the score. He chose the drawing `ui/list-modern-drawing/`.

## What is built from?
- `ui/list-modern-drawing/lists.html`: board 2 tells each part by its token or class, board 5 is the table of parts and rules; boards 3 and 4 show the same rules on All Orders and All Products. Memory: `ui/list-modern-drawing.md`.
- The drawing's `rows.css` and `modern.css` are the rules as laid over the page, not the code to paste: the step writes them into the driver's own block.

## Which steps?
- LM1 (M, product; one PR, the work is in one block of `assets/css/backend.src.css` and in `assets/js/pg_list_table.js`).
  - Rows: the list's size, the name cell, the other cells, the sticky cells' edge, the last row, the shown row (board 5, rows 1 to 5 and 7).
  - Row buttons: the look of `pg-icon-button pg-icon-button-sm` for every list, by the driver's rules or by the class, one way for all lists; a button's name stays its `aria-label` and tooltip, a badge that says something stays.
  - Bulk bar: `pg-button pg-button-ghost pg-button-sm`; a deleting button in `--pg-tone-rose-text`.
  - Details panel: `detailsSections()` and `showDetails()` put the actions under the name as `pg-button pg-button-sm` with icon and name; the lines lose their hairlines; a value that is only a dash is left out. Below 1024 px the sheet takes the same sections.
  - SEO: on a list with an SEO column the panel's last section shows the score and the checklist with the row, whichever cell was clicked and from the keyboard.
  - SEO, the read: showing a row reads the stored analysis (`seo_analysis`, `seo_analysis_current`) and does not recalculate; `get_seo_analysis.php` gets a way to answer the checklist without `pg_seo_recalculate()`. Refresh score and Analyze HTML recalculate as today and copy the fresh score into the row. A load that fails says so in the section (`ui/panel-load-failures.md`).
  - The Design examples screen (`design_examples.php`) shows a list and its Details panel in the new look, if it shows one today.
  - Tests: `tests/list_seo_details_test.php`, the Node test `test_list_table_js_details_sections`, `tests/look_list_screens_test.php` follow; a new test pins that showing a row does not recalculate.
  - Screen check: All My Pages, All Products, All Orders and one ERP list on a sandbox, light and dark, at 1440 and 390 px, held against the drawing; the PR body names what was opened.
  - Memory in the same PR: `ui/details-panel-rule.md` and `ui/list-seo-details.md` say the new behaviour; `ui/list-table-layout.md` the sizes.
- Close-out (architect): this file is deleted once LM1 has landed; the drawing and `ui/list-modern-drawing.md` stay.

## What does the step keep?
- No column, no setting, no new text beyond the section's "SEO" label, which exists; a new text goes through `lang()` and `php tools/tr_add.php`.
- The phone cards, quick edit, sorting and selection are not changed.
- A list screen that draws its own row buttons outside the driver is named in the PR body, not rebuilt.
- Claim as `[plan:list-modern] LM1 — lists and the Details panel`.

Related: docs/memory/ui/list-modern-drawing.md, docs/memory/workflow/decisions-made-product-185.md, docs/memory/ui/list-table-overview.md, docs/memory/workflow/plan-step-state.md
