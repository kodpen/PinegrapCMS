---
name: bug-hunt-areas-record-revisions
description: The bug hunt of collection record revisions (2026-12-02): three faults fixed (non-UTF-8 item stored as {}, erasure missing older revisions, the sweep's pick), what was read clean
module: record_revisions
---

## Which area was hunted?
- `record-revisions` (#12846): `includes/fn/record_revisions.php`, its writers (`edit_submitted_form.php`, `pg_rec_edit_write()`, `ws_change_write_form()`, `pg_coll_rows_db_ops()` update, `pg_submitted_form_quick_update()`), the History section and its restore, the trim after each write, the daily sweep in `job.php`, the erasure entry. The forms API and its revision routes were left to plan FP.

## What did the hunt fix?
- An item with a byte that is not UTF-8 was recorded as `{}`: `json_encode()` failed for the whole array. Loading and saving that revision emptied every field, and later saves wrote no revision. The bad bytes are now written as `?`.
- A personal data erasure kept the History of an item whose earlier revision held the person's address but whose current values no longer did. The scope now adds the items whose `values_json` holds the address as a whole field value.
- The daily sweep picked up to 1,000 items over the count rule, again every day, even when their extra rows were all young, so older items after them were never trimmed. It now picks only items with a row past the age cutoff. The same fault in the page revisions sweep is issue #12850.

## What was read clean?
- Each writer takes the state before its write and records after the address-name rename, once; a save that only changes `complete`, the form editor or nothing writes none; the seed goes only with a changing save.
- History and restore are shown and honoured only for the record's managers (role 1–2, or `manage_forms` with edit rights to the form's folder); `restore_revision` is ignored for anyone else and for another item's revision.
- Escaping in the History list, the comparison and the loaded notice (user names, labels, values and file names through `h()`).
- Restore: values, check box groups (hidden field before the boxes), dates, rich text, files that still exist, Record rows; a save with errors keeps the loaded revision.
- Retention follows the Features settings (`PAGE_REVISIONS_KEEP` / `_DAYS`, defined for `job.php` too); the trim after each write; the sweep's state file.

## What was not run?
- No database: the sweep's query and the erasure's LIKE are checked by unit tests of the pure parts, not against MySQL.

Related: docs/memory/designer/collection-revisions.md, docs/memory/designer/collection-history.md
