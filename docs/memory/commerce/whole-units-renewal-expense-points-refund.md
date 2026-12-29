---
name: whole-units-renewal-expense-points-refund
description: A renewal's split, an expense's VAT, the cash forecast, points as credit, a typed part refund and a part return count in the currency's smallest unit
module: subscription_renewal, store_credit_points, order_currency, returns
---

## Which smallest unit do a renewal's split, an expense's VAT, the cash forecast, points as store credit, a typed part refund and a part return of a typed price count in?
- The one of the money's own currency (PR #20165): whole units for yen, won and Chilean peso, hundredths for every other currency, Kuwaiti dinar included. A document's or subscription's currency goes through `pg_currency_minor_step()`, the shop's through `pg_shop_money_step()`.
- A figure that is itself in hundredths (typed so, or charged so before) keeps them: `pg_money_step_kept()`. Nothing already booked is written again.

## A renewal's line split from its amount?
- With today's price known, `pg_subscription_renewal_known_figures()` was whole already.
- Without it, `pg_subscription_renewal_figures()` moves the first order's line to the amount: 2,370 yen at 10% was 2,154.45 and 215.55, it is 2,154 and 216. The total stays.
- Several pieces: the unit price is the lowest one that covers the amount without its tax, and what they come to above it is the order's discount (`pg_subscription_figures_of_net()`): 10.00 over 3 pieces is 3 x 3.34 less 0.02, tax 0. Before, the rest stood as tax on a tax-exempt order, 100 yen over 150 pieces had a price of 0, and an amount smaller than the pieces held the renewal back. The ERP invoice of such an order adds up.

## An expense's VAT?
- `erp_expense_figures(…, $step)`: 1,999 yen with 10% in it is 1,817 and 182. A tax typed from the receipt stands; it may differ from the rate's by two yen at least, as by two cents elsewhere.
- The form's preview (`figures()` in `add_erp_expense.php`) works alike and follows the Currency box; it and the invoice editor read `data-currency-steps` (`erp_invoice_form_currency_steps()`).
- The cash forecast counts a repeating expense as its repeat will book it (`erp_cash_forecast_expense_gross()`).

## Reward points turned into store credit, and taken back?
- A conversion gives whole yen and spends only the points they need (1,000 points at 3 to the yen: 333 yen for 999 points); the fewest points shown on My Account are those of one yen.
- A take-back is rounded up to the whole yen, as it is to the hundredth elsewhere. While one of the customer's points cards has a fraction, given before, it counts in hundredths.

## A part refund typed with a fraction?
- 1,200.50 yen is refused with the sentence that names the currency (`typed-whole-amounts.md`). View Order and View Return ask it as panel boxes; `pg_return_refund_fraction_refusal()` asks it in `pg_return_refund()`, in `POST /returns/{id}` (422, `amount`, the dry run too) and for the assistant's change, at the proposal already.
- An order with a fraction left to refund takes one, so that it can be given back whole. So does a return whose suggested amount has one: one of two pieces at 1,000.50 yen on an order of 2,001 was offered by View Return and then refused.

## A part return of an invoice with a typed price of 333.33 yen?
- `erp_return_build()` works in whole units as soon as the line's amounts are whole; the unit price stays as typed and price x quantity is rounded once. The last piece takes the rest.

## Tests?
- `tests/erp_expense_form_draw_test.php` draws the whole expense form.
- `tests/currency_step_test.php`: USD, EUR, KWD and JPY for each place; the preview runs there under Node beside the server's figures.

Related: docs/memory/commerce/order-part-whole-units.md, docs/memory/commerce/whole-units-gift-card-credit-invoice.md
