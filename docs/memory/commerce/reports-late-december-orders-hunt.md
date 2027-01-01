---
name: reports-late-december-orders-hunt
description: Bug hunt (2027-01-01) of the sums the reports make of orders refunded by lines, cancelled and restored, or standing on one shared invoice: how it was tried, what was fixed, clean, left
module: lead_touch
---

## How was it tried?
- A sandbox in Europe/Berlin, orders at the last and first seconds of November, December and January, in USD and EUR, tax of one and of mixed rates. Refunds, cancels, restores, invoices and returns by the program's own functions; about 900 figures read at once from every report.
- Three rules: cancelled and restored = never cancelled; several orders on one invoice = the same orders on an invoice each; a refund settled later = the same refund answered at once. Then sums worked out from the records.

## What was fixed? (#24047)
- Profitability and the margin on Edit Product: of the orders on one invoice, the last got the goods of all, a product read a margin of 100.4 % and another 22 %. The shop's total was right. `erp_profitability_item_costs()` reads the goods by the order of the invoice's line.
- Profit and loss with "Count orders without an invoice": the refund of a product's units came off every product, so one refunded whole stood with 0 units and 75.00 of revenue (`erp/erp-profit-report-rows.md`).
- Lead sources: a customer whose first order was credited in full on account was counted in no period, nor was the next order (`visitors/lead-sources-customer-rule.md`).

## What read clean? (confirmed 1, 2027-01-01)
- Cancelled and restored, once and twice, in nine states (plain, part refunded by lines or amount, discount, EUR, from the till, invoiced, returned, part paid by gift card): no figure moved, commissions and stock too. The hourly profit pass finds each step by itself.
- Shared against own invoice: about 150 random lives, one order paid through a service among them: equal; in EUR up to 4 cents, for one document is converted once and three are converted three times.
- Goals, Best sellers, Sales map, Order Report, `GET /reports/sales` with its groups, Tax Report, One-Stop Shop Report, VAT report, Aging, Customers Report, rhythm, commissions, sales by offer, recovered carts, the accountant's pack, the orders list behind the links.
- A pre-order of four, sent in parts, a waiting unit refunded, cancelled and restored: the Shipping Report's units, Profitability and Profit and loss agree at each step.

## What differs on purpose?
- The tax of an uninvoiced order falls by the refund's share of the order (VAT report's note, Profit and loss), the Tax Report's by the refunded lines: 3.94 against 4.00 where shipping has no tax. Once invoiced and returned both say 4.00.
- Goods credited on an unpaid order stay in product sales (`customer-value-return-invoices.md`).

## What was left?
- The Tax Report keeps the tax of goods credited on an unpaid order, the VAT report takes it off: issue #24052.
- Read in code only: ad conversions, the referral report. Not tried: a set with a kept part in the ERP reports (the Tax Report: `shop-new-year-untried-hunt.md`), the assistant asking by itself, a real payment service, MySQL.

Tests: `tests/coffee_roaster_month_test.php`, `tests/erp_profit_unsent_units_test.php`, `tests/customer_values_return_invoice_test.php`.

Related: docs/memory/commerce/one-sale-same-figures-hunt.md, docs/memory/commerce/order-money-at-every-door-hunt.md, docs/memory/erp/one-invoice-several-orders-hunt.md
