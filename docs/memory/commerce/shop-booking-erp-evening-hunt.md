---
name: shop-booking-erp-evening-hunt
description: Bug hunt over the shop, booking and ERP changes that landed in the evening of 2026-12-28, walked together (#23147): a limited pre-order in a cart link, the day of a line given back, a pre-order sent early; what read clean
---

## What was walked?
- On one sandbox: a cart link with a limited pre-order, a product from stock and one on offer; the order through the checkout with a code and free shipping; its invoice, a refunded return of the pre-order, then the cancellation. Three counter sales with returns.
- In code: bookings and events, agreed prices, on-account orders and the credit warning, exchanges, sending again, unit prices, and whether a merge joined two changes of one file badly (none did).

## What was wrong and is fixed?
- A cart link asked for 5 of a pre-order with 3 left: it said 5 and the cart then cut it. `pg_cart_quote_products()` reads what is left (`preorder_most`) and `pg_cart_quote_plan()` cuts to it, or leaves a full pre-order out as sold out (`preorder-limit.md`).
- View Order, Print Order, the member's order page and the order view widget still said "Pre-order, ships from …" on a line given back whole or of a cancelled order. `pg_order_lines_not_coming()` (`includes/fn/order_made_state.php`) names those lines. The receipt keeps the note: it says what was sold.
- Goods from stock refunded before sending beside a pre-order: the address counted as one that ships now, so it came to Pick waves and got its automatic label weeks early. Both ask now only for the lines with units left (`pg_order_line_left_sql()`, `includes/fn/order_list.php`, given to `pg_preorder_address_waits_sql()` as `$left`).

## Why does To ship not ask the same?
- The orders list's To ship, its menu count and the dashboard's lane still ask every line, so such an order stays listed there. Their SQL is as deep as SQLite's parser takes ("parser stack overflow" in `order_list_late_counts_test.php`), and it is ordered for speed (`to-ship-count-speed.md`): a step of its own.

## What read clean?
- The order's total, refund and what is left to give back were the same on View Order, Print Order, the member's page and the invoice; the stock came back once.
- A full pre-order is not offered in an exchange; an unpaid on-account order pays no exchange; a held deposit is not in the credit warning's figure.

## What was not walked live?
- A firm's order on account past its limit, bookings and events on their screens, a bank line in another currency.

Tests: `tests/cart_quotes_test.php`, `tests/order_preorder_notes_test.php`, `tests/preorder_to_ship_test.php`, `tests/preorder_address_wait_test.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/units-to-send.md
