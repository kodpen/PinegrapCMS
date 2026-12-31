---
name: waiting-copies-follow-their-record
description: "What waits in a queue (a webhook's or flow's event, a queued start, a run) goes as the record it came from in a personal data request; the name rule, the ticks, the count, time [decision]"
module: privacy_waiting, privacy_webhook_queue, privacy_flows, privacy_numbers
---

## Whose is what waits in a queue?
- Architect (2026-12-31): a waiting copy does not behave otherwise than the record it came from. That holds for a webhook's event, a flow's event, a queued flow start and a flow's run.
- Its record is among what the erasure takes: it goes too. Its record is another person's: it is not touched. Its record stayed out in doubt: it stays and is counted with it.
- Its record is gone, or it has none: it goes by the contact or account it names, then by the name it carries. The person's name: theirs. Another name: not touched, and counted. No name: it waits for the tick "Also the records that carry only the address" or the one for the number.
- In doubt it is left and counted, as a deleted start does not come back.
- The contact of a bounce was only looked up by the address: the address decides.

## What of an address that is only mentioned?
- One this person alone has is taken out of the words; the event, the start or the run stays, and the rest of somebody else's note stays with it (#23955).
- A shared one stays in another record's words, as the erasure leaves that record's stored text.
- What a record carries of its own holder (`email`, `phone`, `address`, `from`) is no mention.

## What is said on the screen?
- What waits is counted in the same figures as the records: "{n} records of this address are left out" and the line beside the tick of a number. Each place counts for itself: one booking may wait as an event, a start, a run and a delivery.
- The sentence of the address stands also where one person has it and something in another name waits under it.
- The tick of a number is offered too when only what waits carries it and another contact has the number (`pg_privacy_number_with_waiting()`).

## Where in the code?
- The judge stays `pg_privacy_webhook_names_person()`; it asks `pg_privacy_waiting_verdict()`: theirs, others, left, or about no record. A new kind of event that is made from a record of a person: a row of `pg_privacy_waiting_record()`, and of `pg_privacy_waiting_named()` where it carries a name.
- `pg_privacy_waiting_scope()` reads what the erasure takes before anything is written and keeps every answer in the scope's `waiting`, so an event announced meanwhile is judged alike. The lists `waiting_<table>_ids` are kept until an unfinished erasure is whole.
- A scope without `waiting` (the lists alone) takes whatever touches the person.

## How fast is it?
- A record is read once an erasure, those of 200 or 500 rows in one query. Dry run, MariaDB 10.11, one row in twenty about the person, before and after on one machine: 60,000 waiting deliveries 1.2 s and 1.2 s; 100,000 flow events 1.1 s and 1.1 s. 60,000 deliveries at a shared address 0.7 s before, 1.4 s after: half of the rows found are now taken by their name. (confirmed 1, 2026-12-31)
- The passive contacts rule reads no queue: 285 and 292 contacts in its 5 seconds before, 284 and 305 after (60,000 contacts sharing an address and a number in pairs, 60,000 waiting deliveries, none touched).

Tests: `tests/privacy_tied_records_test.php`, `tests/workspace_flows_upkeep_test.php`.

Related: docs/memory/core/tied-record-goes-by-owner.md, docs/memory/core/number-names-counted.md, docs/memory/core/address-names-counted.md
