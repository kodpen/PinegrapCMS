---
name: customer-back-after-years-hunt
description: Bug hunt (2026-12-23) of a customer back after two years: old cart, saved lines, addresses, orders and gift cards in a shop that changed; what was fixed, what read clean
module: cart_sign_in
---

## What was walked?
- On a sandbox, with orders and carts dated two years back: the classic shop and the Online Store template, guest and member. Meanwhile a product was deleted, one switched off, one made dearer, Germany left the zones, a currency was removed and the site's language changed from Turkish to English.

## What was fixed? (#18935)
- An order was placed with no name, address or e-mail: the cart's link empties the billing details, and Purchase Now on a bookmarked order preview page did not ask for them. It goes to the billing step now (`checkout-incomplete-step-page.md`).
- After the language change the own saved address was not filled in, and "kendime" stood in the recipient lists as another person (`cart-own-recipient.md`).

## What read clean, tried?
- Order again: nothing left to buy is refused and the cart stays; what is left comes back at today's price.
- The old cart, from My Account and from its link: gone products are named, the new price is told, a passed arrival date, a passed gift card delivery date and an address nothing serves are refused with a reason. A cart of one deleted product says so and is empty. The saved cart's link of a placed order says it was ordered.
- A subscription line's start date of two years ago becomes today when the express order page is sent.
- The old order: its lines, prices, shipping and withdrawal day as they were; a deleted product shows its item code, as the line keeps no description. A guest gets the sign-in page or "not found".
- An address in a country the shop deleted: the form asks for the country again, in the address book and at both checkouts.
- Gift cards: expired and unknown codes refused; a card that ran down after it was applied stops the purchase with the new total, then pays what it holds.
- The panel: one contact with all orders, the order screen of an old order. The wish list leaves out what is off sale.
- Bookmarks of a deleted (404) and a switched off product (410).

## What read clean, in the code only?
- The cookie notice's old answer, the reward points conversion, the abandoned cart mail (carts up to seven days old), the left order's currency code of a removed currency (nothing is priced by it).

## What was left?
- #18946: a designed cart's Total holds the chosen shipping with no line for it.
- #18947: `express_order.php` adds a second own address after a language change.
- `get_view_order_screen_content.php` writes a PHP warning ("subtotal", "tax") for an order with a recurring line; the figures are right.
- Not walked: an ERP invoice link, a real reset e-mail (no mail server), a card payment, the language's own address prefix.

Tests: `tests/submit_order_incomplete_step_test.php`, `tests/saved_address_own_word_test.php`.

Related: docs/memory/commerce/mail-link-weeks-later-hunt.md, docs/memory/commerce/saved-lines-reorder-hunt.md, docs/memory/commerce/cart-product-changes-hunt.md
