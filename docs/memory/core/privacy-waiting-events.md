---
name: privacy-waiting-events
description: An erasure and the events that wait, for a webhook or a flow: the one rule that says whether an event is about the person, the sender that reads after its claim, measured time
module: privacy_webhook_queue, privacy_flows
---

## What about events still to be sent?
- `includes/fn/privacy_webhook_queue.php`, entry `webhook_queue`: every row of `api_webhook_queue` about the person (waiting, held, given up, chat messages) loses their name, address and number; an address reads null. A delivery already made is not called back.
- An event is theirs when the record it was made from is (`core/waiting-copies-follow-their-record.md`). A new event that carries a person's field: a row of `pg_privacy_webhook_fields()`, a text typed on the record too (an order's cancellation reason).
- The queue is read 200 rows at a time, once for the count and once more after the records are done. The sender reads the text after it has claimed the row (`api_webhook_dispatch()`).
- Measured (2026-12-25, sandbox, 60,000 waiting events and 200,000 log lines): dry run 1.6 s, erasure 3.3 s. (confirmed 1, 2026-12-25)

## Who says whether an event is about the person?
- One function, `pg_privacy_webhook_names_person()`, wherever the event waits: a webhook's queue, a flow's event, a flow's queued start, a flow's run. A new event goes into its lists and those of `privacy_waiting.php`; `privacy_flows.php` keeps none.
- `tests/workspace_flows_upkeep_test.php` lays it against `ws_events_record_of()` for every event the Workspace hears.

## What becomes of a flow's event?
- About the person: the event and the queued start are deleted, the open run is cancelled and emptied (`core/contact-holders-flow-runs.md`).
- About somebody else, with an address only this person has inside a longer text: the words are replaced and the flow goes on (entries `ws_events_in_said`, `ws_scheduled_queue_said`, `ws_flow_runs_said`), as a webhook's event is still sent. A name alone changes nothing, in either.
- A retention rule reaches no flow row: `pg_privacy_rules_never_entries()`.
- Measured (2026-12-26, sandbox, MySQL 8.0 and MariaDB 10.11, 100,000 events waiting for flows): dry run 1.9 s, erasure 2.5 s.

Related: docs/memory/core/waiting-copies-follow-their-record.md, docs/memory/core/privacy-copied-texts.md, docs/memory/api/api-webhook-queue.md
