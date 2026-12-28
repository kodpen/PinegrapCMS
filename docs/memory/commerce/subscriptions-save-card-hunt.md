---
name: subscriptions-save-card-hunt
description: Bug hunt of a subscription whose card is saved without a payment (2026-12-28, PR #22469): stale row in a move, Stripe's dead card page, erasure, the paused row's date; what read clean and what was left
module: subscriptions, subscription_card_move, subscription_card_saved
---

## Which area was hunted?
- An order that charges nothing today and sells a subscription, on Stripe and iyzico; "Update card" in My Account; what is kept of the card; the first charge; the mails and the Subscriptions screen.

## What was fixed?
- A pause or cancel that waited for a renewal worked on the row read before the wait: the wrong card forgotten, a held row paused (`subscriptions-move-lock.md`).
- "Update card" at Stripe pressed again on the same day opened the page already used (`subscriptions-stripe.md`).
- The erasure of a person had the same stale card, and asked iyzico twice for one card (`docs/memory/data/personal-data-hunt.md`).
- "Next charge if resumed: today" stood all day after the charge's time had passed (`subscriber-card-expires-hunt.md`).

## What read clean?
- The bank's check broken off, the answer arriving twice, a late message of a saved card, a mixed cart, a gift card or coupon that brings the total to 0, a guest buyer, a moved payment service and its dropped card, the 1/3/7 days after a refused first charge, two subscriptions on one card.

## What was left?
- A line that starts tomorrow, ordered before midnight and completed after it, loses its first payment: issue #22481, as nothing keeps the day the total was made.
- Two Stripe subscriptions of one Customer: once one renewal lets the old card go, the other row shows the old last digits until its own renewal, which then logs "Stripe kept the replaced card" though it is gone. The charge itself is right.

## Tested?
- Unit tests with stand-ins for the database and the services; no real payment service was called.

Related: docs/memory/commerce/subscriptions-save-card.md, docs/memory/commerce/subscriptions-card-moves-service.md
