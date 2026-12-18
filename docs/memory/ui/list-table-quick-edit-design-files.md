---
name: list-table-quick-edit-design-files
description: All Design Files list quick edit (includes/fn/design_file_list_edit.php): the fields, the shared design file name check and save, the answer that redraws a renamed row; a name opens the file window
module: design_file_list_edit
---

## Which cells change?
- Every value Edit Design File changed that the list shows (`pg_design_file_quick_edit_columns()`): Name, Folder (`select_folder()` choices, coloured by access type) and Description (`textarea`, may be empty). Text: Thumbnail, Type, Size, Optimized (they follow the file), Last Modified, the actions. `tests/design_file_list_edit_test.php` fails for a new column that is neither.
- The name's link opens the File Manager's file window (`view_folders.php?file=N&window=1`, FS4, `edit-design-file-retired.md`).
- The design and Theme switches are not list columns: the design switch stays on (off would take the file off this list), the Theme switch is written back as stored.
- A file whose folder the picker does not offer keeps its Folder cell as text.

## Who may change them?
- The screen's rights: role Administrator or Designer (`<= 1`). `view_design_files.php` answers `pg_list_edit_request()` before its access check, so a refusal is JSON; the folders are read only once a user is signed in (`select_folder()` reads the global user).

## How is a change checked and written?
- `includes/forms/design_file_form.php`, shared with the edit screen: `pg_design_file_form_refusal()` (required, a new name the server would run refused like an upload, not ".htaccess", a new name free under `check_name_availability()`; the stored name is not asked again).
- `pg_design_file_form_save()` (rename on the disk first, a failed rename writes nothing; name, type from the extension, folder, description, design, Theme for a CSS file that is not a system theme; audit and log lines). Plain-text refusals; the screen escapes them into `output_error()`.
- After the write the Site Settings pictures follow a rename (`pg_file_rename_follow_settings()`) and a language's pictures a move (`pg_picture_tr_follow()`), as in the file window.
- The name saved is `pg_design_file_form_name()`: the stored name when it comes back unchanged, else `prepare_file_name()` of it. A name stored before today's rules (`theme__dark.css`, `_base.css`) was renamed on the disk by a Folder or Description change, or refused as taken (#14156).
- The disk rename comes first; a failed record update renames the file back. A file left in the object store is fetched home after the update (`pg_file_storage_bring_home()`).
- The value the cell opened with writes nothing (`pg_design_file_quick_same()`, line breaks compared as LF): no new Last Modified, Site Log line or audit row (#14156).
- The list builds what the screen would post from the stored file plus the one change (`pg_design_file_quick_post()`). The record must be a design file outside the bin with a safe plain name (`pg_design_file_list_row()`), as the screen's gate asks.

## What does the answer redraw?
- Every cell of the row (`pg_design_file_quick_saved()`): a rename changes the type, the thumbnail, the image buttons and the download link. The row's italics (archived folder) follow on the next load.
- The image editor's configuration is printed whenever the list has a row, so the Edit in Artifact Canvas button of a file renamed to an image works on a list that had no image (#14156).

Related: docs/memory/ui/list-table-quick-edit-values.md, docs/memory/ui/list-table-quick-edit.md
