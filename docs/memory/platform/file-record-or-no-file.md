---
name: file-record-or-no-file
description: An upload or a File Manager paste that fails leaves no file: pg_file_copy_new() removes a cut-off copy, pg_file_record_new() removes the file when its files row cannot be written
module: files
---

## How is a new library file stored?
- `pg_file_store_upload()` (`includes/fn/files.php`) and the file case of `pg_explorer_handle_paste()` (`includes/explorer/handle_files.php`) copy with `pg_file_copy_new()`, then write the row with `pg_file_record_new($path, $name, $type, $values)`.
- `pg_file_record_new()` returns the row's id. When the INSERT fails it removes the file, writes the database's message to the server log and returns 0; the caller refuses with its own sentence.
- It uses `db_q()`: `db()` ends the request on a failed query, before the file could be removed.

## What was wrong before?
- On a full disk the part that fitted stayed in `data/files` under the name, with no record: it took up the last room and no screen listed it (#18054, #18055).

## Which other doors write the row through it?
- The File Manager's own upload (`handle_upload.php`), a folder paste (`pg_explorer_copy_folder()`), the copy an SVG conversion makes in the file window (`handle_file_window.php`) and the API's `POST /files`. A folder paste names the file it could not record and goes on with the rest.
- Before, a failed INSERT there ended the request with the file on the disk and no record.

Tests: `tests/file_store_whole_test.php`. Related: docs/memory/platform/disk-full-hunt.md
