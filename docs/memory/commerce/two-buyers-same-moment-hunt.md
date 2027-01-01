---
name: two-buyers-same-moment-hunt
description: Bug hunt of parallel requests from separate visitors and staff (2026-12-23, #18420): a quote signed by old lines, two shipping e-mails, a refund marked twice, the queue's cap passed; what read clean
module: order_ship_mark, walk_in_queue_tickets
---

## What was looked at?
- One shared thing asked for by several sessions in the same instant, on a sandbox with eight PHP workers: the last units in stock, a gift card, a single-use key code, store credit, an event's last place, a queue number, a booking time, a quote, and three staff members on one order or return.
- Requests of one session wait for each other (PHP's session lock), so a race shows only between separate sessions.

## What was fixed (#18420)?
- Guest quote: accepted while staff saved it, the quote was signed by its old lines and accepted at its new total (`erp/erp-quote-link-accept-lock.md`).
- Ship mark: three staff marking one shipment sent the customer up to three shipping e-mails. The button, "Mark Shipped Selected" and the Workspace change now check and write under one named lock per order (`pg_order_ship_mark_lock()`); the others read "This shipment can no longer be marked shipped."
- "Mark refund as processed": two could both succeed and log it. The UPDATE carries the waiting states; the other reads "This order is not waiting for a refund."
- Walk-in queue: the day's cap was passed by one, and one booking got three numbers. `pg_waiting_take()` counts and writes under a lock per place and day.
- "Take Back Payment Received": the second of two presses reloaded the page with no message. It now reads why from the order as it is.

## What held?
- Stock (last unit, six of ten), gift card balance, key code, store credit: given once; the others are told.
- Cancel, restore, Payment Received; a return approved, received or refunded by three staff: one goes through, stock and money move once.
- A booking time asked for by four: one gets it, three read taken (`pg_booking_insert()`; the function was run, not the page).
- Cancel and ship mark together can both go through when staff cancel, as one after the other does: staff may cancel a shipped order. A customer's cancel waits for the mark (`order-save-ship-lock.md`).

## What was left?
- An event's last place is sold to every order being placed at that moment; the count stops at 0. Decided: the order stands and the team is told (`workflow/decisions-made-product-292.md`); the bell is #18222.
- A course has no places to run out of.
- Not run: a real payment service, or a booking slot sold with a product.

Related: docs/memory/ui/two-people-one-record-hunt.md, docs/memory/commerce/stock-holds.md
