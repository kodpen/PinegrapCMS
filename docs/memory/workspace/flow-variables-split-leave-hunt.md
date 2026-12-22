---
name: flow-variables-split-leave-hunt
description: Bug hunt of flow variables, Set a variable, Split, Leaving the flow, return arrows, counts and versions (PR #17818): what was fixed, what read clean, what was left
---

## What was read?
- `flow_variables.php`, `flow_set_variable.php`, `flow_split.php`, `flow_leave.php`, `flow_returns.php`, `flow_counts.php`, `flow_versions.php`, `flow_trial.php` whole; their callers in `flows.php`, `steps.php`, `flow_loops.php`, `flow_values.php`, `watch.php`; their forms in `workspace_flow.js`.

## What was fixed? (PR #17818)
- `{{var.x}}` alone was refused as the row, record or contact a box names, in a number, money or date cell and in a table condition, though "Add value" offers it there: only `WS_STEP_VALUE_PATTERN` was looked for, which knows no variable. A new check of "is this a value of the run?" asks `ws_flow_variable_alone()` / `ws_flow_variable_names_read()` too.
- A variable of 1.125 read as 1125 in a derived value and in Calculate where a comma marks decimals.
- A Calculate formula reading a variable was named as unreadable, so the flow could not be published.
- `1.500` typed in Set a variable was 1.5 on a Turkish site; a start value `12,5` from the API became 0 and the editor refused it.
- A webhook's address was called with `{{var.x}}` still in it.
- Split: an arm added after one was removed got a name already taken.
- Try on Set a variable without a run said the box would fail (Add), or set 0 (Set to), for a value only a run gives.
- The return arrow's count and an arm's share showed the number typed, not the one kept.

## What read clean?
- Publishing: values kept, reset and deleted by `ws_flow_variables_plan()`; a run of an older version whose variable is gone fails its Set a variable box with a sentence and reads the start value.
- Two runs adding at once (one UPDATE), the DECIMAL limit, emoji (utf8mb4), a brace in a text, a value filled once.
- Split: shares not at 100 and arrows of a missing arm are named; the arm is settled once and kept on the step; a run keeps its version's arms.
- Leaving: subjects by contact then record, caused events (`_depth`), open boxes skipped once, assistant jobs ended.
- Return arrows: passes, the last pass's states, nested and For each overlaps refused, values at a pass.
- Counts by box id over every version; restore as a draft save (409 on a changed draft); resume through the publish check.

## What was left?
- #17823: a box tried again or skipped at a later pass of a return arrow: the boxes after the loop stay skipped and the run ends done (`ws_flow_step_mend()`).
- #17824: a leave event taken before the queued run is written is missed (`ws_events_process()`, `ws_flow_anchor_start()`).
- #17828: in the List view an open box's form is not drawn again after a change (`drawSettings()` draws the side card only).
- One event ends at most 200 runs about one thing, the oldest first (`WS_FLOW_LEAVE_RUNS`), counted before their rules are read; not met in practice.
- A start value that is no number at all (`abc`) sent by an application is still kept as 0, as written in `workspace-flows-variables.md`.
