---
name: api-folder-access-widening
description: External API page and folder moves keep or narrow access: access type rank, then the accounts that open a private (reader list) or membership (members and editors) folder; 409 access_widening_refused
---

## What does the API refuse when a page or folder moves?
- `POST /pages/{id}` `folder_id` and `POST /folders/{id}` `parent_id`/`access` answer 409 `access_widening_refused` for any change that serves something to more people. The panel's page and folder screens still allow these moves: opening part of the site up is a person's decision there.
- First test: the effective access type (`api_folder_access_widens()`, ranks public < guest < registration < membership < private). An unknown type counts as closed before and open after.
- Second test, the accounts that open the folder (`api_folder_viewers()`): a private folder's `aclfolder` reader list (PR #1786), a membership folder's running members and its editors (rights 2 on it or above, as `check_view_access()` lets editors in). A page move, and each folder of a branch whose parent or access changes, must keep or narrow them. Public, guest and registration have no list and are left to the rank.

## How are a private folder's readers computed?
- `api_folder_readers_walk()` gives the answer `pg_folder_private_access()` gives on the page: any valid row on the folder or above it lets a user in, rights 2 or an unended rights-1 row; an ended row counts as no row. The last day kept is the latest of the valid rows, `9999-12-31` for no end (`api-folder-readers-ended-access.md`).
- `api_folder_acl()` loads only role-3 rows: managers and above read every private folder, so their rows never decide.
- `api_folder_readers_widen()` is true when the target has a reader the source lacks, or the same reader with a later end date.
- A membership folder that turns private is not narrowed by rank alone: a view row on a folder above it (a course buyer's) lets a non-member in. Before the bug hunt of PR #13615 that change passed; a folder turned private from public, guest or registration is narrowed.

## Which test guards it?
- `tests/api_folders_test.php` (walk, inheritance, expiry, the widening rule, membership viewers). Before PR #1786 a private-to-private move into a folder with a wider list passed the type check.
