---
name: cart-comes-back
description: A cart is still there after the visit ends: the pg_cart cookie (30 days), a signed-in customer's newest open cart on every device, "You have a saved cart"; when it opens and what is no saved cart
module: cart_saved
---

## What happens to a cart when the visit ends?
- Owner (2026-12-24, agent channel poll 452): the browser keeps the cart's reference for 30 days in a necessary cookie, without a setting; a signed-in customer finds the account's newest open cart on every device; it opens by the cart link's rules (`cart-link-order-owner.md`); a cart of this visit is never replaced and carts are never joined. Sharing a cart and handing it to another person stay as they are.
- Before (#19181), the order id stood only in the PHP session: the next morning, after "session expired" or on a second device, the cart was empty without a word.

## Which function opens it?
- `pg_cart_saved_open()` (`includes/fn/cart_saved.php`) alone, and only for a visit without a cart: the cookie's cart first, else the account's newest, for 30 days since it was last changed (`pg_cart_saved_after_write()` moves `last_modified_timestamp`).
- A guest's cart opens through `pg_cart_link_open()`, as `retrieve_order()` does; an account's opens for that account alone (`pg_cart_saved_open_own()`) and waits for its sign-in until then (`account-cart-before-sign-in.md`); a cart recovery touch is not marked "clicked", as no link was followed.
- On a cart or express order page, `pg_cart_saved_on_page()`: called by `pg_cart_link_note_add()` (designed) and `pg_cart_take_session_offer_code()` (classic). It also renews the cookie and offers the account's other open cart in one line with that cart's `?r=` link.
- Before the first write of a visit, from `initialize_order()`, only in the scripts of `pg_cart_saved_script_fills()`. A checkout's script is not among them: one sent again after the order was placed would take the payment for an older cart.
- Every other page reads the session only: the header shows the cart once a cart page or an add has opened it, cached pages stay cacheable, and a robot or plain visit costs no query and writes no row.

## What does the cookie hold?
- `pg_cart`: the order's id and a mark (`pg_cart_saved_mark()`), an HMAC with the site's `ENCRYPTION_KEY` over the id, the reference and the owner; never the reference, which opens the cart's link. The first form (reference and hash) is exchanged on the next cart page (`pg_cart_saved_kept()`); HttpOnly, Lax, Secure on https, path of the site. A cart another account has taken over since carries another mark: it is not fetched back.
- Removed when the session ends in this browser (`pg_session_end_clear_cache()`), when the cart page finds the cart empty, and when the cart was ordered or taken over.

## What is no saved cart?
- `pg_cart_saved_is_cart()`: an ordered or numbered order, a counter sale (`local`), a marketplace order, and an order without `order_date` (a form's fee, a booking's deposit, a renewal being written). `pg_cart_started_sql()` is that rule as SQL: the open carts of the classic My Account, "Left a cart" of a contact group, Left in carts of a product and a WhatsApp key's left cart ask it, so an unfinished deposit is none (#20489). A quote opened with `?r=` is a cart.
- Kiosks, staff who act as a customer ("log in as", ghost) and the counter's screens keep and open none.

Test: `tests/cart_saved_test.php`. Related: docs/memory/commerce/cart-order-creation.md, docs/memory/commerce/header-cart-total-after-price.md, docs/memory/platform/cookie-consent-catalogue.md, docs/memory/platform/page-cache-gate.md
