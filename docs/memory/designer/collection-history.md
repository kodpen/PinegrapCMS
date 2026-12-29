---
name: collection-history
description: History section of a collection item (C7b, #3099): list, compare with the current values, Load, the save with source restore, what happens to files and signatures
module: record_revisions
---

## What does the History section do?
- `edit_submitted_form.php` shows it under the Form Data card for a collection item (`pg_record_revision_history_enabled()`); the screen itself is only for users who manage the record (role 1–2, or `manage_forms` with edit rights to its folder). No API endpoints.
- List: 50 revisions a page (number, when, who, source); "Show older revisions" (`history_before=N`, read by `pg_record_revision_history_markup()`) and "Show the newest revisions" (#18482; before, older ones were kept but out of reach). `?compare=N` shows revision N beside the current values field by field, the address name first, changed fields marked (`pg_record_revision_compare()`, pure).
- Line ends alone (CRLF or LF) are no change, in Compare and in whether a save keeps a revision (#23276).
- Of a text longer than 300 characters Compare shows the part that differs, with a little around it (`pg_record_revision_excerpts()`).
- Compare shows a rich-text area's value with its tags dropped; any other value as typed (`pg_record_revision_value_text()`, bug hunt): before, "Ali <ali@example.com>" read "Ali". `?revision=N` (Load) fills the form with N's values (`pg_record_revision_load()`) and adds the hidden `restore_revision`.
- Saving a loaded revision is the normal edit save (validation, required fields, hooks) with source `restore`; `restore_revision` counts only for a revision of this item and a record manager. A save that comes back with errors keeps `&revision=N`, and the posted values are not overwritten.
- Files (`pg_record_revision_restore_plan()`, pure): a revision's file whose `files` row still exists is pointed at again on save (`pg_record_revision_restore_files()`), unless this save uploaded or removed a file in that field; the current file is not deleted (newer revisions refer to it). A file deleted since is `gone`: not restored, the screen says so for that field. A revision without a file, and a signature (never redrawn), leave the current value (`kept`).

- Answers to fields the form no longer has are counted (`pg_record_revision_removed_fields()`) and said under Compare and in the loaded form's notice (#18482).
- A Record rows field: Load puts the revision's list into the rows editor, only the rows that still exist (`collection-rows-delete-history.md`).

## Where are the tests?
- `tests/record_revision_history_test.php` (decode, compare, restore plan, form value, shown text). The screen itself has no test: it needs a database.

Related: docs/memory/designer/collection-revisions.md
