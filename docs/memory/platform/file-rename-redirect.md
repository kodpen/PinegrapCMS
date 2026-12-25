---
name: file-rename-redirect
description: A renamed file's old address: the question the File Manager asks when the file is named somewhere, the short link it keeps, which links give a file its name back, a file in a private folder
module: short_link_redirects
---

## When does the File Manager ask before it renames a file?
- When "Where is it used?" finds the file somewhere and its stored name changes. A name typed in the list and the file window's Save both go through `askFileRename()` (`view_folders.php`): the window lists the places and offers "Send visitors of the old address here (301 redirect)", on by default, as a page's rename does (`page-rename-redirect.md`).
- A file nobody names, a new name that is stored as the old one or differs in case alone: no question, no link. Cancel leaves the name.
- Before #19200 every page, mail and search result naming the old address answered 404, with no word.
- Who: role < 3, short links being a manager area. A basic user with rights on the folder sees the places and is told to ask a manager; `pg_explorer_file_redirect_asked()` drops the wish on the server too.

## What does the rename write?
- `pg_short_link_file_renamed()` (`includes/fn/short_link_redirects.php`): a permanent short link from the old name with the file as its destination, never an address, so A to B to C leads both old names straight to the file.
- Its tracking code is `renamed-file` (`PG_SHORT_LINK_RENAMED_FILE`): the mark of a link a rename made. A link to a file keeps no tracking code otherwise, so saving the link on its own screen takes the mark off and it becomes somebody's own.
- The rename answers `notes` and `warnings` (`pg_short_link_file_renamed_messages()`), shown as toasts: a name no short link can have, or one taken by now, is a warning.

## What if the file is not open to everybody?
- The link's answer is 0 instead of 301: `get_file.php` shows the file at the old address and asks there as at its own. A 301 would tell a stranger the new name. The links earlier renames left are set to 0 by the same rename. An ERP document counts as not open.

## Which links give their name to a file?
- `pg_short_link_yields_to_file()`: a marked link to any file, new ones included (upload, New File: `get_unique_name()`), and a 301/302 link to the file's own old address. Every door asks `pg_file_name_available()`. Any other link, a page or a file holds its name.
- Why any file, where a page's redirect yields to its own page only: the usual next step is to upload this year's `price-list.pdf`, which would otherwise be stored as `price-list[1].pdf`.
- A file always wins over a link: the router looks for files first, so nothing loops. An upload leaves the link asleep; a rename deletes the marked links at its old and new name.

## Which renames ask nothing?
- Bulk Rename, Undo and the All Design Files list: no link is added, a link holding the new name goes. Redo repeats the first choice. The API and MCP cannot rename a file.
- Edit Theme File has its own check and still refuses a name such a link holds.

Tests: `tests/file_rename_redirect_test.php`.
