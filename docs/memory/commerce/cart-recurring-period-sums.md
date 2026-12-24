---
name: cart-recurring-period-sums
description: Which name a recurring charge without a Payment Period has in the cart and on Express Order, and how its amount is added to the period's sums
module: order_view
---

## Which period does a recurring product without a Payment Period count in?
- In the cart (`get_shopping_cart.php`) and on Express Order (`get_express_order.php`), classic page and custom layout: "Monthly". A schedule the customer sets and leaves empty: "Unknown". The sums stand beside that name.
- The amounts are added with `pg_order_view_period_add()` (`fn/order_view.php`), never with `+=` on a period that may not be in the list.
