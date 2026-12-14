---
name: file-screens-removal
description: Plan (owner 2026-12-14): Edit File, Edit Design File and Upload File are removed once the File Manager does everything they alone do; the order and the steps
priority: 6
---

## What is it for?
- Owner (2026-12-14, `workflow/decisions-made-product-232.md`): the legacy file screens are retired, not repaired. `view_files.php` went in #4889 (`ui/file-manager-replaces-folder-and-file-screens.md`); `edit_file.php`, `edit_design_file.php` and `add_file.php` are left.
- A screen is deleted only after every job it alone does has another place and every link to it has moved. Who reaches each screen, what it still does alone and how each new part is drawn: `plans/file-screens-removal-jobs.md` (Edit File, Edit Design File) and `plans/file-screens-removal-upload.md` (Upload File).

## What does every step do?
- It starts by searching the screen's file name under `pinegrap/` (language files and bundles left out) and holds its jobs file against the result. A caller or a job that file lacks is taken into the step; one with no place to go is asked (Working mode 10), never dropped.
- Nobody loses a job: what a role could do on the old screen it can do in the File Manager, with the same checks (folder edit right, design files for Designer and up, an ERP document read only, a withheld key file, the Recycle Bin).
- A deleted screen is added to the retired files of the Cleanup tool (the list in `includes/fn/files.php` that names `view_files.php`) and to `tests/folder_and_file_screens_retired_test.php`. A test that read the deleted file moves to the handler that took the job, or goes when the behaviour it covered is gone.
- A step that changes the file window or the Upload window opens it on a sandbox and fills the PR's "Screen check".
- FS1 to FS6 are done one after the other: each waits for the one before it.
- The size guard counts deleted lines and only warns: a deleting PR says so in its body and holds nothing but the deletion, the moved links and the tests.

## Steps (claim as `[plan:file-screens-removal] FS<n> — <topic>`)
- FS1 (M) The file window does what only Edit File does: the SVG conversion, and `view_folders.php?file=N&window=1` opening the window on arrival.

- FS2 (M) Every link to `edit_file.php` opens the file window; `edit_file.php` is deleted.

- FS3 (M) The file window does what only Edit Design File does: the Theme switch, the editor buttons, a system theme's rules.

- FS4 (M) The Design Files list, the code editors and dashboard widget 7 open the file window; `edit_design_file.php` is deleted.

- FS5 (M) One upload door in the panel handler for the callers that post to `add_file.php` from another screen (the product and variant screens, the Pictures card), with the answers they read today.

- FS6 (M) The cloud pick and connect buttons move into the File Manager's Upload window; the dashboard's Upload file and the panel search's Add File open that window; `add_file.php` is deleted.

## Open questions (asked when the step is claimed)
- None. A job found with no place in the File Manager is asked then.
