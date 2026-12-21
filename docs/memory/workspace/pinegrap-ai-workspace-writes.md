---
name: pinegrap-ai-workspace-writes
description: Pinegrap AI writing tasks and Workspace notes (PP5a): a task made, its status, assignees and closing; a note changed in place; the permission each asks; Claude's routes beside them
---

## What can Pinegrap AI write in the Workspace?
- Through `propose_change`, as change kinds of `ws_change_types()` the person who asked applies, or the job's leave card applies (`assistant-job-leave.md`):
- `task` create: title (required), description, status, priority, start_date, due_date, assignees, channel_id. Written by `ws_task_create()` as the person who applies it, the same as New task on the Tasks screen.
- `task` update: the same fields but channel_id. assignees replaces the list (people by user id, members of the team only). Close a task: status done (Mark as done) or cancelled. Its parts (due time, estimate, labels, column, checklist, cover) and `task_file`: `workspace-task-parts-assistants.md`.
- `task_note` create: a note on a task (unchanged); `add_task_note` stays for a note written at once.
- `note` create and update: title and body. An update replaces the whole body, so propose_change takes a note's id only after read_record type note read it whole (`ws_ai_seen_record()` in `record_ai.php`; a note cut short or behind its lock is not marked). Written by `ws_note_save()`, so the version, the lock and the "changed meanwhile" refusal are the notes screen's.
- Under a job's leave a task change and a note are applied at once (tier 2). A new task with channel_id is asked one by one: a create-only field is tier 3 (`ws_change_tier()`). Deciding "create or propose_task": create when the request asks for a task to be made, propose_task when it asks for tasks to be suggested (`ws_ai_ws_writes_guide()`).

## Who may apply one?
- A task: whoever may change it (`ws_can_edit_task()`), and give it to those people (`ws_task_update_check()`, `ws_can_assign_to()`); a new one, whoever may make it (`ws_task_create_check()`).
- A note update: the note's owner or a person it is shared with to change (access edit, `ws_note_for($viewer, $id, 'edit')`). Others see only that a change waits.

## Which permission does it ask?
- Pinegrap AI proposes a task or a task note only while its application holds tasks:write, a note workspace:write (`ws_ai_ws_writes_scopes()`, `ai_ws_writes.php`). Without it propose_change answers with the permission, where to grant it (the Pinegrap AI row of Site Settings > Assistants and agents) and Claude's insufficient_scope hint. Assistant keys are made with both.

## What is left out?
- Deleting a task or a note: never a tool (it cannot be undone; the API says so for notes).
- Tables, flows, plan items, memory and mail: PP5b.

## What does Claude use?
- The routes it already has: `workspace.tasks.create`, `.update`, `.complete`, `workspace.notes.create`, `.update`. `workspace.changes.propose` takes the same kinds.

## How are assignees shown on a card?
- An `ids` field of kind `person` (`ws_change_id_tables()`): checked against the `user` table by user_id, shown as people's names (`ws_change_people_names()`), never as a mention that would notify. The "from" side is the task's people now (`__assignees`, read by `ws_change_record()`).
- PR #17272.
