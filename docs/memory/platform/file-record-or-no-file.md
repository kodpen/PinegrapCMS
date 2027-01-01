---
name: file-record-or-no-file
description: An upload, a paste or an SVG conversion that fails leaves no file: pg_file_copy_new() removes a cut-off copy, pg_file_record_new() removes the file when its files row cannot be written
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
- The person reads `pg_file_not_recorded_message($name)`: the file was not saved, the database could not store its record. The API answers it as 500 `server_error`.
- Before, a failed INSERT there ended the request with "Query failed." and the file stayed on the disk with no record.
- Also a channel's and a note's file (`ws_store_file_in()`, `ws_note_file_store_bytes()`); a file left without a record no longer stops its name: `api/api-file-form-part-write.md`.

## What if the connection is lost while a picture is worked on?
- The File Manager's upload and the API's call `pg_db_guard_wait_back(20)` after the image work: a closed connection is opened again and the upload goes on; when the database stays away the file is removed.
- No `db()` query belongs between the written file and its record: it would end the request there. The API finds its folder before it writes the file.

## What does a refused save of the file window leave?
- The UPDATE goes through `db_q()`. An SVG replaced by a picture is removed only after its row took the picture's name; a refused save removes the picture and keeps the SVG. A renamed file gets its old name back.
- Before, the SVG was gone and its record named a file that was not there.

Tests: `tests/file_store_whole_test.php`. Related: docs/memory/platform/disk-full-hunt.md
