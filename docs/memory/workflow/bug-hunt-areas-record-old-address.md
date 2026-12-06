---
name: bug-hunt-areas-record-old-address
description: Bug hunt of renamed records' old addresses (form_old_address, the 301 from an old name, 2026-12-04): what was fixed, what read clean, what was left
---

## Which area and files?
- The earlier address names a renamed post or category keeps (`record-rename-address.md`): `includes/fn/record_old_address.php`, `update_submitted_form_address_name()` (`includes/fn/core.php`), the import's address write (`includes/import/write_record.php`), `tests/record_old_address_test.php`.
- Hunted in PR #13395 `[iş] Bug hunt: renamed records' old addresses`.

## What was fixed?
- An old name whose record has no name today is sent on to `?r=<code>` (a list page with a detail page). With a query string on the request (`?utm_source=x`), the 301 went to `/post?r=ABC?utm_source=x`: the code read as `ABC?utm_source=x` and the record was not found. `pg_record_address_redirect_location()` joins the visitor's query with `&` and keeps the address's own `r`.

## What read clean?
- Which names are written and pruned: a rename keeps one row a name, the newest time; a rename back and another record taking the name remove the rows; 20 a record, the oldest dropped; a name taken away keeps the old one.
- Chains A→B→C: every row points at the record, so each old name answers in one hop at the address of today; a loop cannot form, as a live name is never an old row on its page. Case: names are lowercase ASCII from `create_address_name()`, and write, prune and lookup compare under the same collation.
- The 301 carries the session's `no-store` header (`session_start()`), so a rename back makes no browser loop.
- Delete, import undo and erasure remove the rows; the import writes a new record's name only through `update_submitted_form_address_name()`, so no name is written without its row.

## What was left?
- Moving an orphaned form to another page (`pg_cf_adopt_form()`) leaves the rows on the old page id, so every old address of it stops answering (#13391, outside the hunt's files).
- A published record turned into a draft and renamed in the same save keeps no row (the save reads `complete` after it changed); rows are written for complete records only by the architect's rule (`decisions-made-schema-52.md`), so it was not changed.
