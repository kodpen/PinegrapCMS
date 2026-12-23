---
name: submitted-forms-import-date-order
description: The line on Import Submitted Forms that names the date order before the import: when it shows, how the screen asks about the chosen file, why its condition is narrower than the Data tables' one
module: submitted_form_import
---

## What does the screen say about dates?
- Under the file box and the form picker: "Dates are read month first: 05/04/2026 is 4 May 2026." (or day first), before Import is pressed. Before, 05.04.2026 became 4 May on a month-first site without a word (PR #18636).
- The sentence is `pg_import_cell_date_order_text()`, the one of the Data tables' import (`workspace/workflow-table-import-date-order.md`). The order stays the site's; it is no choice.

## When does it show?
- When a Date or Date and time field of the chosen form gets a cell that is stored and would be another day with day and month the other way round: 05.04.2026, not 29.10.2026, 05.05.2026 or 2026-04-05 (`pg_import_dates_two_ways()`).
- The Data tables' import shows it for every filled date column. Here a file whose dates have one reading brings no line; a date the order refuses is named by its line in the result.
- A Time field, a text field holding a date and a column that fills no field bring none. A workbook's real dates arrive year first; a date typed as text counts, on any sheet, as the sheet is chosen later.

## How does the screen know before the import?
- There is no step between the form and the import, so the script of `pg_import_dates_script()` (`core/import-date-order-line.md`) posts the chosen file with `read_dates=1` when the file or the form changes, as Import Contacts asks about its Opt In column. `pg_submitted_form_import_answer_dates()` answers in JSON which lines to show (`marks`).
- The whole file is sent, not its start: the one such date may stand in the last row.
- Without an answer the line is shown: it is true of any file. A form the user may not edit answers no.
- `pg_submitted_form_import_map()` maps the headings to fields for the answer and for the import, so both read the same columns.

## Tests
- `tests/submitted_form_import_test.php` (which cells, which columns); the sentence itself in `tests/import_cell_test.php`.

Related: docs/memory/ui/submitted-forms-import-hunt.md, docs/memory/core/import-cell-reader.md
