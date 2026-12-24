---
name: cart-order-creation
description: When the visitor's order row is created (first real cart write, never a page view), why the designer cart and express order widgets create none on view, and which page they record as the cart page.
---

## When is a visitor's order row created?
- `initialize_order()` (`includes/fn/ecommerce.php`) inserts an `incomplete` row into `orders` when the session has no `$_SESSION['ecommerce']['order_id']`; with one it only rebinds `user_id` / `contact_id` to a visitor who signed in since. A visit without a cart first gets back the one the visitor left (`cart-comes-back.md`).
- Only real writes call it: `cart_action.php` (designer cart forms), `add_to_cart.php`, `catalog_detail.php`, `order_form.php`, `shopping_cart.php`, `express_order.php`, `shipping_method.php`, `reserve_calendar_event.php` and the other checkout POST handlers. The legacy cart and express order views (`get_shopping_cart.php`, `get_express_order.php`) never call it.

## What do the designer cart and express order widgets do?
- `_render_system_widget_shopping_cart()` and `_render_system_widget_express_order()` (`includes/fn/widgets_cart.php`) call `initialize_order()` only when the session already holds an order: `!empty($_SESSION['ecommerce']['order_id'])`.
- The saved-cart link (`?r=CODE`, `_eo_restore_cart_from_reference_code()`) runs first, so a restored cart is the order brought up to date.
- Without an order both widgets show their empty cart (the cart's empty message, the express order's "Your cart is empty"); every order query in them is guarded by `$order_id > 0`. Pricing, offers and stock checks still run, as on the legacy cart.

## What was the symptom before PR #492?
- Each render called `initialize_order()` unconditionally, so every open of a designer cart or checkout page (/sepet, /odeme) without a session order wrote an empty `incomplete` order: no items, no buyer. Bots and other cookieless clients get a new session per request, so each of their hits left one row (dev.pinegrap.com orders 430-437, 2026-10-16). Signed-in visitors with an empty cart got one too, with their `user_id`.
- Rows already written stay; the fix deletes nothing.

Test: `tests/cart_widget_no_order_test.php`. Related: docs/memory/commerce/order-reference-code-link.md, docs/memory/commerce/cart-express-order-warnings.md

## Which page does a cart widget record as the visitor's cart page?
- The shopping cart widget writes `$_SESSION['ecommerce']['shopping_cart_page_id']`, the express order widget `express_order_page_id`; each clears the other. `pg_sw_cart_url()` (the cart link) and `remove_item_from_cart.php` read them.
- The id is `_pg_cart_widget_page_id()`: the page `$_GET['page']` names, else `pg_rendered_page()`. The home page at the site root has no name in the address.
- Before #5140 the shopping cart widget had no fallback: a cart on the home page was never recorded, and the cart link kept leading to an express order page seen earlier. The express order widget already had it.
