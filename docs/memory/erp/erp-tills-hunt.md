---
name: erp-tills-hunt
description: Bug hunt of ERP tills and cash movements (2026-12-17): the cheque pay step's below-zero skip, what read clean, what was left for a decision
---

## What was fixed?
- A given cheque's Mark as paid moved the money out of the till chosen as the bank with the cash till balance check off: the step's transfer passed `allow_below_zero` for both sides, so a cash drawer chosen as the bank went below zero (#4460's rule).
- Now `erp_cheque_step_skips_below_zero($from_till, $cheque)` in `includes/erp/cheques.php` skips it only when the money leaves the cheque's own till (`portfolio_till_id`). Pins: `tests/erp_cheque_step_checks_test.php`, `tests/erp_till_below_zero_test.php` (`erp-till-below-zero.md`).

## What read clean?
- `erp_post_receipt()`, `erp_post_transfer()`, `erp_receipt_cancel()` (`includes/erp/cash.php`): both sides of a transfer in one transaction and one currency, a blank till currency read as the base, the rate checked before either row, the balance check under the row lock, the lock and future date asked before the write.
- Till balance: `erp_cash_refresh_balance()` sums every movement; nothing deletes or rewrites a movement, a cancel is a reversal row (`doc_type = 'cancel'`), so no cancelled movement drops out or counts twice.
- A failed query never reads as a zero balance: `db_item()` / `db_value()` stop the request on a failed query (`pg_db_run()`).
- Expense payment and cancel (`includes/erp/expenses.php`), the counter sale's split and single receipts (`includes/fn/local_order.php`), the API receipt and transfer (`api_resources.php`, `api_cash.php`).
- Till edit (`edit_erp_till.php`): passive, kind, currency and delete rules; the read-only accountant meets `validate_erp_access()` on the POST.
- Cash flow report and cash forecast: the same day on both, since `init.php` sets the connection's `time_zone` to PHP's offset, so `CURDATE()` and `date('Y-m-d')` agree; the 30-day columns cover today to today + 89.

## What was left for a decision?
- A back-dated payment, transfer or expense out of a cash till is held against today's balance, not the balance on its date: money that came in later lets an earlier-dated outflow pass, and the till's book reads below zero between the two dates.
- A till's opening figure can be changed on the till edit screen while the period lock covers its movements: every balance and the cash flow report's opening of the filed period change with it.
