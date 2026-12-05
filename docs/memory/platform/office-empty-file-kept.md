---
name: office-empty-file-kept
description: An empty (0-byte) .docx, .xlsx, .pptx or .ods is refused by pg_office_open() before ZipArchive opens it, because libzip deleted it on close (#13119)
module: office
---

## What does the preview do with an empty office file?
- `pg_office_open()` (`includes/fn/office.php`) refuses a file shorter than 22 bytes (the smallest zip, its end record alone) with "The file could not be read." before `ZipArchive::open()`. The file stays on the disk.

## Why?
- `ZipArchive::open()` without flags takes a 0-byte file for an empty archive (PHP 8 also warns "Using empty file as ZipArchive is deprecated"), and libzip deletes an archive with no entries when it is closed. The preview's `close()` after the missing `[Content_Types].xml` removed the file.
- Symptom (#13119): File Manager › New › New File named `Rapor.docx` made a 0-byte file; its preview deleted it and the file window said "The file is recorded here but not on disk." An uploaded empty office file went the same way. New File now refuses such an ending in its name window (#13520, `ui/explorer-new-menu.md`).
- The same 22-byte guard stands in the zip extraction (`includes/fn/files.php`, "not a valid zip file").

## How is it tested?
- `tests/office_test.php`, `test_office_empty_file_is_refused_and_kept`: each of the four kinds refused and still on the disk.

Related: docs/memory/platform/zip-entry-declared-size.md, docs/memory/ui/explorer-new-menu.md
