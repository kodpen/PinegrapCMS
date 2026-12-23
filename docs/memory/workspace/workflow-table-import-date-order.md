---
name: workflow-table-import-date-order
description: The line on the Data tables' import confirmation that names the date order with an example: when it shows, where its sentence lives, which ways in have no step before saving
---

## What does the confirmation say about dates?
- One line above Import on `workspace_wtables.php` (`#ws-wt-import-dates`): "Dates are read day first: 05/04/2026 is 5 April 2026.", or "month first … 4 May 2026" on a site whose date order is month first. Before, 05.04.2026 came in as 4 May there without a word.
- The sentence is `pg_import_cell_date_order_text()` (`includes/fn/import_cell.php`). Its example is read by `pg_import_cell_date()` itself, so the line cannot say another day than the cells get. Any import that reads its cells there can print it.
- It is no choice: the order stays the site's (`core/import-cell-reader.md`).

## When does it show?
- While a column of the file reads dates: `ws_wtable_import_reads_dates($type, $values)`, a date column to fill and at least one filled cell. On both kinds of site, and also for a file whose dates are all year first.
- It follows the form: the options that make a column read dates carry `data-ws-wt-date`, and the screen's script shows or hides the line when a type, a target column or a tick changes. A column guessed Text because of one 29.10.2026 on a month-first site brings the line when it is set to Date.

## Which ways in have it?
- All that pass the confirmation: a new table or rows from a file, from a note's table, and from a channel's file ("Save as data").
- `POST /workspace/tables/import` has no such screen; its dry run lists the refused rows and names no date order.

## Tests
- `tests/import_cell_test.php` (the sentence in both orders, English and Turkish), `tests/workspace_wtable_import_test.php` (when it shows).

Related: docs/memory/workspace/workflow-table-import.md, docs/memory/core/import-cell-reader.md
