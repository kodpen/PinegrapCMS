---
name: bug-hunt-areas-api-board-imports
description: Bug hunt of the Trello import's API routes (POST /workspace/board-imports, /{id}/run in api_board_imports.php), 2026-12-08: four faults fixed, what read clean, what was left
---

## What was looked at?
- `includes/workspace/api_board_imports.php` whole: the routes and their schema entries, `ws_api_board_import_request()`, the preview as answered, the stage, drop of unrun stages, the run with its lock, the summary. Tests: `tests/workspace_api_board_imports_test.php`. `board_import.php` and `board_import_write.php` were read only (hunted in `bug-hunt-areas-board-trello-import.md`).

## What was fixed?
- A dry run of the first `/run` answered 200 "begins" while the call itself answered 409 `name_taken` (another channel took the name after staging): the name check sat only inside `ws_channel_create()`. `ws_api_board_import_channel_name()` gives the name the first run uses; the run checks it before `api_dry_run_stop()`.
- A run that took the lock after another call had finished the import and removed the stage read the missing `write.json` as "not begun" and began again (409 `name_taken` for an import that succeeded), or answered 409 `import_running` when the folder was gone. `ws_api_board_import_lock()` answers held, busy or gone (stage.json looked for under the lock); gone is 404, as the description promises.
- A new create's drop of the application's unrun stages removed a stage whose first run held the lock and was making the channel: the channel stayed without its cards and the run failed. `ws_api_board_import_drop_unrun()` now removes a stage only while holding its lock, and not once `write.json` exists.
- The create route's description listed "larger than the upload limit" among the 422 refusals; the route answers 413 `file_too_large`. The description now says so.

## What read clean?
- The body read as the window's choices (unknown list or member key, `cancelled`, a person outside `ws_board_import_people()`, digits as a user id), the 12-column check, the department and name checks before the dry run, the preview's statuses and `user_id`, the stage bound to the application and its owner (404 for the panel's and another application's), one batch a call, the summary and the stage removed at the end.

## What was left, and why?
- A first run whose progress file cannot be written after the channel was made answers 422 with "The file could not be saved." and every later call 409 `name_taken`; the cause sits in `ws_board_import_begin()` (`board_import_write.php`, outside this area), shared with the panel.
- The size limit is the upload limit (`ws_board_import_bytes_max()`) even for a JSON body; documented, so not changed.
