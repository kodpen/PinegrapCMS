---
name: coffee-roaster-month-hunt
description: Bug hunt of a small coffee roaster's month (2026-12-25, #20530): grinds, subscriptions, cafés on account, a coffee that runs out, what each coffee brought in; fixed, clean, left
module: subscriptions_account
---
## Which story was walked?
- A sandbox in Portugal (euro, 23 % tax) with a clock moved over 31 days, the ERP on: bags with a grind, a subscription every two weeks and a monthly set of two coffees, a café with its own prices that puts orders on the account, a sample pack (a set), a coffee that runs out before a renewal and comes back, the month's reports. Payments by a stand-in answer.

## What was fixed?
- **Profitability gave every coffee of an invoiced order one margin.** The order's cost of goods is one row (`invoice:<id>`) and was shared by what the lines sold for: coffees at 52 % and 39 % both read 58 %. The break-even price, the "Sold at a loss" bell and the margin on Edit Product followed. Each line now takes the stock moves of its own invoice line (`erp_profitability_item_costs()`); nothing stored changed, so past months are right at once.
- **An order's profit counted the tax inside the shipping charge as income**, in every shop whose charges hold tax (all but the US): 384.10 where the invoice says 369.57 without tax (`erp-order-profit-rates-revenue.md`). The hourly pass works the older orders out again.
- **Reorder on a renewal's order started a second subscription without a word.** The renewals stand in the order history beside the other orders. The cart now says "You already have a subscription to …" (`pg_subscription_running_names()`: active, payment due or paused).

## What read clean?
- The grind on the first order, on each renewal, on View Order and the printed order.
- A renewal's order, stock, ERP invoice, automatic receipt and till; a set renewed monthly takes its parts.
- A renewal without stock: the bell, "Taken from stock: 0 of 1", and the unit given to it when the coffee came in, before the rest went on sale.
- The café's prices on the page, in the cart and on the invoice; the credit left at the checkout; the due date; aging and the ERP dashboard.
- Profit and loss: By product and By account against the invoices.

## What was left?
- #20545 one invoice for a customer's orders of a month. #20546 another coffee, quantity or grind (one delivery is skipped: `subscriptions-skip.md`). #20547 green coffee turned into roasted bags. #20548 a review asked with every renewal.
- Until #20547: the bags' cost is typed under Stock and cost, "Opening costs", and may be typed again while the product has no purchase.
- Profit and loss's note "about … without tax" of orders without an invoice still holds the tax inside their shipping; with "Count orders without an invoice" on, the figures are right.
- A refund lowers the revenue of every line of its order in Profitability, not of the returned product alone.
- A café that pays a subscription by card moves to the list price after the notice (`subscriptions-price-notice.md`).

## What was not walked?
- Green coffee bought in dollars (`erp/importer-quarter-hunt.md`), a refused card, My Account's subscriptions on a designed page, a real payment service and mail server.

Tests: `tests/coffee_roaster_month_test.php`.

Related: docs/memory/commerce/monthly-box-year-hunt.md, docs/memory/erp/erp-order-profit-profitability.md
