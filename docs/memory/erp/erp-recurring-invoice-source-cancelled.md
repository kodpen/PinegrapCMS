---
name: erp-recurring-invoice-source-cancelled
description: A repeating invoice whose source invoice is cancelled is stopped by the next run, with the reason shown, instead of copying the cancelled invoice on
---

## What happens to a repeat when its invoice is cancelled?
- The next run (`erp_invoice_recurring_run()`, the daily job or a visit to the invoice list) stops it: status `stopped`, `last_error` "Stopped: the invoice it repeats was cancelled.", shown on Repeating invoices under "All" in the "Last one" column. Nothing is written for its due date.
- The rule is `erp_invoice_recurring_source_stops($status)` (pure, `tests/erp_invoice_recurring_test.php`): only `cancelled` stops it. A source no longer there (no row) keeps running on the lines the recurrence copied when it started.
- Cancelling the invoice itself does not touch the recurrence, which stays running until its next due date comes round. The cash forecast leaves such a repeat out at once by the same rule (`erp_invoice_recurrences()` reads the source's status as `source_status`); before, it counted every coming invoice of it as money in until that run (bug hunt, `tests/erp_cash_forecast_hunt_test.php`).

## Why?
- A cancelled invoice cannot be started repeating (`erp_invoice_recurring_refusal()`), but one cancelled while it repeated was copied every period, in the issue mode numbered and sent, usually with the lines that were the reason it was cancelled (bug hunt, PR #13162).
