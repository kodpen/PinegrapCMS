---
name: checkout-cart-and-order-next-page
description: The classic cart's next pages and the page after a placed order, when not set, deleted or in the Recycle Bin: the next live checkout step, the site's receipt page
module: checkout_next_page, payments
---

## What was the symptom?
- The cart, Express Order and Order Preview redirected to the stored name of their next page. In the Recycle Bin that is `pgbin_<id>_<name>`, which answers a visitor 410; a page deleted for good sent them to the home page, also after the order was placed (#17971).

## Where does Checkout in the cart go when its next page is missing?
- `pg_checkout_next_page_id()` has two steps for the cart: `shopping_cart_shipping` (the shipping address page) and `shopping_cart` (billing information). Missing means the same as in [[checkout-step-next-page]]: 0, deleted or binned.
- `pg_checkout_next_step_targets()`: the cart also looks for an express order page, after the step's page, or before it when the missing page was an express order page itself (`pg_checkout_page_is_express()`).
- An express order page found for a missing one is opened without `?ship_to_id=`: it takes every recipient itself.
- An express order page set on either next page still takes the whole cart, but only while it is live.
- The order preview page kept in the session is checked too, so `shipping_method.php` gets a live one from it.
- Nothing found: back to the cart with `pg_checkout_next_page_missing_message()`.

## Where does a placed order go?
- `pg_order_next_page_url()`: the checkout page's next page, else the site's receipt page (step `order`: a designed page with the `order_view` widget, else a classic Order Receipt page), with `?order_id=`. `submit_order.php` (both endings) and `pg_payment_return_receipt()` use it; PayTR's `merchant_ok_url` asks for the same page.
- A site with neither still sends the shopper to the home page; the receipt e-mail is sent as before.

## Which classic page is taken when there are several?
- `pg_checkout_classic_page_id()`: the first one outside the bin which the visitor may open, else the first one. The starter site keeps the receipt pages its e-mails are drawn from in a private folder.

## What still follows a stored page unchecked?
- `remove_item_from_cart.php`, which goes back to pages kept in the session.
- An offer's up-sell message shows no button when its page is gone: `apply_offers_to_cart()` hands the pages `upsell_action_page_id` 0 (#17971).

Tests: `tests/checkout_next_page_test.php`, `tests/checkout_cart_order_next_page_test.php`.
