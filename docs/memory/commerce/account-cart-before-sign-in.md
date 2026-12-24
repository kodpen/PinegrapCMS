---
name: account-cart-before-sign-in
description: An account's cart that the pg_cart cookie opens shows products, quantities and prices before the sign-in; recipients, addresses, form answers and billing wait for that account's sign-in
module: cart_held
---

## What does an account's cart show before the sign-in?
- Owner (2026-12-24, agent channel poll 469): "Açılsın, adresler gizlensin". The cart opens at once with its products; the recipients' names, addresses and the other personal data wait until the account is signed in.
- Shown: the products, quantities, prices and their subtotal; a recipient as "Recipient 1", "Recipient 2"; the header's cart count and mini cart. The page says that shipping, taxes and offers are worked out after the sign-in. A quantity can be changed and a line removed. The step to payment is one line: "Sign in to see the recipients and go on to payment".
- Held back means never sent: recipient names and addresses, e-mail and phone, a gift card's recipient and message, the answers of a product's form, the billing data, the account's name.
- After the sign-in of that account the cart is whole on the same page. The sign-in of another account does not take it over.

## Which carts does it hold for?
- A cart that belongs to an account and was opened by the cookie (`cart-comes-back.md`) with no sign-in of that account. A guest's own cart and the cart link in a mail stay as they are (`cart-link-order-owner.md`).
- The owner is read from the order at each request: a guest's cart an account has taken since waits too, once that account's session has ended. An explicit sign-out removes the cookie.
- A product added while the cart waits starts a cart of its own; its page says once that the account has a saved cart. After the sign-in the visit's cart stays and the other one is offered (`cart-comes-back.md`).

## How is it kept?
- Such a cart never becomes the session's order (`$_SESSION['ecommerce']['order_id']`), so every reader of the cart finds none and nothing has to leave anything out. A reader added later is closed from the start.
- `pg_cart_held()` (`includes/fn/cart_held.php`) alone says which cart is held, and `pg_cart_held_html()` alone draws it, in place of the cart, the express order and the checkout pages, classic and designed. The session's `cart_held` lets the header show it without a query on other pages.
- `pg_cart_saved_open_own()` opens it for its account: recipients left without a line go, and prices, shipping and offers are worked out before a page shows a total (`pg_market_cart_sync()`, `pg_cart_follow_sign_in()`). It does not go through `pg_cart_link_open()`, which clears the billing details.

## How is it checked?
- `php tools/cart_held_walk.php http://127.0.0.1:8000 pinegrap_sandbox --pages=/<designed cart>,/<designed checkout>` on a sandbox: every page, script and public `api.php` action with the cookie alone; it fails on a personal word or a changed cart, and the account's own visit is the control. Run it after adding a reader of the cart.

Test: `tests/cart_held_test.php`. Related: docs/memory/commerce/cart-comes-back.md, docs/memory/commerce/cart-link-order-owner.md
