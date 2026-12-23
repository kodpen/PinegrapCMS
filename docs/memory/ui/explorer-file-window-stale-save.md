---
name: explorer-file-window-stale-save
description: The File Manager file window's text Save refuses a file changed on the disk after the window read it (content_digest), as the code editors' opened_digest does; a second Save writes over it
module: files
---

## What does the file window's Save do when the file changed after it opened?
- It writes nothing and says "{file} was changed after you opened it. Your text is kept here: save again to write it over that change." under the window's head; the typed text stays in the editor.
- The answer carries the file's digest as it now is (`content_digest`), which the window keeps, so the second Save writes over the change knowingly. A successful text save answers the digest of what it wrote, so the next Save is checked against that.

## How is it checked?
- `pg_explorer_handle_file_get()` sends `content_digest` (sha1 of the text shown; null when no text is shown). `saveFileEditor()` in `view_folders.php` sends it back with `content`.
- `pg_explorer_file_content_stale()` (`includes/explorer/handle_file_window.php`) asks `pg_file_changed_since_opened()`, the code editors' check (`ui/editor-edit-file-save-guards.md`), before anything is written: before the office edit, the SVG conversion and the rename. No `content` or no digest (a window opened before the field) is no check.

## What does Save do with the name, folder and description?
- One nobody moved in this window keeps what the file has now: the window sends each as it was opened (`name_was`, `folder_id_was`, `description_was`, `design_was`) and `pg_explorer_file_save_unmoved()` takes the stored value where the two are equal. Before, a save of one cell undid a colleague's rename or move (`platform/office-file-three-people-hunt.md`). After the save the window shows the stored values.

## Why?
- Since FS2 and FS4 of `plans/file-screens-removal.md` the design files' links and the code editors' way back open this window, so a designer often has the window open in one tab and Edit CSS or Edit JavaScript in another. The editors refused an older copy; the window wrote its older text over the newer save without asking (bug hunt PR #15896).
- Pinned: `tests/file_window_stale_save_test.php`.

Related: docs/memory/ui/explorer-file-window-encoding.md, docs/memory/ui/editor-edit-file-save-guards.md
