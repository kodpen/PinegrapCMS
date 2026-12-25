---
name: checkout-cart-and-order-next-page
description: Classic cart, placed order and the cart's Remove link: where they go when the next page is not set, deleted or in the Recycle Bin (next live step, receipt page, cart)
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

## Where does the cart's Remove link go? (`remove_item_from_cart.php`)
- Off the shipping method step, when the removed line was its recipient's last: `pg_cart_remove_next_page()` picks from the pages kept in the session. The next recipient's address page; the express order page while it is live; billing information; order preview once billing is complete. A missing one is found with `pg_checkout_next_page_id()` as above. An empty cart, or no such page on the site: `pg_sw_cart_url()`, the home page only on a shop without a cart or express order page.
- From every other place it goes back to the page the link stood on (`send_to`). `pg_cart_remove_back_path()` sends the shopper to the cart instead when the cart (or express order) page kept in the session is missing and `send_to` names no page. Before, both followed the stored name: 410 for a binned page, the home page for a deleted one (#17971).
- Left: a shipping method page binned while the shopper stands on it with more lines for the same recipient; the session does not keep that page.

## Has an offer's up-sell message a button when its page is gone?
- No: `apply_offers_to_cart()` hands the pages `upsell_action_page_id` 0 (#17971).

Tests: `tests/checkout_next_page_test.php`, `tests/checkout_cart_order_next_page_test.php`, `tests/cart_remove_next_page_test.php`.
