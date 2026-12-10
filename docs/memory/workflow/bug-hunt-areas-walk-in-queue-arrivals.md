---
name: bug-hunt-areas-walk-in-queue-arrivals
description: Bug hunt of walk-in queue arrivals, the lobby and kiosk screens and the queue's store, 2026-12-10: four faults fixed, what read clean
module: walk_in_queue_screens
---

## What was the area?
- `includes/fn/walk_in_queue_arrivals.php`, `walk_in_queue_screens.php`, `walk_in_queue_store.php`, their callers `queue_lobby.php`, `queue_kiosk.php`, `assets/js/queue_lobby.js`, the desk's priority menu, the on-way form of `queue.php`, and their tests. Earlier hunts: `bug-hunt-areas-walk-in-queue.md`, `bug-hunt-areas-walk-in-tickets.md`, `bug-hunt-areas-walk-in-desk-report.md`.

## What did it fix?
- The lobby read the 40 newest calls only, so a desk on a long case lost its number from Now serving once the other desks had made 40 calls. Numbers still called are read first (`pg_waiting_lobby_calls_sql()`).
- The lobby chimed when Not here moved the newest call back or it was sent to another service: the stamp fell back to an older call and any change chimed. Only a newer stamp chimes (`PGQueueLobby.newer()` in `queue_lobby.js`).
- "I have a booking" refused a person whose number with that booking had left the queue ("Leave the queue" by mistake): every number naming the booking counted. A number that left no longer holds it (`pg_waiting_bookings_in_queue()`).
- The kiosk card's "about M min" counted every waiting number as ahead, a booking that came early included, which stands after a number taken now. It counts those ahead (`pg_waiting_kiosk_ahead()`).

## What read clean?
- Priority: only a key of the place's groups, at the kiosk, the drawer and the API; the desk's change only on a waiting number of the place, its menu disables the current group.
- Booking matching (e-mail without case, phone as `pg_sms_number()`), the pick nearest now, the site day's bounds, a booking passing only cap and closing.
- I'm on my way: a site number, waiting, once; the conditional write.
- Display tokens per place and screen, `hash_equals()`, the lobby's no-session read, the kiosk's one showing per number and its 60-second repeat.
- The keep-period clear: per place, deleted places at the default, batches, time budget, the day noted only after a full run.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/walk-in-queue-arrivals.md, docs/memory/commerce/walk-in-queue-lobby-kiosk.md
