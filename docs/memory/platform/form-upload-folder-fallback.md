---
name: form-upload-folder-fallback
description: Where a form files an upload or a signature when its chosen folder is in the Recycle Bin or deleted: pg_cf_upload_folder(), the folder it came from, the private "Form uploads" folder
module: custom_form_outputs, signature
---

## Where does the file go?
- `pg_cf_upload_folder($folder_id)` (`includes/fn/custom_form_outputs.php`) is asked by `custom_form.php` (the field's folder, and the chosen option's folder that overrides it), `pg_signature_store()`, product form uploads (`pg_pfu_place()`, `pg_pfu_copy_file()`), a staff edit of a submitted form (`includes/forms/submitted_form_form.php`) and a juror application's files (`fn/application_jurors.php`).
- A folder outside the bin: that folder. Id 0: 0, as before.
- A folder in the bin (itself or by a folder above it): the first folder outside the bin on the way it came from (`recycle_bin.original_parent_id`), but only when that one is not more open.
- Else, and for a folder that is deleted: the private "Form uploads" folder directly under the top folder, made on first use. Its name is in the site's own language (`pg_log_lang()`), not the visitor's, so one folder is made. A folder of that name that is not private, or is in the bin, is not taken.

## Which folder do files added after the first send take?
- The chosen option's, as on the first send: `pg_submitted_form_files_follow_option()` (`includes/fn/submitted_form_writes.php`), asked by Edit Submitted Form, the record page's edit form and Add Submitted Form (#20181). Before, a file added to a saved draft or put in place of a wrong one went to the field's own folder.
- A corrected choice takes along the files still in the earlier choice's folder; a file somebody moved elsewhere stays. The API and the designer's Preview file by the field alone.

## Why not the top folder?
- A form's folder is often private and the top folder is public. The order kept is private, membership, registration, guest, public; the fallback is never further right than the chosen folder's own type.
- A binned folder answers `private` to everybody (`pg_folder_access_resolve()`), so the pick (`pg_cf_upload_folder_pick()`, pure) reads the type the folder had before.
- A deleted folder's type is gone with its row, so it counts as private.
- A private parent lets nobody new in: a person's rights on a folder also open the folders below it (`folder-private-access-walk.md`).

## What was the symptom?
- The file was filed in the binned folder and deleted with it when the bin was emptied; the submission kept an answer whose file was gone (#17970, #18092).

## Which writers do not ask it?
- The external API (`includes/api/resources/files.php`) and `pg_default_upload_folder()` (chat, product pictures, API uploads).

## What else says it?
- The stored `upload_folder_id` is never rewritten; Edit Field marks the folder (`ui/upload-folder-kept.md`), and a restored folder takes uploads again. Files filed elsewhere meanwhile stay where they are.

Tests: `tests/custom_form_contact_and_files_test.php`.
