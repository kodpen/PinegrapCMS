---
name: design-file-shared-form
description: includes/forms/design_file_form.php: the File Access Control, Description, layout and Summary cards of the design file screens, and the rename check and save of the All Design Files quick edit
---

## What is shared?
- `includes/forms/design_file_form.php` (gate `PG_FUNCTIONS_DIR`, loaded with `require_once` after `validate_area_access()`). Done in #2934.
- `pg_design_file_form_access_card($folder_options, $options)`: the File Access Control card. The screen passes the `select_folder()` options (upload: `select_folder($_GET['id'], 0)`). Options: `design` (the checked Design File switch), `design_checked` (default true; false leaves the switch off), `theme` (null or `array('checked', 'disabled')`: the Theme switch of a CSS file, disabled for a system theme), `extra_rows` (markup after the switches).
- `pg_design_file_form_description_card($description, $compact, $name, $name_maxlength)`: upload passes `('', true)` for the empty one-row box, titled Description; given a name, the card is "Name and description" with the File Name box (`name`) first.
- `pg_design_file_form_layout($form_cards, $status_cards, $buttons)` (the design file, theme file and code editor screens): form column, sticky status column, sticky save bar (`edit-screen-wide-layout.md`). Upload: Files To Upload and Description in the form column, File Access Control in the status column; the limits line stays above the drop area.
- `pg_design_file_form_summary_card($top, $rows)`: the Summary card of the code editors and Edit Theme.
- The cards read no database and return the card only. `design` and `design_checked` draw the Design File switch, unchecked or absent (`tests/file_form_test.php`); Upload File used them until it was retired (`ui/upload-file-retired.md`).
- `add_theme_file.php` and `edit_theme_file.php` use the access card with no options, the layout, and (edit) the Summary card; their Name, Description and switches stay liveform fields in the screens (`theme-screens.md`).
- `pg_design_file_form_name()`, `pg_design_file_form_refusal()` and `pg_design_file_form_save()`: the rename check and save of the All Design Files quick edit (`list-table-quick-edit-design-files.md`). Edit Design File used them too until it was retired in FS4 (`edit-design-file-retired.md`).

## What stays in the screens?
- Upload: the dropzone script and form, the Files To Upload card, the folder check (a folder deleted or in the Recycle Bin is refused before any write, #14070), the blocked-name check, the INSERT loop, the notice.

## Which test covers it?
- `tests/design_file_form_test.php`: both cards, the optional Design File and Theme rows, the layout and Summary, and Upload Design File calling them.
