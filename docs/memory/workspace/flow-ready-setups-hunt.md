---
name: flow-ready-setups-hunt
description: Bug hunt of the ready setups of Flows quick setup and the flow templates added since 19 December: made, switched on and run on a sandbox; what was fixed, what read clean, what was left
---

## What was walked? (#22474)
- 40 ready setups and 11 templates of `flow_templates_ways.php`, made through `ws_flow_quick_setup()` and `ws_flow_template_setup()`, published, started by their event and followed to the last box; the ways out of approvals and waits too.
- Again as a role-3 person with "manage Workspace", with the store off, with the ERP off, without Pinegrap AI.

## What was fixed?
- `booking_tell` thanked a guest for a booking only asked for, and named no time.
- `consent_withdrawn` opened a task for every box left empty at a sign-up, a checkout or a form.
- `shipment_problem` printed the carrier's code and an empty count of days.
- `queue_missed` did not say who to reach when the number belongs to no contact.
- `marketplace_order` printed the marketplace's code.
- A shift without a place left "Place: " or a sentence ending in a comma (`shift_short`, `shift_taken`, `shift_open`).
- The template `win_back` had the setup's key: an assistant asking by key never reached it.
- With the store off, setups of a reservation, a form's fee, an application or customer rhythm said to update the site.

## What read clean?
- Orders, returns, quotes, cart quotes, credit, courses, applications, forms, the clock's reports and check-in; the approvals' three answers; the 90-day rest of far dates; the ten-flow limit of a role-3 person.

## What was left?
- A task's title has a hole where the record's title is blank: the maker may not read the record, or the run has no contact. It is every flow text's, not the setups': issue #22505.
- The setups and templates with an assistant, `restock`, `first_week` and both win-backs were run in the second round (`flow-ready-setups-second-hunt.md`), which names the few still unrun, `form_rows` among them.

## How is it tried again?
- Tests: `tests/workspace_flow_ready_hunt_test.php`. An event is announced with `pg_announce()`, taken by `ws_events_process()`, run by `ws_scheduled_run()`; a Wait is over when `wake_at` and `wait_key` both hold a past time.

Related: docs/memory/workspace/workspace-flows-recipe-format.md, docs/memory/workspace/workspace-flows-recipes-people.md, docs/memory/workspace/workspace-flows-template-two-ways.md, docs/memory/workspace/workspace-flows-template-unusable.md
