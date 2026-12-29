---
name: updated-site-shape
description: An updated site and a new installation end in one schema: which two text columns differed, why TEXT NOT NULL has no default, the CI check that compares both starters with the baseline
module: install_baseline
---

## Does an updated site have the tables of a new installation?
- Yes, and `tools/check_install.sh` holds it on every server of CI: it installs `english_default`, then `turkish_default` (`tests/fixtures/`), then a new site from `baseline.sql`, and compares every table's `SHOW CREATE TABLE`, the order of the lines left aside (`tools/check_exact_columns.php shape` / `same-shape`).
- A failure names table and column. The column gets its last shape in a step of the open version and in `baseline.sql`; never one of the two alone.
- The month partitions of `visitors` are left out: there is one a month that has visitors, so they are data. MySQL 8 writes a column's `CHARACTER SET` only where a statement named it; the check does not count that.

## What differed (#20834)?
- v2026.4.10 updated against a new site (MySQL 8.4, MariaDB 10.11), all tables, columns, keys and engines: two columns, only on a site that began from the Turkish starter. From the English one nothing differed.
- `key_codes.notes`: `mediumtext`, a new site `longtext` (both servers). `config.product_image_code_template`: a new site had `DEFAULT ''` (MariaDB alone).
- v2026.3.1 (Turkish starter) and v2026.4.6 (English) end with exactly a new site's schema too (2026-12-28, `update-from-older-hunt.md`).
- Sites older than the 2021.3 starters were not tried; there is no dump of one.

## Which shape can every server hold for a TEXT column?
- `TEXT NOT NULL` without a default. MySQL 5.7, 8.0 and 8.4 drop a literal default and refuse it in strict mode (error 1101); MariaDB 10.3, 10.11 and 11.4 keep it. `tests/exact_columns_test.php` refuses one in `baseline.sql`.
- An INSERT that leaves such a column out fails in strict mode (1364) on all of them; the software's session is not strict, and `baseline.sql` names every column.

## What does the step do?
- `upgrade_2026_11_0_text_columns_as_new()`: NULL becomes `''`, then one MODIFY, only where the shape differs; a type is widened, never narrowed. 100,000 key codes take 0.25 to 0.4 s, database in memory.

Related: docs/memory/release/exact-columns-catch-up.md, docs/memory/release/upgrade-test-from-tag.md
