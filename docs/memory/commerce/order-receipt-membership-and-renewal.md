---
name: order-receipt-membership-and-renewal
description: What a completed order's receipt says of a membership it sells and of a subscription that will not renew because no card was saved; the shop's bell, log line and order note for the latter
module: order_receipt_notes, order_access_account, order_completion
---

## What does the receipt say of a membership the order sells?
- The receipt of an order that sells a membership says the member number and where the membership is opened.
- One line under the membership's line on the receipt page, in its plain text and in the order e-mail, all from `pg_order_receipt_notes()` (`includes/fn/order_receipt_notes.php`, `require_once` where used). Only on a complete order; none while the membership waits, none for a line returned in full.
- Once the membership has ended the line says "Your membership ended on <date>." instead. With an account the line says that the membership is open in the account; without one it links the membership entrance page, and on a site without that page the built-in screen (`pg_membership_entrance_url()`).

## When is the number written?
- `pg_order_receipt_member_number_shown()` decides for all three. Order tied to an account: the page and its plain text write it for the reader signed in to that account and for the order that opened the account; the e-mail when it goes to the account's address. Otherwise the line only says that the membership is open in the account.
- The e-mail is drawn before the lines are carried out, so `pg_order_receipt_member_after()` works out the number and end date the order is about to write (asked by `pg_order_receipt_before_lines()`).

## A layout of the site's own does not print the line under the item?
- `$item['member_line']` (HTML) is what a layout prints. A page's own layout file without it gets the line among `$order_receipt_messages`, above the order (`pg_order_receipt_layout_messages()`). The starter site's receipt page is such a layout.

## What is said when a subscription was sold and no card was saved?
- Where the shop runs the renewals itself on a driver that cannot save a card without a payment, an order that charges nothing today completes without a card, and no subscription is started. iyzico and Stripe save it (`subscriptions-save-card-checkout.md`).
- The same where nothing runs renewals on the card gateway: iyzico with stored-card renewals off and Stripe (classic) (`pg_order_receipt_gateway_renews_nothing()`). Never for a legacy gateway that makes a profile, no gateway, or a bank transfer.
- The gateway asked is the shop's gateway now: an order that charged nothing does not keep which one it was placed on, so after a change of gateway the order screen may say it, or stop saying it, for an older order. The bell and the e-mails are sent only at the completion.
- An order that did charge something asks the service that charged it: `subscriptions-no-renewal-after-charge.md`.
- The customer reads on the receipt page, in its plain text and in the order e-mail that the subscription will not renew by itself. The shop gets one bell, one line in the log and a note on the order screen. The order completes as before.
- The rule is `pg_subscription_checkout_card_step()`, no second one; an order whose card was saved says when it is charged instead. The subscription rows are written after the e-mail, so the completion's `card_saved` tells the e-mail (`pg_order_receipt_card_saved()`).
- Bell action `subscription_no_card`, "No renewal #<number>", opens View Order; seen by whoever sees `access_waits`. A subscription's renewal order writes none.
- The note on View Order is added by `pg_order_access_waiting_html()`, which the screen already calls.

## And a receipt page built with the Order View widget?
- The same two lines, from `pg_order_receipt_notes()`: row token `__item_member_line`, token `__no_renewal_text` with flag `has_no_renewal`, else in the block above the order (`order-auto-registration-set-password-link.md`).
