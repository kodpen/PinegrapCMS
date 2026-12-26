---
name: assistant-new-conversation-windows
description: New conversation pressed while the talk is open in another window, while an answer runs or a piece is drawn, and what the next request is no longer told of the conversation before
---

## How does another open window follow?
- The window New conversation was pressed in tells the others of the browser (BroadcastChannel `pg_assistant_talk`, `{began: <assistant>}`); each reads its talk once, one out of sight when it is next shown. Another browser learns it from `floor` in the next answer it gets (`assistant_talk_sync`, `ai_ask`). Nothing polls for it.

## What stops, what stays?
- What a window held of before goes: the reply row, an edit, a failed line. Words and a picked file in the box stay.
- A piece still drawn in the background is drawn on for its own conversation; the clean talk's work list does not name it (`ws_talk_pieces_since()`).
- A running answer is cancelled and an open question withdrawn (`ws_channel_clear()`). A card nobody decided stays with its conversation, where it reads "Not applied".

## What is told after it?
- Nothing of before, on any road: a reply's line (`ws_talk_reply_line()`), "Go on" of an earlier answer (`ws_talk_job_go_on_check()`, in the Studio `pg_design_ai_work_take_up_check()`) and a card's handle ask `ws_channel_floor()`; `read_file` and `view_image` with the id of a line of before are refused (`ws_talk_message_put_away()`), as `read_canvas` was.
- A new tool that takes a message id asks `ws_talk_message_put_away()`; an ordinary channel's earlier version is read as before.
- What the next line itself carries is told: the screen it stands on, the open canvas, the file picked for it.

Tests: `tests/assistant_conversations_test.php`. Related: docs/memory/ui/assistant-conversations-list.md, docs/memory/workspace/assistant-talk-told.md
