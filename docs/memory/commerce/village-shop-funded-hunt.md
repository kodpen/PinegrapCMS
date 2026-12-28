---
name: village-shop-funded-hunt
description: Bug hunt of a village that collects the money for its shop (2026-12-28): rewards beside an open gift, limited and early ones, one due in nine months, all refunded at once
---

## What was the area?
- One collecting campaign from its page to the last reward handed out: rewards sold as products beside an open gift, a goal reached or missed, and the year in which the rewards are still owed.
- Walked on a sandbox (2026-12-28) with bags and a brick on pre-order, a dinner as an event of forty places, a yearly card, a shop gift card, an open gift, a reward limited by its stock, bank transfer.

## What was fixed (#22883)?
- Erasing a person did not say that an order of theirs was still to be sent, and it lost its name and address (`core/erased-public-addresses.md`).
- Orders cancelled from the list did not say that a gift card they had sold was already spent, as the order's own screen does (`order-cancel-box-effects.md`).
- A reward put off past its first day read "Right of withdrawal … Ended" before it was sent, and a return was offered (`preorder-ship-dates.md`).
- An order put off by more than 90 days got none of the goods that came in: they were sold again (`preorder-ship-dates.md`).

## What read clean?
- The last two of a limited reward in five carts: two orders, three carts told that it is gone.
- The receipt, the mail and the order of a mixed cart; the ERP invoice of it (goods, gift, gift card and event apart in VAT) equals the order.
- The brick's text corrected after the order, and the orders' CSV: every letter right.
- Bulk cancel and bulk Payment Received: one mail an order. The pick wave of a reward put off.
- The backer's own cancel: refused once the gift card they bought was sent, else the yearly card's days go back and staff are told of the money.
- A user with E-Commerce rights alone: orders and pick waves, not Personal data erasure, contacts or settings.

## What is so by decision?
- Event places go back on a cancel only with tickets on (`event-tickets-waiting-list.md`). The line and the receipt keep the day the reward was sold with (`preorder-classic-pages.md`). The template's goal bar is typed by staff.

## What was left?
- Nobody writes to the buyers when a pre-order's day is moved: a missing feature.
- Not walked: news to the backers of one reward, a reward in two parcels, a reward refunded in part, a second language, card payment.

Related: docs/memory/commerce/winter-appeal-hunt.md, docs/memory/commerce/product-preorder.md
