---
name: gift-card-sent-when-paid
description: A gift card bought in an order that waits for its money (bank transfer, invoice) is made and mailed when the order becomes paid; "Send the cards now" on View Order releases it earlier
module: order_access_paid
---

## When is the gift card of an unpaid order made and sent?
- When the order becomes paid, whichever way (poll 472). Until then there is no card, no code, no mail and nothing owed on it. An order paid at once, or with nothing to pay, makes its cards with the order as before.
- A part a gift card or store credit left short waits like the rest.
- A card with a send date goes on the later of the two days: the date chosen, or the day the payment arrived.

## How does a line wait?
- With the mark of `access-opens-when-paid.md` (`order_items.access_from` = `PG_ACCESS_WAITS_PAYMENT`), written at completion. An order completed before the rule has no mark, so its payment never makes a second card.
- `pg_order_paid_access_line_open()` makes the cards, inside the claim, and only for units that have none.

## How does the store send the cards without waiting?
- View Order, "Send the cards now", on a waiting order whose cards are not made yet; the confirm names the amount and says that the order is not paid. The Site Log names who released them. Panel only.

## What does the buyer read?
- "Sent when your payment arrives" on the card's line: receipt page, its mail, the order's page. The recipient hears nothing before the card exists.

Related: docs/memory/commerce/access-opens-when-paid.md, docs/memory/commerce/order-cancel-gift-cards.md
