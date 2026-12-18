---
name: workspace-note-word-file-pictures
description: Which pictures a note's Word file (note_docx.php) puts in, their size on the page, and which files are fetched for it
module: note_docx
---

## Which pictures go in?
- A line that is only a link to a file of this site (`ws_note_media_line()`) of a picture kind: put in when it is one of the note's own files (`ws_note_export_attachments()`, what any reader of the note may read), PNG, JPEG or GIF by its bytes, 5 MB or under (`PG_NOTE_DOCX_PICTURE_MAX`), as wide as the text and 12,800 twips tall at most (`PG_NOTE_DOCX_PICTURE_HEIGHT`). Else its name stands in its place.
- Only those are fetched from the object store (`pg_note_docx_wanted_file()`, `ws_note_export_attachments()`'s `$keep`).

## How are they packed?
- From their own files when the archive is closed (`ZipArchive::addFile()`, stored, not compressed), never read whole into memory (PR #13457).

## How is it tested?
- `tests/note_docx_test.php`: `test_note_docx_pictures_in_or_named`, `test_note_docx_tall_picture_fits_the_page`, `test_note_docx_only_pictures_are_fetched`, `test_note_docx_pictures_are_not_held_in_memory`.

Related: docs/memory/workspace/workspace-note-word-file.md, docs/memory/workspace/note-word-file-hunt.md
