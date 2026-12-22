---
name: api-users-write-checks
description: POST /users/{id}: a stored value the request does not change refuses nothing (username, email, start page); a Workspace right needs manage_workspace
module: user_write
---

## Which values does an update of a user check?
- Only what the request changes. `username` and `email` when they differ from the stored row (`api_user_names_to_check()`, handed to `pg_user_write_problem()` as its `$check` list; the user screens leave it out and check both). Before, an account with a blank, invalid or shared stored address answered 422 or 409 to every update, so an HR sync could not switch it off with `disabled`.
- The start page is looked up only when the request sends `start_page_id` (`api_user_start_page_to_check()`); before PR #13627 a stored page deleted since refused every update with 422. A sent page in the Recycle Bin is 422 (`api_user_start_page_problem()`), as the panel's page picker never offers one; it was stored before, and the person signed in to "page not found".
- A new account checks both names.

## Can a Workspace right be given alone?
- No. `manage_workspace_assign`, `_board`, `_settings` and `_replies` sent true for an account that does not hold `manage_workspace` (stored or in the same request) are 422 "The right … needs manage_workspace.". `pg_user_permission_ws_sql()` stores them as 0 without it, so before the API answered 200 with the right still false.

Related: docs/memory/api/api-users-write.md, docs/memory/core/user-write.md
