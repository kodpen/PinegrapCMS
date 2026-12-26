---
name: erp-invoice-register-cap
description: The ERP invoice register prints at most 500 rows and names both numbers when a view holds more; its search box asks the database over every invoice (note, lines, phone)
---

## How many invoices does the register show?
- `erp_invoices.php` reads at most `$invoice_limit` (500) rows, newest first, for every view (due-date, aging bucket, account, e-document). The cap is kept.

## How does it say the list was cut?
- When the list comes back full, `SELECT COUNT(*) FROM erp_invoices i` runs over the same `$where` (the conditions use only the `i` alias, so no join is needed). The filter note then reads `'{var:1} of {var:2}'` ("500 of 1,240", `pg_format_number()`), and a `form-text` line under the table says only the latest rows of how many are shown and how to narrow the list, as `erp_quotes.php` does for its 300.
- Before PR #3739, the note printed `count($invoices)`, never above 500, while the e-document badges (`erp_edoc_filter_counts()`) and the dashboard links that open the list count the whole register: a badge said 1,240 and the list said 500, with no word about the rest.

## What does its search box read?
- Every invoice, not the 500 printed: `erp_invoices.php?search=` becomes one of the shared conditions (`erp_invoice_search_where()`, `includes/erp/invoice_search.php`), so rows, count, note and the other filters agree and an address or a bulk action keeps it.
- The numbers (own, GİB, supplier's), the account (its copy and its card: name, tax number, e-mail, phone by its digits), the note, the lines' text, the order number, status, direction and e-document words, amounts and whole dates as typed. `!word` leaves out.
- Before, the box filtered the printed rows in the browser: a repair invoiced two years ago, or a machine's serial number in a note or a line, was never found.
- The searched text is not in the view named to the assistant (`$view_parts`).

## Where is it tested?
- `tests/erp_invoice_search_test.php`: the search.
- `tests/callback_by_reference_test.php`: no `array_map()` names a function that takes a reference. `array_map('reset', …)` over the e-document labels wrote a PHP warning on every opening of the list.
- `tests/erp_invoice_register_count_test.php` pins the shared cap, the count over `$where`, the note, the line under the table and their Turkish values.

Related: docs/memory/erp/erp-quotes.md, docs/memory/ui/list-and-table-screens.md
