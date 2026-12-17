---
name: erp-cheques-hunt
description: Bug hunt of ERP cheques and notes (2026-12-17, PR #15988): the bounce's exchange rate, the deposit's date, the API rehearsals, what read clean
---

## At which rate is a bounce posted?
- At the rate of the receipt that took the cheque in: `erp_cheque_step_rate()` asks `erp_cheque_bounce_receipt_rate()` (`includes/erp/cheques.php`), the step and the API alike. The rate of the bounce day is used only when that receipt has no usable rate in the portfolio's currency. A pass-on (endorse) keeps the rate of its own day: it is a new payment to a supplier.
- Why: the bounce sends back what the receipt took in, and the bounce reopens the invoices with `erp_txn_unsettle_all()`, which takes off the exchange line the closing posted. At the bounce day's rate the customer's account was left off by (bounce rate − receipt rate) × amount, with no invoice or exchange line behind it; a day with no recorded rate refused the bounce. The receipt cancel keeps the original rate for the same reason.
- Test: `tests/erp_cheque_hunt_test.php`.

## Why does a deposit ask no date?
- It moves no money and keeps no date, and its form has no date box (`erp_cheque_step_is_dated()`). Before, today was checked against the cheque's own date, so a cheque recorded with a later day could not be handed to the bank, refused with a date nobody could change. The API skips it too.

## Which rehearsals answered unlike the call?
- `POST /erp/cheques` with `dry_run` passed an amount above `ERP_CHEQUE_MAX_AMOUNT`; it now asks `erp_cheque_amount_refusal()` first, on `amount`.
- A `pay` step's rehearsal passed a bank till of kind `cash` that did not hold the amount; it now asks `erp_till_outflow_refusal()` with the step's date, on `cash_account_id`, as the transfers endpoint does.

## What read clean?
- Step claims (`FOR UPDATE` on the status, the deposit's guarded `UPDATE`), the screen's CSRF token and single-value fields, the read-only accountant gate (`validate_erp_access()` refuses its POST), escaping on both screens, the period lock (through `erp_post_receipt()` and `erp_post_transfer()`), amounts in minor units with `erp_to_base()`, the bank till and endorse account refusals, the bounce's unsettle error path, the cash forecast's cheque rows.

## What was left?
- A collected or passed-on cheque cannot bounce later, and a given cheque cannot bounce at the bank: no step and no status for it (a schema and behaviour question, not asked here).
