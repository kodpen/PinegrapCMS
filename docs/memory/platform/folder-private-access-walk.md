---
name: folder-private-access-walk
description: Who opens a private folder: a valid aclfolder row on it or on any folder above; an ended row counts as no row; "expired" only when nothing gives access; who asks, and the walks that differ
---

## How is a private folder's access decided?
- `pg_folder_private_access()` (`includes/authentication.php`; `check_private_access()` asks it for the signed-in visitor) looks at the user's `aclfolder` row on the folder, then on each folder above it up to the root. Rights 2, or rights 1 without an end date or with one not before today (site's zone), open it. Managers and above need no row. The rows and the folders are read once, not a level at a time: [[folder-rights-read-once]].
- An ended row counts as no row: the walk goes on. `expired` is true only when no row gives access and at least one on the way up has ended.
- A view right (1) opens nothing while the folder is in the Recycle Bin, and is not `expired` (#19056); edit rights and managers stay. Nothing is written: the right counts again when the folder is back.
- `access` and `expired` are never both true. `get_page.php` and `get_file.php` read `expired` first, so an answer with both would refuse.

## Why does an ended row not stop the walk?
- A customer whose 30 days of a course folder had ended and who then bought its parent folder was refused as expired until somebody deleted the old date (issue #17808). A customer who only bought the parent got in.

## Who asks it?
- `get_page.php`, `get_file.php`, `get_photo_gallery.php` (two places), `pg_course_member_has_folder()` (`fn/course_blocks.php`), and `pg_folder_view_access()` for everything that asks `check_view_access()`.

## Which walks decide it on their own?
- `api_folder_readers_walk()` (`includes/api/resources/folders.php`; also used by `workspace/change_page.php`) lists the readers with the same rule, and their last day: the latest of a user's valid rows on the way up (`api/api-folder-readers-ended-access.md`).
- `pg_course_access_ends()` (`fn/courses_admin.php`) reads each learner's last day with the same rule (#22977).
- `pg_course_member_acl_sql()` (`fn/courses_admin.php`) is a list of learners, ended ones too, not an access answer. `pg_folder_edit_access()` reads rights 2 only, which have no end date.

Tests: `tests/folder_private_access_test.php` (every combination of rows over three folders, the API's reader list held to the same answer).
