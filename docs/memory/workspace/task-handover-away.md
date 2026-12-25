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
- /assign, /postpone, /task, an assistant's proposal and draft, an action item of a meeting note: the sentence.
- A checklist item made a task (message or sub-task): the sentence; whoever may override is sent to /task, whose card shows the clash.
- The API and MCP: 422 on `assignees` naming who is away and when, also for whoever may override, until `force` is sent.

- A follow-up a person opens (Remind me on the customer card and on Hot Contacts, Make a task of Content review and of a prototype comment): the sentence; its API route answers 422 as above, `force` included.
- A due date moved in the person's own calendar: the move is refused and written back, and the bell says so (`workspace-calendar-read.md`).

## What is no person's hand-over?
- The next copy of a repeating task, a flow, a scheduled message and a follow-up a job opens: not asked.

Related: docs/memory/workspace/leave-corrected-and-told.md, docs/memory/workspace/workload-plan-hunt.md, docs/memory/workspace/assistant-whole-task.md
