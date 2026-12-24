---
name: contact-holders-flow-runs
description: A contact merged while a Workspace flow run waits: the run's subject, context, box values and queued starts follow to the contact that stays; what an erased person's run does
module: contacts
---

## What happens to a waiting run when its contact is merged? (#17814)
- It goes on about the contact that stays: `pg_contact_holders()` lists `ws_flow_runs.subject_id` (`subject_type` contact, `move`) and four JSON places with merge `flow`, written by `pg_contact_holders_move_flow()` (`includes/fn/contacts.php`).
- Before, the run kept the deleted contact: e-mail, SMS and WhatsApp to the record's person sent nothing ("The flow's owner may not read the record the run is about"), the contact group box failed, a leave rule no longer found the run.

## Which JSON places move, and while what?
- `ws_flow_runs.context` while the run is running, waiting or failed (a failed box may be tried again).
- `ws_flow_run_steps.result`, the `data` of done boxes of such runs (`{{node.ID.contact_id}}`).
- `ws_scheduled_queue.context` while waiting or taken; `ws_events_in.payload` until taken.
- A run ended otherwise keeps its context as it was started; only its subject moves, as every holder's row does.

## Why is the context written and not read through the subject?
- A run another flow's box started has no subject but carries the event (`event_payload`), and a queued start has no run yet. Written in the same merge, subject and context never differ.

## Which ids inside are the contact's?
- `pg_contact_flow_payload_moved()` (pure): `contact_id`, `customer_id`, `record_id` beside `record_type` contact, contact links in a table row's `cells`, and the event's own `id` for `customer.*` and `contact_group.joined` (`pg_contact_event_names_contact()`). An order or a row of the same number stays. A number kept as text stays text.
- `tests/contact_holders_test.php` lays this against `ws_events_record_of()` for every event the Workspace hears: a new event about a contact under another name fails it.

## What does not move?
- A contact's number under a name that does not say so: `record_id` of a "Get a record" box, a flow variable, a derived value, a For each list. A box after the wait that names its contact so finds nobody; the run's record or `contact_id` is the safe way.
- `start_key`: it names the start, not the person. The "stopped ordering" start: `workspace/workspace-flows-no-order-start.md`.
- Two open runs of one flow, one for each merged contact, both go on.

## What of the other things a run waits with?
- A box waiting for its sending hours or its next try writes its message when it goes on, so it reads the moved run. Approvals, WhatsApp messages and campaign recipients are holders of their own; an SMS or an e-mail already queued keeps its number or address.

## What does the erasure do with a run about the erased person?
- Nothing (`erase` `none`: Workspace records are not reached, `core/personal-data-erasure.md`). The contact is deleted, so an open run finds nobody when it goes on: nothing is sent to the record's person and the contact group box fails.
- The name and what the event carried stay in the run's context until the run is swept, 30 days after it ended; in the queue of starts until 30 days after the start (`ws_flow_starts_sweep()`). A run that waits keeps them as long as it waits (#19189).

Related: docs/memory/core/contact-holders.md, docs/memory/workspace/workspace-flows-leave.md, docs/memory/workspace/workspace-flows-runner.md
