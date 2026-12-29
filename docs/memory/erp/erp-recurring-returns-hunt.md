---
name: erp-recurring-returns-hunt
description: Bug hunt of ERP repeating invoices and expenses and of return documents (2026-12-17): a restarted invoice repeat billed a written period again; what read clean and what was left
---

## What was fixed?
- A repeating invoice stopped and started again from the same invoice: the "Repeat this invoice" card proposed one period after the invoice, or tomorrow, so a monthly repeat that had written 17.12 and was started again on 17.12 proposed 18.12 and billed December twice (in the issue mode numbered and sent).
- Now the card proposes `erp_invoice_recurring_first_default($issue, $today, $resume, $every, $day)`: from a stopped repeat it goes on from that repeat's `next_date` on its day, moved on to today or later (as the expense restart does, erp-expense-recurring-restart.md), with its period preselected; `min` allows that date when it is today.
- `erp_invoice_recurring_first_refusal()` is asked by `erp_invoice_recurrence_create()` and by `POST /erp/invoices/{id}/recurrence` before its dry run: a first date on or before the invoice, before today, or before the `next_date` of the invoice's latest stopped repeat (`erp_invoice_recurrence_stopped_of()`) is refused. Before, the API's dry run accepted a past first date that the real call refused.
- Pure parts pinned in `tests/erp_invoice_recurring_test.php` (`erp_invoice_recurring_first_before_resume()`).

## What read clean?
- The end date stop, the 12-date and 50-row caps, the period lock skip, the month-end and 29 February steps, the cancelled-source stop of invoices, the list-visit runs (not for the read-only accountant) and the jobs' gate.
- `add_erp_return.php` and the API return: token, access gate, issued-only refusal, date checks, quantities re-read under `FOR UPDATE`, the parent's currency and rate with the rest of `grand_total_base`, the return series, the stock return shares (`erp_stock_return_moves()`), and a cancelled return giving its quantities back.

## What was left?
- A repeating expense whose first expense is cancelled went on writing; since #16008 the cancel stops it (erp-expense-recurring-source-cancelled.md).
- A restart from an invoice the repeat wrote (not the source) is not tied to the stopped repeat: invoices carry no recurrence link. While the repeat runs, its last invoice starts none (#19308). Tried: the account card warns of the repeat beside it (`december-walks-left-untried-hunt.md`).

Related: docs/memory/erp/erp-recurring-documents.md, docs/memory/erp/erp-recurring-invoice-day.md
