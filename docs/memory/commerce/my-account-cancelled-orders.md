---
name: my-account-cancelled-orders
description: Every way My Account is drawn lists the cancelled orders with their link (#20633): built-in and generated layouts, the block under a site's own layout file, the widget, the converter
module: my_account_orders, layout_convert, widgets_account
---

## Which screens list a cancelled order?
- `get_my_account.php` gives every layout `$complete_orders`, `$canceled_orders` and `$incomplete_orders`. "Cancelled Orders" has number, date, total and View, no Reorder.
- The built-in layout (`includes/templates/my_account_system.php`) prints it with `pg_my_account_cancelled_block()` (`includes/fn/my_account_orders.php`); `includes/templates/my_account.php`, what a new custom layout starts from, has the block in its own markup. Both between the complete and the incomplete orders.
- Symptom (#20633): the custom template and the starter content's layout (`english_default/layouts/971.php`) never read `$canceled_orders`, so an order the shop cancelled left the buyer's list, and with it the way to what was refunded.
- The My Account widget has one list for complete and cancelled orders (`account.orders`, a "Cancelled" badge on the row); so do the starter layouts and the design templates, which place it.
- An order refunded in part and not cancelled keeps its status, so it stays under the complete ones.

## What does the converter make of the two blocks?
- Two `account.orders` lists, told apart by a condition on the row (`__order_is_cancelled` empty or not), each heading under its own widget flag: `has_complete_orders`, `has_cancelled_orders`. `has_orders` still means either.
- A layout that never reads `$canceled_orders` keeps one list of all orders under `has_orders`: split, its cancelled orders would be gone.

## What about a site's own layout file, the starter content's too?
- The file is never written to, and the shipped starter layout is not rewritten either: `get_my_account()` prints the built-in block under the layout's output (`pg_my_account_cancelled_under()`), as the returns stand under a custom order page (order-returns-classic-view.md).
- Only when the buyer has a cancelled order, and never in a page drawn as an e-mail. A buyer without one gets the page byte for byte as before.
- A layout file whose text names `$canceled_orders` gets nothing added: it lists them itself. A comment counts, so `<?php // $canceled_orders ?>` in the layout is how an owner says no.
- The converter reads the layout file alone: a file without the variable becomes the widget's one list, which holds the cancelled orders anyway.

Test: `tests/my_account_cancelled_orders_test.php`.

Related: docs/memory/commerce/my-account-hunt.md, docs/memory/designer/layout-type-converter-account-address.md, docs/memory/commerce/classic-order-page-kept-facts.md
