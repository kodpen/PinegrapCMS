---
name: erp-till-below-zero
description: A cash till (drawer, received-cheque portfolio) never goes below zero on any day of its book on a transfer, payment or expense: the one check, where it is asked, who skips it, back-dated outflows
---

## Which tills may go below zero? (#4460, PR #4666)
- Only tills of kind `bank`, `pos` and `credit_card` (an overdraft, card credit). A till of kind `cash` (the drawer, a received-cheque portfolio) refuses an outflow larger than its balance with "Not enough balance in the till." ("Kasada yeterli bakiye yok."); emptying it to exactly zero is allowed.
- A till already below zero (from before the check) is left as it is; every new outflow from it is refused until money comes in or a correction is posted. No row is rewritten, no schema.

## Where is it asked?
- `erp_till_outflow_refusal($cash_account_id, $amount, $date)` in `includes/erp/cash.php` reads the till row with `FOR UPDATE` (two outflows at once cannot both pass) and judges by date with the pure `erp_till_dated_outflow_refusal()` (`tests/erp_till_below_zero_test.php`); see "And a movement dated back?". `erp_till_outflow_row_refusal($till, $amount)` is the older cached-balance rule, kept for its tests.
- Transfer: `erp_post_transfer()` after `erp_tx_begin()`, before the first movement (from-till). The API (`erp_api_cash_transfers_create()`) asks `erp_till_outflow_refusal()` with its date before the dry run stops.
- Payment: `erp_post_receipt_check()` for `direction = payment` (screen, API, API dry run, bank statement line) and again in `erp_post_receipt()` after `erp_tx_begin()`.
- Expense payment: `erp_expense_payment_refusal()` with the expense's `total_amount` and `paid_date` (`erp_expense_save_check()` passes it), so a new expense paid on the spot, Pay, the API, a bank statement line and a repeat paid from a till all meet it; inside `erp_expense_post_payment()` it is asked again under the lock. A repeat refused this way keeps its date and shows the refusal as its last error, and the next run tries again.

## Who skips it?
- Only the cheque module (`includes/erp/cheques.php`), and only for money leaving the cheque's own till (`portfolio_till_id`): the entry and the endorse or bounce payment pass `'allow_below_zero' => true`; the collect and pay transfer passes `erp_cheque_step_skips_below_zero($from_till, $cheque)`. The given-cheques till is below zero by design between the giving and the bank's payment (`erp-cheques.md`). The API files never pass the flag (pinned by the test).
- The pay step's money leaves the till chosen as the bank, so it keeps the check: a cash drawer chosen there refuses what it does not hold. Before (the tills hunt, `erp-tills-hunt.md`), the flag covered both sides and Mark as paid took the drawer below zero.
- Corrections stay free: a cancel's reversal (`erp_receipt_cancel()`, an expense's cancel) and a till's opening figure. The opening figure is held by the period lock instead (`erp-till-opening-lock.md`, #15949).

## And a movement dated ahead?
- Refused before this check by `erp_till_future_date_refusal()` (`erp-till-future-date.md`, #5581): the cached balance counts every date.

## And a movement dated back? (#15948)
- Held against what the till held on its own date and every later day; refused with "The till did not hold enough on {date}." when only a past day is short (`erp-till-back-dated-outflow.md`).

## And a kind change on the till form?
- `edit_erp_till.php` refuses switching a bank, POS or credit card till to `cash` while its balance (the posted opening figure plus every movement) is below zero: `erp_till_kind_refusal()` in `includes/erp/cash.php`, error on the Type field. A till already `cash` keeps its kind; the opening figure is not asked by the below-zero check, only by the period lock (`erp-till-opening-lock.md`).
- The same form refuses an opening figure that is not a number (`erp_till_opening_refusal()`) and an IBAN failing the ISO 13616 mod-97 check (`erp_till_iban_refusal()`); the IBAN is stored upper case without spaces (`includes/erp/till_form.php`).
