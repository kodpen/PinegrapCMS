---
name: api-folders-hunt
description: Bug hunt of the external API folders resource (includes/api/resources/folders.php, PR #13615): what was read, the three faults fixed, what read clean
---

## What did the hunt read?
- `includes/api/resources/folders.php` with `tests/api_folders_test.php`, the page move check that shares its helpers (`api_page_move_target()` in `includes/api/resources/pages.php`), and what the site itself does: `get_access_control_type()`, `check_view_access()`, `check_private_access()`, `pg_folder_edit_access()`, the File Manager's folder create, rename, move, access and delete, `pg_page_draft_publish_folder()`.

## What was fixed? (PR #13615)
- A membership folder turned private (`access` sent, or inherited by a move) and a page moved from a membership folder into a private one passed: private ranks above membership, but a user-role account with a view row on a folder above (a course buyer) then opened it without being a member. A membership folder moved under new editors who are not members let them in too. Both writes now compare the accounts that open each folder (`api_folder_viewers()`, `api-folder-access-widening.md`).
- `GET /folders/{id}` reported a folder inside the recycle bin with its own type (public stayed public); the site serves the bin as private. `api_folder_access_walk()` takes the bin ids.
- `DELETE /folders/{id}` deleted a folder a draft page returns to (`page_drafts.folder_id`); the draft was then published into the top folder, served to everyone. Now 409 `folder_not_empty`.

## Can two sibling folders share a name?
- No. `POST /folders` and `PATCH /folders/{id}` (a new `name`, a new `parent_id` or both) answer 422 `validation_failed` "That name is already in use." when a folder of the destination parent already has the name (PR #16712).
- The name is compared by the database under `folder_name`'s collation (`utf8mb4_unicode_ci`: case, accents and `İ` do not count, so `İZMİR` is `izmir` and `Café` is `Cafe`) through `api_value(pg_folder_name_in_use_sql())`, the one query the File Manager's Rename and Move ask (#16760).
- The folder's own row is left out, so a PATCH may change only its name's case.
- Before #16760 the API compared with `mb_strtolower` in PHP and took `İzmir` beside `izmir`, which Rename refused.
- The name is refused, not numbered as New Folder numbers it.

## What read clean?
- The type rank and its unknown-type rule, the cycle check, levels after a move, the system folders (top, drafts, bin) refused, the dry-run stop after every check, the empty-folder rule, the owner's edit rights on folder and destination, `max_length` 100 within `folder_name` varchar(100), `''` for inherit as the File Manager's own NULL reads.

## What was left?
- The folder list is not narrowed for a user-role owner, as `GET /pages` is not.

Related: docs/memory/api/api-folder-access-widening.md, docs/memory/workflow/bug-hunt.md
