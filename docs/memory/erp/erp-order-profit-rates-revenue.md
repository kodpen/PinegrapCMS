---
name: erp-order-profit-rates-revenue
description: How the profit pass works out typed rates (payment, shipping, marketplace), revenue less a refund without tax, and an order charged in another currency
---

## How is each typed rate applied?
- Payment: the method's rate on `orders.total`, not on a marketplace order.
- Shipping: each method's rate on its recipients' part of `orders.shipping`, added up; one method takes the whole charge, several split it by their recipients' `ship_tos.shipping_cost` (`erp_allocate()`, input `shipping_costs`); the fixed part once per method.
- Before #10792 every method's percent was taken on the whole charge, so an order with two methods counted its shipping twice.
- Marketplace: per line the listing's `marketplace_product_map.commission` × the line's gross (price × quantity + `tax_total`), else the account's rate; source `estimate` when any line took the listing's rate.

## How is the revenue worked out?
- `erp_order_profit_revenue()`: `total + gift_card_discount − tax − charge tax`, less the refund without its tax. An invoiced order's revenue is its invoice's sum without tax.
- Charge tax: where shipping, surcharge and instalment charge hold tax (`erp_shipping_taxed()`, everywhere but the US unless set), the part the invoice takes out of them (`erp_order_profit_charge_tax()`). Before #20530 it counted as income: 14.53 on a shipping charge of 77.70. Such orders carry `has_charge_tax` in their `basis`, so the hourly pass works the older ones out again.
- `refunded_amount` is money paid back, tax included: it comes off as `refunded_amount` × revenue / (total + gift card), with `round()`, capped at the gross. A full refund leaves 0. With return invoices: `erp-order-profit-returns.md`.
- `refunded_amount` holds payment money alone, so every profit read takes `erp_profit_given_back_sql()` under that name: with the part a return gave back to a gift card or as store credit (`return_gift_card` rows). Before #24269 an order a card had paid kept its whole revenue after its goods came back. Stored rows follow by their `basis`.
- Before #10792 the refund came off whole, so a fully refunded order showed its tax as a negative revenue and landed in "Sold at a loss".

## How is an order charged in another currency worked out?
- Its rows stay in `orders.charged_currency` (architect's rule, `erp-order-profit-record.md`). Product costs and a rate's fixed part are kept in the base, so the pass takes them at the order's `charged_rate` (`erp_order_profit_from_base()`, a line's total, not its unit). No rate known: no product cost, `incomplete`.
- Every reader (Profit card, order list, Profitability, its workbook, the bell, Edit Product's Performance card, the API) shows and adds base units: it selects `pg_order_card_rate_select_sql()` and passes the row through `erp_order_profit_in_base()`. A new reader does the same.
- Such an order's `basis` starts with `c` (`ERP_ORDER_PROFIT_CHARGED_BASIS`): its kept `item:` rows are in its own currency; without it they were written in the base before the currency was filled and are worked out again.
- Before #17658 base costs were taken off a revenue in another currency, and lira were added up as dollars in Profitability.

## Where is it tested?
- `tests/erp_order_profit_test.php`: `test_erp_order_profit_refund`, `_full_refund_leaves_no_revenue`, `_shipping_rate_on_each_methods_part`; `tests/erp_order_profit_currency_test.php`.
