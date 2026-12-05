---
name: bug-hunt-areas-note-word-file
description: Bug hunt of a Workspace note as a Word file (2026-12-05): the .docx builder, Download as Word, Insert's Document and Send as Word: what was fixed, what read clean
---

## Which area and files?
- A Workspace note written as a Word file (plan `workspace-document-note`, DN1 #13253, DN2 #13345, DN3 #13384): `includes/fn/note_docx.php`, `workspace_notes_export.php?docx=1`, `ws_note_channel_word()` and `ws_note_card_word()` in `includes/workspace/notes.php`, the menu items in `assets/js/workspace_channel_notes.js`.
- Hunted in PR #13457 `[iş] Bug hunt: a Workspace note as a Word file`.

## What was fixed?
- A numbered sub-list under a second bullet counted on from the first (c., d. instead of a., b.), and so did one in a later list: each numbered run now has its own num, started from 1 at every level.
- Send as Word of a note titled like another kind of file ("config.php", "index.html", "deploy.sh") answered "This file type is not allowed.": the file was named `config.php.docx`. The dots go only for a name the channel would refuse (`ws_note_word_send_name()`).
- Download as Word of a note with many large photos failed with an error page: every picture was held in memory and read back (80 MB of photos peaked at 160 MB). Pictures are packed from their files and the route streams the file from the disk.
- The title's signs were read as formatting (`Q1 **draft**` lost its asterisks, an address became a link); it stands as written now, as the notes screen shows it.

## What read clean?
- XML escaping of text, titles, link targets and picture names; characters XML refuses; emoji, Arabic, Hebrew and Turkish text; empty and whitespace-only notes; a 100,000-character line; tables (12 columns, 200 rows, as the screen); code, calculation blocks, checklists, quotes, rules, `::: Title`.
- Element order of every pPr and rPr against the schema; the file opens in LibreOffice.
- Rights: the route's `ws_note_for(…, 'view')` and the notes lock; both Send as Word actions need the right to post and are refused in a direct message; the posted file goes through `ws_upload_check()`.
- File names: Windows device names, collisions, an empty title (`note-N`), the UTF-8 `filename*`; the menu's fetch, busy state and toast.

## What was left?
- A locked note's download answers 403, and the menu says "The Word file could not be made." rather than naming the lock: the fetch cannot read the reason; small.
