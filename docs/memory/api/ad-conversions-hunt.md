---
name: ad-conversions-hunt
description: Bug hunt of the ad conversions queue, GA4 and Meta senders, click ids, consent, counter sales and the log (2026-12-13): what was fixed, what read clean, what was left
module: ad_conversions
---

## What was fixed?
- A market order's purchase, counter sale and begin checkout were labelled with the base currency beside figures stored in `orders.charged_currency`: now the order's own (`ad-conversions-queue.md`).
- Begin checkout sent the lines saved for later (`ad-conversions-visitor-events.md`).
- A waiting purchase row of a service disconnected or with Purchase switched off kept the buyer's ids until the sweep: now given up at completion (`ad-conversions-queue.md`).

## Which currency does an event carry?
- The order's own (`pg_ad_conversion_order_currency()`: `orders.charged_currency`, the base one when empty): a market cart stores its total and lines as charged. The purchase, a counter sale and begin checkout read it; add to cart stays in the base, as it takes the product's base price.

## What happens to a waiting row when the service is turned off?
- At completion a status 0 row of a service disconnected, or whose Purchase was switched off, since the payment step is `stopped`: status 3, ids NULL, reason "The service is not connected or does not send the purchase.". A row of an order never completed still waits for the sweep.

## What read clean?
- The consent reader, the payment step's keep and withdraw, the withdraw plan of a refused banner answer, the claim and outcome of a send, the sweep, the held service on a timeout.
- Click ids: bound, session only, fbc built in milliseconds, the cookie winning over the built one.
- GA4: body, client id without the person, consent states, 72-hour refusal, refund SQL and its event id, validation answer. Refund amounts are in the order's own units, as the purchase's currency now is.
- Meta: server event, answer codes, test send with its code, the without-person refusal.
- Log: daily counts, share, the alert's one-a-day claim, the report; privacy erase by order and by e-mail hash.

## What was left?
- A Lead or sign-up row (order 0) is not given up when the visitor refuses marketing on the banner; it is due at once and goes on the next job pass.
- A refund of 0 never gets a row, so the refund statement reads it again each pass inside its limit of 100.
- Meta's code 368 is listed in `meta-capi-facts.md` as wait and retry, but the sender gives it up as a 400.
