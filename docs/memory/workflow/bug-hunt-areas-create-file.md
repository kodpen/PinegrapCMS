---
name: bug-hunt-areas-create-file
description: Bug hunt of the File Manager's Create File screen (create_file.php) and check_if_file_exists.php (2026-12-09): four fixes, what read clean, what is left
module: files
---

## Which area was it?
- The File Manager's Create File screen (`create_file.php`): the name, the type menu, the folder, the content written, the Design File switch, the CSRF token and the role gate; and `check_if_file_exists.php`, the name check of an older upload form.

## What was fixed?
- Content over `post_max_size` emptied the request and the empty form was drawn again: the typed code was lost without a word. The screen now calls `pg_upload_refuse_discarded_body()` right after `init.php` (`platform/upload-limits-and-empty-post.md`).
- A field posted as a list (`type[]=js`) ended the request with a fatal error (`strtolower()` of an array); `pg_request_single_values()` drops it first.
- Any posted type was taken: `type=html` made an empty `x.html` with the typed content dropped and `html` stored as the row's type. `pg_create_file_type()` takes only the menu's six (txt, json, svg, xml, css, js); another is refused with "This file type is not allowed.".
- A folder that does not exist (none chosen, deleted meanwhile, a crafted id) was written into the row: a file no list shows, since the lists join the folder. Refused with "Sorry, the folder could not be found.", as the designer's New CSS/JS file does.
- "style.css" typed with .css chosen was stored as `style.css.css`. `pg_create_file_typed_name()` drops a typed copy of the chosen extension, as the File Manager's New menu does (`pg_explorer_new_kind_file_name()`); the Summary card shows the same name.

## What was read and found clean?
- A name with a path or a backslash: `prepare_file_name()` turns every character outside `A-Za-z0-9._-[]` into `_`, so no name leaves the files folder. Turkish letters are transliterated ("Özet" is `Ozet.txt`), spaces become `_`, a run of dots one dot.
- A refused extension inside the name ("shell.php" with .txt) is refused by `pg_upload_name_blocked()` on the name as typed.
- A name taken in another case: `get_unique_name()` asks `check_name_availability()` in lower case, so `Notes.txt` beside `notes.txt` becomes `Notes[1].txt`.
- The CSRF token (`validate_token_field()`), the folder edit check (`check_edit_access()`), the Design File flag only for Designer and above, the escaped description, error texts passed through `h()`.
- An empty name gives `file.txt` (`prepare_file_name()`); an empty content writes an empty file and its row.

## What is left?
- `check_if_file_exists.php` is called by no screen or script in the code. Its answer is one of three fixed words, so nothing is echoed unescaped. Removing it is a clean-up proposal, not a hunt's fix.

Tests: `tests/create_file_test.php`.
