---
name: erp-till-back-dated-outflow
description: A payment, transfer or expense payment dated back is held against what the cash till held on its own date and every later day (#15948); the sentence that names the day; entry order
---

## What is checked? (#15948)
- An outflow from a till of kind `cash` may not leave the till below zero at the end of its own date or of any later day: the opening figure plus every movement up to that day, minus the outflow. A day is the unit; the book keeps no order inside one day.
- `erp_till_outflow_refusal($cash_account_id, $amount, $date)` in `includes/erp/cash.php` reads the till row `FOR UPDATE`, sums the movements before the date and the net of each day from it on, and asks the pure `erp_till_dated_outflow_refusal($kind, $amount, $date, $before, $days)` (`tests/erp_till_below_zero_test.php`). An empty date is today.

## Why?
- Before, the check read the cached `balance`, which counts every date: a payment of 800 dated 5 December passed on a receipt of 1,000 dated 15 December, and the till's book (`edit_erp_till.php`) read −800 between the two. #5581 closed the days after today the same way (`erp-till-future-date.md`).
- Architect (2026-12-17): a cash till never goes below zero on any day of its book (the rule of #4460), so a back-dated outflow is held against its own date.

## What does the operator see?
- "The till did not hold enough on {date}." ("Kasada {date} tarihinde yeterli bakiye yoktu.") names the first day the outflow would cross, when the till holds enough on its last day.
- Otherwise "Not enough balance in the till." as before.

## Where is it asked?
- Every door of `erp-till-below-zero.md` passes the movement's date: `erp_post_receipt_check()` and `erp_post_receipt()` (`doc_date`), `erp_post_transfer()` (`doc_date`), `erp_expense_payment_refusal()` (`paid_date`), and the API transfer before its dry run (`erp_api_cash_transfers_create()`, `date`).

## Who skips it?
- The cheque module's `allow_below_zero` and the corrections (a cancel's reversal, the opening figure), as for the cached-balance rule.

## Does the order of entry matter?
- Yes: type the receipt before the back-dated payment it covers, as for movements dated today. A stretch already below zero stays as it is (no row rewritten, no schema); an outflow dated on or before it is refused until a receipt or a correction covers it.
