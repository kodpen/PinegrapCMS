---
name: document-archive-hunt
description: Bug hunt of an institution's document archive (2026-12-23, 3,400 files): same-name uploads at one moment, "Where is it used?" of a file a folder view page lists; what read clean, what was left
module: files, widgets_folder_view
---

## What was fixed?
- Two people storing a file of one name at the same moment get two names: `get_unique_name()` for a file claims the name first with `pg_file_name_claim()`, a database lock that ends with the request and is never waited for. A name another request holds counts as taken, so the second file gets "[1]". Every door that asks `get_unique_name()` has it.
- "Where is it used?" said nothing for a file only a folder view page lists. It now has a "Folder View" group (`pg_fv_pages_listing_file()`), the classic page and the widget, by the same walk the pages make (`pg_fv_listed_folders()`: archived and offline folders and what lies below them left out).

## What read clean?
- A hundred uploads: Turkish letters, spaces, brackets, another script, names over 100 characters with one beginning; each opens at the address the answer names.
- A new version at the old address: the old file to the Recycle Bin, the new one uploaded under its name. Restoring the old one gives it "[1]" and says so.
- Move, bin and restore of 75 files, of a folder; a folder's copy; Compress; the Files view and one folder's listing.
- The visitors' list of 2,675 files: 0.15 s, 630 KB; no file of a private or member folder.

## What was left?
- Issues, their files held by other PRs on the day: words inside Office documents the site search does not find (#19222); a document linked with "#page=4" or listed for members only, in no search (#19223); a document's search row and the file's name and folder (#19224); "Where is it used?" on a phone (#19225).
- A renamed document's old address answers 404 with no redirect offered: #19200, needs a decision.
- The product has no end date for a file, no "replace this file" button for a document, and no size, date, search or paging in the folder list.

Tests: `tests/file_name_claim_test.php`, `tests/folder_view_widget_test.php`.

Related: docs/memory/platform/file-replaced-same-name-hunt.md, docs/memory/ui/explorer-upload-copy-rename-hunt.md, docs/memory/designer/folder-view-hunt.md
