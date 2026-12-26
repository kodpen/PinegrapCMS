---
name: privacy-erasure-shared-row
description: An erasure and a row of a Record rows field that two records list: the row stays with the record that keeps it, the erased record no longer names it, and "Where the name may still stand" lists it
module: privacy, privacy_names_left, collection_rows
---

## What does an erasure do with a row another record lists too?
- It takes the row off the erased person's list and leaves the row, with its answers and files, where the other record keeps it, also when the row itself is under the erased person's account or contact (#21176).
- The rows such a row lists itself stay with it.
- If every record that lists the row goes in the same run, the row goes too.
- An ordinary record's rows are erased with it. A read that fails ends the search for rows: the submissions themselves go.
- An answer in the row that is exactly the person's address loses that value, as in any other record (`form_data_cells`).

## Where is it decided?
- `pg_privacy_erase_form_scope()`: the rows that stay are `shared_row_ids`, no part of `form_ids`, so the tables, files and revisions never reach them. The retention rule for forms asks the same function, one submission at a time.
- `pg_coll_rows_shared_ids()` (`includes/fn/collection_rows.php`) finds them over `pg_coll_rows_held_elsewhere()`.
- The personal data export reads the same `form_ids`, so such a row is not exported as one of the person's record's rows.

## Where does the report name it?
- "Where the name may still stand", the line "Rows of the person's records that another record keeps" (kind `shared_rows` of `pg_privacy_names_left_kinds()`), with a link to each. The scope is made before anything is written, so the dry run and the run say the same number.

## What does it cost?
- One more read of the lists: about 15 ms for a person with 500 records of two rows each, beside 2,000 other lists; about 2 ms for one record (sandbox, MariaDB) (confirmed 1, 2026-12-25).

Tests: `tests/privacy_erasure_shared_row_test.php`. Related: docs/memory/designer/collection-rows-one-record.md, docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-copied-texts.md
