---
name: workspace-flows-assist-deciders-api
description: A change of an assistant's job approved over the site API is decided as in the panel: one function for both doors, in whose name the record is checked, what a refusal says, can_apply and can_dismiss
module: assistant_panel
---

## Who approves a job's change over the API?
- Whoever approves it in the panel. `POST /workspace/changes/{id}/apply` and the card's button go through `ws_change_apply()` to `ws_assist_decide()`; the API has no rule of its own about the record.
- Architect (2026-12-31, channel message 13999): two doors do not hold two rules, for that is where access faults come from.
- The record is checked as the person the job runs for, by both doors. Named, a person approves whatever they may open themselves; not named, nobody does (403 forbidden over the API). Set aside goes the same way (`ws_change_dismiss()`).
- A change no box names a decider for (the flow's owner with Go on, an assistant's or an application's proposal) is applied by who asked, checked by their own rights, as in the panel.

## What does the API's dry run answer?
- `ws_assist_decide_laid()` (`assist_decide_record.php`, loaded by its callers, not by `bootstrap.php`): nothing about the record while the approval would only be counted (`ws_assist_decide_next()`), else what the write would check. It counts and writes nothing.

## What does an apply that the record refuses leave?
- What the card's press leaves: `ws_change_apply()` closes it as stale or failed, or lets it wait (the Recycle Bin). Only the dry run asks the record before; until #24000 the apply did too, and a stale change waited on for good.

## What does a refusal say?
- `ws_assist_decide_refused()`, for both doors: whoever does not read the change's values (`ws_change_values_read()`), or an application without the scope that does, reads "It could not be applied."; the code stays (409 stale, 422). Sentences of the change's state stay as they are; a right missing to the person the job runs for is said of that person ("The person the flow runs for may not change this record."), still 403.

## What do can_apply and can_dismiss say?
- `ws_api_changes_present()` asks `ws_assist_decide_entries()`, as the job's card does.

## What of a chain or a scheduled action?
- Neither has a rule of the API's own: a step of a chain is refused at both doors by the same checks and applied by its card alone; a drafted scheduled action or flow is saved from its form.

## What does the API still ask beside it?
- The route's scope (workspace:write), a caller signed in on a device, and the team devices session where `ws_api_proposal_decision_gate()` says so ([[workspace-api-callers]]).

Tests: `tests/workspace_api_change_decided_test.php` asks both doors with the same people (#23963).

Related: docs/memory/workspace/workspace-flows-assist-deciders.md, docs/memory/workspace/workspace-change-said-by-right.md
