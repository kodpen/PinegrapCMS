---
name: cart-without-lines
module: order_cart
description: An incomplete order without a line is no cart left behind: the one condition (pg_order_cart_lines_sql()), the figures, lists and reports that ask it, why GET /orders keeps it, why it is no EXISTS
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

## Do the reports ask it?
- `pg_order_report_where_carts()` and `api_reports_sales_where()` add it.
- Yes, whenever incomplete orders can be in them: the Order Report (its counts, rows, chart, average order, refunds and offers read one WHERE) and `GET /reports/sales?status=incomplete` (`orders` of the periods and totals). Money never moved: such an order counted 0. The number of carts fell and the average order over carts rose, to what the Orders list says (#19997).
- The sales report asks it only for `status=incomplete`; a report of placed orders runs the query it ran before.
- On 200,000 orders (80,000 incomplete): the sales report's 30 days 0.18 s before and 0.19 s with it, every order by month 1.1 s both; the Order Report over every order 3.4 s before, 3.9 s with it.

## Why does GET /orders still list such an order?
- It is a list of records a client walks and keeps, not a figure: left out, a cart the client knows would vanish from its walks once its last line is removed, and one that gets its first line after its page was read would be missed. `GET /orders/{id}` answers it with `items` empty.
- `empty_carts=exclude` leaves them out, of the rows and of `include_count` alike: the carts All Orders shows. The default is `include`, as before. Pinegrap AI asks with `exclude` wherever it reads or counts carts (`workspace/workspace-ai-read-site-orders.md`).
- Taking a line out moves no `last_modified_timestamp` (only an added product does), so `modified_since` does not tell that a cart was emptied; the route says so. Left on purpose: the stamp also times the left-cart mail and the retention of carts.

## Which readers do not ask it?
- Stricter already, they need a line not saved for later: the abandoned-order mail (`pg_abandoned_order_lines_sql()`), Recovered carts, the left-cart audience, the sales watch, a product's carts.

Related: docs/memory/commerce/orders-list-amount-column.md, docs/memory/ui/dashboard-list-links.md, docs/memory/platform/abandoned-carts-hunt.md
