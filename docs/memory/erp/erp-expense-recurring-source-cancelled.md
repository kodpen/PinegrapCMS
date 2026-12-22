---
name: erp-expense-recurring-source-cancelled
description: Cancelling the expense a repeat was started from stops that repeat in the cancel itself, with the reason kept and said in the cancel's message; an expense the repeat wrote does not stop it
---

## What happens to a repeat when its expense is cancelled?
- `erp_expense_cancel()` stops every active recurrence whose `source_expense_id` is the cancelled expense, in the cancel's own transaction and before the till is touched, the order the run locks them in (`erp_expense_recurrences_stop_for_cancel()`): status `stopped`, `stopped_by` the canceller, `last_error` "Stopped: the expense it repeats was cancelled.", shown on the expense's Repeats card and on the repeating expenses list like any stop reason.
- It returns `repeat_stopped`; Edit expense then says "The expense was cancelled and its repeat stopped." (or "…, its money put back into the till and its repeat stopped." for a paid one).
- The "Cancel the expense" confirm says "Cancel this expense? It repeats, so its repeat stops too; the expenses it wrote stay." when `erp_expense_recurrences_stopped_by_cancel()` finds such a repeat.
- The API cancel (`POST /erp/expenses/{id}/cancel`) goes through the same function, so it stops the repeat too.

## Which cancels stop it?
- The rule is `erp_expense_recurring_source_cancel_stops($recurrence, $expense_id)` (pure, `tests/erp_expense_recurring_test.php`): only an active repeat started from that very expense.
- Cancelling an expense the repeat wrote, or the expense a restart was made from, leaves it running.
- A restart keeps the first expense as source (erp-expense-recurring-restart.md), so cancelling the first expense also stops a running restart of it.

## Why at the cancel and not at the run, unlike invoices?
- Architect (2026-12-17): a restart keeps the cancelled first expense as its source; a source check on every run (as invoices do, erp-recurring-invoice-source-cancelled.md) would stop a restarted repeat again each time. Started again from any expense of the family that is not cancelled, it goes on; no past period is written again.
- Repeats whose first expense was cancelled before this change are not touched; they go on until stopped by hand.

## What was wrong before?
- A cancelled source expense kept being written every period, in the paid mode taking the money from the till (#16008, found by the bug hunt of PR #15991).
