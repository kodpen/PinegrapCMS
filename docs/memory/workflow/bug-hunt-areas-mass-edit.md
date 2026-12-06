---
name: bug-hunt-areas-mass-edit
description: Bug hunt of Pages › Mass Edit (mass_edit.php, 2026-12-06): four faults fixed in Find & Replace and the grid save, what was read clean
module: page_bulk
---

## What was looked at?
- `mass_edit.php` whole: the field choice, the paged grid and its submit script, the grid save, Find & Replace, the Recycle Bin guard (`$live_pages_where`), the page name rules (`pg_page_form_bulk_name()`, `check_name_availability()`), the length checks, the short link cleanup on rename, the Last Modified touch, the audit rows, the tag cloud update. Compared with Edit Page's save and the File Manager rename.

## What was fixed?
- Find & Replace on Web Browser Title or Description counted, wrote, touched and audited every page whose column was NULL (the column default) though nothing matched: `str_replace()` / `preg_replace()` answer '' for NULL, which is not `=== NULL`. The current value is read as `(string)` now.
- A grid save whose changes were all refused (name in use, blank, too long) said "No change detected." under the list of refused pages; it says "No change was applied." now, as Find & Replace does.
- Find & Replace came back to the first screen of the grid; the card posts `screen` and both saves come back to it.
- The grid save wrote posted values as given: an array (`page_title_1[]=x`) ended the request with a TypeError in `escape()` halfway through the pages, and the site search switch stored any text. Values are read only as text (`$posted_text`), the switch only as '0' or '1', compared as int, so a NULL `page_search` posted as 0 is no change.
- Tests: `tests/mass_edit_save_test.php`.

## What was read clean?
- The Recycle Bin guard covers the bin folder and every folder inside it (`pg_recycle_bin_folder_ids()`) in the list, count, Find & Replace and save.
- The confirm of Apply Changes is asked on click, before the submit script disables unchanged fields, so a No leaves every field editable.
- The chips field rewrites its value only on a change, so an untouched keywords field is not posted.
- The AI marks need no code here: a mark holds only while its text matches (`ui/ai-write-marks.md`). The page cache is made old by any signed-in POST (`platform/page-cache-invalidation.md`).

## What was left, and why?
- A rename never adds a 301 from the old name: the screen says so on purpose (the comments at both renames), as the File Manager rename.
- Two pages swapping names in one save are both refused (each new name is still held when it is checked); rare, and the notice names them.

Related: docs/memory/ui/mass-edit-live-pages-and-input-vars.md, docs/memory/ui/mass-edit-find-replace.md
