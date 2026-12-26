---
name: submitted-forms-import-hunt
description: Bug hunt of Import Submitted Forms (2026-12-06, #14004): seven fixes (binned form, references, comma options, numbers, long cells, information blocks, spaced headings), what read clean, what is left
module: submitted_form_import
---

## Which area was it?
- "Import Submitted Forms": `import_submitted_forms.php` (Forms › Import Submitted Forms) and its cell rules, now in `includes/fn/submitted_form_import.php` (loaded by the screen only). PR #14004. `includes/fn/submitted_form_list.php` was held by another PR and not changed.

## What was fixed?
- A reference, product or page field stored any code from the file, so a record could point at a record of another form or at nothing. Now `pg_submitted_form_import_choice_code()` keeps a completed record of the form it points into, an enabled product out of the Recycle Bin, a page of a live folder the user may view (the choices' rules, without their 500-row cap); else the field stays empty and the line is named.
- A code in another letter case or an id with zeros before it ("007") is stored as its record has it, under "Correct existing records" too: the lists and Edit Submitted Form compare it exactly.
- The picker offered forms in the Recycle Bin and the import took them, though Add Submitted Form refuses them (`ui/forms-screen-create-menu.md`). It now lists `pg_submitted_form_live_forms()` and refuses a posted one with `pg_submitted_form_add_refusal()`.
- A check box group or multiple pick list split every cell on commas, so an option "Red, dark" came back as two values. `pg_submitted_form_import_split()` takes the longest run of pieces that is an option's value first.
- A collection number was stored as typed: "12,5" sorted and filtered as 12. Stored through `pg_coll_number_value()` like the add screen; "1.234,50" is read as 1234.50 (`core/import-cell-reader.md`), text is refused and its line named.
- `fgetcsv()` with a 100,000 cap cut an unquoted longer cell, and the rest of its line became a record of its own. `pg_submitted_form_import_row()` reads with no cap (and a backslash before a quote: `submitted-form-import-headings.md`).
- A heading naming an information block filled it with form_data rows; `pg_submitted_form_import_field()` leaves such blocks out (the heading is listed as naming no field, and is not read as another field's label).
- A heading written "name, city" by hand left the city column out (leading space); headings are trimmed.

## What read clean?
- Token check, `validate_forms_access()`, the folder edit check on the form, the custom-form check of the posted page, the upload refusals and the workbook temp file removed at shutdown (`pg_sheet_import_made()`), unique reference codes and address names, rows fields left out, repeated headings, blank rows, the export's fixed columns and status, dates read as on the add screen, warnings escaped, file cells only from folders the user may edit.

## What is left?
- "Add new records" makes new records of a re-imported export too: the reference code column names a record only under "Correct existing records" (`ui/record-import-engine.md`). The same file sent again after Back is imported once (`form_saved_once.php`).
- A value outside a field's options is stored as given, its line named (`submitted-form-import-options.md`); the add screen refuses it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/csv-import-headings.md, docs/memory/ui/form-names-distinct.md
