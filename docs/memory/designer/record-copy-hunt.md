---
name: record-copy-hunt
description: Bug hunt of a record made from a copy (2026-12-23): design copy parts, repeating task parts, product pre-order and upload fields, group names; what read clean
module: page_copy_parts
---

## What was fixed? (#18490)
- Duplicate on All Page Styles copied a design's pages without their designed forms' settings, page region texts and page type settings. Duplicate Page and the design's copy now call the same four functions of `includes/fn/page_copy_parts.php`: `pg_page_copy_list_tables()`, `pg_page_copy_designed_form()`, `pg_page_copy_region_texts()`, `pg_page_copy_type_settings()`. A page part added later goes there, not into one of the two screens.
- A copied form's name goes through `pg_page_copy_form_name()`: the copy of `X[1]` is `X[2]`, not `X[1][1]`, and a 100-character name is cut before its number.
- Each new copy of a repeating Workspace task came without labels, field values and cover (`ws_recurrence_copy_parts()`, `includes/workspace/recurrence.php`). It opens in the board's first column: the task it is made from is closed, so that one's column is a done one.
- A product copy lost a running pre-order and its form fields' upload settings: `commerce/duplicate-product-copy-parts.md`.
- A product group pasted in the Catalog Manager lost the number in a long name: `commerce/product-group-copy.md`.

## What read clean?
- Copies of a product group, menu, region, offer, short link, campaign profile, e-mail design, calendar event, Workspace task (screen and API), personal plan and volunteer week.
- ERP Copy screens and recurring invoices and expenses: new number, today's date, no payment or e-document id.
- Kept flow, roadmap, scheduled action and application criteria templates.
- Site translations are keyed by the text, so a copy that keeps its texts keeps them.
- A folder's copy: its pages lead to one another since #19084 (`copied-pages-links.md`).

## What was left, and why?
- A timed short link that has ended is copied with its end date; the copy keeps the time on purpose.
- A page or design copy keeps its canonical address.
- Whether a product copy keeps the stock count and its published state is a product choice, not changed here.

## Tests?
- `tests/page_copy_parts_test.php`, `tests/custom_form_copy_test.php`, `tests/workspace_recurring_job_test.php`, `tests/product_copy_parts_test.php`, `tests/explorer_catalog_pages_test.php`. No database here: no copy was run.
