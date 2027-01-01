---
name: erasure-imports
description: What a personal data erasure does with content imports: the source keys of the person's rows, the uploaded file, and what a new upload of the same file says [decision]
module: privacy_imports
---

## What does an erasure do with the source keys?
- Architect (2026-12-25): a source key of the person's contact or account in `import_items` becomes a one-way hash keyed with the site's `ENCRYPTION_KEY` (`erased:` and 64 hex characters, `pg_import_erased_key()`); the row stays. The importer looks for the key and for the hash.
- The rows are found by the contact or account they made (`idx_item`) and by the keys that are an address (`<shop>:email:<address>`).
- The hash stands on the import's own row alone and goes with its 30-day sweep: an erasure keeps no digest of the erased address for good, keyed or not (`workflow/decisions-made-product-304.md`). Until then the same file is refused for that row; after it, or after Undo, the person is new to the site (`platform/feedback-stop-erased.md`).
- An author's row is kept past the 30 days while the account stands (`platform/import-author-row-kept.md`): the erasure deletes it whole when its import is older than that, and the sweep takes the hash of a younger one at 30 days.
- An erasure finished later leaves a hashed key as it is: a hash of the hash would no longer be recognised.

## What does the import say of such a row?
- It is skipped, on the check before the import and in the report, with "Not imported: the personal data of this row's person was erased on this site." The line says "Deleted customer" and carries no name, address or key: a report is kept, so the hash does not go into it.
- Nothing else is read from the row: no consent is written and no tax exemption is listed.

## What happens to the files?
- Architect (2026-12-25): the uploaded file of a finished (done or failed) import that holds the person goes with the erasure, and so does the place it kept (`data/temp/import_<id>.json`); the import's own result rows stay. Without the file the import can still be undone.
- A file holds the person when it made their contact or account, when its report names them, or when one of their addresses stands in it (read in pieces of 1 MB).
- The file of an import still running, or checked and not started, stays, and the import leaves the person's rows out (`erasure-waiting-imports.md`): it is listed under "Where the name may still stand" with the day it goes by itself (30 days after the end; 7 days after the upload).

## Where is it?
- `includes/fn/privacy_imports.php`; entries `import_items` and `import_files` of `pg_privacy_erase_tables()`, kinds `import_files_running` and `import_files_waiting` of `pg_privacy_names_left_kinds()`.

Related: docs/memory/core/erasure-waiting-imports.md, docs/memory/core/privacy-copied-texts.md, docs/memory/core/personal-data-erasure.md
