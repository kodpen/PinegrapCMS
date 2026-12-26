---
name: explorer-refused-writes-nothing
description: A File Manager request that is refused writes nothing: every check of a sub-action stands before its first write; what a loop over many items does instead
---

## Where do the checks of a File Manager action stand?
- Before its first write, all of them: a request that is refused writes nothing. The person's role, the values sent and the folder are asked first, then the writes follow with no refusal between them.
- A request of several parts (the access type and the users' rights of a folder) is refused whole when one part is.
- `pg_explorer_handle_folder_access_set()` and `pg_explorer_handle_backup_upload()` follow it: an upload into the backup folder makes its sub-folders only once the name, the data and the place are accepted.

## What is no refusal in this sense?
- An action over many items does what it may and names the rest in one answer (`partial`).
- A write the server cannot do (a full disk, a folder without the permission) is told after the attempt; what was begun is taken back where it can be.

## How is it tested?
- `tests/helpers/left_folder_rights_run.php` and `tests/helpers/backup_upload_run.php` run the real handlers and compare the rows and the files after each refused request with those before it.
