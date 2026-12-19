---
name: upload-design-files-hunt
description: Bug hunt of Upload Design Files (add_design_file.php, 2026-12-19): what was fixed, what read clean, what was left
module: files
---

## What was fixed?
- A file in the files directory with no record (copied there by hand, or left by an older failed upload) was written over by an upload of the same name: `get_unique_name()` reads the records and the web root only. The screen now takes the name from `pg_file_name_free_of()` with a check of `FILE_DIRECTORY_PATH` beside `get_unique_name()`, so the upload is stored as `logo[1].png`.
- `pg_file_unique_suffix_name()` (pure) is the `[n]` step of `get_unique_name()` for files, moved out unchanged so both use it.
- A record that could not be written stopped the batch in `db()`'s "Query failed." page with status 200: Dropzone counted it as success and went to the list with no notice, the copied file stayed on the disk with no record, and the rest of the batch was lost. The insert now goes through `db_q()`; a failure removes the copied file, names it among the failed files and goes on with the next.
- A description posted as a list threw a TypeError in `escape()` on PHP 8; it is read as text or empty.
- The fallback form (no Dropzone) went to the bare All Design Files list and dropped `send_to`; it now goes where the Dropzone path goes (`pg_safe_redirect_path(pg_send_to_url(...))`).
- Tests: `tests/upload_design_files_hunt_test.php`.

## What read clean?
- Rights: `validate_area_access($user, 'designer')` before anything; the token is compared before any write, in JSON for Dropzone (`upload-refusal-answers.md`).
- Names: every name is checked with `pg_upload_name_blocked()` before any file is written; `prepare_file_name()` cuts, defuses and replaces the URL characters, so the stored name never reaches outside the files directory.
- Folder: a folder deleted since the form was drawn, the Recycle Bin and a folder inside it are refused before any write.
- Sizes: the per-file error code is read before the copy; a failed copy writes no row; a body over `post_max_size` answers 413 (`upload-refusal-answers.md`, `upload-drop-area-sizes.md`).
- Several files: a failed file becomes a warning on All Design Files, the notice counts the written ones, a batch with nothing written answers 400 or an error page.
- Every visible text has its Turkish entry; the file name in the notice and the warnings is printed with `h()`.

## What was left?
- The File Manager's upload (`pg_file_store_upload()`), Create Theme and Edit Theme's rename still write over a file on the disk that has no record; `pg_file_name_free_of()` is there for them.
- The Dropzone strings of the screen are printed into the script inside `"…"` without `encode_json()`; no translation holds a double quote today.
- Design uploads still write their own insert rather than `pg_file_store_upload()`, so they announce no `file.created` event (`upload-refusal-answers.md`); whether they should is a product question.

Related: docs/memory/platform/upload-refusal-answers.md, docs/memory/platform/upload-drop-area-sizes.md, docs/memory/ui/theme-javascript-files-hunt.md
