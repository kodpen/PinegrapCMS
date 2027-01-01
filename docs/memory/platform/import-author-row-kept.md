---
name: import-author-row-kept
description: Content import: the import_items row that says which author is which account stays while the account stands, so a later import's articles have their owner; when it goes [decision]
module: importers
---

## Why has an article of a later import its author's account?
- The author's row in `import_items` (kind `user`, `<site>:author:<login>`) is kept past the 30 days as long as the account it names is on the site and was not erased (`pg_import_sweep_sql()`, 5,000 rows an import a tick; PR #24325). `pg_import_record_author_id()` finds the account by it.
- Symptom before: the row went at 30 days, and an article of a later upload had no owner beside older ones of the same author that had one (#24216).
- Owner (2027-01-01): kept, asked whether it should be for authors whose account still stands and was not erased; it holds the old site's name and the sign-in name, no e-mail (`workflow/decisions-made-product-501.md`). An account is never matched by its e-mail address instead.
- The Privacy centre's inventory says the period (`import_keys` in `privacy_inventory.php`).

## When does the row go?
- Account deleted: `pg_user_delete()` deletes it, which every door calls (Edit User, the Users list's bulk delete, the API, a submitted form's contact): MySQL 5.7 may give the number to a new account. Accounts have no Recycle Bin.
- Person erased: whole when the import is older than 30 days; a younger import keeps a hash until then, so the same file does not bring the person back (`core/erasure-imports.md`).
- Import undone: with the import, also for an account somebody took over.
- Account gone any other way: the general job's sweep takes it.

## What does a later import do then?
- With Authors "As disabled panel users" it makes the author's account again. Left out, the report says once how many articles have no owner (`pg_import_record_ownerless()`), and that Edit Submitted Form gives one by hand ("Give this record to an account").

Tests: `tests/import_between_test.php`, `tests/privacy_imports_test.php`.

Related: docs/memory/platform/import-skipped-rows.md, docs/memory/platform/import-author-name.md, docs/memory/platform/import-records.md
