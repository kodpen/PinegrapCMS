---
name: boat-trips-hunt
description: Bug hunt of a small firm that sells boat trips (2026-12-28), from the first ticket to the day the wind stops the boat: review requests and cart reminders fixed, what read clean, what is left
module: reviews, cart_recovery
---

## Which story does the hunt walk?
- Two trips a day with 40 places each, adult, child and infant prices, lunch as an extra, a whole-boat hire; sold online, through a hotel on account and at the pier for cash; then a morning called off for wind and the month's figures.

## What was fixed?
- A guest whose trip was called off was still asked to review it once the order counted as delivered: `product-review-request-left-out.md`.
- A cart holding only places of a date that is called off, over or full still got the "you left something in your cart" message: `platform/job-abandoned-orders-lock.md`.

## What was walked on a sandbox and came out right?
- Places: each sale takes its own (an infant none, the whole boat 40), a return gives them back once and voids the tickets of the units returned, no other.
- Money: online, cash from a till and on account; one person of a family returned, then the rest; half of a hotel's unpaid order; an order paid partly with a gift card and a coupon, given back in two halves that add up to what was paid.
- "Visitors by kind" (sold and refunded), and putting a called-off date back: who still holds a place and who was refunded.

## What was read in the code only?
- The waiting "your trip is tomorrow" messages of a date gone or a reservation given back; a ticket moved to another date; the waiting list, the check-in's list and the dashboard on a removed date; ordering again.
- The event survey goes out on check-in alone, so a trip that never sailed asks for none.

## What is no fault?
- An extra that is a service, such as lunch, has no ticket and is not shipped, so it is no line of a return: it is refunded by its line or amount on View Order.
- Putting a date back tells everybody who held a place, the refunded too (`event-date-back-notice.md`).

## What is left?
- A customer's own cancel is refused with "has begun" once the hour of a called-off date is past: issue #22721, it needs a decision.
- A review request can go out before a trip still to come, when the order was shipped early.
- Not walked: a whole-boat hire taken as a booking with a deposit, the night the clock changes (`bookings-clock-change-hunt.md` has it) and the last trip of the season.

Related: docs/memory/commerce/timed-entry-tickets.md, docs/memory/commerce/event-changed-after-sale-hunt.md
