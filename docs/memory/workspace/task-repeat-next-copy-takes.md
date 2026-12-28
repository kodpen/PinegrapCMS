---
name: task-repeat-next-copy-takes
description: Repeating task: the next copy is made from the newest one, so a change made for one visit goes on to the later ones; the task page says so under its chips and in the repeat box (#22800)
---

## What does the next copy take?
- `ws_recurrence_spawn()` reads the newest copy (`last_task_id` of `ws_task_recurrences`), never the first one: its title, description, people, priority, estimate, department, channel, labels, own fields, record tags, cover and the time of day.
- A checklist in the description goes along with its boxes unticked (`ws_recurrence_description()`). A file added with "Add" is written into the description, so it goes along too.
- People who left the team, or whom the setter may no longer give work to, are left out (`platform/workspace-recurring-job-hunt.md`).
- Not taken: notes, time spent, status.

## What did a person not know? (#22800)
- A stand-in put on one visit, or "bring the ladder this time" in its description, stayed on every later copy, and nothing said so.
- A quiet line under the task's chips (`nextTakes()` in `workspace_task_read.js`), where people and the description are changed, and the repeat box (`takes()` in `workspace_recurrence.js`) now say: "The next copy takes this one's people and description, files in the description included; notes stay with this copy."

## When is it said?
- Only where it is true and of use: a saved repeat still running, its newest copy, a next copy to come, and a person who may change the task.
- Not on an earlier copy (its changes go nowhere; the box names the newest one), not once the repeat ended or is switched off in the form, not when the end date leaves no next copy.
- The API (`workspace.tasks.recurrence.set`) and the assistant's `task_repeat` change say the same. The API also said a copy comes "whether or not the one before is finished"; it waits while the newest one is open.

## Is there a choice of "this copy only"?
- Architect (2026-12-28): no. Asking "This copy only" or "This and the following" needs a column; the owner is asked after 2026.11.0 and nothing is built towards it before.

Test: `test_workspace_repeat_words_next_copy_takes` in `tests/workspace_repeat_words_test.php`.
