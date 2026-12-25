---
name: assistant-whole-task
description: A task whole in one proposal (AA4): checklist, labels, column, due time, estimate, fields, refs, blocked_by of a new task; several items added or ticked in one change; which item a text names; Undo
---

## What does one proposal of a task carry?
- Everything the task window saves, in `includes/workspace/task_whole.php`. New: `checklist` (steps, a list of texts), `assignees`, dates, `due_time`, `estimate_minutes`, `labels`, `column`, `fields`, `refs`, `blocked_by` (also new:a), `department_id`, `remind_minutes`, `channel_id`. A task that is there: the same but `checklist` and `channel_id`, with `checklist_add`, `item_checked`, `item_cleared` (each a list) and `cover`.
- Pinegrap AI: `propose_task` in one call, or `propose_change` with `fields` (a JSON object, type task only). Claude and applications: `workspace.changes.propose`. Route `workspace.tasks.create` takes `checklist` (100 items of 500 characters).

## In which shape may it be sent?
- `ws_task_whole_sent()` reads it before the fields are checked: a label, column, department and task field by id or name, a status choice by its label, an estimate as "1.5 h", records as tags or {type, id}. A name not found is refused with the names there are, only those the person reads.
- Task fields keep the screen's rules (`ws_task_fields_check()`); there is no required one and none switched off.

## Which item does a tick mean?
- Its number (from 0) or its words. Words two items share, a text that could be either and a number that is gone refuse the whole, naming the items (`ws_task_whole_ticks()`).
- An item changed since the card was drawn makes the card stale; where another item reads the same, any change of the list does (`from_items`).
- With a new description the ticks follow their items by words (`ws_checks_places()`); an item the new text leaves out is refused.

## Who may, and is a half written?
- `ws_task_whole_new()` and `ws_task_whole_next()` check every part with the applier's rights, when proposed and when applied; somebody on leave is refused as on the screen (`ws_may_override()`, access.php).
- A part that fails after the others takes a new task to the bin and puts a changed one back.
- A bulk card of tasks goes through the same functions a row at a time (`assistant-bulk-work.md`); `ws_task_whole_create()` / `ws_task_whole_update()` both answer `undo`.

## What does Undo put back?
- `undo` (the parts altered, before and after, ticks included) is kept in the change's `snapshot` as `task_undo` when applied under a leave, a tier or a job. A new task goes to the bin with its steps. Refused once somebody changed one of those parts.

## Which card does propose_task draw?
- Title, description, people, due date and priority alone: a `ws_ai_drafts` row anybody in the channel opens. Any more: a `task` create, applied by who asked, which "Apply all" and a leave take (`create_reversible` as a list names the create-only fields a leave applies: `checklist`, never `channel_id`); `ws_ai_drafts` has no column for the rest. In a channel it stands in that channel, in a talk in none.
- Steps are drawn as boxes, six and "Show all 30"; field values a row each.

## Whose clock is due_time?
- The site's, as on the task's screen. An assistant is told when the person who asked lives by another (`ws_ai_person_clock_line()`) and turns the time they say into the site's.

## Where is it tested?
- `tests/workspace_task_whole_test.php`. PR #19928.

Related: docs/memory/workspace/assistant-new-records.md, docs/memory/workspace/workspace-task-parts-assistants.md, docs/memory/workspace/workspace-change-moves.md
