---
name: bug-hunt-areas-notes-import
description: The bug hunt of the notes import (zip, Evernote, Keep, web page, Notion, OneNote), 2026-11-29, PR #12495: three faults fixed (tags made by a file, OneNote page size, YAML escapes); what read clean
---

## What was the area?
- `notes-import` of `bug-hunt-areas-12.md`: `includes/workspace/notes_import.php`, `notes_io.php`, `notes_enex.php`, `notes_keep.php`, `notes_notion.php`, `notes_onenote.php`, `notes_html.php`, `workspace_notes_import.php`. Start file `workspace/workspace-notes-import.md`.

## What did it fix? (PR #12495)
- A file could still tag people and records. `ws_note_import_untag()` took one pass, so `<<@user:12>>` became the tag `<@user:12>`; it now repeats until none is left.
- A link turned back into its words (a missing file, a note not found in `finish`) could complete a tag with the text beside it: `<[@user:12](gone.pdf)>`. `ws_note_import_relink()` now turns every tag a line did not hold before back into words (`ws_note_import_untag_new()`); tags the line had stay. Tests: tests/workspace_notes_io_test.php.
- A OneNote page with about 12 MB of photos was refused as "The web page is larger than 16 MB.": the pictures, put inside the page as base64, counted against `WS_NOTE_HTML_MAX`. Tests: tests/notes_onenote_import_test.php.
- Front matter escapes `\U0001F600` and `😀` (PyYAML writes emoji so) came out as `U0001F600` or `&#55357;` in titles and tags. Now one character; a lone surrogate is `?`.

## What read clean?
- Zip entry names: no path is ever built from them (stage files are `files/<n>.txt`); `..` and hidden parts are not looked at; links that climb out of the upload are refused.
- Sizes: entries, note files, linked bytes and Keep attachments are capped as `workspace-notes-import.md` says; a zip entry is read no further than its cap, whatever it claims.
- The stage token's shape, its binding to session and user, the lock around batches.
- ENEX: no DOCTYPE subset or entity before the root, attachments decoded in chunks within the file limit. Web page: scripts, hidden parts and SVG dropped, only http(s) and mailto links, data: pictures checked by their bytes.
- Notion and OneNote: ids checked by shape, Graph picture addresses only, throttling stops the run.

## What was left?
- A Keep zip is tried by reading every `.json` entry up to 1 MB, so a zip packed with many large JSON files costs decompression time until the request's time limit; nothing is written.
