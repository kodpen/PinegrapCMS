---
name: bug-hunt-areas-flow-split-leave-quick
description: Bug hunt of the flow's Split box, leaving a flow and the quick setup (2026-12-08): what was read, the fault fixed (a left run kept its assistant job open), what was left and why
---

## What was read?
- `includes/workspace/flow_split.php`, `flow_leave.php`, `flow_quick.php` whole, their tests (`workspace_flow_split_test.php`, `workspace_flow_leave_test.php`, `workspace_flow_quick_test.php`); in `assets/js/workspace_flow.js` `splitFields()`, `splitEdgesWithout()`, `outcomeText()`, `leaveField()`, `boxForm()`; in `workspace_flow_quick.js` `choices()`, `graphOf()`, `moves()`, `sentSteps()`, `addStep()`, `drawStep()`.
- Read only: the split's run, try and trial (`flow_runs.php`, `steps.php`, `flow_trial.php`), `ws_events_process()` and `ws_events_record_of()` (`watch.php`), `ws_flow_run_cancel()`, the assistant job's end (`assist_jobs.php`).
- Read clean: arm settings, problems, the pick by roll, arm arrows after a removed arm, the try's and trial's arm; leave rules, offered events, a run's subject, the rule match, `_depth`; the quick setup's step reading, ids, chain, "Only when" boxes, refusals for odd input (steps not a list, a loop with none, an array name or comparison), a Split step chained on always.

## What was fixed?
- A run that left its flow while its "Complete with an assistant" box waited kept the box's job open: `ws_flow_run_leave()` skipped the step but, unlike `ws_flow_run_cancel()`, never ended the job, and the hourly look (`ws_assist_recheck()`) reads only waiting steps, so it never ended it either.
- Symptom: every later run of the box then ended "A job of this box is still open, so this run started none." (or queued behind it for good). It now calls `ws_assist_jobs_end_with_run()` after taking the run. Test: `test_workspace_flow_leave_ends_assistant_jobs`.

## What was left, and why?
- A run about a contact (its start event named the contact of an order) leaves on a leave event of another order of the same contact. That is the rule as built ("an event that names a person or a record ends their run", `workspace-flows-leave.md`), not a fault.
- `ws_flow_leave()` reads at most 200 open runs per contact or record, oldest first, whatever their flow; a contact with more open runs could keep a matching later run from leaving. Not met in practice; left.
- The quick setup's client-side `graphOf()` joins a Split or a sorting AI step to the next on its first arm, the server on always; the client graph only lists the values a step may read, so nothing differs for the person.
- A refusal of the quick setup for a step that reads `{{node.read.…}}` on a start with no record names the "Only when" part, not the steps. A wording point; left.
