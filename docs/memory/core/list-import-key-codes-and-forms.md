---
name: list-import-key-codes-and-forms
description: Import Key Codes and Import Submitted Forms cut off go on from the row reached (PR #20709): how a row is known again, Begin Again with other choices, a changed form
module: list_import_run_records, list_import_run, list_import_run_screen
---

## What is the same as for contacts and users?
- Continue, Begin Again, Give Up, the kept files, the log and the sweep: `list-import-goes-on.md`. A new kind is a line of `pg_list_run_screens()`, its marks in `pg_list_run_marks()` and its own check of the row done over.

## How is a row known again?
- Neither has a natural key, so the row notes what it is about to write (`["=","doing",…]`) before it writes.
- Key code (`pg_list_run_key_code_written()`): `add` finds the row newer than the run's last, `change` holds the rows as they were. Rows that differ now were changed: not written again, or a code used meanwhile would be opened again.
- Submitted form (`pg_list_run_form()`): the reference code is made and noted first; the column is unique. Answers are counted by field and only the missing ones are added; a file marked as an attachment for the row is known by its note.
- An import of submitted forms sends no e-mail and starts no flow; its application entry, score and address are written so that a second time changes nothing.

## What of a record deleted meanwhile?
- Not made again. A key code an earlier row of the file had added and somebody deleted is left out and its line named, also where the code stands twice.

## What does Begin Again read?
- The rows as this time's choices read them: another character set or another form needs other cells than the ones kept. The question keeps them in `<token>.again`; without that file (an erasure, a later question) the file is asked for once more.
- Submitted forms: the ones added before stay, so every row is there twice; a file they hold is not attached a second time.

## What if the form was changed before Continue?
- The rest fills only the fields the import began with (`pg_list_run_form_fields()`); a field removed or renamed is named in the result. A form deleted or in the Recycle Bin refuses, and the import can be continued later.

## What stops Continue?
- A changed date order, and for submitted forms another writing of numbers (`numbers` in the head: the panel's language says what 1.234 is).

## What does an erasure take?
- Submitted forms: as for contacts. Key codes: only the rows that name the address, as a list of codes is about nobody.

## What of a second person, and the API?
- Another person with the same file has an import of their own and is not told of the first.
- The Site API has no route that imports key codes or submitted forms.

## How was it tried?
- Each SQL send, file write, rename and unlink of a small import was made the last one, continued and compared with an uncut run. Cut after the result was stored and before the files went, the result is shown twice and no row is written twice.

Tests: `tests/list_import_run_test.php`, `tests/helpers/list_import_records_run.php`.

Related: docs/memory/core/list-import-goes-on.md, docs/memory/commerce/key-code-import.md, docs/memory/ui/submitted-form-import-export.md
