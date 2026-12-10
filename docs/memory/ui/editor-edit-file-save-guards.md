---
name: editor-edit-file-save-guards
description: The design file text editor (editor_edit_file.php) refuses a stale save, leaves Recycle Bin files out and names an unreadable file, as Edit JS and Edit CSS do (issue #14859)
module: files
---

## What does Save do when the file changed after the editor was opened?
- The form carries `opened_digest` (`pg_file_opened_digest()`); Save and Save & Return check `pg_file_changed_since_opened()` before `pg_file_write_whole()` and open the editor again with "{var:1} was changed after you opened it. Your text is kept here: save again to write it over that change." and the typed text. Duplicate writes a new file and is not checked.
- Before (#14859): the later of two tabs wrote its older copy over the newer save without a word.

## Does a file in the Recycle Bin open?
- No: the record gate adds `pg_design_files_bin_where()`, as Edit Design File and Edit JS do, so an old link gives "Record not found." (404) on opening and saving. Before, Save wrote over the binned file and Duplicate put a copy into the bin with no restore record.

## What does an unreadable file show?
- A file on the disk PHP may not read stops the screen with "{var:1} could not be read." and Go back, before the UTF-8 check. Before, it showed "The text of this file is not saved as UTF-8…", sending the designer to convert a file that is fine.

## Which test covers it?
- `tests/editor_edit_file_save_test.php` (source checks, in the style of `edit_javascript_save_test.php`).

Related: docs/memory/ui/editor-edit-file-screen-layout.md, docs/memory/workflow/bug-hunt-areas-edit-javascript.md
