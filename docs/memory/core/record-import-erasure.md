---
name: record-import-erasure
description: An erasure of a person's data reaches the files an import of corrected records keeps (data/record_imports): by record id, previews end, restore files keep working for everybody else
module: record_import_erase
---

## What is the rule? (architect, 2026-12-24)
- An erasure reaches the files an import keeps. It is the entry `record_imports` of `pg_privacy_erase_tables()`, which has `files` (a function) in place of a table; `pg_privacy_erase_run()` calls it with the ids of `revision_form_ids`. The retention rule of form submissions runs the same entry.
- The count shown and written to the audit line is the number of runs that held one of the records.
- A preview's plan goes before the records do (`pg_privacy_imports_hold()`), so the runs are counted first: the result and the audit line say as many files as the confirmation screen.

## What happens to a file?
- The record's change leaves the plan and the skipped list. A restore file that held it is removed and made again from the plan at its next download.
- The known SHA-256 stays: a restore file downloaded before still puts back everybody else and never the erased record.
- A run with no record left keeps only its state, for its days: the downloaded copy stays known, so it is not read as an ordinary file that would add the person as new.
- What cannot be rewritten (a full disk, a lock not free in 45 s) is deleted.

## What of the lines without a record's id?
- New and left out lines are not searched for by an address. They leave every plan at any erasure.
- `data/record_imports/erased` holds the time of the last erasure. A preview made before it cannot be confirmed: the screen says records were erased and asks for the file again.
- A run cut in between goes on with its changes; its new lines are named as not added.

- A workbook whose sheet is not chosen yet: the preview leaves the person's lines out with the reason (`erasure-waiting-imports.md`).

## Who else reads or removes the files?
- The export of personal data does not read them. The inventory line `record_imports` has `files`, the function that counts them in place of a table's rows, and names them with 7 days for a confirmed run and 1 day for a preview; `pg_record_import_sweep()` in `job.php` removes them.

Tests: `tests/record_import_erase_test.php`.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-inventory.md, docs/memory/ui/record-import-engine.md
