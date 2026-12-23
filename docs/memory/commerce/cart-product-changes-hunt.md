---
name: cart-product-changes-hunt
description: Bug hunt of a product that changes while in the cart (2026-12-22, #18226): taken off sale, minimum quantity, required product, shippable, offers after a removed line, a payment's return
module: cart_product_changes
---

## What does the shopper read when a product in the cart was taken off sale?
- "We are sorry, … has been removed from your order because it is not currently available.", once per product, on the next cart or checkout page (a saved cart's link too). Before, `update_order_item_prices()` dropped the line without a word.
- The pricing often runs in a request that shows no page (add to cart, remove link, `cart_action.php`), so it keeps the name in the session per order (`pg_cart_gone_line_keep()`). `check_quantity()`, the first check of every cart and checkout page, takes gone lines off itself and prints the kept names (`pg_cart_gone_line_notices()`).

## What does the shopper read when a price changed?
- "The price of … has changed from … to ….", up or down, once, on the next cart or checkout page that runs `check_quantity()`. `update_order_item_prices()` compares the line with the new price (`pg_cart_line_price_moved()`) and keeps the move in the session; a price that came back is not told.
- Silent on purpose: a line saved for later, another market, currency or account since the last pricing (`pg_cart_priced_as()`), a member's agreed price on a line just added. Not covered: a line an offer lowered, the order preview, a market cart opened by its link.

## What else does pricing the cart bring up to date?
- A line without a recipient whose product ships now gets one ("myself"), its shipping to be chosen again (`pg_cart_line_give_recipient()`). Before, the order was placed with no address and no shipping.
- A line whose product no longer ships leaves its recipient: `cart-line-no-longer-ships.md`.
- `order_items.product_name` takes the product's current item code; it kept the code of the day it was added.

## What happens when the submit changes the cart?
- `submit_order.php` prices the cart and weighs the offers again before it sends the shopper back with a notice, also when the stock could not be held. The order preview page prices nothing: before, the order discount and gifts of the old cart stayed on what was left (10% of 514.90 made a 14.95 product free on the next submit).
- `check_quantity()` works a complete recipient's shipping out again for a quantity it changes; the old quantity's shipping stayed.
- A required product that is deleted, off sale or sold out holds the order with "Sorry, … cannot be ordered now, because it requires a product that is not currently available." (`pg_required_product_add()`, submit and classic cart). Before, every submit said it had been added and the order never went through. A line just taken off requires nothing.

## What does a payment's return check?
- Not whether a product is still on sale, its quantity limits or its required product: the order completes as it was submitted. Before, the return took the line off and sent the shopper back, and the service's message then refused the order too (its lines no longer made the kept subtotal, `order-completion-from-payment.md`): paid, no order.
- Nor stock and event places (`paid-order-stock-gone.md`, #18222).

## What does the designed cart's "Proceed to Checkout" check?
- Quantity limits, stock and event places (`cart_action.php`), as the classic cart does; a cut or removed line keeps the visitor on the cart. Before, a product sold out while the cart was open went through every step up to the payment.

## What read clean?
- A price changed after the cart was drawn: the order is charged what the page showed; a higher total is refused with "the total has changed". Tax is worked out at each submit. An ended offer: `offer-use-at-submit.md`.
- Reorder, cart quotes and the reorder link leave out what cannot be sold and say so. Bundles are checked against one stock pool, holds are placed per product.

Tests: `tests/cart_product_changes_test.php`, `tests/cart_action_checkout_checks_test.php`.
