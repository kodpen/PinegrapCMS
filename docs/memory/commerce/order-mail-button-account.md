---
name: order-mail-button-account
description: The "View your order" button of an order's mails: drawn only when the order has an account, taken out at the send; a signed-out visitor who opens an order's address signs in first and comes back
module: order_mail_button
---

## Who can open an order from the "View your order" button of its mail?
- The buyer, signed in to the order's account. Before PR #19386 the button opened "The order could not be found." for everybody who was not signed in.
- A visitor who is not signed in is sent from an order's address to the sign-in page, which says "Sign in to see your order", and comes back to the order. Signed in as somebody else, the page says the order could not be found: knowing an order's number shows nothing.
- An address with a number of no order is sent to the sign-in page too, so the answer does not tell which orders exist. No number at all keeps the not-found message, and so does a page that holds the order view and the sign-in form together.
- The order this session has just placed is shown without signing in, as before.

## Which mail has no button?
- The one of an order that belongs to no account (or to one deleted since): nobody could open it, and the order is written in the mail itself. An account opened at that order (`pg_order_auto_register()`) counts: the order names it before the receipt is sent.
- The one of a counter sale (`orders.type` `local`): its account is the cashier's, not the buyer's.
- `pg_order_mail_button_drawn($order_id)` is the rule. Any other mail of an order that links to it asks the same function, or sends its drawn HTML through `pg_order_mail_button_fitted($html, $order_id)`.

## How is the button taken out?
- From the drawn mail, when it is sent (`pg_order_complete_receipt()`); no stored page or template changes, so shipped templates and mails a site designed itself behave alike.
- It is known by its address, not its words: a page of this site with this order's number in `order_id` or `oid`, or in `id` on the order page. A script of the software directory (parcel tracking) and another site's address stay.
- The elements left empty around it go too, and the paragraph before it that ends in a colon ("Your order and its receipt are also on the order page:"), when nothing else follows the button. A table cell beside others stays without its colour.
- A link inside a sentence, or on the order's number, leaves its words.

## Why does the sign-in page not lead to My Account?
- The shipped templates give the sign-in widget a next page of its own (My Account), which goes before `send_to`. `pg_order_sign_in_return()` lets the order's address go first, only for a sign-in that address asked for (kept in the session). Every other sign-in goes where the widget says.

## What was left?
- The classic "view order" page type sends a signed-out visitor to the registration entrance, which signs in and comes back, without these words.
- The store's own copy (BCC) of a receipt keeps the button; it opens the order only for the buyer.

Test: `tests/order_mail_button_test.php`.

Related: docs/memory/designer/order-view-not-found.md, docs/memory/platform/return-address-send-to.md, docs/memory/commerce/order-receipt-email-drawing.md
