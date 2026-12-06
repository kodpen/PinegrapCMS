---
name: bug-hunt-areas-board-labels-subtasks
description: Hunt of Workspace board labels, Duplicate task, sub-tasks from a task's checklist, files and cover (plan workspace-board-depth BD4, BD5, BD7, BD8, BD9, PR #13476): what it fixed, what read clean
---

## What was the area?
- Labels (`includes/workspace/labels.php`, `api_labels.php`, the label panel actions, Team and working hours' label rows, `workspace_task_labels.js`), "Duplicate" in a task's menu, sub-tasks made from a task's own checklist (`subtasks.php`), a task's files and cover (`includes/fn/ws_task_files.php`, read only: held by #13431).

## What did it fix? (PR #13476)
- A task moved to another channel kept the old channel's own labels: every later label change sent them back and was refused ("A channel's own label goes only on that channel's tasks."), and readers of the new channel saw the name. `ws_task_update()` now drops them with `ws_task_labels_kept_in()`; labels sent with a move are checked against the new channel.
- One of a task's people, its creator or an assign-right holder who does not read a private channel could not change the labels of its task once it carried that channel's label ("One of the labels does not exist."). `ws_task_labels_known()`: a label the task carries stays known.
- New words in a sub-task's description untie its item, but the parent's "3/5" bar kept the old count. `ws_task_update()` counts the parent again (`ws_subtask_parent_to_count()`).

## What read clean?
- Rights: a team label needs the Workspace settings right, a channel's managing the channel; a channel label put on another channel's task is refused; the API answers 404 for a label of a channel the owner does not read; every write route has its dry run.
- Escaping of label names in chips (PHP `h()`, JS `textContent`), the Settings rows and drawers; the name check (control characters, 40 characters, case-blind clash with archived ones too).
- An archived label stays on its tasks and can be taken off; a drop on "By label" sends add and remove; a sub-task item takes no tick; one level only; "already made" refused; a cover whose file is gone falls back to the first picture.

## What was left?
- Duplicate's description shows tags as raw tokens: already `bug` issue #13209 (`actions.php` and `workspace.js` are held by open PRs).
- Two items with the same words: a sub-task made of the second ties to the first, as message checklists pair by words (`workspace-subtasks.md`); not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-task-labels-screens.md, docs/memory/workspace/workspace-subtasks.md
