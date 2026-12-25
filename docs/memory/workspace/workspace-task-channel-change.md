---
name: workspace-task-channel-change
description: Who may change the channel a Workspace task is in, a save naming the same channel, the line the channel left gets, and the open tasks named when somebody leaves a private channel
---

## Who may change a task's channel?
- Somebody who can read the channel the task is in now (`ws_can_read_channel()`) and may post in the new one. "No channel" (`channel_id` 0) is a change like any other.
- Asked in `ws_task_validate()` (tasks.php, `ws_task_channel_change()`), so every door that writes a task meets it, one added later too. The one that takes a channel for a task that is there today is the panel's `ws_task_save`. The refusal names the field `channel_id`.
- Architect (2026-12-25): a person on the task who is in the private channel may take it to a wider one: whoever reads a channel may pass on what it holds.
- A channel whose row is gone has no readers: the task stays in it.

## What of a save that names the same channel?
- It is no change: neither channel is asked for, so a person on the task finishes it, moves its dates or writes its text with the whole form, also when the channel is archived. A discussion of that channel counts as the channel.

## Which doors do not carry a channel?
- The drawer of a task that is there shows its channel as a link (`workspace-task-read-page.md`); only New task picks one.
- `POST` / `PATCH /workspace/tasks/{id}`, and so its MCP tool, refuse `channel_id` as a field they do not take.
- A proposed change, a bulk change and a flow's step change the fields of `ws_change_types()['task']['fields']`; `channel_id` is among `create` alone.
- A copy of a repeating task, a sub-task, a template's task and Duplicate are new tasks: they ask only for the channel they are made in.

## What does the channel it leaves say?
- One quiet line (`ws_task_channel_left_line()`, task_channel.php): "{person} moved {task} to another channel: {channel}", or "{person} took {task} out of this channel. It is in no channel now." The task and the channel are tags, drawn by each reader's own rights: "Private channel" for who cannot read it.
- None in an archived channel, as every channel event line (`channel-event-lines-rule.md`).

## What is said when somebody goes out of a private channel?
- `ws_channel_left_tasks()` (task_channel.php): the open tasks of the channel the person stays assigned to, in one sentence with their numbers (five at most, then how many more) and a link: the channel's task list for who took them out, My Tasks for who left. Nothing is changed by itself.
- Shown as a notice after "Remove from the channel", "Leave the channel" (both menus) and /leave. No open task there, a public channel or a discussion: no sentence.
- After leaving, the screen holds no channel (`self.channel = null`), so it no longer adds "This channel is no longer open to you."
- The API's member route answers without the sentence.

Tests: `tests/workspace_task_channel_change_test.php`.

Related: docs/memory/workspace/channel-join-leave-lines.md, docs/memory/workspace/workspace-task-overview.md
