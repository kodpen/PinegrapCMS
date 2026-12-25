---
name: assistant-task-rest-writes
description: Pinegrap AI proposes the rest of a task (PP5f): note changed or deleted, task restored or copied, checklist item made a task, repeat, hand-over, time and timer; who presses, late cards
---

## What can Pinegrap AI write on a task beside its fields?
- Through `propose_change`, as kinds of `ws_change_types()` from `ws_ai_tk_kinds()` (`includes/workspace/ai_task_kinds.php`, joined through `ws_ai_wk_kinds()`), applied by the person who asked:
- `task_note_edit` update, delete (id: the note's; `text`). A new note is `task_note`, whose change points at the task, so the two are apart.
- `task_restore` update (id: a task in the bin; `restore` true).
- `task_copy` create (`task_id`, `title`): the task menu's Duplicate without its form (`ws_task_duplicate_read()`). Its labels, own fields, cover and card are written by `ws_task_made_write()` (tasks.php), shared with POST /workspace/tasks.
- `task_item` update (`item` from 0): the item becomes a sub-task.
- `task_repeat` update (`frequency`, `interval`, `weekdays` 1-7, `end_date`; or `end` alone: stop, complete). What is left out stays.
- `task_handover` update (`agent`, `instruction`; or `stop` alone: stop, take_back).
- `task_time` create (`task_id`, `minutes`, `worked_on`, `note`, `billable`), update, delete (id: the entry's).
- `task_timer` update (`timer` start, stop): the timer of the person who applies it.

## Where is it checked and written?
- `ws_ai_tk_check()` when proposed and at the press, in the drawer's words; `ws_ai_tk_write()` asks it again and calls the drawer's function. A task out of sight is "That task could not be found."
- `ws_task_time_add_check()` and `ws_task_time_delete_check()` (task_time.php) stand apart from their writes for this.

## When is a card out of date?
- A note's text and an entry's values are compared by their columns. The repeat, whom the task is with and the moment it was deleted are kept with the change as `from_state` (`ws_ai_tk_state()`, change_moves.php); a checklist item by its words. The timer keeps nothing: it is refused in words when it already runs or runs elsewhere.

## Which are asked every time?
- `task_note_edit` and `task_handover` are `person_only`: a person's own words, and a run that starts an assistant. No leave, tier, job or flow applies them; a held press leaves the card waiting.
- `task_copy` (`asks`): its card tells the channel. An entry's delete, as every delete. The rest are `may`.
- No flow makes one or waits on one (`ws_scheduled_change_skipped()`, `ws_scheduled_record_types()`).

## Who reads what?
- A note's and an entry's values show only to the person who asked and to whoever sees the task (`ws_ai_tk_sees()`). The decision leaves a note's words and an entry's note out, as it is never deleted.

## How are the ids found?
- `read_module` kinds `task_parts` (id: the task; notes and entries with ids, checklist by number, repeat, whom it is with) and `task_bin`; `time_entries` marks its entries too (`ws_ai_tk_seen()`).

## Which permission does it ask?
- tasks:read and tasks:write (`ws_ai_tk_scopes()`).

## Where is the board's half?
- A board's columns, task fields and imports: `assistant-board-writes.md`. This half: PR #18170.

Related: workspace-task-parts-assistants.md, pinegrap-ai-parity-writes.md, workspace-change-moves.md, workspace-api-task-bin.md
