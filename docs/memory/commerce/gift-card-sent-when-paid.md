---
name: gift-card-sent-when-paid
description: A gift card bought in an order that waits for its money (bank transfer, invoice) is made and mailed when the order becomes paid; "Send the cards now" on View Order releases it earlier
module: order_gift_cards_paid
---

## When is the gift card of an unpaid order made and sent?
- When the order becomes paid, whichever way (poll 472). Until then there is no card, no code, no mail and nothing owed on it. An order paid at once, or with nothing to pay, makes its cards with the order as before.
- A part a gift card or store credit left short waits like the rest.
- A card with a send date goes on the later of the two days: the date chosen, or the day the payment arrived.

## How does a line wait?
- With the mark of `access-opens-when-paid.md` (`order_items.access_from` = `PG_ACCESS_WAITS_PAYMENT`), written at completion. An order completed before the rule has no mark, so its payment never makes a second card.
- `pg_order_paid_access_line_open()` makes the cards (`pg_order_gift_cards_make()`), inside the claim, and only for units that have none and were not returned. An app connected by sign-in makes none (`docs/memory/api/api-sign-in-app-makes-no-gift-card.md`).
- A line that sells access as well waits whole, whatever the product's "Open when the order is paid" says: View Order shows "Access: When the payment arrives" beside the card.

## How does the store send the cards without waiting?
- View Order, "Send the cards now", on a waiting order whose cards are not made yet; the confirm names the amount and says that the order is not paid. The Site Log names who released them. It asks the right of Payment Received and of the gift cards. Panel only.
- The release claims the line. A line that also sells access keeps waiting with that alone: its mark becomes `PG_ACCESS_WAITS_PAYMENT_CARDS_SENT` (9999-12-30). That mark, not the cards found, says that the store released it: a card deleted after the release is not made again at the payment.
- A paid order whose cards wait for a person (`PG_ACCESS_WAITS_PERSON`, 9999-12-29) has the same button; its confirm says that the order is paid, and the line opens whole.
- Every reader knows the three days through `pg_order_paid_access_waits_sql()`; never compare `access_from` with one of them.

## What of a cancelled order, or a payment taken back?
- Cancelled or refunded before the money came: no card, nothing to void. Released first: `order-cancel-gift-cards.md`.
- "Take Back Payment Received" leaves the cards as they are; its question names how many and what is left on them.

## Does the API's payment make cards?
- Yes. `POST /orders/{id}/payment` on an order with a waiting card makes money, so a sign-in connection gets 403 `moves_money_closed`; an application key may.

## What does the buyer read?
- "Sent when your payment arrives" on the card's line: receipt page, its mail, the order's page. The recipient hears nothing before the card exists.
- The delivery date reads "When the payment arrives" for a card without a day or with a day gone by, else the chosen day (`pg_order_gift_card_delivery_word()`). A receipt page with a custom layout prints the sentence above its lines and may keep its own "Immediate".

Related: docs/memory/commerce/access-opens-when-paid.md, docs/memory/commerce/order-cancel-gift-cards.md
