---
name: workflow-table-starters
description: Starters in the New table window (T6c, #3044): contact pipeline, sales pipeline (opens on the Board) and checklist, in code (ws_wtable_starters()), made through the store's functions; no schema
---

## Where are starters kept, and why not in ws_templates?
- In code: `includes/workspace/wtable_starters.php`, `ws_wtable_starters()` (key => name, description, columns, rows). `ws_templates` holds channel templates (tasks, notes, summary) with their own body format, so it was not reused; the built-in channel templates live in code the same way (`ws_templates_builtin()`). No store, no schema.
- `contacts` (Contact pipeline): Name, Company, E-mail, Phone (text), Stage (status New lead/Contacted/Proposal sent/Won/Lost, keys `s1…`), Value (money, 2 decimals, site currency), Owner (person), Next step (date). `checklist`: Item, Done (checkbox), Who (person), Due (date), Notes.
- `sales` (Sales pipeline, tables-more TBM6): Deal name (text), Contact (record link, kinds `contact` only), Stage (the same five stages as `contacts`), Value (money), Owner (person), Next step date (date). The contact stays the customer (`workflow/decisions-made-product-11.md`); its sample rows leave Contact empty.
- The sales starter carries `'view' => 'board'`: `ws_wtable_starter_view_query()` gives `&view=board` for the Data list's New table window to go to (the screen's redirect is not wired yet); the channel's Table window and the API keep their own answer.
- "Next step" is "İleri" in Turkish (a button), so the sales pipeline's column is "Next step date" ("Sonraki adım tarihi"); `contacts` still shows "İleri".
- Names and labels go through `lang()`, so a table is made in the language of whoever makes it.

## Why "New lead" and "Proposal sent", not "Lead" and "Proposal"?
- The keys were shared with other senses: `lang('Lead')` is the `.lead` text style ("Giriş Paragrafı") and `lang('Proposal')` a change proposal ("Öneri"), so a Turkish pipeline showed the text style as its first stage (#13224). The stages now have keys of their own ("Yeni aday", "Teklif gönderildi"); the text style and change proposals keep theirs.
- A table made before keeps the option texts it was made with; nothing stored is rewritten.

## How is a table made from one?
- New table window (the Data list's toolbar): "Start from" (An empty table / each starter) and "Add sample rows to a starter" (checked). The name and description, left empty, are the starter's.
- `ws_wtable_starter_create()`: `ws_wtable_create()`, `ws_wtable_column_create()` per column (a refusal deletes the table), then sample rows through `ws_wtable_import_rows()` (each `ws_wtable_row_create()`, not announced). A sample value: text as a file holds it, `array('days' => N)` a date N days from today, `'me'` the maker's user id (`ws_wtable_starter_value()`).
- Tests: `tests/workspace_wtable_starters_test.php` (options pass the store's check, rows fit and become valid cells, the pipeline's stage names on a Turkish panel), `tests/workspace_sales_pipeline_test.php`.
