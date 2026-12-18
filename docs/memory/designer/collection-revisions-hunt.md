---
name: collection-revisions-hunt
description: Bug hunt of collection item revisions (record_revisions, History and restore, retention, erasure): what was fixed, what read clean, what was left
module: record_revisions
---

## What was fixed?
- A new record whose id was used before showed the deleted record's History (Compare and Load too) and the sweep never removed those rows: MySQL 5.7 resets AUTO_INCREMENT to `MAX(id)+1` at server start. Every `forms` INSERT now calls `pg_record_revisions_forget()`, as pages do (`page-revisions-reused-id.md`, architect 2026-12-06: fix on the create side).
- History's Compare ran every value through `strip_tags()`: a plain value "Ali <ali@example.com>" read "Ali" on both sides, marked Changed with nothing to see. Only a rich-text area's value is HTML now (`pg_record_revision_value_text($list, $names, $rich)`, `rich` from `pg_record_revision_compare()`).

## What was left?
- `includes/fn/custom_form.php` (a new collection's sample items, two INSERTs) does not call the forget yet: an open PR held the file. The pinning test lists it as not yet covered; the next change of that file adds the call and moves it into the list.
- A restore on the edit screen points a file field back at the revision's file and keeps the file it replaces, as newer revisions name it. That file is then named by no `form_data` row: deleting the record or an erasure (`file_ids` reads `form_data` and `form_signatures`) leaves it in `files` and on disk. Collecting the revisions' file ids instead could delete a library picture the Preview chose (`record-edit-in-place-server.md`), so the fix needs a rule for which files a record owns.
- A field added to the form after a revision was taken is emptied by restoring it: a revision drops empty values, so "no value" and "no such field yet" read alike. Behaviour as the docblock of `pg_record_revision_load()` states it.

## What read clean?
- The writers (edit screen, quick edit, Find & Replace, Record rows update, Workspace, API update and restore, the designer's `pg_rec_edit_write()`): each takes the state before its first write and records after the address-name rename; a status-only save writes none.
- Seed and numbering (`pg_record_revision_plan()`, the INSERT's `COALESCE(MAX)+1`, the retry rule), the column limits, the invalid UTF-8 path.
- History and Load only for `$submitted_forms_manager` (a non-manager is refused before the screen), `restore_revision` only for a manager and a revision of this item, CSRF by `validate_token_field()`, `compare` and `revision` read with `is_scalar()` and `(int)`.
- Retention: `pg_record_revisions_trim()` and the sweep's item pick; erasure scope (`pg_privacy_erase_revision_form_ids()`, the LIKE patterns escaped twice as they must be) and the retention rule's `revision_form_ids`.

Related: docs/memory/designer/collection-revisions.md, docs/memory/designer/collection-history.md
