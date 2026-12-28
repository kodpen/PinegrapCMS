---
name: contact-holders-flow-runs
description: A contact merged, erased or deleted while a Workspace flow run waits: the run follows to the contact that stays; an erased person's runs are cancelled and emptied (#19189)
module: contact_merge_move, privacy_flows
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
- `pg_contact_flow_payload_moved()` (pure): `contact_id`, `customer_id`, `record_id` beside `record_type` contact, contact links in a table row's `cells`, and the event's own `id` for `customer.*`, `contact_group.joined` and `affiliate.*` (`pg_contact_event_names_contact()`). An order or a row of the same number stays. A number kept as text stays text.
- `tests/contact_holders_test.php` lays this against `ws_events_record_of()` for every event the Workspace hears: a new event about a contact under another name fails it.

## What does not move?
- A contact's number under a name that does not say so: `record_id` of a "Get a record" box, a flow variable, a derived value, a For each list. A box after the wait that names its contact so finds nobody; the run's record or `contact_id` is the safe way.
- `start_key`: it names the start, not the person. The "stopped ordering" start: `workspace/workspace-flows-no-order-start.md`.
- Two open runs of one flow, one for each merged contact, both go on.

## What of the other things a run waits with?
- A box waiting for its sending hours or its next try writes its message when it goes on, so it reads the moved run. Approvals, WhatsApp messages and campaign recipients are holders of their own.

## What does the erasure do with a run about the erased person? (#19189, `includes/fn/privacy_flows.php`)
- Architect (2026-12-24): their open runs are cancelled, and every run about them loses its name, event and box values; the run stays with its flow, its boxes and how it ended. The erasure's dry run counts both.
- A run is theirs by its subject (contact, order, submission), by what its event carried (the one rule of webhooks and flows, `core/privacy-waiting-events.md`), or as started by such a run. A run their account started by hand keeps its state; its context and results lose the name (#22687). Queued starts and events no run took yet are deleted.
- An event about somebody else that holds their address in a text goes on, the address and name replaced.
- Such a run reads `erased` in its context and is not tried again. Tasks and approval requests it opened stay as people's work, with their titles.

## And when the contact is only deleted?
- Nothing is cancelled: the run goes on with the name it kept, what is sent to the record's person goes to nobody, and it is swept 30 days after it ended.

Related: docs/memory/core/contact-holders.md, docs/memory/workspace/workspace-flows-leave.md, docs/memory/workspace/workspace-flows-runner.md
