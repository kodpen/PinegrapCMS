---
name: api-folder-readers-ended-access
description: The API's list of who reads a private folder counts an ended access row as no row and keeps the latest end date on the way up; what the old nearest-row rule let through and refused (PR #17968)
---

## What does the reader list answer?
- `api_folder_readers_walk()` (`includes/api/resources/folders.php`) names a user when any row on the folder or above it is valid, as `pg_folder_private_access()` opens the page (`platform/folder-private-access-walk.md`). The day it keeps is the latest end among those rows: when the nearer row ends, the one above goes on opening the folder.

## What did the nearest-row rule get wrong?
- It stopped at a user's nearest row. After #17854 the page opened for somebody whose own row had ended and who held a folder above, and the list left them out.
- A page or folder moved where such a reader opens it passed as "not wider"; the same move is now 409 `access_widening_refused`.
- A page moved out of such a folder to another one the same reader opens was refused though nobody gained anything; it now passes. The same held for a row ending sooner than the one above it.

## Who reads the list?
- `POST /pages/{id}` `folder_id`, `POST /folders/{id}` `parent_id` and `access`, and the page change card of the Workspace (`ws_page_reach_folder_access()`, `includes/workspace/change_page.php`), which loads its rows itself and calls the same pure walk.

## Which test guards it?
- `tests/folder_private_access_test.php` runs the page's walk and the list over every combination of rows on three folders and compares them; `tests/api_folders_test.php` has the end dates and the moves.
