---
name: order-line-empty-period-and-name
description: What an order prints for a recurring product without a Payment Period and for a product with only a SKU or only a name: no PHP warning, no lonely dash
module: order_view, widgets_catalog
---

## What adds a recurring line to its payment period's sums?
- `pg_order_view_period_add($periods, $period, $amount, $tax)` (`fn/order_view.php`), never `$payment_periods[$period]['subtotal'] += …`: the array starts with the known periods only, and a recurring product may be saved without a Payment Period. The bare `+=` wrote "Undefined array key" warnings into the log.
- It is called by My Account's order page, the Order Preview, the Order Receipt (both layouts each) and the plain text receipt of the order e-mail.
- The cart (`get_shopping_cart.php`) and Express Order (`get_express_order.php`) name an empty period "Unknown" before they add.

## What names a product where its SKU and its name stand side by side?
- `pg_product_pair_name($name, $short_description)` (`fn/widgets_catalog.php`): it leaves the dash out when one of the two is empty. Symptom: `ONLYNAME - ` as the title of a sold out notice, `- ONLYNAME - , 25.00` in the plain text receipt.
