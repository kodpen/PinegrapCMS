---
name: erp-recurring-invoice-run
description: How a run writes a repeating invoice: date and invoice in one transaction under the repeat's row lock, a run that ends half way, skipped dates kept in last_error, what follows only the commit
---

## How is one due date written?
- `erp_invoice_recurring_run()` lists the due repeats and calls `erp_invoice_recurring_write($id, $date, $skipped)` for each date (`includes/erp/invoice_recurring.php`).
- The write opens the outer ERP transaction, locks the repeat's row (`erp_lock_rows()`), reads it again for that `next_date`, writes the invoice (`erp_invoice_recurring_make()`) and moves `next_date` on, then commits. The invoice's own transaction nests in it.
- A run beside it waits for the row and then finds the date gone, so no date is written twice. A repeat stopped, or a source cancelled, since the list was read writes nothing.
- A refused invoice rolls all back; the date stays and `last_error` says why. A row that cannot be locked is only reported in the run's `errors`.

## Why one transaction?
- Symptom (issue #17704, PR #17769): the date was moved on in a statement of its own before the invoice was written. A run that ended in between (killed, time limit, a failed query ends the request) lost that month with no reason shown, and a repeat on its last date read as stopped without its last invoice.

## What does last_error say after a skipped date?
- "… was not written: the books are locked up to …" names every date the run skipped and stays beside the invoices written after them in the same run; the next month's write used to empty it. A failure's reason comes first, the skipped dates after it. The next run that writes clears it.

- After the commit an issued invoice adds what its lines in a unit of measure took from the stock (`erp-stock-measure-notice.md`). So a text there is no failure by itself: Repeating invoices prints it in the warning colour, as the invoice's page does.

## What starts only after the commit?
- Called by the write itself: `erp_stock_apply_pending()` (it does nothing inside a transaction) and the activity log line.
- Rows on the same connection, kept or undone with the invoice: the audit trail, the webhook queue, Workspace events, the accounting sync queue, the `erp_document_mails` row.
- Put off to the end of the request: the automatic e-mail (`erp_mail_defer()`) and the kept PDF (`erp_archive_defer()`). They also run after `exit`, when an open transaction still shows its invoice on that connection, so the run registers a shutdown function before them that rolls back a transaction left open.
- No e-document is sent by a run.

Tests: `tests/erp_invoice_repeats_run_test.php` (each run a PHP process of its own over a database in memory).
