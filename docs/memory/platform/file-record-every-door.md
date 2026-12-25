---
name: file-record-every-door
description: Which places that make a new file take it back when its files row cannot be written, which ones still write the row themselves and why, and the order of writes a new door keeps
module: files
---

## Which doors take the file back?
- Besides those in [[file-record-or-no-file]]: the File Manager's New file, New spreadsheet and New document, Compress, Extract and Save a copy as .xlsx; the chat's attachment; Create File; the rich text editor's upload; Duplicate in the three code editors; Import ZIP; the panel's `upload_file` action.
- And the designer's New file, theme, HTML import, library item and saved look or palette; pictures kept from a Word document; a file sent by an applicant's correction link; pictures of a Workspace canvas.
- Each writes the row with `pg_file_record_new()` and reads its 0. `tests/file_doors_record_test.php` holds the list: a new door goes into it.
- Before, `db()` or `output_error()` ended the request with "Query failed" and the file stayed on the disk with no record.

## What does the person read?
- `pg_file_not_recorded_message()` with the name they know (the sent name, the archive's entry), not a generated one.
- A code editor opens again with the message and the typed code. Extract names up to three files, goes on with the rest and answers `partial`. Import ZIP gives a backed-up old file its name back.

## What order does a new door keep?
- Every query first (the folder, a setting), then the file, then the row: a query that fails in between ends the request and leaves the file.
- After long work on the file (a picture shrunk, a large archive) `pg_db_guard_wait_back(20)`, then the row.

## Which places still write the row themselves, and why?
- Already clean, they remove the file on a refused row: Upload Design Files, a custom theme file, Import My Site, product form uploads, volunteer documents, the Artifact Canvas.
- The row comes first, so no file can be left: a system theme (new, CSV, Duplicate in the Theme Designer).
- The file is what is used, with or without a row, so it is not removed: `dkim.key` / `dkim.pub`, the IndexNow key file, a design's variables file (its next save writes the row).
- The ERP document archive uses `db()` inside the document's own work: going on after a refused row there is a change of its own.
- Installer, sample content, site migration, the legacy trial's import: they run as a whole and are run again.

Related: docs/memory/platform/file-record-or-no-file.md, docs/memory/platform/disk-full-hunt.md
