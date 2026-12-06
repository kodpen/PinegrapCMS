---
name: bug-hunt-areas-design-file-list-edit
description: Bug hunt of the All Design Files list quick edit and the design file screen's shared name check and save (2026-12-06, #14156): five faults fixed, what read clean, what was left
module: design_file_list_edit
---

## Which area was hunted?
- `view_design_files.php`, `includes/fn/design_file_list_edit.php` and the shared `includes/forms/design_file_form.php` it calls (also used by Edit Design File): each field, renames, a taken name, extensions, object storage, the answer that redraws a row, a row deleted meanwhile, the rights. PR #14156. Earlier: `bug-hunt-areas-list-table-quick-edit.md`, `bug-hunt-areas-add-theme-design-file.md`.

## What did it fix?
- A Folder or Description change saved the name through `prepare_file_name()` again: a name stored before today's rules (`theme__dark.css`, `_base.css`, a space) was renamed on the disk, breaking links to it, or refused as a name another file holds. `pg_design_file_form_name()` keeps an unchanged name as stored, on the list and on Edit Design File.
- The value a cell opened with was saved again: new Last Modified, Site Log line, audit row. `pg_design_file_quick_same()` writes nothing.
- On a list with no image, a file renamed to `.png` got an Edit in Artifact Canvas button that did nothing: the editor's configuration was printed only when an image was listed. Now whenever the list has a row.
- The save never fetched home a design file left in the object store (`pg_file_storage_bring_home()`), as every other renaming door does.
- A failed record update after the disk rename left the file under the new name and the record under the old one; the file is renamed back, as Edit File does.
- Tests: `tests/design_file_list_edit_test.php`, `design_file_rename_test.php`, `design_files_screens_test.php`.

## What was read clean?
- Rights: role Administrator or Designer (`<= 1`), answered in JSON before the screen's gate; the folder select keeps to `select_folder()` choices; a folder not offered stays text.
- Name check: blank, server-run extensions, `.htaccess`, the signing key's name, `check_name_availability()` ignoring the file itself; a renamed row redraws type, thumbnail, image buttons and links.
- A binned, non-design or unsafe-named file is "Record not found."; type cut to four characters is the column's known width (`data/files-type-column-width.md`).

## What was left, and why?
- A row deleted between the read and the save answers success with the typed value (the update touches nothing); harmless, the next load drops it.
- A rename onto a name a file on the disk holds without a record overwrites that file (`rename()`), as Edit File and the explorer do; no case seen, a disk check would change all three doors.
- Renaming a theme `.css` to another extension keeps its Theme and activated flags; the screen's heading warns that links must be updated. A behaviour question, not changed.
