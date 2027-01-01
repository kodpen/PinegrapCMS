---
name: import-check-groups
description: Content import: the check's groups New, Already here and Cannot be placed, the reasons with names, and the one function per kind that the check and the run both ask
module: importers, import_check
---

## What do the check's three groups mean?
- New: the run will make it. Already here: this import or an earlier one of its kind made it, or the file holds the item twice (only the first is imported). Cannot be placed: the run will leave it out; it read "Will be skipped" before #22436.
- The card "Cannot be placed" on `import.php` lists one row a kind and reason: count, reason, names. At most 100 reasons (`PG_IMPORT_UNPLACED_GROUPS`) and 10 names a reason (`PG_IMPORT_UNPLACED_NAMES`), then "and N more."; the count is always the whole one.
- The names come from an outside file: printed with `h()`, never as HTML. The reasons are stored in the language the check ran in.

## How does the check know what the run will not write?
- Each writer has one function that says why an item is not written, `pg_import_precheck_<kind>($item, $import)`; the check and the run both ask it. No source id and a kind without a writer: `pg_import_item_problem()`, also asked by both.
- The run finds on the site what it wrote a moment before. The check writes nothing, so it remembers it: `$import['check']` (`pg_import_check_new()`, `includes/fn/import_check.php`) holds the SKUs, barcodes, e-mail addresses, short link names and post keys the file would have made. It is set only in the check.
- Texts are compared as the database compares them: plain ASCII in PHP, others by the column's collation (`pg_import_check_text_key()`).
- Redirect lines are read 200 ahead (`PG_IMPORT_CHECK_AHEAD`) and their names asked in lists: no query a line.

## What did it get wrong before?
- Symptom (#22436): a second product with a SKU used earlier in the same file, a second contact with the same address, and a redirect whose name is taken counted as New, and the run skipped them. Products: check 15 new, run 9. Contacts: 5 and 3. Redirects: 12 and 7. A product varied by an attribute that is not a shopper's choice was unknown to the check too.
- Pages without a design were already counted right; they have a sentence of their own, not a row (`import-pages-without-design.md`).

## What can only the run know?
- A file that cannot be fetched, a save that fails, what changes on the site in between, and the form chosen after the check (`import-check-comments-records.md`).
- The redirects of made items' old addresses: a sentence under the table says that the report counts them.

## Where are the names kept, and who reads them?
- In the import's report JSON: `dry.unplaced` = `groups` (kind, reason, count), `lines` (group, title, email), `more`. Erasing a person blanks the lines (`pg_import_lines_erased()`, `pg_privacy_import_reports()`).
- Only `import.php` shows the check's figures; no API, MCP tool, assistant or flow reads them.

## What does it cost?
- Before and after: 4,000 WordPress items 1.4-1.75 s and 1.45-1.77 s, 5,000 products 1.3-1.67 and 1.32-1.59, 6,000 contacts 1.67-1.98 and 1.71-1.92, 4,000 redirects 0.38-0.47 and 0.58-0.69 s (103 more queries, +7.6 MB) (confirmed 1, 2026-12-28).

Tests: `tests/import_check_test.php`, on `tests/helpers/import_check_run.php` (SQLite).

Related: docs/memory/platform/import-screen.md, docs/memory/platform/import-redirects.md
