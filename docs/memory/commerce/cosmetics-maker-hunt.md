---
name: cosmetics-maker-hunt
description: Bug hunt of a small cosmetics maker's three months: shades as variants, a set with a gift and samples, the refill subscription, salon prices, a batch, a launch, one stock; fixed, clean, left
---

## Which story does the hunt walk?
- A maker of creams and lipsticks sells on its site, to salons and on one marketplace: what one feature does to another in one cart, one order and one quarter.
- On a sandbox (#22675): fourteen shades in a select group, a jar with a refill sold once and one every eight weeks, a set of three, a mini, four samples; the cart with its offers, an exchange, an order sent again, the night's reorder figures. The rest was read in code.

## What did it fix?
- The exchange on a return offered the refill's subscription for a refill bought once: money back and no subscription (`order-return-exchange-wish.md`).
- A set sent again went out with today's contents, not the ones it was sold with (`order-sent-again.md`).
- The reorder reminder named the free sample of the last order, and its link sold it (`customer-rhythm-rules.md`).
- The free sample of every order led "bought together" on every product (`cross-sell-hunt.md`).

## What read clean?
- One cart with a gift over an amount, a code, a percentage, two for one, free shipping and a cheaper refill for who bought the jar, and each line taken out again.
- "Order again" with a gift line, a pre-order and a product gone; the wishlist; a recurring product as an offer's gift (a line at 0 starts no subscription); the counter sale of a recurring product.
- The exchange's price of a discounted piece, the affiliate's commission with a gift line, a review and its request after a refund, the goods report of opened jars, back-in-stock notices beside a back order.

## What was left?
- No feature: a set whose shades the buyer chooses, samples of the buyer's choice, a batch with a best-before date, another shade from the next renewal on (#20546, #22575). A shop uses fixed sets, an offer's gift and a new subscription.
- Google Analytics' purchase event joins two lines of one product under one price, a paid shade and its free twin too: the code names the limit.
- "Bought a product" in an audience counts a free gift as bought.
- Walked later: a set's last part at the counter, a quote and a one-day sale on a pre-order, Create Order beside offers (`shop-walks-left-untried-hunt.md`); the salon's price screen by screen (`dealer-season-hunt.md`).

Related: docs/memory/commerce/product-bundle-life-hunt.md, docs/memory/commerce/offer-gift-lines.md
