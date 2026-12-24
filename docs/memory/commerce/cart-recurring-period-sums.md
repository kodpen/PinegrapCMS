---
name: cart-recurring-period-sums
description: Which name a recurring charge without a Payment Period has in the cart and on Express Order, and how its amount is added to the period's sums
module: order_view
---

## Which period does a recurring product without a Payment Period count in?
- In the cart (`get_shopping_cart.php`) and on Express Order (`get_express_order.php`), classic page and custom layout: "Monthly". A schedule the customer sets and leaves empty: "Unknown". The sums stand beside that name.
- The amounts are added with `pg_order_view_period_add()` (`fn/order_view.php`), never with `+=` on a period that may not be in the list.

## Which period was missing from the list? (PR #19673)
- A posted Frequency that is not one of the store's periods. The submit is refused ("Frequency is required.") and the page is drawn with the posted word as the period.
- Symptom fixed: "Undefined array key" for `subtotal`, `tax` and, in a custom layout, `name`: there the amount stood beside a bare "Subtotal" (#18943). Now the row has its name in both layouts.
- An empty period alone never warned on these two pages: it is named before it is added.
- The code that drops unused periods keeps each one with `exists`, so no charge is lost.
- Test: `tests/cart_recurring_period_sums_test.php`.

## And the designed cart and Express Order?
- `pg_cart_payment_periods()` (`fn/widgets_cart.php`) builds its own list and has no such fault.
