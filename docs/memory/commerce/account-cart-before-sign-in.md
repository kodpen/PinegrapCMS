---
name: account-cart-before-sign-in
description: An account's cart that the pg_cart cookie opens shows products, quantities and prices before the sign-in; recipients, addresses, form answers and billing wait for that account's sign-in
module: cart_saved
---

## What does an account's cart show before the sign-in?
- Owner (2026-12-24, agent channel poll 469): "Açılsın, adresler gizlensin". The cart opens at once with its products; the recipients' names, addresses and the other personal data wait until the account is signed in.
- Shown: the products, quantities, prices and their subtotal; a recipient as "Recipient 1", "Recipient 2". A quantity can be changed and a line removed. The step to payment is one line: "Sign in to see the recipients and go on to payment".
- Held back means never sent: recipient names and addresses, e-mail and phone, a gift card's recipient and message, the answers of a product's form, the billing data, the account's name.
- After the sign-in of that account the cart is whole on the same page. The sign-in of another account does not take it over.

## Which carts does it hold for?
- A cart that belongs to an account and was opened by the cookie (`cart-comes-back.md`) with no sign-in of that account. A guest's own cart and the cart link in a mail stay as they are (`cart-link-order-owner.md`).

## How is it kept?
- Such a cart never becomes the session's order (`$_SESSION['ecommerce']['order_id']`), so every reader of the cart finds none and nothing has to leave anything out. A reader added later is closed from the start.
- `pg_cart_held()` (`includes/fn/cart_held.php`) alone says which cart is held, and `pg_cart_held_html()` alone draws it, in place of the cart, the express order and the checkout pages, classic and designed.

Test: `tests/cart_held_test.php`. Related: docs/memory/commerce/cart-comes-back.md, docs/memory/commerce/cart-link-order-owner.md
