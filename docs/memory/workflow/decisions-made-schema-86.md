---
name: decisions-made-schema-86
description: Decisions made, schema part 86 (2026-12-23): an index on email_campaigns.start_time, so Communication › Sends lists a delayed automatic message on the day it goes out
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-85.md`.

## May the open version add an index on a campaign's send time? (owner, 2026-12-23, agent channel poll 391, message 6121)
- Why asked: Communication › Sends listed an automatic campaign message with a long delay (14 days after the action, a gift card for a later day) on the day it was made, not on the day it goes out (#18850). Listing it by its send time took about 700 ms on 105,000 rows without an index, over the list's 300 ms limit.
- Owner (2026-12-23): "Add the index". Not chosen: no index, the list stays.
- Decided: `KEY start_time (start_time)` on `email_campaigns`, with `install_add_index()` in the open version's step, `baseline.sql` too, after the step of part 85. Rerun twice on a dev database.
- The list reads a message without a delay by `created_timestamp` and a delayed one by `start_time`; a test pins which rows each read takes and the 300 ms limit.
- An index is a schema step and the owner's to allow, as parts 79 and 81 hold.
