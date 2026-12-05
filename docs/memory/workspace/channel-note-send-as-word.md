---
name: channel-note-send-as-word
description: A channel's document as Word: Insert's "Document", the note window's split foot (ws_note_channel_word), the note card's "Send as Word" (ws_note_card_word) and "Download as Word"
---

## Where is a document written in a channel?
- The writing box's Insert menu: "Document" right after "Table", the note icon, offered where the paperclip's "Write a note" is (`noteHere`: who may post, not a thread, an earlier era or a direct message). Both open the same window, `PGWsChannelNotes.write()` in `workspace_channel_notes.js` (board B1, `channel-document-drawing.md`).
- The paperclip's "Write a note" stays until OT4 of plan `plans/workspace-one-table.md` takes it away.

## What does the window's foot hold?
- "Cancel", then the look's split button (`.pg-button-split`): the main part does the chosen thing, the chevron (`pg-button-split-more`, aria-label "Other ways to send") opens the screen's menu above it (`hooks.menu(…, above)`) with "Save as a note" and "Send as Word", the chosen one ticked (`sendChoices()`).
- Picking a line changes the main part's words; nothing is sent until it is pressed. The window opens on "Save as a note" every time (`var choice = 'note'`).
- "Save as a note" calls `ws_note_channel_write` as before; "Send as Word" calls `ws_note_channel_word`. Without `hooks.word` the foot is the plain fill button.

## What is refused, and where?
- An empty title, then an empty text, for both choices, under its field before anything is sent (`emptyField()`; "Write a title." under the Title row with `aria-invalid`, "Write the text." under the writing box). A server refusal with a `field` (title or body) shows there too; any other is a toast. The note action itself still takes an empty title over the API.

## What does Send as Word do on the server?
- `ws_note_channel_word()` (notes.php), action `ws_note_channel_word` (channel_id, title, body), needs the right to post (`ws_action_channel(…, 'post')`); an item in a direct message (`direct.php`).
- `ws_note_word_fields()` (pure): the title cleaned and cut to 200 as a note's is; both needed; a text over `WS_NOTE_MAX` refused, never cut.
- The text's tags are written out for the writer (`ws_note_export_tokens()`), the file made by `pg_note_docx_document()` (DN1, `workspace-note-word-file.md`) with no pictures (a note not yet written has no files: a picture stands as its name), named by `ws_note_word_send_name($title, 0)`: the download's name, its dots made underscores when the upload checks would refuse it (a title "config.php" posts `config_php.docx`, not a refused `config.php.docx`; PR #13457).
- Posted as the person's file message by `ws_message_send_file_bytes()`: the upload checks of any file. No note is kept. The file opens in the preview as any Word file.

## What does a note card's menu offer?
- "Send as Word" right after Edit, for who may post in the channel, not in an earlier era (`hooks.canPost`): action `ws_note_card_word` (channel_id, note_id), the right to post (`ws_action_channel(…, 'post')`), the note by `ws_note_for(…, 'view')`, the file by DN1's `pg_note_docx_bytes()` read for the sender (its own pictures in; empty behind the notes lock), named by `ws_note_word_send_name()`, posted by `ws_message_send_file_bytes()`. The note is only read. An item in a direct message.
- "Download as Word" next, for any reader: DN1's route `workspace_notes_export.php?note=N&docx=1` through `PGWsChannelNotes.downloadWord()`, the one fetch My notes uses too.
- Both lines are `wait: true` (busy, menu open while the file is made); a failure is a toast. Board B2, PR #13384 (DN3).

## How is it tested?
- `tests/workspace_channel_notes_test.php` (the fields, the file read back with `pg_office_docx_read()`, the action's gate and routes) and `tests/workspace_channel_notes_js_test.php` (`emptyField()`, `sendChoices()`, the Insert item after Table, the card's Word lines `test_workspace_channel_notes_js_card_word_lines`; the card's action `test_workspace_channel_notes_card_word_action`).

Related: docs/memory/workspace/channel-document-drawing.md, docs/memory/workspace/channel-note-card.md, docs/memory/plans/workspace-document-note.md
