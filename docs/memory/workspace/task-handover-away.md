---
name: task-handover-away
description: Who may hand a task to, or leave it with, somebody who is away (leave) on its days, however it is moved: the one function ws_task_handover(), which department counts, which moves ask nothing
---

## What is the rule?
- A task is handed to somebody who is away only by a lead of its department or somebody with the team board, however it is moved.
- `ws_task_handover()` (schedule.php) gives `ws_assignment_check()` of the task as it would be with `may_override` and `refusal`; `ws_task_handover_refusal()` gives the sentence alone. No other place asks `ws_assignment_check()` or `ws_may_override()`: `tests/workspace_task_handover_test.php` fails on one that does.

## Which department counts?
- The one the task has after the change. A task with no department has no lead: only the team board (a manager and above has it).

## When is nothing asked?
- A closed task, and a change that leaves days, estimate, department and people as they were (`ws_assignment_told()`): its words, its hour, its column, its order. Handing part of it to a colleague is not refused for the one who stays on it.

## What does each place do with the answer?
- The panel shows the clash and asks; without `may_override` it says why and offers no button. The answer "anyway" (`force`) is asked again on the server.
- /assign, /postpone, /task, an assistant's proposal, draft and copy of a task, an action item of a meeting note: the sentence.
- A checklist item made a task (message or sub-task): the sentence; whoever may override is sent to /task, whose card shows the clash.
- The API and MCP: 422 on `assignees` naming who is away and when, also for whoever may override, until `force` is sent.

- A follow-up a person opens (Remind me on the customer card and on Hot Contacts, Make a task of Content review and of a prototype comment): the sentence. Its API route answers 422 on `due_date` (it names no person) until `force` is sent.
- A due date moved in the person's own calendar: the move is refused and written back, and the bell says so (`workspace-calendar-read.md`).

## Does setting a repeat ask?
- Only when it gives the task its day: a task with no date takes today (the site's) as its due date. A task with a date, or the same rule, is not asked.
- `ws_recurrence_task_after()` (recurrence.php) says what the task will be; `ws_recurrence_save()` writes it, the doors ask about it: the panel's save and live check, `POST /workspace/tasks/{id}/recurrence` (422 on `assignees`, `force`, `warnings`), an assistant's card (sentence).
- The question stands in `ws_recurrence_save_check()`, so no caller forgets it. A copy moved with "this and the following" is not asked twice; one whose dates come off so is asked on `POST /workspace/tasks/{id}` (`ws_recurrence_moved_rule()`).

## What is no person's hand-over?
- The next copy of a repeating task, a flow, a scheduled message and a follow-up a job opens (`$job` of `ws_followup_task_open()`): not asked.

## Which are left out on purpose?
- Architect (2026-12-25): a template applied and a board imported make many tasks at once and are not asked. Their result says how many of the new tasks fall on days their person is away, with a link to the plan's Clashes list; nothing for 0.
- `ws_tasks_away_told()` counts them in one read, from today on, as the Clashes list does: work is spread past a leave while a working day of the task is left, so a longer task with free days is not counted. The link (`workspace_board.php?from=…&clashes=1`, which opens the list) is given only where the person's board shows everybody concerned.
- The API answers `away` and `clashes_url` beside the sentence; the import's line in the channel has the sentence alone.
- A closed task opened again: it gives nobody anything new.
- A new function that writes a task and neither asks nor stands on the test's list with its reason fails `tests/workspace_task_handover_test.php`.

Related: docs/memory/workspace/leave-corrected-and-told.md, docs/memory/workspace/workload-plan-hunt.md, docs/memory/workspace/assistant-whole-task.md
