---
name: bug-hunt-areas-notes-lock
description: Bug hunt in the notes lock (2026-11-29, PR #12492): locked notes named by their first line, table headers in the import picker, the notes import compare; fixed
---

## What did the hunt find and fix?
- Inbox lines (note_shared, note_updated, note_group_added, note_answer, note_answer_ai, `notify.php`) and the Scheduled actions list (`ws_scheduled_present()`) named an untitled note by its first line (`ws_note_title()`) behind a closed lock, and showed a note to a reader its owner had locked away. Now `ws_note_lock_name()`.
- "Import from a note" in a workflow table (`ws_wtable_import_note_choices()`) labelled locked notes with their tables' header rows. Closed notes are no longer offered.
- The notes import (`ws_note_import_entry()`) compared a file with a closed note's text (same/update) and named it by its first line. The entry now fails with "This note is locked. Open it with your PIN."

## What was read and found clean?
- PIN store, wrong-PIN count and pause, the e-mailed code, open/close in the session (`note_lock.php`).
- Gates of the screen actions, the list and dashboard card filter, the palette, API presenter, 423 stops and search SQL, export, `get_file.php`, record history, conversation timeline, blocks, group shares, share refusals.

## What was left?
- The API lists notes in the reader's closed locked group with their titles, where the screen hides them until the list is opened. Documented as the presenter's behaviour; not changed.
