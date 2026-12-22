---
name: duplicate-page-layout-write
description: A page whose layout file cannot be copied (full disk, folder not writable) is not duplicated: the copy is taken back and a sentence says so; the layout editor's Save keeps the stored layout
module: layouts
---

## What happens when the copy's layout cannot be written?
- `duplicate_page()` (`duplicate_page_f.php`) answers "The page {name} was not duplicated: its layout could not be copied on the disk." and no copy stays: `pg_duplicate_page_take_back()` deletes the new page through `pg_delete_page_record()` (role 0: whoever may duplicate may lack the right to delete), then its `custom_form_pages` row, which that path does not reach for every page type.
- The copy's `page_drafts` row is written only after the layout: a second `DELETE FROM page_drafts` would have to join the approval hold's list (`tests/prototype_approval_hold_test.php`).
- The audit log keeps two rows, the page made and then deleted; the "was duplicated" line of the site log is written only for a copy that stays.
- The same answer when the original's layout file cannot be read.
- Before #18056 was fixed the write was not checked: the copy was reported as made and opened without a layout or with a cut-off one.

## How is the file written?
- `pg_duplicate_page_layout_copy()` writes through `pg_file_write_whole()` (`includes/fn/files.php`): a checked temporary file, then a rename, so nothing cut off is left.

## Who shows the sentence?
- Duplicate Page as its error screen; Duplicate Folder as a warning beside the folder's notice, the other pages are copied; the File Manager's paste in its errors; a page bundle (`includes/fn/page_bundles.php`) and an experiment's variant in their fail message. Every caller of `duplicate_page()` passes the error on.

## Which other places write a layout file?
- `pg_layout_save()` (the layout editor, the designer): the message was there, but the write in place cut the stored layout off on a full disk; it now goes through `pg_file_write_whole()` and the stored layout stays.
- The restore and the software update (`backup.php`, `backup_restore.php`, `includes/panel/software.php`) check their copies.
- `includes/migrations/legacy.php` rewrites layouts in two 2017 upgrade steps without a check, after a `.bak.php` copy: released steps, left as they were.

## How is it tested?
- `tests/duplicate_page_layout_write_test.php` and `tests/layout_save_write_test.php`: a child process under `ulimit -f` with XFSZ ignored imitates a full disk. On a sandbox: mount a small tmpfs on `data/layouts`, or remount it read-only (root passes over file modes).

Related: docs/memory/ui/duplicate-page-hunt.md, docs/memory/platform/file-write-keeps-old.md
