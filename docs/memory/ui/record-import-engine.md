---
name: record-import-engine
description: Correcting existing submitted forms and collection records from a second file (includes/fn/record_import.php): preview, write in parts, restore file, what each function takes and gives
module: record_import
---

## What is it for?
- A timing company sends corrected results, a school a corrected class list. Import Submitted Forms only adds, so 1,200 records were deleted by hand and imported again, and their addresses and comments went with them (#20147).
- Owner (2026-12-24): existing records are corrected from a file, with a preview before the write and a way to undo it. Screen: `record-import-screen.md`; the lists' Excel import calls it later.

## Which functions does a screen call?
- `pg_record_import_key_options($page_id)`: key => label of what may name a record (`reference_code`, then field ids).
- `pg_record_import_preview($user, $page_id, $csv_path, array('key', 'empty_cells', 'add_new'))`: `token`, `counts` (change, new, same, left), `headings` (columns that correct nothing: unknown, repeated, rows, files; `seconds`: Time fields that drop the file's seconds), `restore` (a known restore file). A refusal is `ok` false and `message`. A workbook goes through `pg_sheet_import_upload()` first.
- `pg_record_import_rows($user, $token, $kind, $from, $limit)`: kind `change` (`fields`: label, old, new), `new`, `left` or, after the write, `skipped` (both with `reason`). Plain text: escape it.
- `pg_record_import_write($user, $token, $seconds)`: one part; call it until `done`. Gives position, total, changed, added, skipped, restore. Done once, it writes nothing again.
- `pg_record_import_restores($user, $page_id)` and `pg_record_import_restore_file($user, $token)` (path, name): for anybody who may edit the form's records.

## What does a line do?
- Spaces around the key and its case do not count; zeros in front do: `123` where a record has `00123` is left out, not new.
- Left out with a reason: an empty key, a key twice in the file or on several records, a cell the field cannot take, a value Edit Submitted Form refuses. One refused cell leaves the whole line out.
- A cell that reads as the export writes the stored answer changes nothing, so an old answer the field would refuse today may stay.
- Nothing is deleted. The status column never changes an existing record, so no e-mail is sent. File uploads, signatures and rows fields are not corrected.
- A new line is added by the add screen's write, without asking for required fields (as Import Submitted Forms) and without e-mails. It gets its key too.

## What does the write do?
- Per record, under the lock of the Preview's own save: rights again, the record's hash against the preview, the checks again, the answers in one transaction, last modified, address, page cache, History (`edit`, `restore`), log, translations. A quiz is not scored again, as on the edit screen.
- A request cut in between goes on from its place; a record already saved is finished, a new line is never added twice.

## How is it undone?
- The restore file (the export's shape, one column a changed field) is made before the first write; if it cannot be made, nothing is written. Records the run skipped are taken out at the end.
- Given back unchanged it is known by its SHA-256, and the run's own plan puts back the exact rows: also an empty required field or a text from before the field was a date. The options do not count then.
- Saved again by a spreadsheet it is an ordinary file: key `reference_code`, `empty_cells` on, and the checks hold.
- Added records stay.
- An erasure reaches these files: `core/record-import-erasure.md`.

## Where do the files stand?
- `data/record_imports/<32 hex>.json|plan|skipped|csv`, never served. Not `data/temp`: the Cleanup tool empties it. An unconfirmed preview goes after a day, a confirmed run after 7 days (`pg_record_import_sweep()`, each preview and `job.php`).

Tests: `tests/record_import_test.php`.

Related: docs/memory/ui/submitted-form-import-export.md, docs/memory/designer/collection-revisions.md, docs/memory/platform/clean-up-tool-file-list.md
