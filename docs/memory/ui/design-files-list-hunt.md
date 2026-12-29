---
name: design-files-list-hunt
description: Bug hunt of the All Design Files list and its quick edit (2026-12-18): what was fixed, what read clean, what was left
module: design_file_list_edit
---

## What was fixed?
- A Folder or Description change was refused as "… already exists" for a file whose own stored name another item holds: a name the router reserved later (`robots.txt`) or one an older site keeps twice in another case. `pg_design_file_form_refusal()` asked `check_name_availability()` for the unchanged name; it now asks only for a new one, as the file window does.
- A rename on the list left Site Icon, Default Share Image, Organization Logo and Application Icon naming the old file (no favicon, a 404 share image). `pg_design_file_form_save()` now calls `pg_file_rename_follow_settings()` (`site-picture-rename.md`).
- A Folder change left a language's pictures in the old folder until the daily sweep. The save now calls `pg_picture_tr_follow()` (`core/picture-text-translation-doors.md`).

## What read clean?
- Rights: the quick edit answers before the page's access check and refuses role 2 and 3 in JSON; the bulk handler (`edit_files.php`) checks role 1 for design files.
- Folder: the choices come from `select_folder()`, which leaves out the Recycle Bin and what is in it; the driver refuses a value it did not offer. Edit Selected (`edit_files.php`) refuses a folder that is gone or in the Recycle Bin (#23504).
- Name: blank, a name the server would run, `.htaccess`, the mail signing key and a taken new name are refused; a legacy name is kept when only another field changes.
- The answer redraws every cell from the row read again, so the shown name is the stored one after `prepare_file_name()`.
- The list leaves out files in the Recycle Bin and in folders inside it; sort, search and paging are the browser list's; every column and message text has its Turkish entry.
- Delete Selected deletes for good, as its warning says, the same as the File Manager's delete.

## What was left?
- A file whose stored name `pg_design_file_name_unsafe()` refuses keeps editable cells that answer "Record not found." (legacy data only).

Related: docs/memory/ui/list-table-quick-edit-design-files.md, docs/memory/ui/design-file-shared-form.md
