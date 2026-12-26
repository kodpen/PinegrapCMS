---
name: privacy-erasure-shared-row
description: An erasure and a row two records list: the row stays with the record that keeps it, its link to the person is cut, and "Where the name may still stand" lists it
module: privacy, privacy_export, privacy_names_left, collection_rows
---

## What does an erasure do with a row another record lists too?
- It takes the row off the erased person's list and leaves the row, with its answers and files, where the other record keeps it, also when the row itself is under the erased person's account or contact (#21176).
- The rows such a row lists itself stay with it.
- The link is cut before the lists of the person's records go (`shared_rows` has no `last` mark, `form_data` has 1), so an erasure or a rule finished later leaves the same rows.
- If every record that lists the row goes in the same run, the row goes too.
- An ordinary record's rows are erased with it. A read that fails ends the search for rows: the submissions themselves go.
- Where the row's own record carries the person's account or contact, that link is cut (entry `shared_rows` of `pg_privacy_erase_tables()`, `_pg_privacy_erase_apply_shared_rows()`): account, contact and last editor, each only where it is theirs; the visit (IP address, tracking codes, referrer) when they sent it. Another sender stays the sender. The report counts these rows as "Rows another record keeps".
- A row with account 0 opens to nobody new: a guest is asked to sign in before accounts are compared, and the other record's owner reaches it through their own record (confirmed 1, 2026-12-26).
- An answer in the row that is exactly the person's address loses that value, as in any other record (`form_data_cells`).

## Where is it decided?
- `pg_privacy_erase_form_scope()`: the rows that stay are `shared_row_ids`, no part of `form_ids`, so the tables, files and revisions never reach them. The retention rule for forms asks the same function, one submission at a time: the row goes with the last record that lists it, and its link is not cut, as nobody is erased.
- `pg_coll_rows_shared_ids()` (`includes/fn/collection_rows.php`) finds them over `pg_coll_rows_held_elsewhere()`.
- The personal data export holds every row the person's record lists, such a row too: it asks `pg_privacy_erase_scope($found, true)`, whose `form_ids` is then the full list (`listed_form_ids`).

## Where does the report name it?
- Without its answers, and not among what the law keeps in the answer to a privacy request.
- "Where the name may still stand", the line "Rows of the person's records that another record keeps" (kind `shared_rows` of `pg_privacy_names_left_kinds()`), with a link to each. The scope is made before anything is written, so the dry run and the run say the same number.

## What does it cost?
- One more read of the lists: about 15 ms for a person with 500 records of two rows each, beside 2,000 other lists; about 2 ms for one record (sandbox, MariaDB) (confirmed 1, 2026-12-25).

Tests: `tests/privacy_erasure_shared_row_test.php`. Related: docs/memory/designer/collection-rows-one-record.md, docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-copied-texts.md
