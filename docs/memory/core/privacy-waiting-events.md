---
name: privacy-waiting-events
description: An erasure and the webhook queue: every event still to be sent or sent again goes out without the person; how an event is theirs, the sender that reads after its claim, measured time
module: privacy_webhook_queue
---

## What about events still to be sent?
- `includes/fn/privacy_webhook_queue.php`, entry `webhook_queue`: every row of `api_webhook_queue` about the person (waiting, held, given up, chat messages) loses their name, address and number; an address reads null. A delivery already made is not called back.
- An event is theirs by the record it is about, an address or a number that is theirs alone, never by the name. A new event that carries a person's field: a row of `pg_privacy_webhook_fields()`.
- The queue is read 200 rows at a time, once for the count and once more after the records are done. The sender reads the text after it has claimed the row (`api_webhook_dispatch()`).
- Measured (2026-12-25, sandbox, 60,000 waiting events and 200,000 log lines): dry run 1.6 s, erasure 3.3 s. (confirmed 1, 2026-12-25)

Related: docs/memory/core/privacy-copied-texts.md, docs/memory/api/api-webhook-queue.md
