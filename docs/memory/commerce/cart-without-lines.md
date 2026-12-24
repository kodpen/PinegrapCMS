---
name: cart-without-lines
module: order_cart
description: An incomplete order without a line is no cart left behind: the one condition (pg_order_cart_lines_sql()), the figures and lists that ask it, the readers that do not, why it is no EXISTS
---

## Is an incomplete order without a line a cart?
- No. `initialize_order()` opens the order before a refused "Add to cart" is checked, so one script pressing the button without choosing an option left an empty order on every press; the dashboard said so many "left without ordering" and the Orders list showed them at 0 (#19140).
- Architect (2026-12-24): such an order is left out of the figures and of the Orders list. Nothing is deleted and no order is opened differently: the shopper's next product goes onto the same order.

## Where is the condition?
- `pg_order_cart_lines_sql()` in `includes/fn/order_cart.php`: placed, or holding a line. Any line counts, one saved for later too: that shopper did put something in.
- The Orders list asks it over every status (`pg_order_page_list_filter()`, its `where`), so Incomplete, Any, the quick filters' counts, "hidden by the filters", Summary and the exports read the same orders.
- The figures: the pipeline card's Carts box and "N left without ordering", the greeting's "N baskets", the Orders widget's Carts half (`widget_8.php`).
- Written as one line's id `IS NOT NULL`, not `EXISTS`: on 200,000 orders MariaDB 10.11 answered an `EXISTS` inside the `OR` by reading all of `order_items` first (the widget's 50 newest carts 0.5 ms before, 85 ms with it, 1 ms this way). Every plan keeps `orders.order_date` and looks lines up by `order_items.order_id`.
- Tests: `tests/order_cart_test.php`.

## Which readers do not ask it?
- Stricter already, they need a line not saved for later: the abandoned-order mail (`pg_abandoned_order_lines_sql()`), Recovered carts, the left-cart audience, the sales watch, a product's carts.
- Raw data, unchanged: `GET /orders`, `GET /reports/sales` and the Order Reports when they are asked for incomplete orders.

Related: docs/memory/commerce/orders-list-amount-column.md, docs/memory/ui/dashboard-list-links.md, docs/memory/platform/abandoned-carts-hunt.md
