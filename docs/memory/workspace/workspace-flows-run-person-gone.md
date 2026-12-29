---
name: workspace-flows-run-person-gone
description: A flow run about somebody who is gone (left the channel, account closed or disabled, contact deleted) ends as left at its next step, in every flow (flow_run_gone.php, #22828, #22829)
---

## What is decided?
- The ruling: `docs/memory/workflow/decisions-made-product-443.md`. It is no setting of a flow.
- Before: `first_week` asked somebody who had left how the week went and gave a task to talk with them; `win_back_steps` gave a task to call a deleted contact (#22828, #22829).

## Which run is about whom?
- `ws_flow_run_about()` (pure, `flow_run_gone.php`): a join's run about its newcomer in the channel they joined; a run whose subject is a contact or an account (`user.created`) about that one.
- A run another flow's box started has no subject: about the newcomer it was handed, or the contact or account its event itself names. An order's or a form's contact is not asked there.
- A schedule, a table row, an order without a contact: about nobody, never ended by this.

## Who decides, and when?
- `ws_flow_run_gone($run)` alone, one answer for all three; it gives the words for the history. A read that failed is no answer: the run goes on.
- Asked by `ws_flow_step_run()` as a box is taken up, before it counts or acts, so a run that waited before the update ends at its next step; and by `ws_flow_step_settle()` before a failure is written, so a box that would fail (a task nobody finished) ends the run instead.
- Nothing looks for such runs meanwhile: until its next step the run reads as waiting.

## How does it end?
- `ws_flow_run_leave_gone()` through `ws_flow_run_leave()`: status `left`, its open box skipped with "The run left the flow: The person left the channel.", "… The person's account was closed." or "… The contact was deleted.". No inbox line; the webhook `workspace.flow.run.left` has an empty `left_on`. Tasks it opened stay.

## What of an order whose contact is gone?
- An order or a form keeps its contact's old number. One that starts a flow after the contact was deleted is about the record alone (`ws_flow_run_start_subject()`), so its run goes on; a contact deleted while the run waits ends it.

## What of a merged contact?
- The run follows the contact that stays (`docs/memory/core/contact-holders-flow-runs.md`) and goes on.

## Where is it tested?
- `tests/workspace_flow_run_gone_test.php`, over the runner in `tests/helpers/flow_runner_run.php`. Run on a sandbox (2026-12-28) with seven waiting runs started by the earlier code: left, disabled, deleted account and deleted contact ended; the merged, the present contact and the present member went on.

Related: docs/memory/workspace/workspace-flows-leave.md, docs/memory/workspace/workspace-flows-run-events-start-left.md, docs/memory/workspace/workspace-flows-runner.md
