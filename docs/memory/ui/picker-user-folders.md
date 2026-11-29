---
name: picker-user-folders
description: What the picker tells a User (role 3) about folders: the folder line kept to their own folders, a binned pick checked in the folder it came from (#12520)
module: picker
---

## Which folders does a User's folder line name?
- Only the folders they may use: `pg_picker_visible_path()` filters `pg_picker_folder_path()` by `pg_picker_granted_folders()` in `pg_picker_file_details()` and `pg_picker_page_details()`, so `path` in search, All, resolve and upload answers, and a field's line under the name, leave out the folders above theirs.
- Why: the list's `crumbs` and their tree already left them unnamed; before #12520 search, All and the field named them, so a User learnt the names of folders they cannot open.
- Roles 0-2 see the whole line (granted is null).

## How is a User's binned pick told?
- As `binned` when they may use the folder it came from: resolve checks the right in `recycle_bin.original_parent_id` (`pg_picker_value_folder()`), joined for files as it was for pages.
- Why: the Recycle Bin is never one of a User's folders, so before #12520 their own binned pick showed as "A file in a folder you cannot open", while the search listed the same binned page as theirs.
- An item inside a binned folder has no record of its own and stays checked in the bin folder, so it is `hidden` for a User.

Tests: `tests/picker_test.php` (`test_picker_visible_path`, `test_picker_value_folder`). Related: picker-registry.md
