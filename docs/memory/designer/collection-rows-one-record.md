---
name: collection-rows-one-record
description: A row stands in one record's Record rows list: which saves refuse a row another record lists, what a record whose stored list shares a row does, rows without a parent
module: collection_rows
---

## Which saves refuse a row another record lists?
- Every one: the panel (Add and Edit Submitted Form, the edit form on a Form Item View page), the external API, a Workspace change and the assistant, with one sentence: "The field … names rows another record keeps: …" (`pg_coll_rows_taken_refusal()`). Before #21014 a panel text box took such a row, and a code of no record.
- A text box of codes and the API ask `pg_coll_rows_outside_refusal()`, which also refuses a code that is no record of the child form. The panel's text box reaches it through `pg_coll_check_field()`, with the record's id (0 on Add).
- The rows editor asks it in `pg_coll_rows_screen_check()` and marks `rows_<field id>`. It offers no list of records: it only makes new rows. A free row posted by hand there is refused as a row that is not the record's; staff add it in a text box of codes.
- A refusal of the text box stays when the editor's check follows; only the required mark on an empty text box is lifted.
- A visitor's save is not told whose row it is ([[submitted-form-rows-field-hidden]]).
- The content import never writes a rows field and does not offer one in its mapping (`pg_import_field_fits()`, `pg_import_record_form_fields()`).

## What does a record do whose stored list shares a row with another?
- It opens and saves. Only the codes a save adds are asked; the ones the record lists already may stay, also when their record is gone. Nothing repairs such a pair.

## What happens to a shared row taken off one list?
- A row another record still lists is taken off, not deleted (`pg_coll_rows_held_elsewhere()`; staff, a visitor, the API's restore and a record's delete alike). An erasure keeps the same rule: `core/privacy-erasure-shared-row.md`.

## What does the check cost?
- Three queries whatever the number of rows: the stored list, the child form's records, the other lists.
- 99 rows added at once beside 10,000 child records and 2,000 other lists: about 15 ms more; one row: a few ms (sandbox, MariaDB 10.11). Up to 20 codes the query matches them; over 20 it reads the lists whole and PHP compares, since a match a code on every list took 2.4 s for 2,500 codes (31 ms now).
- Rows taken off cost one read for the whole save.

## Who may change the rows?
- Who may change the parent: the right on the child form is not asked in the panel. Architect (2026-12-25): the rows are part of the parent's record.
- Rows without a parent stay ordinary records of the child form, seen by whoever may see that form.

Tests: `tests/collections_rows_one_record_test.php`. Related: `collection-rows.md`, `collection-rows-outside.md`.
