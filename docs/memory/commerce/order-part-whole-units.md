---
name: order-part-whole-units
description: Refunds of chosen lines, credit bonuses, line taxes, ERP part returns and new subscription amounts count in the order currency's smallest unit and add up to what was charged
module: returns, store_credit_refunds, subscription_renewal, ecommerce
---

## Which smallest unit does a part of an order count in?
- The one of the order's own currency, never the shop's: `pg_order_money_step($order_id)`, or `pg_currency_minor_step()` on the document's currency where there is no order. 100 stored hundredths for yen, won or Chilean peso, 1 for any other currency. An order of a yen market in a dollar shop counts in yen; a dollar order of a yen shop keeps its cents.
- Kuwaiti dinar (three decimals) is kept in hundredths like dollars: its step is 1.

## How does a function take it?
- As a last parameter `$step = 1`; step 1 gives the figures from before to the penny. The caller reads the step, the function stays pure (PR #19907).
- Whole units only when every figure given is whole (`pg_money_step_kept()`, in the ERP `erp_money_in_units()`): an order or invoice of a yen shop charged in hundredths before keeps its own figures.
- A sum is shared out in whole units, the largest remainder first (`pg_tax_spread($total, $weights, $step)`).

## Why did two refunds of an order not add up to its goods?
- Each piece was rounded alone, in hundredths: three returns of an order of 7,164 yen gave back 7,164.57. `pg_return_refund_estimate_whole()` takes the difference between all pieces given back so far with and without the new ones, so the last piece takes the rest.
- "So far" is the other returns of the order with `refunded_at` set (`pg_return_refunded_quantities()`), by quantity: an amount typed over the estimate is not read back.
- In a currency with decimals two part refunds can still differ from the whole by a cent: those figures were kept on purpose.

## The ERP's returns and refunds by lines?
- `erp_returnable_lines()` puts the invoice currency's step on each line (`money_step`); `erp_return_build()` reads it there unless a caller passes one. It works in whole units, multiplies back at the end; its own rule that the last piece takes the rest then holds in yen.
- A refund by lines notes only quantities. `erp_order_refund_given()` works out what they came to as one return, so the rest is what is left. Exact for one earlier refund; after several, a yen can move between them.
- Shipping and surcharge lines with tax inside: `erp_order_charge_lines()`, net and tax whole, their sum the amount charged.

## The exports and the OSS report?
- `pg_order_line_charged_taxes()` follows the checkout: discount shares in hundredths, each rate's tax whole.
- The OSS report works out each line's tax and discount share in the order's currency, then shares the order's own figures in the shop's currency out by them (`pg_oss_order_in_base()`).

## Which places still count in hundredths?
- The places of issue #19916 are done: `whole-units-gift-card-credit-invoice.md`.
- Left, read in the code: a renewal's line split from its amount when no earlier line fits (`pg_subscription_renewal_known_figures()`), an expense's VAT (`includes/erp/expenses.php`) and its cash forecast, the home value of a foreign document in a yen shop (`erp_to_base()`), store credit taken back for points.
- Also a part return of a typed invoice whose unit price has a fraction (`erp_return_build()` then works in hundredths).
- A fraction typed on the panel is refused, a part refund in View Order too: `typed-whole-amounts.md`. The unit price of a hand-made ERP invoice stays as typed.

## What guards it?
- `tests/currency_step_test.php`: USD, EUR, KWD and JPY for each place, the callers, and no bare `round(…, 2)` on money in the nine files.
