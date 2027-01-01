---
name: sql-outer-name-in-on
description: MySQL 5.7 refuses a subquery that names a table of the query around it in the ON of a join; the condition stands in WHERE. GET_LOCK() names end at 64 letters. The guard tests
---

## Where may a subquery name the table around it?
- In its WHERE, never in the ON of its joins, nor in a subquery inside that ON. MySQL 5.7 answers error 1054, "Unknown column 'x.y' in 'on clause'" (or "in 'where clause'" for the inner one), whether the tables hold rows or not. MySQL 8.4 and MariaDB 10.11 run it (confirmed 1, 2027-01-01).
```sql
EXISTS (SELECT 1 FROM b INNER JOIN c ON c.at > a.at WHERE b.a_id = a.id)            -- 5.7: refused
EXISTS (SELECT 1 FROM b INNER JOIN c ON c.b_id = b.id WHERE b.a_id = a.id AND c.at > a.at)  -- right
```
- A `LEFT JOIN … ON … WHERE c.id IS NULL` on such a name becomes `NOT EXISTS (SELECT 1 FROM c WHERE …)`.

## What keeps it out?
- `tests/sql_outer_name_in_on_test.php` reads every product PHP file. It sees what stands in the strings of one statement; a condition that comes out of a function (`pg_pack_of_wave_sql()`, `erp_order_last_invoice_sql()`) it cannot see, so such a query is built in the test and given to `sql_outer_name_test_found()`.

## How long may a GET_LOCK() name be?
- 64 letters on MySQL (error 4163, 3057 on 5.7), 192 on MariaDB. The database's name alone may have 64: hash it (`MD5(CONCAT(DATABASE(), ':', id))`) or cut the whole with `LEFT(CONCAT(…), 64)`. `tests/sql_lock_name_length_test.php` guards it.

Related: docs/memory/data/sql-mysql8-reserved-words.md, docs/memory/data/december-on-mysql-hunt.md
