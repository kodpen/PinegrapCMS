---
name: import-pictures-left
description: Content import: how large a fetched file may be (its own limit, not PHP's upload limit), a text with more pictures than one step holds, what the report says of pictures left at the old address
module: importers
---

## How large may a fetched file be?
- 64 MB (`PG_IMPORT_MEDIA_MAX`), for pictures and attachments, also of a product and of a product picture given as an address. PHP's `upload_max_filesize` and `post_max_size` do not count, lower or higher: the server fetches the file itself. Architect (2027-01-01): PHP's upload limit does not bind the import.
- Before #24305 it was PHP's limit: with the default of 2 MB most photographs stayed at the old address.
- A site has no upload size setting of its own in MB. "Shrink Pictures On Upload Above" (`image-upload-cap.md`) still works on every fetched picture.
- The supplier feeds take the same limit and the same checks (`commerce/supplier-feed-drafts.md`).

## What keeps a large picture from ending the run?
- Disk: `pg_explorer_disk_has_room()` is asked before each fetch. Memory: `pg_import_media_memory()` raises `memory_limit` for a picture that is read whole, and refuses it where that is not allowed. Too many pixels to shrink: stored as it came, as an upload is.
- Measured at `memory_limit` 128M: a picture of 54 MB and one of 20,000 x 16,000 px came in.

## What if a text has more pictures than a step has time for?
- A record or a page goes on in the next step: `pg_import_media_localize()` throws `PgImportPicturesGoOn` once the step's time is up and a picture was fetched; `pg_import_write()` answers `again` and `pg_import_run()` gives the same item again. Nothing of the item is written by then, and what was fetched is found in `import_items`. No state is kept.
- So a writer of these two kinds writes nothing before its pictures are fetched.
- After 25 failures in one step (`PG_IMPORT_MEDIA_PER_ITEM`) the rest of a text is not asked for: a dead site would hold the run.
- A product makes its categories and options first, so it is not given again: its description fetches 25 pictures at most. Before #24305 that held for every text.

## What does the report say?
- One line a record (`pg_import_media_notes_line()`): how many stay, that they are lost when the old site closes, then each reason with its addresses, as many as the line holds (`PG_IMPORT_REASON_LENGTH`), then "and N more."
- Importing the file again does not fetch them: the record is skipped as imported already. Undo and a new import does.

Tests: `tests/import_check_test.php`, `tests/import_media_test.php`.

Related: docs/memory/platform/import-media.md, docs/memory/platform/import-skipped-rows.md
