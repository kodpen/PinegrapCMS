---
name: workspace-note-word-file
description: A note downloaded as a Word file (note_docx.php, DN1): what each part of the note becomes, the pictures taken, the name, the route and the menu line with its busy state
module: note_docx
---

## Where does a note leave as Word?
- My notes, the note's "⋯" menu: "Download as Word" after "Download as Markdown" (`noteMenu()` in workspace.js); keyed `download`, so the open note's head menu (`pg_doc_head.js`, which drops unknown keys) keeps it with Markdown and Print. The note window's "Send as Word": `channel-note-send-as-word.md`. The channel card's "Send as Word" and "Download as Word": the same file, `channel-note-send-as-word.md`.
- `workspace_notes_export.php?note=N&docx=1`, after the same checks as the Markdown file: `ws_note_for(…, 'view')` (404) and the notes lock (403). A file that could not be written answers "The Word file could not be made." (500).
- The menu line fetches the file (`PGWsChannelNotes.downloadWord()`, shared with the channel card): while it runs the line is disabled with `aria-busy` and the menu stays open (`wait: true` on a `ctxMenu()` item, whose action gets a `done` callback); a failure is that sentence as a toast. The note is only read.

## What is written, and by what?
- `includes/fn/note_docx.php`: `pg_note_docx_bytes($viewer, $note, $refs)` ('' for a row without the reader's access or behind the notes lock), `pg_note_docx_document($title, $text, $files, $base)` (no database), `pg_note_docx_name()`. No library (`platform/office-files-scope.md`).
- `pg_note_docx_file()` / `pg_note_docx_write()` write the file at a path; the route streams it from there, and pictures are packed from their own files (`ZipArchive::addFile`). Before PR #13457 every picture was held in memory and read back: a note with 80 MB of photos peaked at 160 MB and the download failed on a 128 MB limit.
- The text is read as the Markdown export reads it: tags written out by `ws_note_export_tokens()` for the reader (a record they may open as a link with the site's host, one they may not see by its generic name, a person as @name).
- Parts: [Content_Types], core properties (the title), styles (Calibri 11, Title, heading 1-3, List Paragraph, Quote, Code in Consolas, Hyperlink, Table Grid), numbering, settings (compatibility mode 15), the main part on A4 with 2.5 cm margins, no head or foot.

## What does each part of a note become?
- The title in the Title style, as written (no bold, italic or link read in it, as the notes screen shows it as plain text), then the text in its order: lines of a paragraph joined by line breaks, an empty line between paragraphs.
- `#` to `###` headings 1-3; **bold**, _italic_, ~~strike~~, ==highlight== (yellow), `code` (Consolas), [words](address) and bare addresses as hyperlinks.
- Lists as the screen finds them (`ws_text_blocks()`), plus a paragraph whose lines from its first item on are all items with two or more indents: each indent a level (`pg_note_docx_levels()`). Bullets share num 1; each numbered run gets a num that starts from 1 again at every level, so a numbered sub-list starts from 1 under each item above it (before PR #13457 it counted on: c., d. under the second bullet).
- A checklist line led by ☑ or ☐; a quote in Quote; a code block line by line in Code; `---` a paragraph with a bottom border; a table with a bold head row repeated on each page, its alignments, a formula cell as its result; a `::: Title` as a bold line before its block.
- A calculation block as "label = result" lines, a line ending with "=" with its result, hidden lines left out: what the note shows.

## Which pictures go in?
- A line that is only a link to a file of this site (`ws_note_media_line()`) of a picture kind: put in when it is one of the note's own files (`ws_note_export_attachments()`, what any reader of the note may read), PNG, JPEG or GIF by its bytes, 5 MB or under (`PG_NOTE_DOCX_PICTURE_MAX`), as wide as the text at most. Else its name stands in its place.

## What is the file called?
- `ws_note_export_name()` with `.docx` (80 characters, the id on a collision or a Windows device name, then a count).

## How is it tested?
- `tests/note_docx_test.php`: every part read back with `pg_office_docx_read()` (also as editable), the pictures, the tags, a note the reader may not view, the names. Checked by hand: python-docx and LibreOffice open the file. Not checked: Word itself.

Related: docs/memory/workspace/channel-document-drawing.md, docs/memory/workspace/workspace-notes-export.md, docs/memory/platform/office-new-files.md
