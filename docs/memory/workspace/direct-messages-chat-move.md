---
name: direct-messages-chat-move
description: The team's old chat talks moved into direct messages by step 11.0.297: which talks, a line's mapping, read cursors, files, the separator line, and the chat refusing two people of the team
---

## Which talks move, and when?
- Step 11.0.297 (`upgrade_2026_11_0_ws_direct_chat_move()`): every `chat_conversations` row of channel `backend`, open or closed, oldest id first, whose two sides are both of the team now (`ws_direct_move_takes()`: `ws_rights_for_id()` of each side, `ws_direct_can_pair()`). Owner (2026-11-29, poll 274).
- Not moved, stays the chat's: a talk with an account outside the team or gone, every `site` talk.
- It runs whether the chat is on or not; it skips until the kind `direct` (11.0.294) is there. Long runs pause between talks (`install_pause()`).

## How is one talk moved?
- `ws_direct_move_conversation()`: the pair's direct message found or made (`ws_direct_move_channel()`, not `ws_direct_open()`, which asks the chat's switch), then one transaction: its lines written in order, the files moved, cursors and the channel's last message fields set, the chat rows deleted. A rerun finds only what has not moved.
- A line (`ws_direct_from_chat_line()`, pure): a person's text as a plain message, `created_at` kept; a tag `<@…>`/`<#…>` and a block a line starts (`|`, `- [ ]`, a code fence, `:::`) are broken by a zero-width space (`ws_direct_chat_plain()`), so nothing links, mentions or makes an item.
- An attachment is the message's file (`file_id`, `file_name`); a recording too (played by its name, no `ws_voice` row). A file that is gone leaves its name as the text. A system line (the closing note) is not moved.

## How are files kept to the two people?
- The chat's attachments sit in its upload folder (often public), opened only through the chat's gate, which no longer finds them once moved. So each moved file goes into the direct message's folder (`ws_channel_folder_id()`), and `get_file.php` then opens it to its two people only (`pg_ws_channel_file_verdict()`). With no folder to go to, the talk stays the chat's.

## What are the cursors and the separator?
- Each side's `last_read_id` is the new id of the last moved line its chat cursor had reached (`ws_direct_moved_cursor()`). A direct message already holding lines keeps a member's cursor unless that member had read everything there.
- "Earlier talk, moved from the chat." goes before the moved lines only when the direct message holds a line newer than the first line that moves, at that line's time (`ws_direct_move_separated()`): a pair's second chat talk follows its first without one.
- A talk none of whose lines move (opened and closed with nothing said: only "Conversation closed.") writes nothing, no separator either (`ws_direct_move_messages()`); its chat rows are still deleted. Until the hunt's PR it left a lone separator on top of a direct message in use.

## What does the chat stop doing?
- `pg_chat_can_pair()` refuses two people of the team while direct messages are on (`pg_chat_pair_is_direct()`, via `ws_direct_url_for()`); `chat_open` sends them to the direct message (`pg_chat_direct_url()`, no longer asking the Workspace's switch).
- The chat's Users list shows a person of the team only the accounts outside it (`pg_chat_viewer_in_directs()`). The dashboard's Users card keeps Start Chat for a team pair; it opens the direct message.

## Tests?
- `tests/workspace_direct_move_test.php`: the pick, the line, a talk's moved lines (`ws_direct_move_messages()`), the cursor, the separator. Rerun twice on a sandbox (PR for CD5).

Related: docs/memory/workspace/direct-messages.md, docs/memory/platform/chat-attachment-access.md
