---
name: explorer-items-hunt
description: Bug hunt of the File Manager's item handlers (handle_items.php): new folder/file, rename and move; what was fixed, what read clean, what was left
---

## What did the hunt fix?
- Rename of a page stored the typed name as it was: "About us" became an address no link reaches, "//x" a link to another host. It is now cleaned as Create Page and Edit Page clean it (`pg_explorer_rename_page_name()` → `pg_page_form_clean_name()`): spaces and `& ? % +` become `_`, leading slashes go, a `.`/`..` part becomes underscores, a slash in a catalog page name is refused.
- Rename of a folder took a name its sibling already had, so the tree showed two folders nobody could tell apart. A name another folder of the same parent has (compared without case) is refused with "That name is already in use.".
- Move could carry the Recycle Bin folder itself into another folder. `pg_explorer_move_folder_refusal()` refuses the root and the bin ("The Recycle Bin cannot be moved."); a folder inside the bin is still dragged out of it.
- New File wrote the empty file and, when its row failed, left it on the disk holding its name. The file is removed and the error answered, as New Spreadsheet/Document already did.
- Rename compared names with `==`, so "10" renamed to "010" answered success and changed nothing. Names are compared as text.

## What read clean?
- Every writing sub-action passes `validate_token()` in `includes/panel/explorer.php`; New Folder/File/Office and the name window check edit access on the parent and refuse a folder in the bin.
- Rename checks edit access on the item's folder, refuses a binned item, a design file for role > 1, a blocked upload ending and the withheld signing key; a file is renamed on disk before its row. Bulk Rename's preview runs `prepare_file_name()` as the save does.
- Move refuses a folder whose name a child of the target folder already has (compared without case, `pg_folder_name_taken()` in `includes/fn/files.php`, PR #16712), with Rename's "That name is already in use." message; in a move of several items that folder is one error and the rest move (partial). Before, a "Reports" moved beside "reports" gave two folders nobody could tell apart.
- Restore from the Recycle Bin, a folder dragged out of the bin, New Folder and archive Extract give a folder a name unique across the site (`get_unique_name()`, the "[1]" form), so none of them makes two siblings of one name. The File Manager has no folder copy: Cut and Paste of a folder is Move.
- Move checks the target (edit access, not in the bin) and each item's own folder; a folder into itself or its subtree, a draft out of Drafts and a page into Drafts are refused; `pg_explorer_move_status()` answers partial when some moved; a binned item moved out gets its name back.
- File and page names are one address space (`check_name_availability()`), so a move never meets a same-named file.

## What was left open?
- The inline rename's "Renamed as …" toast (`view_folders.php`) names the changed name only for a file; a page whose name was cleaned is shown by the reload alone.
- Folders have no audit trail rows (`pg_audit_tables()` has no folder table): a folder rename or move is in the activity log only.
