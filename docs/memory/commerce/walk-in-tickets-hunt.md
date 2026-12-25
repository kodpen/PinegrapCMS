---
name: walk-in-tickets-hunt
description: Bug hunt of walk-in queue tickets (taking a number, the notices, the number page), 2026-12-05: three faults fixed in #13705, issue #13709 for a decision, what read clean
module: walk_in_queue_tickets
---

## What was the area?
- `includes/fn/walk_in_queue_tickets.php`, its callers `queue.php`, `queue_kiosk.php`, the API take, and `tests/walk_in_queue_tickets_test.php`. The earlier hunt of the whole queue: #11352.

## What did it fix? (#13705)
- A number taken with "I have a booking" before its time, with few ahead, was written with the ahead bit, so it never got "almost your turn" although the walk-ins taken until its time stand before it. `pg_waiting_take_notices()` sets the bit only when the number stands now.
- The number page opened while the number was called drew neither Leave the queue nor I'm on my way, so the 15-second read could not show them after Not here moved it back or a transfer. Both are drawn while the number is not over, hidden when they do not apply.
- After Send to another service a number once moved back still read "You were not here when called". `pg_waiting_ticket_note()` needs a call time; a transfer clears it.

## What is left for a decision?
- #13709: a number moved back by Not here, or sent to another service, gets no "it is your turn" message on its second call, because each notice bit is sent once ("at most three"). Clearing the bits needs the architect.

## What was read clean?
- The join form (service, phone, e-mail, party size, booking), the 60-second repeat press (page and kiosk; the kiosk's session is cleared once shown), the per-address limit.
- The take: the cap and closing refusal, a booking passing cap and closing only, the token made after the insert. People at once passed the cap; it now runs under a lock per place and day (#18420, `two-buyers-same-moment-hunt.md`).
- The notices: bits claimed by one conditional UPDATE, channel rule (no e-mail when a phone is given is tested and meant), WhatsApp then SMS, texts filled in one pass.
- Leave only from waiting, then those behind are told; the earlier day's waiting number reads as left; the event payload carries no token.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/walk-in-queue-number-page.md, docs/memory/commerce/walk-in-queue-notices.md
