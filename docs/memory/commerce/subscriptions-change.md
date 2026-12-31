---
name: subscriptions-change
description: "Change" of a subscription in My Account (#20546): another product, quantity or form answers; the quote equals the charge; what is offered, when it is refused, the `changed` event
module: subscription_change, subscription_change_account
---

## What does a change do?
- It writes `product_id`, `quantity`, `line_answers` and `amount` on the `subscriptions` row and an event `changed`. Nothing is charged, refunded or sent on that day; the next charge and its day stay.
- Which line a renewal then reads: docs/memory/commerce/subscriptions-own-line.md.

## Why does the quote equal the charge?
- `pg_subscription_change_quote()` reads the line with `pg_subscription_renewal_first_order()`, the renewal's own reading, while the tried line stands in `pg_subscription_line_tried()`. No second calculation exists; a quote whose order would not add up to it is null and refused.
- The price is the customer's own (an agreed or a market's fixed one included; none of them has a date) with the tax of the next charge's day: a rate that begins, or an exemption that ends, before it counts (`pg_subscription_rate_day()`). No discount code, offer or shipping, as in every renewal.
- Tried with tax on top and inside, no tax and yen: two renewals took the quote. (confirmed 1, 2026-12-28)

## What does an increase told before do?
- The customer's change of product or quantity settles it, a decrease too: they agree to the amount shown, and the form says what it would be without the change. The shop's change does not (`subscriptions-change-shop.md`). The event is read like a `price_notice` (`pg_subscription_price_told_sql()`).
- Answers alone keep the amount and the notice (event amount 0); the form then names the told amount and its day.
- A price that moves after a change is told and charged by the usual rule (subscriptions-price-notice.md).

## What is offered?
- The product renewed now, and those that share an enabled product group with it, are renewed at the same period with the same number of payments, can be delivered to the subscription's address and are in stock.
- Not offered: donation, gift card, bundle, event ticket, a product that needs another, one whose form asks for a file.
- A product renewed now whose form asks for a file is not among the choices: the form opens with "The quantity of the current product cannot be changed here" and asks for another product (`pg_subscription_change_form_refusal_text()`, #23813).
- Before a save the form says when the product renewed now could not be chosen again: a set, one off sale or sold out (`pg_subscription_change_leaves_text()`).
- A subscription in another currency than the store's changes its quantity and answers only: its price in that currency is its own.

## When is it refused?
- Cancelled or ended, no payment left, a failed or unanswered payment, the charge day itself, a donation: `pg_subscription_change_refusal()`. A paused one can be changed.
- The form posts the amount, the day and a mark of all it was drawn from (`pg_subscription_change_state()`). Under the renewal's lock they are worked out again; another one writes nothing.
- Another customer's subscription answers "could not be found".

## How is it drawn?
- "Change" opens the form with `?change_subscription=<id>`; "Show the amount" is a GET with `product` and `quantity`; "Save the change" posts to `subscription_action.php`. No script.
- The product's form is the cart's (`_pg_cart_item_form_blocks()`), the subscription's id in the place of the line's. Answers go to the other product by the field's name. Refused answers are shown again once.
- More than one piece is said as "Quantity: 3" in the section, the list (`__subscription_quantity`; a list saved before it lacks the value until it is added) and on the Subscriptions screen.
- The saved change is confirmed on the page with the product, the quantity, the day and the charge (`pg_subscription_change_done_text()`): it must tell everything without a mail. The shop sees it in the history; no bell (architect, 2026-12-28).
- Section and list draw the same markup. "Close" leaves the form, as "Cancel" reads as ending the subscription.

Tests: `tests/subscription_change_test.php`.

Related: docs/memory/commerce/subscriptions-account.md, docs/memory/commerce/subscriptions-move-lock.md, docs/memory/commerce/subscriptions-price-notice.md
