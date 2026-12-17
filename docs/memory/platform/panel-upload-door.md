---
name: panel-upload-door
description: The panel's upload_files action (api.php): where the product and variant set screens and the Pictures card store their files, its checks in order and the answer they read
module: files
---

## Who posts to it?
- `product_builder.js` `sendBatch()`: the product and variant set screens' Pictures card and the variant sheet's Upload. A multipart POST of `file[]`, `action`, `token`, `folder`, `description`, `design` and `image_profile` (only while the "Compress and scale down" switch is on) to `api.php?action=upload_files`.
- Before FS5 of `plans/file-screens-removal.md` (#15704) they posted to `add_file.php?jsonreturn=true`; FS6 deleted that screen (`ui/upload-file-retired.md`). The cloud picker has its own action, `cloud_pick` (`cloud-file-picker.md`).

## What does it check, in which order?
- `pg_panel_upload_files()` in `includes/panel/content.php`, an exempt row of `includes/panel/actions.php`: the session (`panel_login_refusal()`), a basic user with no edit right (403 "Access denied."), a body PHP discarded for being over post_max_size (413, the "Nothing was uploaded. The request was … " sentence), the token (`validate_token()`, a 200 with code `token`),
  then no file (400 "Please select a file."), the folder (403 "Access denied."): `pg_upload_folder_open()` (a folder row that exists, not the Recycle Bin or inside it), then its edit right.
- `cloud_pick` checks the folder the same way before it downloads. Before PR #15896 a Manager's upload with folder 0, a deleted folder or the bin was stored (a file in no listed folder, or binned with no restore record); the File Manager's own upload refused them.
- A refusal carries the sentence in `message` and again in `error`.
- The action is in the query string as well as the body: when the body is discarded `api.php` sets the request to `upload_files` (`$request_upload_door`) instead of its own early English size answer, so the handler can say the sentence.

## How are the files stored and answered?
- `pg_file_store_upload_batch()` (`includes/fn/files.php`) stores each `file[]` entry through `pg_file_store_upload()`; a file PHP did not take gets `pg_upload_error_message()`'s sentence; an empty slot says nothing; each refusal goes to the Site Log.
- The answer is `pg_file_upload_answer()`: `status` 'success' (the request was handled), `files`, `failed` (name, message), `minimum_dimension` (the product minimum for a product photo, else 0).
- `sendBatch()` reads `message` from a 200 error answer (the expired token) as well as from a 4xx.
- Pinned: `tests/upload_files_action_test.php`, `tests/panel_actions_test.php` (exempt list).

Related: docs/memory/platform/upload-refusal-answers.md, docs/memory/ui/picture-tiles-upload-undo.md, docs/memory/plans/file-screens-removal-upload.md
