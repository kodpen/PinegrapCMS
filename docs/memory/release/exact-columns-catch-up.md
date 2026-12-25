---
name: exact-columns-catch-up
description: The update step that gives the columns of pg_exact_columns() their comparison back on a site installed or restored earlier: what it leaves, timings; iyzipay_3ds_state.created_at NOT NULL
module: exact_columns
---

## Which step puts the exact columns of an earlier site right?
- `upgrade_2026_11_0_exact_columns_put_back()` (11.0.392, #20834). It reads `pg_exact_columns()`, so a column a later PR adds to the list is put back too; nothing is written in the step for it.
- Only listed columns that differ, on tables and columns that exist: one `ALTER TABLE` a table, each definition from `SHOW CREATE TABLE`. A right table is not altered. The table's default and the other columns stay.
- The restore of a current backup by the earlier installer left none of the 85 columns exact and `user_passkeys.public_key` as `mediumtext`; after the update no table differed from a new site.

## What does it leave as it is?
- A column to become ASCII that holds another character: it stays, with one Site Log line that names table and column, never the value. A rerun finds the line and writes no second.
- `public_key` stays `mediumtext` while a value is longer than 65,535 bytes (`pg_exact_columns_text_types()` holds the baseline's type).

## Why does the ALTER run in strict mode?
- The software's session is not strict, and there every server (MySQL 5.7, 8.0, 8.4; MariaDB 10.3, 10.6, 11.4) writes "?" for a character ASCII lacks. With `STRICT_ALL_TABLES` the statement stops with error 1366 and the value stays. The look before it is what lets the update go on; strict mode covers a value written in between.

## Can a UNIQUE key refuse a row?
- No: values equal under `ascii_bin`, `ascii_general_ci` or `utf8mb4_bin` are equal under `utf8mb4_unicode_ci`. `tools/check_exact_columns.php updated` compares every ASCII character on the server.

## How long does it take?
- 500,000 rows, database in memory: `page_click_daily` 2.4 s (MariaDB 10.6) and 2.8 s (MySQL 8.4), `user` 9.9 s and 12.6 s, the look 0.2 to 0.3 s. A disk is slower.
- The step pauses between tables (`install_pass_spent()`); the growing tables are in `install_heavy_tables()`. `visitors` and `log` have no such column.

## What does the step do to `iyzipay_3ds_state.created_at`?
- `TIMESTAMP DEFAULT CURRENT_TIMESTAMP` takes NULL or not by the server's `explicit_defaults_for_timestamp`, so sites had either shape. Now NOT NULL with that default and no `ON UPDATE`, in `baseline.sql` too; a column that is right is skipped.
- Rows without a time are deleted before the MODIFY, never given one: `payment_current.php` would take them for a payment of this minute.

## How is it checked?
- `tools/check_install.sh` (CI, each server): `earlier-site` widens the tables and sets the version back, the command line upgrades twice, `updated` compares every table's `SHOW CREATE TABLE`.

Related: docs/memory/platform/install-exact-columns.md, docs/memory/release/migration-long-steps.md
