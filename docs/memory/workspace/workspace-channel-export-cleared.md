---
name: workspace-channel-export-cleared
description: The export of a channel whose conversation was cleared: only the current conversation in its messages, decisions and files, and a Range line that says earlier versions are left out (#19229)
---

## What does the export of a cleared channel hold?
- Architect (2026-12-24, #19229): only the current conversation, in all three parts. Messages, decisions and files start after the last clear (`ws_channel_floor()`).
- A decision or a file belongs to the conversation its message stands in, whenever it was marked. An old message marked as a decision after the clear stays out; a decision made in a discussion is a message of the channel itself (`ws_thread_copy_sync()`) and is judged by that message.
- The same with dates: a range that ended before the clear holds nothing.

## What does its head say?
- The Range line: "The current conversation; earlier versions are left out", with dates "01.12.2026 – 09.12.2026 (the current conversation; earlier versions are left out)". Never "All messages". A channel that was never cleared reads as before.
- `ws_channel_export_collect()` marks the range it is given (`earlier`), and `ws_channel_export_range_label()` reads the mark, so the label is asked after the collect. The Markdown file, the print page and the API's `GET /workspace/channels/{id}/export` say the same.
- The drawer's help says the same for every channel: empty dates give the whole current conversation, earlier versions are not in it.

## What of the Decisions and Files tabs?
- Unchanged: they and the API's files list show the earlier versions' too. Only the export passes the floor (`$after` of `ws_channel_decision_rows()`, `ws_agent_question_decision_messages()` and `ws_channel_file_rows()`).

## What of a pinned file, or one without a message?
- Every file the Files tab lists hangs on a message (`ws_messages.file_id`); there is no list of files without one. A pinned file is its message: it is exported with the conversation that message stands in, and a clear takes the pin off a message of an earlier version.

## What was wrong before?
- A cleared channel's export was headed "All messages", held the messages since the clear, and listed the decisions and files of every version: ones whose messages were not in the file.

Tests: `tests/workspace_channel_export_test.php`.

Related: docs/memory/workspace/workspace-channel-export.md
