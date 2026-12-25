---
name: note-word-file-hunt
description: The bug hunt of a note written as a Word file (note_docx.php, its download and a channel's Send as Word): what was fixed, what read clean, what was left
module: note_docx
---

## What was hunted?
- `includes/fn/note_docx.php` and its callers: `workspace_notes_export.php?note=N&docx=1`, `ws_note_channel_word()`, `ws_note_card_word_check()`. Files were opened as zip/XML in tests and converted with LibreOffice (text and PDF) in the sandbox.

## What was fixed?
- Pictures and link targets lost in LibreOffice: the main part declared `xmlns:r` with a trailing slash, so `r:embed` and `r:id` were foreign attributes. Each picture came out as an empty frame. The namespace is now exact; a DOM test reads both.
- A nested list written "3. … 5. …" (or with a skipped number) came out as 1., 2. in Word. `pg_note_docx_levels()` now keeps such a paragraph as text, as the screen shows it.
- A picture far taller than wide (a long page's screenshot) ran past the page's foot and was cut. It is now scaled to `PG_NOTE_DOCX_PICTURE_HEIGHT` (12,800 twips) too.
- The download fetched every file of the note from the object store (a video too) before writing. Now only pictures of 5 MB or under are fetched (`pg_note_docx_wanted_file()`).

## What read clean?
- Turkish letters, emoji, `&`, `<`, `"`: escaped and kept; XML-forbidden control characters and U+FFFE dropped, the rest of the run kept. Every part parses as XML.
- Element order inside `pPr`, `rPr`, `tblPr`, styles, numbering and `wp:inline` follows the schema. A table always has one cell or more and a paragraph after it.
- Headings 1-3, `####` as text, code blocks (also unclosed, to the end, as the screen), quotes, rules, block titles, checklists (flat, as the screen), tables (12 columns and 201 rows, as the screen), formula cells, calculation blocks: the same as the note screen draws them.
- A 60,000-character note of bold, links, a 3,000-row table or nested lists: under 0.3 s and about 70 MB peak in the test runner.
- The file name and the `Content-Disposition` header (ASCII and UTF-8 names); Send as Word's refused-name dots.

## How does a phone photo stand in the file?
- Upright: Word does not read a JPEG's EXIF turn, so `pg_note_docx_picture()` turns the drawing (`pg_office_docx_picture_turn_xfrm()`, as `platform/office-docx-picture-turn.md`) and measures it as it is shown. Before, a portrait photo lay on its side. Pinned by `tests/photo_upright_copies_test.php`.

## What was left?
- A text with an invalid UTF-8 byte loses that run (`preg_replace` with `/u` returns null). MySQL's utf8mb4 columns do not keep such bytes, so a stored note cannot carry one.
- Word itself was not opened; only LibreOffice.

Related: docs/memory/workspace/workspace-note-word-file.md, docs/memory/workspace/channel-note-send-as-word.md
