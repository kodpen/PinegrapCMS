---
name: design-files-screens
description: All Design Files: type read from the name, Artifact Canvas script outside the table, Recycle Bin left out, blocked rename, optimize way back; a name opens the File Manager's file window
module: files
---

## Where does the Type column come from?
- `pg_file_name_extension($name)` (`includes/fn/files.php`, pure): the lower-cased part after the last dot, `''` for a name without one. `files.type` is four characters wide (`data/files-type-column-width.md`), so a `.woff2` showed "woff". Sorting by Type orders by the same expression in SQL. The quick edit's rename writes it into `files.type` (a name with no dot stores an empty type, not its first four letters).

## Why is the Artifact Canvas configuration after the table?
- `pg_image_editor_includes()` prints its ~19 KB `<script>` only once; called in a row, it landed in the first image's Action cell. DataTables sized the column by that text (3,341 px, a 4,688 px table) and the list search matched it ("css", "Kaydet"). The list prints it once before `</main>` (#5821), whenever it has a row: a quick edit rename can make any file an image (#14156).

## Are Recycle Bin files listed?
- No. `pg_design_files_bin_where()` adds `files.folder NOT IN (bin and its sub-folders)` (`pg_recycle_bin_folder_ids()`) to the list and the count, and to the not-found gate of Edit JS, Edit CSS and the plain editor (`edit_theme_css.php`, #14860: Save wrote over a binned file, Duplicate put an unrestorable copy in the bin). `select_folder()` leaves the bin out, so a Save posted the first folder and moved a private bin file to the public root (#5823). Restoring stays the bin's own job.

## Where does a design file's name lead?
- To the File Manager's file window, `view_folders.php?file=N&window=1` (FS4): Edit Design File is retired (`edit-design-file-retired.md`).
- A changed name in the quick edit that `pg_upload_name_blocked()` refuses stops with `pg_upload_blocked_message()`, as Upload does; before, `prepare_file_name()` stored `x.php` as `x_php` and said it was saved (#5824).

## Where does Optimize go back to?
- The list's optimize button sends `send_to` = the design list path, which `optimize.php` recognises; without it the user landed in the File Manager with the notice (#5825).

## What else is aligned with the File Manager?
- Dimensions are `pg_image_dimensions_label()` ("20 × 10 px") in the list thumbnail title; Upload Design Files with an empty queue shows "Please select a file." in `#pg_upload_error` (#5826).
- Tests: `tests/design_files_screens_test.php`.
