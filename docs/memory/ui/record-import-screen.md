---
name: record-import-screen
description: Import Submitted Forms, "Correct existing records": the choice, the preview, the write in parts, the result, the restore files, which request does what (includes/fn/record_import_screen.php)
module: record_import_screen
---

## What does the person see?
- Import Submitted Forms, card "What the File Does": "Add new records" (default) or "Correct existing records". The second shows "Which column names the record?" (labels as plain text, two alike with their names), the switches "An empty cell empties the field" and "Add the lines that match no record" (both off), and the restore files of the chosen form that still stand.
- "Show the Changes" opens the run's own page, `import_submitted_forms.php?import=<token>`: counts, columns that correct nothing (the sentences of `submitted-form-import-headings.md`, not shown on the form while this choice is on), the changes as record / field / now / after, the new and the left out lines, 50 a page. Nothing is written yet.
- "Confirm the Changes" writes; a restore file says it puts the records back and its button is "Put the Records Back".
- The result: changed, added, skipped and left out with their reasons, "Download the Restore File" with how to undo.
- A restore file is known by its content and corrects also while "Add new records" is chosen (`pg_record_import_screen_corrects()`, #22687). Before, importing it "as it is", as the screen says, added a copy of every record.

## Which request does what?
- GET `correct_keys=<page id>`: JSON, what may name a record and the restore list; asked when the form changes.
- POST `step=start` writes two seconds, so a small file is done at once; the page then posts `step=write` until `done`, six seconds a part. `step=discard`, `step=download`.
- The two JSON requests are answered before `validate_user()`, which would print HTML for an ended session. The download is a POST with the token; the engine asks who may edit the form's records.

## What if the page is closed or a part fails?
- A part is tried again twice, then the reason and "Continue" are shown. A run left open is named at the top of Import Submitted Forms with its position, for the person who confirmed it.

## Traps
- The buttons post forms of their own by their `form` attribute: they stand inside the import form, and a form cannot stand in another.
- A preview is not remembered by `form_saved_once.php`: the same file may be previewed again.

Sandbox: 5,000 lines: preview about 1 s, write 6 to 8 s. Tests: `tests/record_import_erase_test.php`.

Related: docs/memory/ui/record-import-engine.md, docs/memory/core/record-import-erasure.md, docs/memory/ui/submitted-form-import-export.md
