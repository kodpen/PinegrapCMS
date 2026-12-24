---
name: assistant-talk-to-work
description: From a talk to work (AA6): decisions read, a message marked, its checklist item made a task, an approval asked about a task, a task's source message in refs and the task under the message; checks, Undo
---

## What can an assistant do out of a conversation?
- Read: `read_module` kind `decisions` runs `workspace.decisions.list` for the person who asked (`ws_api_decisions_list_for()`): `of_id` a channel, `search`, `from`, `to`. Only channels they read and that are open to Pinegrap AI (private ones are closed until switched on). Each decision has `tasks`, the tasks already made from it that the reader may see (needs `tasks:read`), in the API too.
- Kinds, in `includes/workspace/talk_work.php`: `message_mark` (update, `mark` decision, note or none), `message_task` (update, `item` from 0), `approval` (create: `task_id`, `title`, `text`, `approvers`, `rule`, `closes_at`).
- Claude and applications: the same kinds by `workspace.changes.propose`, or the routes `messages.mark`, `messages.item_task`, `approvals.create`.

## Which function writes, and who may?
- `ws_message_mark()`, `ws_checklist_item_task()`, `ws_task_approval_create()` (which now takes `approvers` and `rule`), each after the button's own check, asked when proposed and again when applied (`ws_ai_tw_check()`).
- A message that is deleted, out of reach, in an earlier version of the conversation or never there is refused in the same words (`ws_ai_tw_message()`). Pinegrap AI must have read it first (`ws_ai_tw_seen()`).
- A guest's, a mail's or a system line is not marked.

## Which are asked every time?
- `message_mark` is `person_only`: the mark reads as the person's own decision, so no leave, tier, job or flow gives it.
- `approval` tells the people asked, so it is `asks` and `ask_always`. `message_task` is `may`.

## What does Undo do?
- On the card for 7 days, whoever pressed Apply (`ws_ai_tw_undone()`, `ws_ai_tw_undo()`). A mark goes back to what it was with its own marker and time, kept in the change's `from_state`; a task goes to the bin, known by `snapshot.task_undo`. One somebody changed since stays.
- An approval has none and its card says so: it is taken back on its own card.

## When is a card out of date?
- Somebody marked the message since, or the item's words stand at another number.

## Who reads the values?
- The card: whoever reads the message's channel, or sees the approval's task, and the person who asked. The decision gives them only in the message's own channel (`ws_ai_tw_named()`); elsewhere it names the message by its tag.

## How are a task and its source tied?
- A task's `refs` take `message` (`ws_task_ref_kinds()`): the message, the decision, or the first message of a discussion. The task shows it under Tagged records and opens it. Before, the tag was refused by a proposal and dropped by the API without a word.
- The message shows its tasks as chips under it, the newest ten, only those the reader may see (`made_tasks`, `ws_message_made_tasks_map()`, drawn by `listTasksNode()`). A `<#message:N>` in a task's description ties it too.
- `ws_task_sources_touch()` has the message drawn again when the task's title, status, refs or bin changes.
- The API refuses (422 on `refs`) a message the caller does not read.

## What is the assistant told?
- Work from a conversation: read it, read what was decided, propose the tasks as one bulk card with the source in each row's `refs` (`ws_ai_tw_guide()`); a bulk row names its source by number ("Message #8").

## Where is it tested?
- `tests/workspace_talk_work_test.php`. PR #20118.

Related: docs/memory/workspace/assistant-bulk-work.md, docs/memory/workspace/channel-memory-mark.md, docs/memory/workspace/workspace-checklist-to-task.md, docs/memory/workspace/message-reference-tag.md
