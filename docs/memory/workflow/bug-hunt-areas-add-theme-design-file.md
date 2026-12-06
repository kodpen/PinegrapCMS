---
name: bug-hunt-areas-add-theme-design-file
description: Bug hunt of Create Theme (add_theme_file.php) and Upload Design Files (add_design_file.php), 2026-12-06, PR #14070: three faults fixed, what read clean, what was left
---

## What was the area?
- Create Theme (`add_theme_file.php`, the custom CSS upload; System is closed) and Upload Design Files (`add_design_file.php`, the drop area and the fallback form): names and clashes, types and sizes, uploads over the server's limits, the answers the drop area reads, folder and rights, the `files` row. PR #14070.
- Driven on a sandbox (upload_max_filesize 2 MB, post_max_size 8 MB) with Playwright at 1440 and 390 px, light and dark; tests in `tests/add_theme_design_file_test.php`.

## What did it fix?
- Create Theme: a refused upload (name taken, not CSS, too big) came back with the first folder selected while the description was kept: the folder select is no liveform field and the redirect carries no id. The GET branch now reads the posted `folder` back first.
- Create Theme: a custom CSS that could not be copied gave a bare "Copy did not work." page. Now the file box says "{name} could not be written to disk."; a copy cut short or a refused `files` row takes the copied file back out, so no file without a row holds the name for the next upload to overwrite.
- Both screens wrote the posted folder unchecked: a folder deleted in another tab left the upload in no folder (unseen in the File Manager), one sent to the Recycle Bin left it there with no restore record. Now refused before any write with "The folder you selected no longer exists. Please select another folder." or "A folder in the recycle bin cannot be used here." (`pg_recycle_is_inside()`); the drop area gets it in JSON with 400.

## What read clean?
- Drop area: a file over upload_max_filesize is refused on its tile and, sent anyway, listed as a warning on the list while the rest land; a queue over post_max_size answers 413 with the sizes; a blocked type answers 415 before anything is written; an expired token 403; a clash is renamed `name[1].txt` and named in the notice; sizes in the panel's units (`platform/upload-drop-area-sizes.md`).
- Create Theme: `shell.php.css` is stored as `shell_php.css` (`prepare_file_name()` turns inner dots into `_`), so the CSS-only rule needs no blocked-name check; `Upper.CSS` is stored and served as text/css; no file, a taken name and a server size refusal are the file box's errors.
- `?id[]=1` on either screen draws the form; no PHP notice or console error on either screen.

## What was seen and left?
- Upload Design Files' fallback form (no JavaScript) lands on the design files list without its `send_to`; old browsers only.
- Once, after a 415 refusal, the browser asked for `/pinegrap/[object%20Event]` (404); not reproduced in five more runs, cause not found.
- Neither screen announces `file.created`: written behaviour (the webhook list says "not design or theme imports").

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/design-file-shared-form.md, docs/memory/ui/theme-screens-names-and-returns.md
