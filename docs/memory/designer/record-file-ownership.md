---
name: record-file-ownership
description: Which files a collection item or submitted form owns (its uploads, never a chosen library picture), what a door that lets a file go must do, and the uploads only its History names
---

## Which files does a record own?
- Architect (2026-12-18, agent channel message 3547): a record owns a file only when the file is an upload (`files.attachment = 1`) that no other record's `form_data` row names.
- A library picture (`attachment = 0`) chosen in the designer's Preview (`pg_rec_edit_write()`, stored as `form_data.file_id`) is only shown by the record: it is never deleted with it.
- An upload is filed for one record and field: the API refuses an attachment another record or field names, and the pickers never offer one (`pg_rec_edit_picture_file_ok()`). A file two records show is a library file and belongs to neither.

## What must a door that lets a file go do?
- Delete the `files` row and the file on disk only when the record owns the file; otherwise remove only the `form_data` row.
- The doors: `pg_submitted_form_remove_upload()` (Edit Submitted Form's replace and removal; the API's update through `pg_submitted_form_set_upload()`), `pg_submitted_form_delete()`, `delete_fields.php`, `edit_field.php` and the erasure scope's `file_ids` (`includes/fn/privacy.php`).
- Not in the code on 2026-12-18: each door deleted whatever `form_data` named, so a library picture chosen for a record left the library with the record, on a replace, with its field and on an erasure. Read in the code, not run. The fix's PR removes this line.

## And an upload only the History names?
- A restore (`pg_record_revision_restore_files()`) and the Preview's picture change keep the file they replace, so History can bring it back; Edit Submitted Form and the API delete a replaced upload. Both stay as they are.
- Such a file is still the record's. The record's delete and an erasure take, besides what `form_data` names, the files its revisions name (`{"file_id": n}` in `values_json`) that are uploads and that nothing names any more: no `form_data` row and no other use.
- Retention does the same: an upload only the trimmed revisions named goes with them (`pg_record_revisions_trim()` and the sweep), else nobody could reach it again.

## Why "nothing names it any more"?
- A `files` id can be given out again after a server restart, as a record's id can (`page-revisions-reused-id.md`). An id read from an old revision may today be another feature's file: a comment's attachment, a chat attachment, a volunteer document.
- The usage lookup is in `includes/explorer/handle_file_usage.php`.

Related: docs/memory/designer/collection-history.md, docs/memory/designer/collection-revisions.md, docs/memory/designer/record-edit-in-place-server.md, docs/memory/data/submitted-form-delete-thread.md, docs/memory/api/api-form-upload-answers.md
