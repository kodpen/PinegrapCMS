---
name: folder-shown-to-who-opens-its-files
description: The File Manager shows a Workspace channel's or note's folder to whoever may open its files, whatever their rank; the one list of hidden folders and the doors that ask it
module: folder_hidden
---

## Which folders does the File Manager show?
- Architect (2026-12-27): a folder is hidden from whoever `pg_file_open()` refuses its files, the administrator too. An administrator who may open the channel for inspection sees the folder once it is open; a channel that may not be inspected keeps its folder hidden from them.
- It holds for every kind of room (private channel, guest room, mailbox room, direct message, talk with an assistant) and for a note's folder, each with its own rule on inspection (`workspace/workspace-file-address-gate.md`). A note behind its reader's closed notes lock is hidden while the lock is closed.
- A folder below such a folder is hidden with it, down to one that is a room's own.
- The folder of a deleted note or conversation, and what lies in the Recycle Bin, stay listed as they were (reasons `left` and `bin`; `pg_folders_right_refused_ids()`).

## Where is the one list?
- `includes/fn/folder_hidden.php`: `pg_folder_hidden($id, $person)` for one folder, `pg_folders_hidden_ids($person)` for all, `pg_folders_hidden_sql($column, $person)` as a condition. No second rule stands there: the file gate is asked of a file that would lie in the folder.
- Read once per request, again after `PG_FOLDER_RIGHTS_SECONDS` and after `ws_person_ask_again()`. The person's facts are read ahead for 500 folders at a time (`pg_file_open_person_ahead()`), so there is no query a folder.

## Which doors ask it?
- `check_edit_access()`, `pg_folder_edit_access()`, `check_folder_access_in_array()`, `get_folders_that_user_has_access_to()`, `select_folder()`, `get_acl_folder_tree()` and `pg_explorer_folder_map()`: a new screen that uses one of them needs nothing more.
- By themselves: the File Manager's door (`includes/panel/explorer.php`), folder counts, copy, the pickers, Edit User and the users import, the external API's and the assistant's folder reads, and names of stored folders (`pg_folder_shown_name()` tells the number).
- A new query that lists `folder` rows to a person adds `pg_folders_hidden_sql()`.
- `pg_folder_edit_right()` is the bare right of rank and folder rights. It is for the file gate itself, for a restore's target, and for drawing a page (`pg_page_draft_view_access()`), which must stay free of writes and of this question.

## What about a parent folder?
- Its counts and size leave hidden folders out. A copy leaves them behind without a word; a move of the parent takes them along; a delete is refused without naming them.
- The session never stays in a folder that became hidden: a request naming it is refused, one naming none starts at the top.
- Edit User keeps a right on a folder the editor is not shown as it was.

## What does it cost?
- Sandbox, a listing: 1 ms and 9 to 13 queries more with 8 rooms; with 308 rooms 5 ms at most; with 2,008 rooms 30 ms more for a member of all, and 17 ms less for somebody in none.

Tests: `tests/folder_hidden_test.php`, `tests/workspace_folder_bin_test.php`, `tests/left_folder_rights_test.php`.
