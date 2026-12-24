---
name: duplicate-folder-hunt
description: Bug hunt of the Duplicate Folder screen (duplicate_folder.php, duplicate_folder_f.php, 2026-12-06, PR #14002): the bin refused, folder and page names after Find & Replace fixed, what read clean
---

## What was the area?
- The Duplicate Folder screen (`duplicate_folder.php`, its template `includes/templates/duplicate_folder.php`) and `duplicate_folder()` in `duplicate_folder_f.php`, with the page copy it calls (`duplicate_page()`, only its Find & Replace part, which only this screen reaches).

## What did it fix? (PR #14002)
- The Recycle Bin, or a folder inside it, could be duplicated by its id: a copy of the bin became an ordinary folder beside it with copies of the binned pages back on the site. `pg_duplicate_folder_refusal()` refuses the bin and its folders on the screen and in `duplicate_folder()` ("Sorry, the folder could not be found."), as the File Manager's paste does (`pg_recycle_is_inside()`).
- A folder name lengthened by Find & Replace past 100 characters was checked for a free name, then cut by the column: it could come out as another folder's name. `pg_duplicate_folder_name()` cuts it first.
- A page name changed by Find & Replace kept a space, &, ?, % or + (an address that breaks), a / on a catalog page, or a length the column cut back into another page's name. `pg_duplicate_page_replaced_name()` cleans it as `pg_page_form_clean_name()` does and cuts it before `get_unique_name()`.

## What read clean?
- Access: `validate_user()`, the user area gate, edit rights on the parent (the copy goes there; edit rights walk down, so every page's own check passes), role 3 needs Create pages; page types a role-3 user may not set become standard.
- The copy is never wider: same access type in the same parent; no `aclfolder` rows are copied, so only rights on the parent reach it.
- CSRF token on the form; names escaped in the Summary, breadcrumb and notice (`h()` in the `{var}`); the error message escaped.
- Where the copied pages lead: `designer/copied-pages-links.md`.

Related: docs/memory/workflow/bug-hunt.md
