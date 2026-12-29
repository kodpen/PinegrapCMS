---
name: information-schema-no-join
description: Two information_schema views are never joined in SQL: MariaDB opens the tables of every database the account sees; read one after the other, matched in PHP; figures and the guard test
module: user_number, signature_leftovers, db_maintenance
---

## How are two information_schema views read together?
- One after the other, each with `TABLE_SCHEMA = DATABASE()`, and matched in PHP. A plain read of one view stays in the site's own database.
- `tests/information_schema_joins_test.php` refuses a `JOIN information_schema` anywhere in the product.

## Why not a join?
- For the join MariaDB 10.11 does not carry the database filter to both views (`EXPLAIN`: "Scanned all databases") and opens every table the account can see.
- Measured with 22 databases (8,700 tables) in sight: the join of COLUMNS and TABLES 6.9 s, two reads 0.03 s, the same rows. An account that sees one database: 0.5 s for the join (confirmed 1, 2026-12-29).

## What did it do before #23353?
- `pg_user_number_found()` runs in upgrade step 11.0.345. On a slow server with a 30 s limit the statement was cut in every request, so Continue did not get past it.
- `pg_signature_left_read()` (Maintenance scan) and `pg_db_answer_time()` (Database Engine) had such a join too.

Related: docs/memory/core/user-number.md, docs/memory/release/migration-long-steps.md
