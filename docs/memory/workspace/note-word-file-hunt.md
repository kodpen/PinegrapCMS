---
name: note-word-file-hunt
description: The bug hunt of a note written as a Word file (note_docx.php, its download and a channel's Send as Word): what was fixed, what read clean, what was left
module: note_docx
---

## What was hunted?
- `includes/fn/note_docx.php` and its callers: `workspace_notes_export.php?note=N&docx=1`, `ws_note_channel_word()`, `ws_note_card_word()`.
