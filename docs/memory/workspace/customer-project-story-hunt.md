---
name: customer-project-story-hunt
description: Bug hunt of a customer project in the Workspace from its first day to its archive and its second start (#18898): the seven faults between the parts, what read clean, what was left
---

## What did this hunt follow?
- A channel made from a template, six weeks of work by three colleagues and a guest, its archive, and a second project made from it (2026-12-23, #18898): what happens between the parts, not inside one.

## Whose leave stops the save of a task?
- Only what the change itself brings: everybody on it when the task is new, was closed, or its dates, estimate or department change; otherwise only the people newly brought on (`ws_assignment_told()`, asked by `ws_assignment_check()`; the task page, the Planning Board and the API alike).
- Before, leave planned after a task was given stopped every later save of it, its words too, for whoever may not hand it over anyway.

## Where do the copies of a repeating task go?
- A repeated task stays in its channel, an archived one too, there with no card and no line (`platform/workspace-recurring-job-hunt.md`).

## What does "Make a template of this channel" keep of the tasks' order?
- "After these tasks" from the links between the open tasks; a task stands after the ones it waits for, whatever its due date (`ws_template_tasks_in_order()`). Before, every link was lost.
- A sub-task whose item its open parent's checklist still holds is left out: the item carries it (`ws_template_rows_without_items()`). Before, the new project had the work twice. A reworded or orphaned one stays a task of its own.

## What does an archived channel no longer do?
- A task finished there writes no "completed" line in it (`ws_task_set_status()`).
- No approval reminder goes to a person who cannot answer: the channel archived, or they are out of it (`ws_approvals_run()`).
- The task page offers no cover, no file and no "Make a task" on an item where the reader may not write in the channel (`channel.can_post` of `ws_task_detail()`, `mayPost()` in `workspace_task_read.js`).

## What read clean?
- The built-in template's people, dates and links; the "can start" notice (numbers only); Today, My Tasks, inbox and search of a colleague outside the channel; the time card and a timer still running at the archive; the approval card in an archived channel; the board's own columns through a template.

## What was left?
- An archived channel's head and board offer "New task", which is refused, and the strip "This channel is shared outside the team" stays: `workspace.js` was held, issue #18905.
- A template keeps the first person of a task alone, and no due time, reminder or repeat: what a template holds.

Tests: `tests/workspace_project_story_test.php`.

Related: docs/memory/workspace/channel-templates-hunt.md, docs/memory/workspace/channel-pin-archive-hunt.md, docs/memory/workspace/workload-plan-hunt.md, docs/memory/workspace/workspace-subtasks.md
