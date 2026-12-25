---
name: my-account-cancelled-orders
description: Every way My Account is drawn lists the cancelled orders with their link (#20633): built-in, starter and generated layouts, the widget, the converter, a site's older layout file
module: layout_convert, widgets_account
---

## Which screens list a cancelled order?
- `get_my_account.php` gives every layout `$complete_orders`, `$canceled_orders` and `$incomplete_orders`. "Cancelled Orders", with number, date, total and View (no Reorder), stands between the complete and the incomplete ones in all three layout files: `includes/templates/my_account_system.php` (built-in), `includes/templates/my_account.php` (what a new custom layout starts from) and `data/backups/english_default/layouts/971.php` (starter content).
- Symptom (#20633): the last two never read `$canceled_orders`, so an order the shop cancelled left the buyer's list, and with it the way to what was refunded.
- The My Account widget has one list for complete and cancelled orders (`account.orders`, a "Cancelled" badge on the row); so do the starter layouts and the design templates, which place it.
- An order refunded in part and not cancelled keeps its status, so it stays under the complete ones.

## What does the converter make of the two blocks?
- Two `account.orders` lists, told apart by a condition on the row (`__order_is_cancelled` empty or not), each heading under its own widget flag: `has_complete_orders`, `has_cancelled_orders`. `has_orders` still means either.
- A layout that never reads `$canceled_orders` keeps one list of all orders under `has_orders`: split, its cancelled orders would be gone.

## What about a site that has its own layout file already?
- The file is the site's and is never written to. Nothing in the software tells an owner that a layout variable is new; "Regenerate layout" on the layout's code tab gives the current one, and the block can be copied from it.

Test: `tests/my_account_cancelled_orders_test.php`.

Related: docs/memory/commerce/my-account-hunt.md, docs/memory/designer/layout-type-converter-account-address.md, docs/memory/commerce/classic-order-page-kept-facts.md
