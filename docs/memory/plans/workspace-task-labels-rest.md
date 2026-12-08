---
name: workspace-task-labels-rest
description: Plan (owner 2026-12-08): the places task labels never reached though plan workspace-board-depth was closed (/task, tone dots, templates, export, customer's history, Flows); steps TL1, TL2
priority: 6
---

## What was found? (2026-12-08, the clean-up of stale branches)
- Plan `workspace-board-depth` cut its step BD5 into two PRs. The first landed (#13195, labels on the task screens). The second was written on the branch `plan/workspace-board-depth-bd5b` (four commits, 2026-12-04) and never got a pull request; the plan was closed two days later (#14163).
- `development` has none of it: no task label in `includes/workspace/commands.php`, `templates.php`, `channel_export.php`, `schedule.php`, `calendar.php`, `customer_history.php`, `flow_conditions.php`, `flows.php`, `steps.php` or `flow_runs.php`, nor in `assets/js/workspace_my_tasks.js`.
- Memory disagrees with itself: `workspace/workspace-task-labels-screens.md` and `workspace-task-labels.md` still wait for "BD5's second PR", while `workspace/workspace-board-places.md` ("What does a label put where?") reads as if it were built.
- Owner (2026-12-08): the missing steps are written as a plan, for the coordinators to give out.

## Which steps?
- TL1 (M) labels outside Flows: `#name` in `/task` and in a checklist item made into a task, tone dots on My Tasks' row, the Planning Board and the Work Calendar, chips on a task's line of the customer's history, labels in channel templates and in the channel export.

- TL2 (M) labels in Flows: the condition "The task's label is" and the "Labels" field of the "Task" and "Open a task without waiting" boxes.

## Can the two run side by side?
- Yes: they share no file but the Turkish shards, written with `php tools/tr_add.php`. TL2 edits `assets/js/workspace_flow.js`; an open PR holding a function of it is checked first (`workflow/held-file-bundled-sources.md`).

## Where does a step start from?
- The branch `plan/workspace-board-depth-bd5b` stays on the remote as the model: `1a50de6e66` (`/task`), `f7011a72d0` and `710ddc4ac0` (dots, templates, export) for TL1, `39fbda1123` for TL2. With its tests and memory files it is 944 product lines.
- It is never merged: a trial merge conflicts in ten files, since BD3 (#13528, #13555) and BD10a to BD10c (#14055, #14080, #14085) landed in them later. A step branches from `development` and writes its part again beside the column and task-field code.
- What each place shows and how it is built: `workspace-task-labels-rest-places.md`.

## What does each step close with?
- Tests, taken from the branch: TL1 `tests/workspace_label_places_test.php`, TL2 `tests/workspace_flow_labels_test.php`; the flow, template and label tests there are stay green.
- Its screens opened on a sandbox at 1,440 and 390 px, light and dark, and the PR's "Screen check" filled (`workflow/screen-step-opens-screen.md`).
- Memory: TL1 writes `workspace/workspace-task-labels-places.md`, TL2 `workspace/workspace-flows-task-labels.md`. Each corrects its own lines in `workspace-task-labels-screens.md`, `workspace-task-labels.md` ("What is left for BD5?") and `workspace-board-places.md`, so they say what the code does.

## Close-out
- The architect deletes both plan files once TL1 and TL2 have landed; the branch `plan/workspace-board-depth-bd5b` is deleted with them.

Related: docs/memory/workspace/workspace-task-labels.md, docs/memory/workspace/workspace-board-places.md, docs/memory/workspace/workspace-board-overview.md
