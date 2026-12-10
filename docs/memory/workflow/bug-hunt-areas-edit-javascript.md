---
name: bug-hunt-areas-edit-javascript
description: Bug hunt of Edit JS (edit_javascript.php, 2026-12-10): stale save refused, Recycle Bin files not found, an unreadable file named; what read clean, issues #14859-#14861
module: files
---

## Which area did the hunt read?
- `edit_javascript.php` (Edit JS of a design .js file): rights, CSRF, the record gate, opening, Save, Save & Return, Duplicate, the whole-file write, and how `get_file.php` serves the saved file. The earlier hunt of the same screen: `bug-hunt-areas-code-editor-files.md`.

## What does Save do when the file changed after the editor was opened?
- As on Edit CSS (`bug-hunt-areas-theme-css.md`): the form carries `opened_digest` (`pg_file_opened_digest()`), Save and Save & Return check `pg_file_changed_since_opened()` before writing and open the editor again with "{var:1} was changed after you opened it. Your text is kept here: save again to write it over that change." and the typed code. Duplicate is not checked.
- Before: the later of two tabs or designers wrote its older copy over the newer save without a word.

## What other faults were fixed?
- A design file in the Recycle Bin opened from an old link: Save wrote over it, Duplicate put a copy into the bin with no restore record. The record gate now adds `pg_design_files_bin_where()`, as Edit Design File does: "Record not found." (404) on opening and saving.
- A file PHP may not read showed "The text of this file is not saved as UTF-8…". Now the screen stops with "{var:1} could not be read." and Go back, as Edit CSS does.
- Tests: `tests/edit_javascript_save_test.php`.

## What read clean?
- Designer area gate before the record; token on every POST; the stored name written, never the posted one; `send_to` single-valued and through `pg_safe_back_url()`; the code printed with `h()`; size, audit and log only after a whole write.

## What was left as issues?
- The design file text editor (`editor_edit_file.php`) had the same three faults (#14859), now fixed the same way: `ui/editor-edit-file-save-guards.md`. Edit CSS opens Recycle Bin files: #14860.
- `get_file.php` serves a .js design file `public, max-age=604800` under an unchanged address, so browsers keep the old script up to a week after Save; the remedy needs a decision: #14861.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-code-editor-files.md, docs/memory/workflow/bug-hunt-areas-theme-css.md
