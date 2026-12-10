---
name: bug-hunt-areas-explorer-handlers
description: The bug hunt of the File Manager's short link and folder settings handlers (2026-12-10, #14815): the two faults fixed, what was read clean, what was left open
---

## Which area was hunted?
- `includes/explorer/handle_short_links.php` (Short Links list, the window's choices, Create, Rename, the window's save, Duplicate/Paste, Delete) with `pg_short_link_read_request()` and the row helpers in `includes/explorer/short_links.php`.
- `includes/explorer/handle_folders.php` (the upload window's folder list, the folder settings drawer's read and save) and the script that calls them in `view_folders.php`.
- Earlier short link hunts: `bug-hunt-areas-short-links.md`, `-short-link-quick-edit.md`, `-import-short-links.md`.

## What did it fix?
- Duplicate (and Paste) copied a link whose page, product, product group or file was in the Recycle Bin, or gone, into a new link to it, which Create refuses. The copy is now read as a new link (`pg_explorer_short_link_copy_request()` into `pg_short_link_read_request()`) and refused with Create's message.
- Rename and the window's name field said "already in use" for a name a short link in the bin holds, a link the screen does not show. They now give the classic screens' message (`pg_explorer_short_link_name_taken()`, which asks `pg_short_link_form_name_binned()`).
- Tests: `tests/explorer_handle_short_links_test.php`.

## What was read clean?
- Rights: role 3 refused for every `explorer_short_link*` type in the prelude; each handler finds the row through `pg_short_link_by_id()`, which leaves binned links and lists posted as ids out.
- Create: a posted name through the name rule and a free numbered name; once links get a token and no name; timed lengths from the list only; loop and self checks. Update: name checked before anything is written; every destination column written; the stored binned target may stay; renew only on a timed link. Delete: to the bin after the upgrade, before it permanent.
- Folder settings: `check_edit_access()` on read and save, styles for roles below 3 only, the root keeps its order and archive, order kept within -9999 to 9999. The `''` written for "not archived" into the tinyint column is stored as 0 under the panel's pinned `NO_ENGINE_SUBSTITUTION` mode. The upload list skips the bin and offers only folders the upload accepts.

## What was left open?
- A copy of a timed link keeps its end time, so a copy of an expired link is born expired; the handler says this is meant.
- The window offers "Show the destination" on a pattern name; saved, it becomes 301 without a word (as in the quick edit).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/short-link-recycle-bin.md, docs/memory/commerce/short-link-binned-destination.md
