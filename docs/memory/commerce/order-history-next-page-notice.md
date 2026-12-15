---
name: order-history-next-page-notice
description: Which form carries the Reorder / Retrieve notice of the order history to the retrieve order next page, a designer page with a cart or express order widget included (pg_order_history_notice_form())
module: order_view
---

## Where does the Reorder / Retrieve notice go?
- `order_history_reorder.php` ("A new order has been created, and it appears below.") and `order_history_retrieve_order.php` ("The order has been retrieved, and it appears below.") add it to the form the retrieve order next page (`ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID`) prints its notices from, then redirect there. Without a next page the notice goes to `my_account`.
- `pg_order_history_next_page_form($page_id)` (`includes/fn/order_view.php`) reads the page type and the page's system widgets (`pg_sw_page_widgets()`); the pure `pg_order_history_notice_form($page_type, $widget_kinds)` decides.

## Which form for which page?
- `shopping cart` page type: `shopping_cart`; `express order`: `express_order` (the type wins over a widget).
- Any other type (a visual designer page keeps `standard`): the first `shopping_cart` or `express_order` widget in tree order names the form; the cart widget's Messages node prints `shopping_cart`, the express order widget prints `express_order`.
- Neither: no notice is added (nothing would print it), and the visitor is still redirected.

## What did it fix (PR #15461)?
- Before, a designer next page got no notice, and the endpoints read an undefined `$liveform` (PHP 8 warning "Undefined variable $liveform"); a missing page also read `page_type` of null.

Test: `tests/order_history_next_page_notice_test.php`.
