---
name: task-repeat-what-goes-along
description: What the next copy of a repeating Workspace task takes from the newest one: people, text, labels, the description's files; a file only a note names stays with its copy (#22788)
---

## What does the next copy take?
- The newest copy is the template (`ws_recurrence_spawn()`, recurrence.php): title, description with its ticks taken off, people, priority, estimate, department, channel, labels, fields, and its record tags.
- So a change made for one copy goes on to every later one: a stand-in, a line, a photo added with "Add" under "Files" (it is written into the description). The task page and the repeat box say so; a choice of "this copy only" is not built (`task-repeat-next-copy-takes.md`). A moved day is the one change that asks.

## Which files stay with their copy?
- A file only a note names (#22788). `ws_recurrence_copy_refs()` (pure) leaves it out of the tags the copy takes; a file the description names goes along, also when a note names it too.
- Before, a photo of the finished work put in a note was tagged on every later copy, and the tags grew with each one.
- The notes of the whole series are read, deleted ones too, so a photo that an older copy carried on before the fix goes no further.
- Tags of people and departments are left out as well. Another record tagged only in a note (an order) still goes along.

## Which tests?
- `test_workspace_recurring_job_copy_leaves_the_files_of_notes` in `tests/workspace_recurring_job_test.php`; the read of a binned copy's notes stands with its reason in `tests/workspace_task_bin_census_test.php`.

Related: docs/memory/platform/workspace-recurring-job-hunt.md, docs/memory/workspace/task-repeat-kept-day.md, docs/memory/workspace/task-bin.md
