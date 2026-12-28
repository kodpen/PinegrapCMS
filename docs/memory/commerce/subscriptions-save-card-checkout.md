---
name: subscriptions-save-card-checkout
description: The checkout of an order that charges nothing today but sells a subscription: when the card form stays, save_card, the return, the sentences on checkout, receipt and order screen
module: subscription_card_saved, order_receipt_notes
---

## What does the checkout do with an order that charges nothing today and sells a subscription?
- It saves the card with the driver's `save_card()`, completes the order and makes its subscription rows; a card that cannot be saved is a failed payment (PR #20000). Before, the first completed without a card and never renewed, a later-start order was refused.
- `submit_order.php` asks `pg_subscription_checkout_card_step()`; the same rule decides on the pages (`pg_subscription_checkout_saves_card()`). A later start is refused only where the driver has no `save_card`.
- What the order keeps of the card: `card-kept-by-order.md`. There is no transaction number.

## How does the way back know that it finishes a saved card?
- The session's `payment_state.<driver>` carries `save_card`. A return without it, on an order that fell to 0 meanwhile, belongs to a payment: that is settled by `pg_payment_earlier()` and the customer enters the card once more.
- The same is asked when the form posted a total above 0 and the card was typed into the service's own fields: such a token cannot save a card.
- A total that rose above 0 while the visitor was at the bank: "only your card was saved", and the page asks for a payment. A line whose start day began meanwhile does not raise it (`subscriptions-start-day-midnight.md`).

## Which amount and date does the sentence promise?
- What the first renewal will charge (`pg_subscription_first_renewal()`, `includes/fn/subscription_card_saved.php`): the row's own amount and date (`pg_subscription_first_charge()`), or the product's price when the daily run's price notice reaches that date (a line an offer lowered). In the order's currency.
- Each line with its product when there are several. None for a line whose only payment was the order, and none once the first renewal is past.
- A one-page checkout writes a product's schedule at the submit, so the sentence takes the product's (`pg_subscription_card_saved_scheduled()`). Where the customer picks the schedule on the page, no date is promised.

## Where does it stand?
- Checkout: above the card fields, only while the card is chosen: classic, generated layout (`$card_saved_text`) and Order Preview widget. A page's own layout without that variable gets it among its messages.
- Express Order widget: `_eo_card_saved_html()`, shown by `syncPayment()` while the total is 0; the live tax answer brings new words (`card_saved`).
- Receipt page, plain text, e-mail: `pg_order_receipt_renewal_text()`; Order View widget: the block above the order, no token.
- Order screen: "Card saved, nothing charged" in the Payment card's grey line.

## What when the total leaves 0 on the page?
- Stripe's fields for a payment cannot save a card and the other way round. The box carries both configurations (`client.other`, `per_hundred`); `payment_hosted.js` draws the fields again when the total reaches or leaves 0.

## Known limits
- An order Stripe's message completed says "Your card was saved." without the digits when they could not be read (`card-kept-by-order.md`).

## Tested?
- `tests/subscription_card_saved_test.php`, `tests/order_receipt_notes_test.php`, `tests/subscriptions_test.php`; on a sandbox with stand-ins for Stripe and iyzico, never the real services.

Related: docs/memory/commerce/subscriptions-save-card.md, docs/memory/commerce/subscriptions-later-start.md, docs/memory/commerce/order-receipt-membership-and-renewal.md
