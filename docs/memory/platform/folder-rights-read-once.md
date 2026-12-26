---
name: folder-rights-read-once
description: A user's folder rights and the folders' parents are read once, not once a folder and row: which functions ask, the two seconds the reading is used, what drops it, queries before and after a screen
---

## How often are a user's rights on folders read?
- Once for each user asked about: `pg_folder_edit_access()` and `pg_folder_private_access()` (`includes/authentication.php`) take the user's `aclfolder` rows from `pg_folder_rights_of()` and the folder above from `pg_folder_rights_parent()`. Two queries a list, whatever its rows. Before, one or two queries a folder and level, again for each row.
- A user without a row costs one query: the folders are not read. Roles 0 to 2 cost none.

## How long is the reading used?
- Two seconds (`PG_FOLDER_RIGHTS_SECONDS`), then it is read again. A request that waits (an assistant's step, a carrier) or a long job sees a right taken away meanwhile. At most 100 users are held.
- Nothing outlives the request.

## What drops it within the request?
- `pg_folder_rights_drop()`, told of every statement by `pg_db_run()` and `db_q()` (`fn/core.php`) and `api_query()` (`api/db.php`): a statement that names `folder` or `aclfolder`, a `ROLLBACK`, a `GET_LOCK`.
- It hands each statement on to the contact groups' reading ([[contact-group-rights-read-once]]).
- So a new write to these tables goes through those helpers, never through `mysqli_query()`; the test refuses a file that does.
- After such a write the folders are asked one by one until the two seconds are over: an import that adds a folder and asks after each would read them all each time.

## Why not `pg_folder_access_tree()`?
- It keeps its first answer for the whole request, also after a folder was moved. The access type and the Recycle Bin still come from it, as before.

## What differs from the walk?
- A loop in the folders' parents ends the way up; the walk ran until the memory was spent.
- A folder id that is not a whole number names no folder. The database's answer to one depended on the index it read.

## What did it change? (sandbox, 2026-12-25, 88 folders, 120 forms, 60 comments, 60 programmes)
| Queries, before to after | 60 folders given | 4 rows given |
|---|---|---|
| Submitted Forms | 1,342 to 60 | 5,036 to 60 |
| Application programmes | 575 to 44 | 1,926 to 43 |
| Pages | 531 to 57 | 1,435 to 57 |
| Comments | 342 to 46 | 1,247 to 47 |
| Edit Submitted Form | 333 to 89 | 785 to 89 |
| Site search (page) | 321 to 154 | 536 to 152 |
| Home page | 156 to 116 | 150 to 116 |
- CPU of Submitted Forms: 27 to 9 ms and 81 to 10 ms. A manager, an administrator and a signed-out visitor: unchanged.

Tests: `tests/folder_rights_read_once_test.php` (the walk beside the reading, every person, folder and question).

Related: docs/memory/platform/folder-private-access-walk.md
