---
name: user-hand-over
description: "Hand over the work" of Edit User (user_hand_over.php) - open tasks and customer visits ahead of a person go to one colleague; what stays and why, one line in the bell, how a long list goes on
module: user_hand_over
---

## What does the screen do?
- A tick each for the open tasks and the customer visits ahead of one person, one colleague, one press. Architect (2026-12-25): through the functions the task and plan forms use, everybody told once; bookings stay one by one.
- Reached from Edit User (button "Hand over the work"), from its questions before deleting and before disabling, and from the notice after disabling. For a disabled person too.
- What is not handed over (bookings, flows, scheduled messages, campaigns, applications, submitted forms they are Form Editor of) is listed under "Not handed over here".
- What the person holds is read by `pg_user_left_behind_queries()`, never by a second condition (`user-held-records.md`).

## Who may?
- Whoever may open Edit User for the person (`pg_user_held_account()`) and is in the Workspace's team, while the Workspace is on. The colleague is a member of the team the editor may give work to: never the person, somebody disabled or a guest.

## What stays, and why?
- A task in a channel the editor is not in: counted, never named; one they do not see they may not change.
- A task in a channel the colleague does not read, unless they are on it already. An administrator's look into a private channel does not open it to the colleague: the check asks as role 3.
- A task whose days fall on the colleague's leave: the task form asks there, so it is given from the task. Days that have passed are no reason. Too full a day is no reason either: the plan's Clashes list shows it.
- A visit on a day the colleague does not work (leave, holiday, their week), at the time of an item of theirs or of a customer's booking with them, or of a customer they may not open. Each is listed with its reason. The colleague's own private plans are not asked, as saying so would tell of them.
- Others on a task or a visit stay on it.

## What does each task and visit set off?
- `ws_task_update()` and `ws_event_save()`: rights, "given by" and its time, the event `workspace.task.assigned` for every task, so webhooks and flows start as by hand. A visit has no event, by hand neither.
- The bell rings once: `ws_task_given_hold()` keeps back "gave you a task", `ws_task_taken_hold()` "took over a task of yours". In their place the kind `work_handed` (`includes/workspace/work_handed.php`): one line for the colleague (with a push) and one for the person (bell only, not when disabled), with both counts.
- So the morning summary's "new tasks", which counts unread "gave you a task" lines, does not count them.

## How does a long list go on?
- One request works 8 seconds and at least one record; the screen sends itself on until none is left. 600 tasks took 3 seconds on a sandbox without flows.
- The state is kept in the session under the key the form was drawn with: a press sent twice is one hand-over. Two editors at once wait for each other (`GET_LOCK`).
- Each record is read again just before it is written: finished or given away meanwhile, it is left out. A cut request keeps what it did; the next press gives the rest and counts on in the same unread line.

## What is not covered?
- Nothing is offered over the API or to an assistant; an assistant's own `hand_over` is `workspace/assistant-bulk-work.md`.
- No undo of the whole: a task or visit is given back one by one.

Tests: `tests/user_hand_over_test.php`.

Related: docs/memory/core/user-held-records.md, docs/memory/core/user-delete-question.md, docs/memory/workspace/employee-leaves-hunt.md, docs/memory/workspace/shift-hand-over-decisions.md
