---
name: erp-store-credit-other-currency
description: An order paid in another currency than its invoice's and given back as store credit on the ERP account: the rate the money counts at, the exchange difference, part returns, money above the invoice
---

## At which rate does the money count?
- At the rate of the day it came in, the invoice's rate where none is recorded: 112.00 USD on a day at 1.12 is the 100.00 EUR of the invoice, whatever the invoice's own rate (architect, 2026-12-24).
- One reader with the order card's Refund step (`erp-order-refund-currency.md`): `erp_order_money_rows()`, `erp_fx_money_sum()`, `erp_fx_day_rate()`.
- Before, it was read at the invoice's rate: 112.00 USD for 100.00 EUR at 1.14 put 98.25 EUR on the account, and 116.00 USD left 2.00 there for good.
- A cancelled order without a standing invoice counts it the same way (`erp_store_credit_receipts()`).

## What is written?
- The debit at the invoice's rate, as the return: 100.00 EUR = 114.00. With the last piece, what the rate did to the money, a `kind = fx_diff` row with `doc_type = store_credit_order` and the order's id (-2.00 or +2.00 in the two cases above): the account ends at 0.
- With the automatic exchange difference setting off there is no such row; the gap stays on the account and the statement shows it.
- `erp_store_credit_money_count()` and `erp_store_credit_entry()` (`includes/erp/settlement.php`), both pure.

## Which day does the difference carry, and what takes it back?
- The last movement that settled the order's money: invoice, receipt, payment back or store credit entry; the first open day when that one is locked (`erp_store_credit_settled_day()`).
- A cancelled receipt or payment back of the order, or a bounced cheque, takes it back on the day it is turned round itself (`erp_store_credit_withdraw_difference()`). The receipt recorded in its place brings a new one.
- It never stands beside the invoice's own difference for the same money: an invoice closed with money of another currency gets none (`erp_fx_post_difference()`).

## And a return in pieces?
- Each piece takes its share at the invoice's rate, the last one the rest of the home value, so the pieces add up to the cent. While money of the order is left, nothing has closed and no difference is written.

## Money above the invoice?
- Counted at its own day's rate it is overpaid money. The difference covers the invoice's share alone, so the rest stays in the buyer's favour at the value it came in at.

## Which part is not counted here?
- Money in the invoice's own currency: its difference is written when the invoice closes, or when the account comes to zero in that currency.

## What about old records?
- They are not repaired. The invoice, its return and the store credit leave the EUR movements open by the amount paid in another currency, so "Write the exchange difference" has no line for them; the hand correction is in `erp-return-store-credit.md`.

Tests: `tests/erp_store_credit_other_currency_test.php`. Related: docs/memory/erp/erp-return-store-credit.md, docs/memory/erp/erp-cancelled-order-store-credit.md
