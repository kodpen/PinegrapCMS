---
name: shop-off-classic-pages
description: Shop switched off: classic order pages draw nothing and their endpoints refuse (pg_shop_off()); what still works for a placed order or a started payment
module: shop_switch
---

## What do the classic shop pages do while the shop is off?
- Shop off: `ECOMMERCE` is not true (Site Settings › Features). `pg_shop_off()` (`includes/fn/shop_switch.php`) reads it.
- Order Form, Express Order, Shopping Cart, Catalog, Catalog Detail, Shipping Address and Arrival, Shipping Method, Billing Information and Order Preview draw nothing: each `get_*.php` returns '' first, before it reads settings, writes the session or prints a price. Only Express Order, Shopping Cart and Order Preview still name an order just placed (`cart-names-completed-order.md`). The rest of the page stays.

## What do the endpoints do?
- `pg_shop_off_refuse()` right after `init.php`, before the token check and `initialize_order()`: "E-commerce is not enabled on this site." with "Go back". In `order_form.php`, `express_order.php`, `shopping_cart.php`, `cart_action.php`, `catalog_detail.php`, `shipping_address_and_arrival.php`, `shipping_method.php`, `billing_information.php`, `order_preview.php`.
- Also in `remove_item_from_cart.php` (it opened an order when the session had none), `order_history_reorder.php`, `order_history_retrieve_order.php`.
- `add_to_cart()` (`add_to_cart.php`, the api.php action) answers the same sentence as a JSON error.
- A new endpoint that opens or fills a cart calls it too.

## What about a visitor coming back from a payment service?
- `express_order.php` and `order_preview.php` call `pg_shop_off_refuse_return()` for a return mode: the payment was started while the shop was on and may already be taken. An order still `incomplete` in the session is finished; an order the service's message completed leads to its receipt (`payment-return-after-message.md`); with neither the request is refused, as it would open a new, empty order.
- `init.php` lets go of a completed order only while the shop is on, so the helper does it here.

## What about a calendar event's Reserve?
- A reservation is always sold as the event's product, so `reserve_calendar_event.php` refuses it, the waiting list post too; an event without a product is never refused for the shop (it has no Reserve button, as before).
- No Reserve button and no "Tell me when a place frees" line: the classic event page, the event widget (`pg_sw_calendar_reserve_form_html()`, `pg_stock_notify_event_line()`). The classic calendar's dot reads as closed.

## Where are Reorder and Retrieve?
- My Account, the classic View Order page and the order view widget show a placed order while the shop is off, as long as the shop holds one (`shop-off-what-is-owed.md`), without Reorder and Retrieve (the widget's reorder link is empty) and without the carts My Account lists otherwise.
- The order view widget still draws the order this session has just completed and, in the receipt e-mail, the order it is sent for (`pg_shop_off_order_drawn()`). It leaves out Cancel, whose endpoint refuses (#18111). A layout a site saved before keeps its buttons, and the endpoint refuses.
- `cart_quote.php` and `reorder.php` answered "This link is not valid." with the shop off before this.

## What is not checked?
- The order receipt, the view order page and `payment_callback.php` (an order already placed), and a designed form with a fee (`form_payments.php` writes its own order). `cancel_order.php` refuses with the shop off; `order_invoice_print.php` asks `pg_shop_part_open('orders')`.

## Why?
- #17796, PR #17813: with the shop off the Order Form page took a product into an order and Express Order offered "Purchase Now". `tests/shop_off_classic_pages_test.php`.
- #17806: reorder, retrieve, Reserve and Remove still wrote an order.

Related: docs/memory/commerce/shop-off-what-is-owed.md, docs/memory/designer/catalog-binding-disabled-no-output.md, docs/memory/commerce/payment-return-after-message.md
