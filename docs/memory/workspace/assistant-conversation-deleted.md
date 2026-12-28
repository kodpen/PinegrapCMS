---
name: assistant-conversation-deleted
description: A person deletes a conversation with an assistant for good (Delete, /delete, Delete all conversations): what goes, what stays, which tables name a line, and why in that order.
---

## Where is it, and who may?
- `includes/workspace/assistant_conversation_delete.php`, action `assistant_conversation_delete`: without `yes` it answers the question, with `yes` it deletes. Row menu, the list's "…", `/delete` (not in the Studio).
- Only the person themself, through `ws_conversation_parts()`; a wrong key deletes nothing. The API, MCP and an assistant's request reach none of it.
- The question: `ws_conversation_delete_ask()`. A file gone already is not counted.

## What does the question owe the person?
Architect (2026-12-27):
- An Undo never holds back a person's own conversation. Only changes whose Undo is still open (7 days, not undone) are counted, as "can no longer be undone": no other screen offers it.
- One line when a service outside the site got the text, named as "Continue with" names it: it is not deleted there. No word on what that service keeps.
- A running request may refuse the person's own press; an account's deletion and an erasure are never held up by it.

## Which parts go?
- The whole continued conversation, also parts held by an assistant that is switched off. It stops at a part another conversation goes on from: that one keeps it.
- A line written after the yes stays, as the conversation of now.

## What of the tables that name a line or a request?
- **Deleted:** `ws_messages`, `ws_channel_eras`, `ws_reactions`, `ws_checks`, `ws_message_hides`, `ws_message_quotes`, `ws_message_forwards`, `ws_file_edits`, `ws_canvas_tables`, `ws_canvas_parts`, `ws_canvas_consents`, `ws_highlights`, `ws_link_previews`.
- **Deleted too:** `ws_polls`, `ws_approvals`, `ws_acks`, `ws_ack_requests`, `ws_agent_feedback`, `ws_ai_drafts`, `ws_note_shares`, `ws_note_group_shares`, `ws_share_links`, `ws_voice`, `ws_refs` (by the line, and those that point at it), `ws_blocks`, `ws_inbox`; `ws_ai_changes` and `design_proposals` that were not applied.
- **Kept, the line's id set to 0:** applied `ws_ai_changes` and `design_proposals`, `ws_tasks` (a checklist is written into the task first), `ws_notes`, `ws_wtables`, `ws_wtable_rows`, `ws_wtable_row_bin`, `ws_assist_jobs`, `ws_scheduled_actions`, `ws_scheduled_runs`, `ws_mcp_calls` (arguments emptied), a copy forwarded elsewhere, a later line that answered one.
- **Kept bare:** `ws_ai_requests`: who, assistant, times and tokens, because the allowance and the use figures are summed from them. One an agent's own question woke keeps its line's number and its `ws_polls` row, or the count of a person's requests would rise.
- What cannot arise in a talk: the register test below.

## Which files go?
- One in the talk's own folder that nothing else names: no row (`pg_record_files_named()`), no proof, no tag, and no text of a page, product, note, task, table or message. In doubt it stays. It goes for good, not to the Recycle Bin.
- Also `data/assistant_talk/` of its requests and lines (`asked-screen-<talk>.json` loses their numbers), and the pieces still to be drawn.

## What if it is cut short, or something runs?
- The newest part first, 500 lines a transaction, the kept row last: what is left is still in the list and is deleted again.
- An open request is cancelled first. A run that has not seen its stop, or changes being applied, refuse the deletion with a sentence.
- MariaDB 10.11: 20,000 lines in 3.5 s.

## What must a new table or file that names a line or a request do?
- `tests/assistant_conversation_delete_register_test.php` reads every column of the schema by name and comment, and every file under `data/` named after a line, a request or a talk. Each stands in its list as emptied by the deletion or as kept, with the reason; one in neither is red. A merge conflict never shows it.
- A line's number under a name the test does not know (`about`, `n`) needs a COMMENT that says "message id" or "request id".
