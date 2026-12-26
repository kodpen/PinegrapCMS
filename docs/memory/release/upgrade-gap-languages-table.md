---
name: upgrade-gap-languages-table
description: A site from before 2026.4.6 serves its pages between the new files and the upgrade steps though site_languages is not there; why pg_tr_ready() says yes then; when a failed read stays a fault (#20898)
module: translate
---

## What does a visitor read before the upgrade has made `site_languages`?
- The page, in the site's own language: `pg_tr_languages()` (`includes/fn/translate.php`) takes the table's absence as "no languages". Until #20898 every public page answered 200 with "Query failed" on a site from before 2026.4.6, until the upgrade steps had run.

## Why does `pg_tr_ready()` not stop the read?
- While `config.version` is behind the code, `init.php` gives every config key it reads and the row lacks the value null. `TRANSLATION_READY` asks `array_key_exists('translation_prefixes', $row)` after that, so it is true though neither the column nor the tables are there.
- So in that gap `pg_tr_ready()` is no proof that a translation table exists. `pg_tr_languages()` being empty is what keeps the readers of the other tables away.

## How is a table not made yet told from a fault?
- Only while `pg_schema_upgrade_pending()` (`config.version` behind the code), and only for MySQL error 1146 (no such table), a failed read means no languages. Nothing asks first whether the table is there: the failed read is the answer, one a request.
- A `DO 0` after it clears the connection's last error, which `output_error()` reads: without it a missing address in the gap answered a bare line about a database error in place of the site's own 404 page.
- Any other error in the gap, and every failed read once the steps have run, ends in "Query failed" and the error log as before.

Test: `tests/translate_languages_before_upgrade_test.php`. Related: docs/memory/release/upgrade-bridge-rule.md, docs/memory/platform/failed-query-answer.md
