---
name: prices-with-tax-papers
description: "Prices include tax" (plan shop-prices-with-tax) on a placed order's papers: receipt, mail, View Order, widgets, the panel's order, list, export and returns follow the order's mark
module: cart_tax_inside
---

## Which rule do an order's papers follow?
- The order's own mark, `orders.prices_include_tax`, never the setting: an order placed before the setting was turned reads as it did, in both directions.
- One order: `pg_order_include_tax($order_id)`, or the column of an orders row already read. An export reads the column with its orders in the one query, not once an order.

## What does a paper say where the prices hold the tax?
- "Tax: $21.10 included", and a total it is not added to: `pg_order_tax_words($include, $tax, $amount)`, the amount written the paper's own way (HTML or plain text). In the narrow totals table of the classic pages `pg_order_tax_words_html()` keeps it on one line.
- A tax of 0 (a buyer who paid none) prints as the plain amount. "of tax taken out" is said on an open cart only: which lines it was taken from is kept in the session, not on the order.
- The papers: the receipt page, its mail and plain text, My Account's View Order (its open carts too), the designed order page (`__order_tax`), the printed order summary (`order_invoice_print.php`), the panel's View Order and Print. The orders list prints no tax, only the total.

## How does the export tell such an order?
- A last column `prices_include_tax` (yes / no) in the orders' rows, only when an order of the file holds its tax: every other file keeps its columns. A line's tax after the order discount is worked out by the order's rule and the lines add up to `tax`.

## What does a returned piece give back?
- Its share of what was paid, its tax inside: `pg_return_refund_estimate()` takes the mark as its last argument and then adds no tax. The pieces of a line and the lines of an order add up to what was paid, in whole units in a currency without decimals.

## What does not follow the mark yet?
- With the ERP on, a refund by lines and a return's proposed amount come from the ERP's own lines (`erp_order_lines()`), which add the tax until the ERP follows (PT5). So does the Paraşüt workbook of the orders list (`edit_orders.php`), which asks in its dialog whether prices hold the tax, once for all its orders.

## Tests?
- `tests/order_papers_tax_inside_test.php`: the words, returns in five countries under both rules, that every paper asks the order.

Related: docs/memory/commerce/prices-with-tax-cart.md, docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/order-returns.md
