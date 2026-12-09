---
name: bug-hunt-areas-file-picker-search
description: Bug hunt of the server search of a file field (2026-12-09): a search now reads names starting with the typed text first; what read clean, what was left
module: file_picker_search, picker
---

## What was read?
- `includes/fn/file_picker_search.php` and the door `file_picker_search.php` whole; in `includes/fn/picker.php` the kinds, `pg_picker_access_verdict()`, `pg_picker_files_where()`, `pg_picker_where_for()`, `pg_picker_like_term()`, `pg_picker_matches()`, `pg_picker_search_rows()`; the combobox's server search in `assets/js/pg_fields.js`; the short links list quick edit's File cell (its only caller).

## What was fixed?
- A search read at most 400 rows (`pg_picker_scan_limit()`) ordered by name, so on a site with more than 400 names merely holding the text ("a-logo-1.png" ...) the file starting with it ("logo.png") was never read and never offered, in the quick edit's File cell and in the picker's own search. `pg_picker_search_order()` orders the read by "starts with the LIKE term" first, then by name.
- PR: the `[iş] Bug hunt — the server search of a file field` PR of `fix/bug-hunt-file-picker-search`.

## What read clean?
- Kinds: only `site_icon`, `public_image` and `file` are answered; any other name, a list or an empty value is a JSON 404. Roles 0-2 search all three, role 3 only `file` and only with edit rights in a folder (`no_acl_check()`), kept to the folders they may edit.
- Left out always: the Recycle Bin and its sub-folders, attachments, files in no folder (ERP PDFs, volunteer documents), a language's picture of a Design Canvas file; a public kind only lists files of public folders, no ERP document.
- The typed text: trimmed, cut to 100 characters, folded (case, accents, i/ı/İ); `%`, `_` and `\` escaped for LIKE, quotes escaped for SQL. An empty text answers nothing and the field shows its stored choice. At most 30 answers, names starting with the text first.
- No CSRF token by design (read-only GET, see the door's header). No session answers a JSON 403 before `validate_user()`. The answer is JSON with `<`, `>` and `&` hex-escaped and the script draws it with `textContent`.

## What was left, and why?
- The door keeps the session lock for its run (the picker door releases it): the search is a short read, so no request is held long.
- A Manager or User whose account is disabled under a live session gets `validate_user()`'s redirect, which the field shows as "No results" instead of the session message: rare, and the next page load signs them out.
- Folding "ß" to "ss" and "æ" to "ae" may not meet the column's collation in the LIKE read, so such names can be missed: rare letters in file names.
