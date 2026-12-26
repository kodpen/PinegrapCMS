---
name: erp-profit-service-without-cost
description: Labour, services and digital products without a cost count with a cost of 0 and no "no cost known" mark in Profit and loss, an order's profit and Profitability; the one rule, the note, stored profits
---

## Which product counts as costing nothing when it has no cost?
- Architect (2026-12-25): one that neither ships nor tracks stock (`products.shippable` and `inventory` off): labour, a service, a download. Its cost is 0 and known, as a donation's already was; one with a cost is costed as any other.
- The one rule is `erp_profit_costless_kind()` (`includes/erp/profit_costless.php`): `donation`, `service` or ''. Every reader asks it through `erp_profit_costless_products()`; none reads the switches itself.
- Before, a repair's labour made every order Incomplete and called the profit overstated, for something nobody can put right in Stock and cost.

## What stays "no cost known"?
- Goods that ship or track stock, and a product deleted since: it tells nothing. A line typed by hand without a product never had the mark.
- A bundle is not asked for its own switches, only for its parts: a service in it counts 0 beside goods with a cost; goods without one leave the whole bundle unknown.
- A gift card has its own rule (`erp-profit-gift-card.md`).

## What tells a reseller of digital goods that a cost is missing?
- One line in Profit and loss, only when such lines exist: how many lines of services or digital products had no cost and count as 0. The workbook has a row for it, the API `zero_cost_lines`. Donations are not counted in it.

## What if the shipping or stock switch was changed after the sale?
- No line keeps the switches, so the product as it is today is asked. Goods without a cost turned into a service lose the mark; a service turned into goods gets it.

## How do profits already stored get right?
- They are worked out again once by the pass's rolling recheck: `erp_order_profit_basis()` takes "holds a service" as one more figure (`erp_order_profit_with_costless()`). Until then the Profit card shows the old state, an hour or so. Every other order keeps its basis.
- A cost given later: the order takes it on the next run and says "taken after the sale", as an Incomplete one does (`erp_order_profit_waiting_sql()` finds the orders whose line has no cost row; invoiced as a whole they are left alone). A bundle whose other parts were costed at an average is kept as it is.

## What does an invoiced order with a service do?
- Its service's sale move holds no cost, so the order is costed line by line, as with a donation (`erp-order-profit-donation.md`). In Profit and loss the goods of a bundle keep the cost their own moves recorded.

## What does Profitability do with such a line?
- It has no "no product cost known" mark, also beside goods that have it. Its break-even price stays a dash: a cost of 0 would make any price a gain (`erp-profitability-line-without-cost.md`). Edit Product's Performance card shows its margin.

Tests: `tests/erp_profit_service_without_cost_test.php`.

Related: docs/memory/erp/erp-profit-donation-cost.md, docs/memory/erp/erp-order-profit-donation.md, docs/memory/erp/erp-profit-report.md
