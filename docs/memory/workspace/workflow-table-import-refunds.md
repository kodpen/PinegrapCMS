---
name: workflow-table-import-refunds
description: Negative amounts in an imported file written (200,00), 200,00- or with the typographic minus: which imports read them, when brackets make a column a number and when they stay text (#23293)
module: import_cell
---

## Which negative amounts does a file import read?
- `(200,00)`, `200,00-`, `200,00 -`, `−200,00` (U+2212), and with a currency in or beside them: `(1.200,50 TL)`, `TL (5)`, `50,00 TL-`. As the bank statement import does (`erp_bank_amount()`).
- `pg_import_cell_minus()` (`fn/import_cell.php`) writes the minus in front; the readers after it are unchanged. A second sign (`(-5)`, `-5-`) is left as written and stays unread, and so is `50.-` or `50,-`, a price without cents. `(0,00)` is 0.
- Symptom before: a new table offered the column as Text, a Number or Money column refused the rows.

## When do brackets make a new column a number?
- When every filled cell is a number and at least one is written without brackets or a minus behind (`ws_wtable_import_all_read()`). A column of `(12)`, `(13)` alone, or `(12)` between words, stays text: they are numbers of notes. The same rule holds for a list's items and for money.
- `(0212)` is a code as `0212` is: the column stays text (`ws_wtable_import_code_like()`).
- A column that is Number or Money already, or that the person makes one, reads every such cell.

## Who else reads them, and who does not?
- Import Submitted Forms, for a collection's number field.
- Through the table import's readers: a text column made a number or an amount (`wtable_retype.php`), a form answer a workflow writes into a table (`flow_record_get.php`), and a number with a comma an assistant sends (`ai_ws_kinds.php`).
- Not a number typed in a form or on a panel screen, nor a list's `?min=`: `pg_import_cell_number()` and `pg_submitted_form_import_number()` read no brackets, as their browser twin `typedNumber()` does not.

Tests: `tests/import_refund_amounts_test.php`.

Related: docs/memory/core/import-cell-reader.md, docs/memory/workspace/workflow-table-import-values.md
