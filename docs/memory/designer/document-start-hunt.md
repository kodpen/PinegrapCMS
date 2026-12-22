---
name: document-start-hunt
description: Bug hunt of the designer's "From a document" start (2026-12-18, 2026-12-22): what was fixed, what read clean, what was left
module: document_start
---

## What was fixed?
- "Sort it for me" lost a section's words after a "<" that opens no tag ("Kids <6 go free…"): `pg_document_sort_plain()` used `strip_tags()`, which drops everything to the next ">" or to the end. It now takes out only real HTML tags (rule in `document-sort.md`); the words, their count and a proposed shorter text keep them.
- A picture Word places more than once (one media part) was written to the File Manager once per place (`logo.png`, `logo-1.png`, …). It is stored once, every place gets the same address, the file's description is the first alternative text one place has.
- On a server whose `upload_max_filesize` or `post_max_size` is under 8 MB, a 3 MB file was refused as "The file is larger than 8 MB" and the drop place promised "up to 8 MB". Both name the lower limit now (`pg_document_start_max_bytes()`, `pg_document_start_size_refusal()`).
- In the New design window, "Read" vanished as it was pressed after typing or pasting (PR #17524): leaving the text box fires `change`, the window then calls the start's `show()`, which emptied the foot. It also stayed empty on coming back from another start. `designer_document.js` keeps its buttons in a box of its own (`own`), put back only when another start took the foot (`test_document_start_foot_kept()`).
- At 390 px the rows' head lay over the first row, and "Für mich sortieren" could not be pressed (PR #17524): the shared window head (`pg_doc_head.js`) has the same class `.pg-doc-head` with a fixed height. The rows' head carries `h-auto pb-4` (`test_document_rows_head_grows()`).

## What did the second hunt fix (PR #17577)?
- Counts of one were plural in English and German ("1 paragraphs", "1 Absätze").
- "Sort it for me" stayed on "Sorting…" after Back and Read again; a file taken away while it was read still brought its rows.
- A file or a word dropped on a row moved a row; a file dropped beside the rows made the browser leave the page.
- Corrected words were lost when the kind was changed and changed back (`choose()` keeps them in the left kind's `fits` entry).
- The shorter text took the section's pictures along, emptied cards ("0 cards") and was weighed against the intro's paragraph count.
- Paragraphs of one card or answer were glued: a field of several lines is a textarea, the page writes `<br>`.
- A quotation without a name got a lone dash.
- Its two issues, fixed after it: Escape in a row's kind list closed the whole New design window (#17580); every built card kept the starter's "Learn more" link to `#` over the whole card (#17581).

## What read clean?
- A file of another kind renamed .docx, a password-protected .docx (an OLE file, not a zip) and a zip without `word/document.xml`: "The file could not be opened" with "damaged or protected with a password".
- A document with no headings (one Text row and the blue line), only pictures (picture rows, no "No text was found"), empty paragraphs (none pushed), Turkish headings and names (`prepare_file_name()` folds them to ASCII for the stored picture).
- A picture not stored builds no empty image (`PGDocumentPage` skips an empty address). A file id posted by hand meets the picker's condition.
- An AI answer refused or broken: "Pinegrap AI did not answer" with "Try again".

## What was left?
- A kept document whose page is never built stays in `data/temp/documents/` (denied to the web) until the next read on the site sweeps files over 6 h.
- The blue line "N pictures go to the file manager" counts places, not files: a picture placed twice counts twice.
- A .txt or .md file is read up to 1 MB, so it may hold more than the 600,000 characters a paste is refused past.
