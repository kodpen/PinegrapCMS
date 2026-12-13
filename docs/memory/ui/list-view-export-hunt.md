---
name: list-view-export-hunt
description: Bug hunt of "Export this view to Excel" on the panel lists after VX1–VX6 (2026-12-13, #15319): the wait on an empty answer, the SEO score, All Products' tick columns; what read clean, what was left
module: list_view_export
---

## What did the hunt look at?
- The button and its wait (`assets/js/pg_list_table.js` `exportView()`), the server list action, a printed list's ticket and second GET, the core, and the files opened with a spreadsheet reader on a sandbox (Products, Pages, Users, Site Log, Contacts, Offers, Currencies).

## What was fixed?
- An answer with an empty body (a PHP fatal: memory, a query) left the button busy with "Preparing the Excel file…" for good: the frame's load handler took it for a download on its way. `exportFrameAnswer()` now waits only on the frame's first blank document; an empty, HTML or browser error page is a failure.
- A failed export said "The list could not be loaded."; it now says "The Excel file could not be written." (`texts.exportFailed`).
- The SEO column (All Pages, All Products) was text ("55"): `pg_list_table_seo_cell()` gives a scored record's score as a number; not scored keeps "—".
- All Products' tick columns (Enabled, Taxable, Shippable, Container Required, Free Shipping, Recurring Payment, Allow to Schedule, Order Receipt Message) were empty for every product: their icon has no text. `pg_product_list_row()` gives "Yes" or an empty cell.

## What read clean?
- A search, a sort, a hidden column and "Select all" under a search carry into the file on a server list; a printed list writes the search's rows in the screen's order without a hidden column.
- Headings and sheet names in the user's language; the heading bold and frozen; money with two decimals; moments in the site's time zone; the button rests on a search that hides every row.
- A JSON refusal (413) shows its message in the list's foot.

## What was left?
- The Site Log line names the list by its key ("exported the view_users list to Excel"), not by its title.
- A comment's star rating is written as stars and its hidden label ("★★★★ Rated 4 out of 5"), not as a number.

Related: docs/memory/ui/list-view-excel-export.md, docs/memory/ui/list-view-export-action.md, docs/memory/ui/list-view-export-printed.md, docs/memory/ui/list-view-export-values-commerce.md, docs/memory/ui/list-view-export-values-rest.md
