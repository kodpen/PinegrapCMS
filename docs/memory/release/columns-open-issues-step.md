---
name: columns-open-issues-step
description: Step 11.0.460 (eight new columns, twelve wider): what it does, its measured time and free disk on MariaDB and MySQL, how a form's limit follows a widened column
module: address_lengths
---

## What does the step do?
- `upgrade_2026_11_0_waited_columns()`, label 11.0.460; the columns and why: `workflow/decisions-made-schema-142.md`. The new ones are filled with nothing. The ledger's four are the reminder stamps of an opening line (`erp/erp-opening-lines-reminders.md`), `ws_personal_plans.repeat_day` the day a plan goes back to (`workspace/personal-plan-month-end-cut.md`); the others have no reader yet.
- `upgrade_2026_11_0_widen_columns()` widens a table's columns in one ALTER, reading collation, NULL, default and comment from the table; a column already wide, or of another type, is passed. The address lines' step uses it too.
- None of the widened columns is in an index, so MySQL's old 767-byte limit does not come up.

## How long does the step take, and how much disk? (tried, 2026-12-29: 500,000 orders in 1,180 MB, 1,500,000 order lines in 551 MB, 500,000 contacts in 748 MB, 4 cores, buffer pool 128 MB)
- MariaDB 10.11: 31.4 s (orders 19.1, contacts 10.4, verified addresses 1.7, form options at once). MySQL 8.0: 37.9 s, two passes.
- `order_items.piece_places` is added instantly on both. A server without the instant ADD copies the table: 16.3 s and its own size once more.
- A second run: no ALTER, 0.01 s at most, definitions and creation times unchanged.
- Extra disk while orders is rebuilt: MariaDB 3,110 MB (the new copy, and the server's temporary sort files), MySQL 1,144 MB. So at most 2.7 times the table.
- A table that is still MyISAM needs more: it becomes InnoDB on the way, larger, and is rebuilt. An update from 2026.3.1 (200,503 orders, 97 MB in MyISAM, 601,251 lines, one shared disk) stood still at 0 MB free with 350 MB, and used 837 MB at its peak (tried, 2026-12-29).
- So the upgrade screen's "Free space" line asks the largest need among `orders`, `order_items`, `contacts` and `visitors`: 3 times a table in InnoDB, 6 times one in any other engine (`install_free_space_needed()`), without the 350 MB of the files: they were replaced before the line is read. Too little is a warning, never a refusal: the database may be on another disk.
- The warning names both ends seen on a large shop (`release-rehearsal-large-shop.md`): the update stands still, or finishes with a table left on MyISAM.
- A size that cannot be read gives no figure, the rule in words. The files' own refusal is `pg_update_disk_enough()`.

## How does a form know which limit holds?
- The files land before the upgrade runs, so a limit is read from the live column: `pg_schema_text_length($table, $column, $before, $wide)` (`includes/fn/core.php`), behind `pg_contact_company_length()`, `pg_contact_postcode_length()`, `pg_tax_number_length()`, `pg_verified_address_line_length()` (`address_lengths.php`) and `pg_cf_choice_lengths()` (`custom_form.php`). A new writer asks these, never a number.
- A recipient and the address book keep 50 characters of a company; an order's is `pg_order_company_length()`, 255 since `order-amounts-bigint-step.md`.
- `tests/waited_columns_limits_test.php`, `tests/waited_columns_step_test.php`.

## May an order now be above 21,474,836.47?
- Every column an order's amounts are written to holds it (`order-amounts-bigint-step.md`); the ERP's totals were bigint already. The checkout, the storefront API and the counter take one up to 10,000,000,000.00 once every column is wide (`commerce/order-largest-total.md`).

Related: docs/memory/release/order-amounts-bigint-step.md, docs/memory/workflow/decisions-made-schema-142.md, docs/memory/release/release-notes-lines-update.md, docs/memory/commerce/address-text-lengths.md
