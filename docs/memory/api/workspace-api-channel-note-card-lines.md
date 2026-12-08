---
name: workspace-api-channel-note-card-lines
description: A note card's other lines in the API and MCP (#14518): Copy to my notes, Send and Download as Word, the note window's Send as Word, the "posters may edit" switch; which are tools and why
---

## Which routes are there?
PR #14518, all in `includes/workspace/api_channel_notes.php`, beside the move (`workspace/channel-note-move.md`):
- `POST /workspace/notes/{id}/copy` (`workspace.notes.copy_mine`): "Copy to my notes"; a new note of the owner's, 201 with the copy. A note not a channel's, or the owner's note limit: 422 on id.
- `GET /workspace/notes/{id}/word` (`workspace.notes.word`): "Download as Word"; the file as bytes, written to a temp file by `pg_note_docx_file()` and streamed by `api_send_file()` (removed at shutdown). 423 behind the notes lock.
- `POST /workspace/notes/{id}/word` with `channel_id` (`workspace.notes.word.send`): the card's "Send as Word"; answers `message_id` and `name`.
- `POST /workspace/channels/{id}/notes/word` with `title`, `body` (`workspace.channels.notes.word`): the note window's "Send as Word"; no note kept.
- `POST /workspace/notes/{id}/channel-edit` with `channel_id`, `can_edit` (`workspace.notes.channel_edit`): the owner's "posters may edit" switch on their own note's card; answers note_id, channel_id, can_edit, message_id.

## How do they share the panel's logic?
- Each write runs the panel's check, then `api_dry_run_stop()`, then the panel's function: `ws_note_copy_mine_check()` / `ws_note_copy_mine()`, `ws_note_card_word_check()` / `ws_note_card_word()`, `ws_note_channel_word_check()` / `ws_note_channel_word()`, `ws_note_channel_edit_check()` / `ws_note_channel_edit_set()` (notes.php).
- Both Word checks end in `ws_note_word_post_check()`: the file made, the upload checks (`ws_upload_check()`) and the message check, so a dry run meets the refusals the post would.
- The Word posts and the copy take the caller's writer (`ws_api_message_writer()`): an application key's file message and copy carry its app_id, as `POST /workspace/channels/{id}/files` does.

## Which are MCP tools, and why?
- Tools: the copy and both Word posts. They write in the owner's name what the owner could ask an assistant for (a note of theirs, a file message), as `POST /workspace/notes` and the move are tools.
- `'mcp' => false`: the download (a tool result cannot carry the bytes, `api-mcp-no-tool-routes.md`), and the switch: who may change the person's note is their own word, as sharing a flow is (`workspace/workspace-api-callers.md`); `ws_api_own_words_only()` refuses a key and an OAuth connection with 403.
- No new webhook event: the copy is a note save, the Word posts are file messages.

## Where are the tests?
- `tests/workspace_channel_notes_test.php`: `test_ws_channel_notes_card_lines_api_routes`, `_api_handlers` (check, dry run, write in order), `_checks_refuse`; `tests/workspace_api_test.php` lists the switch among the own-words routes.

Related: `workspace/channel-note-send-as-word.md`, `workspace/channel-note-move.md`, `api-mcp-no-tool-routes.md`
