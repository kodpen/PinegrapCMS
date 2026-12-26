---
name: erasure-waiting-imports
description: An import that waits or runs at a personal data erasure leaves the person's rows out: the mark beside its file, who reads it, the order of the erasure, what is said [decision]
module: import_erased_marks, privacy_waiting_imports
---

## What is the rule?
- Architect (2026-12-26): an import waiting or running at an erasure closes with nothing new kept of the person. The importer skips their rows by a keyed digest of the erased addresses, and that mark goes with the import's own sweep, never later. An erasure still keeps no digest for good (`workflow/decisions-made-product-304.md`).

## What is the mark?
- `<file>.erased` beside the import's file (`data/temp/import_<id>.erased` for Import from another platform): one HMAC under `ENCRYPTION_KEY` a line. No column, no address.
- Every import that waits or runs gets it, whether the address is found in its file or not. One that cannot be marked (a full disk, no key) ends and its file goes.

## Which imports read it?
- Import from another platform: customers by any cell, authors and comments by their own address, records by a field that is an address and nothing else. An article stays, whoever wrote it.
- Import Accounts from CSV (ERP): any cell, also of a column that is not mapped. A Data table's file: any cell.
- A workbook whose sheet is not chosen yet: Import Contacts, Users, Submitted Forms, the correction of records, the ERP accounts.
- Imports of a list and of corrected records lose the rows themselves: `list-import-goes-on.md`, `record-import-erasure.md`.
- Payments, tracking numbers, short links and campaign profiles bring in nobody and wait nowhere. A board or notes brought into the Workspace are free text: not reached.

## How is a row written at that very moment handled?
- `pg_privacy_erase()` asks for open imports, holds them (`pg_privacy_imports_hold()`), then reads the person once more and only then writes. What an import wrote before the hold is erased with the rest.
- The importer holds the mark (`flock`, shared) while it reads it and writes a row (ERP: a batch of 100); the erasure adds its line and waits for that row, 45 s at most.
- An import that ends during the first reading counts as open: it is asked before that reading. 165 erasures beside a running import left nobody (confirmed 2, 2026-12-26)
- The hold comes before the erasure's state is begun (`pg_privacy_erase_start()`). One that fails is tried again by the section `waiting_imports`, so the erasure can be finished later (`privacy-erasure-can-be-finished.md`).
- A new importer that keeps a file between two requests joins `pg_import_waiting_files()` and reads the mark for each row.

## What is said?
- Report: "1 row skipped: this person's data was erased.", more rows in their own sentence; the row's line names nobody, nor does a line written before the erasure.
- Erase screen: "Rows left out of imports that wait or run (number of imports)", so a person who stands only in a waiting file can be erased. Under "Where the name may still stand": a row without their address is not recognised and is looked for by hand.
- An address that is also somebody else's is not marked: the screen says the rows are looked for by hand.

## When does it go?
- With the import's file: 30 days after the end, 7 days for one never started, Undo, Discard the upload. ERP and Data table files and their marks: a day, workbooks an hour (`pg_import_waiting_sweep()`, `job.php`).

Tests: `tests/import_erased_marks_test.php`, `tests/privacy_imports_test.php`.

Related: docs/memory/core/erasure-imports.md, docs/memory/core/personal-data-erasure.md
