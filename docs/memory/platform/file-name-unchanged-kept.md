---
name: file-name-unchanged-kept
description: A save that posts a file's name unchanged keeps the stored name (pg_file_save_name()); only a changed name goes through prepare_file_name(), so a legacy name is not renamed on disk (#14022)
module: files
---

## What broke?
- A file stored before today's name rules (`My File.pdf`, a space, a plus sign, a comma) was opened in the File Manager's file window and only its description was changed. Save renamed it on disk to `My_File.pdf`, and every page, mail and site setting that linked to the old name got a 404 (issue #14022).
- Why: the `explorer_file_save` handler (`includes/explorer/handle_file_window.php`) ran `prepare_file_name()` on the posted name even when it equalled the stored one; the cleaned name differed, so the rename ran.

## What is the rule now?
- A save of a file's record asks `pg_file_save_name($posted, $stored)` (`includes/fn/files.php`): a posted name that equals the stored name after `trim()` is kept exactly as stored; a changed name is prepared with `prepare_file_name()` as every other way of naming a file does.
- The file window's save uses it. Edit File (`edit_file.php`) keeps an unchanged name the same way (bug hunt PR #14019).
- A new door that saves a file's record with a name field keeps this rule: never prepare a name the person did not change.

## Where is it tested?
- `tests/file_window_name_save_test.php`: the helper, and that the handler calls it.
