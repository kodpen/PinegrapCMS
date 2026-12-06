---
name: bug-hunt-areas-theme-css
description: The bug hunt of Edit CSS (edit_theme_css.php, 2026-12-06, PR #14044): the stale-save refusal, the list-valued link fields, the unreadable file, what read clean
module: files
---

## Which area did the hunt read?
- `edit_theme_css.php` (Edit CSS of a theme or design .css file): opening, Save, Save & Return, Duplicate, the whole-file write, the audit line, `reload_theme.php` and its return.

## What does Save do when the file changed after the editor was opened?
- The form carries `opened_digest`: `pg_file_opened_digest()` (`includes/fn/files.php`), the sha1 of the file on the disk, or `none` when it is missing or unreadable.
- Save and Save & Return check `pg_file_changed_since_opened()` before writing. A changed file (another tab, another designer, the theme designer) is not written: the editor opens again with "{var:1} was changed after you opened it. Your text is kept here: save again to write it over that change." and the typed code.
- The reopened form carries the digest of the file as it now is, so a second Save writes over the change knowingly. A post without a digest (a form opened before the field existed) is not checked. Duplicate writes a new file and is not checked.
- Before: the later Save silently wrote the older copy over the newer one.

## What other faults were fixed?
- `send_to[]=x` or `from[]=x` in the link or the post was a TypeError in `h()` / `urlencode()` and an error page; both are now `pg_request_single_values()`.
- A file on the disk PHP may not read opened as an empty editor and Save wrote over it; now the screen stops with "{var:1} could not be read." and Go back.
- Tests: `tests/edit_theme_css_stale_save_test.php`.

## What read clean?
- Designer gate before the record; the record gate (design file, plain `.css` name inside the files folder) before both branches; the posted name never read; CSRF token on the post.
- The write through `pg_file_write_whole()` (no half-written file); size, audit and log only after a whole write; Duplicate named after the stored file and opening only Edit Theme File or Edit Design File; `send_to` through `pg_safe_back_url()` and `reload_theme.php` through `pg_safe_redirect_path()`; names and values printed with `h()`.
- Not fixed, shared with every file creator: `get_unique_name()` checks the web root, not `data/files`, so a Duplicate could take the name of a leftover file on the disk that has no row.
