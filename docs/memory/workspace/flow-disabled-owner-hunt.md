---
name: flow-disabled-owner-hunt
description: Bug hunt of a disabled owner's flows on every start path and in open runs: ws_flow_owner_disabled(), where it is asked, what was fixed, what holds, what is left
---

## What was decided?
- Architect (2026-12-19, agent channel note 39): a flow whose owner's account is disabled (`user.user_disabled_at > 0`, `core/user-disabled.md`) runs on no start path; nothing runs in a disabled account's name. Stored flow state is not changed, so enabling the account brings the flows back, but for one a Manager took over meanwhile (`flow-owner-takeover.md`).

## Where is it asked?
- `ws_flow_owner_disabled($owner_id)` (`includes/workspace/flow_member.php`) on `pg_user_id_is_disabled()`.
- `ws_flow_anchor_start()`: every start through the hidden scheduled row (a time, Run now, an event of records, tasks, orders, ERP, people and content, a form, a run event, a mention, a table row, a join, customers who stopped ordering). The refusal "The owner of this flow is no longer on the staff, so it cannot run." is the failed step of the scheduled run, where an owner who left is written. The anchor stays active.
- `ws_flow_run_start_check()`: by hand, the panel's Start a flow, the API and an application agent; same sentence.
- `ws_flow_chain_start()`: the start-a-flow box fails when the started flow's owner is disabled.
- `ws_flow_web_start()`: 409, since #16838 (`flow-web-start-hunt.md`).
- `ws_flow_trial()`, `ws_assist_trial_box()` and `ws_flow_box_try()` (Try on one box): a trial from the canvas acts as the owner, refused with "The owner of the flow is no longer on the staff, so the box did not run.".

## What happens to a run already open?
- Chosen: `ws_flow_step_run()` fails the next box it carries out (reached, or a wait, delay or retry ending in the hourly look) with "The owner of the flow is no longer on the staff, so the box did not run.", as for an owner who left. The run is not cancelled: once the account is enabled, Try again on that box carries the run on (`ws_flow_step_mend_refusal()` allows a failed run).

## What was fixed?
- Before this, only the web address refused a disabled owner; the schedule, events, forms, mentions, table starters, hand and API starts, the start-a-flow box, open runs and trials all ran in the disabled account's name, as role and staff checks read the role only. Tests: `tests/workspace_flow_disabled_owner_test.php`.

## What is left?
- Try on one box and a disabled creator's own scheduled actions were closed after this hunt (`core/user-disabled.md`).
- An agent or assistant job already started whose person is disabled ends as one whose person left (`assistant-disabled-writer.md`); the flow box after it fails too.
