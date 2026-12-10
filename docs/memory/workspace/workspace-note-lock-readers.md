---
name: workspace-note-lock-readers
description: Notes lock beyond the notes screen: API and MCP (locked, 423 note_locked), assistants, get_file.php, export, blocks, record history, table import; the readers guard test
---

## What does the external API and MCP get?
- `ws_api_note_present()` carries `locked` (the note is behind a closed lock; the API never holds the session's open lock), and then `text` and `body` are null and `excerpt` empty; the title stays. Search hits and lists come from the same presenter (`workspace-note-lock-gate.md`).
- `ws_api_note_locked_stop()` answers 423 `note_locked` (in `api_error_catalogue()`) before a change, a delete, a place in a group (`api_note_groups.php`) and the versions list or one version (`api_threads.php`). MCP tools run the same handlers.
- `/workspace/sync` carries no notes; nothing to gate there.
- A lock change reaches `GET /workspace/notes?updated_since=`, and its `search` finds a locked note by its title only: `workspace-note-lock-changes.md`.

## Which other readers are gated, and how?
- Assistants: `ws_note_claude_ask()` refuses a note behind its owner's lock, open or not (`ws_note_locked_by_owner()`); Pinegrap AI (`ai.php`) fails a request whose note was locked since, and Claude's request (`api_claude.php`) gets neither the note nor the line.
- `get_file.php`: a file in a note's folder is served 404 when the note is behind the reader's closed lock (`ws_note_lock_folder_closed()`); the workspace bootstrap loads only when the folder is a note's and some person has a PIN.
- Export: one note or its print page needs the lock open (403 otherwise, `workspace_notes_export.php`); Export all leaves every note behind the person's lock out, open or not (`ws_note_lock_leave_out()`), and the zip carries `Locked notes.txt` with the count.
- Block pull and block search (`blocks.php`), a note's table into a workflow table (`wtable_import.php`), record history of a note (`ws_ref_notes_open()` in `refs.php`: body emptied, `lock_closed`), Pinegrap AI's note kind (`ws_record_ai_note_read()` in `record_ai.php`: title only), a canvas saved into a note (`workspace_file_save.php`) and `ws_meeting_transfer` close behind a closed lock.

## How is a locked note named outside the list?
- `ws_note_lock_name()` (pure part `ws_note_lock_name_of()`): inbox lines and the scheduled actions list. Behind the reader's closed lock the title alone, else "Locked note"; behind its owner's lock for anyone else "Locked note". `ws_note_title()` would give an untitled note's first line (PR #12492).
- The table import's note choices leave closed notes out (their labels are table headers); the notes import refuses a file matching a closed note with the note_locked sentence.

## How is a new reader kept from leaking?
- `tests/workspace_note_lock_readers_test.php` lists every product file matching `ws_notes`, `ws_note(` or `ws_note_for(` with the gate string it must contain, or `none:` and the reason. A new reader fails the test until it is listed.
