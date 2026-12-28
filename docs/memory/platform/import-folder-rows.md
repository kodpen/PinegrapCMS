---
name: import-folder-rows
description: Import screen's folder rows (Folder for pages, Folder for files, Folder for pictures): what the first choice does, the real leave-out choice, what happens to redirects, comments and pictures
module: importers
---

## What do the choices of a folder row do?
- The first choice (empty value) imports: pages become drafts with no folder chosen, files go into the root folder. It says so in words; it read "Leave out" while everything was imported (#22141).
- The last choice, `PG_IMPORT_LEAVE_OUT`, leaves the kind out. Between them stand the folders.
- A row built by `pg_import_folder_row()` carries both texts; the screen adds the leave-out value to the row's choices, so `pg_import_mapping_clean()` lets it through as one of them. Every other optional row keeps "Leave out" as its empty value.

## What happens when the pages are left out?
- `pg_import_precheck_page()` refuses each page with the reason, so the check, the run and the report say the same: "Cannot be placed", then skipped.
- No redirect is made to one: a redirect follows only an item that was made. A page's comments are skipped, as their page was not imported. Posts are not touched.

## What happens when the files are left out?
- `pg_import_precheck_file()` refuses each file item, and `pg_import_media_fetch()`, the one door of every fetch, refuses before it asks the address. The row of a file says so in its help line, as posts and products lose their pictures.
- A picture in a text keeps its old address with a note, as one that cannot be fetched does. A record gets no featured picture and a note; its waiting row is kept, so a later import that takes the files gives it the picture. A product is made without pictures, with a note. A file an earlier import fetched is still used: nothing is fetched for it.

## Does the screen follow the choice?
- The check runs before the choice, so the counts and the First items' notes follow the row on the screen, the way the authors' row does (`makes`, `left_out`). `pg_import_row_out_value()` says which value of a row means left out, `pg_import_left_out()` whether the import's mapping holds it.
- `pg_import_rows_by_kind()` ties a kind to its row; the comments of a page follow the row of the pages. Product files hold no `file` items, so "Folder for pictures" left out shows in the help line and as a note on each product, not as a count.
- No menu is imported, and a link inside a text keeps its old address whatever the rows say.

Related: docs/memory/platform/import-screen.md, docs/memory/platform/import-media.md
