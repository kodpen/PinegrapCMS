---
name: erp-amount-box-width
description: How many characters an ERP amount box holds (receipt, transfer, expense, cheque, till's opening balance, a deposit given back) and the refusal of a figure past the largest one
---

## How wide is an amount box?
- `erp_amount_box_width()` (`includes/erp/money.php`): `ERP_MAX_LINE_AMOUNT` with a sign, decimals and separators. Never a number of its own in a `maxlength`.
- Symptom before (#24235): at 15 characters a receipt of 1.180.000.000,35 was cut while it was typed and booked as 1.180.000.000,30, without a word.

## What refuses a larger figure?
- `erp_amount_too_large_refusal(erp_kurus($typed))` before anything casts the amount: `erp_kurus()` returns a float for more than 16 whole digits, and an `(int)` cast of it is another figure. The till asks it in `erp_till_opening_refusal()`, a cheque has its own (`erp_cheque_amount_refusal()`).
- A new amount box takes both.

Tests: `tests/building_machines_dealer_hunt_test.php`.

Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/ui/erp-account-shared-form.md
