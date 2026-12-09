---
name: workspace-delete-trace
description: Plan (owner 2026-12-09): a deleted Workspace message leaves the line "This message was deleted." only when somebody else had written after it; one step, DT1
---

## What is asked?
- Owner (2026-12-09, `workflow/decisions-made-workspace-66.md`): a message deleted while nobody else has written after it goes without a trace, as a mistyped one should. One deleted after somebody else wrote leaves a line saying a message was deleted, never its words, so the second person is not left wondering.
- Today every message deleted for everyone goes without a trace: the row stays in `ws_messages` with `deleted_at`, and the channel list's loop in `assets/js/workspace.js` skips `message.deleted`.

## DT1 (M): the trace of a deleted message
- No column: `deleted_at` says when. A pure `ws_message_delete_traces($message, $later)` in `includes/workspace/messages.php` is true when a later message of the same place (channel, discussion, direct message), written before the delete, is another sender's.
- Another sender: a person, a guest, an e-mail, an agent (`ws_app_is_agent()`). Not counted: the sender's own messages, a system line, an application that is no agent (CI lines, webhooks), a message written after the delete.
- A discussion opened on the message that holds another sender's message counts as written after it.
- Only deletes made once the step is installed: `config_text` row `ws_delete_trace_from`, set to the time of its first read; a message deleted before it stays without a trace.
- `ws_message_payload()` gives a deleted row `trace` (boolean), read for a page's deleted rows in one query. A message a reader deleted for themselves only (`ws_message_hides`) never has it.
- The list draws a deleted row with `trace` under its sender and time, the body "This message was deleted." (`message_deleted`, `.ws-msg-deleted`), with no menu, reaction, reply or discussion entry. One without it is skipped as today. Neither breaks a run of application lines.
- The same in the discussion panel and a direct message. The author's delete and a staff delete follow one rule; the activity log line of a staff delete stays.
- The delete confirmation says what stays: `ws_message_delete_check()` answers `trace` beside `kept`, and the dialog adds "Somebody wrote after this message: a line saying it was deleted stays in its place."
- API: `trace` beside `deleted` on the message object of `GET /workspace/channels/{id}/messages` and the direct message reads, so the phone application draws the same.
- Tests, red first (`tests/workspace_message_delete_trace_test.php`): the last message; followed by the sender's own messages only; by another person; by a system line; by a plain application line; by an agent; by a message written after the delete; hidden for one reader; deleted before the row's time.
- Screen check on a sandbox with two people, at 360 px too: the last message deleted (nothing stays), an answered one deleted (the line stays for both).

## What does the step keep?
- Delete for me, the file a task keeps (`workflow/decisions-made-workspace-58.md`), the message tag's "This message was deleted." (`workspace/message-reference-tag.md`), webhooks and exports.
- Memory: `workspace/message-delete-trace.md`, written by the step, which also corrects "A deleted message leaves no trace" in `workspace/workspace-app-lines-fold.md` and deletes this plan. No `[NEW]` line.
- DT1 (M) The trace of a deleted message. Claim as `[plan:workspace-delete-trace] DT1 — <topic>`.
