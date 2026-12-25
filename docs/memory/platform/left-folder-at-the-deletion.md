---
name: left-folder-at-the-deletion
description: What deleting a channel or a note does to the folder it leaves behind (private, nobody's right but the author's), which deletions there are, why 9999-12-31 is never an end date of a folder right
module: file_open
---

## What does a deletion do to the folder?
- `ws_folder_left_behind($folder_id, $author_id)` (`includes/workspace/files.php`): the folder and those below it become private, and every right on them goes, an edit right given by hand too. A deleted note's author keeps the right on the note's folder. A folder below it that belongs to a channel or a note that is there keeps its own.
- It runs in the transaction that deletes the record: `ws_note_delete_rows()` and `ws_threads_purge()`. A new deletion of a channel or a note calls it; `tests/left_folder_deletion_test.php` lists every one.

## Which channels are deleted at all?
- Only a discussion, some time after it is concluded or once its channel is gone (`ws_threads_purge()`). A channel, a direct message and a talk with an assistant are archived or stay; the row of an empty one made twice at the same moment goes, and it has no folder.
- A discussion's files lie in its channel's folder. It has a folder of its own only when its channel was gone as the file came.
- The notes of others shared in a purged discussion follow: its people lose the right on their folders (`ws_note_folders_follow()`).

## Who is read as the author?
- Only a right on a folder lying right in the Notes folder names one (`pg_file_open_left()`): the place tells a note's folder from a channel's. On a channel's, a direct message's or a talk's folder no right opens anything, whatever its end date. Two people with the mark on one note's folder: neither.

## Who moves such a folder?
- `pg_folder_left_refused()` asks what a change of its rights asks (`pg_folders_right_refused_ids()`), whether files still lie in it or not, in the File Manager and the external API. Out of the Recycle Bin it goes back to where it came from by anybody who may restore it.

## Why is 9999-12-31 refused as an end date?
- Architect (2026-12-25): it is the software's own mark of a note's author (`PG_FILE_AUTHOR_KEPT`), never a typed end, on any folder.
- Every typed end passes `pg_folder_right_end()`: the File Manager's access dialog, Add User, Edit User, the user import. That day and later ones are refused with the advice to leave the end date empty. A row that has the day already is saved unchanged. The external API has no field for a person's folder right.
- Counted ends stop at 9999-12-30: `pg_order_extended_until()` (memberships too) and `pg_cf_private_expiry_date()`.

## What is left as it is?
- Folders left by a channel before 2026.11.0: nothing tells one from a folder made by hand in the Workspace folder. Its name is the channel's own, and no log line is written. One with an access type of its own other than private is read as the site's. Staff find them in the File Manager, in the Workspace folder: a folder whose name is no channel's; an administrator sets it to private.
- A folder thrown away on its own out of a folder left behind keeps its rows; they open nothing while its place is told.

Tests: `tests/left_folder_deletion_test.php`, `tests/left_folder_rights_test.php`, `tests/file_open_left_test.php`.

Related: platform/left-folder-rights.md, platform/deleted-place-keeps-file-rule.md, commerce/product-access-grants-hunt.md
