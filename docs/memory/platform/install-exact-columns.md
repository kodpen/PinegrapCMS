---
name: install-exact-columns
description: How the installer brings a loaded dump to utf8mb4 (new site, restore, moved site) and keeps ASCII and utf8mb4_bin columns; the list pg_exact_columns() and what a step that adds one does
module: exact_columns
---

## What does the installer do with the character sets of a loaded dump?
- `pg_exact_columns_convert(get_tables())` (`includes/fn/exact_columns.php`), once the loaded tables are in place: every text column of the software ends as an upgraded site has it, on a new site, a restore and a site moved through the installer. No step runs again after a restore of the same version, so it must be right here.
- Columns of `pg_exact_columns()` (table => column => collation) are ASCII or `utf8mb4_bin`; every other one is `utf8mb4_unicode_ci`. An old utf8 or latin1 dump is converted.
- A backup whose exact columns were widened gets them back. A listed ASCII column that holds a character outside ASCII stays `utf8mb4_unicode_ci`, so no value is lost.
- A table the site made itself keeps its ASCII and `utf8mb4_bin` columns.
- A table that is right already is not altered; a wrong table default alone is changed without a copy.

## Why is a table with exact columns not converted with CONVERT TO?
- `CONVERT TO CHARACTER SET` reaches every column and wins over a `MODIFY` in the same statement (MariaDB 10.11, MySQL 8.0). Two values that differ in letter case only then met in a UNIQUE key, after the tables were swapped.
- Such a table gets one `ALTER TABLE` with a `MODIFY` for each wrong column, its definition read from `SHOW CREATE TABLE`. TEXT types grow one size from utf8 or latin1, as `CONVERT TO` does.

## A step adds an ASCII or utf8mb4_bin column: what else changes?
- Its line in `pg_exact_columns()`, in the same PR as the step and `baseline.sql`. `tests/exact_columns_test.php` fails when the list differs from the baseline or lacks a column of the steps.
- The file is not in `functions.php`: what needs the list requires it.

## How is it checked on a real server?
- `tools/check_install.sh` (CI's install check, each database server) installs, reinstalls and restores a backup with older character sets; after each `tools/check_exact_columns.php check` compares every column. It writes over the database, so only on a copy.

## Which other places convert or restore tables?
- None changes a character set: the panel's backup restore and the command line are the installer's own code, Database Engine changes the engine alone, the visitor move copies with `CREATE TABLE … LIKE`.
- A site installed or restored before this gets its columns back at the update (`release/exact-columns-catch-up.md`).

Related: docs/memory/platform/install-baseline-build.md, docs/memory/release/database-server-compatibility.md
