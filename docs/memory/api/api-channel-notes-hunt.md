---
name: api-channel-notes-hunt
description: The bug hunt of the site API's channel-note endpoints (api_channel_notes.php): what was fixed, what read clean, what was left
---

## What was hunted?
- `includes/workspace/api_channel_notes.php`: list and write a channel's notes, move, copy, the Word download and both Word posts, the "posters may edit" switch; and the panel checks they share in `notes.php` (`ws_note_move_check()`, `ws_note_copy_mine_check()`, `ws_note_card_word_check()`, `ws_note_channel_word_check()`, `ws_note_channel_edit_check()`).

## What was fixed?
- A locked note could be posted as a Word file into a channel: `ws_note_card_word_check()` read the note's file for the sender, empty only behind a closed lock, so with the owner's lock open the panel's `ws_note_card_word` action posted it. Owner (2026-11-07, `workflow/decisions-made-workspace-8.md`): a locked note is never sent to a channel. The check now refuses with `ws_note_lock_share_refusal()` before the file is made. Over the API the lock is always closed, so 423 came first already.
- `POST /workspace/notes/{id}/move` said "locked: 403"; it answers 423 `note_locked` (`ws_api_note_locked_stop()`). The description now says so.
- `POST /workspace/channels/{id}/notes` details said "channel_edit gives access edit"; the field is ignored (`channel-note-owned.md`). The details now say so.
- Tests: `tests/workspace_api_channel_notes_test.php`.

## What read clean?
- Who may act: the person behind the key is read on every call (`ws_api_viewer()`, member of the workspace); channel reach is `ws_api_channel_or_404()` (mailbox, direct message, assistant talk, Claude's allowed channels); a note through `ws_api_note_or_404()` with Claude's reach. An archived channel refuses posting, so write, move and both Word posts answer 403 or 422.
- List: limit 1-200 (`WS_NOTES_PAGE_MAX`), newest change first, a cursor from another list refused (400); `text` and `body` are null on the page.
- Write: an empty note 422, a body over 60,000 characters refused (mediumtext column), title cut at 200 characters by the router; a card that cannot be posted leaves no note.
- Move and copy: the owner's own note only, lock and limits checked before the dry run stops; the move drops other shares, groups and the pin and keeps the folder in step. A retried copy writes a second copy unless the call sends an Idempotency-Key, as its details say.
- Word: the file's name and pictures (`workspace/note-word-file-hunt.md`); a channel not posted in: 403.

## What was left?
- Nothing open.

Related: docs/memory/api/workspace-api-channel-note-card-lines.md, docs/memory/workspace/channel-note-move.md
