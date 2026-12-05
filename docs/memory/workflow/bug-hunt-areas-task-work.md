---
name: bug-hunt-areas-task-work
description: Hunt of Workspace task checklist and notes (includes/workspace/task_work.php, PR #13640): what it fixed, what read clean
---

## What did the hunt read?
- `includes/workspace/task_work.php`: a task's own checklist (its description's "- [ ]" lines, ticks in `ws_task_checks`), the channel checklist it carries (`checklist_message_id`, ticks in `ws_checks`), progress, items made into tasks, notes; the panel actions that call it; `tests/workspace_task_work_hunt_test.php`.

## What did it fix?
- Notes: the drawer and `GET …/tasks/{id}/notes` read the oldest 500, so on a task with more notes a new note never showed. Both now read the newest 500, listed oldest first.
- Add an item: a description ending in an unclosed ``` block took the item inside the code, so it was saved but never shown or counted. The block is closed first.
- Task drawer, the channel list it carries: a guest's list was shown "by" an application's name; now by the guest's. A list in an earlier version of the conversation was drawn with tick boxes that only answered with an error; now read only, as `ws_check_check()` refuses it.
- Message deleted (`ws_checklist_tasks_detach()`): the list written into the task left `updated_at` as it was, so `updated_since` on the task list missed it; now it moves. A description near 8,000 characters got an item cut mid-word, which counted as another item; now only whole items that fit are written.

## What read clean?
- Progress counting (`ws_task_progress_refresh()`, `ws_checklist_done_count()`), a tick on the task's own list, the remap of ticks on a description edit (`tasks.php`), items made into tasks and their pairing by words, note add/edit/delete rights and who is told.

## What was left as it is?
- A note on a task with no channel sends its words in `workspace.task.note_added` (only a private channel's task withholds them): read as intended, not changed.
