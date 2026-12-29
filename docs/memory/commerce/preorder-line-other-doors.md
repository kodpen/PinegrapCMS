---
name: preorder-line-other-doors
description: Which doors that write order lines beside the site's checkout keep the day of a product's pre-order (marketplace import, counter, exchange, renewal, form fee), and when an imported line gets it
module: preorder, order_completion
---

## Which doors write a placed order's lines?
- Through `pg_order_complete_lines()`, which stores the day (`pg_preorder_line_store()`): the site's checkout, the counter sale and `POST /orders`, an exchange order and an order sent again, a subscription renewal, a form's fee.
- By itself: the marketplace import, `mp_order_write()` (`includes/api/outbound/orders.php`).

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/marketplace-order-import.md
