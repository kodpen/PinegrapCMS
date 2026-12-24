---
name: record-file-ownership
description: Which files a collection item or submitted form owns (its uploads, never a chosen library picture), what a door that lets a file go must do, and the uploads only its History names
module: record_files
---

## Which files does a record own?
- Architect (2026-12-18, agent channel message 3547): a record owns a file only when the file is an upload (`files.attachment = 1`) that no other record's `form_data` row names.
- A library picture (`attachment = 0`) chosen in the designer's Preview (`pg_rec_edit_write()`, stored as `form_data.file_id`) is only shown by the record: it is never deleted with it.
- An upload is filed for one record and field: the API refuses an attachment another record or field names, and the pickers never offer one (`pg_rec_edit_picture_file_ok()`). A file two records show is a library file and belongs to neither.

## What must a door that lets a file go do?
- Ask `pg_record_files_owned($file_ids, $leaving)` (`includes/fn/record_files.php`; `$leaving` is the SQL condition of the `form_data` rows that go) and delete the `files` row, the file on disk and its small copies only for what it gives back (`pg_record_files_delete()`); the other `form_data` rows just go.
- It gives back the uploads that no `form_data` row outside `$leaving` names and that no other column holding a file id names (`pg_record_file_id_uses()`: signatures, comments, contacts, chat, volunteer documents, Workspace, short links...) nor a comma list of ids (`pg_record_file_id_list_uses()`: a mail draft's `draft_files`). Both since the hunt `record-delete-hunt.md`.
- The doors: `pg_submitted_form_remove_upload()` (Edit Submitted Form's removal; its replace and the API's update through `pg_submitted_form_set_upload()`, after the new file is stored: one the server cannot keep leaves the old file and is named in a warning), `pg_submitted_form_delete()`, `delete_fields.php`, `edit_field.php` and the erasure and the form submissions rule (`pg_privacy_erase_form_file_ids()`). `tests/record_file_ownership_test.php` pins each.
- The starter site removal (`pg_idt_remove_starter()`) asks it for the uploads of the submissions, signatures and comments of the removed pages (`platform/starter-removal-uploads.md`).
- Before the fix (#16363), each door deleted whatever `form_data` named: a library picture chosen for a record left the library on a replace, with its record, its field or an erasure.

## And an upload only the History names?
- A restore (`pg_record_revision_restore_files()`) and the Preview's picture change keep the file they replace, so History can bring it back; Edit Submitted Form and the API delete a replaced upload the record owns, and its address leads to the new file ([[record-old-file-address]]).
- Every delete of `record_revisions` rows goes through `pg_record_revisions_delete_where()`: it reads the `{"file_id":n}` values of the rows, deletes them, then deletes the uploads that nothing names any more (`pg_record_revision_files_unnamed()`: owned as above, and no other revision row names it).
- Callers: `pg_record_revisions_forget()` (now also called by `pg_submitted_form_delete()`, so a deleted record's History goes with it), `pg_record_revisions_trim()` and the daily sweep's orphan rows.
- An erasure adds those uploads of the erased revisions (`revision_form_ids`) to `file_ids`.

## Why "nothing names it any more"?
- A `files` id can be given out again after a server restart, as a record's id can (`page-revisions-reused-id.md`). An id read from an old revision may today be another feature's file: a comment's attachment, a chat attachment, a volunteer document.
- The usage lookup is in `includes/explorer/handle_file_usage.php`.

Related: docs/memory/designer/collection-history.md, docs/memory/designer/collection-revisions.md, docs/memory/designer/record-edit-in-place-server.md, docs/memory/data/submitted-form-delete-thread.md, docs/memory/api/api-form-upload-answers.md
