---
name: erp-order-refund-currency
description: The order card's "Refund of the money" step counts what is owed in the invoice's currency and opens Record a Payment in it; what the rate did is never owed (#19397, PR #19553)
---

## In which currency is the money owed back on an order counted?
- In its invoice's: 100.00 EUR that came in is 100.00 EUR to give back, whatever the rate was on the day of the order, of the receipt or of the refund (`erp_order_flow_money()`, the sum itself in `erp_order_flow_money_count()`, `includes/erp/order_flow.php`).
- Before (#19397) home currency figures of different days were taken off each other: 100.00 EUR came back as 112.00 in the home currency, and a part refund already paid still "owed" 0.20.
- What the rate did belongs to the ledger's exchange difference (`erp-fx-square-home-account.md`).

## And money in another currency than the invoice's?
- A payment back from a till in another currency counts at the rate of its own day (`erp_fx_rate_for()`), the invoice's rate where none is recorded. What the rounding of a home cent hides in a small currency (JPY) is not owed.
- It counts in whole units of a currency without decimals (`erp_fx_units_of_home()`, #24033): $7.77 is ¥1,166. Before, the step asked for ¥12,234.50, which no bank sends.
- All of the money came in one other currency (112.00 USD for an invoice of 100.00 EUR, an old allocation or a receipt tied to the order): it is asked for in that one, and a part return gives back the same share of it, in whole units of a currency without decimals (#24099; before, ¥4,875.30).
- The guess from the account's credit is the credit in the invoice's currency; without one the home currency credit, as before.
- A refund given as store credit reads the money with the same functions: `erp-store-credit-other-currency.md`.

## How does Record a Payment open?
- The link carries `amount` and `currency`; `add_erp_receipt.php` reads the currency only for a payment with `back_order`. The box stays a choice, as the money may leave a till in another currency; changing it does not convert the amount.
- A currency the box cannot offer is named and fixed, never replaced by the home currency under the same figure: with foreign currencies off, or one missing from the ERP's list (the save then says it is not enabled).

## How is it saved with foreign currencies off?
- The refund takes the currency and rate of the order's own invoice, cancelled or not (`erp_receipt_money_invoice()`, `includes/erp/cash.php`): a payment to a customer can name no sales invoice. The till has to be kept in that currency. Before, only the home currency was accepted.

Tests: `tests/erp_order_flow_test.php`, `tests/erp_receipt_form_test.php`. Related: docs/memory/erp/erp-order-cancel-and-refund.md, docs/memory/erp/erp-receipt-foreign-invoice-switch-off.md, docs/memory/erp/erp-fx-square-account.md
