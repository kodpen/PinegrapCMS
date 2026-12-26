---
name: left-folder-rights
description: Who may give, change or take a right on a folder left behind by a deleted note or conversation, which doors ask it, what the user form, a form and an order do there
module: file_open
---

## Who may change a right on a folder left behind?
- Who may already open its files, as with its move: an administrator, and a deleted note's author while in the team. The deletion itself still writes the author's right.
- `pg_folders_right_refused_ids($folder_ids, $person)` (`includes/fn/file_open.php`) answers it through `pg_files_open()`, for a folder emptied since and one in the Recycle Bin too. A new door that writes `aclfolder` or a folder's access type asks it.

## What does each door do?
- The File Manager's access dialog changes nothing, the access type neither, and says "… holds files you may not open, so its access was not changed." PATCH /folders/{id} (API, MCP) answers 403 for `access`; it has no field for a person's right.
- Add User, Edit User and the user import (`pg_user_form_save_access()`, `import_users.php`) leave the rights on such folders as they are, and say so in one sentence without a folder's name, only when another right was asked for (`pg_user_form_rights_left_out()`).
- A custom form's private folder, a product's folder and the store's private folder: nobody gives there, so nothing is written. A refund, a cancelled order and an ended recurring profile take nothing (`pg_order_folder_access_closed()`).
- An assistant's proposal creates, renames or deletes an empty folder and writes no right.

Tests: `tests/left_folder_rights_test.php`.

Related: platform/deleted-place-keeps-file-rule.md, platform/binned-file-keeps-its-rule.md
