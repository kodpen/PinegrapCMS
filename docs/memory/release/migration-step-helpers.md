---
name: migration-step-helpers
description: How to write an upgrade step with the runner.php install_* helpers: check-then-act, exact-name probes, re-runnable data statements, enum-narrowing MODIFY.
---

## How is an upgrade step written?
Every `ADD` / `CREATE` / `DROP` / `MODIFY` / `CHANGE` asks first, then acts. Writing `db("ALTER TABLE x ADD ...")` is forbidden. Use the `runner.php` helpers:
```php
install_add_column('config', 'waf_enabled', "TINYINT(1) NOT NULL DEFAULT 0");
install_add_columns('orders', array('a' => "TEXT NULL", 'b' => "INT NOT NULL DEFAULT 0"));   // a large table: all missing ones in one ALTER
install_add_index('visitors', 'idx_user_agent', "INDEX idx_user_agent (user_agent(64))");   // definition includes the index name
install_create_table('waf_rate', "CREATE TABLE waf_rate ( ... ) ENGINE=InnoDB ...");
install_drop_column($t, $c);  install_drop_index($t, $i);  install_drop_table($t);
install_modify_column($t, $c, $def, $required = true);   // error if column missing; $required = false after a rename
install_drop_column_default($t, $c);   // DROP DEFAULT only when information_schema shows a default (MySQL < 8.0.13 refuses it on TEXT)
install_rename_column($t, $old, $new, $def);            // passes if old is missing and new exists
install_rename_table($old, $new);  install_set_engine($t, 'InnoDB');
install_table_exists / install_column_exists / install_index_exists / install_column_info($t, $c)
install_note(lang('...'));   // for people, folded under the result; install_note(lang('...'), 'do'): a to-do, open (`platform/update-screen-notes.md`)
install_undone(__FUNCTION__, lang('...'));   // the step lacks something and must run again (`update-steps-left-undone.md`)
```

## What are the probe and data-statement rules?
- Probes match the exact name (`SHOW COLUMNS ... WHERE Field =`, `information_schema`); never `LIKE`, because `_` is a wildcard.
- Data statements (`UPDATE` / `DELETE`) are written re-runnable (`WHERE ... IS NULL`, `WHERE created_at = 0`).
- A `MODIFY` that narrows an enum always reads the previous shape with `install_column_info()` first and keeps it (examples: 2026.1.14 / 2026.1.26); written blind, it turns the column's rows into `''`.
- An ENUM turned into plain text (`VARCHAR … NOT NULL`): every older step of the same version that widens it must skip a column that is no ENUM any more. A rerun, a cut run and a new site from the baseline meet that step with the text column: 11.0.164 found no list there and wrote `ENUM('address_name')`, which stopped the upgrade with error 1067.
- A text column with a character set or comparison of its own (ASCII, `utf8mb4_bin`) also gets its line in `pg_exact_columns()` (`includes/fn/exact_columns.php`), in the same PR (`platform/install-exact-columns.md`).
- An unguarded `ADD` / `CREATE` is forbidden: every step is "exists -> skip", which is also the function's double-run test.

Related: docs/memory/release/upgrade-runner-behavior.md
