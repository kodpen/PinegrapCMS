---
name: upload-file-retired
description: Upload File (add_file.php) is retired; files are uploaded in the File Manager's Upload window (view_folders.php?view=files&upload=1), which has the cloud buttons; the ways in that moved
module: cloud_file_picker
---

## What was retired?
- `add_file.php`, in step FS6 of the file screens removal (owner 2026-12-14, `workflow/decisions-made-product-232.md`). The product screens and the Pictures card had moved to the panel's `upload_files` action in FS5 (#15704, `platform/panel-upload-door.md`); the File Manager's Upload window already took files, folders, the description and the Design File switch.
- It is in `pg_clean_up_file_list()` (`includes/fn/files.php`), so the Cleanup tool deletes it on an updated site, and in `tests/folder_and_file_screens_retired_test.php`, which fails when a product file names it again.
- Upload Design Files (`add_design_file.php`) and the rich text editor's `editor_add_file.php` stay.

## Where did its own job go?
- The cloud picker: "Pick from …" and "Connect your … account" buttons in the Upload window's "Choose files" row, the status line under the row (`platform/cloud-file-picker.md`). A picked file is stored through the panel's `cloud_pick` action and the window closes on the File Manager showing it, with undo.
- The window's buttons moved to look A on the way: the row is `pg-button pg-button-sm` (Connect `pg-button-ghost`), Cancel `pg-button-quiet`, Upload `pg-button-fill`.

## Which links moved?
- The dashboard's Upload file shortcut (`includes/dashboard/v2/figures.php`) and the panel search's Add File (`includes/fn/panel_screens.php`) open `view_folders.php?view=files&upload=1`.
- `output.php` lost its `add_file.php` menu case, `get_help_url.php` its `add_file` row.

## Which tests went with it?
- The Upload File parts of the drop area sizes, keyboard, refusal answers, file form, file screen destinations, image profile, editor bridge and upload door tests; Upload Design Files keeps its pins in the same files.
- `tests/cloud_file_picker_test.php` pins the `cloud_pick` checks and the window's wiring.

Related: docs/memory/plans/file-screens-removal.md, docs/memory/ui/edit-design-file-retired.md, docs/memory/platform/cloud-file-picker.md
