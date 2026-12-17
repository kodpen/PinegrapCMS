---
name: object-storage-hunt
description: Bug hunt of uploaded files in the object store (2026-12-17): bring-back rename race, reconcile beside a move, tilde in the signer; what read clean, what was left
module: file_storage
---

## What was read?
- `includes/fn/file_storage.php` (switch, move job, bring-back, reconcile, orphan sweep, cached copy), `object_storage.php` (put/get/head/delete/list, multipart, presign), `object_storage_health.php`, `aws_sign.php`, `includes/file_store_serve.php`, the stored-file part of `get_file.php`, the copy doors (`handle_files.php`, `view_folder_and_files_f.php`), the file window save, `pg_file_storage_bring_home()`, the Recycle Bin's permanent delete, file versions.

## Which faults were fixed?
- Bring-back renamed during its fetch: `pg_file_back_one()` set the row local by id only. A rename while the bytes came down (the rename door skips a file missing from the disk) left a local row under the new name with no file, the bytes under the old name, and the sweep then deleted the object. Now the `UPDATE` also needs the name, a count confirms it, the fetched file is removed otherwise and the row stays stored; a file that appeared under the name meanwhile is never written over.
- Reconcile beside a move: `pg_file_storage_reconcile_run()` ran without the move lock. Between a move's `UPDATE … 's3'` and its `unlink`, an overlapping tick's reconcile took the still-present file for a replaced one and set the row local; the move then deleted the bytes. Now it takes `object_storage_move` (`object-storage-move-lock.md`).
- Tilde on PHP 7.1/7.2: `aws_sign.php` used plain `rawurlencode()`, which encoded `~` before PHP 7.3, so a key or download name with one never signed right there. Now `pg_aws_encode()` (`aws-sigv4-signing.md`).
- Tests: `tests/file_storage_back_race_test.php`, `tests/aws_sign_test.php`.

## What read clean?
- The move order (put, HEAD size, size/mtime re-check, `UPDATE … WHERE name AND storage='local'`, then unlink); the undo that keeps an object a row names; the sweep's refusal on unread rows, its one-day age and `files/<id>/` match, its window cursor.
- Versions live in their own local folder, never in the store; the Recycle Bin keeps the `files` row, so the sweep never takes a binned file; copies read through `pg_file_reader_path()`.
- `get_file.php`: the presign comes after every access check, 300 s, `private, max-age=240`; HTML/SVG/XML go as attachment with the same extension list as the local sandbox; a cached copy gets the local headers. Signed addresses and secrets reach no log: the health file keeps only cURL's error text.
- Keys: names are ASCII from `prepare_file_name()`, slashes replaced in `pg_file_storage_key()`, the path RFC 3986 encoded; a cut download fails in cURL and deletes its half file.

## What was left, and why?
- The sweep ages an object by its own upload time, not by when its row let go of it: right after a bring-back or reconcile an old object can go at the next daily pass, so an address signed minutes before may answer 404. A grace needs a record per key; small harm.
- A moved file whose local copy cannot be deleted (permissions) is set local again by the reconcile and sent again each pass; the Site Log names it on every move.
- A transfer longer than the lock's hour lets the next tick in; leftover `.part`/`.tmp` files of a killed fetch stay in the file directory.
