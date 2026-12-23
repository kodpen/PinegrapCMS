---
name: order-line-empty-period-and-name
description: What an order prints for a recurring product without a Payment Period and for a product with only a SKU or only a name: no PHP warning, no lonely dash
module: order_view, widgets_catalog, order_page_facts
---

## What adds a recurring line to its payment period's sums?
- `pg_order_view_period_add($periods, $period, $amount, $tax)` (`fn/order_view.php`), never `$payment_periods[$period]['subtotal'] += …`: the array starts with the known periods only, and a recurring product may be saved without a Payment Period. The bare `+=` wrote "Undefined array key" warnings into the log.
- It is called by My Account's order page, the Order Preview, the Order Receipt (both layouts each) and the plain text receipt of the order e-mail.
- The cart (`get_shopping_cart.php`) and Express Order (`get_express_order.php`) name an empty period "Unknown" before they add, and their list starts with an "Unknown" entry: no warning there, although #18943 names their lines too (read in the code).

## What names a product where its SKU and its name stand side by side?
- `pg_product_pair_name($name, $short_description)` (`fn/widgets_catalog.php`): it leaves the dash out when one of the two is empty. Symptom: `ONLYNAME - ` as the title of a sold out notice, `- ONLYNAME - , 25.00` in the plain text receipt.
- Callers of an order's texts: the plain text receipt, the sold out notices (`order_completion.php`, `bundles.php`), All Commissions, All Commission Profiles and Edit Recurring Commission Profile (`commission_list.php`).

## What joins the parts of a line in the plain text receipt?
- `pg_order_receipt_plain_parts($parts)` (`fn/order_page_facts.php`): joins with ", " and leaves an empty part out with its comma, so a recurring line without a period reads `- SKU - Name, 1 x $25.00 = $25.00`. An event's and a pre-order's words follow the name through `pg_product_pair_name()`. A nameless period's sums read "Subtotal", "Tax", "Total" without a leading space.

## What was left? (PR #19268)
- The quick add list of the cart and Express Order (`get_shopping_cart.php`, `get_express_order.php`, `pg_widget_cart` in `widgets_cart.php`) still prints `SKU - ` for a product without a name: #19281.
